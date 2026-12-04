<?php
/**
 * 도그워크(DogWalk) - 게임장 게임 화면 (지금은 멍멍 카트 하나)
 *   화면 전체를 쓰는 3D 게임. 내가 고른 보호자 모델이 카트를 몰고, 내 강아지가 뒷자리에 탄다.
 *   다른 카트는 다른 강아지들이 몬다. 게임 코드는 assets/js/kart.js
 */
require __DIR__ . '/inc/bootstrap.php';

if (setting('arcade_on', '1') !== '1') { redirect('index.php'); }
$games = arcade_games();
$g = get('g', 'kart');
if (!isset($games[$g]) || empty($games[$g]['ready'])) { redirect('arcade.php'); }
$u = device_user();
track_visit('game_' . $g);

function gm_path($m) { return $m && model_file_ok($m['file_path']) ? asset($m['file_path']) : ''; }
$own = pick_model('owner', $u); $dog = pick_model('dog', $u);
// 다른 카트를 모는 강아지들: 무료로 쓸 수 있는 강아지 모델 중 내 강아지가 아닌 것
$rivals = array(); $names = array('콩이', '두부', '보리', '초코', '라떼');
foreach (rows("SELECT * FROM dw_models WHERE kind = 'dog' AND is_active = 1 AND price = 0 ORDER BY sort, id") as $m) {
    if ($dog && (int)$m['id'] === (int)$dog['id']) { continue; }
    if (($p = gm_path($m)) !== '') { $rivals[] = array('src' => $p, 'h' => (float)$m['height'], 'rot' => (float)$m['rot'], 'name' => $names[count($rivals) % 5]); }
    if (count($rivals) >= 3) { break; }
}
if (!$rivals && $dog && gm_path($dog) !== '') { foreach (array(0, 1, 2) as $i) { $rivals[] = array('src' => gm_path($dog), 'h' => (float)$dog['height'], 'rot' => (float)$dog['rot'], 'name' => $names[$i]); } }
$best = $u && !is_pending($u) ? (int)val('SELECT MIN(ms) FROM dw_game_scores WHERE game = ? AND user_id = ?', array($g, $u['id'])) : 0;
$cfg = array(
    'game' => $g, 'laps' => $games[$g]['laps'], 'api' => 'api.php', 'csrf' => csrf_token(), 'arcade' => 'arcade.php',
    'owner' => array('src' => gm_path($own), 'h' => $own ? (float)$own['height'] : 1.65, 'rot' => $own ? (float)$own['rot'] : 0),
    'dog' => array('src' => gm_path($dog), 'h' => $dog ? (float)$dog['height'] : 0.4, 'rot' => $dog ? (float)$dog['rot'] : 0),
    'nick' => $u ? $u['nickname'] : '보호자', 'dogName' => $u && $u['dog_name'] ? $u['dog_name'] : '우리 강아지',
    'kartModel' => model_file_ok('assets/models/kart/kart.glb') ? asset('assets/models/kart/kart.glb') : '',   // Blender 로 만든 장난감 자동차
    'engineSound' => model_file_ok('assets/audio/kart_engine.mp3') ? asset('assets/audio/kart_engine.mp3') : '',   // 달리는 소리 (되풀이)
    'bgm' => model_file_ok('assets/audio/kart_bgm.mp3') ? asset('assets/audio/kart_bgm.mp3') : '',            // 배경음악 (마지막 끝맺음 전까지 20마디를 되풀이)
    'bgmLoop' => 36.94,
    'skidSound' => model_file_ok('assets/audio/kart_skid.mp3') ? asset('assets/audio/kart_skid.mp3') : '',      // 끽~ 브레이크 소리 (되풀이 구간 0.25~2.65초)
    'pickSound' => model_file_ok('assets/audio/kart_pick.mp3') ? asset('assets/audio/kart_pick.mp3') : '',      // 선물꾸러미 먹었을 때
    'revSound' => model_file_ok('assets/audio/kart_rev.mp3') ? asset('assets/audio/kart_rev.mp3') : '',         // 출발 소리
    'rivals' => $rivals, 'best' => $best, 'pts' => (int)setting('game_pts', '10'),
);
?><!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<title><?php echo h($games[$g]['name']); ?> · 게임장 · <?php echo h(setting('site_title')); ?></title>
<meta name="robots" content="noindex">
<link rel="icon" href="<?php echo h(asset('assets/img/icon-192.png')); ?>">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/kart.css')); ?>">
<script type="importmap">
{ "imports": { "three": "./assets/vendor/three/three.module.min.js", "three/addons/": "./assets/vendor/three/addons/" } }
</script>
</head>
<body>
<div id="view"></div>

