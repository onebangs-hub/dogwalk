<?php
require __DIR__ . '/_layout.php';
require DW_ROOT . '/inc/notify.php';
$me = $GLOBALS['admin_user'];
$kinds = array('remind' => '산책 알림', 'points' => '포인트 지급', 'charge' => '충전 완료', 'cancel' => '충전 취소', 'streak' => '연속 산책 보너스', 'notice' => '공지');
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        save_settings_from_post(array('push_enabled' => array('bool'), 'push_subject' => array('text', 120)));
        $ev = array(); foreach ($kinds as $k => $n) { if (isset($_POST['ev_' . $k])) { $ev[] = $k; } }
        set_setting('push_events', implode(',', $ev));
        if (setting('push_enabled') === '1' && setting('vapid_private') === '') { if (!vapid_make()) { set_setting('push_enabled', '0'); flash('서버 열쇠를 만들지 못했습니다. PHP openssl 확장(EC 지원)을 확인해 주세요.' . (($oe = ossl_error()) !== '' ? ' (' . $oe . ')' : '') . (function_exists('openssl_pkey_new') ? '' : ' (openssl 확장이 꺼져 있음)'), 'warn'); back('push.php'); } }
        flash('푸시 설정을 저장했습니다.');
    } elseif ($act === 'newkey') { q('DELETE FROM dw_push_subs'); q('DELETE FROM dw_push_queue'); $ok = vapid_make(); flash($ok ? '서버 열쇠를 새로 만들었습니다. 회원은 알림을 다시 켜야 합니다.' : '서버 열쇠를 만들지 못했습니다. ' . ossl_error(), $ok ? 'ok' : 'warn'); }
    elseif ($act === 'test') { $n = push_send($me['id'], 'notice', '도그워크 시험 알림', '이 알림이 보이면 푸시가 잘 동작하는 것입니다.', full_url('index.php'), true); flash('내 기기 ' . $n . '대로 시험 알림을 보냈습니다.' . ($n === 0 ? ' 이 계정으로 내 정보 화면에서 [알림 켜기]를 먼저 눌러 주세요.' : ''), $n ? 'ok' : 'warn'); }
    elseif ($act === 'notice') {
        $title = cut(post('title'), 60); $body = cut(post('body'), 200); $to = post('username'); $link = filter_var(post('url'), FILTER_VALIDATE_URL) ? post('url') : full_url('index.php');
        if ($title === '' || $body === '') { flash('제목과 내용을 적어 주세요.', 'warn'); }
        elseif ($to !== '') { $t = row('SELECT id FROM dw_users WHERE username = ?', array($to)); if ($t) { flash($to . ' 회원의 기기 ' . push_send($t['id'], 'notice', $title, $body, $link, true) . '대로 보냈습니다.'); } else { flash('그런 아이디의 회원이 없습니다.', 'warn'); } }
        else { flash('알림 받는 기기 ' . push_send(null, 'notice', $title, $body, $link, true) . '대로 공지를 보냈습니다.'); }
    } elseif ($act === 'clean') { flash('실패가 많은 기기 ' . q('DELETE FROM dw_push_subs WHERE fails > 5')->rowCount() . '대를 지웠습니다.'); }
    back('push.php');
}
$S = settings_all(); $evOn = explode(',', $S['push_events']);
$subs = rows('SELECT s.*, u.username, u.nickname FROM dw_push_subs s LEFT JOIN dw_users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 30');
$cnt = row("SELECT COUNT(*) d, COUNT(DISTINCT user_id) u, SUM(device <> 'pc') m, SUM(device = 'pc') p FROM dw_push_subs");
$logs = rows('SELECT l.*, u.nickname FROM dw_push_log l LEFT JOIN dw_users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 20');
$dn = array('pc' => 'PC', 'mobile' => '휴대폰', 'tablet' => '태블릿');
admin_head('푸시 알림', 'push.php', '홈 화면(바탕화면)에 추가한 앱이나 브라우저로 소식을 보냅니다. 회원이 내 정보 화면에서 [알림 켜기]를 누른 기기에만 갑니다. 문자·알림톡 요금은 들지 않습니다.');
?>
<div class="kpis">
  <div class="kpi"><span>알림 받는 회원</span><b><?php echo nf($cnt['u']); ?></b></div><div class="kpi"><span>알림 받는 기기</span><b><?php echo nf($cnt['d']); ?></b></div>
  <div class="kpi"><span>휴대폰 / PC</span><b><?php echo (int)$cnt['m'] . ' / ' . (int)$cnt['p']; ?></b></div>
  <div class="kpi"><span>오늘 보낸 알림</span><b><?php echo nf(val('SELECT COUNT(*) FROM dw_push_log WHERE created_at >= ?', array(date('Y-m-d 00:00:00')))); ?></b></div>
