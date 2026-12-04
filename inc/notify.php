<?php
/**
 * 도그워크(DogWalk) - 알림: 카카오 알림톡(iwinv), 웹 푸시(VAPID), 예약 작업
 */
require_once __DIR__ . '/bootstrap.php';

function notify_events()
{
    return array(
        'remind' => array('산책 알림', '오늘 아직 산책하지 않은 회원에게 정한 시각에 한 번', array('이름', '강아지', '연속일', '링크', '사이트')),
        'optin'  => array('알림 신청 완료', '회원이 알림톡 받기에 동의(또는 번호 변경)했을 때', array('이름', '번호', '링크', '사이트')),
        'charge' => array('포인트 충전 완료', '포인트 결제가 끝났을 때', array('이름', '포인트', '금액', '결제수단', '주문번호', '잔액', '일시', '링크', '사이트')),
        'cancel' => array('충전 취소(환불)', '관리자가 충전 결제를 취소했을 때', array('이름', '포인트', '금액', '주문번호', '잔액', '일시', '링크', '사이트')),
        'points' => array('포인트 지급', '관리자가 포인트를 지급했을 때 (차감은 보내지 않음)', array('이름', '포인트', '메모', '잔액', '일시', '링크', '사이트')),
        'streak' => array('연속 산책 보너스', '연속 산책 보너스 포인트를 받았을 때', array('이름', '연속일', '포인트', '잔액', '링크', '사이트')),
    );
}
function notify_sample_vars()
{
    return array('이름' => '관리자', '강아지' => '보리', '연속일' => '7', '번호' => '010-****-5678', '포인트' => '1,200P', '금액' => '10,000원',
        '결제수단' => '신용카드', '주문번호' => 'DW20261123123456', '잔액' => '3,450P', '일시' => date('Y-m-d H:i'), '메모' => '이벤트 당첨',
        '링크' => full_url('index.php'), '사이트' => setting('pwa_name', '도그워크'));
}
function kakao_templates()
{
    $t = json_decode(setting('kakao_tpl', '{}'), true);
    return is_array($t) ? $t : array();
}
function tpl_fill($content, $vars)
{
    foreach ($vars as $k => $v) { $content = str_replace('#{' . $k . '}', $v, $content); }
    return $content;
}

