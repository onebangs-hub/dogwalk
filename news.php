<?php
/**
 * 도그워크(DogWalk) - 애견신문
 *   하루 한 호(제 N 호). 네이버 뉴스 검색에서 모은 반려견 기사를 신문 지면처럼 보여 준다 (기사 모으기: inc/news.php)
 *   news.php?d=2026-12-01  그날의 호
 */
require __DIR__ . '/inc/page.php';
require_once DW_ROOT . '/inc/news.php';
require_once DW_ROOT . '/inc/news_ill.php';

if (setting('news_on', '1') !== '1') { redirect('index.php'); }
$name = setting('news_name', '애견신문');
$start = news_start(); $today = date('Y-m-d');
$day = preg_match('/^\d{4}-\d{2}-\d{2}$/', get('d')) ? get('d') : $today;
if ($day < $start) { $day = $start; }
if ($day > $today) { $day = $today; }

// 오늘·어제 호는 cron.php 가 뒤에서 한 시간에 한 번 채운다. 아직 한 번도 만들지 않은 지난 호만 지금 만든다
if (news_ready()) {
    if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }   // 오래 걸려도 같은 사람의 다른 화면을 붙잡지 않게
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
$leadImg = news_ready() ? news_lead_img($lead) : ($lead && isset($lead['img']) ? (string)$lead['img'] : '');
// 면마다 그림: 날짜에 따라 돌려 가며, 같은 호 안에서는 겹치지 않게
$illKeys = array_keys(news_ills()); $illAt = news_no($day);
function nw_ill_for($i) { global $illKeys, $illAt; return $illKeys[($illAt + $i) % count($illKeys)]; }
$secNames = array(); foreach ($issue as $s => $l) { if ($l) { $secNames[] = $s; } }

page_head($name . ' 제' . news_no($day) . '호', 'news');
?><script>if (window.self !== window.top) document.documentElement.classList.add('in-frame');</script><?php
?>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@500;700;900&display=swap">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/news.css')); ?>">

<article class="np">
  <header class="np-mast">
    <div class="np-side l"><b>제 <?php echo number_format(news_no($day)); ?> 호</b><?php echo h(implode(' · ', $secNames ? $secNames : array('반려견 소식'))); ?></div>
    <div class="np-c"><h1 class="np-title"><?php echo h($name); ?></h1><div class="np-sub">DOGWALK DAILY · 반려견과 함께 읽는 하루 소식</div></div>
    <div class="np-side r"><b><?php echo h($dateTxt); ?></b>www.dogwalk.kr</div>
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
      <?php echo news_ill('sleep'); ?>
      <b><?php echo $day === $today ? '오늘 호를 만드는 중이에요' : '이 날은 실린 기사가 없어요'; ?></b>
      <p><?php echo news_ready() ? ($day === $today ? '새 소식이 들어오는 대로 한 시간마다 채워집니다. 지난 호를 먼저 읽어 보세요.' : '이 날짜의 반려견 기사를 찾지 못했어요.') : '신문 발행 준비 중입니다. 곧 찾아올게요.'; ?></p>
    </div>
  <?php else: ?>
    <?php if ($lead): ?>
    <section class="np-lead">
      <figure class="np-photo<?php echo $leadImg === '' ? ' fail' : ''; ?>">
        <?php if ($leadImg !== ''): ?><a href="<?php echo h(nw_link($lead)); ?>" target="_blank" rel="noopener nofollow"><img src="<?php echo h($leadImg); ?>" alt="<?php echo h($lead['title']); ?>" referrerpolicy="no-referrer" onerror="this.closest('figure').classList.add('fail')"></a>
        <figcaption>사진: <?php echo h($lead['press']); ?> (원문 기사)</figcaption><?php endif; ?>
        <div class="np-photo-ill"><?php echo news_ill('walk'); ?><?php echo news_ill('sit'); ?></div>
      </figure>
      <span class="np-kicker"><?php echo h($lead['section']); ?></span>
      <h2><a href="<?php echo h(nw_link($lead)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($lead['title']); ?></a></h2>
      <div class="np-lead-body"><p><?php echo h($lead['descr']); ?></p>
        <div class="np-by"><?php echo h($lead['press']); ?> · <?php echo nw_time($lead); ?> · <a href="<?php echo h(nw_link($lead)); ?>" target="_blank" rel="noopener nofollow">원문 보기 &rsaquo;</a></div></div>
    </section>
    <?php endif; ?>

    <?php $si = 0; foreach ($issue as $sec => $list): if (!$list) { continue; } $list = array_values($list); $f = $list[0]; $bx = isset($list[1]) ? $list[1] : null; $rest = array_slice($list, 2); ?>
    <section class="np-sec<?php echo $si % 2 ? ' flip' : ''; ?>">
      <h3><?php echo h($sec); ?><small><?php echo count($list); ?>건</small></h3>
      <div class="np-row<?php echo $bx ? '' : ' one'; ?>">
        <div class="np-feat">
          <a class="np-pic" href="<?php echo h(nw_link($f)); ?>" target="_blank" rel="noopener nofollow"><?php echo news_ill(nw_ill_for($si), $sec); ?></a>
          <div><h4><a href="<?php echo h(nw_link($f)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($f['title']); ?></a></h4>
            <?php if ($f['descr'] !== ''): ?><p><?php echo h($f['descr']); ?></p><?php endif; ?>
            <div class="np-by"><?php echo h($f['press']); ?> · <?php echo nw_time($f); ?></div></div>
        </div>
        <?php if ($bx): ?>
        <div class="np-box">
          <h4><a href="<?php echo h(nw_link($bx)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($bx['title']); ?></a></h4>
          <?php if ($bx['descr'] !== ''): ?><p><?php echo h($bx['descr']); ?></p><?php endif; ?>
          <div class="np-by"><?php echo h($bx['press']); ?> · <?php echo nw_time($bx); ?></div>
        </div>
        <?php endif; ?>
      </div>
      <?php if ($rest): ?>
      <div class="np-more">
        <?php foreach ($rest as $i => $r): ?>
        <div class="np-item">
          <h5><a href="<?php echo h(nw_link($r)); ?>" target="_blank" rel="noopener nofollow"><?php echo h($r['title']); ?></a></h5>
          <?php if ($i < 2 && $r['descr'] !== ''): ?><p><?php echo h($r['descr']); ?></p><?php endif; ?>
          <div class="np-by"><?php echo h($r['press']); ?> · <?php echo nw_time($r); ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
    <?php $si++; endforeach; ?>
  <?php endif; ?>

  <footer class="np-foot">
    기사 제목과 요약은 네이버 뉴스 검색에서 모았습니다. 기사와 사진의 저작권은 각 언론사에 있으며, 전문은 [원문 보기]로 언론사 사이트에서 읽을 수 있어요.
  </footer>
</article>
<?php page_foot();
