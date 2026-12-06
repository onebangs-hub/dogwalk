<?php
/**
 * 도그워크(DogWalk) - 3D 강아지 산책 (PHP 7.2+ / Three.js / MySQL)
 * 설정은 모두 관리자 화면(/admin)에서 바꾸며 DB(dw_settings, dw_models)에 저장됩니다.
 */
require __DIR__ . '/inc/page.php';
$u = device_user();                                         // 로그인 없이 이 기기의 계정 (아직 없으면 저장 전 기본값으로 보여 주고, 산책·저장할 때 만든다)
track_visit('index');
maybe_cron();

// 모델 주소에도 ?v=(파일 시각)을 붙인다. 파일을 바꾸면 주소가 바뀌어서, 브라우저가 오래 들고 있어도 안전하다
function model_path($path) { return model_file_ok($path) ? asset($path) : ''; }

$title = setting('site_title');
$dogM = pick_model('dog', $u);
$ownM = pick_model('owner', $u);
$js = array(
    'api'           => 'api.php',
    'leash'         => (float)setting('leash'),
    'treatCount'    => (int)setting('treat_count'),
    'dogModel'      => $dogM ? model_path($dogM['file_path']) : '',
    'dogHeight'     => $dogM ? (float)$dogM['height'] : 0.4,
    'dogModelRot'   => $dogM ? (float)$dogM['rot'] : 0,
    'dogWalkRef'    => $dogM ? (float)$dogM['walk_ref'] : 0.5,
    'dogRunRef'     => $dogM ? (float)$dogM['run_ref'] : 2.2,
    'ownerModel'    => $ownM ? model_path($ownM['file_path']) : '',
    'ownerHeight'   => $ownM ? (float)$ownM['height'] : 1.65,
    'ownerModelRot' => $ownM ? (float)$ownM['rot'] : 0,
    'ownerWalkRef'  => $ownM ? (float)$ownM['walk_ref'] : 1.0,
    'ownerRunRef'   => $ownM ? (float)$ownM['run_ref'] : 3.0,
    'walkSpeed'     => (float)setting('walk_speed'),
    'runSpeed'      => (float)setting('run_speed'),
    'defaultTime'   => setting('default_time'),
    'dogModelId'    => $dogM ? (int)$dogM['id'] : 0,
    'dogName'       => $u && $u['dog_name'] ? $u['dog_name'] : '',
    'login'         => (bool)$u,
    'music'         => array(),
    'musicVolume'   => (int)setting('music_volume', 40),
    'stepSound'     => model_file_ok(setting('step_sound')) ? setting('step_sound') : '',
    'ambient'       => model_file_ok(setting('hangang_ambient')) ? asset(setting('hangang_ambient')) : '',     // 한강 코스 배경 소리 (다른 코스는 코스 설정에서)
    // 강아지 소리: 모든 강아지가 같은 낑낑 소리(assets/audio/dog_whine.mp3)를 낸다. 파일이 없으면 강아지별로 올린 소리
    'dogBark'       => is_file(DW_ROOT . '/assets/audio/dog_whine.mp3') ? asset('assets/audio/dog_whine.mp3') : ($dogM && !empty($dogM['bark_path']) && model_file_ok($dogM['bark_path']) ? $dogM['bark_path'] : ''),
    'csrf'          => csrf_token(),
    'points'        => $u ? (int)$u['points'] : 0,            // 왼쪽 위 내 포인트
    'presence'      => $u && setting('presence', '1') === '1',
    'look'          => setting('look', 'real') === 'cartoon' ? 'cartoon' : 'real',
    'outline'       => clampi(setting('outline', '1'), 0, 3),
);
// 산책 화면에서 고르는 배경음악 (기본은 발걸음 소리)
if (setting('music_enabled') === '1') {
    foreach (rows('SELECT title, artist, file_path FROM dw_music WHERE is_active = 1 ORDER BY sort, id') as $mu) {
        if (model_file_ok($mu['file_path'])) { $js['music'][] = array('title' => $mu['title'] . ($mu['artist'] ? ' - ' . $mu['artist'] : ''), 'src' => $mu['file_path']); }
    }
}
// 코스(출발 지점과 방향)와 털 색. 고르는 것은 회원만, 비회원은 기본값으로 테스트 산책
$course = pick_course($u);
$js['world'] = course_world($course);
$js['courseName'] = $course['name'];                     // 산책 사진 아래 띠에 쓴다
$js['ads'] = course_ads($course);                        // 길가 광고판 (관리자 > 광고판)
// 애견상점: 길가 가게에서 강아지 옷·모자·악세서리·간식을 포인트로 사서 입힌다
$js['shop'] = null;
if (setting('shop_on', '1') === '1') {
    $js['shop'] = array('name' => setting('shop_name', '멍멍 애견상점'), 'login' => (bool)$u,
        'points' => $u ? (int)$u['points'] : 0, 'items' => shop_items($u),
        // 상점의 두 번째 구역: 실제 쇼핑몰에 연결한 상품 (입혀 보기는 무료)
        'mall' => array('name' => setting('mall_name', '쇼핑몰'), 'url' => ad_url_ok(setting('mall_url')) ? setting('mall_url') : '', 'note' => setting('mall_note')));
}
// 선물 상자: 산책길 곳곳에 놓인다. 보호자가 다가가면 열리고 포인트(가끔 옷·악세서리)가 나온다 (관리자 > 포인트)
$js['gift'] = setting('gift_on', '1') === '1' && clampi(setting('gift_count', 6), 0, 30) > 0 ? array('count' => clampi(setting('gift_count', 6), 0, 30)) : null;
// AI 동물병원: 길가 병원에 들어가면 의사 선생님 캐릭터와 AI(Claude) 상담. 질문 하나에 포인트를 쓴다
$js['vet'] = null;
if (setting('vet_on', '1') === '1') {
    $js['vet'] = array('name' => setting('vet_name', '멍멍 동물병원'), 'login' => (bool)$u, 'points' => $u ? (int)$u['points'] : 0,
        'cost' => clampi(setting('vet_cost', 10), 0, 100000), 'ready' => setting('vet_key', '') !== '',
        'model' => asset('assets/models/vet/hospital.glb'), 'doctor' => asset('assets/models/vet/doctor.glb'),
        // 상담 읽어 주기: server 면 서버 음성(Google·CLOVA), 아니면 이 기기의 음성. rate 는 %, pitch 는 -5~5
        'tts' => array('on' => setting('vet_tts_on', '1') === '1', 'auto' => setting('vet_tts_auto', '1') === '1', 'server' => tts_server_ready(),
            'rate' => clampi(setting('vet_tts_rate', '100'), 70, 140), 'pitch' => clampi(setting('vet_tts_pitch', '0'), -5, 5), 'voice' => setting('vet_tts_bvoice', '')));
}
// 옷(조끼) 모양: 강아지마다 몸에 맞춘 모양 파일(assets/models/vest/<강아지 모델 파일 이름>.glb)이 있어야 옷을 입힐 수 있다.
// 옷 한 벌(무늬 한 장)을 올리면 이 모양 위에 입혀져서 모든 강아지가 입는다
$vests = array();
foreach (rows("SELECT id, file_path FROM dw_models WHERE kind = 'dog' AND is_active = 1") as $dm) {
    $vf = 'assets/models/vest/' . pathinfo($dm['file_path'], PATHINFO_FILENAME) . '.glb';
    if (model_file_ok($vf)) { $vests[(int)$dm['id']] = asset($vf); }
}
$js['vests'] = (object)$vests;
if ($u && (int)$u['treat_bonus'] > 0) { $js['treatCount'] = min(400, (int)$js['treatCount'] + (int)$u['treat_bonus']); }
$custom = $js['world'] !== null;
$js['startX'] = $custom ? (float)$course['start_x'] : max(-320, min(320, (float)$course['start_x']));
$js['startZ'] = $custom ? (float)$course['start_z'] : max(-8, min(18, (float)$course['start_z']));
$js['startHeading'] = (float)$course['heading'];
// 애견카페: 코스 중간의 카페에 들어가면 목줄을 풀고 놀 수 있다. 카페에 사는 강아지는 등록된 강아지 가운데 몇 마리를 고른다
$js['cafe'] = null;
if (setting('cafe_on', '1') === '1') {
    $cafeDogs = array(); $cafeN = clampi(setting('cafe_dogs', '2'), 0, 3);
    if ($cafeN > 0) {
        $all = rows("SELECT file_path, height, rot, walk_ref, run_ref FROM dw_models WHERE kind = 'dog' AND is_active = 1 ORDER BY sort, id");
        shuffle($all);
        foreach ($all as $m) {
            if (count($cafeDogs) < $cafeN && model_file_ok($m['file_path'])) { $cafeDogs[] = array('src' => $m['file_path'], 'h' => (float)$m['height'], 'rot' => (float)$m['rot'], 'walk' => (float)$m['walk_ref'], 'run' => (float)$m['run_ref']); }
        }
    }
    $js['cafe'] = array('name' => setting('cafe_name', '멍멍 애견카페'), 'chat' => $u && setting('cafe_chat', '1') === '1', 'dogs' => $cafeDogs,
        'model' => asset('assets/models/cafe/cafe.glb'), 'yard' => asset('assets/models/cafe/yard.glb'), 'menu' => array_values(cafe_menu()));
}
$colors = dog_colors();
$js['dogColors'] = array();
foreach ($colors as $c) { $js['dogColors'][] = array('key' => $c[0], 'name' => $c[1], 'hex' => $c[2]); }
// 산책길의 가상 보호자: 코스마다 npc_count 명이 다른 보호자처럼 반투명 실루엣으로 걷는다 (0 = 끔). 강아지 크기는 등록된 강아지 모델에서 고른다
$js['npc'] = null;
if ((int)setting('npc_count', 20) > 0) {
    $npcD = $npcO = array();
    foreach (rows("SELECT height FROM dw_models WHERE kind = 'dog' AND is_active = 1") as $m) { $npcD[] = array('h' => (float)$m['height']); }
    foreach (rows("SELECT * FROM dw_models WHERE kind = 'owner' AND is_active = 1 ORDER BY sort, id") as $m) {   // 보호자 모델: 이름·파일에 '남'·man 이 있으면 남자, 아니면 여자로 본다
        $src = model_path($m['file_path']);
        if ($src === '') { continue; }
        $male = preg_match('/남|man\b|man[._-]|male|boy/i', $m['name'] . ' ' . basename($m['file_path'])) && !preg_match('/여|woman|female|girl/i', $m['name'] . ' ' . basename($m['file_path']));
        $npcO[] = array('src' => $src, 'h' => (float)$m['height'], 'rot' => (float)$m['rot'], 'walk' => (float)$m['walk_ref'], 'run' => (float)$m['run_ref'], 'male' => $male ? 1 : 0);
    }
    $npcN = (int)setting('npc_count', 20);
    $npcN = max(1, min(60, (int)round($npcN * (0.6 + ((int)$course['id'] * 37 + 11) % 9 * 0.1))));   // 배경(코스)마다 0.6 ~ 1.4 배로 사람 수가 다르다
    $js['npc'] = array('count' => $npcN, 'dogs' => $npcD, 'owners' => $npcO, 'seed' => (int)$course['id']);
}
$js['dogColor'] = $u && $u['dog_color'] ? $u['dog_color'] : 'none';
$pick = array('dog' => array(), 'owner' => array());
$courses = array();
if ($u) {
    foreach (rows('SELECT m.*, (SELECT 1 FROM dw_user_models um WHERE um.user_id = ? AND um.model_id = m.id) owned FROM dw_models m WHERE m.is_active = 1 ORDER BY m.sort, m.id', array($u['id'])) as $m) { $pick[$m['kind']][] = $m; }
    $courses = rows('SELECT * FROM dw_courses WHERE is_active = 1 ORDER BY sort, id');
}
foreach (array('seongsu', 'yeongdong', 'hannam', 'apartment', 'namsan') as $k) {
    $js['scene' . ucfirst($k)] = model_path(setting('scene_' . $k));
}
$dogNames = $courseNames = $colorNames = array();        // 시작 화면의 기능 소개에 쓰는 이름들 (비회원에게도 보여 준다)
foreach (rows("SELECT name FROM dw_models WHERE kind = 'dog' AND is_active = 1 ORDER BY sort, id") as $m) { $dogNames[] = $m['name']; }
foreach (rows('SELECT name FROM dw_courses WHERE is_active = 1 ORDER BY sort, id') as $c) { $courseNames[] = $c['name']; }
foreach ($colors as $c) { $colorNames[] = $c[1]; }
$needLogin = false;                                          // 로그인 없이 기기마다 계정을 쓴다
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<title><?php echo h(setting('seo_title', $title . ' - 3D 강아지 산책')); ?></title>
<?php echo seo_head(setting('seo_title', $title), setting('seo_desc'), ''); ?>
<script type="application/ld+json"><?php
$base = rtrim(setting('seo_url', ''), '/'); if ($base === '') { $base = rtrim(full_url(''), '/'); }
echo json_encode(array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebSite', '@id' => $base . '/#website', 'url' => $base . '/', 'name' => setting('site_title'), 'alternateName' => array('도그워크', 'DogWalk', '강아지 산책 게임'), 'inLanguage' => 'ko-KR'),
    array('@type' => 'VideoGame', 'name' => setting('site_title') . ' - 3D 강아지 산책 게임', 'url' => $base . '/', 'description' => setting('seo_desc'), 'image' => $base . '/assets/img/og.jpg',
        'genre' => array('시뮬레이션', '캐주얼'), 'gamePlatform' => 'Web browser', 'applicationCategory' => 'GameApplication', 'operatingSystem' => 'Any', 'inLanguage' => 'ko-KR',
        'offers' => array('@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'KRW')),
)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?></script>
<?php if (setting('pwa_enabled') === '1'): ?><link rel="manifest" href="manifest.php"><meta name="theme-color" content="<?php echo h(setting('pwa_theme')); ?>"><?php endif; ?>
<link rel="icon" href="assets/img/icon-192.png">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/style.css')); ?>">
<?php
// 미리 받기: 화면 스크립트를 읽고 해석하는 동안 강아지·보호자 모델과 이 코스의 배경 모델을 함께 내려받기 시작한다 (코스를 바꿀 때 기다리는 시간이 준다)
$pre = array();
foreach (array($js['dogModel'], $js['ownerModel']) as $m) { if ($m !== '') { $pre[$m] = 1; } }
if ($js['world']) { foreach ($js['world']['objects'] as $o) { $pre[$o['url']] = 1; } }
foreach (array_slice(array_keys($pre), 0, 12) as $m): ?><link rel="preload" href="<?php echo h($m); ?>" as="fetch" crossorigin="anonymous">
<?php endforeach; ?>
<link rel="modulepreload" href="./assets/vendor/three/three.module.min.js">
<script type="importmap">
{
  "imports": {
    "three": "./assets/vendor/three/three.module.min.js",
    "three/addons/": "./assets/vendor/three/addons/",
    "dogvest": "<?php echo h(asset('assets/js/dogvest.js')); ?>"
  }
}
</script>
</head>
<body>

<canvas id="scene"></canvas>

<!-- 산책 중 화면 -->
<div id="hud" class="hidden">
  <!-- 왼쪽 위: 산책 기록 (간식, 시간, 거리, 걸음)과 내 포인트 -->
  <div class="hud-stats">
    <div class="hstat hstat-coin" title="간식"><i class="ico"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M8.6 8.6 15.4 15.4" fill="none" stroke="currentColor" stroke-width="4.2" stroke-linecap="round"/><circle cx="6" cy="9" r="2.6"/><circle cx="9" cy="6" r="2.6"/><circle cx="15" cy="18" r="2.6"/><circle cx="18" cy="15" r="2.6"/></svg></i><span>간식</span><b id="hudTreats">0</b></div>
    <div class="hstat" title="시간"><i class="ico"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.6"/><path d="M12 7.4V12l3.1 2.1"/></svg></i><span>시간</span><b id="hudTime">00:00</b></div>
    <div class="hstat" title="거리"><i class="ico"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s6.6-5.7 6.6-10.6a6.6 6.6 0 0 0-13.2 0C5.4 15.3 12 21 12 21z"/><circle cx="12" cy="10.4" r="2.2"/></svg></i><span>거리</span><b id="hudDist">0 m</b></div>
    <div class="hstat opt" title="걸음"><i class="ico"><svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><circle cx="6.6" cy="10.4" r="2"/><circle cx="10.2" cy="6.6" r="2"/><circle cx="14.6" cy="6.6" r="2"/><circle cx="18" cy="10.4" r="2"/><path d="M12.3 11.6c-2.7 0-4.8 2.5-4.8 4.6 0 1.5 1.2 2.4 2.7 2.4.9 0 1.3-.4 2.1-.4s1.2.4 2.1.4c1.5 0 2.7-.9 2.7-2.4 0-2.1-2.1-4.6-4.8-4.6z"/></svg></i><span>걸음</span><b id="hudSteps">0</b></div>
    <div class="hstat hstat-pts" title="내 포인트"><i class="ico">P</i><span>포인트</span><b id="hudPts"><?php echo nf($u ? (int)$u['points'] : 0); ?></b></div>
  </div>

  <!-- 가운데 위: 지금 걷는 곳 -->
  <div class="hud-banner" id="hudNext">한강 산책</div>

  <!-- 오른쪽 위: 메뉴 -->
  <div class="hud-btns">
    <button type="button" id="btnEnd" class="hbtn hbtn-go"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 21V4"/><path d="M6 5h11.5l-2.5 3.6 2.5 3.6H6"/></svg><span class="lb">산책 끝내기</span><span class="lb2">한 번 더 누르면 끝나요</span></button>
    <button type="button" id="btnShot" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5h3.4L8 6h8l1.6 2.5H21v10H3z"/><circle cx="12" cy="13" r="3.4"/></svg>사진</button>
    <button type="button" id="btnMore" class="hbtn hud-morebtn" aria-expanded="false" aria-controls="hudMore"><i class="hud-point" aria-hidden="true">👉</i><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span>강아지와 함께하기</span></button>
    <!-- [강아지와 함께하기] 를 누르면 펼쳐지는 칸 (화면을 세로로 길게 차지하지 않게 묶었다) -->
    <div class="hud-more" id="hudMore">
<?php if ($u && setting('story_on', '1') === '1'): ?>
      <button type="button" id="btnStory" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h14v10l-5 6H5z"/><path d="M19 14h-5v6"/><path d="M8.5 9h7M8.5 12.5h4"/></svg><?php echo h(setting('story_name', '산책이야기')); ?></button>
<?php endif; ?>
<?php if (setting('mroom_on', '1') === '1'): ?>
      <button type="button" id="btnMroom" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 18V5l11-2v13"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/></svg><?php echo h(setting('mroom_name', '강아지 음악방')); ?></button>
<?php endif; ?>
<?php if ($u && setting('news_on', '1') === '1'): ?>
      <button type="button" id="btnNews" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h13v14H6a2 2 0 0 1-2-2z"/><path d="M17 9h3v8a2 2 0 0 1-2 2"/><path d="M7.5 9h6M7.5 12.5h6M7.5 16h4"/></svg><?php echo h(setting('news_name', '애견신문')); ?></button>
<?php endif; ?>
<?php if (setting('arcade_on', '1') === '1'): ?>
      <button type="button" id="btnArcade" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 15h18l-2-5h-6l-2-3H7l-1 3H5z"/><circle cx="7" cy="17" r="2.2"/><circle cx="17" cy="17" r="2.2"/></svg>게임장</button>
<?php endif; ?>
<?php if ($js["shop"] !== null): ?>
      <button type="button" id="btnShopGo" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8.2 4 3.4 6.9l2.1 3.6 2.2-1.3V20h8.6V9.2l2.2 1.3 2.1-3.6L15.8 4a3.9 3.9 0 0 1-7.6 0z"/></svg>상점</button>
<?php endif; ?>
<?php if (setting('goods_on', '1') === '1'): ?>
      <button type="button" id="btnGoods" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3.5 3.5 6.5l2 4 2-1V20h9V9.5l2 1 2-4L16 3.5c-.6 1.6-2.1 2.6-4 2.6s-3.4-1-4-2.6z"/><path d="M10 13.5c.6-.9 1.4-.9 2 0 .6-.9 1.4-.9 2 0 0 1.3-2 2.4-2 2.4s-2-1.1-2-2.4z"/></svg><?php echo h(setting('goods_name', '맞춤 굿즈')); ?></button>
<?php endif; ?>
<?php if ($js["shop"] !== null): ?>
      <button type="button" id="btnMallGo" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8.5h16l-1.3 11H5.3z"/><path d="M8.6 8.5V6.4a3.4 3.4 0 0 1 6.8 0v2.1"/></svg>쇼핑몰</button>
<?php endif; ?>
<?php if ($js['cafe'] !== null): ?>
      <button type="button" id="btnCafeIn" class="hbtn hud-go"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5z"/><path d="M16 10.5h1.6a2.4 2.4 0 0 1 0 4.8H15.6"/><path d="M8 3.5c-.8 1 .8 2 0 3M12 3.5c-.8 1 .8 2 0 3"/></svg>애견카페</button>
<?php endif; ?>
<?php if ($js['vet'] !== null): ?>
      <button type="button" id="btnVetIn" class="hbtn hud-go"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M12 8v8M8 12h8"/></svg>동물병원</button>
<?php endif; ?>
      <button type="button" id="btnHelp" class="hbtn"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3.8 5.6c2.8-1 5.4-.9 8.2.8 2.8-1.7 5.4-1.8 8.2-.8v12.6c-2.8-1-5.4-.9-8.2.8-2.8-1.7-5.4-1.8-8.2-.8z"/><path d="M12 6.4v12.6"/></svg>도움말</button>
    </div>
    <button type="button" id="btnMap" class="hbtn hud-mapbtn" aria-pressed="false">지도</button>
  </div>

  <script>
  (function () {                                               /* [메뉴] 펼치기 · 접기: 안의 단추를 누르거나 바깥을 누르면 접힌다 */
    var hud = document.getElementById('hud'), b = document.getElementById('btnMore'), m = document.getElementById('hudMore');
    if (!b || !m) return;
    function set(on) { hud.classList.toggle('more-on', on); b.setAttribute('aria-expanded', on ? 'true' : 'false'); }
    b.addEventListener('click', function (e) { e.stopPropagation(); set(!hud.classList.contains('more-on')); b.blur(); });
    m.addEventListener('click', function (e) { if (e.target.closest('button')) setTimeout(function () { set(false); }, 0); });
    document.addEventListener('pointerdown', function (e) { if (hud.classList.contains('more-on') && !m.contains(e.target) && !b.contains(e.target)) set(false); });
  })();
  </script>
  <!-- 산책하면서 듣기: 음악방에서 고른 곡을 작은 TV 로 튼다 (유튜브 규칙: 플레이어는 늘 보이게, 닫으면 멈춤) -->
  <div id="walkMusic" class="wm hidden" aria-label="산책 음악">
    <div class="wm-scr"><div id="wmPlayer"></div></div>
    <div class="wm-bar">
      <button type="button" id="wmPrev" aria-label="이전 곡">&#9664;&#9664;</button>
      <b id="wmTitle"></b>
      <button type="button" id="wmNext" aria-label="다음 곡">&#9654;&#9654;</button>
      <button type="button" id="wmClose" aria-label="음악 끄기">&#10005;</button>
    </div>
  </div>

  <!-- 왼쪽: 자동 걷기 -->
  <button type="button" id="btnAuto" class="hbtn hud-auto" data-key="Q">자동 걷기</button>

  <!-- 강아지: 이름표 아래 상태와 행복·체력 -->
  <div class="hud-dog">
    <span class="htag" id="hudName">강아지</span>
    <div class="dcard">
      <div class="dog-status" id="hudStatus">기다리는 중</div>
      <div class="gauges">
        <div class="gauge"><label>행복</label><div class="bar"><i id="barHappy"></i></div></div>
        <div class="gauge"><label>체력</label><div class="bar energy"><i id="barEnergy"></i></div></div>
        <div class="gauge"><label>수분</label><div class="bar water"><i id="barWater"></i></div></div>
      </div>
    </div>
  </div>

  <!-- 주변 지도 -->
  <div class="hud-map" id="hudMap"><div class="mring"><canvas id="minimap" width="156" height="156"></canvas></div><span class="htag">지도</span></div>

  <!-- 애견카페 문 앞에 서면 나오는 큰 버튼 (들어가기 / 나가기) -->
  <button type="button" id="btnCafeGo" class="hbtn hbtn-go hidden" data-key="E">애견카페 들어가기</button>

  <!-- 애견카페 안에서만: 나가기, 보호자 대화 -->
  <div id="cafeBox" class="hidden">
    <div class="cafe-row">
      <button type="button" id="btnCafeOut" class="hbtn">카페 나가기</button>
      <button type="button" id="btnOrder" class="hbtn hidden" aria-expanded="false" aria-controls="cafeMenu">주문</button>
      <button type="button" id="chatToggle" class="hbtn" aria-expanded="true">대화<b id="chatBadge" class="hidden">0</b></button>
    </div>
    <div class="cafe-menu hidden" id="cafeMenu"></div>
    <div class="chat-box" id="chatBox">
      <div class="chat-head"><b id="cafeTitle">애견카페</b><span id="cafeCount"></span></div>
      <div class="chat-log" id="chatLog" aria-live="polite"></div>
      <form id="chatForm" autocomplete="off"><input type="text" id="chatInput" maxlength="80" placeholder="같은 탁자의 보호자와 이야기해 보세요" enterkeyhint="send" aria-label="대화 입력"><button type="submit" class="hbtn hbtn-go">보내기</button></form>
      <p class="chat-note hidden" id="chatNote"></p>
    </div>
  </div>


  <!-- 아래쪽 조작부: 마우스나 손가락으로 가운데 원을 끌어 이동, 양옆은 기능 버튼 -->
  <!-- 개인기 -->
  <!-- 지금 할 수 있는 행동(쓰다듬기, 치우기 등)도 같은 줄 맨 앞에 나온다 -->
  <div id="tricks" aria-label="행동과 개인기">
    <button type="button" id="hint" class="hidden"></button>
    <button type="button" data-trick="sit"><kbd>1</kbd>앉아</button>
    <button type="button" data-trick="paw"><kbd>2</kbd>손</button>
    <button type="button" data-trick="jump"><kbd>3</kbd>점프</button>
    <button type="button" data-trick="spin"><kbd>4</kbd>돌아</button>
    <button type="button" data-act="water"><kbd>5</kbd>물 주기</button>
  </div>
  <div id="dock">
    <div class="dock-side">
      <button type="button" id="btnAutoPad" data-key="Q">자동<br>걷기</button>
      <button type="button" id="btnRun" data-key="Shift">달리기</button>
    </div>
    <div id="joy" aria-label="이동 조이스틱">
      <svg viewBox="0 0 140 140" aria-hidden="true">
        <circle cx="70" cy="70" r="50" class="ring"/>
        <path d="M70 12 l6 9 h-12z M70 128 l6 -9 h-12z M12 70 l9 -6 v12z M128 70 l-9 -6 v12z" class="arrow"/>
      </svg>
      <div id="joyKnob"></div>
    </div>
    <div class="dock-side">
      <button type="button" id="btnBall" data-key="Space">공<br>던지기</button>
      <button type="button" id="btnAct" data-key="E">행동</button>
    </div>
  </div>
</div>
</div>

<div id="shotLayer" class="shot-layer hidden">
  <div class="shot-box">
    <img id="shotImg" alt="산책 사진">
    <p class="shot-state" id="shotState"></p>
    <div class="shot-btns">
      <a id="shotSave" class="btn btn-primary" download="dogwalk.png" href="#">기기에 저장</a>
      <a id="shotAlbum" class="btn hidden" href="<?php echo h(url('photos.php')); ?>">사진첩 보기</a>
      <button type="button" id="shotClose" class="btn">닫기</button>
    </div>
    <p class="shot-note">휴대폰에서는 사진을 길게 눌러 저장할 수도 있어요.</p>
  </div>
</div>
<!-- 상점(가상 옷·모자, 포인트) 과 쇼핑몰(실제 상품): 위쪽 [상점] [쇼핑몰] 단추, 또는 가게 문 앞 [들어가기] 로 열린다 -->
<?php if (setting('shop_on', '1') === '1'): ?>
<div id="shopLayer" class="shop-layer hidden">
  <div class="shop-box">
    <div class="shop-head">
      <b id="shopTitle"><?php echo h(setting('shop_name', '멍멍 애견상점')); ?></b>
      <span id="shopPts" class="shop-pts"></span>
      <button type="button" id="shopClose" class="btn">닫기</button>
    </div>
    <div class="shop-mall hidden" id="shopMallBar"></div>
    <div class="shop-tabs" id="shopTabs"></div>
    <div class="shop-grid" id="shopGrid"></div>
    <p class="shop-note" id="shopNote">산 물건은 [입히기] 를 누르면 모든 강아지가 바로 입습니다.</p>
  </div>
</div>
<?php endif; ?>
<!-- AI 동물병원: 병원 문 앞 [들어가기] 로 열린다. 왼쪽 의사 선생님(3D), 오른쪽 AI 상담 -->
<?php if (setting('vet_on', '1') === '1'): ?>
<div id="vetLayer" class="vet-layer hidden">
  <div class="vet-box">
    <div class="vet-doc"><canvas id="vetCanvas"></canvas><span class="vet-doc-tag">AI 수의사 선생님</span></div>
    <div class="vet-chat">
      <div class="vet-head">
        <b><?php echo h(setting('vet_name', '멍멍 동물병원')); ?> 상담실</b>
        <span id="vetPts" class="vet-pts"></span>
        <button type="button" id="vetVoice" class="vet-tts" aria-pressed="true" title="선생님 답을 소리로 읽어 드려요">음성 켜짐</button>
        <button type="button" id="vetAll" class="vet-tts" title="지금까지의 상담을 처음부터 읽어 드려요">전체 듣기</button>
        <button type="button" id="vetClose" class="btn">나가기</button>
      </div>
      <div class="vet-log" id="vetLog" aria-live="polite"></div>
      <div class="vet-chips" id="vetChips"><button type="button">산책 뒤에 발을 자꾸 핥아요</button><button type="button">사료를 잘 안 먹어요</button><button type="button">예방접종은 언제 하나요?</button></div>
      <form id="vetForm" class="vet-form"><textarea id="vetQ" maxlength="400" rows="2" placeholder="궁금한 점을 적어 주세요 (Enter 로 보내기)"></textarea><button type="submit" id="vetSend" class="btn">보내기</button></form>
      <p class="vet-note" id="vetNote"></p>
    </div>
  </div>
</div>
<?php endif; ?>
<div id="flash" class="flash" aria-hidden="true"></div>
<div id="fade" aria-hidden="true"><span>애견카페</span></div>
<div id="prep" class="prep" role="status" aria-live="polite">
  <div class="prep-box">
    <img src="<?php echo h(asset('assets/img/logo.png')); ?>" alt="" class="prep-logo">
    <p class="prep-t">화면 준비 중</p>
    <div class="prep-bar"><i id="prepBar"></i></div>
    <p class="prep-s">산책길과 강아지를 불러오고 있어요</p>
  </div>
</div>
<div id="toast"><span id="toastText"></span></div>

<!-- 시작 화면 -->
<div id="startLayer" class="layer home">
  <div class="veil" aria-hidden="true"></div>

  <header class="nav-pill">
    <a class="logo" href="index.php"><img src="<?php echo h(asset('assets/img/logo_row.png')); ?>" alt="DogWalk"></a>
    <nav class="nav-links">
      <button type="button" id="btnHelp0" class="opt">산책 방법</button>
      <button type="button" id="btnHistory0">산책 기록</button>
      <span id="langSlot"></span>
      <?php if ($u): ?>
      <?php echo feature_menu($u, 'navlink'); ?>
      <a href="mypage.php" class="navlink me"><?php echo h($u['nickname']); ?> · <?php echo nf($u['points']); ?>P</a>
      <?php if ($u['role'] === 'admin'): ?><a href="admin/" class="navlink opt">관리자</a>
      <form method="post" action="logout.php" class="nav-logout"><?php echo csrf_field(); ?><button type="submit" class="navlink">관리자 나가기</button></form><?php endif; ?>
      <?php endif; ?>
      <button type="button" id="btnInstallNav" class="navlink hidden">앱 설치</button>
      <button type="button" id="btnPushNav" class="navlink hidden js-push">알림 켜기</button>
      <span class="nav-online hidden" id="navOnline"></span>
    </nav>
  </header>

  <!-- 첫 화면: 3D 장면 위에 올라가는 표지 -->
  <section class="stage<?php echo $u ? ' member' : ''; ?>">
    <img class="logo-big" src="<?php echo h(asset('assets/img/logo.png')); ?>" alt="DogWalk 3D 강아지 산책">
    <p class="tagline"><?php echo nl2br(h(setting('hero_title'))); ?></p>
    <?php foreach (flash_take() as $f): ?><p class="home-flash"><?php echo h($f[0]); ?></p><?php endforeach; ?>

    <?php if ($u): ?>
    <!-- 고르는 칸을 첫 화면에 바로 펼친다 -->
    <div class="panel">
      <div class="picks" id="pickField">
        <div class="dogpick wide"><span>강아지</span>
          <div class="dogpick-list" id="dogPick" data-cur="<?php echo $dogM ? (int)$dogM['id'] : 0; ?>">
            <?php foreach ($pick['dog'] as $m): $own = $m['price'] == 0 || $m['owned'] || $u['role'] === 'admin'; $on = $dogM && (int)$m['id'] === (int)$dogM['id']; ?>
            <button type="button" class="dogcard<?php echo $on ? ' on' : ''; ?>" data-id="<?php echo (int)$m['id']; ?>"
              data-url="<?php echo h(model_path($m['file_path'])); ?>" data-h="<?php echo (float)$m['height']; ?>" data-rot="<?php echo (float)$m['rot']; ?>"
              data-walk="<?php echo (float)$m['walk_ref']; ?>" data-run="<?php echo (float)$m['run_ref']; ?>" data-name="<?php echo h($m['name']); ?>"
              <?php echo $own ? '' : 'disabled'; ?> aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" title="<?php echo h((string)$m['description']); ?>">
              <?php if (!empty($m['thumb_path']) && model_file_ok($m['thumb_path'])): ?><img src="<?php echo h($m['thumb_path']); ?>" alt="" loading="lazy"><?php else: ?><i class="dogcard-blank"><?php echo h(mb_substr($m['name'], 0, 1)); ?></i><?php endif; ?>
              <b><?php echo h($m['name']); ?></b><?php if (!$own): ?><small><?php echo nf($m['price']); ?>P · 내 정보에서 구입</small><?php endif; ?>
            </button>
            <?php endforeach; ?>
          </div></div>
        <?php foreach (array('owner' => array('보호자', 'owner_model', $ownM)) as $kind => $def): $curId = $def[2] ? (int)$def[2]['id'] : 0; ?>
        <label><span><?php echo $def[0]; ?></span>
          <select name="<?php echo $def[1]; ?>" data-cur="<?php echo $curId; ?>">
            <?php foreach ($pick[$kind] as $m): $own = $m['price'] == 0 || $m['owned'] || $u['role'] === 'admin'; ?>
            <option value="<?php echo (int)$m['id']; ?>" <?php echo (int)$m['id'] === $curId ? 'selected' : ''; ?> <?php echo $own ? '' : 'disabled'; ?>
              data-url="<?php echo h(model_path($m['file_path'])); ?>" data-h="<?php echo (float)$m['height']; ?>" data-rot="<?php echo (float)$m['rot']; ?>"
              data-walk="<?php echo (float)$m['walk_ref']; ?>" data-run="<?php echo (float)$m['run_ref']; ?>" data-name="<?php echo h($m['name']); ?>"><?php echo h($m['name'] . ($own ? '' : ' (' . nf($m['price']) . 'P · 내 정보에서 구입)')); ?></option>
            <?php endforeach; ?>
          </select></label>
        <?php endforeach; ?>
        <label><span>배경 코스</span>
          <select name="course" data-cur="<?php echo (int)$course['id']; ?>">
            <?php foreach ($courses as $c): ?><option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === (int)$course['id'] ? 'selected' : ''; ?>><?php echo h($c['name']); ?></option><?php endforeach; ?>
          </select></label>
        <label><span>시간</span>
          <select id="timeSelect" aria-label="산책 시간"><option value="day">낮</option><option value="sunset">노을</option><option value="night">밤</option></select></label>
      </div>
      <div class="chips" id="coatField">
        <span>털 색</span>
        <div class="chips" id="coatChoices" style="margin-top:0">
          <button type="button" data-coat="none"><i class="orig"></i>원래 색</button>
          <?php foreach ($colors as $c): ?><button type="button" data-coat="<?php echo h($c[0]); ?>"><i style="background:<?php echo h($c[2]); ?>"></i><?php echo h($c[1]); ?></button><?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php else: ?>
    <?php $acts = array_values(array_filter(array_map('trim', preg_split('/[\r\n]+/', (string)setting('hero_acts'))), 'strlen'));
      shuffle($acts);                                      // 들어올 때마다 다른 차례로 보여 준다 ?>
    <?php if ($acts): ?>
    <div class="acts" id="actsBox" aria-label="할 수 있는 것 (옆으로 넘겨 보기)">
      <div class="acts-track" id="actsTrack"><?php foreach ($acts as $a): ?><span><?php echo h($a); ?></span><?php endforeach; ?></div>
    </div>
    <?php endif; ?>
    <div class="seg" id="timeChoices">
      <button type="button" data-time="day"><i class="sun"></i>낮</button>
      <button type="button" data-time="sunset"><i class="dusk"></i>노을</button>
      <button type="button" data-time="night"><i class="moon"></i>밤</button>
    </div>
    <?php endif; ?>

    <div class="start-form">
      <div class="namerow">
        <span class="namelab">강아지 이름</span>
        <input type="text" id="dogName" maxlength="12" placeholder="이름을 적어 주세요" autocomplete="off" aria-label="강아지 이름" aria-describedby="nameNeed">
      </div>
      <p id="nameNeed" class="name-need" role="alert" hidden>🐾 강아지 이름을 먼저 적어 주세요!</p>
      <button type="button" id="btnStart" class="btn-go">산책 시작</button>
    </div>
    <a class="cue" href="#more">조작 방법과 기능<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg></a>
  </section>

  <!-- 아래 칸: 조작 방법과 할 수 있는 것 -->
  <section class="more" id="more">
    <div class="more-in">
      <p class="eyebrow">산책 준비</p>
      <h2>이렇게 걷습니다</h2>
      <p class="more-lead"><?php echo h(setting('hero_lead')); ?></p>

      <?php if ($u): ?>
      <div class="keys wide">
        <span class="key"><b>W</b><b>A</b><b>S</b><b>D</b><em>이동</em></span>
        <span class="key"><b class="w">마우스</b><em>둘러보기</em></span>
        <span class="key"><b class="w">Shift</b><em>달리기</em></span>
        <span class="key"><b class="w">Space</b><em>공 던지기</em></span>
        <span class="key"><b>E</b><em>쓰다듬기 · 치우기</em></span>
        <span class="key"><b>Q</b><em>자동 걷기</em></span>
      </div>
      <div class="segrow">
        <span class="stage-label">시간</span>
        <div class="seg" id="timeChoices">
          <button type="button" data-time="day"><i class="sun"></i>낮</button>
          <button type="button" data-time="sunset"><i class="dusk"></i>노을</button>
          <button type="button" data-time="night"><i class="moon"></i>밤</button>
        </div>
        <span class="stage-hint">또는 <b>N</b> 키</span>
      </div>
      <?php else: ?>
      <div class="chips hidden" id="coatField"><div id="coatChoices"></div></div>
      <?php endif; ?>

      <div class="feats">
        <article class="feat">
          <h3>강아지 <?php echo count($dogNames); ?>종</h3>
          <p><?php echo h(implode(' · ', $dogNames)); ?> 가운데에서 고릅니다.</p>
        </article>
        <article class="feat">
          <h3>털 색 <?php echo count($colors); ?>가지</h3>
          <p>같은 강아지도 <?php echo h(implode(' · ', $colorNames)); ?>으로 바꿔 걸을 수 있습니다.</p>
        </article>
        <article class="feat">
          <h3>배경 코스 <?php echo count($courseNames); ?>곳</h3>
          <p><?php echo h(implode(' · ', array_slice($courseNames, 0, 3))) . (count($courseNames) > 3 ? ' 외 ' . (count($courseNames) - 3) . '곳' : ''); ?>. 출발 지점과 하늘이 모두 달라집니다.</p>
        </article>
        <article class="feat">
          <h3>낮 · 노을 · 밤</h3>
          <p>같은 길도 시간대를 바꾸면 하늘빛과 가로등 불빛이 달라집니다. 산책 중에 <b>N</b> 키로 바로 바꿀 수 있습니다.</p>
        </article>
        <?php if (setting('cafe_on', '1') === '1'): ?>
        <article class="feat">
          <h3><?php echo h(setting('cafe_name', '멍멍 애견카페')); ?></h3>
          <p>코스 중간의 카페에 들어가면 목줄을 풀고 뛰어놀고, 보호자끼리 이야기를 나눕니다.</p>
        </article>
        <?php endif; ?>
        <article class="feat">
          <h3>기록과 포인트</h3>
          <p>걸은 거리 · 시간 · 점수가 남고, 쌓인 포인트로 새 강아지를 데려옵니다.</p>
        </article>
        <?php if (setting('gift_on', '1') === '1'): ?>
        <article class="feat">
          <h3>산책길 선물 상자</h3>
          <p>길 곳곳에 놓인 선물 상자를 열면 포인트가 나오고, 가끔은 상점의 옷이나 소품이 들어 있습니다.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('presence', '1') === '1'): ?>
        <article class="feat">
          <h3>같은 시간의 다른 보호자</h3>
          <p>같은 코스를 걷는 다른 보호자가 실루엣으로 함께 보입니다.</p>
        </article>
        <?php endif; ?>
        <?php if ($js['shop'] !== null): ?>
        <article class="feat">
          <h3>옷 · 모자 · 선글라스 입히기</h3>
          <p>산책 포인트로 상점에서 조끼, 모자, 하트 선글라스 같은 물건을 사서 내 강아지에게 입힙니다. 한 번 사면 어느 강아지에게나 맞습니다.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('mall_url', '') !== '' || (int)val("SELECT COUNT(*) FROM dw_items WHERE kind = 'link' AND is_active = 1") > 0): ?>
        <article class="feat">
          <h3><?php echo h(setting('mall_name', '쇼핑몰')); ?></h3>
          <p>게임 속 옷과 닮은 실제 반려견 용품을 [쇼핑몰] 단추에서 바로 보고 살 수 있습니다.</p>
        </article>
        <?php endif; ?>
        <?php if ($js['vet'] !== null): ?>
        <article class="feat">
          <h3>AI 동물병원 상담</h3>
          <p>길가의 <?php echo h(setting('vet_name', '멍멍 동물병원')); ?>에 들어가면 AI 수의사 선생님이 우리 강아지 건강 · 먹이 · 행동 고민에 답해 줍니다.</p>
        </article>
        <?php endif; ?>
        <article class="feat">
          <h3>밖으로 산책 가기</h3>
          <p>휴대폰을 들고 강아지와 밖을 걸으면 걸은 길 · 시간 · 거리 · 강아지 칼로리가 남고, 산책 인증샷도 만들 수 있습니다.</p>
        </article>
        <article class="feat">
          <h3>산책 사진첩</h3>
          <p>산책하다 [사진]을 누르면 강아지와 풍경이 찍혀 내 사진첩에 모입니다.</p>
        </article>
        <?php if (setting('story_on', '1') === '1'): ?>
        <article class="feat">
          <h3><?php echo h(setting('story_name', '산책이야기')); ?></h3>
          <p>오늘 산책에서 있었던 일을 칠판에 쪽지로 붙이고, 다른 보호자들의 이야기도 읽어 봅니다. 산책 사진을 함께 붙일 수도 있습니다.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('goods_on', '1') === '1'): ?>
        <article class="feat">
          <h3><a href="goods.php" style="color:inherit"><?php echo h(setting('goods_name', '맞춤 굿즈')); ?></a></h3>
          <p>우리 강아지 사진을 올리면 디자이너와 시안을 주고받으며 티셔츠·맨투맨·에코백으로 만들어 집까지 보내 드립니다.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('mroom_on', '1') === '1'): ?>
        <article class="feat">
          <h3><a href="mroom.php" style="color:inherit"><?php echo h(setting('mroom_name', '강아지 음악방')); ?></a></h3>
          <p>혼자 있을 때 · 잠잘 때 · 클래식 · 신나는 산책처럼 상황에 맞춰 골라 둔 음악을, 방석에 앉은 내 강아지와 함께 들어요.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('arcade_on', '1') === '1'): ?>
        <article class="feat">
          <h3><a href="arcade.php" style="color:inherit">게임장 · 멍멍 카트</a></h3>
          <p>내 캐릭터와 강아지가 카트를 타고 한강 공원 서킷을 달립니다. 드리프트로 부스터를 모으고, 기록은 순위표에 올라갑니다.</p>
        </article>
        <?php endif; ?>
        <article class="feat">
          <h3>개인기와 교감</h3>
          <p>앉아 · 손 · 점프 · 돌아 개인기, 쓰다듬기, 공 던지기, 물 주기로 행복 · 체력 · 수분을 챙겨 줍니다.</p>
        </article>
        <article class="feat">
          <h3>가입 없이 바로</h3>
          <p>회원가입 없이 바로 걷습니다. 강아지 이름 · 입힌 옷 · 포인트는 지금 쓰는 기기에 그대로 남습니다.</p>
        </article>
        <?php if (setting('pwa_enabled') === '1'): ?>
        <article class="feat">
          <h3>홈 화면에 앱처럼</h3>
          <p>메뉴의 [앱 설치]를 누르면 휴대폰 홈 화면에 도그워크 아이콘이 생겨 앱처럼 바로 열 수 있습니다.</p>
        </article>
        <?php endif; ?>
        <?php if (setting('push_enabled') === '1' && setting('vapid_public') !== '' && in_array('remind', explode(',', setting('push_events')), true)): ?>
        <article class="feat">
          <h3>산책 알림</h3>
          <p>메뉴의 [알림 켜기]를 눌러 두면 오늘 아직 걷지 않은 날 저녁에 "산책을 기다려요" 하고 알려 드립니다.</p>
        </article>
        <?php endif; ?>
      </div>

      <div class="strip">
        <div><b id="statWalks">0회</b><span>누적 산책</span></div>
        <div><b id="statDist">0 m</b><span>누적 거리</span></div>
        <?php if ($u): ?>
        <div class="strip-cta"><a class="btn-line" href="mypage.php">내 정보 · 포인트</a></div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <footer class="foot">
    <div class="foot-in">
      <h2><?php echo h(setting('foot_title')); ?></h2>
      <div class="foot-grid">
        <div><h4>이동</h4><p><b>W A S D</b>걷기</p><p><b>Shift</b>달리기</p><p><b>Q</b>자동 걷기</p></div>
        <div><h4>시점</h4><p><b>드래그</b>둘러보기</p><p><b>휠</b>확대 / 축소</p></div>
        <div><h4>함께 하기</h4><p><b>Space</b>공 던지기</p><p><b>E</b>쓰다듬기, 치우기, 벤치</p></div>
        <div><h4>모바일</h4><p><b>조이스틱</b>이동</p><p><b>버튼</b>달리기, 공, 행동</p></div>
      </div>
      <div class="foot-bottom">
        <img class="foot-logo" src="<?php echo h(asset('assets/img/logo_row.png')); ?>" alt="DogWalk">
        <span><?php echo h($title); ?> · 3D 강아지 산책</span>
      </div>
      <?php echo company_block(); ?>
    </div>
  </footer>
