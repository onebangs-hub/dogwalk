<?php
/** 도그워크(DogWalk) 관리자 - 산책이야기: 설정, 붙은 쪽지 관리, AI 심사에서 거절된 쪽지 기록 */
require __DIR__ . '/_layout.php';
require_once DW_ROOT . '/inc/story.php';
$models = array('' => 'AI 동물병원과 같은 모델', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (빠르고 저렴)', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5');
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        save_settings_from_post(array('story_on' => array('bool'), 'story_name' => array('text', 14), 'story_daily' => array('int', 0, 200), 'story_len' => array('int', 20, 500),
            'story_log_days' => array('int', 1, 365), 'story_prompt' => array('text', 2000), 'story_model' => array('enum', array_keys($models))));
        if (setting('story_name', '') === '') { set_setting('story_name', '산책이야기'); }
        flash('산책이야기 설정을 저장했습니다.');
    } elseif ($act === 'test') {
        $t = story_clean(post('text'), 500);
        if ($t === '') { flash('시험할 글을 적어 주세요.', 'warn'); }
        else {
            $r = story_review($t);
            $names = story_reasons();
            if ($r['ok']) { flash('통과 · "' . mb_substr($t, 0, 60) . '" (토큰 ' . nf($r['in']) . ' / ' . nf($r['out']) . ')'); }
            else { flash('거절 (' . (isset($names[$r['why']]) ? $names[$r['why']] : $r['why']) . ') · 회원에게: ' . $r['msg'] . ($r['detail'] !== '' ? ' · ' . $r['detail'] : ''), 'warn'); }
        }
    } elseif ($act === 'hide' || $act === 'show') {
        q('UPDATE dw_stories SET status = ? WHERE id = ?', array($act === 'show' ? 1 : 0, (int)post('id')));
        flash($act === 'show' ? '쪽지를 다시 보이게 했습니다.' : '쪽지를 숨겼습니다.');
    } elseif ($act === 'delete') {
        $s = row('SELECT * FROM dw_stories WHERE id = ?', array((int)post('id')));
        if ($s) {
            if ($s['photo_path']) { @unlink(DW_ROOT . '/' . $s['photo_path']); }
            q('DELETE FROM dw_stories WHERE id = ?', array($s['id']));
            flash('쪽지를 지웠습니다.');
        }
    } elseif ($act === 'samples_off') {                       // 운영진이 붙인 예시 쪽지를 한 번에 내린다
        $n = q('DELETE FROM dw_stories WHERE sample = 1')->rowCount();
        flash('예시 쪽지 ' . nf($n) . '장을 내렸습니다.');
    } elseif ($act === 'purge') {
        $n = q('DELETE FROM dw_story_log WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - clampi(post('days'), 0, 3650) * 86400)))->rowCount();
        flash('심사 기록 ' . nf($n) . '건을 지웠습니다.');
    }
    back('story.php?' . http_build_query(array('page' => (int)post('page', 1))));
}
$S = array();
foreach (array('story_on' => '1', 'story_name' => '산책이야기', 'story_daily' => '5', 'story_len' => '200', 'story_log_days' => '30', 'story_prompt' => '', 'story_model' => '') as $k => $d) { $S[$k] = setting($k, $d); }
$page = max(1, (int)get('page', 1)); $per = 30;
$total = (int)val('SELECT COUNT(*) FROM dw_stories');
$list = rows('SELECT s.*, u.username FROM dw_stories s LEFT JOIN dw_users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT ' . (($page - 1) * $per) . ', ' . $per);
$today = date('Y-m-d 00:00:00');
$k = row('SELECT COALESCE(SUM(ok = 1), 0) okn, COALESCE(SUM(ok = 0 AND why <> ?), 0) non, COALESCE(SUM(why = ?), 0) errn, COALESCE(SUM(tok_in), 0) ti, COALESCE(SUM(tok_out), 0) tout FROM dw_story_log WHERE created_at >= ?', array('error', 'error', $today));
$rej = rows('SELECT l.*, u.username, u.nickname FROM dw_story_log l LEFT JOIN dw_users u ON u.id = l.user_id WHERE l.ok = 0 ORDER BY l.id DESC LIMIT 50');
$names = story_reasons();
$hasKey = setting('vet_key', '') !== '';
admin_head('산책이야기', 'story.php', '회원이 칠판 입간판에 쪽지(글과 사진)를 붙여 서로 나누는 곳입니다. 회원만 읽고 쓸 수 있고, 쪽지는 붙기 전에 <b>AI(Claude)</b>가 글과 사진을 읽어 광고·욕설·개인정보·산책이나 반려동물과 관계없는 내용이면 받지 않습니다. API 키는 <a href="vet.php">AI 동물병원</a>의 키를 같이 쓰며, 심사를 하지 못하면(키 없음·연결 장애) 쪽지는 붙지 않습니다.');
?>
<div class="kpis">
  <div class="kpi"><span>오늘 붙은 쪽지</span><b><?php echo nf($k['okn']); ?>장</b></div>
  <div class="kpi"><span>오늘 거절</span><b><?php echo nf($k['non']); ?>장</b></div>
  <div class="kpi"><span>오늘 심사 실패</span><b><?php echo nf($k['errn']); ?>건</b></div>
  <div class="kpi"><span>오늘 토큰 (입력/출력)</span><b><?php echo nf($k['ti']); ?> / <?php echo nf($k['tout']); ?></b></div>
