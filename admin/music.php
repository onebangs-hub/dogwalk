<?php
require __DIR__ . '/_layout.php';
if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    if ($act === 'config') { save_settings_from_post(array('music_enabled' => array('bool'), 'music_volume' => array('int', 0, 100))); flash('저장했습니다.'); }
    elseif ($act === 'steps') {
        if (isset($_POST['reset'])) { remove_upload(setting('step_sound')); set_setting('step_sound', 'assets/sounds/footsteps.mp3'); flash('발걸음 소리를 기본 녹음으로 되돌렸습니다.'); }
        else { $up = upload_to('file', 'uploads/sounds', array('mp3', 'ogg', 'wav', 'm4a', 'webm'), 10); if ($up[0]) { remove_upload(setting('step_sound')); set_setting('step_sound', $up[1]); flash('발걸음 소리를 바꿨습니다.'); } else { flash($up[1], 'warn'); } }
    }
    elseif ($act === 'add') {
        if (cut(post('title'), 80) === '') { flash('제목을 적어 주세요.', 'warn'); }
        elseif (!isset($_POST['rights'])) { flash('저작권 확인에 표시해 주세요.', 'warn'); }
        else {
            $up = upload_to('file', 'uploads/music', array('mp3', 'ogg', 'm4a', 'wav', 'webm'), 30);
            if (!$up[0]) { flash($up[1], 'warn'); }
            else { q('INSERT INTO dw_music (title, artist, license, source_url, file_path, size, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)', array(cut(post('title'), 80), cut(post('artist'), 80), cut(post('license'), 80), filter_var(post('source_url'), FILTER_VALIDATE_URL) ? post('source_url') : null, $up[1], $up[2], clampi(post('sort', 50), 0, 9999), now())); flash('음악을 올렸습니다.'); }
        }
    } elseif ($m = row('SELECT * FROM dw_music WHERE id = ?', array($id))) {
        if ($act === 'edit') { q('UPDATE dw_music SET title = ?, artist = ?, license = ?, source_url = ?, sort = ? WHERE id = ?', array(cut(post('title'), 80) ?: $m['title'], cut(post('artist'), 80), cut(post('license'), 80), filter_var(post('source_url'), FILTER_VALIDATE_URL) ? post('source_url') : null, clampi(post('sort'), 0, 9999), $id)); flash('고쳤습니다.'); }
        elseif ($act === 'toggle') { q('UPDATE dw_music SET is_active = 1 - is_active WHERE id = ?', array($id)); flash('공개 상태를 바꿨습니다.'); }
        elseif ($act === 'delete') { remove_upload($m['file_path']); q('DELETE FROM dw_music WHERE id = ?', array($id)); flash('삭제했습니다.'); }
    }
    back('music.php');
}
$list = rows('SELECT * FROM dw_music ORDER BY sort, id');
admin_head('배경음악 관리', 'music.php', '산책할 때 기본으로는 보호자 발걸음 소리가 납니다. 여기에 올린 음악은 산책 화면 위쪽의 소리 고르기에서 발걸음 소리 대신 고를 수 있고, 고른 곡이 반복해서 재생됩니다.<br><b>저작권 없는 음악만 올려 주세요.</b> 예: 자체 제작 음악, CC0(퍼블릭 도메인), 상업적 이용·재배포가 허락된 로열티 프리 음악. 출처 표시(CC BY 등)가 필요하면 제목·작곡가·출처를 정확히 적어 두세요. 서버 업로드 한도: ' . h(ini_get('upload_max_filesize')));
?>
<div class="grid g2">
<div class="card"><h2>음악 올리기</h2>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="add">
    <div class="row"><label>제목<input type="text" name="title" maxlength="80" placeholder="예: 강변의 오후" required></label><label>작곡가 / 아티스트<input type="text" name="artist" maxlength="80"></label></div>
    <div class="row"><label>라이선스<input type="text" name="license" maxlength="80" placeholder="예: CC0, CC BY 4.0, 자체 제작"></label><label>출처 (URL)<input type="url" name="source_url" maxlength="200" placeholder="https://..."></label><label>순서<input type="number" name="sort" value="50" min="0"></label></div>
    <label>음악 파일 <small>mp3, ogg, m4a, wav, webm · 30MB 까지</small><input type="file" name="file" accept=".mp3,.ogg,.m4a,.wav,.webm" required></label>
    <label class="check"><input type="checkbox" name="rights"> 저작권 문제가 없는 음악입니다 (사이트에서 재생해도 되는 라이선스를 확인했습니다)</label>
    <div><button class="b pri">올리기</button></div></form></div>
