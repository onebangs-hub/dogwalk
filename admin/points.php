<?php
require __DIR__ . '/_layout.php';
if (is_post()) {
    $act = post('act');
    if ($act === 'rules') {
        save_settings_from_post(array('pt_signup' => array('int', 0, 1000000), 'pt_per_100m' => array('int', 0, 1000), 'pt_walk_max' => array('int', 0, 100000), 'pt_daily_first' => array('int', 0, 100000),
            'pt_treat' => array('int', 0, 1000), 'pt_clean' => array('int', 0, 1000), 'pt_streak_days' => array('int', 0, 365), 'pt_streak_bonus' => array('int', 0, 1000000), 'pt_min_seconds' => array('int', 0, 3600)));
        flash('포인트 규칙을 저장했습니다.');
    } elseif ($act === 'gift') {
        save_settings_from_post(array('gift_on' => array('bool'), 'gift_count' => array('int', 0, 30), 'gift_daily' => array('int', 0, 1000), 'gift_cool' => array('int', 0, 3600),
            'gift_pt_min' => array('int', 1, 100000), 'gift_pt_max' => array('int', 1, 100000), 'gift_item_pct' => array('int', 0, 100), 'gift_item_max' => array('int', 0, 100000000)));
        if ((int)setting('gift_pt_max') < (int)setting('gift_pt_min')) { set_setting('gift_pt_max', setting('gift_pt_min')); }
        flash('선물 상자 설정을 저장했습니다.');
    } elseif ($act === 'give') {
        $t = row('SELECT * FROM dw_users WHERE username = ?', array(post('username'))); $amt = (int)post('amount'); $memo = cut(post('memo'), 100);
        if (!$t) { flash('그런 아이디의 회원이 없습니다.', 'warn'); }
        elseif ($amt === 0) { flash('포인트를 적어 주세요. 빼려면 음수로 적습니다.', 'warn'); }
        else {
            $bal = add_points($t['id'], $amt, 'admin', $memo !== '' ? $memo : ($amt > 0 ? '관리자 지급' : '관리자 차감'));
            if ($bal === false) { flash('보유 포인트보다 많이 뺄 수 없습니다. (보유 ' . nf($t['points']) . 'P)', 'warn'); }
            else {
                flash($t['username'] . ' 회원에게 ' . ($amt > 0 ? '+' : '') . nf($amt) . 'P 적용 (잔액 ' . nf($bal) . 'P)');
                if ($amt > 0) { require_once DW_ROOT . '/inc/notify.php'; notify_user($t['id'], 'points', array('포인트' => nf($amt) . 'P', '메모' => $memo !== '' ? $memo : '관리자 지급', '잔액' => nf($bal) . 'P', '일시' => date('Y-m-d H:i'), '링크' => full_url('mypage.php'))); }
            }
        }
    }
    back('points.php');
}
$user = get('user'); $type = get('type'); $page = max(1, (int)get('page', 1)); $per = 30; $where = '1'; $arg = array(); $types = point_types();
if ($user !== '') { $where .= ' AND u.username = ?'; $arg[] = $user; }
if (isset($types[$type])) { $where .= ' AND l.type = ?'; $arg[] = $type; }
$total = (int)val("SELECT COUNT(*) FROM dw_point_log l JOIN dw_users u ON u.id = l.user_id WHERE $where", $arg);
$logs = rows("SELECT l.*, u.username, u.nickname FROM dw_point_log l JOIN dw_users u ON u.id = l.user_id WHERE $where ORDER BY l.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
$S = settings_all();
admin_head('포인트', 'points.php', '회원은 가입할 때 기본 포인트를 받고, 산책 거리·오늘 첫 산책·연속 산책으로 포인트를 법니다. 산책길의 선물 상자에서도 포인트와 물건이 나옵니다. 포인트는 내 정보에서 강아지·보호자 모델을 구입할 때 씁니다. 모델 가격은 강아지·보호자 화면에서 정합니다.');
?>
<div class="grid g2">
<div class="card"><h2>포인트 규칙</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="rules">
    <div class="row">
      <label>처음 온 기기에 주는 포인트 <small>0 = 지급하지 않음 · 쿠키를 지우면 새 기기로 봅니다</small><input type="number" name="pt_signup" min="0" value="<?php echo h($S['pt_signup']); ?>"></label>
      <label>100m 걸을 때마다 (P)<input type="number" name="pt_per_100m" min="0" value="<?php echo h($S['pt_per_100m']); ?>"></label>
      <label>산책 한 번 최대 (P)<input type="number" name="pt_walk_max" min="0" value="<?php echo h($S['pt_walk_max']); ?>"></label>
    </div><div class="row">
      <label>간식 하나 먹을 때 (P)<input type="number" name="pt_treat" min="0" value="<?php echo h($S['pt_treat']); ?>"></label>
      <label>배변 하나 치울 때 (P)<input type="number" name="pt_clean" min="0" value="<?php echo h($S['pt_clean']); ?>"></label>
      <label>오늘 첫 산책 보너스 (P)<input type="number" name="pt_daily_first" min="0" value="<?php echo h($S['pt_daily_first']); ?>"></label>
    </div><div class="row">
      <label>연속 일수 <small>이 날 수마다 보너스</small><input type="number" name="pt_streak_days" min="0" value="<?php echo h($S['pt_streak_days']); ?>"></label>
      <label>연속 보너스 (P)<input type="number" name="pt_streak_bonus" min="0" value="<?php echo h($S['pt_streak_bonus']); ?>"></label>
      <label>적립 최소 산책 시간 (초) <small>이보다 짧으면 적립 없음</small><input type="number" name="pt_min_seconds" min="0" value="<?php echo h($S['pt_min_seconds']); ?>"></label>
    </div>
    <p class="hint">0 = 해당 보상 없음 · 거리는 걸은 시간으로 갈 수 있는 만큼만 인정합니다.</p>
    <div><button class="b pri">저장</button></div></form>
</div>
<?php $gf = row("SELECT COUNT(*) n, COALESCE(SUM(amount), 0) p, COALESCE(SUM(kind = 'item'), 0) it FROM dw_gifts WHERE created_at >= ?", array(date('Y-m-d 00:00:00'))); ?>
<div class="card"><h2>선물 상자 <small class="hint">오늘 <?php echo nf($gf['n']); ?>개 열림 · 포인트 <?php echo nf($gf['p']); ?>P · 물건 <?php echo nf($gf['it']); ?>개</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="gift">
    <div class="row">
      <label class="check"><input type="checkbox" name="gift_on" <?php echo $S['gift_on'] === '1' ? 'checked' : ''; ?>> 산책길에 선물 상자 놓기</label>
      <label>산책길에 놓는 상자 수 <small>0 이면 없음</small><input type="number" name="gift_count" min="0" max="30" value="<?php echo h($S['gift_count']); ?>"></label>
      <label>회원 한 명이 하루에 여는 수 <small>0 이면 제한 없음</small><input type="number" name="gift_daily" min="0" max="1000" value="<?php echo h($S['gift_daily']); ?>"></label>
    </div><div class="row">
      <label>포인트 최소 (P)<input type="number" name="gift_pt_min" min="1" value="<?php echo h($S['gift_pt_min']); ?>"></label>
      <label>포인트 최대 (P) <small>적은 쪽이 더 자주 나옵니다</small><input type="number" name="gift_pt_max" min="1" value="<?php echo h($S['gift_pt_max']); ?>"></label>
      <label>다음 상자까지 쉬는 시간 (초) <small>이 안에 또 열면 빈 상자</small><input type="number" name="gift_cool" min="0" max="3600" value="<?php echo h($S['gift_cool']); ?>"></label>
    </div><div class="row">
      <label>옷·악세서리가 나올 확률 (%) <small>0 이면 포인트만</small><input type="number" name="gift_item_pct" min="0" max="100" value="<?php echo h($S['gift_item_pct']); ?>"></label>
      <label>나올 수 있는 물건의 최고 가격 (P) <small>0 이면 제한 없음</small><input type="number" name="gift_item_max" min="0" value="<?php echo h($S['gift_item_max']); ?>"></label>
    </div>
    <p class="hint">물건은 애견상점의 포인트 상점에서 파는 옷·모자·악세서리 가운데 그 회원이 아직 없는 것 하나가 나옵니다. 모두 가지고 있으면 포인트가 나옵니다. 비회원에게는 상자만 보이고 열리지 않습니다.</p>
    <div><button class="b pri">저장</button></div></form>
</div>
<div class="card"><h2>포인트 지급 · 차감</h2>
  <form method="post" class="f" data-confirm="포인트를 적용할까요?"><?php echo csrf_field(); ?><input type="hidden" name="act" value="give">
    <div class="row"><label>회원 아이디<input type="text" name="username" value="<?php echo h($user); ?>" required></label><label>포인트 <small>(빼기는 -)</small><input type="number" name="amount" required></label></div>
    <label>메모 <small>(선택 · 회원 포인트 내역과 알림에 보입니다)</small><input type="text" name="memo" maxlength="100"></label>
    <div><button class="b pri">적용</button></div></form>
  <h3>현황</h3>
  <p>일반 회원 <?php echo nf(val("SELECT COUNT(*) FROM dw_users WHERE role = 'user'")); ?>명이 가진 포인트 <b><?php echo nf(val("SELECT COALESCE(SUM(points),0) FROM dw_users WHERE role = 'user'")); ?>P</b><br>
  지금까지 산책으로 준 포인트 <?php echo nf(val("SELECT COALESCE(SUM(amount),0) FROM dw_point_log WHERE type IN ('walk','daily','streak')")); ?>P · 모델 구입에 쓴 포인트 <?php echo nf(abs(val("SELECT COALESCE(SUM(amount),0) FROM dw_point_log WHERE type = 'buy'"))); ?>P<br>
  오늘 산책한 회원 <?php echo nf(val('SELECT COUNT(*) FROM dw_users WHERE last_walk_day = ?', array(date('Y-m-d')))); ?>명</p>
</div></div>
<div class="card"><div class="card-head"><h2>포인트 내역</h2><span>전체 <?php echo nf($total); ?>건</span></div>
  <div class="toolbar"><form method="get"><input type="search" name="user" value="<?php echo h($user); ?>" placeholder="회원 아이디"><select name="type"><option value="">모든 구분</option><?php foreach ($types as $k => $n): ?><option value="<?php echo $k; ?>" <?php echo $type === $k ? 'selected' : ''; ?>><?php echo $n; ?></option><?php endforeach; ?></select><button class="b">보기</button></form></div>
  <div class="table-wrap"><table><thead><tr><th>일시</th><th>회원</th><th>구분</th><th>내용</th><th class="num">포인트</th><th class="num">잔액</th></tr></thead><tbody>
  <?php foreach ($logs as $l): ?><tr><td><?php echo h(substr($l['created_at'], 0, 16)); ?></td><td><?php echo h($l['username'] . ' ' . $l['nickname']); ?></td><td><?php echo h(isset($types[$l['type']]) ? $types[$l['type']] : $l['type']); ?></td><td class="wrap"><?php echo h($l['memo']); ?></td>
    <td class="num <?php echo $l['amount'] < 0 ? 'minus' : 'plus'; ?>"><?php echo ($l['amount'] > 0 ? '+' : '') . nf($l['amount']); ?></td><td class="num"><?php echo nf($l['balance']); ?></td></tr>
  <?php endforeach; if (!$logs): ?><tr><td colspan="6" class="empty">포인트 내역이 없습니다.</td></tr><?php endif; ?>
  </tbody></table></div><?php echo pager($total, $per, $page, array('user' => $user, 'type' => $type)); ?></div>
<?php admin_foot();