/* ---------- iwinv 알림톡 ---------- */
function iwinv_call($path, $body)
{
    $key = setting('iwinv_key');
    if ($key === '') { return array(false, 'API 키가 없습니다.', null); }
    if (!function_exists('curl_init')) { return array(false, 'PHP curl 확장이 필요합니다.', null); }
    $ch = curl_init('https://alimtalk.bizservice.iwinv.kr' . $path);
    $opt = array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => array('AUTH: ' . base64_encode($key), 'Content-Type: application/json;charset=UTF-8'));
    if ($body !== null) { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $opt);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    if ($res === false) { return array(false, '연결 실패: ' . $err, null); }
    $j = json_decode($res, true);
    if (!is_array($j)) { return array(false, '응답을 읽지 못했습니다: ' . mb_substr($res, 0, 120), null); }
    $code = isset($j['code']) ? (int)$j['code'] : 0;
    $msg = (isset($j['message']) ? $j['message'] : '') . ' (코드 ' . $code . ')';
    return array($code === 200, $msg, $j);
}
/** 알림톡 한 통. 템플릿 변수는 내용에 처음 나온 순서대로, 같은 변수는 한 번만 넘긴다 */
function kakao_send($uid, $phone, $event, $vars, $force = false)
{
    $tpls = kakao_templates();
    $t = isset($tpls[$event]) ? $tpls[$event] : null;
    $phone = preg_replace('/\D/', '', (string)$phone);
    if (!$t || empty($t['code']) || empty($t['content']) || strlen($phone) < 10) { return array(false, '템플릿 코드·내용 또는 번호가 없습니다.'); }
    if (!$force) {
        if (setting('kakao_enabled') !== '1') { return array(false, '알림톡이 꺼져 있습니다.'); }
        if (!empty($t['quiet'])) {
            $hnow = (int)date('G');
            if ($hnow < (int)setting('kakao_from', 8) || $hnow >= (int)setting('kakao_to', 21)) { return array(false, '보내는 시간대가 아닙니다.'); }
        }
        $cool = isset($t['cool']) ? (int)$t['cool'] : 0;
        if ($cool > 0 && $uid && val('SELECT 1 FROM dw_kakao_log WHERE user_id = ? AND event = ? AND ok = 1 AND created_at > ? LIMIT 1', array($uid, $event, date('Y-m-d H:i:s', time() - $cool * 3600)))) {
            return array(false, '쉬는 시간입니다.');
        }
    }
    preg_match_all('/#\{([^}]+)\}/u', $t['content'], $m);
    $params = array();
    foreach (array_values(array_unique($m[1])) as $name) { $params[] = isset($vars[$name]) ? (string)$vars[$name] : ''; }
    $body = array('templateCode' => $t['code'], 'reSend' => setting('kakao_sms') === '1' ? 'Y' : 'N',
        'list' => array(array('phone' => $phone, 'templateParam' => $params)));
    if (setting('kakao_sms') === '1' && setting('kakao_sender') !== '') { $body['resendCallback'] = preg_replace('/\D/', '', setting('kakao_sender')); }
    $r = iwinv_call('/api/v2/send/', $body);
    q('INSERT INTO dw_kakao_log (user_id, phone, event, template, content, ok, result, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        array($uid ? $uid : null, $phone, $event, $t['code'], tpl_fill($t['content'], $vars), $r[0] ? 1 : 0, mb_substr($r[1], 0, 250), now()));
    return array($r[0], $r[1]);
}

/* ---------- 웹 푸시 (VAPID, 내용 없는 신호만 보내고 내용은 기기가 서버에서 받아 간다) ---------- */
function b64u($bin) { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function push_ready() { return function_exists('openssl_pkey_new') && function_exists('curl_init'); }
/** 윈도우 서버(AutoSet 등)는 openssl.cnf 를 못 찾으면 열쇠를 만들지 못한다. 쓸 수 있는 설정 파일을 찾아 넘긴다 (없으면 inc/openssl.cnf) */
function ossl_opts()
{
    $c = array(getenv('OPENSSL_CONF'), dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', PHP_BINDIR . '/extras/ssl/openssl.cnf', dirname(PHP_BINARY) . '/../conf/openssl.cnf', __DIR__ . '/openssl.cnf');
    foreach ($c as $f) { if ($f && @is_file($f)) { return array('config' => $f); } }
    return array();
}
/** 마지막 openssl 오류 (관리자 화면에 보여 준다) */
function ossl_error() { $e = ''; while ($m = openssl_error_string()) { $e = $m; } return $e; }
function vapid_make()
{
    while (openssl_error_string()) { }                          // 지난 오류는 비운다
    $o = ossl_opts();
    $k = @openssl_pkey_new($o + array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048));
    if (!$k && $o) { $k = @openssl_pkey_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048, 'config' => __DIR__ . '/openssl.cnf')); }
    if (!$k) { return false; }
    if (!openssl_pkey_export($k, $pem, null, $o) && !openssl_pkey_export($k, $pem, null, array('config' => __DIR__ . '/openssl.cnf'))) { return false; }
    $d = openssl_pkey_get_details($k);
    if (empty($d['ec']['x'])) { return false; }
    $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
    set_setting('vapid_private', $pem);
    set_setting('vapid_public', b64u($pub));
    return true;
}
function vapid_header($endpoint)
{
    $p = parse_url($endpoint);
    if (empty($p['scheme']) || empty($p['host'])) { return null; }
    $sub = setting('push_subject');
    if ($sub === '') { $sub = 'mailto:admin@' . (isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : 'localhost'); }
    elseif (strpos($sub, ':') === false) { $sub = 'mailto:' . $sub; }
    $head = b64u(json_encode(array('typ' => 'JWT', 'alg' => 'ES256')));
    $claim = b64u(json_encode(array('aud' => $p['scheme'] . '://' . $p['host'], 'exp' => time() + 43200, 'sub' => $sub)));
    $key = openssl_pkey_get_private(setting('vapid_private'));
    if (!$key || !openssl_sign($head . '.' . $claim, $der, $key, OPENSSL_ALGO_SHA256)) { return null; }
    // DER 서명 -> r||s (각 32바이트)
    $pos = 2; if (ord($der[1]) & 0x80) { $pos += ord($der[1]) & 0x7f; }
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$pos + 1]);
        $int = ltrim(substr($der, $pos + 2, $len), "\0");
        $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $len;
    }
    return 'vapid t=' . $head . '.' . $claim . '.' . b64u($out) . ', k=' . setting('vapid_public');
}
function push_to_sub($sub, $title, $body, $url)
{
    $auth = vapid_header($sub['endpoint']);
    if (!$auth) { return false; }
    q('INSERT INTO dw_push_queue (sub_id, title, body, url, created_at) VALUES (?, ?, ?, ?, ?)', array($sub['id'], mb_substr($title, 0, 80), mb_substr($body, 0, 250), $url, now()));
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8,
        CURLOPT_HTTPHEADER => array('Authorization: ' . $auth, 'TTL: 86400', 'Urgency: normal', 'Content-Length: 0')));
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 200 && $code < 300) { q('UPDATE dw_push_subs SET last_ok = ?, fails = 0 WHERE id = ?', array(now(), $sub['id'])); return true; }
    if ($code === 404 || $code === 410) { q('DELETE FROM dw_push_subs WHERE id = ?', array($sub['id'])); }
    else { q('UPDATE dw_push_subs SET fails = fails + 1 WHERE id = ?', array($sub['id'])); }
    return false;
}
/** 회원(또는 $uid = null 이면 모든 기기)에게 푸시. 보낸 기기 수를 돌려준다 */
function push_send($uid, $event, $title, $body, $url = '', $force = false)
{
    if (!$force) {
        if (setting('push_enabled') !== '1') { return 0; }
        if (!in_array($event, explode(',', setting('push_events')), true)) { return 0; }
    }
    if (setting('vapid_private') === '' || !push_ready()) { return 0; }
    $subs = $uid ? rows('SELECT * FROM dw_push_subs WHERE user_id = ?', array($uid)) : rows('SELECT * FROM dw_push_subs');
    $n = 0;
    foreach ($subs as $s) { if (push_to_sub($s, $title, $body, $url !== '' ? $url : full_url('index.php'))) { $n++; } }
    q('INSERT INTO dw_push_log (user_id, event, title, body, devices, created_at) VALUES (?, ?, ?, ?, ?, ?)', array($uid ? $uid : null, $event, mb_substr($title, 0, 80), mb_substr($body, 0, 250), $n, now()));
    return $n;
}
function push_text($event, $v)
{
    $site = setting('pwa_name', '도그워크');
    switch ($event) {
        case 'remind': return array($v['강아지'] . '가 산책을 기다려요', '오늘은 아직 산책하지 않았어요. 한강을 한 바퀴 걸어 볼까요?');
        case 'charge': return array($site . ' · 충전 완료', $v['포인트'] . ' 충전이 끝났어요. 보유 포인트 ' . $v['잔액']);
        case 'cancel': return array($site . ' · 충전 취소', $v['금액'] . ' 결제가 취소되었어요. 보유 포인트 ' . $v['잔액']);
        case 'points': return array($site . ' · 포인트 지급', $v['포인트'] . '가 지급되었어요. ' . $v['메모']);
        case 'streak': return array($site . ' · 연속 산책 보너스', $v['연속일'] . '일 연속 산책! ' . $v['포인트'] . ' 적립');
    }
    return array($site, '');
}

