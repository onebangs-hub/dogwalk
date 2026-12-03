<?php
/** 도그워크(DogWalk) - 비밀번호 새로 정하기: 비밀번호 찾기 메일의 주소(30분, 한 번)로 들어온다 */
require __DIR__ . '/inc/page.php';
header('Referrer-Policy: no-referrer');                 // 주소에 든 열쇠가 다른 사이트로 새지 않게
$t = get('t', post('t'));
$rec = null;
if (preg_match('/^[a-f0-9]{64}$/', $t)) {
    $rec = row("SELECT f.id, f.user_id, u.username FROM dw_find f JOIN dw_users u ON u.id = f.user_id
        WHERE f.kind = 'pw' AND f.token_hash = ? AND f.used_at IS NULL AND f.expires_at > ? AND u.status = 'active'", array(hash('sha256', $t), now()));
}
$err = '';
if ($rec && is_post()) {
    csrf_check();
    $pw = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if (strlen($pw) < 8) { $err = '비밀번호는 8자 이상으로 정해 주세요.'; }
    elseif ($pw !== (isset($_POST['password2']) ? (string)$_POST['password2'] : '')) { $err = '비밀번호 확인이 맞지 않습니다.'; }
    else {
        q('UPDATE dw_users SET pass_hash = ? WHERE id = ?', array(password_hash($pw, PASSWORD_DEFAULT), $rec['user_id']));
        q("UPDATE dw_find SET used_at = ? WHERE user_id = ? AND kind = 'pw' AND used_at IS NULL", array(now(), $rec['user_id']));
        q('DELETE FROM dw_remember WHERE user_id = ?', array($rec['user_id']));      // 다른 기기의 로그인 유지도 끊는다
        unset($_SESSION['login_fail'], $_SESSION['login_wait']);
        flash('비밀번호를 바꿨습니다. 새 비밀번호로 로그인해 주세요.');
        redirect('login.php');
    }
}
page_head('비밀번호 새로 정하기', '');
?>
<section class="card narrow">
  <p class="eyebrow">Reset password</p>
  <h1>비밀번호 새로 정하기</h1>
  <?php if (!$rec): ?>
  <p class="flash warn">주소가 올바르지 않거나 이미 썼거나 30분이 지났습니다. 비밀번호 찾기를 다시 해 주세요.</p>
  <p class="muted"><a href="<?php echo h(url('find.php?tab=pw')); ?>">비밀번호 찾기</a> · <a href="<?php echo h(url('login.php')); ?>">로그인</a></p>
  <?php else: ?>
  <p class="muted">아이디 <b><?php echo h($rec['username']); ?></b> 의 새 비밀번호를 정해 주세요.</p>
  <?php if ($err): ?><p class="flash warn"><?php echo h($err); ?></p><?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <?php echo csrf_field(); ?><input type="hidden" name="t" value="<?php echo h($t); ?>">
    <label>새 비밀번호<input type="password" name="password" maxlength="60" placeholder="8자 이상" autocomplete="new-password" required></label>
    <label>새 비밀번호 확인<input type="password" name="password2" maxlength="60" autocomplete="new-password" required></label>
    <button type="submit" class="btn btn-primary lg">비밀번호 바꾸기</button>
  </form>
  <?php endif; ?>
</section>
<?php page_foot();
