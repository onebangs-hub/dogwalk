<?php
/**
 * 도그워크(DogWalk) - 메일 보내기 (SMTP 서버에 직접 연결). 아이디·비밀번호 찾기에 쓴다.
 * 연결 정보는 관리자 > 사이트 설정 > 메일 발송에서 정한다.
 */
require_once __DIR__ . '/bootstrap.php';

function mail_ready() { return setting('smtp_host') !== '' && filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL) !== false; }

/** 메일의 링크에 쓰는 사이트 주소. 요청의 Host 값은 보내는 쪽이 바꿀 수 있어서, 관리자가 저장한 주소를 쓴다 */
function mail_site_url($path = '')
{
    $base = setting('site_url');
    return $base !== '' ? rtrim($base, '/') . '/' . ltrim($path, '/') : full_url($path);
}

/** 한글이 든 머리글(제목, 보내는 이름)을 메일 규격에 맞게 감싼다 */
function mail_hdr($s)
{
    $s = trim(preg_replace('/[\r\n]+/', ' ', (string)$s));
    if ($s === '' || !preg_match('/[^\x20-\x7e]/', $s)) { return $s; }
    $out = array();
    while ($s !== '') {
        $part = mb_strcut($s, 0, 42, 'UTF-8');           // 글자가 잘리지 않게 바이트 수로 나눈다
        if ($part === '') { break; }
        $out[] = '=?UTF-8?B?' . base64_encode($part) . '?=';
        $s = (string)substr($s, strlen($part));
    }
    return implode("\r\n ", $out);
}
function smtp_read($fp)
{
    $data = '';
    while (($line = fgets($fp, 1024)) !== false) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') { break; }   // '250-' 는 이어지는 줄, '250 ' 가 마지막 줄
    }
    return $data;
}
/** 명령 하나를 보내고 답의 번호를 확인한다. 반환: array(성공, 서버 답) */
function smtp_cmd($fp, $cmd, $expect)
{
    if ($cmd !== null) { fwrite($fp, $cmd . "\r\n"); }
    $res = smtp_read($fp);
    return array(in_array((int)substr($res, 0, 3), (array)$expect, true), trim($res));
}

/** 글만 있는 메일 한 통. 반환: array(성공, 설명) */
function mail_send($to, $subject, $text)
{
    $host = setting('smtp_host'); $port = (int)setting('smtp_port', 465); $secure = setting('smtp_secure', 'ssl');
    $user = setting('smtp_user'); $pass = setting('smtp_pass'); $from = setting('mail_from');
    $name = setting('mail_from_name') !== '' ? setting('mail_from_name') : setting('pwa_name', '도그워크');
    if (!mail_ready()) { return array(false, '메일 서버 주소와 보내는 주소를 먼저 저장해 주세요.'); }
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) { return array(false, '받는 주소가 올바르지 않습니다.'); }
    if ($secure !== 'none' && !extension_loaded('openssl')) { return array(false, 'PHP openssl 확장이 필요합니다.'); }

    $ssl = array('verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true);
    if (is_file(__DIR__ . '/cacert.pem')) { $ssl['cafile'] = __DIR__ . '/cacert.pem'; }      // 윈도 서버에는 기본 인증서 묶음이 없는 경우가 많다
    $ctx = stream_context_create(array('ssl' => $ssl));
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) { return array(false, '메일 서버에 연결하지 못했습니다: ' . ($errstr !== '' ? $errstr : '주소·포트·보안 방식을 확인해 주세요') . ' (' . $errno . ')'); }
    stream_set_timeout($fp, 15);

    $me = isset($_SERVER['SERVER_NAME']) && preg_match('/^[a-z0-9.-]+$/i', $_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'localhost';
    $fail = function ($step, $r) use ($fp) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); return array(false, $step . ': ' . mb_substr($r[1] !== '' ? $r[1] : '답이 없습니다', 0, 200)); };

    $r = smtp_cmd($fp, null, 220);
    if (!$r[0]) { return $fail('서버 인사', $r); }
    $r = smtp_cmd($fp, 'EHLO ' . $me, 250);
    if (!$r[0]) { return $fail('EHLO', $r); }
    if ($secure === 'tls') {
        $r = smtp_cmd($fp, 'STARTTLS', 220);
        if (!$r[0]) { return $fail('STARTTLS', $r); }
        $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) { $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT; }
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) { $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT; }
        if (!@stream_socket_enable_crypto($fp, true, $method)) { @fclose($fp); return array(false, '보안 연결(TLS)을 맺지 못했습니다. 보안 방식과 포트를 확인해 주세요.'); }
        $r = smtp_cmd($fp, 'EHLO ' . $me, 250);
        if (!$r[0]) { return $fail('EHLO', $r); }
    }
    if ($user !== '') {
        $r = smtp_cmd($fp, 'AUTH LOGIN', 334);
        if (!$r[0]) { return $fail('로그인 시작', $r); }
        $r = smtp_cmd($fp, base64_encode($user), 334);
        if (!$r[0]) { return $fail('계정', $r); }
        $r = smtp_cmd($fp, base64_encode($pass), 235);
        if (!$r[0]) { return $fail('계정 또는 비밀번호', $r); }
    }
    $r = smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', 250);
    if (!$r[0]) { return $fail('보내는 주소', $r); }
    $r = smtp_cmd($fp, 'RCPT TO:<' . $to . '>', array(250, 251));
    if (!$r[0]) { return $fail('받는 주소', $r); }
    $r = smtp_cmd($fp, 'DATA', 354);
    if (!$r[0]) { return $fail('DATA', $r); }

    $head = array(
        'Date: ' . date('r'),
        'From: ' . mail_hdr($name) . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . mail_hdr($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    );
    $body = rtrim(chunk_split(base64_encode(str_replace(array("\r\n", "\r"), "\n", (string)$text)), 76, "\r\n"));
    $r = smtp_cmd($fp, implode("\r\n", $head) . "\r\n\r\n" . $body . "\r\n.", 250);   // base64 본문이라 줄 첫머리에 점이 올 일이 없다
    if (!$r[0]) { return $fail('본문', $r); }
    @fwrite($fp, "QUIT\r\n"); @fclose($fp);
    return array(true, '보냈습니다.');
}
