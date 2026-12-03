<?php
require __DIR__ . '/_layout.php';
$slots = array(
    'seongsu' => array('성수대교 구간', '붉은 트러스 다리 한 구간. 같은 모델을 이어 붙여 강을 건넙니다.'),
    'hannam' => array('한남대교 구간', '회색 거더 다리 한 구간. 영동대교 모델이 없으면 이 모델을 폭만 바꿔 함께 씁니다.'),
    'yeongdong' => array('영동대교 구간', '영동대교 한 구간.'),
    'apartment' => array('아파트 한 동', '강 건너와 남쪽 둔치 뒤에 여러 번 놓입니다.'),
    'namsan' => array('남산과 타워', '강 건너 멀리 보이는 산.'),
);
if (is_post()) {
    $act = post('act'); $k = post('slot');
    if ($act === 'game') {
        save_settings_from_post(array('leash' => array('float', 1, 15), 'treat_count' => array('int', 0, 200), 'walk_speed' => array('float', 0.3, 5), 'run_speed' => array('float', 0.5, 12),
            'default_time' => array('enum', array('day', 'sunset', 'night')), 'guest_play' => array('bool'), 'presence' => array('bool'), 'look' => array('enum', array('real', 'cartoon')), 'outline' => array('int', 0, 3), 'history_rows' => array('int', 5, 100)));
        if (isset($_POST['clear_hangang_ambient'])) { remove_upload(setting('hangang_ambient')); set_setting('hangang_ambient', ''); }          // 한강 배경 소리
        if (!empty($_FILES['hangang_ambient']['name'])) {
            $up = upload_to('hangang_ambient', 'uploads/sounds', array('mp3', 'ogg', 'wav', 'm4a'), 20);
            if ($up[0]) { remove_upload(setting('hangang_ambient')); set_setting('hangang_ambient', $up[1]); } else { flash($up[1], 'warn'); }
        }
        flash('산책 설정을 저장했습니다.');
    } elseif ($act === 'course_add' || $act === 'course_edit') {
        $old = $act === 'course_edit' ? row('SELECT * FROM dw_courses WHERE id = ?', array((int)post('id'))) : null;
        $custom = $old ? $old['bg_type'] === 'custom' : post('bg_type') === 'custom';
        $hd = in_array((int)post('heading'), array(-90, 90, 0, 180), true) ? (int)post('heading') : -90;
        $f = array(cut(post('name'), 60), cut(post('description'), 200), round(clampf(post('start_x'), -320, 320), 1), round($custom ? clampf(post('start_z'), -300, 300) : clampf(post('start_z'), -8, 18), 1), $hd, clampi(post('sort'), 0, 9999));
        if ($f[0] === '') { flash('코스 이름을 적어 주세요.', 'warn'); }
        elseif ($act === 'course_add') {
            if ($custom) { $cfg = bg_defaults(); $f[2] = round($cfg['w'] * 0.36, 1); $f[3] = 0; $f[4] = 0; $f[] = 'custom'; $f[] = json_encode($cfg); }
            else { $f[] = 'hangang'; $f[] = null; }
            q('INSERT INTO dw_courses (name, description, start_x, start_z, heading, sort, is_active, bg_type, bg_config) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)', $f);
            if ($custom) { flash($f[0] . ' 배경을 만들었습니다. 아래에서 꾸며 주세요.'); back('course.php?id=' . (int)db()->lastInsertId()); }
            flash($f[0] . ' 코스를 추가했습니다.');
        }
        else { $f[] = (int)post('id'); q('UPDATE dw_courses SET name = ?, description = ?, start_x = ?, start_z = ?, heading = ?, sort = ? WHERE id = ?', $f); flash($f[0] . ' 코스를 고쳤습니다.'); }
    } elseif ($act === 'course_toggle') { q('UPDATE dw_courses SET is_active = 1 - is_active WHERE id = ?', array((int)post('id'))); flash('코스 공개 상태를 바꿨습니다.'); }
    elseif ($act === 'course_delete') {
        if ((int)val('SELECT COUNT(*) FROM dw_courses') <= 1) { flash('마지막 코스는 지울 수 없습니다.', 'warn'); }
        else {
            $cid = (int)post('id');
            foreach (rows('SELECT file_path FROM dw_course_objects WHERE course_id = ?', array($cid)) as $o) { remove_upload($o['file_path']); }
            $old = row('SELECT bg_config FROM dw_courses WHERE id = ?', array($cid)); $oc = $old ? json_decode((string)$old['bg_config'], true) : null;
            if (is_array($oc)) { foreach (array('ground_img', 'pano') as $k) { if (!empty($oc[$k])) { remove_upload($oc[$k]); } } }
            foreach (rows('SELECT image_path FROM dw_ads WHERE course_id = ?', array($cid)) as $a) { remove_upload($a['image_path']); }
            q('DELETE FROM dw_ads WHERE course_id = ?', array($cid));
            q('DELETE FROM dw_course_objects WHERE course_id = ?', array($cid)); q('UPDATE dw_users SET course_id = NULL WHERE course_id = ?', array($cid)); q('DELETE FROM dw_courses WHERE id = ?', array($cid)); flash('코스를 삭제했습니다.');
        }
    } elseif (isset($slots[$k])) {
        if ($act === 'upload') {
            $up = upload_to('file', 'uploads/scene', array('glb'), 80);
            if ($up[0]) { remove_upload(setting('scene_' . $k)); set_setting('scene_' . $k, $up[1]); flash($slots[$k][0] . ' 모델을 바꿨습니다.'); } else { flash($up[1], 'warn'); }
        } elseif ($act === 'clear') { remove_upload(setting('scene_' . $k)); set_setting('scene_' . $k, ''); flash($slots[$k][0] . ' 모델을 지웠습니다. 기본 모양을 씁니다.'); }
    }
    back('scene.php');
}
$S = settings_all();
admin_head('배경·코스', 'scene.php', '한강 남쪽 강변 코스(영동대교 → 성수대교 → 한남대교)의 배경 모델과 산책 규칙입니다. 배경 모델(GLB)을 올리지 않은 자리는 코드로 만든 기본 모양이 나옵니다. 서버 업로드 한도: ' . h(ini_get('upload_max_filesize')));
?>
<div class="card"><h2>산책 설정</h2>
  <form method="post" class="f" enctype="multipart/form-data"><?php echo csrf_field(); ?><input type="hidden" name="act" value="game">
    <div class="row">
      <label>리드줄 길이 (m)<input type="number" name="leash" step="0.1" min="1" max="15" value="<?php echo h($S['leash']); ?>"></label>
      <label>강변에 놓이는 간식 수<input type="number" name="treat_count" min="0" max="200" value="<?php echo h($S['treat_count']); ?>"></label>
      <label>보호자 걷기 속도 (m/s)<input type="number" name="walk_speed" step="0.1" min="0.3" max="5" value="<?php echo h($S['walk_speed']); ?>"></label>
      <label>보호자 달리기 속도 (m/s)<input type="number" name="run_speed" step="0.1" min="0.5" max="12" value="<?php echo h($S['run_speed']); ?>"></label>
    </div><div class="row">
      <label>처음 보이는 시간<select name="default_time"><?php foreach (array('day' => '낮', 'sunset' => '노을', 'night' => '밤') as $k => $n): ?><option value="<?php echo $k; ?>" <?php echo $S['default_time'] === $k ? 'selected' : ''; ?>><?php echo $n; ?></option><?php endforeach; ?></select><small>방문자가 한 번 고르면 그 기기에서는 고른 시간이 유지됩니다</small></label>
      <label>산책 기록 창에 보일 줄 수<input type="number" name="history_rows" min="5" max="100" value="<?php echo h($S['history_rows']); ?>"></label>
      <label class="check"><input type="checkbox" name="guest_play" <?php echo $S['guest_play'] === '1' ? 'checked' : ''; ?>> 로그인하지 않아도 산책할 수 있게 하기</label>
      <label class="check"><input type="checkbox" name="presence" <?php echo $S['presence'] === '1' ? 'checked' : ''; ?>> 같은 코스를 걷는 회원을 반투명 실루엣으로 보여 주기</label>
      <label>화면 스타일 <small>카툰: 밝고 선명한 색, 반짝임 없는 고른 조명, 캐릭터 외곽선, 둥근 버튼</small>
        <select name="look"><option value="real" <?php echo $S['look'] === 'cartoon' ? '' : 'selected'; ?>>실사</option><option value="cartoon" <?php echo $S['look'] === 'cartoon' ? 'selected' : ''; ?>>카툰</option></select></label>
      <label>캐릭터 외곽선 <small>카툰 스타일일 때 보호자와 강아지 둘레에 그리는 선</small>
        <select name="outline"><option value="0" <?php echo (int)$S['outline'] === 0 ? 'selected' : ''; ?>>없음</option><option value="1" <?php echo (int)$S['outline'] === 1 ? 'selected' : ''; ?>>가늘게</option><option value="2" <?php echo (int)$S['outline'] === 2 ? 'selected' : ''; ?>>보통</option><option value="3" <?php echo (int)$S['outline'] === 3 ? 'selected' : ''; ?>>굵게</option></select></label>
    </div>
    <div class="row">
      <label>한강 배경 소리 <small>mp3, ogg, wav, m4a · 한강 코스를 걷는 동안 되풀이해서 들립니다. 다른 코스는 "배경 꾸미기"에서 넣습니다</small><input type="file" name="hangang_ambient" accept=".mp3,.ogg,.wav,.m4a">
        <?php if ($S['hangang_ambient']): ?><span class="hint"><?php echo badge('사용 중', 'ok') . ' ' . h($S['hangang_ambient']); ?></span><span class="check"><input type="checkbox" name="clear_hangang_ambient"> 지우기</span><?php endif; ?></label>
    </div>
    <div><button class="b pri">저장</button></div></form>
