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
    } elseif ($act === 'seo') {                                // 검색 노출: 소유 확인 코드는 메타태그를 통째로 붙여 넣어도 content 값만 남긴다
        foreach (array('google_verify', 'naver_verify') as $k) {
            $v = trim((string)post($k));
            if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) { $v = $m[1]; }
            $_POST[$k] = preg_replace('/[^A-Za-z0-9_\-]/', '', $v);
        }
        $_POST['seo_url'] = rtrim(trim((string)post('seo_url')), '/');
        save_settings_from_post(array('seo_url' => array('text', 100), 'seo_title' => array('text', 70), 'seo_desc' => array('text', 200), 'seo_keywords' => array('text', 300),
            'google_verify' => array('text', 100), 'naver_verify' => array('text', 100)));
        flash('검색 노출 설정을 저장했습니다.');
    } elseif ($act === 'arcade') {
        save_settings_from_post(array('arcade_on' => array('bool'), 'game_pts' => array('int', 0, 10000), 'game_pts_daily' => array('int', 0, 100)));
        flash('게임장 설정을 저장했습니다.');
    } elseif ($act === 'npc') {
        save_settings_from_post(array('npc_count' => array('int', 0, 60)));
        flash('가상 보호자 수를 저장했습니다.');
    } elseif ($act === 'mail') {
        save_settings_from_post(array('smtp_host' => array('text', 100), 'smtp_port' => array('int', 1, 65535), 'smtp_secure' => array('enum', array('ssl', 'tls', 'none')),
            'smtp_user' => array('text', 120), 'mail_from' => array('text', 120), 'mail_from_name' => array('text', 40), 'site_url' => array('text', 120)));
        if (isset($_POST['smtp_pass']) && is_string($_POST['smtp_pass']) && $_POST['smtp_pass'] !== '') { set_setting('smtp_pass', $_POST['smtp_pass']); }   // 비우면 저장된 값을 그대로 둔다
        if (!preg_match('#^https?://[^\s/]+#i', setting('site_url'))) { set_setting('site_url', rtrim(full_url(''), '/')); }                          // 메일 속 링크의 주소: 비우면 지금 접속한 주소
        if (setting('mail_from') !== '' && !filter_var(setting('mail_from'), FILTER_VALIDATE_EMAIL)) { flash('보내는 주소가 메일 주소 모양이 아닙니다.', 'warn'); }
        else { flash('메일 발송 설정을 저장했습니다. 시험 메일을 보내 확인해 주세요.'); }
    } elseif ($act === 'mailtest') {
        require_once DW_ROOT . '/inc/mail.php';
        $r = mail_send(post('to'), '[' . setting('pwa_name', '도그워크') . '] 메일 발송 시험', "관리자 화면에서 보낸 시험 메일입니다.\n\n이 메일이 보이면 아이디·비밀번호 찾기 메일도 같은 방법으로 나갑니다.\n\n" . mail_site_url(''));
        flash($r[0] ? post('to') . ' 로 시험 메일을 보냈습니다. 받은 편지함(스팸함)을 확인해 주세요.' : '보내지 못했습니다. ' . $r[1], $r[0] ? 'ok' : 'warn');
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
admin_head('사이트 설정', 'settings.php', '첫 화면 문구, 사업자 정보, 앱 설치(PWA), 메일 발송, 관리자 비밀번호를 정합니다. 산책 규칙은 배경·코스, 포인트 규칙은 포인트, 결제·알림 연결 정보는 각 화면에서 정합니다. DB 접속 정보만 서버의 config.php 에 있습니다.');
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
<div class="card"><h2>검색 노출 (구글 · 네이버) <small class="hint">검색 결과에 보이는 제목·설명과 소유 확인 코드</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="seo">
    <div class="row"><?php $in('seo_url', '대표 주소', '예: https://www.dogwalk.kr', 100); $in('seo_title', '검색 제목', '60자 안팎', 70); ?></div>
    <label>검색 설명 <small>검색 결과 제목 아래에 보이는 글 (80~150자 권장)</small><textarea name="seo_desc" maxlength="200" style="min-height:64px"><?php echo h($S['seo_desc']); ?></textarea></label>
    <?php $in('seo_keywords', '검색어', '쉼표로 구분', 300); ?>
    <div class="row"><?php $in('google_verify', '구글 소유 확인 코드', 'Search Console &gt; HTML 태그의 content 값', 100); $in('naver_verify', '네이버 소유 확인 코드', '서치어드바이저 &gt; HTML 태그의 content 값', 100); ?></div>
    <p class="hint">메타태그를 통째로 붙여 넣어도 코드만 골라 저장합니다. 사이트맵: <a href="<?php echo h(url('sitemap.xml')); ?>" target="_blank">sitemap.xml</a> · <a href="<?php echo h(url('robots.txt')); ?>" target="_blank">robots.txt</a></p>
    <div><button class="b pri">저장</button></div></form></div>
<div class="card"><h2>게임장 <small class="hint">arcade.php · 순위표와 완주 포인트</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="arcade">
    <div class="row">
      <label class="check"><input type="checkbox" name="arcade_on" <?php echo setting('arcade_on', '1') === '1' ? 'checked' : ''; ?>> 게임장 열기</label>
      <label>완주 포인트<input type="number" name="game_pts" min="0" max="10000" value="<?php echo (int)setting('game_pts', '10'); ?>"></label>
      <label>하루에 포인트를 받는 횟수<input type="number" name="game_pts_daily" min="0" max="100" value="<?php echo (int)setting('game_pts_daily', '3'); ?>"></label>
    </div>
    <button class="b pri">저장</button>
  </form>
</div>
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
<div class="card"><h2>산책길의 가상 보호자 <small class="hint">코스마다 강아지와 함께 걷는 사람들</small></h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="npc">
    <label>사람 수 <small>0 = 끔 · 최대 60 · 다른 보호자처럼 반투명 실루엣으로 코스 곳곳을 걷습니다</small><input type="number" name="npc_count" min="0" max="60" value="<?php echo h($S['npc_count']); ?>"></label>
    <div><button class="b pri">저장</button></div></form></div>
<div class="card"><h2>서버 점검</h2>
  <ul class="check-list"><?php foreach ($env as $c): ?><li><span><?php echo h($c[0]); ?></span><span><?php echo badge($c[1] ? '확인' : '점검', $c[1] ? 'ok' : 'no'); ?></span><span><?php echo h($c[2]); ?></span></li><?php endforeach; ?></ul>
  <h3>관리자 비밀번호 바꾸기 <small class="hint">(<?php echo h($me['username']); ?>)</small></h3>
  <form method="post" class="inline" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="password">
    <label>현재 비밀번호<input type="password" name="cur_password" autocomplete="current-password" required></label><label>새 비밀번호 <small>8자 이상</small><input type="password" name="new_password" autocomplete="new-password" required></label><button class="b pri">바꾸기</button></form></div>
</div>
<div class="grid g2">
<div class="card"><h2>메일 발송 <small class="hint">아이디·비밀번호 찾기 메일을 보내는 SMTP 계정</small></h2>
  <form method="post" class="f" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="act" value="mail">
    <div class="row"><?php $in('smtp_host', 'SMTP 서버', '비우면 찾기 기능을 쓰지 않음', 100); ?>
      <label>포트<input type="number" name="smtp_port" min="1" max="65535" value="<?php echo h($S['smtp_port']); ?>"></label>
      <label>보안<select name="smtp_secure"><?php foreach (array('ssl' => 'SSL (보통 465)', 'tls' => 'STARTTLS (보통 587)', 'none' => '없음') as $k => $v): ?><option value="<?php echo $k; ?>" <?php echo $S['smtp_secure'] === $k ? 'selected' : ''; ?>><?php echo $v; ?></option><?php endforeach; ?></select></label></div>
    <div class="row"><?php $in('smtp_user', '계정', '메일 서비스의 아이디 또는 메일 주소', 120); ?>
      <label>비밀번호 <small><?php echo $S['smtp_pass'] !== '' ? '저장됨 (' . strlen($S['smtp_pass']) . '자) · 바꿀 때만 입력' : '입력 필요'; ?></small><input type="password" name="smtp_pass" autocomplete="new-password"></label></div>
    <div class="row"><?php $in('mail_from', '보내는 주소', '계정의 메일 주소와 같게', 120); $in('mail_from_name', '보내는 이름', '비우면 앱 이름', 40); ?></div>
    <?php $in('site_url', '사이트 주소', '메일 속 링크에 씁니다. 비우면 지금 접속한 주소로 저장', 120); ?>
    <div><button class="b pri">저장</button></div></form></div>
<div class="card"><h2>시험 메일 <small class="hint">저장한 설정으로 한 통 보내 봅니다</small></h2>
  <form method="post" class="inline"><?php echo csrf_field(); ?><input type="hidden" name="act" value="mailtest">
    <label>받는 주소<input type="email" name="to" maxlength="120" value="<?php echo h($me['email']); ?>" required></label><button class="b pri">시험 보내기</button></form>
  <ul class="check-list">
    <li><span>네이버 메일</span><span></span><span>smtp.naver.com · 465 · SSL. 네이버 메일 환경설정에서 POP3/SMTP 사용을 켜야 합니다</span></li>
    <li><span>구글(Gmail)</span><span></span><span>smtp.gmail.com · 465 · SSL. 계정 비밀번호 대신 앱 비밀번호를 넣습니다</span></li>
    <li><span>찾기 화면</span><span><?php echo badge($S['smtp_host'] !== '' && filter_var($S['mail_from'], FILTER_VALIDATE_EMAIL) ? '사용 중' : '꺼짐', $S['smtp_host'] !== '' && filter_var($S['mail_from'], FILTER_VALIDATE_EMAIL) ? 'ok' : 'no'); ?></span><span>SMTP 서버와 보내는 주소를 저장하면 로그인 화면의 아이디·비밀번호 찾기가 동작합니다</span></li>
  </ul></div>
</div>
<?php admin_foot();
