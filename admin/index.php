<?php
require __DIR__ . '/_layout.php';
$today = date('Y-m-d'); $yest = date('Y-m-d', time() - 86400); $d7 = date('Y-m-d', time() - 6 * 86400); $d14 = date('Y-m-d', time() - 13 * 86400); $d30 = date('Y-m-d', time() - 29 * 86400);
$month = date('Y-m-01 00:00:00');
function diff_em($a, $b, $suffix) { $d = $a - $b; return '<em class="' . ($d > 0 ? 'up' : ($d < 0 ? 'down' : '')) . '">' . ($d >= 0 ? '+' : '') . nf($d) . ' ' . $suffix . '</em>'; }

$vToday = (int)val('SELECT COUNT(DISTINCT vid) FROM dw_visits WHERE day = ?', array($today));
$vYest = (int)val('SELECT COUNT(DISTINCT vid) FROM dw_visits WHERE day = ?', array($yest));
$pvToday = (int)val('SELECT COUNT(*) FROM dw_visits WHERE day = ?', array($today));
$v7 = (int)val('SELECT COUNT(DISTINCT vid, day) FROM dw_visits WHERE day >= ?', array($d7));
$v7prev = (int)val('SELECT COUNT(DISTINCT vid, day) FROM dw_visits WHERE day >= ? AND day < ?', array($d14, $d7));
$members = (int)val('SELECT COUNT(*) FROM dw_users');
$mToday = (int)val('SELECT COUNT(*) FROM dw_users WHERE created_at >= ?', array($today . ' 00:00:00'));
$m7 = (int)val('SELECT COUNT(*) FROM dw_users WHERE created_at >= ?', array($d7 . ' 00:00:00'));
$active7 = (int)val('SELECT COUNT(DISTINCT user_id) FROM dw_visits WHERE day >= ? AND user_id IS NOT NULL', array($d7));
$wAll = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d FROM dw_walks');
$wToday = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d FROM dw_walks WHERE created_at >= ?', array($today . ' 00:00:00'));
$wYest = (int)val('SELECT COUNT(*) FROM dw_walks WHERE created_at >= ? AND created_at < ?', array($yest . ' 00:00:00', $today . ' 00:00:00'));
$payM = row("SELECT COUNT(*) c, COALESCE(SUM(amount),0) a FROM dw_payments WHERE status = 'paid' AND paid_at >= ?", array($month));
$ptHold = (int)val("SELECT COALESCE(SUM(points),0) FROM dw_users WHERE role = 'user'");
$models = (int)val('SELECT COUNT(*) FROM dw_models WHERE is_active = 1');

$sVisit = day_series('SELECT day d, COUNT(DISTINCT vid) v FROM dw_visits WHERE day >= ? GROUP BY day', array($d30));
$sJoin = day_series('SELECT DATE(created_at) d, COUNT(*) v FROM dw_users WHERE created_at >= ? GROUP BY DATE(created_at)', array($d30 . ' 00:00:00'));
$sWalk = day_series('SELECT DATE(created_at) d, COUNT(*) v FROM dw_walks WHERE created_at >= ? GROUP BY DATE(created_at)', array($d30 . ' 00:00:00'));
$sDist = day_series('SELECT DATE(created_at) d, SUM(distance) v FROM dw_walks WHERE created_at >= ? GROUP BY DATE(created_at)', array($d30 . ' 00:00:00'));
$sPoint = day_series('SELECT DATE(created_at) d, SUM(amount) v FROM dw_point_log WHERE amount > 0 AND type IN (\'walk\',\'daily\',\'streak\') AND created_at >= ? GROUP BY DATE(created_at)', array($d30 . ' 00:00:00'));
$sPay = day_series("SELECT DATE(paid_at) d, SUM(amount) v FROM dw_payments WHERE status = 'paid' AND paid_at >= ? GROUP BY DATE(paid_at)", array($d30 . ' 00:00:00'));

$dev = array(); $names = array('pc' => 'PC', 'mobile' => '휴대폰', 'tablet' => '태블릿');
foreach (rows('SELECT device, COUNT(DISTINCT vid, day) c FROM dw_visits WHERE day >= ? GROUP BY device ORDER BY c DESC', array($d7)) as $r) { $dev[] = array(isset($names[$r['device']]) ? $names[$r['device']] : $r['device'], (int)$r['c']); }
$ref = array();
foreach (rows("SELECT COALESCE(ref_host, '') h, COUNT(DISTINCT vid, day) c FROM dw_visits WHERE day >= ? GROUP BY h ORDER BY c DESC LIMIT 6", array($d7)) as $r) { $ref[] = array($r['h'] === '' ? '직접 접속·즐겨찾기' : $r['h'], (int)$r['c']); }
$pages = array(); $pn = page_names();
foreach (rows('SELECT path, COUNT(*) c FROM dw_visits WHERE day >= ? GROUP BY path ORDER BY c DESC LIMIT 6', array($d7)) as $r) { $pages[] = array(isset($pn[$r['path']]) ? $pn[$r['path']] : $r['path'], (int)$r['c']); }
$times = array(); $tn = array('day' => '낮', 'sunset' => '노을', 'night' => '밤');
foreach (rows('SELECT time_of_day t, COUNT(*) c FROM dw_walks WHERE created_at >= ? GROUP BY t ORDER BY c DESC', array($d30 . ' 00:00:00')) as $r) { $times[] = array($tn[$r['t']], (int)$r['c']); }
$recent = rows('SELECT u.*, (SELECT COUNT(*) FROM dw_walks w WHERE w.user_id = u.id) walks FROM dw_users u ORDER BY u.id DESC LIMIT 8');
$top = rows('SELECT u.username, u.nickname, COUNT(*) c, SUM(w.distance) d FROM dw_walks w JOIN dw_users u ON u.id = w.user_id WHERE w.created_at >= ? GROUP BY u.id ORDER BY d DESC LIMIT 8', array($d30 . ' 00:00:00'));

