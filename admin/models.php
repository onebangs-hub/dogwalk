<?php
require __DIR__ . '/_layout.php';
function model_fields()
{
    return array(cut(post('name'), 40), cut(post('description'), 200), round(clampf(post('height'), 0.1, 3), 2), round(clampf(post('rot'), -360, 360), 1),
        round(clampf(post('walk_ref'), 0.1, 10), 2), round(clampf(post('run_ref'), 0.1, 20), 2), clampi(post('price'), 0, 1000000), clampi(post('sort'), 0, 9999));
}
if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    if ($act === 'colors') {
        $out = array(); $nm = isset($_POST['cname']) ? (array)$_POST['cname'] : array(); $hx = isset($_POST['chex']) ? (array)$_POST['chex'] : array();
        foreach ($nm as $i => $n) { $n = cut($n, 12); if ($n !== '' && isset($hx[$i]) && preg_match('/^#[0-9a-fA-F]{6}$/', $hx[$i])) { $out[] = array($n, strtolower($hx[$i])); } }
        set_setting('dog_colors', json_encode($out, JSON_UNESCAPED_UNICODE)); flash('털 색 ' . count($out) . '가지를 저장했습니다.');
    } elseif ($act === 'add') {
        $kind = post('kind') === 'owner' ? 'owner' : 'dog'; $f = model_fields();
        $up = upload_to('file', 'uploads/models', array('glb'), 60);
        if ($f[0] === '') { flash('이름을 적어 주세요.', 'warn'); }
        elseif (!$up[0]) { flash($up[1], 'warn'); }
        else {
            $bark = null;
            if ($kind === 'dog' && !empty($_FILES['bark']['name'])) { $bu = upload_to('bark', 'uploads/sounds', array('mp3', 'ogg', 'wav', 'm4a', 'webm'), 5); if ($bu[0]) { $bark = $bu[1]; } else { flash('짖는 소리: ' . $bu[1], 'warn'); } }
            $thumb = null;
            if (!empty($_FILES['thumb']['name'])) { $tu = upload_to('thumb', 'uploads/thumbs', array('jpg', 'jpeg', 'png', 'webp'), 2); if ($tu[0]) { $thumb = $tu[1]; } else { flash('사진: ' . $tu[1], 'warn'); } }
            q('INSERT INTO dw_models (kind, name, description, file_path, bark_path, height, rot, walk_ref, run_ref, price, sort, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)', array($kind, $f[0], $f[1], $up[1], $bark, $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], now())); flash($f[0] . ' 모델을 등록했습니다.');
            if ($thumb) { q('UPDATE dw_models SET thumb_path = ? WHERE id = ?', array($thumb, db()->lastInsertId())); }
        }
    } elseif ($m = row('SELECT * FROM dw_models WHERE id = ?', array($id))) {
        if ($act === 'edit') {
            $f = model_fields(); $path = $m['file_path'];
            if (!empty($_FILES['file']['name'])) { $up = upload_to('file', 'uploads/models', array('glb'), 60); if ($up[0]) { remove_upload($path); $path = $up[1]; } else { flash($up[1], 'warn'); back('models.php'); } }
            if ($f[0] === '') { $f[0] = $m['name']; }
            $bark = $m['bark_path'];
            if (isset($_POST['clear_bark'])) { remove_upload((string)$bark); $bark = null; }
            if ($m['kind'] === 'dog' && !empty($_FILES['bark']['name'])) { $bu = upload_to('bark', 'uploads/sounds', array('mp3', 'ogg', 'wav', 'm4a', 'webm'), 5); if ($bu[0]) { remove_upload((string)$bark); $bark = $bu[1]; } else { flash('짖는 소리: ' . $bu[1], 'warn'); } }
            if (!empty($_FILES['thumb']['name'])) {
                $tu = upload_to('thumb', 'uploads/thumbs', array('jpg', 'jpeg', 'png', 'webp'), 2);
                if ($tu[0]) { remove_upload((string)$m['thumb_path']); q('UPDATE dw_models SET thumb_path = ? WHERE id = ?', array($tu[1], $id)); } else { flash('사진: ' . $tu[1], 'warn'); }
            }
            q('UPDATE dw_models SET name = ?, description = ?, file_path = ?, bark_path = ?, height = ?, rot = ?, walk_ref = ?, run_ref = ?, price = ?, sort = ? WHERE id = ?', array($f[0], $f[1], $path, $bark, $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $id));
            flash($f[0] . ' 모델을 고쳤습니다.');
        } elseif ($act === 'toggle') { q('UPDATE dw_models SET is_active = 1 - is_active WHERE id = ?', array($id)); flash($m['name'] . ' 공개 상태를 바꿨습니다.'); }
        elseif ($act === 'delete') {
            if ((int)val('SELECT COUNT(*) FROM dw_models WHERE kind = ?', array($m['kind'])) <= 1) { flash('마지막 모델은 지울 수 없습니다.', 'warn'); }
            else { remove_upload($m['file_path']); remove_upload((string)$m['bark_path']); q('DELETE FROM dw_user_models WHERE model_id = ?', array($id)); q('UPDATE dw_users SET dog_model_id = NULL WHERE dog_model_id = ?', array($id)); q('UPDATE dw_users SET owner_model_id = NULL WHERE owner_model_id = ?', array($id)); q('DELETE FROM dw_models WHERE id = ?', array($id)); flash($m['name'] . ' 모델을 삭제했습니다.'); }
        }
    }
    back('models.php');
}
$list = rows('SELECT m.*, (SELECT COUNT(*) FROM dw_users u WHERE u.dog_model_id = m.id OR u.owner_model_id = m.id) users, (SELECT COUNT(*) FROM dw_user_models um WHERE um.model_id = m.id) sold FROM dw_models m ORDER BY m.kind, m.sort, m.id');
admin_head('강아지·보호자 모델', 'models.php', '산책에 쓰는 3D 모델(GLB)입니다. 순서가 가장 앞선 <b>무료·공개</b> 모델이 기본으로 쓰이고, 회원은 내 정보에서 다른 모델을 고르거나 포인트로 구입합니다. GLB 안의 애니메이션은 이름에 idle / walk / run / sit 이 들어간 것을 자동으로 찾아 씁니다. 강아지마다 짖는 소리를 올리면 응가할 때, 간식을 발견했을 때, 공을 쫓아 멀리 달려갈 때 그 소리로 짖습니다(올리지 않으면 기본 소리). 서버 업로드 한도: ' . h(ini_get('upload_max_filesize')));
$form = function ($m) {
    $v = function ($k, $d) use ($m) { return h($m ? $m[$k] : $d); }; ?>
    <div class="row">
      <label>이름<input type="text" name="name" maxlength="40" value="<?php echo $v('name', ''); ?>" required></label>
      <label>설명<input type="text" name="description" maxlength="200" value="<?php echo $v('description', ''); ?>"></label>
      <label>GLB 파일 <?php echo $m ? '<small>(바꿀 때만)</small>' : ''; ?><input type="file" name="file" accept=".glb" <?php echo $m ? '' : 'required'; ?>></label>
      <?php if (!$m || $m['kind'] === 'dog'): ?>
      <label>고르기 화면 사진 <small>jpg, png, webp · 2MB 까지 · 정사각형이 알맞습니다</small><input type="file" name="thumb" accept=".jpg,.jpeg,.png,.webp">
        <?php if ($m && model_file_ok($m['thumb_path'])): ?><img src="<?php echo h(url($m['thumb_path'])); ?>" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:12px;margin-top:6px"><?php endif; ?></label>
      <label>짖는 소리 <small>강아지만 · mp3, ogg, wav, m4a · 5MB 까지 · 1~2초가 알맞습니다</small><input type="file" name="bark" accept=".mp3,.ogg,.wav,.m4a,.webm">
        <?php if ($m && $m['bark_path']): ?><span class="check"><input type="checkbox" name="clear_bark"> 지금 소리 지우기 (기본 소리 사용)</span><?php endif; ?></label>
      <?php endif; ?>
    </div>
    <div class="row">
      <label>키 (m) <small>화면에서의 높이</small><input type="number" name="height" step="0.01" min="0.1" max="3" value="<?php echo $v('height', '0.40'); ?>"></label>
      <label>방향 보정 (도) <small>엉뚱한 쪽을 보면 90, 180</small><input type="number" name="rot" step="1" value="<?php echo $v('rot', '0'); ?>"></label>
      <label>걷기 기준 속도 (m/s) <small>발이 미끄러지면 조정</small><input type="number" name="walk_ref" step="0.01" min="0.1" value="<?php echo $v('walk_ref', '0.50'); ?>"></label>
      <label>달리기 기준 속도 (m/s)<input type="number" name="run_ref" step="0.01" min="0.1" value="<?php echo $v('run_ref', '2.20'); ?>"></label>
      <label>가격 (P) <small>0 = 무료</small><input type="number" name="price" min="0" value="<?php echo $v('price', '0'); ?>"></label>
      <label>순서 <small>작을수록 앞</small><input type="number" name="sort" min="0" value="<?php echo $v('sort', '50'); ?>"></label>
    </div><?php };
