<?php
/** 애견상점 관리: 포인트 상점 — 가상 모자·얼굴·목 물건·간식을 회원이 포인트로 사는 곳입니다.
 *   - 강아지 몸에 입히는 옷은 [옷 올리기] 에서 한 벌만 올리면 모든 강아지가 입습니다
 *   - 실제 쇼핑몰 상품(링크로만 연결)은 [쇼핑몰 상품] 화면(admin/mall.php)에서 하나씩 올립니다 */
require __DIR__ . '/_layout.php';
$slots = array('head' => '모자 (머리에 쓴다)', 'face' => '얼굴 (눈 앞에 쓴다)', 'neck' => '목 (목에 두른다)');
$kinds = array('wear' => '입는 물건 (모자·얼굴·목)', 'treat' => '간식');

/** 폼에서 받은 값을 DB 에 넣을 값으로 다듬는다 (포인트 상점 물건: 입는 물건·간식) */
function item_fields($slots)
{
    $kind = post('kind') === 'treat' ? 'treat' : 'wear';
    return array(
        'kind' => $kind,
        'slot' => $kind === 'wear' ? (isset($slots[post('slot')]) ? post('slot') : 'head') : '',
        'name' => cut(post('name'), 60), 'description' => cut(post('description'), 200),
        'price' => clampi(post('price'), 0, 1000000),
        'amount' => $kind === 'treat' ? clampi(post('amount'), 0, 100) : 0,
        'fit_scale' => $kind === 'wear' ? round(clampf(post('fit_scale'), 0.1, 5), 2) : 1,
        'off_x' => $kind === 'wear' ? round(clampf(post('off_x'), -5, 5), 2) : 0, 'off_y' => $kind === 'wear' ? round(clampf(post('off_y'), -5, 5), 2) : 0, 'off_z' => $kind === 'wear' ? round(clampf(post('off_z'), -5, 5), 2) : 0,
        'rot' => $kind === 'wear' ? clampi(post('rot'), -180, 180) : 0, 'sort' => clampi(post('sort'), 0, 9999),
    );
}
if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    if ($act === 'base') {
        save_settings_from_post(array('shop_on' => array('bool'), 'shop_name' => array('text', 40)));
        flash('상점 설정을 저장했습니다.');
    } elseif ($act === 'add' || ($act === 'edit' && ($it = row("SELECT * FROM dw_items WHERE id = ? AND NOT (kind = 'wear' AND slot = 'body') AND kind <> 'link'", array($id))))) {
        $f = item_fields($slots);
        $ok = true;
        if ($f['name'] === '') { flash('이름을 적어 주세요.', 'warn'); $ok = false; }
        $model = $act === 'edit' ? $it['model_path'] : '';
        $thumb = $act === 'edit' ? $it['thumb_path'] : '';
        if ($ok && !empty($_FILES['model']['name'])) {
            $up = upload_to('model', 'uploads/items', array('glb'), 20);
            if ($up[0]) { if ($act === 'edit' && strpos($model, 'uploads/') === 0) { remove_upload($model); } $model = $up[1]; } else { flash('모델: ' . $up[1], 'warn'); $ok = false; }
        }
        if ($ok && !empty($_FILES['thumb']['name'])) {
            $tu = upload_to('thumb', 'uploads/items', array('jpg', 'jpeg', 'png', 'webp'), 3);
            if ($tu[0] && @getimagesize(DW_ROOT . '/' . $tu[1])) { if ($act === 'edit' && strpos($thumb, 'uploads/') === 0) { remove_upload($thumb); } $thumb = $tu[1]; }
            else { if ($tu[0]) { remove_upload($tu[1]); } flash('사진: ' . ($tu[0] ? '이미지 파일이 아닙니다.' : $tu[1]), 'warn'); $ok = false; }
        }
        if ($ok && $f['kind'] === 'wear' && $model === '') { flash('입는 물건은 3D 모델(GLB)을 올려 주세요.', 'warn'); $ok = false; }
        if ($ok && $f['kind'] !== 'wear') { if ($model !== '' && strpos($model, 'uploads/') === 0) { remove_upload($model); } $model = ''; }
        if ($ok) {
            $vals = array($f['kind'], $f['slot'], $f['name'], $f['description'], $model, $thumb, $f['price'], $f['amount'],
                $f['fit_scale'], $f['off_x'], $f['off_y'], $f['off_z'], $f['rot'], $f['sort']);
            if ($act === 'add') {
                $vals[] = now();
                q("INSERT INTO dw_items (kind, slot, name, description, model_path, thumb_path, price, amount, buy_url, section, mall_price, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, '', 'point', '', ?, ?, ?, ?, ?, ?, 1, ?)", $vals);
                flash($f['name'] . '을(를) 포인트 상점에 놓았습니다.');
            } else {
                $vals[] = $id;
                q('UPDATE dw_items SET kind = ?, slot = ?, name = ?, description = ?, model_path = ?, thumb_path = ?, price = ?, amount = ?, fit_scale = ?, off_x = ?, off_y = ?, off_z = ?, rot = ?, sort = ? WHERE id = ?', $vals);
                flash($f['name'] . '을(를) 고쳤습니다.');
            }
        }
    } elseif ($it = row("SELECT * FROM dw_items WHERE id = ? AND kind <> 'link'", array($id))) {
        if ($act === 'toggle') { q('UPDATE dw_items SET is_active = 1 - is_active WHERE id = ?', array($id)); flash($it['name'] . ' 공개 상태를 바꿨습니다.'); }
        elseif ($act === 'delete') { shop_item_delete($it); flash($it['name'] . '을(를) 지웠습니다.'); }
    }
    back('shop.php');
}
$S = settings_all();
$list = rows("SELECT i.*, (SELECT COUNT(*) FROM dw_user_items ui WHERE ui.item_id = i.id) sold FROM dw_items i WHERE i.kind <> 'link' ORDER BY i.sort, i.id");
$mallN = (int)val("SELECT COUNT(*) FROM dw_items WHERE kind = 'link'");
$mallOn = (int)val("SELECT COUNT(*) FROM dw_items WHERE kind = 'link' AND is_active = 1");