</div>

<!-- 산책 결과 -->
<div id="resultLayer" class="layer hidden">
  <div class="sheet">
    <p class="eyebrow">Walk report</p>
    <h2 id="resTitle">산책 완료</h2>
    <div class="score-row">
      <div class="score-orb">
        <svg viewBox="0 0 192 192" aria-hidden="true"><path d="M12 120 C 0 40, 80 -10, 150 26 S 200 130, 150 170"/></svg>
        <div class="disc"><b id="resScore">0</b><span>점</span></div>
      </div>
      <p id="resComment"></p>
    </div>
    <div class="res-grid">
      <div><span>거리</span><b id="resDist"></b></div>
      <div><span>시간</span><b id="resTime"></b></div>
      <div><span>간식</span><b id="resTreats"></b></div>
      <div><span>공놀이</span><b id="resFetch"></b></div>
      <div><span>배변 처리</span><b id="resClean"></b></div>
      <div><span>행복도</span><b id="resHappy"></b></div>
    </div>
    <p class="save-msg" id="resSave"></p>
    <div class="sheet-btns">
      <button type="button" id="btnAgain" class="btn btn-primary lg">다시 산책하기</button>
      <button type="button" id="btnHistory1" class="btn btn-secondary lg">산책 기록</button>
    </div>
  </div>
