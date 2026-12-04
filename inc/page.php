<?php
/** 도그워크(DogWalk) - 회원 화면 공통 머리말·꼬리말 */
require_once __DIR__ . '/bootstrap.php';

function page_head($title, $page = '')
{
    $u = device_user();
    if ($page !== '') { track_visit($page); }
    maybe_cron();
    ?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($title); ?> · <?php echo h(setting('site_title')); ?></title>
<?php $seoPub = array('story' => array('story.php', '강아지와 산책하며 있었던 일을 쪽지로 붙이는 ' . setting('site_title') . '의 산책이야기 칠판. 다른 보호자들의 산책 이야기를 읽어 보세요.'),
    'arcade' => array('arcade.php', '강아지 산책 게임 도그워크의 게임장. 내 캐릭터와 강아지가 카트를 타고 한강 공원 서킷을 달리는 멍멍 카트를 웹브라우저에서 바로 즐겨 보세요.'),
    'goods' => array('goods.php', '우리 강아지 사진으로 만드는 맞춤 티셔츠·맨투맨·후드티·에코백. 디자이너와 시안을 주고받으며 원하는 스타일로 만들어 집까지 보내 드려요.'));
$pub = isset($seoPub[$page]) && !get('id');
echo seo_head($title . ' · ' . setting('site_title'), $pub ? $seoPub[$page][1] : '', $pub ? $seoPub[$page][0] : '', $pub); ?>
<link rel="icon" href="<?php echo h(asset('assets/img/icon-192.png')); ?>">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/site.css')); ?>">
<?php if (setting('pwa_enabled') === '1'): ?><link rel="manifest" href="<?php echo h(url('manifest.php')); ?>"><meta name="theme-color" content="<?php echo h(setting('pwa_theme')); ?>"><?php endif; ?>
</head>
<body class="site">
<header class="nav-pill">
  <a class="logo" href="<?php echo h(url('index.php')); ?>"><img src="<?php echo h(asset('assets/img/logo_row.png')); ?>" alt="DogWalk"></a>
  <nav class="nav-links">
    <span id="langSlot"></span>
    <button type="button" id="btnInstallNav" class="linkbtn hidden">앱 설치</button>
    <button type="button" id="btnPushNav" class="linkbtn hidden js-push">알림 켜기</button>
    <a href="<?php echo h(url('index.php')); ?>">산책하기</a>
    <?php if ($u): ?>
      <a href="<?php echo h(url('walk.php')); ?>">밖으로 산책</a>
      <a href="<?php echo h(url('photos.php')); ?>">사진첩</a>
      <?php if (setting('story_on', '1') === '1'): ?><a href="<?php echo h(url('story.php')); ?>"><?php echo h(setting('story_name', '산책이야기')); ?></a><?php endif; ?>
      <?php if (setting('goods_on', '1') === '1'): ?><a href="<?php echo h(url('goods.php')); ?>"><?php echo h(setting('goods_name', '맞춤 굿즈')); ?></a><?php endif; ?>
      <?php if (setting('arcade_on', '1') === '1'): ?><a href="<?php echo h(url('arcade.php')); ?>">게임장</a><?php endif; ?>
      <a href="<?php echo h(url('mypage.php')); ?>"><?php echo h($u['nickname']); ?> · <b><?php echo nf($u['points']); ?>P</b></a>
      <?php if ($u['role'] === 'admin'): ?><a href="<?php echo h(url('admin/')); ?>">관리자</a>
      <form method="post" action="<?php echo h(url('logout.php')); ?>" class="inline"><?php echo csrf_field(); ?><button type="submit" class="linkbtn">관리자 나가기</button></form><?php endif; ?>
    <?php endif; ?>
  </nav>
</header>
<main class="wrap">
<?php if (get('pay') !== ''): ?><p class="flash"><?php echo h(mb_substr(get('pay'), 0, 60)); ?></p><?php endif; ?>
<?php foreach (flash_take() as $f): ?><p class="flash <?php echo h($f[1]); ?>"><?php echo h($f[0]); ?></p><?php endforeach;
}

function company_block()
{
    $name = setting('company_name');
    if ($name === '') { return ''; }
    $parts = array();
    foreach (array('company_ceo' => '대표', 'company_bizno' => '사업자등록번호', 'company_sales_no' => '통신판매업', 'company_addr' => '주소', 'company_tel' => '전화', 'company_email' => '이메일') as $k => $label) {
        if (setting($k) !== '') { $parts[] = $label . ': ' . h(setting($k)); }
    }
    return '<div class="company"><b>' . h($name) . '</b><span>' . implode(' · ', $parts) . '</span></div>';
}

function page_foot()
{
    ?>
</main>
<footer class="site-foot">
  <?php echo company_block(); ?>
  <span><?php echo h(setting('site_title')); ?> · 3D 강아지 산책</span>
</footer>
<div id="dwLayer" class="dw-layer hidden"><div class="dw-box"><p id="dwLayerMsg"></p><div class="dw-btns"><button type="button" class="btn btn-secondary" id="dwNo">취소</button><button type="button" class="btn btn-primary" id="dwYes">확인</button></div></div></div>
<?php echo app_script(); ?>
</body>
</html>
<?php
}

/** 번역·앱 설치·푸시·음악에 쓰는 공통 스크립트 설정 */
function app_script($withMusic = false)
{
    $u = current_user();
    $cfg = array(
        'base' => base_path(), 'csrf' => csrf_token(), 'login' => (bool)$u,
        'translate' => setting('translate_enabled') === '1' ? rows('SELECT code, label FROM dw_languages WHERE visible = 1 ORDER BY sort, code') : array(),
        'pwa' => setting('pwa_enabled') === '1',
        'push' => setting('push_enabled') === '1' && setting('vapid_public') !== '' ? setting('vapid_public') : '',
        'music' => array(), 'volume' => (int)setting('music_volume', 40),
    );
    if ($withMusic && setting('music_enabled') === '1') {
        foreach (rows('SELECT title, artist, file_path FROM dw_music WHERE is_active = 1 ORDER BY sort, id') as $m) {
            if (model_file_ok($m['file_path'])) { $cfg['music'][] = array('title' => $m['title'], 'artist' => $m['artist'], 'src' => url($m['file_path'])); }
        }
    }
    return '<script>window.DW_APP = ' . json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';</script>'
        . '<script src="' . h(asset('assets/js/app.js')) . '" defer></script>';
}