</div>
<?php
$courseList = rows('SELECT c.*, (SELECT COUNT(*) FROM dw_users u WHERE u.course_id = c.id) users FROM dw_courses c ORDER BY c.sort, c.id');
$cform = function ($c) { $v = function ($k, $d) use ($c) { return h($c ? $c[$k] : $d); }; $hd = $c ? (int)$c['heading'] : -90; $cu = $c && $c['bg_type'] === 'custom'; ?>
  <div class="row">
    <?php if (!$c): ?><label>배경<select name="bg_type"><option value="hangang">한강 강변 (출발 지점만 다르게)</option><option value="custom">새 배경 만들기 (공원 등 완전히 다른 곳)</option></select><small>새 배경은 추가한 뒤 꾸미기 화면으로 넘어갑니다</small></label><?php endif; ?>
    <label>코스 이름<input type="text" name="name" maxlength="60" value="<?php echo $v('name', ''); ?>" required></label>
    <label>설명<input type="text" name="description" maxlength="200" value="<?php echo $v('description', ''); ?>"></label>
  </div><div class="row">
    <label>출발 위치 (동서, m) <small><?php echo $cu ? '가운데가 0 · 배경 크기 안에서' : '-320(서쪽 끝) ~ 320(동쪽 끝)'; ?></small><input type="number" name="start_x" step="1" min="-320" max="320" value="<?php echo $v('start_x', '250'); ?>"></label>
    <label>출발 위치 (남북, m) <small><?php echo $cu ? '가운데가 0 · 숫자가 클수록 남쪽' : '-4.2 = 보행로, 숫자가 클수록 남쪽 둔치'; ?></small><input type="number" name="start_z" step="0.1" min="<?php echo $cu ? -300 : -8; ?>" max="<?php echo $cu ? 300 : 18; ?>" value="<?php echo $v('start_z', '-4.2'); ?>"></label>
    <label>걷는 방향<select name="heading"><?php foreach (array(-90 => '서쪽', 90 => '동쪽', 0 => '남쪽', 180 => '북쪽') as $hv => $hn): ?><option value="<?php echo $hv; ?>" <?php echo $hd === $hv ? 'selected' : ''; ?>><?php echo $hn; ?></option><?php endforeach; ?></select></label>
    <label>순서 <small>맨 앞이 기본 코스</small><input type="number" name="sort" min="0" value="<?php echo $v('sort', '50'); ?>"></label>
  </div><?php };
