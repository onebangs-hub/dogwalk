<?php
/** 직접 만든 배경 꾸미기: 크기, 바닥, 길, 나무·연못·벤치, 하늘 사진, 3D 모델 */
require __DIR__ . '/_layout.php';
$id = (int)get('id', post('id'));
$c = row("SELECT * FROM dw_courses WHERE id = ? AND bg_type = 'custom'", array($id));
if (!$c) { flash('만든 배경을 찾지 못했습니다.', 'warn'); back('scene.php'); }
$cfg = json_decode((string)$c['bg_config'], true);
$cfg = array_merge(bg_defaults(), is_array($cfg) ? $cfg : array());
$grounds = array('grass' => '잔디', 'soil' => '흙', 'sand' => '모래', 'paving' => '보도블록');
$paths = array('loop' => '둘레길 (타원으로 한 바퀴)', 'trail' => '구불구불한 둘레길 (굽이굽이 한 바퀴)', 'straight' => '곧은 길 (동서로)', 'curve' => '구불구불한 길 (동서로 굽이굽이)', 'none' => '길 없음');
$surfs = array('soil' => '흙길', 'paving' => '보도블록', 'asphalt' => '아스팔트');
$save = function ($cfg) use ($id) { q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $id)); };

if (is_post()) {
    $act = post('act');
    if ($act === 'base') {
        $cfg['w'] = clampi(post('w'), 40, 600); $cfg['d'] = clampi(post('d'), 40, 600);
        $cfg['ground'] = isset($grounds[post('ground')]) ? post('ground') : 'grass';
        $cfg['path'] = isset($paths[post('path')]) ? post('path') : 'loop';
        $cfg['pathSurface'] = isset($surfs[post('pathSurface')]) ? post('pathSurface') : 'soil';
        $cfg['trees'] = clampi(post('trees'), 0, 400); $cfg['bushes'] = clampi(post('bushes'), 0, 300); $cfg['benches'] = clampi(post('benches'), 0, 40);
        $cfg['lamps'] = clampi(post('lamps'), 0, 60); $cfg['flowers'] = clampi(post('flowers'), 0, 3000); $cfg['pond'] = clampi(post('pond'), 0, 100); $cfg['pondShape'] = post('pondShape') === 'mirror' ? 'mirror' : 'round';
        $cfg['sea'] = in_array(post('sea'), array('south', 'north'), true) ? post('sea') : 'none'; $cfg['beach'] = clampi(post('beach'), 8, 120);
        $cfg['sand'] = post('sand') === 'dark' ? 'dark' : 'light'; $cfg['theme'] = in_array(post('theme'), array('jeju', 'seoulforest', 'haeundae', 'zoo', 'apt'), true) ? post('theme') : '';
        $cfg['season'] = post('season') === 'autumn' ? 'autumn' : 'summer';
        $cfg['hills'] = in_array(post('hills'), array('low', 'mid', 'high'), true) ? post('hills') : 'none';
        if (isset($_POST['clear_ambient'])) { remove_upload($cfg['ambient']); $cfg['ambient'] = ''; }           // 배경 소리
        if (!empty($_FILES['ambient']['name'])) {
            $up = upload_to('ambient', 'uploads/sounds', array('mp3', 'ogg', 'wav', 'm4a'), 20);
            if ($up[0]) { remove_upload($cfg['ambient']); $cfg['ambient'] = $up[1]; } else { flash($up[1], 'warn'); }
        }
        foreach (array('ground_img' => array('jpg', 'jpeg', 'png', 'webp'), 'pano' => array('jpg', 'jpeg', 'png', 'webp')) as $k => $exts) {
            if (isset($_POST['clear_' . $k])) { remove_upload($cfg[$k]); $cfg[$k] = ''; }
            if (!empty($_FILES[$k]['name'])) {
                $up = upload_to($k, 'uploads/scene', $exts, 30);
                if ($up[0] && @getimagesize(DW_ROOT . '/' . $up[1])) { remove_upload($cfg[$k]); $cfg[$k] = $up[1]; }
                else { if ($up[0]) { remove_upload($up[1]); } flash($up[0] ? '이미지 파일이 아닙니다.' : $up[1], 'warn'); }
            }
        }
        $save($cfg); flash('배경을 저장했습니다.');
    } elseif ($act === 'obj_add' || $act === 'obj_edit') {
        $f = array(cut(post('name'), 60), round(clampf(post('x'), -400, 400), 1), round(clampf(post('z'), -400, 400), 1), round(clampf(post('y'), -20, 100), 1),
            round(clampf(post('height'), 0.1, 400), 2), clampi(post('rot'), -360, 360), round(clampf(post('radius'), 0, 100), 1));
        if ($act === 'obj_add') {
            $up = upload_to('file', 'uploads/scene', array('glb'), 80);
            if ($f[0] === '') { flash('이름을 적어 주세요.', 'warn'); if ($up[0]) { remove_upload($up[1]); } }
            elseif (!$up[0]) { flash($up[1], 'warn'); }
            else { q('INSERT INTO dw_course_objects (name, x, z, y, height, rot, radius, course_id, file_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($f, array($id, $up[1]))); flash($f[0] . ' 모델을 놓았습니다.'); }
        } else {
            $f[] = (int)post('oid'); $f[] = $id;
            q('UPDATE dw_course_objects SET name = ?, x = ?, z = ?, y = ?, height = ?, rot = ?, radius = ? WHERE id = ? AND course_id = ?', $f); flash('모델 위치를 고쳤습니다.');
        }
    } elseif ($act === 'obj_delete') {
        $o = row('SELECT * FROM dw_course_objects WHERE id = ? AND course_id = ?', array((int)post('oid'), $id));
        if ($o) { remove_upload($o['file_path']); q('DELETE FROM dw_course_objects WHERE id = ?', array($o['id'])); flash($o['name'] . ' 모델을 지웠습니다.'); }
    }
    back('course.php?id=' . $id);
}
$objs = rows('SELECT * FROM dw_course_objects WHERE course_id = ? ORDER BY id', array($id));
$num = function ($k, $label, $hint, $min, $max) use ($cfg) { echo '<label>' . $label . ' <small>' . $hint . '</small><input type="number" name="' . $k . '" min="' . $min . '" max="' . $max . '" value="' . h($cfg[$k]) . '"></label>'; };
$sel = function ($k, $label, $opts) use ($cfg) { echo '<label>' . $label . '<select name="' . $k . '">'; foreach ($opts as $v => $n) { echo '<option value="' . $v . '"' . ($cfg[$k] === $v ? ' selected' : '') . '>' . $n . '</option>'; } echo '</select></label>'; };
$oform = function ($o) { $v = function ($k, $d) use ($o) { return h($o ? $o[$k] : $d); }; ?>
  <div class="row">
    <label>이름<input type="text" name="name" maxlength="60" value="<?php echo $v('name', ''); ?>" required></label>
    <?php if (!$o): ?><label>GLB 파일<input type="file" name="file" accept=".glb" required></label><?php endif; ?>
    <label>높이 (m) <small>이 높이에 맞춰 크기를 조절</small><input type="number" name="height" step="0.1" min="0.1" max="400" value="<?php echo $v('height', '3'); ?>"></label>
  </div><div class="row">
    <label>위치 동서 (m) <small>가운데 0, 동쪽 +</small><input type="number" name="x" step="0.5" value="<?php echo $v('x', '0'); ?>"></label>
    <label>위치 남북 (m) <small>가운데 0, 남쪽 +</small><input type="number" name="z" step="0.5" value="<?php echo $v('z', '0'); ?>"></label>
    <label>바닥에서 띄우기 (m)<input type="number" name="y" step="0.1" value="<?php echo $v('y', '0'); ?>"></label>
    <label>돌리기 (도)<input type="number" name="rot" step="5" value="<?php echo $v('rot', '0'); ?>"></label>
    <label>막는 반지름 (m) <small>0 = 지나갈 수 있음</small><input type="number" name="radius" step="0.1" min="0" value="<?php echo $v('radius', '1'); ?>"></label>
  </div><?php };
admin_head($c['name'] . ' 배경 꾸미기', 'scene.php', '<a href="scene.php">배경·코스로 돌아가기</a> · 이 배경은 네모난 땅(가운데가 0, 0)에 바닥, 길, 나무, 연못을 자동으로 깔고, Tripo 등에서 만든 3D 모델(GLB)을 원하는 자리에 놓아 만듭니다. 바깥 둘레에는 숲이 자동으로 둘러집니다. 저장한 뒤 <a href="' . h(url('index.php')) . '" target="_blank" rel="noopener">사이트</a>에서 이 코스를 골라 확인하세요.');
?>
<div class="card"><h2>땅과 길</h2>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="base"><input type="hidden" name="id" value="<?php echo $id; ?>">
    <div class="row"><?php $num('w', '동서 길이 (m)', '40~600', 40, 600); $num('d', '남북 길이 (m)', '40~600', 40, 600); $sel('ground', '바닥', $grounds); $sel('path', '길 모양', $paths); $sel('pathSurface', '길 바닥', $surfs); ?></div>
    <div class="row"><?php $num('trees', '나무 수', '안쪽에 흩어 심는 수 · 0~400', 0, 400); $num('bushes', '덤불 수', '강아지가 냄새 맡는 곳 · 0~300', 0, 300); $num('benches', '벤치 수', '길을 따라 · 0~40', 0, 40);
      $num('lamps', '가로등 수', '길을 따라 · 0~60', 0, 60); $num('flowers', '꽃 수', '0~3000', 0, 3000); $num('pond', '연못 크기 (m)', '가운데에 · 0 = 없음', 0, 100); $sel('pondShape', '연못 모양', array('round' => '둥근 연못', 'mirror' => '거울연못 (동서로 긴 네모)')); ?></div>
    <div class="row"><?php $sel('sea', '바다', array('none' => '없음', 'south' => '남쪽이 바다 (해변)', 'north' => '북쪽이 바다 (해변)')); $num('beach', '모래사장 폭 (m)', '바다가 있을 때 · 길은 "곧은 길"이나 "구불구불한 길"이 어울립니다 · 8~120', 8, 120); ?></div>
    <div class="row"><?php $sel('season', '계절', array('summer' => '여름 (푸른 잎)', 'autumn' => '가을 (단풍과 낙엽)')); $sel('sand', '모래 색', array('light' => '밝은 모래', 'dark' => '검은 모래 (현무암)')); $sel('theme', '꾸미기 묶음', array('' => '없음', 'jeju' => '제주 해안 (돌담, 야자수, 유채밭, 초가 돌집, 돌하르방, 갯바위, 등대, 오름, 풍력발전기)', 'seoulforest' => '서울숲 (군마상, 사슴 우리, 야외무대, 놀이터, 조각, 피크닉 탁자, 언덕 쉼터와 억새, 고층 건물)', 'haeundae' => '해운대 (포토존 글자, 망루, 비치발리볼장, 서핑보드, 요트와 부표, 동백섬, 달맞이언덕, 현수교)', 'zoo' => '동물원 (철망 전시장과 흙바닥, 기린·얼룩말·홍학, 잎 모양 아치 가로등, 밧줄 난간, 들머리 아치)', 'apt' => '아파트 단지 (아파트 동, 놀이터, 작은 공원과 연못, 정자, 운동기구, 생울타리, 안내석)'));
      $sel('hills', '언덕 (높낮이)', array('none' => '없음 (평지)', 'low' => '낮게', 'mid' => '보통', 'high' => '높게')); ?></div>
    <div class="row">
      <label>바닥 사진 <small>jpg, png, webp · 반복해서 깔립니다 (비우면 위에서 고른 바닥)</small><input type="file" name="ground_img" accept=".jpg,.jpeg,.png,.webp">
        <?php if ($cfg['ground_img']): ?><span class="hint"><?php echo badge('사용 중', 'ok') . ' ' . h($cfg['ground_img']); ?></span><span class="check"><input type="checkbox" name="clear_ground_img"> 지우기</span><?php endif; ?></label>
      <label>하늘 360도 사진 <small>가로가 세로의 2배인 파노라마(equirectangular). 비우면 기본 하늘과 구름</small><input type="file" name="pano" accept=".jpg,.jpeg,.png,.webp">
        <?php if ($cfg['pano']): ?><span class="hint"><?php echo badge('사용 중', 'ok') . ' ' . h($cfg['pano']); ?></span><span class="check"><input type="checkbox" name="clear_pano"> 지우기</span><?php endif; ?></label>
    </div>
    <div class="row">
      <label>배경 소리 <small>mp3, ogg, wav, m4a · 산책하는 동안 되풀이해서 들립니다 (파도, 새소리 등). 바다가 있으면 물가에 가까울수록 커집니다</small><input type="file" name="ambient" accept=".mp3,.ogg,.wav,.m4a">
        <?php if ($cfg['ambient']): ?><span class="hint"><?php echo badge('사용 중', 'ok') . ' ' . h($cfg['ambient']); ?></span><span class="check"><input type="checkbox" name="clear_ambient"> 지우기</span><?php endif; ?></label>
    </div>
    <p class="hint">둘레길은 땅 크기의 약 70% 지름인 타원으로 깔립니다 (지금 크기면 동서 반지름 <?php echo round($cfg['w'] * 0.36); ?>m, 남북 반지름 <?php echo round($cfg['d'] * 0.34); ?>m). 출발 위치와 방향은 배경·코스 화면의 [수정]에서 정합니다 (지금 동서 <?php echo h($c['start_x']); ?>, 남북 <?php echo h($c['start_z']); ?>). 서버 업로드 한도: <?php echo h(ini_get('upload_max_filesize')); ?></p>
    <div><button class="b pri">저장</button></div></form>
</div>
<div class="card"><h2>놓은 3D 모델 <small class="hint"><?php echo count($objs); ?>개</small></h2>
  <div class="table-wrap"><table><thead><tr><th>이름</th><th>파일</th><th class="num">위치 (동서 / 남북)</th><th class="num">높이</th><th class="num">돌리기</th><th class="num">막는 반지름</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($objs as $o): $ok = model_file_ok($o['file_path']); ?>
  <tr><td><b><?php echo h($o['name']); ?></b></td><td><?php echo $ok ? h(basename($o['file_path'])) . ' <span class="hint">(' . round(filesize(DW_ROOT . '/' . $o['file_path']) / 1048576, 1) . 'MB)</span>' : badge('파일 없음', 'no'); ?></td>
    <td class="num"><?php echo h($o['x'] . ' / ' . $o['z']); ?></td><td class="num"><?php echo h($o['height']); ?> m</td><td class="num"><?php echo (int)$o['rot']; ?></td><td class="num"><?php echo h($o['radius']); ?> m</td>
    <td><div class="acts"><button type="button" class="b sm pri" data-open="#o<?php echo (int)$o['id']; ?>">수정</button><form method="post" data-confirm="<?php echo h($o['name'] . ' 모델을 지울까요?'); ?>"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="oid" value="<?php echo (int)$o['id']; ?>"><button class="b sm danger" name="act" value="obj_delete">지우기</button></form></div></td></tr>
  <tr id="o<?php echo (int)$o['id']; ?>" class="hidden"><td colspan="7"><form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="obj_edit"><input type="hidden" name="id" value="<?php echo $id; ?>"><input type="hidden" name="oid" value="<?php echo (int)$o['id']; ?>"><?php $oform($o); ?><div><button class="b pri">저장</button></div></form></td></tr>
  <?php endforeach; if (!$objs): ?><tr><td colspan="7" class="empty">아직 놓은 모델이 없습니다. 조형물, 정자, 놀이터, 건물 같은 GLB를 올려 원하는 자리에 놓아 보세요.</td></tr><?php endif; ?>
  </tbody></table></div>
  <h3>모델 놓기</h3>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="obj_add"><input type="hidden" name="id" value="<?php echo $id; ?>"><?php $oform(null); ?><div><button class="b pri">놓기</button></div></form>
  <p class="hint">같은 파일을 여러 번 올려 여러 자리에 놓을 수 있습니다. 모델은 2~5MB로 줄여 올리면 빨리 뜹니다. 나무와 덤불은 놓은 모델과 겹치지 않게 자동으로 비켜 심습니다.</p>
</div>
<?php admin_foot();
