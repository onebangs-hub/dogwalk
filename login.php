<?php
require __DIR__ . '/inc/page.php';
$next = get('next', post('next'));
if (!preg_match('#^/[^/\\\\]#', $next)) { $next = ''; }       // 같은 사이트 안의 경로만
if (current_user()) { redirect($next !== '' ? $next : 'index.php'); }
$err = '';
if (is_post()) {
    csrf_check();
    $wait = isset($_SESSION['login_wait']) ? $_SESSION['login_wait'] - time() : 0;
    if ($wait > 0) { $err = '여러 번 틀렸습니다. ' . $wait . '초 뒤에 다시 시도해 주세요.'; }
    else {
        $u = row('SELECT * FROM dw_users WHERE username = ?', array(post('username')));
        if ($u && password_verify(isset($_POST['password']) ? (string)$_POST['password'] : '', $u['pass_hash'])) {
            if ($u['status'] !== 'active') { $err = '이용이 정지된 계정입니다. 관리자에게 문의해 주세요.'; }
            else {
                unset($_SESSION['login_fail'], $_SESSION['login_wait']);
                login_user($u, isset($_POST['keep']));
                redirect($next !== '' ? $next : ($u['role'] === 'admin' ? 'admin/' : 'index.php'));
            }
        } else {
            $_SESSION['login_fail'] = (isset($_SESSION['login_fail']) ? $_SESSION['login_fail'] : 0) + 1;
            if ($_SESSION['login_fail'] >= 5) { $_SESSION['login_wait'] = time() + 30; $_SESSION['login_fail'] = 0; }
            $err = '아이디 또는 비밀번호가 맞지 않습니다.';
        }
    }
}
page_head('로그인', 'login');
?>
<section class="card narrow">
  <p class="eyebrow">Sign in</p>
  <h1>로그인</h1>
  <p class="muted">다시 오셨군요. 강아지가 산책을 기다리고 있어요.</p>
  <?php if ($err): ?><p class="flash warn"><?php echo h($err); ?></p><?php endif; ?>
  <form method="post" class="form">
    <?php echo csrf_field(); ?><input type="hidden" name="next" value="<?php echo h($next); ?>">
    <label>아이디<input name="username" maxlength="20" autocomplete="username" value="<?php echo h(post('username')); ?>" required></label>
    <label>비밀번호<input type="password" name="password" maxlength="60" autocomplete="current-password" required></label>
    <label class="check"><input type="checkbox" name="keep"> 로그인 상태 유지 (내 기기에서만 켜 주세요)</label>
    <button type="submit" class="btn btn-primary lg">로그인</button>
  </form>
  <p class="muted"><a href="<?php echo h(url('find.php')); ?>">아이디 찾기</a> · <a href="<?php echo h(url('find.php?tab=pw')); ?>">비밀번호 찾기</a></p>
  <p class="muted">처음이신가요? <a href="<?php echo h(url('register.php')); ?>">회원가입</a></p>
</section>
<?php page_foot();