</div>
<?php if (!$hasKey): ?><div class="card" style="border-left:4px solid #b5341f"><b>Claude API 키가 없어 지금은 모든 쪽지가 거절됩니다.</b> <a href="vet.php">AI 동물병원</a>에서 API 키를 넣어 주세요.</div><?php endif; ?>
<div class="grid g2">
<div class="card"><h2>설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <div class="row">
      <label class="check"><input type="checkbox" name="story_on" <?php echo $S['story_on'] === '1' ? 'checked' : ''; ?>> 산책이야기 사용</label>
      <label>이름 <small>메뉴와 칠판 제목 (14자까지)</small><input type="text" name="story_name" maxlength="14" value="<?php echo h($S['story_name']); ?>"></label>
    </div><div class="row">
      <label>회원 한 명의 하루 쪽지 수 <small>0 이면 제한 없음</small><input type="number" name="story_daily" min="0" max="200" value="<?php echo h($S['story_daily']); ?>"></label>
      <label>쪽지 글자 수<input type="number" name="story_len" min="20" max="500" value="<?php echo h($S['story_len']); ?>"></label>
      <label>심사 기록 보관 (일)<input type="number" name="story_log_days" min="1" max="365" value="<?php echo h($S['story_log_days']); ?>"></label>
    </div>
    <label>심사 모델<select name="story_model"><?php foreach ($models as $mk => $mn): ?><option value="<?php echo h($mk); ?>" <?php echo $mk === $S['story_model'] ? 'selected' : ''; ?>><?php echo h($mn); ?></option><?php endforeach; ?></select></label>
    <label>덧붙일 심사 기준 <small>기본 기준(광고·욕설·개인정보·주제와 무관·부적절한 사진 거절)에 더할 말. 비워도 됩니다</small><textarea name="story_prompt" rows="4" maxlength="2000" placeholder="예: 분양이나 교배 글은 받지 않습니다. 병원·미용실 이름을 적는 것은 괜찮습니다."><?php echo h($S['story_prompt']); ?></textarea></label>
    <div><button class="b pri">저장</button></div></form>
  <p class="hint">금칙어는 <a href="cafe.php">애견카페</a>의 금칙어 목록을 같이 씁니다. 금칙어나 링크가 든 쪽지는 AI를 부르지 않고 바로 거절합니다.</p>
</div>
<div class="card"><h2>심사 시험 <small class="hint">글을 넣어 통과하는지 미리 봅니다 (쪽지로 붙지는 않습니다)</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="test">
    <label>시험할 글<textarea name="text" rows="4" maxlength="500" placeholder="예: 오늘 한강에서 우리 콩이랑 5km 걸었어요!" required></textarea></label>
    <div><button class="b">심사해 보기</button></div></form>
  <p class="hint">시험과 회원의 쪽지 심사는 Anthropic 에 요금이 청구됩니다. 글만 있으면 보통 입력 천 토큰 안팎, 사진이 있으면 천여 토큰이 더 듭니다.</p>
