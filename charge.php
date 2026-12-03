<?php
require __DIR__ . '/inc/page.php';
require __DIR__ . '/inc/kcp.php';
$u = require_login();
$products = kcp_products();
$ready = kcp_ready();
$pay = null; $retUrl = ''; $mobile = ua_info()['device'] !== 'pc'; $reg = null;

if (is_post() && $ready) {
    csrf_check();
    $i = (int)post('product', -1);
    if (!isset($products[$i])) { flash('충전할 상품을 골라 주세요.', 'warn'); redirect('charge.php'); }
    $order = 'DW' . date('YmdHis') . sprintf('%04d', random_int(0, 9999));
    q("INSERT INTO dw_payments (user_id, order_no, amount, points, status, created_at) VALUES (?, ?, ?, ?, 'ready', ?)", array($u['id'], $order, $products[$i][0], $products[$i][1], now()));
    $pay = row('SELECT * FROM dw_payments WHERE order_no = ?', array($order));
    $retUrl = 'charge_return.php?k=' . pay_sig($order);
    if ($mobile) {
        $reg = kcp_trade_register($pay, full_url($retUrl));
        if (!isset($reg['Code']) || $reg['Code'] !== '0000') {
            q("UPDATE dw_payments SET status = 'failed', res_msg = ? WHERE id = ?", array(mb_substr('거래 등록 실패: ' . (isset($reg['Message']) ? $reg['Message'] : (isset($reg['res_msg']) ? $reg['res_msg'] : '')), 0, 200), $pay['id']));
            flash('결제를 시작하지 못했습니다. 잠시 뒤 다시 시도해 주세요.', 'warn'); redirect('charge.php');
        }
    }
}
page_head('포인트 충전', 'charge');
?>
<section class="card narrow">
  <p class="eyebrow">Charge</p>
  <h1>포인트 충전</h1>
  <p class="muted">보유 포인트 <b><?php echo nf($u['points']); ?>P</b></p>
<?php if (!$ready): ?>
  <p class="flash warn">지금은 포인트 충전을 준비하고 있습니다. 산책으로 포인트를 모을 수 있습니다.</p>
<?php elseif (!$pay): ?>
  <form method="post" class="form">
    <?php echo csrf_field(); ?>
    <div class="products">
      <?php foreach ($products as $i => $p): ?>
      <label class="product"><input type="radio" name="product" value="<?php echo $i; ?>" <?php echo $i === 0 ? 'checked' : ''; ?>>
        <b><?php echo nf($p[1]); ?>P</b><span><?php echo nf($p[0]); ?>원</span></label>
      <?php endforeach; ?>
    </div>
    <p class="muted small"><?php echo nl2br(h(setting('refund_note'))); ?></p>
    <button type="submit" class="btn btn-primary lg">결제하기</button>
  </form>
<?php else: ?>
  <p>주문번호 <b><?php echo h($pay['order_no']); ?></b> · <?php echo nf($pay['points']); ?>P · <?php echo nf($pay['amount']); ?>원</p>
  <p class="muted" id="payMsg">결제창을 여는 중입니다. 창이 뜨지 않으면 아래 버튼을 눌러 주세요.</p>
  <?php if ($mobile): ?>
  <form name="order_info" method="post" action="<?php echo h($reg['PayUrl']); ?>" accept-charset="euc-kr">
    <input type="hidden" name="site_cd" value="<?php echo h(setting('kcp_site_cd')); ?>">
    <input type="hidden" name="pay_method" value="CARD"><input type="hidden" name="currency" value="410">
    <input type="hidden" name="shop_name" value="<?php echo h(setting('kcp_site_name')); ?>">
    <input type="hidden" name="Ret_URL" value="<?php echo h(full_url($retUrl)); ?>">
    <input type="hidden" name="approval_key" value="<?php echo h($reg['approvalKey']); ?>"><input type="hidden" name="PayUrl" value="<?php echo h($reg['PayUrl']); ?>">
    <input type="hidden" name="ordr_idxx" value="<?php echo h($pay['order_no']); ?>"><input type="hidden" name="good_name" value="Point <?php echo (int)$pay['points']; ?>P">
    <input type="hidden" name="good_mny" value="<?php echo (int)$pay['amount']; ?>"><input type="hidden" name="buyr_name" value="<?php echo h($u['username']); ?>">
    <input type="hidden" name="ActionResult" value="card"><input type="hidden" name="escw_used" value="N">
    <button type="submit" class="btn btn-primary lg">결제창 열기</button>
  </form>
  <script>setTimeout(function () { document.order_info.submit(); }, 400);</script>
  <?php else: ?>
  <form name="order_info" method="post" action="<?php echo h(url($retUrl)); ?>">
    <input type="hidden" name="site_cd" value="<?php echo h(setting('kcp_site_cd')); ?>"><input type="hidden" name="site_name" value="<?php echo h(setting('kcp_site_name')); ?>">
    <input type="hidden" name="ordr_idxx" value="<?php echo h($pay['order_no']); ?>"><input type="hidden" name="pay_method" value="100000000000">
    <input type="hidden" name="good_name" value="포인트 <?php echo nf($pay['points']); ?>P"><input type="hidden" name="good_mny" value="<?php echo (int)$pay['amount']; ?>">
    <input type="hidden" name="buyr_name" value="<?php echo h($u['nickname']); ?>"><input type="hidden" name="buyr_mail" value="<?php echo h($u['email']); ?>"><input type="hidden" name="buyr_tel2" value="<?php echo h($u['phone']); ?>">
    <input type="hidden" name="currency" value="WON"><input type="hidden" name="module_type" value="01"><input type="hidden" name="quotaopt" value="0">
    <input type="hidden" name="res_cd" value=""><input type="hidden" name="res_msg" value=""><input type="hidden" name="enc_info" value=""><input type="hidden" name="enc_data" value="">
    <input type="hidden" name="ret_pay_method" value=""><input type="hidden" name="tran_cd" value=""><input type="hidden" name="use_pay_method" value="">
    <button type="button" class="btn btn-primary lg" id="btnPay">결제창 열기</button>
  </form>
  <script src="<?php echo h(kcp_js_url()); ?>"></script>
  <script>
  function m_Completepayment(FormOrJson, closeEvent) {
    var frm = document.order_info;
    GetField(frm, FormOrJson);
    if (frm.res_cd.value === '0000') { frm.submit(); }
    else { document.getElementById('payMsg').textContent = '결제를 끝내지 못했습니다: ' + frm.res_msg.value; closeEvent(); }
  }
  function openPay() {
    try { KCP_Pay_Execute_Web(document.order_info); }
    catch (e) { document.getElementById('payMsg').textContent = '결제 모듈을 불러오지 못했습니다. 잠시 뒤 다시 시도해 주세요.'; }
  }
  document.getElementById('btnPay').addEventListener('click', openPay);
  window.addEventListener('load', function () { setTimeout(openPay, 300); });
  </script>
  <?php endif; ?>
<?php endif; ?>
  <p class="muted"><a href="<?php echo h(url('mypage.php')); ?>">내 정보로 돌아가기</a></p>
</section>
<?php page_foot();
