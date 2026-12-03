<?php
require __DIR__ . '/_layout.php';
if (is_post()) {
    if (post('act') === 'delete') { q('DELETE FROM dw_walks WHERE id = ?', array((int)post('id'))); flash('기록을 삭제했습니다.'); }
    elseif (post('act') === 'purge') {
        $days = clampi(post('days'), 1, 3650);
        $n = q('DELETE FROM dw_walks WHERE user_id IS NULL AND created_at < ?', array(date('Y-m-d H:i:s', time() - $days * 86400)))->rowCount();
        flash('비회원 기록 ' . nf($n) . '건을 지웠습니다.');
    }
    back('walks.php?' . http_build_query(array('user' => post('user'), 'who' => post('who'), 'page' => (int)post('page', 1))));
}
$user = get('user'); $who = get('who'); $page = max(1, (int)get('page', 1)); $per = 30; $where = '1'; $arg = array();
if ($user !== '') { $where .= ' AND u.username = ?'; $arg[] = $user; }
if ($who === 'member') { $where .= ' AND w.user_id IS NOT NULL'; } elseif ($who === 'guest') { $where .= ' AND w.user_id IS NULL'; }
$total = (int)val("SELECT COUNT(*) FROM dw_walks w LEFT JOIN dw_users u ON u.id = w.user_id WHERE $where", $arg);
$sum = row("SELECT COALESCE(SUM(w.distance),0) d, COALESCE(SUM(w.duration),0) t, COALESCE(AVG(w.score),0) s, COALESCE(SUM(w.points),0) p FROM dw_walks w LEFT JOIN dw_users u ON u.id = w.user_id WHERE $where", $arg);
$list = rows("SELECT w.*, u.username, u.nickname FROM dw_walks w LEFT JOIN dw_users u ON u.id = w.user_id WHERE $where ORDER BY w.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
$tn = array('day' => '낮', 'sunset' => '노을', 'night' => '밤'); $dn = array('pc' => 'PC', 'mobile' => '휴대폰', 'tablet' => '태블릿');
admin_head('산책 기록', 'walks.php', '산책을 끝낼 때마다 한 줄씩 쌓입니다. 비회원 기록은 기기(쿠키)별로 저장되며 포인트는 회원에게만 적립됩니다.');
?>
<div class="kpis">
  <div class="kpi"><span>기록</span><b><?php echo nf($total); ?>건</b></div><div class="kpi"><span>걸은 거리</span><b><?php echo fmt_dist($sum['d']); ?></b></div>
  <div class="kpi"><span>걸은 시간</span><b><?php echo nf($sum['t'] / 60); ?>분</b></div><div class="kpi"><span>평균 점수</span><b><?php echo round($sum['s']); ?>점</b></div>
  <div class="kpi"><span>적립 포인트</span><b><?php echo nf($sum['p']); ?>P</b></div>
</div>
<div class="toolbar">
  <form method="get"><input type="search" name="user" value="<?php echo h($user); ?>" placeholder="회원 아이디">
    <select name="who"><option value="">전체</option><option value="member" <?php echo $who === 'member' ? 'selected' : ''; ?>>회원만</option><option value="guest" <?php echo $who === 'guest' ? 'selected' : ''; ?>>비회원만</option></select><button class="b">보기</button></form>
  <form method="post" data-confirm="오래된 비회원 기록을 지울까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="purge"><input type="number" name="days" value="90" min="1" style="min-width:80px;width:80px"><button class="b danger">일 지난 비회원 기록 지우기</button></form>
</div>
<div class="card"><div class="table-wrap"><table>
<thead><tr><th>일시</th><th>회원</th><th>강아지</th><th>시간대</th><th class="num">거리</th><th class="num">시간</th><th class="num">간식</th><th class="num">공놀이</th><th class="num">배변/치움</th><th class="num">행복</th><th class="num">점수</th><th class="num">포인트</th><th>기기</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $w): ?>
<tr><td><?php echo h(substr($w['created_at'], 0, 16)); ?></td><td><?php echo $w['username'] ? h($w['username'] . ' ' . $w['nickname']) : '<span class="hint">비회원</span>'; ?></td><td><?php echo h($w['dog_name']); ?></td><td><?php echo $tn[$w['time_of_day']]; ?></td>
  <td class="num"><?php echo nf($w['distance']); ?> m</td><td class="num"><?php echo fmt_dur($w['duration']); ?></td><td class="num"><?php echo (int)$w['treats']; ?></td><td class="num"><?php echo (int)$w['fetches']; ?></td>
  <td class="num"><?php echo (int)$w['pooped'] . ' / ' . (int)$w['cleaned']; ?></td><td class="num"><?php echo (int)$w['happiness']; ?></td><td class="num"><?php echo (int)$w['score']; ?></td><td class="num"><?php echo $w['points'] ? '+' . nf($w['points']) : '-'; ?></td>
  <td><?php echo isset($dn[$w['device']]) ? $dn[$w['device']] : '-'; ?></td>
  <td><form method="post" data-confirm="이 기록을 삭제할까요? (이미 준 포인트는 그대로 둡니다)"><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$w['id']; ?>"><input type="hidden" name="user" value="<?php echo h($user); ?>"><input type="hidden" name="who" value="<?php echo h($who); ?>"><input type="hidden" name="page" value="<?php echo $page; ?>"><button class="b sm danger">삭제</button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="14" class="empty">산책 기록이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div><?php echo pager($total, $per, $page, array('user' => $user, 'who' => $who)); ?></div>
<?php admin_foot();
