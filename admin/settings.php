<?php
require __DIR__ . '/_layout.php';
$me = $GLOBALS['admin_user'];
if (is_post()) {
    $act = post('act');
    if ($act === 'site') {
        save_settings_from_post(array('site_title' => array('text', 60), 'site_desc' => array('text', 160), 'hero_eyebrow' => array('text', 40), 'hero_title' => array('text', 60), 'hero_lead' => array('text', 300), 'hero_acts' => array('text', 300), 'foot_title' => array('text', 60)));
        if (setting('site_title') === '') { set_setting('site_title', '도그워크 (DogWalk)'); }
        flash('사이트 문구를 저장했습니다.');
    } elseif ($act === 'company') {
        save_settings_from_post(array('company_name' => array('text', 60), 'company_ceo' => array('text', 30), 'company_bizno' => array('text', 20), 'company_sales_no' => array('text', 40), 'company_addr' => array('text', 150), 'company_tel' => array('text', 20), 'company_email' => array('text', 80)));
        flash('사업자 정보를 저장했습니다.');
    } elseif ($act === 'pwa') {
        save_settings_from_post(array('pwa_enabled' => array('bool'), 'pwa_name' => array('text', 30), 'pwa_short' => array('text', 12)));
        foreach (array('pwa_theme', 'pwa_bg') as $k) { if (preg_match('/^#[0-9a-fA-F]{6}$/', post($k))) { set_setting($k, post($k)); } }
        foreach (array(192, 512) as $sz) {
            if (!empty($_FILES['icon' . $sz]['name'])) {
                $info = @getimagesize($_FILES['icon' . $sz]['tmp_name']);
                if (!$info || $info[2] !== IMAGETYPE_PNG || $info[0] !== $sz || $info[1] !== $sz) { flash($sz . 'px 아이콘은 가로세로 ' . $sz . 'px 의 PNG 여야 합니다.', 'warn'); }
                elseif (!@move_uploaded_file($_FILES['icon' . $sz]['tmp_name'], DW_ROOT . '/assets/img/icon-' . $sz . '.png')) { flash('assets/img 폴더에 쓰기 권한이 없습니다.', 'warn'); }
            }
        }
        flash('앱 설치 설정을 저장했습니다.');
    } elseif ($act === 'password') {
        $new = isset($_POST['new_password']) ? (string)$_POST['new_password'] : '';
        if (!password_verify(isset($_POST['cur_password']) ? (string)$_POST['cur_password'] : '', $me['pass_hash'])) { flash('현재 비밀번호가 맞지 않습니다.', 'warn'); }
        elseif (strlen($new) < 8) { flash('새 비밀번호는 8자 이상으로 정해 주세요.', 'warn'); }
        else { q('UPDATE dw_users SET pass_hash = ? WHERE id = ?', array(password_hash($new, PASSWORD_DEFAULT), $me['id'])); flash('관리자 비밀번호를 바꿨습니다.'); }
    }
    back('settings.php');
}
$S = settings_all();
$env = array(
    array('PHP', version_compare(PHP_VERSION, '7.2', '>='), PHP_VERSION), array('MySQL', true, val('SELECT VERSION()')),
    array('업로드 한도', true, 'upload_max_filesize ' . ini_get('upload_max_filesize') . ' · post_max_size ' . ini_get('post_max_size')),
    array('uploads 폴더', is_writable(DW_ROOT . '/uploads'), is_writable(DW_ROOT . '/uploads') ? '쓰기 가능' : '쓰기 권한이 필요합니다 (모델·음악 올리기)'),
    array('data 폴더', is_writable(DW_ROOT . '/data'), is_writable(DW_ROOT . '/data') ? '쓰기 가능' : '쓰기 권한이 필요합니다 (결제 기록)'),
    array('install.php', !is_file(DW_ROOT . '/install.php'), is_file(DW_ROOT . '/install.php') ? '설치가 끝났으면 지워 주세요' : '지워짐'),
    array('보안 접속(https)', is_https(), is_https() ? '사용 중' : '운영 서버에서는 https 를 권장합니다 (앱 설치·푸시에 필요)'),
);
admin_head('사이트 설정', 'settings.php', '첫 화면 문구, 사업자 정보, 앱 설치(PWA), 관리자 비밀번호를 정합니다. 산책 규칙은 배경·코스, 포인트 규칙은 포인트, 결제·알림 연결 정보는 각 화면에서 정합니다. DB 접속 정보만 서버의 config.php 에 있습니다.');
$in = function ($k, $label, $hint = '', $max = 200) use ($S) { echo '<label>' . $label . ($hint ? ' <small>' . $hint . '</small>' : '') . '<input type="text" name="' . $k . '" maxlength="' . $max . '" value="' . h($S[$k]) . '"></label>'; };
?>
<div class="grid g2">
<div class="card"><h2>첫 화면 문구</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="site">
    <div class="row"><?php $in('site_title', '사이트 이름', '브라우저 제목', 60); $in('site_desc', '사이트 설명', '검색·앱 설명', 160); ?></div>
    <div class="row"><?php $in('hero_eyebrow', '작은 머리글', '', 40); $in('foot_title', '아래쪽 큰 문구', '', 60); ?></div>
    <label>큰 제목 <small>줄을 바꾸면 화면에서도 줄이 바뀝니다</small><textarea name="hero_title" style="min-height:64px"><?php echo h($S['hero_title']); ?></textarea></label>
    <label>소개 글<textarea name="hero_lead" style="min-height:84px"><?php echo h($S['hero_lead']); ?></textarea></label>
    <label>할 수 있는 것 <small>비회원 첫 화면에 동그랗게 표시됩니다. 한 줄에 하나씩, 비우면 숨김</small><textarea name="hero_acts" style="min-height:96px"><?php echo h($S['hero_acts']); ?></textarea></label>
    <div><button class="b pri">저장</button></div></form></div>
