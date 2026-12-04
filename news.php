<?php
/**
 * 도그워크(DogWalk) - 애견신문
 *   하루 한 호(제 N 호). 네이버 뉴스 검색에서 모은 반려견 기사를 신문 지면처럼 보여 준다 (기사 모으기: inc/news.php)
 *   news.php?d=2026-12-01  그날의 호
 */
require __DIR__ . '/inc/page.php';
require_once DW_ROOT . '/inc/news.php';

if (setting('news_on', '1') !== '1') { redirect('index.php'); }
$name = setting('news_name', '애견신문');
$start = news_start(); $today = date('Y-m-d');
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('d')) ? get('d') : $today;
if ($day < $start) { $day = $start; }
if ($day > $today) { $day = $today; }

// 오늘·어제 호는 새 소식을 더하고(한 시간에 한 번), 아직 한 번도 만들지 않은 지난 호는 지금 만든다
if (news_ready()) {
    news_auto();
    if ($day < date('Y-m-d', time() - 86400) && !(int)val('SELECT v FROM dw_settings WHERE k = ?', array('news_built_' . $day))) { @set_time_limit(90); news_build($day); }
}
$issue = news_issue($day);
$count = 0; foreach ($issue as $list) { $count += count($list); }
// 1면 머리기사: 첫 면에서 요약이 가장 긴 기사 (관리자가 고른 기사가 있으면 그것)
$lead = null;
$pick = row('SELECT * FROM dw_news WHERE day = ? AND hidden = 0 AND pick = 1 ORDER BY id LIMIT 1', array($day));
if ($pick) { $lead = $pick; }
else { foreach ($issue as $list) { foreach ($list as $r) { if (!$lead || mb_strlen($r['descr']) > mb_strlen($lead['descr'])) { $lead = $r; } } break; } }
if ($lead) { foreach ($issue as $s => $list) { foreach ($list as $i => $r) { if ($r['id'] == $lead['id']) { unset($issue[$s][$i]); } } } }
$prev = $day > $start ? date('Y-m-d', strtotime($day) - 86400) : '';
$next = $day < $today ? date('Y-m-d', strtotime($day) + 86400) : '';
$week = array('일', '월', '화', '수', '목', '금', '토');
$dateTxt = date('Y년 n월 j일', strtotime($day)) . ' ' . $week[(int)date('w', strtotime($day))] . '요일';
$days = array(); for ($t = strtotime($today); $t >= strtotime($start); $t -= 86400) { $days[] = date('Y-m-d', $t); }
$counts = array(); foreach (rows('SELECT day, COUNT(*) n FROM dw_news WHERE hidden = 0 GROUP BY day') as $r) { $counts[$r['day']] = (int)$r['n']; }
function nw_time($r) { return date('H:i', strtotime($r['pub_at'])); }
function nw_link($r) { return $r['link'] !== '' ? $r['link'] : $r['nlink']; }

page_head($name . ' 제' . news_no($day) . '호', 'news');
?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@500;700;900&display=swap">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/news.css')); ?>">

<article class="np">
  <header class="np-mast">
    <div class="np-top"><span>제 <?php echo number_format(news_no($day)); ?> 호</span><span><?php echo h($dateTxt); ?></span><span>www.dogwalk.kr</span></div>
    <h1 class="np-title"><?php echo h($name); ?></h1>
    <div class="np-sub">DOGWALK DAILY · 반려견과 함께 읽는 하루 소식</div>
  </header>

  <nav class="np-nav" aria-label="호 고르기">
    <?php if ($prev): ?><a href="?d=<?php echo $prev; ?>">&#9664; 지난 호</a><?php else: ?><span></span><?php endif; ?>
    <form method="get"><select name="d" onchange="this.form.submit()" aria-label="날짜">
      <?php foreach ($days as $d): ?><option value="<?php echo $d; ?>" <?php echo $d === $day ? 'selected' : ''; ?>>제<?php echo news_no($d); ?>호 · <?php echo date('n/j', strtotime($d)); ?> (<?php echo $week[(int)date('w', strtotime($d))]; ?>)<?php echo isset($counts[$d]) ? ' · ' . $counts[$d] . '건' : ''; ?></option><?php endforeach; ?>
    </select></form>
    <?php if ($next): ?><a href="?d=<?php echo $next; ?>">다음 호 &#9654;</a><?php else: ?><span></span><?php endif; ?>
  </nav>

  <?php if (!$count): ?>
    <div class="np-empty">
      <b><?php echo $day === $today ? '오늘 호를 만드는 중이에요' : '이 날은 실린 기사가 없어요'; ?></b>
      <p><?php echo news_ready() ? ($day === $today ? '새 소식이 들어오는 대로 한 시간마다 채워집니다. 지난 호를 먼저 읽어 보세요.' : '이 날짜의 반려견 기사를 찾지 못했어요.') : '신문 발행 준비 중입니다. 곧 찾아올게요.'; ?></p>
    </div>
  <?php else: ?>
    <?php if ($lead): ?>
    <section class="np-lead">
      <span class="np-kicker"><?php echo h($lead['section']); ?></span>
      <h2><a href="<?php echo h(nw_link($lead)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($lead['title']); ?></a></h2>
      <p><?php echo h($lead['descr']); ?></p>
      <div class="np-by"><?php echo h($lead['press']); ?> · <?php echo nw_time($lead); ?> · <a href="<?php echo h(nw_link($lead)); ?>" target="_blank" rel="noopener nofollow">원문 보기 &rsaquo;</a></div>
    </section>
    <?php endif; ?>

    <?php $nSec = 0; foreach ($issue as $l) { if ($l) { $nSec++; } } ?>
    <div class="np-cols" style="--n:<?php echo max(1, min(4, $nSec)); ?>">
      <?php foreach ($issue as $sec => $list): if (!$list) { continue; } $list = array_values($list); ?>
      <section class="np-sec">
        <h3><?php echo h($sec); ?><small><?php echo count($list); ?>건</small></h3>
        <?php foreach ($list as $i => $r): ?>
        <div class="np-item<?php echo $i === 0 ? ' top' : ''; ?>">
          <h4><a href="<?php echo h(nw_link($r)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($r['title']); ?></a></h4>
          <?php if ($i < 4 && $r['descr'] !== ''): ?><p><?php echo h($r['descr']); ?></p><?php endif; ?>
          <div class="np-by"><?php echo h($r['press']); ?> · <?php echo nw_time($r); ?></div>
        </div>
        <?php endforeach; ?>
      </section>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <footer class="np-foot">
    기사 제목과 요약은 네이버 뉴스 검색에서 모았습니다. 기사의 저작권은 각 언론사에 있으며, 전문은 [원문 보기]로 언론사 사이트에서 읽을 수 있어요.
  </footer>
</article>
<?php page_foot();
