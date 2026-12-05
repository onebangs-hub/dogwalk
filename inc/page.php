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
    'news' => array('news.php', '도그워크 애견신문: 매일 한 호씩 모아 보는 반려견·강아지 뉴스. 건강·의료, 정책·생활, 산책·여행 소식을 신문처럼 읽어 보세요.'),
    'mroom' => array('mroom.php', '강아지가 좋아하는 음악을 골라 들려주는 도그워크 강아지 음악방. 혼자 있을 때·잠잘 때·클래식·신나는 산책 음악을 3D 방에서 함께 들어요.'),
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
      <?php echo feature_menu($u); ?>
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

/**
 * 머리글의 [강아지와 함께하기 ▾] 큰 메뉴: 누르면 아래로 펼쳐지며 기능들이 나온다 (밖으로 산책 · 사진첩 · 산책이야기 · 음악방 · 게임장 · 상점 · 맞춤 굿즈 · 쇼핑몰 · 애견카페 · 동물병원)
 *   $cls: 단추에 붙일 class (메인 화면은 'navlink')
 */
function feature_menu_items()
{
    $ic = function ($d) { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>'; };
    $it = array();
    $it[] = array('walk.php', '밖으로 산책', '밖에서 걸은 길 · 거리 · 칼로리', $ic('<path d="M12 21s6.2-5.4 6.2-10.4a6.2 6.2 0 0 0-12.4 0C5.8 15.6 12 21 12 21z"/><circle cx="12" cy="10.4" r="2.3"/>'));
    $it[] = array('photos.php', '사진첩', '산책하며 찍은 사진', $ic('<path d="M3 8.5h3.4L8 6h8l1.6 2.5H21v10H3z"/><circle cx="12" cy="13" r="3.4"/>'));
    if (setting('story_on', '1') === '1') { $it[] = array('story.php', setting('story_name', '산책이야기'), '칠판에 붙이는 산책 쪽지', $ic('<path d="M5 4h14v10l-5 6H5z"/><path d="M19 14h-5v6"/><path d="M8.5 9h7M8.5 12.5h4"/>')); }
    if (setting('mroom_on', '1') === '1') { $it[] = array('mroom.php', setting('mroom_name', '강아지 음악방'), '강아지가 좋아하는 음악 듣기', $ic('<path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>')); }
    if (setting('news_on', '1') === '1') { $it[] = array('news.php', setting('news_name', '애견신문'), '하루 한 호, 반려견 뉴스', $ic('<path d="M4 5h13v14H6a2 2 0 0 1-2-2z"/><path d="M17 9h3v8a2 2 0 0 1-2 2"/><path d="M7 9h7M7 12.5h7M7 16h4"/>')); }
    if (setting('arcade_on', '1') === '1') { $it[] = array('arcade.php', '게임장', '멍멍 카트 · 순위표', $ic('<path d="M3 15h18l-2-5h-6l-2-3H7l-1 3H5z"/><circle cx="7" cy="17" r="2.2"/><circle cx="17" cy="17" r="2.2"/>')); }
    // 산책 화면 안에서 여는 것: index.php?open=... 로 들어가면 산책을 시작하고 바로 연다
    if (setting('shop_on', '1') === '1') { $it[] = array('index.php?open=shop', setting('shop_name', '멍멍 애견상점'), '포인트로 옷 · 모자 · 간식', $ic('<path d="M8.2 4 3.4 6.9l2.1 3.6 2.2-1.3V20h8.6V9.2l2.2 1.3 2.1-3.6L15.8 4a3.9 3.9 0 0 1-7.6 0z"/>')); }
    if (setting('goods_on', '1') === '1') { $it[] = array('goods.php', setting('goods_name', '맞춤 굿즈'), '내 강아지 사진으로 옷 · 가방', $ic('<path d="M8 3.5 3.5 6.5l2 4 2-1V20h9V9.5l2 1 2-4L16 3.5c-.6 1.6-2.1 2.6-4 2.6s-3.4-1-4-2.6z"/>')); }
    if (setting('shop_on', '1') === '1') { $it[] = array('index.php?open=mall', setting('mall_name', '쇼핑몰'), '실제 상품 구경하기', $ic('<path d="M4 8.5h16l-1.3 11H5.3z"/><path d="M8.6 8.5V6.4a3.4 3.4 0 0 1 6.8 0v2.1"/>')); }
    if (setting('cafe_on', '1') === '1') { $it[] = array('index.php?open=cafe', setting('cafe_name', '멍멍 애견카페'), '목줄 풀고 뛰어놀기 · 대화', $ic('<path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M16 10.5h1.6a2.4 2.4 0 0 1 0 4.8H15.6"/><path d="M8 3.5c-.8 1 .8 2 0 3M12 3.5c-.8 1 .8 2 0 3"/>')); }
    if (setting('vet_on', '1') === '1') { $it[] = array('index.php?open=vet', setting('vet_name', '멍멍 동물병원'), 'AI 수의사 상담', $ic('<rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M12 8v8M8 12h8"/>')); }
    return $it;
}
function feature_menu($u, $cls = 'linkbtn')
{
    if (!$u) { return ''; }
    $cur = basename(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
    $h = '<div class="fmenu" id="fmenu"><button type="button" class="fmenu-btn ' . h($cls) . '" aria-expanded="false" aria-controls="fmenuPanel"><i class="fmenu-paw" aria-hidden="true"><svg viewBox="0 0 24 24"><ellipse cx="12" cy="16" rx="5" ry="4.2"/><circle cx="6" cy="10" r="2.2"/><circle cx="10" cy="6.5" r="2.2"/><circle cx="14" cy="6.5" r="2.2"/><circle cx="18" cy="10" r="2.2"/></svg></i>강아지와 함께하기<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M5 8l5 5 5-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>'
        . '<div class="fmenu-panel" id="fmenuPanel"><div class="fmenu-grid">';
    foreach (feature_menu_items() as $i => $it) {
        $op = preg_match('/[?&]open=(\w+)/', $it[0], $mm) ? $mm[1] : '';
        $h .= '<a href="' . h(url($it[0])) . '"' . ($op !== '' ? ' data-open="' . $op . '"' : '') . ' class="' . ($cur === $it[0] ? 'on' : '') . '" style="--d:' . ($i * 35) . 'ms"><i>' . $it[3] . '</i><span><b>' . h($it[1]) . '</b><small>' . h($it[2]) . '</small></span></a>';
    }
    $h .= '</div></div></div>';
    static $once = false;
    if (!$once) {
        $once = true;
        $h .= '<style>
.fmenu { position: relative; display: inline-flex; }
.fmenu-btn { display: inline-flex; align-items: center; gap: 4px; cursor: pointer; font: inherit; color: inherit; }
.fmenu-btn svg { width: 16px; height: 16px; transition: transform .25s ease; }
/* 눈에 띄는 주황 단추 (발바닥 + 은은한 빛 번짐) */
.fmenu .fmenu-btn { position: relative; padding: 8px 15px 8px 11px !important; border-radius: 999px !important; border: 0 !important; color: #fff !important; font-weight: 800 !important; letter-spacing: -.02em;
  background: linear-gradient(135deg, #ffb21e, #ff7a1a) !important; box-shadow: 0 4px 14px rgba(255, 122, 26, .38), inset 0 -2px 0 rgba(0, 0, 0, .08); text-decoration: none !important; transition: transform .15s ease, box-shadow .15s ease; }
.fmenu .fmenu-btn:hover { transform: translateY(-1px); box-shadow: 0 7px 18px rgba(255, 122, 26, .48), inset 0 -2px 0 rgba(0, 0, 0, .08); }
.fmenu .fmenu-btn::after { content: ""; position: absolute; inset: 0; border-radius: inherit; box-shadow: 0 0 0 0 rgba(255, 140, 30, .55); animation: fmenuGlow 2.6s ease-out infinite; pointer-events: none; }
.fmenu.open .fmenu-btn::after { animation: none; }
.fmenu-paw { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: rgba(255, 255, 255, .25); }
.fmenu-paw svg { width: 15px !important; height: 15px !important; fill: #fff; transform: none !important; }
.fmenu .fmenu-btn > svg { stroke: #fff; }
@keyframes fmenuGlow { 0% { box-shadow: 0 0 0 0 rgba(255, 140, 30, .55); } 70%, 100% { box-shadow: 0 0 0 10px rgba(255, 140, 30, 0); } }
@media (prefers-reduced-motion: reduce) { .fmenu .fmenu-btn::after { animation: none; } }
.fmenu.open .fmenu-btn svg { transform: rotate(180deg); }
.fmenu-panel { position: absolute; top: calc(100% + 14px); right: -12px; width: 560px; max-width: calc(100vw - 24px); z-index: 60;
  background: #fffdf8; border: 1px solid rgba(62,40,23,.14); border-radius: 22px; box-shadow: 0 18px 44px rgba(62,40,23,.18);
  padding: 10px; transform-origin: top right; opacity: 0; visibility: hidden; transform: translateY(-10px) scaleY(.96);
  clip-path: inset(0 0 100% 0 round 22px); transition: opacity .2s ease, transform .3s cubic-bezier(.2,.8,.2,1), clip-path .35s cubic-bezier(.2,.8,.2,1), visibility 0s linear .35s; }
.fmenu.open .fmenu-panel { opacity: 1; visibility: visible; transform: none; clip-path: inset(0 0 0 0 round 22px); transition: opacity .2s ease, transform .3s cubic-bezier(.2,.8,.2,1), clip-path .35s cubic-bezier(.2,.8,.2,1), visibility 0s; }
.fmenu-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; }
.fmenu-grid a { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border-radius: 16px; text-decoration: none !important; color: #3e2817;
  opacity: 0; transform: translateY(-6px); transition: background .15s, opacity .25s ease var(--d), transform .3s ease var(--d); }
.fmenu.open .fmenu-grid a { opacity: 1; transform: none; }
.fmenu-grid a:hover, .fmenu-grid a.on { background: #fbefd9; }
.fmenu-grid i { flex: none; width: 40px; height: 40px; border-radius: 13px; display: grid; place-items: center; background: #ffe3ae; color: #3e2817; }
.fmenu-grid i svg { width: 21px; height: 21px; }
.fmenu-grid span { display: grid; gap: 1px; min-width: 0; text-align: left; }
.fmenu-grid b { font-size: 15px; font-weight: 700; letter-spacing: -.02em; white-space: nowrap; }
.fmenu-grid small { font-size: 12px; color: #8a7560; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
@media (max-width: 600px) {
  .fmenu-panel { position: fixed; top: 74px; left: 12px; right: 12px; width: auto; max-width: none; transform-origin: top center; }
  .fmenu-grid { grid-template-columns: 1fr 1fr; gap: 2px; }
  .fmenu-grid a { gap: 8px; padding: 8px 6px; }
  .fmenu-grid i { width: 34px; height: 34px; border-radius: 11px; } .fmenu-grid i svg { width: 18px; height: 18px; }
  .fmenu-grid b { font-size: 14px; } .fmenu-grid small { display: none; }
}
</style><script>
(function () {
  var m = document.getElementById("fmenu"); if (!m) return;
  var b = m.querySelector(".fmenu-btn");
  var p = m.querySelector(".fmenu-panel");
  function set(on) {
    if (on && window.innerWidth <= 600) p.style.top = Math.round(b.getBoundingClientRect().bottom + 10) + "px"; else if (on) p.style.top = "";   /* 좁은 화면: 단추 바로 아래로 */
    m.classList.toggle("open", on); b.setAttribute("aria-expanded", on ? "true" : "false");
  }
  b.addEventListener("click", function (e) { e.stopPropagation(); set(!m.classList.contains("open")); });
  document.addEventListener("click", function (e) { if (!m.contains(e.target)) set(false); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") set(false); });
})();
</script>';
    }
    return $h;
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