?>
<div class="card"><h2>새 모델 등록</h2>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="add">
    <div class="row"><label>종류<select name="kind"><option value="dog">강아지</option><option value="owner">보호자</option></select></label></div>
    <?php $form(null); ?><div><button class="b pri">등록하기</button></div></form>
</div>
<div class="card"><h2>강아지 털 색</h2>
  <p class="hint">회원이 첫 화면에서 고르는 색입니다. 모델의 털 무늬와 명암은 그대로 두고 전체 색만 이 색에 맞춥니다. "원래 색"은 항상 맨 앞에 있습니다. 이름을 비운 줄은 지워집니다.</p>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="colors">
    <div class="row"><?php $cl = dog_colors(); for ($i = 0; $i < 10; $i++): $c = isset($cl[$i]) ? $cl[$i] : null; ?>
      <label>색 <?php echo $i + 1; ?><span class="inline" style="flex-wrap:nowrap"><input type="text" name="cname[]" maxlength="12" value="<?php echo h($c ? $c[1] : ''); ?>" placeholder="이름"><input type="color" name="chex[]" value="<?php echo h($c ? $c[2] : '#cccccc'); ?>" style="width:54px;flex:none"></span></label>
    <?php endfor; ?></div>
    <div><button class="b pri">털 색 저장</button></div></form>
