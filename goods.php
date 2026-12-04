<?php
/**
 * 도그워크(DogWalk) - 맞춤 굿즈 (보호자 화면)
 *   강아지 사진을 올려 티셔츠·맨투맨·에코백 제작을 요청하고, 디자이너(관리자)와 대화하며 시안을 고친 뒤
 *   주소 입력 → 결제 → 제작 → 발송까지 한 화면에서 이어 간다. 요청은 이 기기의 계정에 남고, 다른 기기에서는 주문 번호 + 휴대폰 번호로 찾는다.
 */
require __DIR__ . '/inc/page.php';
require_once __DIR__ . '/inc/goods.php';

$name = setting('goods_name', '맞춤 굿즈');
if (setting('goods_on', '1') !== '1') { flash('지금은 ' . $name . ' 요청을 받지 않아요.', 'warn'); redirect('index.php'); }
$u = device_user();
if (!$u) { flash('잠시 뒤 다시 들어와 주세요.', 'warn'); redirect('index.php'); }
$id = (int)get('id');

/** 내 요청 하나 (없으면 null) */
function my_order($u, $id) { return !empty($u['id']) && $id ? row('SELECT * FROM dw_goods_orders WHERE id = ? AND user_id = ?', array($id, $u['id'])) : null; }

if (is_post()) {
    csrf_check();
    $act = post('act');
    if ($act === 'create') {                                        // 새 요청: 이때 이 기기의 계정을 만든다
        $u = device_user(true);
        if (!$u) { flash('잠시 뒤 다시 시도해 주세요.', 'warn'); redirect('goods.php'); }
        $p = row('SELECT * FROM dw_goods_products WHERE id = ? AND is_active = 1', array((int)post('product')));
        $st = row('SELECT * FROM dw_goods_styles WHERE id = ? AND is_active = 1', array((int)post('style')));
        $phone = goods_phone(post('phone'));
        $photos = goods_files_in('photos');
        $daily = (int)setting('goods_daily', 5);
        $err = '';
        if (!$p) { $err = '만들 물건을 골라 주세요.'; }
        elseif (!$st) { $err = '디자인 스타일을 골라 주세요.'; }
        elseif (!$photos) { $err = '강아지 사진을 한 장 이상 올려 주세요.'; }
        elseif (count($photos) > 5) { $err = '사진은 한 번에 5장까지 올릴 수 있어요.'; }
        elseif (strlen($phone) < 10) { $err = '연락받을 휴대폰 번호를 적어 주세요.'; }
        elseif ($daily > 0 && (int)val('SELECT COUNT(*) FROM dw_goods_orders WHERE user_id = ? AND created_at >= ?', array($u['id'], date('Y-m-d 00:00:00'))) >= $daily) { $err = '오늘은 요청을 더 받을 수 없어요. 내일 다시 요청해 주세요.'; }
        $sizes = $p ? goods_list_opts($p['sizes']) : array(); $colors = $p ? goods_list_opts($p['colors']) : array();
        $size = in_array(post('size'), $sizes, true) ? post('size') : ''; $color = in_array(post('color'), $colors, true) ? post('color') : '';
        if (!$err && $sizes && $size === '') { $err = '사이즈를 골라 주세요.'; }
        if (!$err && $colors && $color === '') { $err = '색상을 골라 주세요.'; }
        if ($err) { flash($err, 'warn'); $_SESSION['goods_form'] = $_POST; redirect('goods.php#new'); }
        $qty = clampi(post('qty', 1), 1, 20); $t = now();
        q('INSERT INTO dw_goods_orders (order_no, user_id, product_id, product_name, style_name, size, color, qty, dog_name, text_on, status, price, ship_fee, contact_name, contact_phone, created_at, updated_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            array(goods_new_no(), $u['id'], $p['id'], $p['name'], $st['name'], $size, $color, $qty, cut(post('dog_name'), 20), cut(post('text_on'), 40), 'new',
                (int)$p['price'] * $qty, goods_ship_fee_for((int)$p['price'] * $qty), cut(post('contact_name'), 30), $phone, $t, $t));
        $o = row('SELECT * FROM dw_goods_orders WHERE id = ?', array((int)db()->lastInsertId()));
        $paths = array(); $bad = 0;
        foreach ($photos as $f) { $r = goods_save_image($f, $o['id']); if ($r[0]) { $paths[] = $r[1]; } else { $bad++; $why = $r[1]; } }
        $req = cut(post('request'), 1000);
        goods_msg($o, 'user', $req !== '' ? $req : '(요청 내용 없음)', $paths, 'photo');
        if (post('dog_name') !== '' && empty($u['dog_name'])) { q('UPDATE dw_users SET dog_name = ? WHERE id = ?', array(cut(post('dog_name'), 12), $u['id'])); }
        unset($_SESSION['goods_form']);
        flash('요청을 보냈어요! 주문 번호 ' . $o['order_no'] . ' 로 언제든 확인할 수 있어요.' . ($bad ? ' 다만 사진 ' . $bad . '장은 올리지 못했어요. ' . $why : ''), $bad ? 'warn' : 'ok');
        redirect('goods.php?id=' . $o['id']);
    }
    if ($act === 'find') {                                          // 다른 기기에서 보낸 요청을 이 기기로 가져온다
        $o = row('SELECT * FROM dw_goods_orders WHERE order_no = ?', array(strtoupper(trim(post('order_no')))));
        $ph = goods_phone(post('phone'));
        if (!$o || strlen($ph) < 4 || substr($o['contact_phone'], -4) !== substr($ph, -4) || $o['contact_phone'] !== $ph) {
            usleep(400000); flash('주문 번호와 휴대폰 번호가 맞는 요청을 찾지 못했어요.', 'warn'); redirect('goods.php#find');
        }
        $u = device_user(true);
        if (!$u) { flash('잠시 뒤 다시 시도해 주세요.', 'warn'); redirect('goods.php'); }
        q('UPDATE dw_goods_orders SET user_id = ? WHERE id = ?', array($u['id'], $o['id']));
        flash('요청을 이 기기로 가져왔어요.');
        redirect('goods.php?id=' . $o['id']);
    }
    $o = my_order($u, (int)post('id'));
    if (!$o) { flash('요청을 찾지 못했어요.', 'warn'); redirect('goods.php'); }
    $back = 'goods.php?id=' . $o['id'];
    if ($act === 'reply') {
        $text = cut(post('body'), 1000); $photos = goods_files_in('photos');
        if ($text === '' && !$photos) { flash('보낼 말이나 사진을 넣어 주세요.', 'warn'); redirect($back . '#talk'); }
        if (count($photos) > 5) { flash('사진은 한 번에 5장까지 올릴 수 있어요.', 'warn'); redirect($back . '#talk'); }
        if ($o['status'] === 'cancel') { flash('취소된 요청이에요.', 'warn'); redirect($back); }
        $paths = array(); $why = '';
        foreach ($photos as $f) { $r = goods_save_image($f, $o['id']); if ($r[0]) { $paths[] = $r[1]; } else { $why = $r[1]; } }
        goods_msg($o, 'user', $text, $paths, 'photo');
        if ($why !== '') { flash($why, 'warn'); }
        redirect($back . '#talk');
    }
    if ($act === 'confirm' && $o['status'] === 'draft') {
        q("UPDATE dw_goods_orders SET status = 'fixed' WHERE id = ?", array($o['id']));
        goods_msg($o, 'user', '이 시안으로 확정할게요!');
        flash('시안을 확정했어요. 받으실 주소를 적어 주세요.');
        redirect($back . '#ship');
    }
    if ($act === 'ship' && goods_open_for_user($o)) {
        $ph = goods_phone(post('contact_phone'));
        if (post('contact_name') === '' || strlen($ph) < 10 || post('addr1') === '') { flash('받는 분, 휴대폰, 주소를 모두 적어 주세요.', 'warn'); redirect($back . '#ship'); }
        q('UPDATE dw_goods_orders SET contact_name = ?, contact_phone = ?, zipcode = ?, addr1 = ?, addr2 = ?, ship_memo = ?, unread_admin = unread_admin + 1, updated_at = ? WHERE id = ?',
            array(cut(post('contact_name'), 30), $ph, cut(post('zipcode'), 10), cut(post('addr1'), 200), cut(post('addr2'), 120), cut(post('ship_memo'), 120), now(), $o['id']));
        flash('받으실 주소를 저장했어요.');
        redirect($back . '#ship');
    }
    if ($act === 'paid' && $o['status'] === 'pay') {
        $payer = cut(post('payer'), 30);
        if ($payer === '') { flash('입금하신 분 이름을 적어 주세요.', 'warn'); redirect($back . '#pay'); }
        q('UPDATE dw_goods_orders SET payer = ? WHERE id = ?', array($payer, $o['id']));
        goods_msg($o, 'user', '입금했어요. (입금자: ' . $payer . ', ' . nf(goods_total($o)) . '원)');
        flash('입금 소식을 전했어요. 확인되면 바로 제작을 시작할게요.');
        redirect($back . '#talk');
    }
    if ($act === 'cancel' && in_array($o['status'], array('new', 'talk', 'draft', 'fixed', 'pay'), true)) {
        q("UPDATE dw_goods_orders SET status = 'cancel' WHERE id = ?", array($o['id']));
        goods_msg($o, 'user', '요청을 취소했어요.');
        flash('요청을 취소했어요.');
        redirect($back);
    }
    redirect($back);
}

