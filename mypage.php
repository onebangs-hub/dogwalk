<?php
require __DIR__ . '/inc/page.php';
$u = require_login();
$kakao = setting('kakao_enabled') === '1';

if (is_post()) {
    csrf_check();
    $act = post('act');
    if ($act === 'profile') {
        $nick = cut(post('nickname'), 20); $email = post('email');
        $phone = preg_replace('/\D/', '', post('phone')); $agree = $kakao && isset($_POST['kakao_agree']) && strlen($phone) >= 10;
        if ($nick === '') { flash('닉네임을 적어 주세요.', 'warn'); }
        elseif ($email === '') { flash('이메일을 적어 주세요. 아이디·비밀번호를 찾을 때 씁니다.', 'warn'); }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('이메일 주소를 확인해 주세요.', 'warn'); }
        else {
            q('UPDATE dw_users SET nickname = ?, email = ?, dog_name = ?, phone = ?, kakao_agree = ? WHERE id = ?',
                array($nick, $email !== '' ? $email : null, cut(post('dog_name'), 12) ?: null, $phone !== '' ? $phone : null, $agree ? 1 : 0, $u['id']));
            if ($agree && (!$u['kakao_agree'] || $u['phone'] !== $phone)) {
                require_once __DIR__ . '/inc/notify.php';
                notify_user($u['id'], 'optin', array('번호' => substr($phone, 0, 3) . '-****-' . substr($phone, -4), '링크' => full_url('mypage.php')));
            }
            flash('저장했습니다.');
        }
    } elseif ($act === 'password') {
        $new = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
        if (!password_verify(isset($_POST['cur_password']) ? (string)$_POST['cur_password'] : '', $u['pass_hash'])) { flash('현재 비밀번호가 맞지 않습니다.', 'warn'); }
        elseif (strlen($new) < 8) { flash('새 비밀번호는 8자 이상으로 정해 주세요.', 'warn'); }
        else { q('UPDATE dw_users SET pass_hash = ? WHERE id = ?', array(password_hash($new, PASSWORD_DEFAULT), $u['id'])); q('DELETE FROM dw_remember WHERE user_id = ?', array($u['id'])); flash('비밀번호를 바꿨습니다.'); }
    } elseif ($act === 'model') {
        $m = row('SELECT * FROM dw_models WHERE id = ? AND is_active = 1', array((int)post('id')));
        if ($m) {
            $owned = $m['price'] == 0 || $u['role'] === 'admin' || val('SELECT 1 FROM dw_user_models WHERE user_id = ? AND model_id = ?', array($u['id'], $m['id']));
            if (!$owned) {
                db()->beginTransaction();
                $bal = add_points($u['id'], -(int)$m['price'], 'buy', $m['name'] . ' 구입');
                if ($bal === false || $bal === null) { db()->rollBack(); flash('포인트가 부족합니다. 산책으로 모으거나 충전해 주세요.', 'warn'); redirect('mypage.php#models'); }
                q('INSERT IGNORE INTO dw_user_models (user_id, model_id, created_at) VALUES (?, ?, ?)', array($u['id'], $m['id'], now()));
                db()->commit();
            }
            q('UPDATE dw_users SET ' . ($m['kind'] === 'dog' ? 'dog_model_id' : 'owner_model_id') . ' = ? WHERE id = ?', array($m['id'], $u['id']));
            flash($m['name'] . '(으)로 바꿨습니다.');
        }
        redirect('mypage.php#models');
    }
    redirect('mypage.php');
}

$models = rows('SELECT m.*, (SELECT 1 FROM dw_user_models um WHERE um.user_id = ? AND um.model_id = m.id) AS owned FROM dw_models m WHERE m.is_active = 1 ORDER BY m.kind, m.sort, m.id', array($u['id']));
$sel = array('dog' => pick_model('dog', $u), 'owner' => pick_model('owner', $u));
$sum = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d, COALESCE(SUM(duration),0) t FROM dw_walks WHERE user_id = ?', array($u['id']));
$walks = rows('SELECT * FROM dw_walks WHERE user_id = ? ORDER BY id DESC LIMIT 20', array($u['id']));
$logs = rows('SELECT * FROM dw_point_log WHERE user_id = ? ORDER BY id DESC LIMIT 20', array($u['id']));
$types = point_types();
page_head('내 정보', 'mypage');
?>
<section class="card">
  <p class="eyebrow">My page</p>
  <h1><?php echo h($u['nickname']); ?>님</h1>
  <div class="kpis">
    <div><span>보유 포인트</span><b><?php echo nf($u['points']); ?>P</b></div>
    <div><span>누적 산책</span><b><?php echo nf($sum['c']); ?>회</b></div>
    <div><span>누적 거리</span><b><?php echo $sum['d'] >= 1000 ? number_format($sum['d'] / 1000, 2) . ' km' : nf($sum['d']) . ' m'; ?></b></div>
    <div><span>연속 산책</span><b><?php echo nf($u['streak']); ?>일</b></div>
  </div>
  <div class="row-btns">
    <a class="btn btn-primary" href="<?php echo h(url('index.php')); ?>">산책하러 가기</a>
    <?php if (setting('kcp_enabled') === '1'): ?><a class="btn btn-secondary" href="<?php echo h(url('charge.php')); ?>">포인트 충전</a><?php endif; ?>
    <button type="button" class="btn btn-secondary hidden" id="btnPush">알림 켜기</button>
    <button type="button" class="btn btn-secondary hidden" id="btnInstall">앱으로 설치</button>
  </div>