<!-- 달리는 동안 보이는 것 -->
<div class="k-hud hidden" id="hud">
  <div class="k-top">
    <div class="k-chip"><span>바퀴</span><b id="hLap">1/3</b></div>
    <div class="k-chip"><span>시간</span><b id="hTime">0:00.00</b></div>
    <div class="k-chip"><span>순위</span><b id="hPos">1/4</b></div>
  </div>
  <canvas id="map" width="150" height="150" aria-hidden="true"></canvas>
  <div class="k-speed"><b id="hSpd">0</b><span>km/h</span></div>
  <div class="k-boost"><div class="k-gauge"><i id="hGauge"></i></div><div class="k-bottles" id="hBottles"><i></i><i></i></div></div>
  <div class="k-item" id="hItem"><i></i><span id="hItemN">아이템 없음</span><em>Space</em></div>
  <div class="k-msg" id="hMsg"></div>
  <button type="button" class="k-pause" id="btnPause" aria-label="멈춤">II</button>
</div>

<!-- 휴대폰 조작 -->
<div class="k-touch hidden" id="touch">
  <div class="k-pad left"><button type="button" data-k="left" aria-label="왼쪽">◀</button><button type="button" data-k="right" aria-label="오른쪽">▶</button></div>
  <div class="k-pad right">
    <button type="button" data-k="brake" class="sm" aria-label="브레이크">브레이크</button>
    <button type="button" data-k="item" class="item" aria-label="아이템">아이템</button>
    <button type="button" data-k="drift" aria-label="드리프트">드리프트</button>
    <button type="button" data-k="boost" class="boost" aria-label="부스터">부스터</button>
  </div>
</div>

<div class="k-count hidden" id="count"></div>

<!-- 처음 화면 -->
<div class="k-panel" id="intro">
  <div class="k-box">
    <h1><?php echo h($games[$g]['name']); ?></h1>
    <p class="k-sub"><?php echo h($cfg['nick']); ?> 님과 <?php echo h($cfg['dogName']); ?>의 한강 공원 서킷 <?php echo (int)$cfg['laps']; ?>바퀴</p>
    <div class="k-keys">
      <div><b>←  →</b> 방향</div><div><b>↑</b> 가속 · <b>↓</b> 브레이크</div>
      <div><b>Shift</b> 드리프트 (돌면서 누르기)</div><div><b>Ctrl</b> 또는 <b>X</b> 부스터</div>
      <div><b>Space</b> 또는 <b>Z</b> 아이템 쓰기</div><div><b>R</b> 길로 돌아가기 · <b>Esc</b> 멈춤</div>
      <div class="k-mob">휴대폰은 자동으로 달립니다. 아래 단추로 방향 · 아이템 · 드리프트 · 부스터를 씁니다.</div>
    </div>
    <p class="k-tip">길 위의 <b>선물 꾸러미</b>를 지나가면 아이템이 생겨요: 뼈다귀 로켓 · 물풍선 · 진흙 웅덩이 · 간식 부스터 · 멍멍 충격파. 노란 점프대에서는 붕 날아요!<br>드리프트로 돌면 아래 게이지가 차고, 다 차면 부스터가 생깁니다. 출발 신호(GO)에 맞춰 가속하면(휴대폰은 부스터 단추) 출발 부스터!</p>
    <p class="k-load" id="load">캐릭터를 불러오는 중…</p>
    <div class="k-btns"><button type="button" class="k-go" id="btnGo" disabled>출발하기</button><a class="k-ghost" href="<?php echo h(url('arcade.php')); ?>">게임장으로</a></div>
  </div>
</div>

<!-- 멈춤 -->
<div class="k-panel hidden" id="pause">
  <div class="k-box">
    <h2>잠시 멈춤</h2>
    <div class="k-btns"><button type="button" class="k-go" id="btnResume">이어서 달리기</button><button type="button" class="k-ghost" id="btnRestart">처음부터</button><a class="k-ghost" href="<?php echo h(url('arcade.php')); ?>">게임장으로</a></div>
    <label class="k-snd"><input type="checkbox" id="chkSound" checked> 소리</label>
  </div>
</div>

<!-- 결과 -->
<div class="k-panel hidden" id="result">
  <div class="k-box">
    <h2 id="rTitle">완주!</h2>
    <div class="k-res">
      <div><span>순위</span><b id="rPlace">-</b></div>
      <div><span>기록</span><b id="rTime">-</b></div>
      <div><span>가장 빠른 바퀴</span><b id="rLap">-</b></div>
    </div>
    <p class="k-sub" id="rNote"></p>
    <div class="k-btns"><button type="button" class="k-go" id="btnAgain">한 번 더</button><a class="k-ghost" href="<?php echo h(url('arcade.php')); ?>">순위표 보기</a></div>
  </div>
</div>

<script>window.KART = <?php echo json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<script type="module" src="<?php echo h(asset('assets/js/kart.js')); ?>"></script>
</body>
</html>
