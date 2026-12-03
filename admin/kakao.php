<?php
require __DIR__ . '/_layout.php';
require DW_ROOT . '/inc/notify.php';
$events = notify_events(); $sample = notify_sample_vars();
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        save_settings_from_post(array('kakao_enabled' => array('bool'), 'kakao_from' => array('int', 0, 23), 'kakao_to' => array('int', 1, 24), 'kakao_sms' => array('bool'), 'kakao_sender' => array('text', 20),
            'remind_enabled' => array('bool'), 'remind_at' => array('int', 6, 21)));
        if (post('iwinv_key') !== '') { set_setting('iwinv_key', post('iwinv_key')); }
        if (isset($_POST['clear_key'])) { set_setting('iwinv_key', ''); }
        $tpl = array();
        foreach ($events as $k => $e) {
            $tpl[$k] = array('code' => cut(post('code_' . $k), 40), 'content' => mb_substr(isset($_POST['content_' . $k]) ? str_replace("\r\n", "\n", trim((string)$_POST['content_' . $k])) : '', 0, 1000),
                'cool' => clampi(post('cool_' . $k), 0, 720), 'quiet' => isset($_POST['quiet_' . $k]) ? 1 : 0);
        }
        set_setting('kakao_tpl', json_encode($tpl, JSON_UNESCAPED_UNICODE));
        flash('알림톡 설정을 저장했습니다.');
    } elseif ($act === 'test') {
        $ev = post('event'); $phone = preg_replace('/\D/', '', post('phone'));
        if (!isset($events[$ev]) || strlen($phone) < 10) { flash('받을 번호와 보낼 알림을 확인해 주세요.', 'warn'); }
        else { $r = kakao_send(null, $phone, $ev, $sample, true); flash('시험 보내기: ' . $r[1], $r[0] ? 'ok' : 'warn'); }
    } elseif ($act === 'balance') { $r = iwinv_call('/api/charge/', null); flash('잔액 조회: ' . ($r[0] && isset($r[2]['charge']) ? nf($r[2]['charge']) . '원' : $r[1]), $r[0] ? 'ok' : 'warn'); }
    elseif ($act === 'run') { set_setting('last_cron', time()); flash('지금 확인해서 ' . run_scheduled() . '명에게 산책 알림을 보냈습니다.'); }
    elseif ($act === 'newkey') { set_setting('cron_key', bin2hex(random_bytes(12))); flash('예약 실행 키를 새로 만들었습니다. 작업 스케줄러의 주소도 바꿔 주세요.'); }
    back('kakao.php');
}
$S = settings_all(); $tpls = kakao_templates(); $key = $S['iwinv_key'];
$page = max(1, (int)get('page', 1)); $per = 10; $total = (int)val('SELECT COUNT(*) FROM dw_kakao_log');
$logs = rows('SELECT l.*, u.username, u.nickname FROM dw_kakao_log l LEFT JOIN dw_users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT ' . (($page - 1) * $per) . ", $per");
admin_head('카카오 알림톡', 'kakao.php', '오늘 산책을 잊었을 때, 그리고 포인트 충전·지급이나 연속 산책 보너스가 생겼을 때 수신에 동의한 회원에게 카카오 알림톡을 보냅니다 (iwinv 메시지 서비스). 알림톡은 카카오 검수를 통과한 템플릿 내용 그대로만 나갑니다. iwinv 콘솔에서 템플릿을 등록·승인받은 뒤, 그 템플릿 코드와 내용을 아래에 똑같이 넣어 주세요.');
?>
<div class="kpis">
  <div class="kpi"><span>상태</span><b><?php echo $S['kakao_enabled'] === '1' ? '켜짐' : '꺼짐'; ?></b></div>
  <div class="kpi"><span>수신 동의 회원</span><b><?php echo nf(val('SELECT COUNT(*) FROM dw_users WHERE kakao_agree = 1 AND phone IS NOT NULL')); ?>명</b></div>
  <div class="kpi"><span>오늘 보냄</span><b><?php echo nf(val('SELECT COUNT(*) FROM dw_kakao_log WHERE ok = 1 AND created_at >= ?', array(date('Y-m-d 00:00:00')))); ?>건</b></div>
  <div class="kpi"><span>마지막 확인</span><b style="font-size:16px"><?php echo (int)$S['last_cron'] ? date('m-d H:i', (int)$S['last_cron']) : '-'; ?></b></div>
