<?php
/** 도그워크(DogWalk) - 아이디·비밀번호 찾기: 가입할 때 적은 이메일로 아이디 또는 비밀번호 재설정 링크를 보낸다 */
require __DIR__ . '/inc/page.php';
require_once __DIR__ . '/inc/mail.php';
if (current_user()) { redirect('mypage.php'); }
$tab = get('tab', post('tab')) === 'pw' ? 'pw' : 'id';
$ready = mail_ready();
$err = '';
if (is_post() && $ready) {
    csrf_check();
    $email = post('email'); $name = post('username');
    $ip = isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : '';
    $since = date('Y-m-d H:i:s', time() - 3600);
    if (strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = '이메일 주소를 확인해 주세요.'; }
    elseif ($tab === 'pw' && $name === '') { $err = '아이디를 적어 주세요.'; }
    elseif ((int)val('SELECT COUNT(*) FROM dw_find WHERE ip = ? AND created_at > ?', array($ip, $since)) >= 10
        || (int)val('SELECT COUNT(*) FROM dw_find WHERE email = ? AND created_at > ?', array($email, $since)) >= 3) {
        $err = '요청이 많습니다. 한 시간쯤 뒤에 다시 시도해 주세요.';       // 메일을 마구 보내게 하지 못하도록: 한 시간에 주소마다 3번, 접속 주소마다 10번
    } else {
        $site = setting('pwa_name', '도그워크');
        $sent = null;
        if ($tab === 'id') {
            $list = rows("SELECT id, username, created_at FROM dw_users WHERE email = ? AND status = 'active' ORDER BY id", array($email));
            q('INSERT INTO dw_find (kind, user_id, email, ip, created_at) VALUES (?, ?, ?, ?, ?)', array('id', $list ? $list[0]['id'] : null, $email, $ip, now()));
            if ($list) {
                $lines = array();
                foreach ($list as $r) { $lines[] = '  - ' . $r['username'] . ' (' . substr($r['created_at'], 0, 10) . ' 가입)'; }
                $sent = mail_send($email, '[' . $site . '] 아이디 안내',
                    "안녕하세요, " . $site . "입니다.\n\n이 이메일 주소로 가입한 아이디를 알려 드립니다.\n\n" . implode("\n", $lines)
                    . "\n\n로그인: " . mail_site_url('login.php') . "\n비밀번호 찾기: " . mail_site_url('find.php?tab=pw')
                    . "\n\n본인이 요청하지 않았다면 이 메일은 무시하셔도 됩니다.");
            }
            $msg = '입력한 주소로 가입한 계정이 있으면 아이디를 메일로 보냈습니다. 몇 분 안에 오지 않으면 스팸함도 확인해 주세요.';
        } else {
            $u = row("SELECT id, username FROM dw_users WHERE username = ? AND email = ? AND status = 'active'", array($name, $email));
            $tok = $u ? bin2hex(random_bytes(32)) : null;
            if ($u) { q("UPDATE dw_find SET used_at = ? WHERE user_id = ? AND kind = 'pw' AND used_at IS NULL", array(now(), $u['id'])); }   // 먼저 받은 링크는 못 쓰게 한다
            q('INSERT INTO dw_find (kind, user_id, email, token_hash, expires_at, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                array('pw', $u ? $u['id'] : null, $email, $tok ? hash('sha256', $tok) : null, $tok ? date('Y-m-d H:i:s', time() + 1800) : null, $ip, now()));
            if ($u) {
                $sent = mail_send($email, '[' . $site . '] 비밀번호 재설정 안내',
                    "안녕하세요, " . $site . "입니다.\n\n아이디 " . $u['username'] . " 의 비밀번호를 새로 정하려면 아래 주소를 열어 주세요.\n\n"
                    . mail_site_url('reset.php?t=' . $tok)
                    . "\n\n이 주소는 30분 동안 한 번만 쓸 수 있습니다.\n본인이 요청하지 않았다면 이 메일은 무시하셔도 됩니다. 비밀번호는 바뀌지 않습니다.");
            }
            $msg = '아이디와 이메일이 맞으면 비밀번호를 새로 정하는 주소를 메일로 보냈습니다. 30분 안에 열어 주세요. 오지 않으면 스팸함도 확인해 주세요.';
        }
        if ($sent && !$sent[0]) { error_log('[dogwalk] find mail failed: ' . $sent[1]); }
        flash($msg);                                          // 계정이 있는지는 화면에서 알려 주지 않는다 (남의 가입 여부를 떠보지 못하게)
        redirect('find.php?tab=' . $tab);
    }
}
page_head($tab === 'pw' ? '비밀번호 찾기' : '아이디 찾기', 'find');
?>
<section class="card narrow">
  <p class="eyebrow">Find account</p>
  <h1>아이디 · 비밀번호 찾기</h1>
  <p class="tabs">
    <a href="<?php echo h(url('find.php')); ?>"<?php echo $tab === 'id' ? ' class="on"' : ''; ?>>아이디 찾기</a>
    <a href="<?php echo h(url('find.php?tab=pw')); ?>"<?php echo $tab === 'pw' ? ' class="on"' : ''; ?>>비밀번호 찾기</a>
  </p>
  <?php if (!$ready): ?>
  <p class="flash warn">메일 발송이 아직 준비되지 않아 찾기 기능을 쓸 수 없습니다. 관리자에게 문의해 주세요.<?php if (setting('company_email') !== ''): ?> (<?php echo h(setting('company_email')); ?>)<?php endif; ?></p>
  <?php else: ?>
  <p class="muted"><?php echo $tab === 'pw' ? '아이디와 가입할 때 적은 이메일을 넣으면, 비밀번호를 새로 정하는 주소를 메일로 보내 드립니다.' : '가입할 때 적은 이메일을 넣으면, 아이디를 메일로 보내 드립니다.'; ?></p>
  <?php if ($err): ?><p class="flash warn"><?php echo h($err); ?></p><?php endif; ?>
  <form method="post" class="form">
    <?php echo csrf_field(); ?><input type="hidden" name="tab" value="<?php echo h($tab); ?>">
    <?php if ($tab === 'pw'): ?><label>아이디<input name="username" maxlength="20" autocomplete="username" value="<?php echo h(post('username')); ?>" required></label><?php endif; ?>
    <label>이메일<input type="email" name="email" maxlength="120" autocomplete="email" value="<?php echo h(post('email')); ?>" required></label>
    <button type="submit" class="btn btn-primary lg"><?php echo $tab === 'pw' ? '재설정 메일 받기' : '아이디 메일 받기'; ?></button>
  </form>
  <p class="muted small">가입할 때 이메일을 적지 않았다면 메일로 찾을 수 없습니다. 관리자에게 문의해 주세요.</p>
  <?php endif; ?>
  <p class="muted"><a href="<?php echo h(url('login.php')); ?>">로그인으로 돌아가기</a></p>
</section>
<?php page_foot();