<div class="card"><h2>사업자 정보 <small class="hint">화면 아래에 표시 (상호를 비우면 숨김)</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="company">
    <div class="row"><?php $in('company_name', '상호', '', 60); $in('company_ceo', '대표', '', 30); ?></div>
    <div class="row"><?php $in('company_bizno', '사업자등록번호', '', 20); $in('company_sales_no', '통신판매업 신고번호', '', 40); ?></div>
    <?php $in('company_addr', '주소', '', 150); ?>
    <div class="row"><?php $in('company_tel', '전화', '', 20); $in('company_email', '이메일', '', 80); ?></div>
    <div><button class="b pri">저장</button></div></form></div>
</div>
<div class="grid g2">
<div class="card"><h2>앱 설치 (홈 화면에 추가)</h2>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="pwa">
    <label class="check"><input type="checkbox" name="pwa_enabled" <?php echo $S['pwa_enabled'] === '1' ? 'checked' : ''; ?>> 앱 설치 안내 사용 <small>(https 에서 크롬·엣지·삼성 인터넷이 [설치] 안내를 띄웁니다)</small></label>
    <div class="row"><?php $in('pwa_name', '앱 이름', '', 30); $in('pwa_short', '짧은 이름', '아이콘 아래', 12); ?>
      <label>주제 색<input type="color" name="pwa_theme" value="<?php echo h($S['pwa_theme']); ?>"></label><label>시작 화면 배경색<input type="color" name="pwa_bg" value="<?php echo h($S['pwa_bg']); ?>"></label></div>
    <div class="row"><label>아이콘 192px <small>PNG</small><input type="file" name="icon192" accept="image/png"></label><label>아이콘 512px <small>PNG</small><input type="file" name="icon512" accept="image/png"></label>
      <div><img src="<?php echo h(asset('assets/img/icon-192.png')); ?>" alt="" width="64" height="64" style="border-radius:14px;border:1px solid #e3e7ec"></div></div>
    <div><button class="b pri">저장</button></div></form></div>
<div class="card"><h2>서버 점검</h2>
  <ul class="check-list"><?php foreach ($env as $c): ?><li><span><?php echo h($c[0]); ?></span><span><?php echo badge($c[1] ? '확인' : '점검', $c[1] ? 'ok' : 'no'); ?></span><span><?php echo h($c[2]); ?></span></li><?php endforeach; ?></ul>
  <h3>관리자 비밀번호 바꾸기 <small class="hint">(<?php echo h($me['username']); ?>)</small></h3>
  <form method="post" class="inline" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="password">
    <label>현재 비밀번호<input type="password" name="cur_password" autocomplete="current-password" required></label><label>새 비밀번호 <small>8자 이상</small><input type="password" name="new_password" autocomplete="new-password" required></label><button class="b pri">바꾸기</button></form></div>
</div>
<?php admin_foot();
