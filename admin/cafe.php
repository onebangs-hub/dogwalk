<?php
/** 도그워크(DogWalk) 관리자 - 애견카페 설정과 대화 기록 */
require __DIR__ . '/_layout.php';
if (is_post()) {
    $act = post('act');
    if ($act === 'save') {
        save_settings_from_post(array('cafe_on' => array('bool'), 'cafe_chat' => array('bool'), 'cafe_dogs' => array('int', 0, 3), 'cafe_keep_days' => array('int', 1, 365),
            'cafe_name' => array('text', 14), 'cafe_badwords' => array('text', 1000)));
        $pr = array(); foreach (cafe_menu() as $id => $m) { $pr['cafe_price_' . $id] = array('int', 0, 100000); }
        save_settings_from_post($pr);
        if (setting('cafe_name', '') === '') { set_setting('cafe_name', '멍멍 애견카페'); }
        flash('애견카페 설정을 저장했습니다.');
    } elseif ($act === 'delete') {
        q('DELETE FROM dw_cafe_chat WHERE id = ?', array((int)post('id')));
        flash('대화 한 줄을 지웠습니다.');
    } elseif ($act === 'purge') {
        $days = clampi(post('days'), 0, 3650);
        $n = q('DELETE FROM dw_cafe_chat WHERE created_at < ?', array(time() - $days * 86400))->rowCount();
        flash('대화 ' . nf($n) . '줄을 지웠습니다.');
    }
    back('cafe.php?' . http_build_query(array('user' => post('user'), 'page' => (int)post('page', 1))));
}
$S = array();
foreach (array('cafe_on' => '1', 'cafe_chat' => '1', 'cafe_dogs' => '2', 'cafe_keep_days' => '30', 'cafe_name' => '멍멍 애견카페', 'cafe_badwords' => '') as $k => $d) { $S[$k] = setting($k, $d); }
$user = get('user'); $page = max(1, (int)get('page', 1)); $per = 50; $where = '1'; $arg = array();
if ($user !== '') { $where .= ' AND (u.username = ? OR c.nickname = ?)'; $arg[] = $user; $arg[] = $user; }
$total = (int)val("SELECT COUNT(*) FROM dw_cafe_chat c LEFT JOIN dw_users u ON u.id = c.user_id WHERE $where", $arg);
$list = rows("SELECT c.*, u.username, co.name course FROM dw_cafe_chat c LEFT JOIN dw_users u ON u.id = c.user_id LEFT JOIN dw_courses co ON co.id = c.room WHERE $where ORDER BY c.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
$now = (int)val('SELECT COUNT(*) FROM dw_presence WHERE cafe = 1 AND updated_at >= ?', array(time() - 20));
$today = (int)val('SELECT COUNT(*) FROM dw_cafe_chat WHERE created_at >= ?', array(strtotime('today')));
admin_head('애견카페', 'cafe.php', '코스마다 길 중간에 애견카페가 있습니다. 문 앞에서 [행동]을 누르면 들어가고, 안에서는 목줄을 풀어 강아지가 마음대로 뛰어놉니다. 보호자가 파라솔 의자에 앉으면 같은 탁자(의자 셋)에 앉은 회원끼리만 대화할 수 있습니다. 같은 카페에 있는 회원끼리는 서로의 강아지와 보호자가 보이고 대화할 수 있습니다.');
?>
<div class="kpis">
  <div class="kpi"><span>지금 카페에 있는 회원</span><b><?php echo nf($now); ?>명</b></div>
  <div class="kpi"><span>오늘 대화</span><b><?php echo nf($today); ?>줄</b></div>
  <div class="kpi"><span>쌓인 대화</span><b><?php echo nf((int)val('SELECT COUNT(*) FROM dw_cafe_chat')); ?>줄</b></div>
</div>
<div class="card"><h2>카페 설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="save">
    <div class="row">
      <label>카페 이름 <small>간판과 화면에 나옵니다 (14자까지)</small><input type="text" name="cafe_name" maxlength="14" value="<?php echo h($S['cafe_name']); ?>"></label>
      <label>카페에 사는 강아지 수 <small>등록된 강아지 모델 가운데 무작위로 고릅니다. 0 이면 없음</small><input type="number" name="cafe_dogs" min="0" max="3" value="<?php echo h($S['cafe_dogs']); ?>"></label>
      <label>대화 기록 보관 (일)<input type="number" name="cafe_keep_days" min="1" max="365" value="<?php echo h($S['cafe_keep_days']); ?>"></label>
    </div><div class="row">
      <label class="check"><input type="checkbox" name="cafe_on" <?php echo $S['cafe_on'] === '1' ? 'checked' : ''; ?>> 애견카페 사용 <small>끄면 코스에서 카페 건물이 사라집니다</small></label>
      <label class="check"><input type="checkbox" name="cafe_chat" <?php echo $S['cafe_chat'] === '1' ? 'checked' : ''; ?>> 보호자 대화 사용 <small>회원만 쓸 수 있습니다</small></label>
    </div><div class="row">
      <label>금칙어 <small>쉼표나 줄바꿈으로 나눠 적으면 대화에서 별표로 가려집니다</small><textarea name="cafe_badwords" rows="2" maxlength="1000"><?php echo h($S['cafe_badwords']); ?></textarea></label>
    </div>
    <h3 style="margin:14px 0 4px;font-size:15px">카페 메뉴 값 (포인트)</h3>
    <p class="muted" style="margin:0 0 8px">파라솔 의자에 앉은 보호자가 [주문]으로 시키면 이 포인트를 쓰고, 잠시 뒤 탁자에 놓입니다. 0 이면 무료입니다.</p>
    <div class="row">
      <?php foreach (cafe_menu() as $id => $m): ?><label><?php echo h($m['name']); ?><input type="number" name="cafe_price_<?php echo h($id); ?>" min="0" max="100000" value="<?php echo (int)$m['price']; ?>" style="min-width:90px"></label><?php endforeach; ?>
    </div>
    <div><button class="b pri">저장</button></div></form>
</div>
<div class="toolbar">
  <form method="get"><input type="search" name="user" value="<?php echo h($user); ?>" placeholder="회원 아이디 또는 별명"><button class="b">보기</button></form>
  <form method="post" data-confirm="오래된 대화를 지울까요? 되돌릴 수 없습니다."><?php echo csrf_field(); ?><input type="hidden" name="act" value="purge"><input type="number" name="days" value="30" min="0" style="min-width:80px;width:80px"><button class="b danger">일 지난 대화 지우기</button></form>
</div>
<div class="card"><h2>대화 기록</h2><div class="table-wrap"><table>
<thead><tr><th>일시</th><th>카페(코스)</th><th>회원</th><th>말</th><th>관리</th></tr></thead><tbody>
<?php foreach ($list as $c): ?>
<tr><td><?php echo h(date('Y-m-d H:i', (int)$c['created_at'])); ?></td><td><?php echo (int)$c['room'] === 0 ? '한강' : h($c['course'] ? $c['course'] : '코스 ' . (int)$c['room']); ?><?php echo !empty($c['tbl']) ? ' · ' . (int)$c['tbl'] . '번 탁자' : ''; ?></td>
  <td><?php echo h(($c['username'] ? $c['username'] . ' ' : '') . $c['nickname']); ?></td><td><?php echo h($c['msg']); ?></td>
  <td><form method="post" data-confirm="이 대화를 지울까요?"><?php echo csrf_field(); ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>"><input type="hidden" name="user" value="<?php echo h($user); ?>"><input type="hidden" name="page" value="<?php echo $page; ?>"><button class="b sm danger">지우기</button></form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="5" class="empty">아직 나눈 대화가 없습니다.</td></tr><?php endif; ?>
</tbody></table></div><?php echo pager($total, $per, $page, array('user' => $user)); ?></div>
<?php admin_foot();