admin_head('애견상점', 'shop.php', '여기는 <b>포인트 상점</b>입니다. 가상 모자·안경·목도리·간식을 회원이 <b>포인트로</b> 사는 곳이에요. 강아지에게 입히는 <b>옷</b>은 <a href="dress.php">옷 올리기</a>에서 한 벌만 올리면 모든 강아지가 입습니다. 실제 쇼핑몰 상품(링크로만 연결)은 <a href="mall.php">쇼핑몰 상품</a>에서 하나씩 올려 주세요. 서버 업로드 한도: ' . h(ini_get('upload_max_filesize')));
?>
<div class="card"><h2>상점 설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="base">
    <div class="row">
      <label class="check"><input type="checkbox" name="shop_on" <?php echo $S['shop_on'] === '1' ? 'checked' : ''; ?>> 산책길에 애견상점 세우기</label>
      <label>가게 이름 <small>간판과 상점 창 제목에 나옵니다</small><input type="text" name="shop_name" maxlength="40" value="<?php echo h($S['shop_name']); ?>"></label>
    </div>
    <div><button class="b pri">저장</button></div></form>
  <p class="hint">가게는 코스마다 한 곳, 길가에 작은 가게로 자동으로 자리를 잡습니다 (모델 파일을 읽지 않아 바로 나타납니다). 카페처럼 문 앞 초록 표시에 서서 [들어가기] 를 누르면 포인트 상점이 열립니다. 게임 화면의 [상점] 단추는 이 포인트 상점(가상 옷·모자·악세서리·간식)을, [쇼핑몰] 단추는 <a href="mall.php">쇼핑몰 상품</a>(실제 쇼핑몰 링크)을 어디서든 바로 엽니다.</p>