?>
<div class="card"><h2>배경 코스</h2>
  <p class="hint">회원이 첫 화면에서 고르는 코스입니다. 한강 코스는 강변 위의 출발 지점과 걷는 방향으로 정하고, [새 배경 만들기]로 추가한 코스는 서울숲공원처럼 완전히 다른 배경을 직접 꾸밉니다. 다리 위치: 한남대교 -300 · 성수대교 80 · 영동대교 300. 순서가 가장 앞선 공개 코스가 기본(비회원 테스트 산책)으로 쓰입니다.</p>
  <div class="table-wrap"><table><thead><tr><th>순서</th><th>코스</th><th class="num">출발 (동서 / 남북)</th><th>방향</th><th class="num">고른 회원</th><th>공개</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($courseList as $c): ?>
  <tr><td><?php echo (int)$c['sort']; ?></td><td><b><?php echo h($c['name']); ?></b> <?php echo $c['bg_type'] === 'custom' ? badge('만든 배경', 'adm') : badge('한강', ''); ?><br><span class="hint"><?php echo h($c['description']); ?></span></td><td class="num"><?php echo h($c['start_x'] . ' / ' . $c['start_z']); ?></td>
    <td><?php $hn = array(-90 => '서쪽', 90 => '동쪽', 0 => '남쪽', 180 => '북쪽'); echo $hn[(int)$c['heading']]; ?></td><td class="num"><?php echo nf($c['users']); ?></td><td><?php echo $c['is_active'] ? badge('공개', 'ok') : badge('비공개', 'no'); ?></td>
    <td><div class="acts"><?php if ($c['bg_type'] === 'custom'): ?><a class="b sm pri" href="course.php?id=<?php echo (int)$c['id']; ?>">배경 꾸미기</a><?php endif; ?><button type="button" class="b sm<?php echo $c['bg_type'] === 'custom' ? '' : ' pri'; ?>" data-open="#c<?php echo (int)$c['id']; ?>">수정</button><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
      <button class="b sm" name="act" value="course_toggle"><?php echo $c['is_active'] ? '숨기기' : '공개'; ?></button><button class="b sm danger" name="act" value="course_delete" data-confirm="<?php echo h($c['name'] . ' 코스를 삭제할까요? 이 코스를 고른 회원은 기본 코스로 돌아갑니다.'); ?>">삭제</button></form></div></td></tr>
  <tr id="c<?php echo (int)$c['id']; ?>" class="hidden"><td colspan="7"><form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="course_edit"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>"><?php $cform($c); ?><div><button class="b pri">저장</button></div></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <h3>코스 추가</h3>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="course_add"><?php $cform(null); ?><div><button class="b pri">추가</button></div></form>