</div>
</div>
<?php $sampleN = (int)val('SELECT COUNT(*) FROM dw_stories WHERE sample = 1'); if ($sampleN): ?>
<div class="card"><h2>예시 쪽지 <small><?php echo nf($sampleN); ?>장 · 작성자가 '도그워크 예시'로 보입니다</small></h2>
  <form method="post" data-confirm="예시 쪽지 <?php echo nf($sampleN); ?>장을 모두 내릴까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="samples_off"><button class="b danger">예시 쪽지 모두 내리기</button> <span class="hint">실제 이용자 쪽지가 쌓이면 눌러 주세요.</span></form>
</div>
<?php endif; ?>
<div class="card"><h2>붙은 쪽지 <small><?php echo nf($total); ?>장</small></h2><div class="table-wrap"><table>
<thead><tr><th>일시</th><th>회원</th><th>글</th><th>사진</th><th>상태</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $s): ?>
<tr><td><?php echo h(substr($s['created_at'], 0, 16)); ?></td><td><?php echo h(($s['username'] ? $s['username'] . ' ' : '') . $s['nickname']); ?></td>
  <td style="max-width:460px;white-space:pre-wrap"><?php echo h($s['body']); ?></td>
  <td><?php if ($s['photo_path']): ?><a href="<?php echo h(url($s['photo_path'])); ?>" target="_blank" rel="noopener"><img src="<?php echo h(url($s['photo_path'])); ?>" alt="" loading="lazy" style="width:72px;height:54px;object-fit:cover;border-radius:6px"></a><?php endif; ?></td>
  <td><?php echo badge((int)$s['status'] ? '공개' : '숨김', (int)$s['status'] ? 'ok' : 'no'); ?></td>
  <td style="white-space:nowrap"><form method="post" style="display:inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="<?php echo (int)$s['status'] ? 'hide' : 'show'; ?>"><input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>"><input type="hidden" name="page" value="<?php echo $page; ?>"><button class="b sm"><?php echo (int)$s['status'] ? '숨기기' : '보이기'; ?></button></form>
    <form method="post" style="display:inline" data-confirm="이 쪽지를 지울까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$s['id']; ?>"><input type="hidden" name="page" value="<?php echo $page; ?>"><button class="b sm">삭제</button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="6" class="empty">아직 붙은 쪽지가 없습니다.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($total > $per): ?><div class="pager"><?php for ($i = 1; $i <= ceil($total / $per); $i++): ?><a class="<?php echo $i === $page ? 'on' : ''; ?>" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a><?php endfor; ?></div><?php endif; ?>
</div>
<div class="toolbar">
  <form method="post" data-confirm="오래된 심사 기록을 지울까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="purge"><input type="number" name="days" value="<?php echo h($S['story_log_days']); ?>" min="0" style="width:80px"> 일 지난 심사 기록 <button class="b">지우기</button></form>
</div>
<div class="card"><h2>거절된 쪽지 <small>최근 50건 · 심사 기준을 다듬을 때 참고하세요</small></h2><div class="table-wrap"><table>
<thead><tr><th>일시</th><th>회원</th><th>글</th><th>사진</th><th>이유</th><th>설명</th></tr></thead><tbody>
<?php foreach ($rej as $l): ?>
<tr><td><?php echo h(substr($l['created_at'], 0, 16)); ?></td><td><?php echo h(($l['username'] ? $l['username'] . ' ' : '') . $l['nickname']); ?></td>
  <td style="max-width:420px;white-space:pre-wrap"><?php echo h($l['body']); ?></td><td><?php echo (int)$l['has_photo'] ? '있음' : ''; ?></td>
  <td><?php echo badge(isset($names[$l['why']]) ? $names[$l['why']] : $l['why'], 'no'); ?></td><td style="max-width:320px"><?php echo h($l['detail']); ?></td></tr>
<?php endforeach; if (!$rej): ?><tr><td colspan="6" class="empty">거절된 쪽지가 없습니다.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php admin_foot();