$o = my_order($u, $id);
if ($id && !$o) { flash('요청을 찾지 못했어요. 다른 기기에서 보냈다면 아래에서 주문 번호로 찾아 주세요.', 'warn'); redirect('goods.php#find'); }
if ($o && (int)$o['unread_user'] > 0) { q('UPDATE dw_goods_orders SET unread_user = 0 WHERE id = ?', array($o['id'])); }
page_head($o ? $o['order_no'] . ' · ' . $name : $name, 'goods');
?><script>if (window.self !== window.top) document.documentElement.classList.add('in-frame');</script><?php
$S = goods_statuses();
?>
<div class="goods">
<?php if (!$o): /* ---------------- 목록 + 새 요청 ---------------- */
    $mine = !empty($u['id']) ? rows('SELECT * FROM dw_goods_orders WHERE user_id = ? ORDER BY id DESC LIMIT 30', array($u['id'])) : array();
    $products = goods_products(); $styles = goods_styles();
    $F = isset($_SESSION['goods_form']) && is_array($_SESSION['goods_form']) ? $_SESSION['goods_form'] : array();
    $fv = function ($k, $d = '') use ($F) { return isset($F[$k]) && !is_array($F[$k]) ? (string)$F[$k] : $d; };
?>
  <section class="g-hero card">
    <p class="eyebrow"><?php echo h($name); ?></p>
    <h1>우리 강아지를 입고, 들고 산책해요</h1>
    <p class="lead"><?php echo h(setting('goods_intro')); ?></p>
    <ol class="g-steps">
      <li><b>1</b>사진 올리고 요청</li><li><b>2</b>디자이너와 대화·시안</li><li><b>3</b>시안 확정·주소 입력</li><li><b>4</b>결제</li><li><b>5</b>제작·발송</li>
    </ol>
  </section>

  <?php if ($mine): ?>
  <section class="card">
    <h2>내 요청</h2>
    <div class="g-list">
      <?php foreach ($mine as $m): ?>
      <a class="g-row" href="goods.php?id=<?php echo (int)$m['id']; ?>">
        <span class="g-no"><?php echo h($m['order_no']); ?></span>
        <span class="g-what"><?php echo h($m['product_name'] . ' · ' . $m['style_name'] . ($m['dog_name'] !== '' ? ' · ' . $m['dog_name'] : '')); ?></span>
        <span class="g-st st-<?php echo h($m['status']); ?>"><?php echo h(goods_status_name($m['status'])); ?></span>
        <?php if ((int)$m['unread_user'] > 0): ?><span class="g-new">새 소식 <?php echo (int)$m['unread_user']; ?></span><?php endif; ?>
        <small><?php echo h(substr($m['updated_at'], 0, 16)); ?></small>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="card" id="new">
    <h2>새로 요청하기</h2>
    <?php if (!$products || !$styles): ?>
      <p class="lead">지금은 요청을 받을 상품이 준비되지 않았어요.</p>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="form g-form" id="goodsForm">
      <?php echo csrf_field(); ?><input type="hidden" name="act" value="create">
      <div>
        <h3>1. 만들 물건</h3>
        <div class="g-choices">
          <?php foreach ($products as $i => $p): ?>
          <label class="g-choice"><input type="radio" name="product" value="<?php echo (int)$p['id']; ?>" data-sizes="<?php echo h($p['sizes']); ?>" data-colors="<?php echo h($p['colors']); ?>" data-price="<?php echo (int)$p['price']; ?>" <?php echo (int)$fv('product', $i === 0 ? $p['id'] : 0) === (int)$p['id'] ? 'checked' : ''; ?> required>
            <b><?php echo h($p['name']); ?></b><em><?php echo nf($p['price']); ?>원</em><span><?php echo h($p['description']); ?></span></label>
          <?php endforeach; ?>
        </div>
        <div class="row3">
          <label id="sizeBox">사이즈<select name="size" id="sizeSel"></select></label>
          <label id="colorBox">색상<select name="color" id="colorSel"></select></label>
          <label>수량<input type="number" name="qty" min="1" max="20" value="<?php echo h($fv('qty', '1')); ?>"></label>
        </div>
      </div>
      <div>
        <h3>2. 디자인 스타일</h3>
        <div class="g-choices styles">
          <?php foreach ($styles as $i => $st): ?>
          <label class="g-choice"><input type="radio" name="style" value="<?php echo (int)$st['id']; ?>" <?php echo (int)$fv('style', $i === 0 ? $st['id'] : 0) === (int)$st['id'] ? 'checked' : ''; ?> required>
            <b><?php echo h($st['name']); ?></b><span><?php echo h($st['description']); ?></span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <h3>3. 강아지 사진 <small>(최대 5장 · 얼굴이 또렷하게 나온 사진이 좋아요)</small></h3>
        <label class="g-drop"><input type="file" name="photos[]" id="photoIn" accept="image/jpeg,image/png,image/webp" multiple required><span>여기를 눌러 사진 고르기</span></label>
        <div class="g-prev" id="photoPrev"></div>
      </div>
      <div>
        <h3>4. 원하는 내용</h3>
        <div class="row2">
          <label>강아지 이름<input type="text" name="dog_name" maxlength="20" value="<?php echo h($fv('dog_name', (string)$u['dog_name'])); ?>"></label>
          <label>함께 넣을 글씨<input type="text" name="text_on" maxlength="40" placeholder="예: KANU · since 2022 (없으면 비워 두세요)" value="<?php echo h($fv('text_on')); ?>"></label>
        </div>
        <label>요청 사항<textarea name="request" maxlength="1000" rows="4" placeholder="예: 혀 내민 사진으로, 등판에 크게, 배경은 하늘색이면 좋겠어요"><?php echo h($fv('request')); ?></textarea></label>
        <div class="row2">
          <label>이름<input type="text" name="contact_name" maxlength="30" value="<?php echo h($fv('contact_name')); ?>"></label>
          <label>연락받을 휴대폰<input type="tel" name="phone" maxlength="13" required placeholder="010-0000-0000" value="<?php echo h($fv('phone')); ?>"></label>
        </div>
        <p class="hint">휴대폰 번호는 디자이너 연락과, 다른 기기에서 이 요청을 찾을 때 써요. 요청만으로는 결제되지 않아요.</p>
      </div>
      <button type="submit" class="btn btn-primary lg">요청 보내기</button>
    </form>
    <?php endif; ?>
  </section>

  <section class="card" id="find">
    <h2>다른 기기에서 요청했나요?</h2>
    <form method="post" class="form row3 g-find">
      <?php echo csrf_field(); ?><input type="hidden" name="act" value="find">
      <label>주문 번호<input type="text" name="order_no" maxlength="20" placeholder="G261204-AB12" required></label>
      <label>요청할 때 적은 휴대폰<input type="tel" name="phone" maxlength="13" required></label>
      <button type="submit" class="btn btn-secondary">이 기기로 가져오기</button>
    </form>
  </section>