</div>
<?php
/** 포인트 상점 물건 폼 (놓기·고치기 공용). 종류에 따라 필요한 칸만 보인다 */
$pform = function ($it) use ($slots, $kinds) {
    $v = function ($k, $d) use ($it) { return h($it ? $it[$k] : $d); };
    $kind = $it ? $it['kind'] : 'wear'; ?>
  <div class="row">
    <label>종류<select name="kind"><?php foreach ($kinds as $k => $n): ?><option value="<?php echo $k; ?>" <?php echo $kind === $k ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select></label>
    <label data-kind="wear">입는 자리<select name="slot"><?php foreach ($slots as $k => $n): ?><option value="<?php echo $k; ?>" <?php echo ($it ? $it['slot'] : 'head') === $k ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select></label>
    <label>이름<input type="text" name="name" maxlength="60" value="<?php echo $v('name', ''); ?>" required></label>
    <label>값 (포인트) <small>0 이면 무료</small><input type="number" name="price" min="0" max="1000000" value="<?php echo $v('price', '300'); ?>"></label>
    <label data-kind="treat">간식 개수 <small>한 번 사면 늘어나는 수</small><input type="number" name="amount" min="0" max="100" value="<?php echo $v('amount', '10'); ?>"></label>
    <label>순서<input type="number" name="sort" min="0" max="9999" value="<?php echo $v('sort', '100'); ?>"></label>
  </div>
  <div class="row">
    <label>설명<input type="text" name="description" maxlength="200" value="<?php echo $v('description', ''); ?>"></label>
  </div>
  <div class="row">
    <label data-kind="wear">3D 모델 (GLB) <small>20MB 까지<?php echo $it && $it['model_path'] !== '' ? ' · 새로 고르면 바뀝니다' : ''; ?></small><input type="file" name="model" accept=".glb"></label>
    <label>사진 <small>jpg, png, webp · 상점 카드에 쓰입니다<?php echo $it && $it['thumb_path'] !== '' ? ' · 새로 고르면 바뀝니다' : ''; ?></small><input type="file" name="thumb" accept=".jpg,.jpeg,.png,.webp"></label>
  </div>
  <div class="row" data-kind="wear">
    <label>크기 <small>1 = 강아지에 맞춰 잰 크기. 커 보이면 줄이세요</small><input type="number" name="fit_scale" step="0.05" min="0.1" max="5" value="<?php echo $v('fit_scale', '1.00'); ?>"></label>
    <label>좌우 옮기기<input type="number" name="off_x" step="0.05" min="-5" max="5" value="<?php echo $v('off_x', '0'); ?>"></label>
    <label>위아래 옮기기 <small>모자가 떠 보이면 -0.3 처럼 내립니다</small><input type="number" name="off_y" step="0.05" min="-5" max="5" value="<?php echo $v('off_y', '0'); ?>"></label>
    <label>앞뒤 옮기기<input type="number" name="off_z" step="0.05" min="-5" max="5" value="<?php echo $v('off_z', '0'); ?>"></label>
    <label>돌리기 (도)<input type="number" name="rot" step="5" min="-180" max="180" value="<?php echo $v('rot', '0'); ?>"></label>
  </div>
<?php };
$kindName = array('wear' => '입는 물건', 'treat' => '간식');
$thumbImg = function ($it) {
    if (model_file_ok($it['thumb_path'])) { echo '<img src="' . h(url($it['thumb_path'])) . '" alt="" style="width:64px;height:64px;object-fit:contain;display:block">'; }
    else { echo badge('사진 없음', ''); }
};
$rowActs = function ($it, $edit, $confirm) { ?>
  <div class="acts"><?php echo $edit; ?>
    <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
      <button class="b sm" name="act" value="toggle"><?php echo $it['is_active'] ? '숨기기' : '공개'; ?></button>
      <button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($it['name'] . '을(를) 지울까요?' . $confirm); ?>">삭제</button></form></div>
<?php };
?>
<div class="card"><h2>포인트 상점 <small class="hint"><?php echo count($list); ?>개 · 회원이 포인트로 삽니다</small></h2>
  <div class="table-wrap"><table><thead><tr><th>사진</th><th>이름</th><th>종류</th><th class="num">값</th><th class="num">판 수</th><th>공개</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($list as $it): $garment = $it['kind'] === 'wear' && $it['slot'] === 'body'; ?>
  <tr>
    <td><?php $thumbImg($it); ?></td>
    <td><b><?php echo h($it['name']); ?></b><br><span class="hint"><?php echo h($it['description']); ?></span><?php if ($it['kind'] === 'wear' && !$garment && !model_file_ok($it['model_path'])): ?><br><?php echo badge('모델 없음', 'no'); ?><?php endif; ?></td>
    <td><?php echo $garment ? '옷' : h($kindName[$it['kind']]); ?><?php if ($it['kind'] === 'wear'): ?><br><span class="hint"><?php echo h($garment ? '모든 강아지 몸에 입힌다' : (isset($slots[$it['slot']]) ? $slots[$it['slot']] : $it['slot'])); ?></span><?php elseif ($it['kind'] === 'treat'): ?><br><span class="hint">간식 +<?php echo (int)$it['amount']; ?></span><?php endif; ?></td>
    <td class="num"><?php echo (int)$it['price'] > 0 ? nf($it['price']) . 'P' : '무료'; ?></td>
    <td class="num"><?php echo nf($it['sold']); ?></td>
    <td><?php echo $it['is_active'] ? badge('공개', 'ok') : badge('숨김', 'no'); ?></td>
    <td><?php $rowActs($it, $garment ? '<a class="b sm pri" href="dress.php?id=' . (int)$it['id'] . '">수정</a>' : '<button type="button" class="b sm pri" data-open="#i' . (int)$it['id'] . '">수정</button>', ' 이 물건을 산 회원의 기록도 함께 지워집니다.'); ?></td>
  </tr>
  <?php if (!$garment): ?>
  <tr id="i<?php echo (int)$it['id']; ?>" class="hidden"><td colspan="7">
    <form method="post" enctype="multipart/form-data" class="f" data-itemform><?php echo csrf_field(); ?><input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
      <?php $pform($it); ?><div><button class="b pri">저장</button></div></form></td></tr>
  <?php endif; endforeach; if (!$list): ?><tr><td colspan="7" class="empty">아직 파는 물건이 없습니다. 옷은 [옷 올리기] 에서, 모자·간식은 아래에서 올려 보세요.</td></tr><?php endif; ?>
  </tbody></table></div>
  <h3 style="margin:18px 0 6px">물건 놓기</h3>
  <p class="hint" style="margin-top:0">모자·안경·목도리 같은 <b>입는 물건</b>과 <b>간식</b>을 포인트 상점에 올립니다. 강아지 몸에 입히는 <b>옷</b>은 <a href="dress.php">옷 올리기</a>로 올려 주세요.</p>
  <form method="post" enctype="multipart/form-data" class="f" data-itemform><?php echo csrf_field(); ?><input type="hidden" name="act" value="add"><?php $pform(null); ?><div><button class="b pri">포인트 상점에 놓기</button></div></form>
  <p class="hint">모델은 강아지 크기에 맞춰 자동으로 줄입니다. <b>모자</b>는 아래쪽이 머리 꼭대기에 닿도록, <b>얼굴·목</b>은 가운데가 기준이 되도록 만든 GLB가 잘 맞습니다. 입혀 보고 어긋나면 크기와 옮기기 값으로 맞추세요.</p>
