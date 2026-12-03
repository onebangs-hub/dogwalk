<?php
/**
 * 도그워크(DogWalk) - NHN KCP 표준결제 (포인트 충전)
 * 사이트 코드·인증서·개인키는 관리자 > 결제 화면에서 넣습니다 (DB 저장).
 */
require_once __DIR__ . '/bootstrap.php';

function kcp_is_test() { return setting('kcp_mode') !== 'real'; }
function kcp_api_base() { return kcp_is_test() ? 'https://stg-spl.kcp.co.kr' : 'https://spl.kcp.co.kr'; }
function kcp_js_url() { return kcp_is_test() ? 'https://testspay.kcp.co.kr/plugin/kcp_spay_hub.js' : 'https://spay.kcp.co.kr/plugin/kcp_spay_hub.js'; }
function kcp_cert_line() { return str_replace(array("\r", "\n"), '', trim(setting('kcp_cert'))); }
function kcp_products()
{
    $p = json_decode(setting('products', '[]'), true);
    $out = array();
    if (is_array($p)) { foreach ($p as $r) { if (is_array($r) && (int)$r[0] >= 100 && (int)$r[1] > 0) { $out[] = array((int)$r[0], (int)$r[1]); } } }
    return $out;
}
function kcp_ready() { return setting('kcp_enabled') === '1' && setting('kcp_site_cd') !== '' && kcp_cert_line() !== '' && function_exists('curl_init'); }