</div>

<!-- 산책 기록 -->
<div id="historyLayer" class="layer hidden">
  <div class="sheet wide">
    <p class="eyebrow">History</p>
    <h2>산책 기록</h2>
    <p id="histSummary"></p>
    <div class="table-wrap">
      <table>
        <thead><tr><th>날짜</th><th>이름</th><th>거리</th><th>시간</th><th>간식</th><th>점수</th></tr></thead>
        <tbody id="histBody"></tbody>
      </table>
    </div>
    <div class="sheet-btns">
      <button type="button" id="btnHistClose" class="btn btn-primary">닫기</button>
    </div>
  </div>
</div>

<!-- 도움말 -->
<!-- 산책 중에 산책길(배경 코스) 바꾸기: 위쪽 배너를 누르면 뜬다 -->
<div id="courseAsk" class="end-ask hidden" role="dialog" aria-modal="true" aria-labelledby="courseAskT">
  <div class="end-ask-box course-box">
    <i class="end-ask-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/></svg></i>
    <b id="courseAskT">어디로 산책할까요?</b>
    <p>고르면 새 산책길에서 바로 이어서 걸어요.</p>
    <div class="course-list" id="courseAskList"></div>
    <button type="button" id="courseAskClose" class="end-no course-close">닫기</button>
  </div>