</div>
<div class="grid g2">
<div class="card"><h2>서버 상태</h2>
  <ul class="check-list">
    <li><span>서명(openssl)·전송(curl)</span><span><?php echo badge(push_ready() ? '확인' : '점검', push_ready() ? 'ok' : 'no'); ?></span><span><?php echo push_ready() ? '사용 가능' : 'PHP openssl, curl 확장이 필요합니다'; ?></span></li>
    <li><span>서버 열쇠(VAPID)</span><span><?php echo badge($S['vapid_private'] !== '' ? '확인' : '없음', $S['vapid_private'] !== '' ? 'ok' : 'no'); ?></span><span><?php echo $S['vapid_private'] !== '' ? '만들어짐' : '푸시를 켜고 저장하면 자동으로 만들어집니다'; ?></span></li>
    <li><span>보안 접속(https)</span><span><?php echo badge(is_https() ? '확인' : '점검', is_https() ? 'ok' : 'no'); ?></span><span><?php echo is_https() ? '사용 중' : '푸시와 앱 설치는 https(또는 localhost)에서만 동작합니다'; ?></span></li>
  </ul>
  <p class="hint">아이폰·아이패드는 iOS 16.4 이상에서, 사파리로 [홈 화면에 추가]한 앱을 열었을 때만 알림을 켤 수 있습니다. 안드로이드·PC 는 크롬·엣지·삼성 인터넷 모두 됩니다.</p>
  <h3>기본 설정</h3>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <label class="check"><input type="checkbox" name="push_enabled" <?php echo $S['push_enabled'] === '1' ? 'checked' : ''; ?>> 푸시 알림 켜기 <small>(끄면 회원 화면에 [알림 켜기] 버튼도 나오지 않습니다)</small></label>
    <div><b style="font-size:12px">보낼 알림</b><div class="row" style="margin-top:6px"><?php foreach ($kinds as $k => $n): if ($k === 'notice') { continue; } ?><label class="check"><input type="checkbox" name="ev_<?php echo $k; ?>" <?php echo in_array($k, $evOn, true) ? 'checked' : ''; ?>> <?php echo $n; ?></label><?php endforeach; ?><input type="hidden" name="ev_notice" value="1"></div></div>
    <label>연락처 <small>(푸시 서버가 문제 있을 때 연락하는 메일 주소)</small><input type="text" name="push_subject" maxlength="120" value="<?php echo h($S['push_subject']); ?>" placeholder="admin@example.com"></label>
    <div><button class="b pri">저장</button></div></form>
  <form method="post" style="margin-top:10px"><?php echo csrf_field(); ?><button class="b sm" name="act" value="newkey" data-confirm="서버 열쇠를 새로 만들까요? 지금 등록된 기기는 모두 지워지고 회원이 알림을 다시 켜야 합니다.">서버 열쇠 새로 만들기</button></form>
</div>
<div class="card"><h2>시험 보내기</h2>
  <p>지금 로그인한 관리자 계정의 기기(<?php echo (int)val('SELECT COUNT(*) FROM dw_push_subs WHERE user_id = ?', array($me['id'])); ?>대)로 시험 알림을 보냅니다.</p>
  <form method="post"><?php echo csrf_field(); ?><button class="b" name="act" value="test">내 기기로 시험 알림</button></form>
  <h3>공지 보내기</h3>
  <form method="post" class="f" data-confirm="공지를 보낼까요?"><?php echo csrf_field(); ?><input type="hidden" name="act" value="notice">
    <label>받는 사람 <small>비우면 알림 받는 회원 모두 (<?php echo nf($cnt['u']); ?>명) · 한 명에게만 보내려면 아이디</small><input type="text" name="username" maxlength="20"></label>
    <label>제목<input type="text" name="title" maxlength="60" required></label><label>내용<input type="text" name="body" maxlength="200" required></label>
    <label>누르면 열 주소 <small>(비우면 첫 화면)</small><input type="url" name="url" maxlength="200"></label><div><button class="b pri">보내기</button></div></form>
</div></div>
<div class="card"><div class="card-head"><h2>알림 받는 기기 <small class="hint">(최근 30대)</small></h2><form method="post"><?php echo csrf_field(); ?><button class="b sm" name="act" value="clean">5번 넘게 실패한 기기 지우기</button></form></div>
  <div class="table-wrap"><table><thead><tr><th>회원</th><th>기기</th><th>브라우저</th><th>등록</th><th>마지막 성공</th><th class="num">실패</th></tr></thead><tbody>
  <?php foreach ($subs as $s): ?><tr><td><?php echo h($s['nickname'] . ' ' . $s['username']); ?></td><td><?php echo isset($dn[$s['device']]) ? $dn[$s['device']] : '-'; ?></td><td><?php echo h($s['browser']); ?></td><td><?php echo h(substr($s['created_at'], 0, 16)); ?></td><td><?php echo h($s['last_ok'] ? substr($s['last_ok'], 0, 16) : '-'); ?></td><td class="num"><?php echo (int)$s['fails']; ?></td></tr>
  <?php endforeach; if (!$subs): ?><tr><td colspan="6" class="empty">알림을 켠 기기가 없습니다.</td></tr><?php endif; ?></tbody></table></div></div>
<div class="card"><div class="card-head"><h2>보낸 알림</h2><span>30일 보관</span></div><div class="table-wrap"><table><thead><tr><th>시간</th><th>회원</th><th>종류</th><th>제목</th><th>내용</th><th class="num">보낸 기기</th></tr></thead><tbody>
  <?php foreach ($logs as $l): ?><tr><td><?php echo h(substr($l['created_at'], 5, 11)); ?></td><td><?php echo h($l['nickname'] ?: '모두'); ?></td><td><?php echo h(isset($kinds[$l['event']]) ? $kinds[$l['event']] : $l['event']); ?></td><td><?php echo h($l['title']); ?></td><td class="wrap"><?php echo h($l['body']); ?></td><td class="num"><?php echo (int)$l['devices']; ?>대</td></tr>
  <?php endforeach; if (!$logs): ?><tr><td colspan="6" class="empty">보낸 알림이 없습니다.</td></tr><?php endif; ?></tbody></table></div></div>
<?php admin_foot();