/** 한 회원에게 일이 생겼을 때: 동의한 경우 알림톡, 기기가 있으면 푸시 */
function notify_user($uid, $event, $vars)
{
    $u = row('SELECT * FROM dw_users WHERE id = ?', array($uid));
    if (!$u) { return; }
    $vars = array_merge(array('이름' => $u['nickname'], '강아지' => $u['dog_name'] ? $u['dog_name'] : '강아지', '링크' => full_url('index.php'), '사이트' => setting('pwa_name', '도그워크')), $vars);
    try {
        if ($u['kakao_agree'] && $u['phone']) { kakao_send($uid, $u['phone'], $event, $vars); }
        if ($event !== 'optin') { $t = push_text($event, $vars); push_send($uid, $event, $t[0], $t[1], isset($vars['링크']) ? $vars['링크'] : ''); }
    } catch (Exception $e) { }
}

/* ---------- 예약 작업 ---------- */
function run_scheduled()
{
    $sent = 0;
    // 산책 알림: 정한 시각 이후, 오늘 산책하지 않았고 오늘 아직 알리지 않은 회원
    if (setting('remind_enabled') === '1' && (int)date('G') >= (int)setting('remind_at', 18) && (int)date('G') < 22) {
        $today = date('Y-m-d');
        $list = rows("SELECT u.id, u.streak, u.dog_name FROM dw_users u WHERE u.status = 'active'
            AND (u.last_walk_day IS NULL OR u.last_walk_day < ?) AND (u.remind_day IS NULL OR u.remind_day < ?)
            AND u.last_walk_day IS NOT NULL
            AND ((u.kakao_agree = 1 AND u.phone IS NOT NULL) OR EXISTS (SELECT 1 FROM dw_push_subs s WHERE s.user_id = u.id)) LIMIT 200", array($today, $today));
        foreach ($list as $u) {
            q('UPDATE dw_users SET remind_day = ? WHERE id = ?', array($today, $u['id']));
            notify_user($u['id'], 'remind', array('연속일' => (string)$u['streak']));
            $sent++;
        }
    }
    // 오래된 기록 정리
    $days = max(30, (int)setting('stats_days', 180));
    q('DELETE FROM dw_visits WHERE day < ?', array(date('Y-m-d', time() - $days * 86400)));
    q('DELETE FROM dw_kakao_log WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 180 * 86400)));
    q('DELETE FROM dw_push_log WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 30 * 86400)));
    q('DELETE FROM dw_push_queue WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - 2 * 86400)));
    q('DELETE FROM dw_remember WHERE expires_at < ?', array(now()));
    q("UPDATE dw_payments SET status = 'failed', res_msg = '결제를 끝내지 않음' WHERE status = 'ready' AND created_at < ?", array(date('Y-m-d H:i:s', time() - 3600)));
    return $sent;
}
