<?php
/** 도그워크(DogWalk) 관리자 - 맞춤 굿즈: 요청 목록, 보호자와 대화(시안 보내기), 금액·상태·운송장, 상품·스타일, 설정 */
require __DIR__ . '/_layout.php';
require_once DW_ROOT . '/inc/goods.php';
$S = goods_statuses();
$tab = get('tab', 'orders'); $id = (int)get('id');

if (is_post()) {
    $act = post('act');
    if ($act === 'reply' || $act === 'status' || $act === 'info') {
        $o = row('SELECT * FROM dw_goods_orders WHERE id = ?', array((int)post('id')));
        if (!$o) { flash('요청을 찾지 못했습니다.', 'warn'); back('goods.php'); }
        $back = 'goods.php?id=' . $o['id'];
        if ($act === 'reply') {
            $text = cut(post('body'), 1000); $photos = goods_files_in('photos'); $draft = isset($_POST['as_draft']);
            if ($text === '' && !$photos) { flash('보낼 말이나 사진을 넣어 주세요.', 'warn'); back($back . '#talk'); }
            $paths = array(); $why = '';
            foreach ($photos as $f) { $r = goods_save_image($f, $o['id']); if ($r[0]) { $paths[] = $r[1]; } else { $why = $r[1]; } }
            if ($draft && !$paths) { flash('시안으로 보내려면 사진을 붙여 주세요.', 'warn'); back($back . '#talk'); }
            goods_msg($o, 'admin', $text, $paths, $draft ? 'draft' : 'photo');
            $to = $draft ? 'draft' : ($o['status'] === 'new' ? 'talk' : '');
            if ($to !== '' && in_array($o['status'], array('new', 'talk', 'draft', 'fixed'), true)) { q('UPDATE dw_goods_orders SET status = ? WHERE id = ?', array($to, $o['id'])); }
            q('UPDATE dw_goods_orders SET unread_admin = 0 WHERE id = ?', array($o['id']));
            goods_notify_user($o, $draft ? '시안이 도착했어요! 확인해 주세요.' : ($text !== '' ? $text : '디자이너가 사진을 보냈어요.'));
            flash(($draft ? '시안을 보냈습니다.' : '답장을 보냈습니다.') . ($why !== '' ? ' (' . $why . ')' : ''));
            back($back . '#talk');
        }
        if ($act === 'info') {                                      // 금액·배송비·운송장·메모
            $price = max(0, (int)preg_replace('/\D/', '', post('price'))); $fee = max(0, (int)preg_replace('/\D/', '', post('ship_fee')));
            q('UPDATE dw_goods_orders SET price = ?, ship_fee = ?, courier = ?, tracking = ?, admin_memo = ?, updated_at = ? WHERE id = ?',
                array($price, $fee, cut(post('courier'), 20), cut(post('tracking'), 40), cut(post('admin_memo'), 500), now(), $o['id']));
            flash('저장했습니다.');
            back($back);
        }
        if ($act === 'status') {
            $to = post('to');
            if (!isset($S[$to]) || $to === $o['status']) { back($back); }
            if ($to === 'pay' && goods_total($o) <= 0) { flash('결제 대기로 바꾸기 전에 금액을 정해 주세요.', 'warn'); back($back); }
            if ($to === 'shipped' && $o['tracking'] === '') { flash('발송으로 바꾸기 전에 운송장 번호를 적어 주세요.', 'warn'); back($back); }
            q('UPDATE dw_goods_orders SET status = ?, unread_admin = 0 WHERE id = ?', array($to, $o['id']));
            $say = array('pay' => '결제 금액 ' . nf(goods_total($o)) . '원을 안내해 드렸어요. 위쪽 [결제 안내]를 확인해 주세요.', 'paid' => '결제를 확인했어요. 곧 제작을 시작할게요!',
                'making' => '제작을 시작했어요.', 'shipped' => '보내 드렸어요! ' . trim($o['courier'] . ' ' . $o['tracking']), 'done' => '함께해 주셔서 고마워요. 산책할 때 꼭 입혀 주세요!',
                'cancel' => '요청이 취소되었어요.', 'fixed' => '시안이 확정되었어요. 받으실 주소를 적어 주세요.', 'draft' => '시안을 확인해 주세요.', 'talk' => '', 'new' => '');
            $o2 = $o; $o2['status'] = $to;
            if ($say[$to] !== '') { goods_msg($o2, 'admin', '[' . $S[$to][0] . '] ' . $say[$to]); goods_notify_user($o2, $say[$to]); }
            flash('상태를 "' . $S[$to][0] . '"(으)로 바꿨습니다.');
            back($back);
        }
    }
    if ($act === 'product' || $act === 'style') {                    // 상품·스타일 추가/수정/삭제
        $tb = $act === 'product' ? 'dw_goods_products' : 'dw_goods_styles'; $rid = (int)post('rid');
        if (post('del') === '1' && $rid) { q("DELETE FROM $tb WHERE id = ?", array($rid)); flash('지웠습니다.'); back('goods.php?tab=items'); }
        $nm = cut(post('name'), 40);
        if ($nm === '') { flash('이름을 적어 주세요.', 'warn'); back('goods.php?tab=items'); }
        $on = isset($_POST['is_active']) ? 1 : 0; $sort = (int)post('sort');
        if ($act === 'product') {
            $vals = array($nm, cut(post('description'), 300), max(0, (int)preg_replace('/\D/', '', post('price'))), cut(post('sizes'), 120), cut(post('colors'), 160), $on, $sort);
            if ($rid) { q('UPDATE dw_goods_products SET name = ?, description = ?, price = ?, sizes = ?, colors = ?, is_active = ?, sort = ? WHERE id = ?', array_merge($vals, array($rid))); }
            else { q('INSERT INTO dw_goods_products (name, description, price, sizes, colors, is_active, sort) VALUES (?, ?, ?, ?, ?, ?, ?)', $vals); }
        } else {
            $vals = array($nm, cut(post('description'), 200), $on, $sort);
            if ($rid) { q('UPDATE dw_goods_styles SET name = ?, description = ?, is_active = ?, sort = ? WHERE id = ?', array_merge($vals, array($rid))); }
            else { q('INSERT INTO dw_goods_styles (name, description, is_active, sort) VALUES (?, ?, ?, ?)', $vals); }
        }
        flash('저장했습니다.');
        back('goods.php?tab=items');
    }
    if ($act === 'settings') {
        save_settings_from_post(array('goods_on' => array('bool'), 'goods_name' => array('text', 20), 'goods_intro' => array('text', 400), 'goods_pay_info' => array('text', 600),
            'goods_ship_fee' => array('int', 0, 100000), 'goods_free_ship' => array('int', 0, 10000000), 'goods_daily' => array('int', 0, 100)));
        if (setting('goods_name', '') === '') { set_setting('goods_name', '맞춤 굿즈'); }
        flash('설정을 저장했습니다.');
        back('goods.php?tab=settings');
    }
    back('goods.php');
}

