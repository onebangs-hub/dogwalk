<?php
/**
 * KCP 결제창에서 돌아오는 주소: 승인 요청 후 포인트 적립
 * 모바일은 KCP 화면에서 바로 넘어와 로그인 쿠키가 오지 않을 수 있어, 세션 대신 주문별 서명(k)으로 확인한다.
 */
if (empty($_COOKIE['dwsess'])) { define('DW_NO_SESSION', 1); }
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/kcp.php';
function back($to, $msg) { redirect($to . '?pay=' . rawurlencode($msg)); }

$order = isset($_POST['ordr_idxx']) ? (string)$_POST['ordr_idxx'] : '';
$pay = $order !== '' ? row('SELECT * FROM dw_payments WHERE order_no = ?', array($order)) : null;
if (!$pay || !hash_equals(pay_sig($order), get('k'))) { back('charge.php', '결제 정보를 찾지 못했습니다.'); }
if ($pay['status'] === 'paid') { back('mypage.php', nf($pay['points']) . 'P를 충전했습니다.'); }
if ($pay['status'] !== 'ready') { back('charge.php', '이미 끝난 주문입니다.'); }

$resCd = isset($_POST['res_cd']) ? (string)$_POST['res_cd'] : '';
if ($resCd !== '0000' || empty($_POST['enc_data']) || empty($_POST['enc_info']) || empty($_POST['tran_cd'])) {
    q("UPDATE dw_payments SET status = 'failed', res_cd = ?, res_msg = ? WHERE id = ?", array(mb_substr($resCd, 0, 10), mb_substr(isset($_POST['res_msg']) ? (string)$_POST['res_msg'] : '결제 취소', 0, 200), $pay['id']));
    back('charge.php', '결제를 끝내지 않았습니다.');
}
$res = kcp_approve($pay, (string)$_POST['tran_cd'], (string)$_POST['enc_data'], (string)$_POST['enc_info']);
if (isset($res['res_cd']) && $res['res_cd'] === '0000' && (!isset($res['amount']) || (int)$res['amount'] === (int)$pay['amount'])) {
    payment_complete($pay, $res);
    back('mypage.php', nf($pay['points']) . 'P를 충전했습니다.');
}
// 금액이 다르게 승인된 경우에는 바로 취소한다
if (isset($res['res_cd']) && $res['res_cd'] === '0000' && !empty($res['tno'])) { kcp_cancel($res['tno'], '금액 불일치 자동 취소'); }
q("UPDATE dw_payments SET status = 'failed', res_cd = ?, res_msg = ? WHERE id = ?", array(mb_substr(isset($res['res_cd']) ? $res['res_cd'] : '', 0, 10), mb_substr(isset($res['res_msg']) ? $res['res_msg'] : '', 0, 200), $pay['id']));
back('charge.php', '결제가 승인되지 않았습니다.');