</div>

<div class="card"><h2><?php echo h($S['mall_name']); ?> (실제 쇼핑몰 상품) <small class="hint"><?php echo $mallN; ?>개<?php echo $mallN ? ' · 게임에 보이는 것 ' . $mallOn . '개' : ''; ?></small></h2>
  <p class="hint" style="margin:0 0 12px">실제 쇼핑몰의 상품은 <b>사진 · 상품 이름 · 가격 · 링크 주소</b>만 적어서 하나씩 올립니다. 회원이 누르면 올려 둔 링크 주소가 새 창으로 열립니다 (포인트 결제는 없습니다).</p>
  <a class="b pri" href="mall.php">쇼핑몰 상품 올리러 가기</a>
</div>
<script>
// 포인트 상점 물건은 종류에 따라 필요한 칸만 보인다
(function () {
  function sync(f) {
    var kind = f.querySelector('[name=kind]').value;
    [].forEach.call(f.querySelectorAll('[data-kind]'), function (e) { e.classList.toggle('hidden', e.getAttribute('data-kind').split(' ').indexOf(kind) < 0); });
  }
  [].forEach.call(document.querySelectorAll('form[data-itemform]'), function (f) {
    f.addEventListener('change', function (e) { if (e.target.name === 'kind') { sync(f); } });
    sync(f);
  });
})();
</script>
<?php admin_foot();