</div>
<?php foreach (array('dog' => '강아지', 'owner' => '보호자') as $kind => $label): ?>
<div class="card"><h2><?php echo $label; ?></h2><div class="table-wrap"><table>
<thead><tr><th>순서</th><th>이름</th><th>파일</th><?php if ($kind === 'dog'): ?><th>짖는 소리</th><?php endif; ?><th class="num">키</th><th class="num">방향</th><th class="num">걷기/달리기</th><th class="num">가격</th><th class="num">사용 회원</th><th class="num">구입</th><th>공개</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $m): if ($m['kind'] !== $kind) { continue; } $ok = model_file_ok($m['file_path']); ?>
<tr><td><?php echo (int)$m['sort']; ?></td><td><b><?php echo h($m['name']); ?></b><br><span class="hint"><?php echo h($m['description']); ?></span></td>
  <td><?php echo $ok ? h($m['file_path']) . ' <span class="hint">(' . round(filesize(DW_ROOT . '/' . $m['file_path']) / 1048576, 1) . 'MB)</span>' : badge('파일 없음 · 기본 모양 사용', 'no'); ?></td>
  <?php if ($kind === 'dog'): ?><td><?php echo model_file_ok($m['bark_path']) ? '<audio controls preload="none" src="' . h(url($m['bark_path'])) . '"></audio>' : '<span class="hint">기본 소리</span>'; ?></td><?php endif; ?>
  <td class="num"><?php echo h($m['height']); ?> m</td><td class="num"><?php echo h($m['rot']); ?></td><td class="num"><?php echo h($m['walk_ref'] . ' / ' . $m['run_ref']); ?></td>
  <td class="num"><?php echo $m['price'] > 0 ? nf($m['price']) . 'P' : '무료'; ?></td><td class="num"><?php echo nf($m['users']); ?></td><td class="num"><?php echo nf($m['sold']); ?></td>
  <td><?php echo $m['is_active'] ? badge('공개', 'ok') : badge('비공개', 'no'); ?></td>
  <td><div class="acts"><button type="button" class="b sm pri" data-open="#m<?php echo (int)$m['id']; ?>">수정</button>
    <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
      <button class="b sm" name="act" value="toggle"><?php echo $m['is_active'] ? '숨기기' : '공개'; ?></button>
      <button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($m['name'] . " 모델을 삭제할까요?\n이 모델을 쓰던 회원은 기본 모델로 돌아갑니다."); ?>">삭제</button></form></div></td></tr>
<tr id="m<?php echo (int)$m['id']; ?>" class="hidden"><td colspan="12"><form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>"><?php $form($m); ?><div><button class="b pri">저장</button></div></form></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endforeach; admin_foot();