<div class="card"><h2>재생 설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="config">
    <label class="check"><input type="checkbox" name="music_enabled" <?php echo setting('music_enabled') === '1' ? 'checked' : ''; ?>> 배경음악 사용 <small>(끄면 소리 고르기에 발걸음 소리와 끄기만 남습니다)</small></label>
    <label>기본 음량 (0~100)<input type="number" name="music_volume" min="0" max="100" value="<?php echo h(setting('music_volume')); ?>"></label>
    <div><button class="b pri">저장</button></div></form>
  <h3>발걸음 소리</h3>
  <?php $ss = setting('step_sound'); if (model_file_ok($ss)): ?><audio controls preload="none" src="<?php echo h(url($ss)); ?>"></audio><?php else: ?><p class="hint">파일이 없어 만들어 낸 소리를 씁니다.</p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="inline" style="margin-top:8px"><?php echo csrf_field(); ?><input type="hidden" name="act" value="steps">
    <label>다른 녹음으로 바꾸기 <small>걸음 사이가 0.3초 넘게 떨어진, 여러 걸음이 담긴 녹음. 한 걸음씩 잘라 걸을 때마다 냅니다</small><input type="file" name="file" accept=".mp3,.ogg,.wav,.m4a,.webm"></label>
    <button class="b pri">바꾸기</button><button class="b" name="reset" value="1">기본으로</button></form></div>
</div>
<div class="card"><div class="table-wrap"><table><thead><tr><th>미리 듣기</th><th>제목 / 아티스트</th><th>라이선스 / 출처</th><th class="num">크기</th><th class="num">순서</th><th>공개</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $m): ?>
<tr><td><audio controls preload="none" src="<?php echo h(url($m['file_path'])); ?>"></audio></td><td><b><?php echo h($m['title']); ?></b><br><span class="hint"><?php echo h($m['artist']); ?></span></td>
  <td><?php echo h($m['license'] ?: '-'); ?><?php if ($m['source_url']): ?><br><a href="<?php echo h($m['source_url']); ?>" target="_blank" rel="noopener">출처</a><?php endif; ?></td>
  <td class="num"><?php echo round($m['size'] / 1048576, 1); ?>MB</td><td class="num"><?php echo (int)$m['sort']; ?></td><td><?php echo $m['is_active'] ? badge('공개', 'ok') : badge('비공개', 'no'); ?></td>
  <td><div class="acts"><button type="button" class="b sm pri" data-open="#mu<?php echo (int)$m['id']; ?>">수정</button><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>"><button class="b sm" name="act" value="toggle"><?php echo $m['is_active'] ? '숨기기' : '공개'; ?></button><button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($m['title'] . ' 음악을 삭제할까요?'); ?>">삭제</button></form></div></td></tr>
<tr id="mu<?php echo (int)$m['id']; ?>" class="hidden"><td colspan="7"><form method="post" class="inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="edit"><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
  <label>제목<input type="text" name="title" value="<?php echo h($m['title']); ?>"></label><label>아티스트<input type="text" name="artist" value="<?php echo h($m['artist']); ?>"></label><label>라이선스<input type="text" name="license" value="<?php echo h($m['license']); ?>"></label>
  <label>출처<input type="url" name="source_url" value="<?php echo h($m['source_url']); ?>"></label><label>순서<input type="number" name="sort" value="<?php echo (int)$m['sort']; ?>"></label><button class="b pri">저장</button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="7" class="empty">올린 음악이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php admin_foot();
