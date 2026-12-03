<?php
require __DIR__ . '/inc/page.php';
if (current_user()) { redirect('index.php'); }
$err = '';
$kakao = setting('kakao_enabled') === '1';
if (is_post()) {
    csrf_check();
    $id = post('username'); $pw = isset($_POST['password']) ? (string)$_POST['password'] : ''; $nick = cut(post('nickname'), 20);
    $email = post('email'); $phone = preg_replace('/\D/', '', post('phone')); $agree = $kakao && isset($_POST['kakao_agree']) && strlen($phone) >= 10;
    if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $id)) { $err = '아이디는 영문·숫자·밑줄 4~20자로 정해 주세요.'; }
    elseif (strlen($pw) < 8) { $err = '비밀번호는 8자 이상으로 정해 주세요.'; }
    elseif ($pw !== (isset($_POST['password2']) ? (string)$_POST['password2'] : '')) { $err = '비밀번호 확인이 맞지 않습니다.'; }
    elseif ($nick === '') { $err = '닉네임을 적어 주세요.'; }
    elseif ($email === '') { $err = '이메일을 적어 주세요. 아이디·비밀번호를 찾을 때 씁니다.'; }
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = '이메일 주소를 확인해 주세요.'; }
    elseif (!isset($_POST['terms'])) { $err = '이용 안내에 동의해 주세요.'; }
    elseif (val('SELECT 1 FROM dw_users WHERE username = ?', array($id))) { $err = '이미 쓰고 있는 아이디입니다.'; }
    else {
        q("INSERT INTO dw_users (username, pass_hash, nickname, email, phone, kakao_agree, dog_name, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            array($id, password_hash($pw, PASSWORD_DEFAULT), $nick, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $agree ? 1 : 0, cut(post('dog_name'), 12) ?: null, now()));
        $uid = (int)db()->lastInsertId();
        if ((int)setting('pt_signup') > 0) { add_points($uid, (int)setting('pt_signup'), 'signup', '회원가입 기본 포인트'); }
        login_user(row('SELECT * FROM dw_users WHERE id = ?', array($uid)));
        if ($agree) { require_once __DIR__ . '/inc/notify.php'; notify_user($uid, 'optin', array('번호' => substr($phone, 0, 3) . '-****-' . substr($phone, -4), '링크' => full_url('mypage.php'))); }
        flash('가입을 환영합니다. 이제 산책 기록과 포인트가 계정에 쌓입니다.');
        redirect('index.php');
    }
}
page_head('회원가입', 'register');
?>
<section class="card narrow">
  <p class="eyebrow">Join</p>
  <h1>회원가입</h1>
  <p class="muted">가입하면 산책 기록이 저장되고, 걸을 때마다 포인트가 쌓입니다.<?php if ((int)setting('pt_signup') > 0): ?> 가입 축하 포인트 <b><?php echo nf(setting('pt_signup')); ?>P</b>를 드립니다.<?php endif; ?></p>
  <?php if ($err): ?><p class="flash warn"><?php echo h($err); ?></p><?php endif; ?>
  <form method="post" class="form" autocomplete="off">
    <?php echo csrf_field(); ?>
    <label>아이디<input name="username" maxlength="20" value="<?php echo h(post('username')); ?>" placeholder="영문·숫자 4~20자" required></label>
    <label>비밀번호<input type="password" name="password" maxlength="60" placeholder="8자 이상" autocomplete="new-password" required></label>
    <label>비밀번호 확인<input type="password" name="password2" maxlength="60" autocomplete="new-password" required></label>
    <label>닉네임<input name="nickname" maxlength="20" value="<?php echo h(post('nickname')); ?>" required></label>
    <label>강아지 이름 <small>(선택)</small><input name="dog_name" maxlength="12" value="<?php echo h(post('dog_name')); ?>"></label>
    <label>이메일 <small>(아이디·비밀번호를 찾을 때 씁니다)</small><input type="email" name="email" maxlength="120" value="<?php echo h(post('email')); ?>" required></label>
    <?php if ($kakao): ?>
    <label>휴대폰 번호 <small>(선택 · 산책 알림용)</small><input name="phone" maxlength="13" inputmode="numeric" value="<?php echo h(post('phone')); ?>" placeholder="01012345678"></label>
    <label class="check"><input type="checkbox" name="kakao_agree" <?php echo isset($_POST['kakao_agree']) ? 'checked' : ''; ?>> 카카오 알림톡으로 산책 알림과 포인트·결제 안내를 받겠습니다</label>
    <?php endif; ?>
    <label class="check"><input type="checkbox" name="terms" required> 서비스 이용과 개인정보 수집(아이디, 닉네임, 이메일, 선택 입력 항목)에 동의합니다</label>
    <button type="submit" class="btn btn-primary lg">가입하기</button>
  </form>
  <p class="muted">이미 계정이 있나요? <a href="<?php echo h(url('login.php')); ?>">로그인</a></p>
</section>
<?php page_foot();
