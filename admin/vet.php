<?php
/** 도그워크(DogWalk) 관리자 - AI 동물병원 (Claude 상담) 설정과 상담 기록 */
require __DIR__ . '/_layout.php';
$models = array('claude-sonnet-5-5' => 'Claude Sonnet 5.5 (권장: 품질과 값의 균형)', 'claude-haiku-5-5' => 'Claude Haiku 5.5 (빠르고 저렴)', 'claude-opus-5-5' => 'Claude Opus 5.5 (가장 똑똑, 비쌈)');
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        save_settings_from_post(array('vet_on' => array('bool'), 'vet_name' => array('text', 14), 'vet_cost' => array('int', 0, 100000), 'vet_daily' => array('int', 0, 1000),
            'vet_keep_days' => array('int', 1, 3650), 'vet_prompt' => array('text', 4000)));
        $m = post('vet_model');
        if (preg_match('/^[a-z0-9.\-]{3,60}$/', $m)) { set_setting('vet_model', $m); }
        $k = post('vet_key');
        if ($k !== '' && strpos($k, '•') === false) { set_setting('vet_key', $k); }       // 비워 두면 그대로, 새로 적으면 바꾼다
        if (post('vet_key_clear') === '1') { set_setting('vet_key', ''); }
        if (setting('vet_name', '') === '') { set_setting('vet_name', '멍멍 동물병원'); }
        flash('AI 동물병원 설정을 저장했습니다.');
    } elseif ($act === 'test') {
        $r = vet_call(array(array('role' => 'user', 'content' => '강아지가 산책 뒤에 물을 많이 마셔요. 괜찮을까요? 한 문장으로만 답해 주세요.')), vet_prompt_default());
        if (isset($r['err'])) { flash('연결 실패: ' . vet_err_text($r), 'err'); }
        else { flash('연결 성공 · 답: ' . mb_substr($r['text'], 0, 200)); }
    } elseif ($act === 'delete') {
        q('DELETE FROM dw_vet_chat WHERE id = ?', array((int)post('id')));
        flash('상담 한 건을 지웠습니다.');
    } elseif ($act === 'purge') {
        $days = clampi(post('days'), 0, 3650);
        $n = q('DELETE FROM dw_vet_chat WHERE created_at < ?', array(date('Y-m-d H:i:s', time() - $days * 86400)))->rowCount();
        flash('상담 ' . nf($n) . '건을 지웠습니다.');
    }
    back('vet.php?' . http_build_query(array('user' => post('user'), 'page' => (int)post('page', 1))));
}
$S = array();
foreach (array('vet_on' => '1', 'vet_name' => '멍멍 동물병원', 'vet_cost' => '10', 'vet_daily' => '30', 'vet_model' => 'claude-sonnet-5-5', 'vet_keep_days' => '90', 'vet_prompt' => '', 'vet_key' => '') as $k => $d) { $S[$k] = setting($k, $d); }
$user = get('user'); $page = max(1, (int)get('page', 1)); $per = 30; $where = '1'; $arg = array();
if ($user !== '') { $where .= ' AND (u.username = ? OR u.nickname = ?)'; $arg[] = $user; $arg[] = $user; }
$total = (int)val("SELECT COUNT(*) FROM dw_vet_chat c LEFT JOIN dw_users u ON u.id = c.user_id WHERE $where", $arg);
$list = rows("SELECT c.*, u.username, u.nickname FROM dw_vet_chat c LEFT JOIN dw_users u ON u.id = c.user_id WHERE $where ORDER BY c.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
$today = row("SELECT COUNT(*) n, COALESCE(SUM(cost),0) p, COALESCE(SUM(tok_in),0) ti, COALESCE(SUM(tok_out),0) tout FROM dw_vet_chat WHERE ok = 1 AND created_at >= ?", array(date('Y-m-d 00:00:00')));
$fail = (int)val("SELECT COUNT(*) FROM dw_vet_chat WHERE ok = 0 AND created_at >= ?", array(date('Y-m-d 00:00:00')));
$lastFail = row('SELECT created_at, answer FROM dw_vet_chat WHERE ok = 0 ORDER BY id DESC LIMIT 1');
$curlOk = function_exists('curl_init');
$keyShow = $S['vet_key'] === '' ? '' : substr($S['vet_key'], 0, 10) . '••••••' . substr($S['vet_key'], -4);
admin_head('AI 동물병원', 'vet.php', '코스마다 길가에 동물병원이 있습니다. 문 앞 초록 표시에서 들어가면 왼쪽에 의사 선생님 캐릭터, 오른쪽에 AI 상담 창이 열립니다. 상담은 Anthropic 의 <b>Claude API</b> 로 답하고, 회원이 질문을 하나 보낼 때마다 정한 포인트를 씁니다 (답을 받지 못하면 자동으로 돌려줍니다).');
?>
<div class="kpis">
  <div class="kpi"><span>오늘 상담</span><b><?php echo nf($today['n']); ?>건</b></div>
  <div class="kpi"><span>오늘 쓴 포인트</span><b><?php echo nf($today['p']); ?>P</b></div>
  <div class="kpi"><span>오늘 토큰 (입력/출력)</span><b><?php echo nf($today['ti']); ?> / <?php echo nf($today['tout']); ?></b></div>
  <div class="kpi"><span>오늘 실패 (환불)</span><b><?php echo nf($fail); ?>건</b></div>
</div>
<?php if (!$curlOk): ?><div class="card" style="border-left:4px solid #b5341f"><b>PHP curl 확장이 꺼져 있습니다.</b> php.ini 에서 extension=curl 앞의 ; 를 지우고 Apache 를 다시 시작하세요.</div><?php endif; ?>
<?php if ($lastFail): ?><div class="card" style="border-left:4px solid #b5341f"><h2>최근 실패 이유 <small><?php echo h(substr($lastFail['created_at'], 0, 16)); ?></small></h2><p style="margin:0"><?php echo h($lastFail['answer']); ?></p><p class="hint">고친 뒤 아래 [연결 시험] 으로 확인하세요.</p></div><?php endif; ?>
<div class="card"><h2>상담 설정</h2>
  <form method="post" class="f" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <div class="row">
      <label class="check"><input type="checkbox" name="vet_on" <?php echo $S['vet_on'] === '1' ? 'checked' : ''; ?>> 산책길에 동물병원 세우기</label>
      <label>병원 이름 <small>간판과 상담 창 제목 (14자까지)</small><input type="text" name="vet_name" maxlength="14" value="<?php echo h($S['vet_name']); ?>"></label>
    </div><div class="row">
      <label>질문 하나에 쓰는 포인트 <small>0 이면 무료</small><input type="number" name="vet_cost" min="0" max="100000" value="<?php echo h($S['vet_cost']); ?>"></label>
      <label>회원 한 명의 하루 질문 수 <small>0 이면 제한 없음</small><input type="number" name="vet_daily" min="0" max="1000" value="<?php echo h($S['vet_daily']); ?>"></label>
      <label>상담 기록 보관 (일)<input type="number" name="vet_keep_days" min="1" max="3650" value="<?php echo h($S['vet_keep_days']); ?>"></label>
    </div><div class="row">
      <label>Claude API 키 <small><a href="https://console.anthropic.com/" target="_blank" rel="noopener">console.anthropic.com</a> 에서 만든 키 (sk-ant-…). 비워 두면 바꾸지 않습니다<?php echo $keyShow !== '' ? ' · 지금: ' . h($keyShow) : ' · 아직 없음'; ?></small><input type="password" name="vet_key" value="" placeholder="sk-ant-..."></label>
      <label>모델<select name="vet_model"><?php $hit = false; foreach ($models as $k => $n): $hit = $hit || $k === $S['vet_model']; ?><option value="<?php echo h($k); ?>" <?php echo $k === $S['vet_model'] ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; if (!$hit): ?><option value="<?php echo h($S['vet_model']); ?>" selected><?php echo h($S['vet_model']); ?></option><?php endif; ?></select></label>
      <?php if ($S['vet_key'] !== ''): ?><label class="check"><input type="checkbox" name="vet_key_clear" value="1"> 저장된 키 지우기</label><?php endif; ?>
    </div><div class="row">
      <label>상담 선생님 지침 (시스템 프롬프트) <small>비워 두면 기본 지침을 씁니다: 친절한 수의사, 짧고 쉬운 답, 진단·약 용량은 말하지 않음, 응급 신호면 바로 병원 안내</small><textarea name="vet_prompt" rows="5" maxlength="4000" placeholder="<?php echo h(vet_prompt_default()); ?>"><?php echo h($S['vet_prompt']); ?></textarea></label>
    </div>
    <div><button class="b pri">저장</button></div></form>
  <form method="post" style="margin-top:10px"><?php echo csrf_field(); ?><input type="hidden" name="act" value="test"><button class="b">연결 시험 (짧은 질문 하나 보내기)</button></form>
  <p class="hint">시험 질문과 회원의 상담은 Anthropic 에 요금이 청구됩니다. 질문 하나는 보통 입력 수백~천여 토큰, 출력 수백 토큰입니다.</p>
</div>
<div class="toolbar">
  <form method="get"><input type="search" name="user" value="<?php echo h($user); ?>" placeholder="회원 아이디 또는 별명"><button class="b">보기</button></form>
  <form method="post" data-confirm="오래된 상담 기록을 지울까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="purge"><input type="number" name="days" value="<?php echo h($S['vet_keep_days']); ?>" min="0" style="width:80px"> 일 지난 기록 <button class="b">지우기</button></form>
</div>
<div class="card"><h2>상담 기록 <small><?php echo nf($total); ?>건</small></h2><div class="table-wrap"><table>
<thead><tr><th>일시</th><th>회원</th><th>질문</th><th>답</th><th>포인트</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $c): ?>
<tr><td><?php echo h(substr($c['created_at'], 0, 16)); ?></td><td><?php echo h(($c['username'] ? $c['username'] . ' ' : '') . $c['nickname']); ?></td>
  <td style="max-width:260px"><?php echo h(mb_substr($c['question'], 0, 120)); ?></td>
  <td style="max-width:420px"><?php echo (int)$c['ok'] ? h(mb_substr($c['answer'], 0, 220)) : '<span style="color:#b5341f">실패 ' . h(mb_substr($c['answer'], 0, 120)) . '</span>'; ?></td>
  <td><?php echo nf($c['cost']); ?>P</td>
  <td><form method="post" data-confirm="이 상담을 지울까요?"><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>"><button class="b sm">삭제</button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="6" class="empty">아직 상담 기록이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($total > $per): ?><div class="pager"><?php for ($i = 1; $i <= ceil($total / $per); $i++): ?><a class="<?php echo $i === $page ? 'on' : ''; ?>" href="?<?php echo h(http_build_query(array('user' => $user, 'page' => $i))); ?>"><?php echo $i; ?></a><?php endfor; ?></div><?php endif; ?>
</div>
<?php admin_foot();