</div>
<div class="card"><h2>배경 모델</h2><div class="table-wrap"><table><thead><tr><th>자리</th><th>설명</th><th>현재 파일</th><th>바꾸기</th></tr></thead><tbody>
<?php foreach ($slots as $k => $s): $path = $S['scene_' . $k]; $ok = model_file_ok($path); ?>
<tr><td><b><?php echo $s[0]; ?></b></td><td class="wrap"><?php echo $s[1]; ?></td>
  <td><?php echo $ok ? badge('사용 중', 'ok') . ' ' . h($path) . ' <span class="hint">(' . round(filesize(DW_ROOT . '/' . $path) / 1048576, 1) . 'MB)</span>' : badge('기본 모양', '') ; ?></td>
  <td><div class="acts"><form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><input type="hidden" name="slot" value="<?php echo $k; ?>"><input type="file" name="file" accept=".glb" required style="max-width:230px"><button class="b sm pri" name="act" value="upload">올리기</button></form>
    <?php if ($ok): ?><form method="post" data-confirm="<?php echo h($s[0] . ' 모델을 지우고 기본 모양으로 돌릴까요?'); ?>"><?php echo csrf_field(); ?><input type="hidden" name="slot" value="<?php echo $k; ?>"><button class="b sm danger" name="act" value="clear">지우기</button></form><?php endif; ?></div></td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="hint">Tripo 등에서 만든 GLB는 2~5MB로 줄여 올리면 첫 화면이 빨리 뜹니다. 다리는 길이 방향이 가장 긴 축이 되도록 한 구간만 만든 모델이 잘 맞습니다.</p></div>
<?php admin_foot();