<?php unset($_SESSION['goods_form']); else: /* ---------------- 요청 하나 ---------------- */
    $thread = goods_thread($o['id']);
    $order = array_keys($S); $pos = array_search($o['status'], $order, true);
    $steps = array('new' => '접수', 'draft' => '시안', 'fixed' => '확정', 'pay' => '결제', 'making' => '제작', 'shipped' => '발송');
    $stepIdx = array('new' => 0, 'talk' => 0, 'draft' => 1, 'fixed' => 2, 'pay' => 3, 'paid' => 3, 'making' => 4, 'shipped' => 5, 'done' => 5, 'cancel' => -1);
    $cur = $stepIdx[$o['status']] ?? 0;
    $lastDraft = (int)val("SELECT MAX(msg_id) FROM dw_goods_files WHERE order_id = ? AND kind = 'draft'", array($o['id']));
?>
  <p><a href="goods.php" class="btn sm">← 내 요청 목록</a></p>
  <section class="card g-head">
    <div class="g-head-top">
      <div><p class="eyebrow"><?php echo h($o['order_no']); ?></p><h1><?php echo h($o['product_name']); ?> · <?php echo h($o['style_name']); ?></h1></div>
      <span class="g-st big st-<?php echo h($o['status']); ?>"><?php echo h(goods_status_name($o['status'])); ?></span>
    </div>
    <?php if ($o['status'] !== 'cancel'): ?>
    <ol class="g-bar"><?php $i = 0; foreach ($steps as $k => $label): ?><li class="<?php echo $i < $cur ? 'done' : ($i === $cur ? 'on' : ''); ?>"><?php echo h($label); ?></li><?php $i++; endforeach; ?></ol>
    <?php endif; ?>
    <p class="g-say"><?php echo h($S[$o['status']][1]); ?></p>
    <dl class="g-info">
      <?php foreach (array('강아지' => $o['dog_name'], '넣을 글씨' => $o['text_on'], '사이즈' => $o['size'], '색상' => $o['color'], '수량' => $o['qty'] . '개') as $k => $v): if ((string)$v === '') continue; ?>
      <div><dt><?php echo h($k); ?></dt><dd><?php echo h($v); ?></dd></div>
      <?php endforeach; ?>
      <?php if ((int)$o['price'] > 0): ?><div><dt>금액</dt><dd><?php echo nf($o['price']); ?>원 + 배송비 <?php echo nf($o['ship_fee']); ?>원 = <b><?php echo nf(goods_total($o)); ?>원</b></dd></div><?php endif; ?>
      <?php if ($o['tracking'] !== ''): ?><div><dt>운송장</dt><dd><?php echo h($o['courier'] . ' ' . $o['tracking']); ?></dd></div><?php endif; ?>
    </dl>
  </section>

  <?php if ($o['status'] === 'draft'): ?>
  <section class="card g-call">
    <p><b>시안이 마음에 드시나요?</b> 고칠 곳이 있으면 아래 대화창에 적어 주세요. 몇 번이든 고쳐 드려요.</p>
    <form method="post" data-confirm="이 시안으로 확정할까요? 확정하면 주소를 받아 결제를 안내해 드려요."><?php echo csrf_field(); ?><input type="hidden" name="act" value="confirm"><input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>"><button class="btn btn-primary">이 시안으로 확정</button></form>
  </section>
  <?php endif; ?>

  <?php if ($o['status'] === 'pay'): ?>
  <section class="card g-call" id="pay">
    <h2>결제 안내</h2>
    <p class="g-total">결제하실 금액 <b><?php echo nf(goods_total($o)); ?>원</b> <small>(상품 <?php echo nf($o['price']); ?>원 + 배송비 <?php echo nf($o['ship_fee']); ?>원)</small></p>
    <?php if (setting('goods_pay_info') !== ''): ?><div class="g-payinfo"><?php echo nl2br(h(setting('goods_pay_info'))); ?></div><?php else: ?><p class="hint">결제 방법은 대화창으로 안내해 드릴게요.</p><?php endif; ?>
    <form method="post" class="form row2 g-paid"><?php echo csrf_field(); ?><input type="hidden" name="act" value="paid"><input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
      <label>입금하신 분<input type="text" name="payer" maxlength="30" value="<?php echo h($o['payer'] !== '' ? $o['payer'] : $o['contact_name']); ?>" required></label>
      <button class="btn btn-primary">입금했어요</button></form>
  </section>
  <?php endif; ?>

  <section class="card g-talk" id="talk">
    <h2>디자이너와 대화</h2>
    <div class="g-thread">
      <?php foreach ($thread as $m): $mine = $m['sender'] === 'user'; ?>
      <div class="g-msg <?php echo h($m['sender']); ?><?php echo (int)$m['id'] === $lastDraft ? ' draft' : ''; ?>">
        <div class="g-bub">
          <?php if ($m['sender'] === 'admin'): ?><b class="g-who">디자이너</b><?php endif; ?>
          <?php if ((int)$m['id'] === $lastDraft): ?><span class="g-tag">최신 시안</span><?php endif; ?>
          <?php if ($m['body'] !== ''): ?><p><?php echo nl2br(h($m['body'])); ?></p><?php endif; ?>
          <?php if ($m['files']): ?><div class="g-pics"><?php foreach ($m['files'] as $f): ?><a href="<?php echo h(goods_file_url($f)); ?>" target="_blank" rel="noopener"><img src="<?php echo h(goods_file_url($f)); ?>" alt="<?php echo $f['kind'] === 'draft' ? '시안' : '올린 사진'; ?>" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
        </div>
        <small><?php echo h(substr($m['created_at'], 5, 11)); ?></small>
      </div>
      <?php endforeach; ?>
    </div>
    <?php if ($o['status'] !== 'cancel'): ?>
    <form method="post" enctype="multipart/form-data" class="form g-reply"><?php echo csrf_field(); ?><input type="hidden" name="act" value="reply"><input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
      <textarea name="body" maxlength="1000" rows="3" placeholder="디자이너에게 보낼 말 (예: 귀를 조금 더 크게 해 주세요)"></textarea>
      <div class="g-reply-btns"><label class="btn sm g-att"><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>사진 붙이기</label><span class="g-attn"></span><button class="btn btn-primary">보내기</button></div>
    </form>
    <?php endif; ?>
  </section>

  <?php if (goods_open_for_user($o) || $o['addr1'] !== ''): $edit = goods_open_for_user($o); ?>
  <section class="card" id="ship">
    <h2>받으실 곳</h2>
    <?php if ($edit): ?>
    <form method="post" class="form g-ship"><?php echo csrf_field(); ?><input type="hidden" name="act" value="ship"><input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>">
      <div class="row2"><label>받는 분<input type="text" name="contact_name" maxlength="30" value="<?php echo h($o['contact_name']); ?>" required></label>
        <label>휴대폰<input type="tel" name="contact_phone" maxlength="13" value="<?php echo h(goods_phone_fmt($o['contact_phone'])); ?>" required></label></div>
      <div class="row-zip"><label>우편번호<input type="text" name="zipcode" id="zip" maxlength="10" value="<?php echo h($o['zipcode']); ?>" readonly></label><button type="button" class="btn btn-secondary" id="zipBtn">주소 찾기</button></div>
      <label>주소<input type="text" name="addr1" id="addr1" maxlength="200" value="<?php echo h($o['addr1']); ?>" required></label>
      <label>상세 주소<input type="text" name="addr2" id="addr2" maxlength="120" value="<?php echo h($o['addr2']); ?>"></label>
      <label>배송 메모<input type="text" name="ship_memo" maxlength="120" value="<?php echo h($o['ship_memo']); ?>" placeholder="예: 문 앞에 놓아 주세요"></label>
      <button class="btn btn-primary">주소 저장</button>
    </form>
    <?php else: ?>
    <p><?php echo h($o['contact_name'] . ' · ' . goods_phone_fmt($o['contact_phone'])); ?><br><?php echo h(trim('(' . $o['zipcode'] . ') ' . $o['addr1'] . ' ' . $o['addr2'])); ?></p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (in_array($o['status'], array('new', 'talk', 'draft', 'fixed', 'pay'), true)): ?>
  <form method="post" class="g-cancel" data-confirm="이 요청을 취소할까요?"><?php echo csrf_field(); ?><input type="hidden" name="act" value="cancel"><input type="hidden" name="id" value="<?php echo (int)$o['id']; ?>"><button class="linkbtn">요청 취소</button></form>
  <?php endif; ?>
  <script src="https://t1.daumcdn.net/mapjsapi/bundle/postcode/prod/postcode.v2.js" async></script>
