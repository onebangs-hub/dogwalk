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
    } elseif ($act === 'tts_save') {                          // 상담 읽어 주기 설정
        save_settings_from_post(array('vet_tts_on' => array('bool'), 'vet_tts_auto' => array('bool'), 'vet_tts_rate' => array('int', 70, 140), 'vet_tts_pitch' => array('int', -5, 5),
            'vet_tts_daily' => array('int', 0, 100000), 'vet_tts_bvoice' => array('text', 80), 'vet_tts_cemotion' => array('int', 0, 2)));
        $e = post('vet_tts_engine'); if (in_array($e, array('browser', 'google', 'clova'), true)) { set_setting('vet_tts_engine', $e); }
        $gv = post('vet_tts_gvoice'); if (preg_match('/^ko-KR-[A-Za-z0-9-]{3,40}$/', $gv)) { set_setting('vet_tts_gvoice', $gv); }
        $cv = post('vet_tts_cvoice'); if (preg_match('/^[a-z_-]{2,30}$/', $cv)) { set_setting('vet_tts_cvoice', $cv); }
        foreach (array('vet_tts_gkey', 'vet_tts_cid', 'vet_tts_csec') as $kk) { $v = trim(post($kk)); if ($v !== '' && strpos($v, '•') === false) { set_setting($kk, $v); } if (post($kk . '_clear') === '1') { set_setting($kk, ''); } }
        flash(tts_server_ready() || setting('vet_tts_engine') === 'browser' ? '상담 읽어 주기 설정을 저장했습니다.' : '저장했습니다. 고른 음성 엔진의 열쇠가 없어 지금은 이 기기 음성으로 읽습니다.', tts_server_ready() || setting('vet_tts_engine') === 'browser' ? 'ok' : 'warn');
        back('vet.php#tts');
    } elseif ($act === 'tts_preview') {                       // 미리 듣기 (저장하지 않은 값으로)
        $o = array('engine' => post('vet_tts_engine'), 'rate' => (int)post('vet_tts_rate', 100), 'pitch' => (int)post('vet_tts_pitch', 0), 'emotion' => (int)post('vet_tts_cemotion', 0));
        $o['voice'] = $o['engine'] === 'google' ? post('vet_tts_gvoice') : post('vet_tts_cvoice');
        foreach (array('gkey' => 'vet_tts_gkey', 'cid' => 'vet_tts_cid', 'csec' => 'vet_tts_csec') as $ok => $kk) { $v = trim(post($kk)); if ($v !== '' && strpos($v, '•') === false) { $o[$ok] = $v; } }
        $txt = mb_substr(trim(post('text')), 0, 200); if ($txt === '') { $txt = '안녕하세요, 멍멍 동물병원 수의사예요. 산책 뒤에 발을 핥는 건 흔한 일이에요. 미지근한 물로 씻고 잘 말려 주세요.'; }
        $r = in_array($o['engine'], array('google', 'clova'), true) ? tts_synth($txt, $o) : array('err' => '이 기기 음성은 브라우저에서 바로 들려 드립니다.');
        if (isset($r['err'])) { json_out(array('ok' => false, 'msg' => $r['err']), 400); }
        header('Content-Type: audio/mpeg'); echo $r['mp3']; exit;
    } elseif ($act === 'test') {
        $r = vet_call(array(array('role' => 'user', 'content' => '강아지가 산책 뒤에 물을 많이 마셔요. 괜찮을까요? 한 문장으로만 답해 주세요.')), vet_prompt_default());
        if (isset($r['err'])) { flash('연결 실패: ' . vet_err_text($r), 'err'); }
        else { set_setting('vet_ok_at', now()); flash('연결 성공 · 답: ' . mb_substr($r['text'], 0, 200)); }   // 성공하면 그 전의 실패는 더 보이지 않는다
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
$lastFail = row('SELECT id, created_at, answer FROM dw_vet_chat WHERE ok = 0 ORDER BY id DESC LIMIT 1');
// 그 뒤에 상담이 한 번이라도 잘 됐거나 [연결 시험] 이 성공했으면 지난 실패는 해결된 것으로 보고 감춘다
if ($lastFail && ((int)val('SELECT COUNT(*) FROM dw_vet_chat WHERE ok = 1 AND id > ?', array($lastFail['id'])) > 0 || setting('vet_ok_at', '') > $lastFail['created_at'])) { $lastFail = null; }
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
<?php
$T = array(); foreach (array('vet_tts_on', 'vet_tts_auto', 'vet_tts_engine', 'vet_tts_rate', 'vet_tts_pitch', 'vet_tts_bvoice', 'vet_tts_daily', 'vet_tts_gkey', 'vet_tts_gvoice', 'vet_tts_cid', 'vet_tts_csec', 'vet_tts_cvoice', 'vet_tts_cemotion') as $k) { $T[$k] = setting($k); }
$mask = function ($v) { return $v === '' ? '아직 없음' : '지금: ' . mb_substr($v, 0, 4) . '••••' . mb_substr($v, -3); };
$used = (int)val('SELECT COALESCE(SUM(chars),0) FROM dw_tts_use WHERE day = CURDATE()'); $used30 = (int)val('SELECT COALESCE(SUM(chars),0) FROM dw_tts_use WHERE day > CURDATE() - INTERVAL 30 DAY');
?>
<div class="card" id="tts"><h2>상담 읽어 주기 (음성) <small>오늘 서버 음성 <?php echo nf($used); ?>자 · 30일 <?php echo nf($used30); ?>자</small></h2>
  <form method="post" class="f" autocomplete="off" id="ttsForm"><?php echo csrf_field(); ?><input type="hidden" name="act" value="tts_save">
    <div class="row">
      <label class="check"><input type="checkbox" name="vet_tts_on" <?php echo $T['vet_tts_on'] === '1' ? 'checked' : ''; ?>> 상담을 소리로 읽어 주기</label>
      <label class="check"><input type="checkbox" name="vet_tts_auto" <?php echo $T['vet_tts_auto'] === '1' ? 'checked' : ''; ?>> 처음부터 [음성 켜짐] <small>회원이 끄고 켠 것은 그 기기에 기억됩니다</small></label>
    </div><div class="row">
      <label>목소리 엔진<select name="vet_tts_engine" id="ttsEngine">
        <option value="browser" <?php echo $T['vet_tts_engine'] === 'browser' ? 'selected' : ''; ?>>회원 기기의 음성 (무료, 기기마다 목소리가 다름)</option>
        <option value="google" <?php echo $T['vet_tts_engine'] === 'google' ? 'selected' : ''; ?>>Google Cloud TTS (가장 자연스러움, 유료)</option>
        <option value="clova" <?php echo $T['vet_tts_engine'] === 'clova' ? 'selected' : ''; ?>>네이버 CLOVA Voice (한국어 목소리 다양, 유료)</option>
      </select></label>
      <label>빠르기 <small><b id="ttsRateV"><?php echo (int)$T['vet_tts_rate']; ?></b>% (100 = 보통)</small><input type="range" name="vet_tts_rate" min="70" max="140" step="5" value="<?php echo (int)$T['vet_tts_rate']; ?>" oninput="ttsRateV.textContent=this.value"></label>
      <label>높낮이 <small><b id="ttsPitchV"><?php echo (int)$T['vet_tts_pitch']; ?></b> (0 = 보통, Google Chirp3 목소리는 바뀌지 않음)</small><input type="range" name="vet_tts_pitch" min="-5" max="5" step="1" value="<?php echo (int)$T['vet_tts_pitch']; ?>" oninput="ttsPitchV.textContent=this.value"></label>
    </div>
    <div class="row tts-eng" data-eng="browser">
      <label>기기 음성 이름에 들어간 말 <small>비워 두면 자연스러운 목소리를 알아서 고릅니다. 아래 목록은 지금 이 컴퓨터의 한국어 음성입니다 (휴대폰마다 다릅니다)</small><input type="text" name="vet_tts_bvoice" maxlength="80" list="ttsBList" value="<?php echo h($T['vet_tts_bvoice']); ?>" placeholder="예: Google, Yuna, SunHi"><datalist id="ttsBList"></datalist></label>
    </div>
    <div class="row tts-eng" data-eng="google">
      <label>Google API 키 <small><a href="https://console.cloud.google.com/apis/library/texttospeech.googleapis.com" target="_blank" rel="noopener">Cloud Text-to-Speech API</a> 를 켜고 만든 API 키 · <?php echo h($mask($T['vet_tts_gkey'])); ?></small><input type="password" name="vet_tts_gkey" value="" placeholder="AIza..."></label>
      <label>목소리<select name="vet_tts_gvoice"><?php $hit = false; foreach (tts_voices_google() as $k => $n): $hit = $hit || $k === $T['vet_tts_gvoice']; ?><option value="<?php echo h($k); ?>" <?php echo $k === $T['vet_tts_gvoice'] ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; if (!$hit && $T['vet_tts_gvoice'] !== ''): ?><option selected><?php echo h($T['vet_tts_gvoice']); ?></option><?php endif; ?></select></label>
      <?php if ($T['vet_tts_gkey'] !== ''): ?><label class="check"><input type="checkbox" name="vet_tts_gkey_clear" value="1"> 저장된 키 지우기</label><?php endif; ?>
    </div>
    <div class="row tts-eng" data-eng="clova">
      <label>CLOVA Client ID <small>네이버 클라우드 콘솔 › Application 에서 CLOVA Voice 를 고르고 받은 값 · <?php echo h($mask($T['vet_tts_cid'])); ?></small><input type="password" name="vet_tts_cid" value=""></label>
      <label>CLOVA Client Secret <small><?php echo h($mask($T['vet_tts_csec'])); ?></small><input type="password" name="vet_tts_csec" value=""></label>
      <label>목소리<select name="vet_tts_cvoice"><?php foreach (tts_voices_clova() as $k => $n): ?><option value="<?php echo h($k); ?>" <?php echo $k === $T['vet_tts_cvoice'] ? 'selected' : ''; ?>><?php echo h($n); ?></option><?php endforeach; ?></select></label>
      <label>감정 <small>Pro 목소리 일부와 아라만</small><select name="vet_tts_cemotion"><option value="0" <?php echo $T['vet_tts_cemotion'] === '0' ? 'selected' : ''; ?>>보통</option><option value="2" <?php echo $T['vet_tts_cemotion'] === '2' ? 'selected' : ''; ?>>밝게</option><option value="1" <?php echo $T['vet_tts_cemotion'] === '1' ? 'selected' : ''; ?>>차분하게</option></select></label>
    </div>
    <div class="row tts-eng" data-eng="google clova">
      <label>회원 한 명의 하루 서버 음성 글자 수 <small>넘으면 그날은 기기 음성으로 읽습니다. 0 이면 제한 없음. Google 은 한 번 만든 문장을 저장해 다시 쓰므로 같은 문장은 다시 세지 않습니다</small><input type="number" name="vet_tts_daily" min="0" max="100000" value="<?php echo (int)$T['vet_tts_daily']; ?>"></label>
    </div>
    <div class="row"><label>미리 듣기 문장<input type="text" id="ttsText" maxlength="200" value="안녕하세요, 멍멍 동물병원 수의사예요. 산책 뒤에 발을 핥는 건 흔한 일이에요. 미지근한 물로 씻고 잘 말려 주세요."></label></div>
    <div><button class="b pri">저장</button> <button type="button" class="b" id="ttsPrev">미리 듣기</button> <span class="hint" id="ttsMsg"></span></div>
  </form>
  <p class="hint">요금은 고른 회사가 청구합니다. Google 은 Chirp3 HD·Neural2 목소리가 매달 일정 글자까지 무료이고, CLOVA Voice 는 글자 수만큼 청구됩니다. 서버 음성이 안 될 때는 자동으로 회원 기기의 음성으로 읽습니다.</p>
</div>
<script>
(function () {
  var f = document.getElementById('ttsForm'), eng = document.getElementById('ttsEngine'), msg = document.getElementById('ttsMsg'), audio = null;
  function paint() { [].forEach.call(f.querySelectorAll('.tts-eng'), function (r) { r.style.display = r.getAttribute('data-eng').split(' ').indexOf(eng.value) >= 0 ? '' : 'none'; }); }
  eng.addEventListener('change', paint); paint();
  function fill() {                                           // 이 컴퓨터의 한국어 음성 목록
    if (!('speechSynthesis' in window)) return;
    var dl = document.getElementById('ttsBList'); dl.innerHTML = '';
    speechSynthesis.getVoices().filter(function (v) { return /^ko/i.test(v.lang); }).forEach(function (v) { var o = document.createElement('option'); o.value = v.name; dl.appendChild(o); });
  }
  if ('speechSynthesis' in window) { fill(); speechSynthesis.onvoiceschanged = fill; }
  document.getElementById('ttsPrev').addEventListener('click', function () {
    var text = document.getElementById('ttsText').value; msg.textContent = '';
    if (audio) audio.pause();
    if (eng.value === 'browser') {
      if (!('speechSynthesis' in window)) { msg.textContent = '이 브라우저는 음성을 지원하지 않습니다.'; return; }
      speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text), want = f.vet_tts_bvoice.value.trim().toLowerCase();
      var vs = speechSynthesis.getVoices().filter(function (v) { return /^ko/i.test(v.lang); });
      u.lang = 'ko-KR'; u.voice = (want && vs.filter(function (v) { return v.name.toLowerCase().indexOf(want) >= 0; })[0]) || vs.filter(function (v) { return /google/i.test(v.name); })[0] || vs[0] || null;
      u.rate = f.vet_tts_rate.value / 100; u.pitch = 1 + f.vet_tts_pitch.value * 0.08;
      msg.textContent = u.voice ? '목소리: ' + u.voice.name : '한국어 음성이 없는 기기입니다.';
      speechSynthesis.speak(u); return;
    }
    var fd = new FormData(f); fd.set('act', 'tts_preview'); fd.set('text', text);
    msg.textContent = '만드는 중…';
    fetch('vet.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) {
      if (r.ok && /audio/.test(r.headers.get('content-type') || '')) return r.blob();
      return r.json().then(function (j) { throw new Error(j.msg || '실패'); });
    }).then(function (b) { msg.textContent = ''; audio = new Audio(URL.createObjectURL(b)); audio.play(); })
      .catch(function (e) { msg.textContent = '만들지 못했습니다: ' + e.message; });
  });
})();
</script>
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