function kcp_post($path, $body)
{
    $ch = curl_init(kcp_api_base() . $path);
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept-Charset: UTF-8'),
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)));
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    @file_put_contents(DW_ROOT . '/data/pay.log', date('c') . ' ' . $path . ' ' . (isset($body['ordr_no']) ? $body['ordr_no'] : (isset($body['tno']) ? $body['tno'] : '')) . ' => ' . ($res === false ? 'ERR ' . $err : preg_replace('/\s+/', ' ', mb_substr($res, 0, 400))) . "\n", FILE_APPEND);
    if ($res === false) { return array('res_cd' => '9999', 'res_msg' => 'KCP 서버에 연결하지 못했습니다: ' . $err); }
    $j = json_decode($res, true);
    return is_array($j) ? $j : array('res_cd' => '9998', 'res_msg' => 'KCP 응답을 읽지 못했습니다.');
}
/** 모바일: 거래 등록 후 KCP 결제 화면 주소를 받는다 */
function kcp_trade_register($pay, $retUrl)
{
    return kcp_post('/std/tradeReg/register', array('site_cd' => setting('kcp_site_cd'), 'kcp_cert_info' => kcp_cert_line(),
        'ordr_idxx' => $pay['order_no'], 'good_mny' => (string)$pay['amount'], 'good_name' => '포인트 ' . nf($pay['points']) . 'P',
        'pay_method' => 'CARD', 'Ret_URL' => $retUrl, 'escw_used' => 'N', 'user_agent' => ''));
}
/** 결제창에서 돌아온 암호화 값으로 승인 요청 */
function kcp_approve($pay, $tranCd, $encData, $encInfo)
{
    return kcp_post('/gw/enc/v1/payment', array('tran_cd' => $tranCd, 'site_cd' => setting('kcp_site_cd'), 'kcp_cert_info' => kcp_cert_line(),
        'enc_data' => $encData, 'enc_info' => $encInfo, 'ordr_mony' => (string)$pay['amount'], 'ordr_no' => $pay['order_no'], 'pay_type' => 'PACA'));
}
/** 전체 취소. 개인키로 "site_cd^tno^STSC" 를 서명한다 */
function kcp_cancel($tno, $reason)
{
    $key = @openssl_pkey_get_private(setting('kcp_prikey'), setting('kcp_prikey_pw'));
    if (!$key) { return array('res_cd' => '9997', 'res_msg' => '개인키를 읽지 못했습니다. 개인키와 비밀번호를 확인해 주세요.'); }
    $target = setting('kcp_site_cd') . '^' . $tno . '^STSC';
    if (!openssl_sign($target, $sig, $key, 'sha256WithRSAEncryption')) { return array('res_cd' => '9996', 'res_msg' => '서명을 만들지 못했습니다.'); }
    return kcp_post('/gw/mod/v1/cancel', array('site_cd' => setting('kcp_site_cd'), 'tno' => $tno, 'kcp_cert_info' => kcp_cert_line(),
        'kcp_sign_data' => base64_encode($sig), 'mod_type' => 'STSC', 'mod_desc' => mb_substr($reason, 0, 50)));
}
/** 관리자 설정 점검표: array(항목, 통과 여부, 설명) */
function kcp_checklist()
{
    $list = array();
    $list[] = array('결제 사용', setting('kcp_enabled') === '1', setting('kcp_enabled') === '1' ? '켜짐' : '꺼짐');
    $list[] = array('모드', true, kcp_is_test() ? '시험(test)' : '실결제(real)');
    $list[] = array('사이트 코드', setting('kcp_site_cd') !== '', setting('kcp_site_cd') !== '' ? setting('kcp_site_cd') : '입력 필요');
    $cert = trim(setting('kcp_cert')); $okc = false; $desc = '입력 필요';
    if ($cert !== '') {
        $x = @openssl_x509_parse($cert);
        $okc = (bool)$x;
        $desc = $x ? ('읽힘 · 만료 ' . date('Y-m-d', $x['validTo_time_t'])) : '인증서 형식이 아닙니다 (-----BEGIN CERTIFICATE----- 부터 붙여 넣으세요)';
    }
    $list[] = array('서버 인증서', $okc, $desc);
    $pk = trim(setting('kcp_prikey'));
    $okp = $pk !== '' && @openssl_pkey_get_private($pk, setting('kcp_prikey_pw'));
    $list[] = array('개인키 (결제 취소용)', (bool)$okp, $pk === '' ? '입력 필요 (취소할 때만 씁니다)' : ($okp ? '읽힘' : '비밀번호가 맞지 않거나 형식이 다릅니다'));
    $list[] = array('PHP curl', function_exists('curl_init'), function_exists('curl_init') ? '사용 가능' : '확장 설치 필요');
    $list[] = array('PHP openssl', function_exists('openssl_sign'), function_exists('openssl_sign') ? '사용 가능' : '확장 설치 필요');
    $w = is_writable(DW_ROOT . '/data');
    $list[] = array('결제 기록 파일', $w, $w ? 'data/pay.log 에 남깁니다' : 'data 폴더에 쓰기 권한이 없습니다');
    $list[] = array('결제 결과 받을 주소', true, full_url('charge_return.php'));
    return $list;
}
/** 승인 성공 처리: 결제 기록 갱신 + 포인트 적립 + 알림 */
function payment_complete($pay, $res)
{
    $pdo = db();
    $pdo->beginTransaction();
    $cur = row('SELECT * FROM dw_payments WHERE id = ? FOR UPDATE', array($pay['id']));
    if (!$cur || $cur['status'] !== 'ready') { $pdo->rollBack(); return false; }
    $method = isset($res['card_name']) && $res['card_name'] !== '' ? $res['card_name'] : (isset($res['pay_method']) ? $res['pay_method'] : '카드');
    q("UPDATE dw_payments SET status = 'paid', tno = ?, res_cd = ?, res_msg = ?, method = ?, paid_at = ? WHERE id = ?",
        array(isset($res['tno']) ? $res['tno'] : '', $res['res_cd'], mb_substr(isset($res['res_msg']) ? $res['res_msg'] : '', 0, 200), mb_substr($method, 0, 20), now(), $pay['id']));
    $bal = add_points($pay['user_id'], (int)$pay['points'], 'charge', '포인트 충전 ' . nf($pay['amount']) . '원 · ' . $pay['order_no']);
    $pdo->commit();
    require_once __DIR__ . '/notify.php';
    notify_user($pay['user_id'], 'charge', array('포인트' => nf($pay['points']) . 'P', '금액' => nf($pay['amount']) . '원', '결제수단' => $method,
        '주문번호' => $pay['order_no'], '잔액' => nf($bal) . 'P', '일시' => date('Y-m-d H:i'), '링크' => full_url('mypage.php')));
    return true;
}