admin_head('대시보드', 'index.php', date('Y년 n월 j일 H:i') . ' 기준 · 로봇(검색엔진) 접속은 빼고 셉니다');
?>
<div class="kpis">
  <a class="kpi" href="stats.php"><span>오늘 방문자</span><b><?php echo nf($vToday); ?></b><?php echo diff_em($vToday, $vYest, '어제 대비'); ?> <em>· 페이지 <?php echo nf($pvToday); ?>회</em></a>
  <a class="kpi" href="stats.php"><span>최근 7일 방문자</span><b><?php echo nf($v7); ?></b><?php echo diff_em($v7, $v7prev, '그 전 7일 대비'); ?></a>
  <a class="kpi" href="members.php"><span>전체 회원</span><b><?php echo nf($members); ?></b><em>오늘 +<?php echo $mToday; ?> · 7일 +<?php echo $m7; ?></em></a>
  <a class="kpi" href="members.php"><span>7일 활동 회원</span><b><?php echo nf($active7); ?></b><em>로그인해서 접속한 회원</em></a>
  <a class="kpi" href="walks.php"><span>오늘 산책</span><b><?php echo nf($wToday['c']); ?></b><?php echo diff_em((int)$wToday['c'], $wYest, '어제 대비'); ?></a>
  <a class="kpi" href="walks.php"><span>오늘 걸은 거리</span><b><?php echo fmt_dist($wToday['d']); ?></b><em>전체 <?php echo fmt_dist($wAll['d']); ?> · <?php echo nf($wAll['c']); ?>회</em></a>
  <a class="kpi" href="models.php"><span>공개 모델</span><b><?php echo nf($models); ?></b><em>강아지·보호자</em></a>
  <a class="kpi" href="payments.php"><span>이번 달 결제</span><b><?php echo nf($payM['a']); ?>원</b><em><?php echo nf($payM['c']); ?>건</em></a>
  <a class="kpi" href="points.php"><span>회원 보유 포인트</span><b><?php echo nf($ptHold); ?>P</b><em>관리자 제외</em></a>
</div>
<div class="grid g3">
  <?php foreach (array(
      array('방문자', $sVisit, 'line', '명'), array('새 회원 가입', $sJoin, 'bar', '명'), array('산책 횟수', $sWalk, 'bar', '회'),
      array('걸은 거리 (m)', $sDist, 'bar', 'm'), array('산책으로 준 포인트', $sPoint, 'bar', 'P'), array('결제 금액', $sPay, 'bar', '원')) as $c): ?>
  <div class="card"><div class="card-head"><h2><?php echo $c[0]; ?></h2><span>30일 합계 <?php echo nf(array_sum($c[1])) . $c[3]; ?> · 오늘 <?php echo nf(end($c[1])) . $c[3]; ?></span></div><?php echo chart_svg($c[1], $c[2], $c[3]); ?></div>
  <?php endforeach; ?>
</div>
<div class="grid g2">
  <div class="card"><div class="card-head"><h2>기기 <small class="hint">최근 7일 방문자</small></h2><a href="stats.php">접속 통계</a></div><?php echo share_list($dev); ?><h3>들어온 곳</h3><?php echo share_list($ref); ?></div>
  <div class="card"><div class="card-head"><h2>많이 본 화면 <small class="hint">최근 7일</small></h2></div><?php echo share_list($pages, '회'); ?><h3>산책 시간대 <small class="hint">최근 30일</small></h3><?php echo share_list($times, '회'); ?></div>
</div>
<div class="grid g2">
  <div class="card"><div class="card-head"><h2>최근 가입 회원</h2><a href="members.php">회원 전체</a></div><div class="table-wrap"><table>
    <thead><tr><th>아이디</th><th>닉네임</th><th class="num">산책</th><th class="num">포인트</th><th>가입일</th></tr></thead><tbody>
    <?php foreach ($recent as $r): ?><tr><td><?php echo h($r['username']); ?></td><td><?php echo h($r['nickname']); ?></td><td class="num"><?php echo nf($r['walks']); ?></td><td class="num"><?php echo nf($r['points']); ?></td><td><?php echo h(substr($r['created_at'], 0, 16)); ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
  <div class="card"><div class="card-head"><h2>많이 걸은 회원 <small class="hint">최근 30일</small></h2><a href="walks.php">산책 기록</a></div><div class="table-wrap"><table>
    <thead><tr><th>아이디</th><th>닉네임</th><th class="num">산책</th><th class="num">거리</th></tr></thead><tbody>
    <?php foreach ($top as $r): ?><tr><td><?php echo h($r['username']); ?></td><td><?php echo h($r['nickname']); ?></td><td class="num"><?php echo nf($r['c']); ?></td><td class="num"><?php echo fmt_dist($r['d']); ?></td></tr><?php endforeach; if (!$top): ?><tr><td colspan="4" class="empty">아직 회원 산책 기록이 없습니다.</td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
<?php admin_foot();