</div>
<form method="post" class="f" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
<div class="card"><h2>기본 설정</h2>
  <label class="check"><input type="checkbox" name="kakao_enabled" <?php echo $S['kakao_enabled'] === '1' ? 'checked' : ''; ?>> 알림톡 보내기 켜기 <small>(켜면 회원가입·내 정보 화면에 휴대폰 번호와 수신 동의 칸이 보입니다)</small></label>
  <div class="row">
    <label>iwinv API 키 <small><?php echo $key !== '' ? '저장됨 (' . strlen($key) . '자, ' . h(substr($key, 0, 4)) . '…' . h(substr($key, -4)) . ') · 바꿀 때만 입력' : '입력 필요'; ?></small><input type="password" name="iwinv_key" autocomplete="new-password"></label>
    <label>보내는 시간대 (시부터)<input type="number" name="kakao_from" min="0" max="23" value="<?php echo h($S['kakao_from']); ?>"></label>
    <label>(시 전까지) <small>밤에는 보내지 않습니다</small><input type="number" name="kakao_to" min="1" max="24" value="<?php echo h($S['kakao_to']); ?>"></label>
  </div>
  <div class="row">
    <label class="check"><input type="checkbox" name="kakao_sms" <?php echo $S['kakao_sms'] === '1' ? 'checked' : ''; ?>> 알림톡을 못 받으면 문자로 대신 보내기 <small>(문자 요금은 iwinv 에서 따로 나갑니다)</small></label>
    <label>문자 발신번호 <small>iwinv '발신번호 관리'에 등록된 번호</small><input type="text" name="kakao_sender" maxlength="20" value="<?php echo h($S['kakao_sender']); ?>"></label>
    <label class="check"><input type="checkbox" name="clear_key"> 저장된 API 키 지우기</label>
  </div>
  <h3>산책 알림</h3>
  <div class="row">
    <label class="check"><input type="checkbox" name="remind_enabled" <?php echo $S['remind_enabled'] === '1' ? 'checked' : ''; ?>> 오늘 산책하지 않은 회원에게 알리기 <small>(알림톡·푸시 공통, 하루 한 번, 한 번이라도 산책한 회원만)</small></label>
    <label>알리는 시각 (시) <small>이 시각부터 22시 전까지 확인될 때 보냅니다</small><input type="number" name="remind_at" min="6" max="21" value="<?php echo h($S['remind_at']); ?>"></label>
  </div>
</div>
<div class="card"><h2>알림별 템플릿</h2>
  <p class="hint">"쉬는 시간"은 같은 회원에게 이 알림을 다시 보내기까지 기다리는 시간입니다. "보내는 시간대 지키기"를 켠 알림은 밤에 생기면 보내지 않습니다. 변수 버튼을 누르면 내용에 들어갑니다.</p>
  <?php foreach ($events as $k => $e): $t = isset($tpls[$k]) ? $tpls[$k] : array('code' => '', 'content' => '', 'cool' => 0, 'quiet' => $k === 'remind' ? 1 : 0); ?>
  <div class="tpl"><div class="f">
      <div><b><?php echo $e[0]; ?></b> <span class="hint"><?php echo $e[1]; ?></span></div>
      <div class="row"><label>템플릿 코드 <small>iwinv 에서 승인된 코드</small><input type="text" name="code_<?php echo $k; ?>" maxlength="40" value="<?php echo h($t['code']); ?>"></label>
        <label>쉬는 시간 <small>시간 · 0=없음</small><input type="number" name="cool_<?php echo $k; ?>" min="0" max="720" value="<?php echo (int)$t['cool']; ?>"></label>
        <label class="check"><input type="checkbox" name="quiet_<?php echo $k; ?>" <?php echo !empty($t['quiet']) ? 'checked' : ''; ?>> 보내는 시간대 지키기</label></div>
      <label>템플릿 내용 <small>등록한 내용과 글자 하나까지 같아야 합니다</small><textarea name="content_<?php echo $k; ?>" id="ta_<?php echo $k; ?>" data-preview="pv_<?php echo $k; ?>" data-vars="<?php echo h(json_encode($sample, JSON_UNESCAPED_UNICODE)); ?>"><?php echo h($t['content']); ?></textarea></label>
      <div class="vars"><?php foreach ($e[2] as $v): ?><button type="button" data-insert="ta_<?php echo $k; ?>">#{<?php echo $v; ?>}</button><?php endforeach; ?></div>
    </div><div><div class="hint">미리 보기 (예시 값)</div><p class="preview" id="pv_<?php echo $k; ?>"></p></div></div>
  <?php endforeach; ?>
  <div style="margin-top:16px"><button class="b pri">저장</button></div>
