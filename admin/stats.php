<?php
require __DIR__ . '/_layout.php';
if (is_post() && post('act') === 'config') { save_settings_from_post(array('stats_days' => array('int', 30, 730))); flash('저장했습니다.'); back('stats.php'); }
$days = in_array((int)get('days', 30), array(7, 30, 90), true) ? (int)get('days', 30) : 30;
$from = date('Y-m-d', time() - ($days - 1) * 86400);
$sV = day_series('SELECT day d, COUNT(DISTINCT vid) v FROM dw_visits WHERE day >= ? GROUP BY day', array($from), $days);
$sP = day_series('SELECT day d, COUNT(*) v FROM dw_visits WHERE day >= ? GROUP BY day', array($from), $days);
$sM = day_series('SELECT day d, COUNT(DISTINCT user_id) v FROM dw_visits WHERE day >= ? AND user_id IS NOT NULL GROUP BY day', array($from), $days);
$hours = array(); for ($i = 0; $i < 24; $i++) { $hours[$i] = 0; }
foreach (rows('SELECT hour h, COUNT(*) c FROM dw_visits WHERE day >= ? GROUP BY hour', array($from)) as $r) { $hours[(int)$r['h']] = (int)$r['c']; }
$hmax = max(1, max($hours));
$names = array('pc' => 'PC', 'mobile' => '휴대폰', 'tablet' => '태블릿'); $pn = page_names();
$dev = array(); foreach (rows('SELECT device, COUNT(DISTINCT vid, day) c FROM dw_visits WHERE day >= ? GROUP BY device ORDER BY c DESC', array($from)) as $r) { $dev[] = array(isset($names[$r['device']]) ? $names[$r['device']] : $r['device'], (int)$r['c']); }
$ref = array(); foreach (rows("SELECT COALESCE(ref_host,'') h, COUNT(DISTINCT vid, day) c FROM dw_visits WHERE day >= ? GROUP BY h ORDER BY c DESC LIMIT 15", array($from)) as $r) { $ref[] = array($r['h'] === '' ? '직접 접속·즐겨찾기' : $r['h'], (int)$r['c']); }
$pages = array(); foreach (rows('SELECT path, COUNT(*) c FROM dw_visits WHERE day >= ? GROUP BY path ORDER BY c DESC LIMIT 12', array($from)) as $r) { $pages[] = array(isset($pn[$r['path']]) ? $pn[$r['path']] : $r['path'], (int)$r['c']); }
$daily = rows('SELECT day, COUNT(DISTINCT vid) v, COUNT(*) p, COUNT(DISTINCT user_id) m FROM dw_visits WHERE day >= ? GROUP BY day ORDER BY day DESC', array($from));
admin_head('접속 통계', 'stats.php', '방문자는 기기(쿠키) 기준으로 하루에 한 번만 셉니다. 로봇(검색엔진) 접속은 빼고, 기록은 ' . h(setting('stats_days')) . '일 동안 보관합니다.');
?>
<div class="toolbar"><?php foreach (array(7, 30, 90) as $d): ?><a class="b <?php echo $d === $days ? 'pri' : ''; ?>" href="?days=<?php echo $d; ?>">최근 <?php echo $d; ?>일</a><?php endforeach; ?>
  <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="act" value="config"><input type="number" name="stats_days" min="30" max="730" value="<?php echo h(setting('stats_days')); ?>" style="min-width:90px;width:90px"><button class="b">일 동안 보관</button></form></div>
<div class="kpis">
  <div class="kpi"><span>방문자 합계</span><b><?php echo nf(array_sum($sV)); ?></b><em>하루 평균 <?php echo nf(array_sum($sV) / $days); ?>명</em></div>
  <div class="kpi"><span>페이지 조회</span><b><?php echo nf(array_sum($sP)); ?></b><em>방문자당 <?php echo array_sum($sV) ? round(array_sum($sP) / array_sum($sV), 1) : 0; ?>회</em></div>
  <div class="kpi"><span>가장 많은 날</span><b><?php echo nf(max($sV)); ?></b><em><?php echo h(array_search(max($sV), $sV)); ?></em></div>
</div>
<div class="grid g3">
  <div class="card"><div class="card-head"><h2>방문자</h2></div><?php echo chart_svg($sV, 'line', '명'); ?></div>
  <div class="card"><div class="card-head"><h2>페이지 조회</h2></div><?php echo chart_svg($sP, 'bar', '회'); ?></div>
  <div class="card"><div class="card-head"><h2>로그인한 회원</h2></div><?php echo chart_svg($sM, 'bar', '명'); ?></div>
</div>
<div class="card"><h2>시간대별 조회</h2><svg viewBox="0 0 720 150" class="chart"><?php foreach ($hours as $hh => $c): $bh = 110 * $c / $hmax; ?><rect class="bar" x="<?php echo 8 + $hh * 29.5; ?>" y="<?php echo 120 - $bh; ?>" width="20" height="<?php echo $bh; ?>" rx="2"><title><?php echo $hh . '시 · ' . nf($c) . '회'; ?></title></rect><text x="<?php echo 18 + $hh * 29.5; ?>" y="138" text-anchor="middle"><?php echo $hh; ?></text><?php endforeach; ?></svg></div>
<div class="grid g3">
  <div class="card"><h2>기기</h2><?php echo share_list($dev); ?></div>
  <div class="card"><h2>들어온 곳</h2><?php echo share_list($ref); ?></div>
  <div class="card"><h2>많이 본 화면</h2><?php echo share_list($pages, '회'); ?></div>
</div>
<div class="card"><h2>날짜별</h2><div class="table-wrap"><table><thead><tr><th>날짜</th><th class="num">방문자</th><th class="num">페이지 조회</th><th class="num">로그인 회원</th></tr></thead><tbody>
<?php foreach ($daily as $r): ?><tr><td><?php echo h($r['day']); ?></td><td class="num"><?php echo nf($r['v']); ?></td><td class="num"><?php echo nf($r['p']); ?></td><td class="num"><?php echo nf($r['m']); ?></td></tr><?php endforeach; if (!$daily): ?><tr><td colspan="4" class="empty">아직 접속 기록이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php admin_foot();
