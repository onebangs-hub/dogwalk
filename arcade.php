<?php
/**
 * 도그워크(DogWalk) - 게임장
 *   여러 게임을 고르는 곳. 게임마다 가장 좋은 기록으로 순위표를 보여 준다.
 *   첫 게임: 멍멍 카트 (game.php?g=kart)
 */
require __DIR__ . '/inc/page.php';

if (setting('arcade_on', '1') !== '1') { redirect('index.php'); }
$u = device_user();
$me = !$u || is_pending($u) ? 0 : (int)$u['id'];
$games = arcade_games();
$tab = isset($games[get('g')]) && $games[get('g')]['ready'] ? get('g') : 'kart';

function ms_txt($ms)
{
    $ms = (int)$ms;
    return sprintf('%d:%02d.%02d', intdiv($ms, 60000), intdiv($ms % 60000, 1000), intdiv($ms % 1000, 10));
}
$top = rows('SELECT t.user_id, t.m, u.nickname, u.dog_name FROM (SELECT user_id, MIN(ms) m FROM dw_game_scores WHERE game = ? GROUP BY user_id) t
    JOIN dw_users u ON u.id = t.user_id ORDER BY t.m, t.user_id LIMIT 20', array($tab));
$mine = $me ? row('SELECT MIN(ms) m, COUNT(*) c FROM dw_game_scores WHERE game = ? AND user_id = ?', array($tab, $me)) : null;
$myRank = $mine && $mine['m'] ? 1 + (int)val('SELECT COUNT(*) FROM (SELECT user_id, MIN(ms) m FROM dw_game_scores WHERE game = ? GROUP BY user_id) t WHERE t.m < ?', array($tab, $mine['m'])) : 0;
$plays = (int)val('SELECT COUNT(*) FROM dw_game_scores WHERE game = ?', array($tab));
$pt = (int)setting('game_pts', '10'); $daily = (int)setting('game_pts_daily', '3');

page_head('게임장', 'arcade');
?>
<script>if (window.top !== window.self) document.body.classList.add('in-frame');   /* 산책 화면 위에 겹쳐 열렸을 때는 머리글을 숨긴다 */</script>
<style>
.arc-hero { margin: 8px 0 18px; }
.arc-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
.arc-card { position: relative; border-radius: 22px; overflow: hidden; background: #fff; border: 2px solid #3e2817; box-shadow: 0 4px 0 #3e2817; display: flex; flex-direction: column; }
.arc-card .art { height: 150px; display: grid; place-items: center; background: linear-gradient(135deg, #ffd36b, #ff9f1c); }
.arc-card .art svg { width: 120px; height: 120px; }
.arc-card.soon .art { background: linear-gradient(135deg, #e9e3d8, #d6cdbd); }
.arc-card .body { padding: 14px 16px 16px; display: flex; flex-direction: column; gap: 8px; flex: 1; }
.arc-card h3 { margin: 0; font-size: 19px; }
.arc-card p { margin: 0; font-size: 13.5px; color: #6b5a49; line-height: 1.45; flex: 1; }
.arc-card .play { align-self: flex-start; padding: 11px 22px; border-radius: 999px; background: #3e2817; color: #fff8e6; font-weight: 800; text-decoration: none; }
.arc-card .tag { position: absolute; top: 12px; right: 12px; padding: 4px 10px; border-radius: 999px; background: rgba(255, 255, 255, .9); font-size: 12px; font-weight: 800; color: #6b5a49; }
.arc-me { margin: 22px 0 10px; display: flex; gap: 10px; flex-wrap: wrap; }
.arc-me div { flex: 1 1 140px; background: #fff; border: 1px solid #e6e0d6; border-radius: 12px; padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.arc-me span { font-size: 12px; color: #93826f; } .arc-me b { font-size: 18px; }
.arc-rank { width: 100%; border-collapse: collapse; background: #fff; border-radius: 14px; overflow: hidden; }
.arc-rank th, .arc-rank td { padding: 10px 12px; text-align: left; border-bottom: 1px solid #f0ebe2; font-size: 14px; }
.arc-rank th { background: #faf6ee; font-size: 12.5px; color: #6b5a49; }
.arc-rank td.n { width: 44px; font-weight: 900; text-align: center; }
.arc-rank tr.me td { background: #fff6dc; }
.arc-rank td.t { font-variant-numeric: tabular-nums; font-weight: 800; }
</style>
<h1>게임장</h1>
<p class="lead arc-hero">내 캐릭터와 강아지로 즐기는 작은 게임들입니다. 끝까지 하면 하루 <?php echo $daily; ?>번까지 <?php echo nf($pt); ?>P 를 드리고, 가장 좋은 기록은 순위표에 올라갑니다.</p>

<div class="arc-grid">
  <?php foreach ($games as $code => $g): ?>
    <article class="arc-card<?php echo $g['ready'] ? '' : ' soon'; ?>">
      <div class="art" aria-hidden="true">
        <?php if ($code === 'kart'): ?>
          <svg viewBox="0 0 120 120"><g fill="none" stroke="#3e2817" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"><path d="M18 78h84l-8-20H64l-8-14H36l-6 14H24z" fill="#fff"/><circle cx="34" cy="84" r="12" fill="#3e2817"/><circle cx="88" cy="84" r="12" fill="#3e2817"/><path d="M46 44c0-8 6-14 13-14s12 6 12 12" /><circle cx="44" cy="58" r="3" fill="#3e2817"/></g><circle cx="34" cy="84" r="5" fill="#ffd36b"/><circle cx="88" cy="84" r="5" fill="#ffd36b"/></svg>
        <?php elseif ($code === 'ball'): ?>
          <svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="30" fill="#fff" stroke="#8a7a66" stroke-width="5"/><path d="M34 46c16 8 36 8 52 0M34 74c16-8 36-8 52 0" fill="none" stroke="#8a7a66" stroke-width="5"/></svg>
        <?php else: ?>
          <svg viewBox="0 0 120 120"><path d="M30 52a10 10 0 1 1 14-10h32a10 10 0 1 1 14 10 10 10 0 1 1-14 10H44a10 10 0 1 1-14-10z" fill="#fff" stroke="#8a7a66" stroke-width="5"/></svg>
        <?php endif; ?>
      </div>
      <?php if (!$g['ready']): ?><span class="tag">곧 열려요</span><?php endif; ?>
      <div class="body">
        <h3><?php echo h($g['name']); ?></h3>
        <p><?php echo h($g['desc']); ?></p>
        <?php if ($g['ready']): ?><a class="play" href="<?php echo h(url('game.php?g=' . $code)); ?>">시작하기</a><?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</div>

<h2 style="margin-top:28px"><?php echo h($games[$tab]['name']); ?> 순위표</h2>
<div class="arc-me">
  <div><span>내 가장 좋은 기록</span><b><?php echo $mine && $mine['m'] ? h(ms_txt($mine['m'])) : '-'; ?></b></div>
  <div><span>내 순위</span><b><?php echo $myRank ? $myRank . '위' : '-'; ?></b></div>
  <div><span>완주한 횟수</span><b><?php echo $mine ? (int)$mine['c'] : 0; ?>번</b></div>
  <div><span>모두 달린 횟수</span><b><?php echo nf($plays); ?>번</b></div>
</div>
<?php if (!$top): ?>
  <div class="card empty"><p>아직 기록이 없습니다. 첫 번째 기록의 주인공이 되어 보세요.</p></div>
<?php else: ?>
  <table class="arc-rank">
    <thead><tr><th>순위</th><th>보호자</th><th>강아지</th><th>기록 (<?php echo (int)$games[$tab]['laps']; ?>바퀴)</th></tr></thead>
    <tbody>
      <?php foreach ($top as $i => $r): ?>
        <tr<?php echo (int)$r['user_id'] === $me ? ' class="me"' : ''; ?>><td class="n"><?php echo $i + 1; ?></td><td><?php echo h($r['nickname']); ?></td><td><?php echo h($r['dog_name'] !== '' ? $r['dog_name'] : '-'); ?></td><td class="t"><?php echo h(ms_txt($r['m'])); ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>
<?php page_foot(); ?>