$tabs = array('orders' => '요청', 'items' => '상품 · 스타일', 'settings' => '설정');
admin_head('맞춤 굿즈', 'goods.php', '보호자가 강아지 사진을 올려 옷·가방 제작을 요청합니다. 대화로 시안을 주고받고, 확정되면 금액을 정해 [결제 대기]로 바꾸세요. 입금을 확인하면 [결제 확인] → [제작 중] → 운송장을 적고 [발송]. 사진은 data/goods 에 보관되며 본인과 관리자만 볼 수 있습니다.');
?>
<div class="toolbar"><?php foreach ($tabs as $k => $v): ?><a class="b <?php echo $k === $tab && !$id ? 'pri' : ''; ?>" href="goods.php?tab=<?php echo $k; ?>"><?php echo $v; ?></a><?php endforeach; ?>
  <a class="b" href="<?php echo h(url('goods.php')); ?>" target="_blank" rel="noopener">보호자 화면 보기</a></div>
<style>
.gd-grid { display: grid; grid-template-columns: 360px 1fr; gap: 16px; align-items: start; } @media (max-width: 1000px) { .gd-grid { grid-template-columns: 1fr; } }
.gd-thread { display: grid; gap: 10px; max-height: 620px; overflow-y: auto; padding: 4px; margin-bottom: 12px; background: #f7f8fa; border-radius: 10px; }
.gd-m { display: grid; justify-items: start; gap: 2px; } .gd-m.admin { justify-items: end; } .gd-m small { font-size: 11px; color: #7a8493; }
.gd-b { max-width: 80%; background: #fff; border: 1px solid #e3e7ec; border-radius: 12px; padding: 10px 12px; display: grid; gap: 6px; font-size: 14px; white-space: pre-wrap; }
.gd-m.admin .gd-b { background: #141413; color: #fff; border-color: #141413; } .gd-pics { display: flex; flex-wrap: wrap; gap: 6px; } .gd-pics img { width: 140px; height: 140px; object-fit: cover; border-radius: 8px; display: block; background: #ddd; }
.gd-pics a { position: relative; } .gd-pics .dl { position: absolute; right: 4px; bottom: 4px; font-size: 11px; background: rgba(0,0,0,.6); color: #fff; border-radius: 6px; padding: 1px 6px; text-decoration: none; }
.gd-draft { font-size: 11px; font-weight: 700; color: #b23a00; } .gd-dl { display: grid; grid-template-columns: 90px 1fr; gap: 4px 10px; font-size: 13px; margin: 0; } .gd-dl dt { color: #7a8493; } .gd-dl dd { margin: 0; font-weight: 600; word-break: break-all; }
.gd-sts { display: flex; flex-wrap: wrap; gap: 6px; } .gd-sts .on { background: #141413; color: #fff; } textarea { width: 100%; font: inherit; padding: 8px; border: 1px solid #cfd5dc; border-radius: 8px; }
.gd-new { color: #fff; background: #cf4500; border-radius: 999px; padding: 1px 7px; font-size: 11px; font-weight: 700; }
</style>
<?php
if ($id):                                                           /* ---------------- 요청 하나 ---------------- */
    $o = row('SELECT o.*, u.nickname, u.username FROM dw_goods_orders o LEFT JOIN dw_users u ON u.id = o.user_id WHERE o.id = ?', array($id));
    if (!$o): echo '<div class="card">요청을 찾지 못했습니다.</div>';
    else:
        if ((int)$o['unread_admin'] > 0) { q('UPDATE dw_goods_orders SET unread_admin = 0 WHERE id = ?', array($o['id'])); }
        $thread = goods_thread($o['id']);
        $hid = csrf_field() . '<input type="hidden" name="id" value="' . (int)$o['id'] . '">';
        $canned = array('사진 잘 받았어요! 시안 만들어서 곧 보내 드릴게요.', '강아지 얼굴이 더 또렷한 사진이 있으면 한 장 더 보내 주시겠어요?', '수정한 시안 보내 드려요. 마음에 드시면 [이 시안으로 확정]을 눌러 주세요.',
            '받으실 주소를 적어 주시면 결제 금액을 안내해 드릴게요.', '입금 확인했어요. 제작 들어갑니다!');
?>
<p><a class="b" href="goods.php">← 목록</a></p>
<div class="gd-grid">
  <div>
    <div class="card">
      <h2><?php echo h($o['order_no']); ?> <span class="badge"><?php echo h(goods_status_name($o['status'])); ?></span></h2>
      <dl class="gd-dl">
        <dt>상품</dt><dd><?php echo h($o['product_name'] . ($o['size'] !== '' ? ' · ' . $o['size'] : '') . ($o['color'] !== '' ? ' · ' . $o['color'] : '') . ' × ' . $o['qty']); ?></dd>
        <dt>스타일</dt><dd><?php echo h($o['style_name']); ?></dd>
        <dt>강아지</dt><dd><?php echo h($o['dog_name'] ?: '-'); ?></dd><dt>넣을 글씨</dt><dd><?php echo h($o['text_on'] ?: '-'); ?></dd>
        <dt>보호자</dt><dd><?php echo h(($o['contact_name'] ?: $o['nickname']) . ' · ' . goods_phone_fmt($o['contact_phone'])); ?></dd>
        <dt>받을 곳</dt><dd><?php echo $o['addr1'] !== '' ? h('(' . $o['zipcode'] . ') ' . $o['addr1'] . ' ' . $o['addr2']) . ($o['ship_memo'] !== '' ? '<br><small>' . h($o['ship_memo']) . '</small>' : '') : '<span class="hint">아직 안 적음</span>'; ?></dd>
        <dt>입금자</dt><dd><?php echo h($o['payer'] ?: '-'); ?></dd><dt>요청일</dt><dd><?php echo h(substr($o['created_at'], 0, 16)); ?></dd>
      </dl>
    </div>
    <div class="card"><h2>상태 바꾸기</h2>
      <form method="post" class="gd-sts"><?php echo $hid; ?><input type="hidden" name="act" value="status">
        <?php foreach ($S as $k => $v): ?><button class="b sm <?php echo $k === $o['status'] ? 'on' : ''; ?>" name="to" value="<?php echo $k; ?>" <?php echo $k === 'cancel' ? 'data-confirm="이 요청을 취소할까요?"' : ''; ?>><?php echo h($v[0]); ?></button><?php endforeach; ?>
      </form>
      <p class="hint">바꾸면 보호자 대화창에 안내가 남고, 알림을 켠 기기에는 푸시가 갑니다. [시안 확인]은 아래에서 시안을 보내면 자동으로 바뀝니다.</p>
    </div>
    <div class="card"><h2>금액 · 배송</h2>
      <form method="post" class="f"><?php echo $hid; ?><input type="hidden" name="act" value="info">
        <div class="row"><label>상품 금액<input type="text" name="price" value="<?php echo (int)$o['price']; ?>"></label><label>배송비<input type="text" name="ship_fee" value="<?php echo (int)$o['ship_fee']; ?>"></label></div>
        <p class="hint">결제 금액: <b><?php echo nf(goods_total($o)); ?>원</b> (요청 때 상품 가격 × 수량으로 채워 둡니다. 디자인에 따라 고치세요)</p>
        <div class="row"><label>택배사<input type="text" name="courier" maxlength="20" value="<?php echo h($o['courier']); ?>" placeholder="CJ대한통운"></label><label>운송장 번호<input type="text" name="tracking" maxlength="40" value="<?php echo h($o['tracking']); ?>"></label></div>
        <label>관리자 메모 <small>(보호자에게 안 보임)</small><textarea name="admin_memo" rows="3" maxlength="500"><?php echo h($o['admin_memo']); ?></textarea></label>
        <div><button class="b pri">저장</button></div></form>
    </div>
  </div>
  <div class="card" id="talk"><h2>대화</h2>
    <div class="gd-thread">
      <?php foreach ($thread as $m): ?>
      <div class="gd-m <?php echo h($m['sender']); ?>"><div class="gd-b"><?php
        $isDraft = false; foreach ($m['files'] as $f) { if ($f['kind'] === 'draft') { $isDraft = true; } }
        if ($isDraft) { echo '<span class="gd-draft">시안</span>'; }
        if ($m['body'] !== '') { echo h($m['body']); }
        if ($m['files']) { echo '<div class="gd-pics">'; foreach ($m['files'] as $f) { echo '<a href="' . h(goods_file_url($f)) . '" target="_blank" rel="noopener"><img src="' . h(goods_file_url($f)) . '" alt="" loading="lazy"><span class="dl" onclick="event.preventDefault();location.href=\'' . h(goods_file_url($f)) . '&dl=1\'">원본</span></a>'; } echo '</div>'; }
      ?></div><small><?php echo $m['sender'] === 'admin' ? '관리자' : '보호자'; ?> · <?php echo h(substr($m['created_at'], 5, 11)); ?></small></div>
      <?php endforeach; ?>
    </div>
    <?php if ($o['status'] !== 'cancel'): ?>
    <form method="post" enctype="multipart/form-data" class="f"><?php echo $hid; ?><input type="hidden" name="act" value="reply">
      <label>자주 쓰는 말 <select onchange="if(this.value){var t=this.form.body;t.value=(t.value?t.value+'\n':'')+this.value;this.value='';}"><option value="">고르면 아래에 넣어 줍니다</option><?php foreach ($canned as $c): ?><option><?php echo h($c); ?></option><?php endforeach; ?></select></label>
      <textarea name="body" rows="4" maxlength="1000" placeholder="보호자에게 보낼 말"></textarea>
      <div class="row"><label>사진 붙이기 <small>(여러 장)</small><input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple></label>
        <label style="align-self:end;display:flex;gap:6px;align-items:center;font-weight:600"><input type="checkbox" name="as_draft"> 시안으로 보내기 <small>(상태가 [시안 확인]으로 바뀜)</small></label></div>
      <div><button class="b pri">보내기</button></div>
    </form>
    <?php endif; ?>
  </div>
</div>
<script>document.querySelectorAll('[data-confirm]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.getAttribute('data-confirm')))e.preventDefault();});});var t=document.querySelector('.gd-thread');if(t)t.scrollTop=t.scrollHeight;</script>
<?php endif;
elseif ($tab === 'items'):                                          /* ---------------- 상품 · 스타일 ---------------- */
    $products = goods_products(true); $styles = goods_styles(true);
?>
<div class="card"><h2>상품 <small class="hint">사이즈·색상은 쉼표로 구분 (비우면 고르지 않음)</small></h2>
  <div class="table-wrap"><table><thead><tr><th>이름</th><th>설명</th><th>가격</th><th>사이즈</th><th>색상</th><th>보임</th><th>순서</th><th></th></tr></thead><tbody>
  <?php foreach (array_merge($products, array(array('id' => 0, 'name' => '', 'description' => '', 'price' => '', 'sizes' => '', 'colors' => '', 'is_active' => 1, 'sort' => count($products) + 1))) as $p): $fid = 'p' . (int)$p['id']; ?>
    <tr><td><input form="<?php echo $fid; ?>" type="text" name="name" maxlength="40" value="<?php echo h($p['name']); ?>" placeholder="새 상품"></td>
      <td><input form="<?php echo $fid; ?>" type="text" name="description" maxlength="300" value="<?php echo h($p['description']); ?>"></td>
      <td><input form="<?php echo $fid; ?>" type="text" name="price" value="<?php echo h($p['price']); ?>" style="width:90px"></td>
      <td><input form="<?php echo $fid; ?>" type="text" name="sizes" maxlength="120" value="<?php echo h($p['sizes']); ?>"></td>
      <td><input form="<?php echo $fid; ?>" type="text" name="colors" maxlength="160" value="<?php echo h($p['colors']); ?>"></td>
      <td><input form="<?php echo $fid; ?>" type="checkbox" name="is_active" <?php echo $p['is_active'] ? 'checked' : ''; ?>></td>
      <td><input form="<?php echo $fid; ?>" type="number" name="sort" value="<?php echo (int)$p['sort']; ?>" style="width:60px"></td>
      <td><form method="post" id="<?php echo $fid; ?>" class="acts"><?php echo csrf_field(); ?><input type="hidden" name="act" value="product"><input type="hidden" name="rid" value="<?php echo (int)$p['id']; ?>">
        <button class="b sm pri"><?php echo $p['id'] ? '저장' : '추가'; ?></button><?php if ($p['id']): ?> <button class="b sm danger" name="del" value="1" data-confirm="이 상품을 지울까요?">삭제</button><?php endif; ?></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<div class="card"><h2>디자인 스타일</h2>
  <div class="table-wrap"><table><thead><tr><th>이름</th><th>설명</th><th>보임</th><th>순서</th><th></th></tr></thead><tbody>
  <?php foreach (array_merge($styles, array(array('id' => 0, 'name' => '', 'description' => '', 'is_active' => 1, 'sort' => count($styles) + 1))) as $s): $fid = 's' . (int)$s['id']; ?>
    <tr><td><input form="<?php echo $fid; ?>" type="text" name="name" maxlength="40" value="<?php echo h($s['name']); ?>" placeholder="새 스타일"></td>
      <td><input form="<?php echo $fid; ?>" type="text" name="description" maxlength="200" value="<?php echo h($s['description']); ?>"></td>
      <td><input form="<?php echo $fid; ?>" type="checkbox" name="is_active" <?php echo $s['is_active'] ? 'checked' : ''; ?>></td>
      <td><input form="<?php echo $fid; ?>" type="number" name="sort" value="<?php echo (int)$s['sort']; ?>" style="width:60px"></td>
      <td><form method="post" id="<?php echo $fid; ?>" class="acts"><?php echo csrf_field(); ?><input type="hidden" name="act" value="style"><input type="hidden" name="rid" value="<?php echo (int)$s['id']; ?>">
        <button class="b sm pri"><?php echo $s['id'] ? '저장' : '추가'; ?></button><?php if ($s['id']): ?> <button class="b sm danger" name="del" value="1" data-confirm="이 스타일을 지울까요?">삭제</button><?php endif; ?></form></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<script>document.querySelectorAll('[data-confirm]').forEach(function(b){b.addEventListener('click',function(e){if(!confirm(b.getAttribute('data-confirm')))e.preventDefault();});});</script>
<?php
elseif ($tab === 'settings'):                                       /* ---------------- 설정 ---------------- */
    $G = settings_all();
?>
<div class="card" style="max-width:760px"><h2>설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="settings">
    <label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="goods_on" <?php echo $G['goods_on'] === '1' ? 'checked' : ''; ?>> 요청 받기 <small>(끄면 메뉴와 첫 화면 소개가 숨겨집니다)</small></label>
    <label>이름<input type="text" name="goods_name" maxlength="20" value="<?php echo h($G['goods_name']); ?>"></label>
    <label>소개 글<textarea name="goods_intro" rows="3" maxlength="400"><?php echo h($G['goods_intro']); ?></textarea></label>
    <label>결제 안내 <small>(결제 대기 단계에서 보호자에게 보임. 예: 국민은행 000-00-0000 홍길동 / 3일 안에 입금해 주세요)</small><textarea name="goods_pay_info" rows="4" maxlength="600"><?php echo h($G['goods_pay_info']); ?></textarea></label>
    <div class="row"><label>배송비(원)<input type="number" name="goods_ship_fee" min="0" value="<?php echo h($G['goods_ship_fee']); ?>"></label>
      <label>무료 배송 기준(원) <small>0 = 없음</small><input type="number" name="goods_free_ship" min="0" value="<?php echo h($G['goods_free_ship']); ?>"></label>
      <label>한 기기 하루 요청 수 <small>0 = 제한 없음</small><input type="number" name="goods_daily" min="0" max="100" value="<?php echo h($G['goods_daily']); ?>"></label></div>
    <div><button class="b pri">저장</button></div></form>
</div>
<?php
else:                                                               /* ---------------- 요청 목록 ---------------- */
    $st = get('st'); $kw = get('q'); $page = max(1, (int)get('page', 1)); $per = 30;
    $where = array('1'); $arg = array();
    if (isset($S[$st])) { $where[] = 'status = ?'; $arg[] = $st; } elseif ($st === 'open') { $where[] = "status NOT IN ('done','cancel')"; }
    if ($kw !== '') { $where[] = '(order_no LIKE ? OR contact_name LIKE ? OR contact_phone LIKE ? OR dog_name LIKE ?)'; $l = '%' . $kw . '%'; array_push($arg, $l, $l, $l, $l); }
    $w = implode(' AND ', $where);
    $total = (int)val("SELECT COUNT(*) FROM dw_goods_orders WHERE $w", $arg);
    $list = rows("SELECT * FROM dw_goods_orders WHERE $w ORDER BY (unread_admin > 0 OR status = 'new') DESC, updated_at DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
    $cnt = array(); foreach (rows('SELECT status, COUNT(*) c FROM dw_goods_orders GROUP BY status') as $r) { $cnt[$r['status']] = (int)$r['c']; }
?>
<div class="toolbar">
  <a class="b <?php echo $st === '' ? 'pri' : ''; ?>" href="goods.php">전체</a><a class="b <?php echo $st === 'open' ? 'pri' : ''; ?>" href="goods.php?st=open">진행 중</a>
  <?php foreach ($S as $k => $v): if (empty($cnt[$k])) continue; ?><a class="b <?php echo $st === $k ? 'pri' : ''; ?>" href="goods.php?st=<?php echo $k; ?>"><?php echo h($v[0]); ?> <?php echo $cnt[$k]; ?></a><?php endforeach; ?>
  <form method="get"><input type="hidden" name="st" value="<?php echo h($st); ?>"><input type="search" name="q" value="<?php echo h($kw); ?>" placeholder="주문번호, 이름, 휴대폰, 강아지"><button class="b">검색</button></form>
</div>
<div class="card"><div class="table-wrap"><table>
<thead><tr><th>주문 번호</th><th>상품</th><th>스타일</th><th>강아지</th><th>보호자</th><th>상태</th><th class="num">금액</th><th>최근</th></tr></thead><tbody>
<?php if (!$list): ?><tr><td colspan="8" class="hint">아직 요청이 없습니다.</td></tr><?php endif; ?>
<?php foreach ($list as $o): ?>
<tr onclick="location.href='goods.php?id=<?php echo (int)$o['id']; ?>'" style="cursor:pointer">
  <td><a href="goods.php?id=<?php echo (int)$o['id']; ?>"><?php echo h($o['order_no']); ?></a> <?php if ((int)$o['unread_admin'] > 0): ?><span class="gd-new">새 <?php echo (int)$o['unread_admin']; ?></span><?php endif; ?></td>
  <td><?php echo h($o['product_name'] . ($o['size'] !== '' ? ' ' . $o['size'] : '') . ' × ' . $o['qty']); ?></td><td><?php echo h($o['style_name']); ?></td><td><?php echo h($o['dog_name'] ?: '-'); ?></td>
  <td><?php echo h(($o['contact_name'] ?: '-') . ' · ' . goods_phone_fmt($o['contact_phone'])); ?></td>
  <td><?php echo badge(goods_status_name($o['status']), in_array($o['status'], array('new', 'fixed', 'pay'), true) ? 'no' : (in_array($o['status'], array('done', 'shipped'), true) ? 'ok' : '')); ?></td>
  <td class="num"><?php echo nf(goods_total($o)); ?></td><td><?php echo h(substr($o['updated_at'], 5, 11)); ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php echo function_exists('pager') ? pager($total, $per, $page, array('st' => $st, 'q' => $kw)) : ''; ?>
</div>
<?php endif; admin_foot(); ?>