</div></form>
<div class="grid g2">
<div class="card"><h2>iwinv 연결 확인 · 시험 보내기</h2>
  <form method="post" class="acts" style="margin-bottom:12px"><?php echo csrf_field(); ?><button class="b" name="act" value="balance">잔액 조회</button></form>
  <form method="post" class="inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="test">
    <label>받을 휴대폰 번호<input type="text" name="phone" maxlength="13" placeholder="01012345678" required></label>
    <label>보낼 알림<select name="event"><?php foreach ($events as $k => $e): ?><option value="<?php echo $k; ?>"><?php echo $e[0]; ?></option><?php endforeach; ?></select></label><button class="b pri">시험 보내기</button></form>
  <p class="hint">저장된 템플릿 코드와 내용으로, 변수에는 예시 값을 넣어 보냅니다. 저장하지 않은 변경은 반영되지 않습니다.</p></div>
<div class="card"><h2>언제 보내나요</h2>
  <p>사이트에 접속이 있으면 5분마다 자동으로 확인해서 보낼 알림을 보냅니다. 접속이 없을 때도 제때 보내려면 작업 스케줄러(cron)에 10~30분 간격으로 아래 주소를 열거나 <code>php cron.php</code> 를 실행하도록 등록하세요.</p>
  <p><code><?php echo h(full_url('cron.php?key=' . $S['cron_key'])); ?></code></p>
  <form method="post" class="acts"><?php echo csrf_field(); ?><button class="b" name="act" value="run">지금 확인해서 보내기</button><button class="b" name="act" value="newkey" data-confirm="예약 실행 키를 새로 만들까요? 등록해 둔 주소는 더 이상 동작하지 않습니다.">예약 실행 키 새로 만들기</button></form></div>
</div>
<div class="card"><div class="card-head"><h2>보낸 기록</h2><span>전체 <?php echo nf($total); ?>건 · 180일 보관</span></div><div class="table-wrap"><table><thead><tr><th>일시</th><th>회원</th><th>번호</th><th>알림</th><th>내용</th><th>결과</th></tr></thead><tbody>
<?php foreach ($logs as $l): ?><tr><td><?php echo h(substr($l['created_at'], 0, 16)); ?></td><td><?php echo h($l['username'] ? $l['username'] . ' ' . $l['nickname'] : '시험'); ?></td><td><?php echo h(substr($l['phone'], 0, 3) . '-****-' . substr($l['phone'], -4)); ?></td>
  <td><?php echo h(isset($events[$l['event']]) ? $events[$l['event']][0] : $l['event']); ?><br><span class="hint"><?php echo h($l['template']); ?></span></td><td class="wrap" style="white-space:pre-line"><?php echo h($l['content']); ?></td><td class="wrap"><?php echo badge($l['ok'] ? '요청됨' : '실패', $l['ok'] ? 'ok' : 'no'); ?> <?php echo h($l['result']); ?></td></tr>
<?php endforeach; if (!$logs): ?><tr><td colspan="6" class="empty">보낸 기록이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div><?php echo pager($total, $per, $page); ?></div>
<?php admin_foot();
