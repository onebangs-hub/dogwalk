<?php
require __DIR__ . '/_layout.php';
$me = $GLOBALS['admin_user'];
if (is_post()) {
    $id = (int)post('id'); $act = post('act');
    $t = row('SELECT * FROM dw_users WHERE id = ?', array($id));
    if (!$t) { flash('회원을 찾지 못했습니다.', 'warn'); back('members.php'); }
    $self = $t['id'] == $me['id'];
    if ($act === 'edit') {
        $nick = cut(post('nickname'), 20); $email = post('email'); $phone = preg_replace('/\D/', '', post('phone'));
        if ($nick === '') { flash('닉네임을 적어 주세요.', 'warn'); }
        else { q('UPDATE dw_users SET nickname = ?, email = ?, phone = ?, dog_name = ?, kakao_agree = ? WHERE id = ?', array($nick, $email !== '' ? $email : null, $phone !== '' ? $phone : null, cut(post('dog_name'), 12) ?: null, isset($_POST['kakao_agree']) && $phone !== '' ? 1 : 0, $id)); flash($t['username'] . ' 회원 정보를 고쳤습니다.'); }
    } elseif ($act === 'block' && !$self) { q("UPDATE dw_users SET status = IF(status = 'active', 'blocked', 'active') WHERE id = ?", array($id)); q('DELETE FROM dw_remember WHERE user_id = ?', array($id)); flash($t['username'] . ' 회원의 상태를 바꿨습니다.'); }
    elseif ($act === 'role' && !$self) { q("UPDATE dw_users SET role = IF(role = 'admin', 'user', 'admin') WHERE id = ?", array($id)); flash($t['username'] . ' 회원의 권한을 바꿨습니다.'); }
    elseif ($act === 'reset') {
        $tmp = substr(str_replace(array('+', '/', '='), '', base64_encode(random_bytes(9))), 0, 10);
        q('UPDATE dw_users SET pass_hash = ? WHERE id = ?', array(password_hash($tmp, PASSWORD_DEFAULT), $id)); q('DELETE FROM dw_remember WHERE user_id = ?', array($id));
        flash($t['username'] . ' 임시 비밀번호: ' . $tmp . ' (이 화면을 벗어나면 다시 볼 수 없습니다. 회원에게 전달해 주세요)');
    } elseif ($act === 'delete' && !$self) {
        foreach (array('dw_walks', 'dw_point_log', 'dw_user_models', 'dw_remember', 'dw_push_subs') as $tb) { q("DELETE FROM $tb WHERE user_id = ?", array($id)); }
        q('DELETE FROM dw_users WHERE id = ?', array($id)); flash($t['username'] . ' 회원을 삭제했습니다.');
    } else { flash('자기 계정에는 할 수 없는 작업입니다.', 'warn'); }
    back('members.php?' . http_build_query(array('q' => post('q'), 'page' => (int)post('page', 1))));
}
$kw = get('q'); $page = max(1, (int)get('page', 1)); $per = 20; $where = '1'; $arg = array();
if ($kw !== '') { $where = '(username LIKE ? OR nickname LIKE ? OR email LIKE ? OR phone LIKE ?)'; $like = '%' . $kw . '%'; $arg = array($like, $like, $like, $like); }
$total = (int)val("SELECT COUNT(*) FROM dw_users WHERE $where", $arg);
$list = rows("SELECT u.*, (SELECT COUNT(*) FROM dw_walks w WHERE w.user_id = u.id) walks, (SELECT COALESCE(SUM(distance),0) FROM dw_walks w WHERE w.user_id = u.id) dist FROM dw_users u WHERE $where ORDER BY u.id DESC LIMIT " . (($page - 1) * $per) . ", $per", $arg);
admin_head('회원관리', 'members.php', '전체 ' . nf(val('SELECT COUNT(*) FROM dw_users')) . '명. 정지된 회원은 로그인할 수 없고, 삭제하면 그 회원의 산책 기록과 포인트 내역도 함께 지워집니다.');
?>
<div class="toolbar"><form method="get"><input type="search" name="q" value="<?php echo h($kw); ?>" placeholder="아이디, 닉네임, 이메일, 휴대폰"><button class="b">검색</button></form></div>
<div class="card"><div class="table-wrap"><table>
<thead><tr><th>번호</th><th>아이디</th><th>닉네임</th><th>강아지</th><th>이메일</th><th>알림톡</th><th>상태</th><th class="num">산책</th><th class="num">거리</th><th class="num">포인트</th><th>가입일</th><th>최근 로그인</th><th>관리</th></tr></thead>
<tbody>
<?php foreach ($list as $r): $hid = '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="q" value="' . h($kw) . '"><input type="hidden" name="page" value="' . $page . '">'; ?>
<tr>
  <td><?php echo (int)$r['id']; ?></td><td><?php echo h($r['username']); ?> <?php echo $r['role'] === 'admin' ? badge('관리자', 'adm') : ''; ?></td><td><?php echo h($r['nickname']); ?></td><td><?php echo h($r['dog_name'] ?: '-'); ?></td>
  <td><?php echo h($r['email'] ?: '-'); ?></td><td><?php echo $r['kakao_agree'] && $r['phone'] ? badge($r['phone'], 'ok') : '-'; ?></td>
  <td><?php echo $r['status'] === 'active' ? badge('정상', 'ok') : badge('정지', 'no'); ?></td>
  <td class="num"><a href="walks.php?user=<?php echo h($r['username']); ?>"><?php echo nf($r['walks']); ?></a></td><td class="num"><?php echo fmt_dist($r['dist']); ?></td>
  <td class="num"><a href="points.php?user=<?php echo h($r['username']); ?>"><?php echo nf($r['points']); ?>P</a></td>
  <td><?php echo h(substr($r['created_at'], 0, 10)); ?></td><td><?php echo h($r['last_login_at'] ? substr($r['last_login_at'], 0, 16) : '-'); ?></td>
  <td><div class="acts">
    <button type="button" class="b sm pri" data-open="#edit<?php echo (int)$r['id']; ?>">수정</button>
    <form method="post"><?php echo $hid; ?>
      <button class="b sm" name="act" value="block" data-confirm="<?php echo h($r['username'] . ' 회원을 ' . ($r['status'] === 'active' ? '정지' : '정지 해제') . '할까요?'); ?>"><?php echo $r['status'] === 'active' ? '정지' : '해제'; ?></button>
      <button class="b sm" name="act" value="role" data-confirm="<?php echo h($r['username'] . ' 회원을 ' . ($r['role'] === 'admin' ? '일반 회원으로 바꿀까요?' : '관리자로 지정할까요?')); ?>"><?php echo $r['role'] === 'admin' ? '관리자 해제' : '관리자 지정'; ?></button>
      <button class="b sm" name="act" value="reset" data-confirm="<?php echo h($r['username'] . ' 회원의 비밀번호를 임시 비밀번호로 바꿀까요?'); ?>">비밀번호 초기화</button>
      <button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($r['username'] . " 회원을 삭제할까요?\n산책 기록과 포인트 내역도 함께 지워지며 되돌릴 수 없습니다."); ?>">삭제</button>
    </form></div></td>
</tr>
<tr id="edit<?php echo (int)$r['id']; ?>" class="hidden"><td colspan="13">
  <form method="post" class="inline"><?php echo $hid; ?><input type="hidden" name="act" value="edit">
    <label>닉네임<input type="text" name="nickname" maxlength="20" value="<?php echo h($r['nickname']); ?>"></label>
    <label>강아지 이름<input type="text" name="dog_name" maxlength="12" value="<?php echo h($r['dog_name']); ?>"></label>
    <label>이메일<input type="email" name="email" maxlength="120" value="<?php echo h($r['email']); ?>"></label>
    <label>휴대폰<input type="text" name="phone" maxlength="13" value="<?php echo h($r['phone']); ?>"></label>
    <label class="check"><input type="checkbox" name="kakao_agree" <?php echo $r['kakao_agree'] ? 'checked' : ''; ?>> 알림톡 수신</label>
    <button class="b pri">저장</button>
  </form></td></tr>
<?php endforeach; if (!$list): ?><tr><td colspan="13" class="empty">회원이 없습니다.</td></tr><?php endif; ?>
</tbody></table></div><?php echo pager($total, $per, $page, array('q' => $kw)); ?></div>
<?php admin_foot();