</section>

<section class="card" id="models">
  <h2>강아지와 보호자</h2>
  <p class="muted">고른 모델로 산책합니다. 포인트가 붙은 모델은 한 번 구입하면 계속 쓸 수 있습니다.</p>
  <?php foreach (array('dog' => '강아지', 'owner' => '보호자') as $kind => $label): ?>
  <h3><?php echo $label; ?></h3>
  <div class="model-grid">
    <?php foreach ($models as $m): if ($m['kind'] !== $kind) { continue; }
      $owned = $m['price'] == 0 || $m['owned'] || $u['role'] === 'admin'; $on = $sel[$kind] && $sel[$kind]['id'] == $m['id']; ?>
    <form method="post" class="model <?php echo $on ? 'on' : ''; ?>" <?php if (!$owned): ?>data-confirm="<?php echo h($m['name'] . '을(를) ' . nf($m['price']) . 'P로 구입할까요?'); ?>"<?php endif; ?>>
      <?php echo csrf_field(); ?><input type="hidden" name="act" value="model"><input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
      <b><?php echo h($m['name']); ?></b>
      <span><?php echo h($m['description']); ?></span>
      <em><?php echo $on ? '사용 중' : ($owned ? ($m['price'] > 0 ? '보유' : '무료') : nf($m['price']) . 'P'); ?></em>
      <?php if (!$on): ?><button type="submit" class="btn btn-secondary sm"><?php echo $owned ? '선택' : '구입'; ?></button><?php endif; ?>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
</section>

<section class="card two">
  <form method="post" class="form">
    <h2>내 정보</h2>
    <?php echo csrf_field(); ?><input type="hidden" name="act" value="profile">
    <label>아이디<input value="<?php echo h($u['username']); ?>" disabled></label>
    <label>닉네임<input name="nickname" maxlength="20" value="<?php echo h($u['nickname']); ?>" required></label>
    <label>강아지 이름<input name="dog_name" maxlength="12" value="<?php echo h($u['dog_name']); ?>"></label>
    <label>이메일 <small>(아이디·비밀번호를 찾을 때 씁니다)</small><input type="email" name="email" maxlength="120" value="<?php echo h($u['email']); ?>" required></label>
    <?php if ($kakao): ?>
    <label>휴대폰 번호<input name="phone" maxlength="13" inputmode="numeric" value="<?php echo h($u['phone']); ?>" placeholder="01012345678"></label>
    <label class="check"><input type="checkbox" name="kakao_agree" <?php echo $u['kakao_agree'] ? 'checked' : ''; ?>> 카카오 알림톡으로 산책 알림과 포인트·결제 안내 받기</label>
    <?php else: ?><input type="hidden" name="phone" value="<?php echo h($u['phone']); ?>"><?php endif; ?>
    <button type="submit" class="btn btn-primary">저장</button>
  </form>
  <form method="post" class="form">
    <h2>비밀번호 바꾸기</h2>
    <?php echo csrf_field(); ?><input type="hidden" name="act" value="password">
    <label>현재 비밀번호<input type="password" name="cur_password" autocomplete="current-password" required></label>
    <label>새 비밀번호<input type="password" name="new_password" autocomplete="new-password" placeholder="8자 이상" required></label>
    <button type="submit" class="btn btn-secondary">바꾸기</button>
  </form>
</section>

<section class="card">
  <h2>산책 기록</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>날짜</th><th>강아지</th><th>거리</th><th>시간</th><th>간식</th><th>점수</th><th>포인트</th></tr></thead>
    <tbody>
    <?php foreach ($walks as $w): ?>
      <tr><td><?php echo h(substr($w['created_at'], 0, 16)); ?></td><td><?php echo h($w['dog_name']); ?></td><td><?php echo nf($w['distance']); ?> m</td>
      <td><?php echo sprintf('%02d:%02d', $w['duration'] / 60, $w['duration'] % 60); ?></td><td><?php echo (int)$w['treats']; ?></td><td><?php echo (int)$w['score']; ?></td><td><?php echo $w['points'] ? '+' . nf($w['points']) : '-'; ?></td></tr>
    <?php endforeach; if (!$walks): ?><tr><td colspan="7" class="empty">아직 산책 기록이 없습니다.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>

<section class="card">
  <h2>포인트 내역</h2>
  <div class="table-wrap"><table>
    <thead><tr><th>일시</th><th>구분</th><th>내용</th><th>포인트</th><th>잔액</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
      <tr><td><?php echo h(substr($l['created_at'], 0, 16)); ?></td><td><?php echo h(isset($types[$l['type']]) ? $types[$l['type']] : $l['type']); ?></td><td><?php echo h($l['memo']); ?></td>
      <td class="<?php echo $l['amount'] < 0 ? 'minus' : 'plus'; ?>"><?php echo ($l['amount'] > 0 ? '+' : '') . nf($l['amount']); ?></td><td><?php echo nf($l['balance']); ?></td></tr>
    <?php endforeach; if (!$logs): ?><tr><td colspan="5" class="empty">포인트 내역이 없습니다.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
<?php page_foot();
