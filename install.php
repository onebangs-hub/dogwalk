<?php
/**
 * 도그워크(DogWalk) - 설치: 테이블 생성, 기본값 등록, 관리자 계정 생성
 * 설치가 끝나면 이 파일을 지우세요.
 */
date_default_timezone_set('Asia/Seoul');
$config = require __DIR__ . '/config.php';
$lock = __DIR__ . '/data/install.lock';
$err = ''; $done = false;
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// 잠금 파일이 있어도 테이블이 없으면(DB를 새로 만든 경우) 다시 설치할 수 있다
$locked = is_file($lock);
if ($locked) {
    try {
        $c0 = $config['db'];
        $p0 = new PDO('mysql:host=' . $c0['host'] . ';port=' . (int)$c0['port'] . ';dbname=' . $c0['name'] . ';charset=' . $c0['charset'], $c0['user'], $c0['pass'], array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
        if (!$p0->query("SHOW TABLES LIKE 'dw_settings'")->fetch()) { $locked = false; }
    } catch (Exception $ex) { $locked = false; }
}
if ($locked) {
    $err = '이미 설치되어 있습니다. 다시 설치하려면 data/install.lock 파일을 지워 주세요.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['username']) ? trim($_POST['username']) : '';
    $pw = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $id)) { $err = '관리자 아이디는 영문·숫자·밑줄 4~20자로 정해 주세요.'; }
    elseif (strlen($pw) < 8) { $err = '비밀번호는 8자 이상으로 정해 주세요.'; }
    else {
        try {
            $c = $config['db'];
            $pdo = new PDO('mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'], $c['user'], $c['pass'],
                array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
            foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/schema.sql'))))) as $sql) { $pdo->exec($sql); }
            $now = date('Y-m-d H:i:s');
            $pdo->prepare('INSERT INTO dw_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE k = k')->execute(array('cron_key', bin2hex(random_bytes(12))));
            if (!$pdo->query('SELECT COUNT(*) FROM dw_models')->fetchColumn()) {
                $ins = $pdo->prepare('INSERT INTO dw_models (kind, name, description, file_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 10, ?)');
                $ins->execute(array('dog', '말티푸', '곱슬곱슬한 크림색 말티푸', $config['dog_model'], $config['dog_height'], $config['dog_model_rot'], $config['dog_walk_ref'], $config['dog_run_ref'], $now));
                $ins->execute(array('owner', '보호자', '편한 차림의 보호자', $config['owner_model'], $config['owner_height'], $config['owner_model_rot'], $config['owner_walk_ref'], $config['owner_run_ref'], $now));
            }
            if (!$pdo->query('SELECT COUNT(*) FROM dw_languages')->fetchColumn()) {
                $ins = $pdo->prepare('INSERT INTO dw_languages (code, label, name_ko, sort, visible) VALUES (?, ?, ?, ?, 1)');
                foreach (array(array('en', 'English', '영어', 10), array('ja', '日本語', '일본어', 20), array('zh-CN', '简体中文', '중국어(간체)', 30)) as $l) { $ins->execute($l); }
            }
            $st = $pdo->prepare('SELECT id FROM dw_users WHERE username = ?'); $st->execute(array($id));
            if (!$st->fetch()) {
                $pdo->prepare("INSERT INTO dw_users (username, pass_hash, nickname, role, status, points, created_at) VALUES (?, ?, '관리자', 'admin', 'active', 0, ?)")
                    ->execute(array($id, password_hash($pw, PASSWORD_DEFAULT), $now));
            }
            // 예전 JSON 기록이 있으면 옮긴다
            $old = __DIR__ . '/data/walks.json'; $moved = 0;
            if (is_file($old) && !$pdo->query('SELECT COUNT(*) FROM dw_walks')->fetchColumn()) {
                $arr = json_decode(file_get_contents($old), true);
                if (is_array($arr)) {
                    $ins = $pdo->prepare('INSERT INTO dw_walks (dog_name, time_of_day, distance, duration, treats, fetches, pooped, cleaned, happiness, score, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    foreach ($arr as $w) {
                        $t = isset($w['time']) && in_array($w['time'], array('day', 'sunset', 'night'), true) ? $w['time'] : 'day';
                        $ins->execute(array(mb_substr(isset($w['name']) ? $w['name'] : '강아지', 0, 20), $t, (float)(isset($w['distance']) ? $w['distance'] : 0), (int)(isset($w['duration']) ? $w['duration'] : 0),
                            (int)(isset($w['treats']) ? $w['treats'] : 0), (int)(isset($w['fetches']) ? $w['fetches'] : 0), (int)(isset($w['pooped']) ? $w['pooped'] : 0), (int)(isset($w['cleaned']) ? $w['cleaned'] : 0),
                            (int)(isset($w['happiness']) ? $w['happiness'] : 0), (int)(isset($w['score']) ? $w['score'] : 0), (isset($w['date']) ? $w['date'] : date('Y-m-d H:i')) . ':00'));
                        $moved++;
                    }
                }
            }
            if (!is_dir(__DIR__ . '/data')) { @mkdir(__DIR__ . '/data', 0755, true); }
            @file_put_contents(__DIR__ . '/data/.htaccess', "Require all denied\n");
            @file_put_contents($lock, $now);
            $done = true;
        } catch (Exception $ex) {
            $err = '설치하지 못했습니다: ' . $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>도그워크 설치</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/static/pretendard-dynamic-subset.min.css">
<style>
body{margin:0;font-family:Pretendard,Outfit,-apple-system,sans-serif;background:#f3f0ee;color:#141413;display:flex;min-height:100vh;align-items:center;justify-content:center}
.box{background:#fff;border-radius:28px;padding:40px;width:min(440px,92vw);box-shadow:0 20px 60px rgba(20,20,19,.08)}
h1{font-size:26px;margin:0 0 8px;letter-spacing:-.03em}p{color:#555;line-height:1.6;font-size:14px}
label{display:block;font-size:13px;margin:16px 0 6px;font-weight:600}
input{width:100%;box-sizing:border-box;padding:13px 16px;border:1px solid #bbb;border-radius:999px;font-size:15px}
button,a.btn{display:inline-block;margin-top:22px;padding:13px 26px;border-radius:999px;border:0;background:#141413;color:#fff;font-size:15px;cursor:pointer;text-decoration:none}
.err{background:#fdece6;color:#9a3412;padding:12px 16px;border-radius:14px;font-size:14px}.ok{background:#e9f5ec;color:#14532d;padding:12px 16px;border-radius:14px;font-size:14px}
code{background:#f3f0ee;padding:2px 6px;border-radius:6px}
</style></head><body><div class="box">
<h1>도그워크 설치</h1>
<?php if ($done): ?>
  <p class="ok">설치가 끝났습니다. 테이블과 관리자 계정을 만들었습니다.</p>
  <p>보안을 위해 <code>install.php</code> 파일을 서버에서 지워 주세요.</p>
  <a class="btn" href="login.php?next=admin%2F">관리자 로그인</a>
<?php else: ?>
  <p>DB <code><?php echo e($config['db']['name']); ?></code> (<?php echo e($config['db']['host']); ?>) 에 테이블을 만들고 관리자 계정을 등록합니다. DB 정보는 config.php 에서 바꿉니다.</p>
  <?php if ($err): ?><p class="err"><?php echo e($err); ?></p><?php endif; ?>
  <?php if (!$locked): ?>
  <form method="post" autocomplete="off">
    <label>관리자 아이디</label><input name="username" value="<?php echo e(isset($_POST['username']) ? $_POST['username'] : 'admin'); ?>" maxlength="20">
    <label>관리자 비밀번호 (8자 이상)</label><input type="password" name="password" maxlength="60">
    <button type="submit">설치하기</button>
  </form>
  <?php endif; ?>
<?php endif; ?>
</div></body></html>