</div>
<!-- 산책 끝내기 물어보기 -->
<div id="endAsk" class="end-ask hidden" role="dialog" aria-modal="true" aria-labelledby="endAskT">
  <div class="end-ask-box">
    <i class="end-ask-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 21V4"/><path d="M6 5h11.5l-2.5 3.6 2.5 3.6H6"/></svg></i>
    <b id="endAskT">산책을 끝낼까요?</b>
    <p id="endAskSum"></p>
    <div class="end-ask-btns"><button type="button" id="endAskNo" class="end-no">계속 걷기</button><button type="button" id="endAskYes" class="end-yes">산책 끝내기</button></div>
  </div>
</div>
<div id="helpLayer" class="layer hidden">
  <div class="sheet wide">
    <p class="eyebrow">Guide</p>
    <h2>산책 방법</h2>
    <ul class="help">
      <li><b>이동</b><span>W A S D 또는 방향키 (모바일은 왼쪽 아래 조이스틱), Shift를 누르면 달립니다.</span></li>
      <li><b>시점</b><span>화면을 드래그하면 돌아가고, 휠로 확대/축소합니다.</span></li>
      <li><b>간식</b><span>강변 길의 뼈다귀 근처를 지나가면 강아지가 찾아 먹습니다.</span></li>
      <li><b>냄새 맡기</b><span>강아지가 덤불이나 가로등에 멈추면 잠시 기다려 주세요. 행복도가 오릅니다.</span></li>
      <li><b>자동 걷기</b><span>Q 또는 자동 걷기 버튼. 보행로를 따라 알아서 걷고, 방향키를 누르면 꺼집니다.</span></li>
      <li><b>공 던지기</b><span>Space를 누르면 줄이 길어지고 강아지가 공을 물어 옵니다. 돌아오면 앉아서 받습니다.</span></li>
      <li><b>개인기</b><span>앉아, 손, 점프, 돌아. 아래쪽 [행동] 버튼을 누르면 나오는 메뉴에서 고르거나 숫자 1~4를 누르면 강아지가 보호자 앞으로 와서 합니다.</span></li>
      <li><b>물 주기</b><span>걷다 보면 수분이 줄어듭니다. [행동] 메뉴의 물 주기 또는 숫자 5를 누르면 보호자가 물그릇을 내밀고 강아지가 다가와 마십니다. 수분이 차고 체력도 조금 돌아옵니다.</span></li>
      <?php if (setting('cafe_on', '1') === '1'): ?><li><b>애견카페</b><span>오른쪽 위 [강아지와 함께하기] &gt; [애견카페]를 누르면 바로 들어갑니다. 안에서는 목줄을 풀어 강아지가 마음껏 뛰어놀고 급수대에서 스스로 물을 마십니다. 파라솔 의자에 앉으면 같은 탁자의 보호자와 대화할 수 있고(Enter), [카페 나가기]를 누르면 들어갔던 그 자리로 돌아옵니다.</span></li><?php endif; ?>
      <li><b>행동 (E)</b><span>배변 치우기, 강아지 쓰다듬기. 벤치는 의자 위에 뜨는 [쉬기]를 누르면 앉고, 일어날 때는 [행동]입니다.</span></li>
      <li><b>사진 (P)</b><span>오른쪽 위 [사진]을 누르면 지금 화면을 담습니다. 조작 버튼은 빠지고 아래에 이름과 코스, 걸은 거리, 날짜가 붙습니다. [사진 저장]으로 내려받으세요.</span></li>
      <li><b>체력</b><span>체력이 떨어지면 강아지가 느려집니다. 벤치에 앉아 쉬면 회복됩니다.</span></li>
    </ul>
    <div class="sheet-btns">
      <button type="button" id="btnHelpClose" class="btn btn-primary">확인</button>
    </div>
  </div>