<?php endif; ?>
</div>
<script>
(function () {
  // 확인을 묻는 폼
  document.querySelectorAll('form[data-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); }); });
  // 상품을 고르면 사이즈·색상 목록을 바꾼다
  var form = document.getElementById('goodsForm');
  if (form) {
    var keep = { size: <?php echo json_encode(isset($fv) ? $fv('size') : ''); ?>, color: <?php echo json_encode(isset($fv) ? $fv('color') : ''); ?> };
    var fill = function (sel, box, list, cur) {
      sel.innerHTML = ''; box.style.display = list.length ? '' : 'none'; sel.required = !!list.length;
      list.forEach(function (v) { var o = document.createElement('option'); o.value = o.textContent = v; if (v === cur) o.selected = true; sel.appendChild(o); });
    };
    var sync = function () {
      var p = form.querySelector('input[name=product]:checked'); if (!p) return;
      var sp = function (s) { return (s || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean); };
      fill(document.getElementById('sizeSel'), document.getElementById('sizeBox'), sp(p.dataset.sizes), keep.size || 'L');
      fill(document.getElementById('colorSel'), document.getElementById('colorBox'), sp(p.dataset.colors), keep.color);
    };
    form.querySelectorAll('input[name=product]').forEach(function (r) { r.addEventListener('change', function () { keep = {}; sync(); }); });
    sync();
    var inp = document.getElementById('photoIn'), prev = document.getElementById('photoPrev');
    inp.addEventListener('change', function () {
      prev.innerHTML = '';
      if (inp.files.length > 5) { alert('사진은 5장까지 올릴 수 있어요.'); inp.value = ''; return; }
      Array.prototype.forEach.call(inp.files, function (f) { var im = document.createElement('img'); im.src = URL.createObjectURL(f); prev.appendChild(im); });
    });
    form.addEventListener('submit', function () { var b = form.querySelector('button[type=submit]'); b.disabled = true; b.textContent = '보내는 중…'; });
  }
  // 대화창: 붙인 사진 수 표시, 맨 아래로
  var att = document.querySelector('.g-att input'), attn = document.querySelector('.g-attn');
  if (att) att.addEventListener('change', function () { attn.textContent = att.files.length ? '사진 ' + att.files.length + '장' : ''; });
  var th = document.querySelector('.g-thread'); if (th) th.scrollTop = th.scrollHeight;
  // 주소 찾기 (다음 우편번호)
  var zb = document.getElementById('zipBtn');
  if (zb) zb.addEventListener('click', function () {
    if (!window.daum || !daum.Postcode) { alert('주소 찾기를 불러오는 중이에요. 잠시 뒤 다시 눌러 주세요.'); return; }
    new daum.Postcode({ oncomplete: function (d) {
      document.getElementById('zip').value = d.zonecode;
      document.getElementById('addr1').value = d.roadAddress || d.jibunAddress;
      document.getElementById('addr2').focus();
    } }).open();
  });
})();
</script>
<?php page_foot(); ?>