</div>

<script>
// '할 수 있는 것' 칸: 한 줄로 늘어서 천천히 옆으로 흘러간다. 손가락·마우스로 밀어 넘길 수 있고, 손대는 동안은 멈춘다
(function () {
  var box = document.getElementById('actsBox'), tr = document.getElementById('actsTrack');
  if (!box || !tr) { return; }
  var orig = tr.innerHTML;
  var one = tr.scrollWidth || 1, k = Math.max(1, Math.ceil((box.clientWidth + 40) / one)), rep = '';
  for (var i = 0; i < k; i++) { rep += orig; }                 // 칸보다 길게 이어 붙이고, 그 줄을 다시 두 번 (끝없이 돈다)
  tr.innerHTML = rep + rep;
  Array.prototype.slice.call(tr.children, orig.split('<span').length - 1).forEach(function (el) { el.setAttribute('aria-hidden', 'true'); });
  var hold = 0, drag = null, last = 0, pos = 0, still = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  function half() { return tr.scrollWidth / 2; }
  function wrap() { var h = half(); if (h > 0) { if (box.scrollLeft >= h) { box.scrollLeft -= h; } else if (box.scrollLeft <= 0) { box.scrollLeft += h; } } }
  function tick(t) {
    var dt = last ? Math.min(250, t - last) : 16; last = t;   // 화면이 버벅여도 같은 빠르기로 흐른다
    if (!hold && !drag && !still && !document.hidden) { var h = half(); pos += dt * 0.032; if (h > 0 && pos >= h) { pos -= h; } box.scrollLeft = pos; }   // pos 는 소수까지 따로 센다 (scrollLeft 는 정수로 잘린다)
    requestAnimationFrame(tick);
  }
  box.addEventListener('mouseenter', function () { hold = 1; });
  box.addEventListener('mouseleave', function () { hold = 0; pos = box.scrollLeft; });
  box.addEventListener('touchstart', function () { hold = 1; }, { passive: true });
  box.addEventListener('touchend', function () { setTimeout(function () { hold = 0; pos = box.scrollLeft; }, 1200); }, { passive: true });
  box.addEventListener('scroll', function () { if (hold || drag) { wrap(); pos = box.scrollLeft; } }, { passive: true });
  box.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'mouse') { return; } drag = { x: e.clientX, s: box.scrollLeft }; box.classList.add('drag'); });
  window.addEventListener('pointermove', function (e) { if (!drag) { return; } box.scrollLeft = drag.s - (e.clientX - drag.x); wrap(); drag.s = box.scrollLeft + (e.clientX - drag.x); });
  window.addEventListener('pointerup', function () { if (drag) { drag = null; box.classList.remove('drag'); pos = box.scrollLeft; } });
  box.addEventListener('wheel', function (e) { if (Math.abs(e.deltaY) > Math.abs(e.deltaX)) { box.scrollLeft += e.deltaY; wrap(); e.preventDefault(); } }, { passive: false });
  box.scrollLeft = pos = 1;
  requestAnimationFrame(tick);
})();
// 혹시 3D 가 뜨지 않더라도 화면이 덮인 채로 남지 않게 (비상용)
(function () {
  var p = document.getElementById('prep');
  if (p) { setTimeout(function () { p.classList.add('off'); setTimeout(function () { p.style.display = 'none'; }, 500); }, 20000); }
})();
</script>
<?php if ($needLogin): ?><script>document.addEventListener('click', function (e) { var b = e.target.closest('#btnStart, #btnStartNav, #btnStartSat, [data-start]'); if (b) { e.stopImmediatePropagation(); e.preventDefault(); location.href = 'login.php'; } }, true);</script><?php endif; ?>
<?php if ($u && setting('story_on', '1') === '1'): ?>
<!-- 산책이야기: 산책을 끊지 않고 칠판(story.php)을 화면 위에 겹쳐 연다 -->
<div id="storyLayer" class="story-layer hidden">
  <div class="story-box">
    <div class="story-bar"><b><?php echo h(setting('story_name', '산책이야기')); ?></b><button type="button" id="storyClose" class="btn">닫기</button></div>
    <iframe id="storyFrame" title="<?php echo h(setting('story_name', '산책이야기')); ?>"></iframe>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('btnStory'), L = document.getElementById('storyLayer'), f = document.getElementById('storyFrame');
  if (!b || !L) return;
  function close() { L.classList.add('hidden'); b.blur(); }
  b.addEventListener('click', function () { if (!f.getAttribute('src')) f.src = 'story.php?embed=1'; L.classList.remove('hidden'); });
  document.getElementById('storyClose').addEventListener('click', close);
  L.addEventListener('click', function (e) { if (e.target === L) close(); });
})();
</script>
<?php endif; ?>
<?php if (setting('goods_on', '1') === '1'): ?>
<!-- 맞춤 굿즈: 산책을 끊지 않고 요청 화면(goods.php)을 화면 위에 겹쳐 연다 -->
<div id="goodsLayer" class="story-layer hidden">
  <div class="story-box">
    <div class="story-bar"><b><?php echo h(setting('goods_name', '맞춤 굿즈')); ?></b><span><a href="goods.php" target="_blank" rel="noopener" class="btn" style="text-decoration:none;color:inherit">새 창</a> <button type="button" id="goodsClose" class="btn">닫기</button></span></div>
    <iframe id="goodsFrame" title="<?php echo h(setting('goods_name', '맞춤 굿즈')); ?>"></iframe>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('btnGoods'), L = document.getElementById('goodsLayer'), f = document.getElementById('goodsFrame');
  if (!b || !L) return;
  function close() { L.classList.add('hidden'); b.blur(); }
  b.addEventListener('click', function () { if (!f.getAttribute('src')) f.src = 'goods.php'; L.classList.remove('hidden'); });
  document.getElementById('goodsClose').addEventListener('click', close);
  L.addEventListener('click', function (e) { if (e.target === L) close(); });
})();
</script>
<?php endif; ?>
<?php if ($u && setting('news_on', '1') === '1'): ?>
<!-- 애견신문: 산책을 끊지 않고 신문(news.php)을 화면 위에 겹쳐 연다 -->
<div id="newsLayer" class="story-layer hidden">
  <div class="story-box">
    <div class="story-bar"><b><?php echo h(setting('news_name', '애견신문')); ?></b><span><a href="news.php" target="_blank" rel="noopener" class="btn" style="text-decoration:none;color:inherit">새 창</a> <button type="button" id="newsClose" class="btn">닫기</button></span></div>
    <iframe id="newsFrame" title="<?php echo h(setting('news_name', '애견신문')); ?>"></iframe>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('btnNews'), L = document.getElementById('newsLayer'), f = document.getElementById('newsFrame');
  if (!b || !L) return;
  function close() { L.classList.add('hidden'); b.blur(); }
  b.addEventListener('click', function () { if (!f.getAttribute('src')) f.src = 'news.php'; L.classList.remove('hidden'); });
  document.getElementById('newsClose').addEventListener('click', close);
  L.addEventListener('click', function (e) { if (e.target === L) close(); });
})();
</script>
<?php endif; ?>
<?php if (setting('arcade_on', '1') === '1'): ?>
<!-- 게임장: 산책을 끊지 않고 게임장(arcade.php)을 화면 위에 겹쳐 연다. 닫으면 게임도 멈춘다 -->
<div id="arcadeLayer" class="story-layer hidden">
  <div class="story-box">
    <div class="story-bar"><b>게임장</b><span><a href="arcade.php" target="_blank" rel="noopener" class="btn" style="text-decoration:none;color:inherit">새 창</a> <button type="button" id="arcadeClose" class="btn">닫기</button></span></div>
    <iframe id="arcadeFrame" title="게임장" allow="autoplay; fullscreen"></iframe>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('btnArcade'), L = document.getElementById('arcadeLayer'), f = document.getElementById('arcadeFrame');
  if (!b || !L) return;
  function q(on) { if (window.__dogwalk && window.__dogwalk.soundQuiet) window.__dogwalk.soundQuiet('arcade', on); }   // 산책길 소리는 잠시 끈다
  function close() { L.classList.add('hidden'); f.src = 'about:blank'; b.blur(); q(false); }
  b.addEventListener('click', function () { f.src = 'arcade.php?embed=1'; L.classList.remove('hidden'); q(true); });
  document.getElementById('arcadeClose').addEventListener('click', close);
  L.addEventListener('click', function (e) { if (e.target === L) close(); });
})();
</script>
<?php endif; ?>
<?php if (setting('mroom_on', '1') === '1'): ?>
<!-- 강아지 음악방: 산책을 끊지 않고 음악방(mroom.php)을 화면 위에 겹쳐 연다. 닫으면 음악도 멈춘다 (유튜브 플레이어는 보일 때만 튼다) -->
<div id="mroomLayer" class="story-layer hidden">
  <div class="story-box">
    <div class="story-bar"><b><?php echo h(setting('mroom_name', '강아지 음악방')); ?></b><span><a href="mroom.php" target="_blank" rel="noopener" class="btn" style="text-decoration:none;color:inherit">새 창</a> <button type="button" id="mroomClose" class="btn">닫기</button></span></div>
    <iframe id="mroomFrame" title="<?php echo h(setting('mroom_name', '강아지 음악방')); ?>" allow="autoplay; encrypted-media; picture-in-picture"></iframe>
  </div>
</div>
<script>
(function () {
  var b = document.getElementById('btnMroom'), L = document.getElementById('mroomLayer'), f = document.getElementById('mroomFrame');
  if (!b || !L) return;
  function q(on) { if (window.__dogwalk && window.__dogwalk.soundQuiet) window.__dogwalk.soundQuiet('mroom', on); }    // 산책길 소리는 잠시 끈다
  function close() { L.classList.add('hidden'); f.removeAttribute('src'); f.src = 'about:blank'; b.blur(); q(false); }
  b.addEventListener('click', function () { f.src = 'mroom.php?embed=1'; L.classList.remove('hidden'); q(true); });
  document.getElementById('mroomClose').addEventListener('click', close);
  L.addEventListener('click', function (e) { if (e.target === L) close(); });
})();
</script>
<?php endif; ?>
<?php echo app_script(); ?>
<script>window.DOGWALK_CFG = <?php echo json_encode($js, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<script type="module" src="<?php echo h(asset('assets/js/game.js')); ?>"></script>
<script src="<?php echo h(asset('assets/js/walkmusic.js')); ?>"></script>
</body>
</html>
