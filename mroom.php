<?php
/**
 * 도그워크(DogWalk) - 강아지 음악방
 *   관리자가 유튜브에서 골라 둔 음악을 칸(혼자 있을 때 · 잠잘 때 …)마다 골라 듣는다.
 *   작은 3D 방에서 내 강아지가 방석에 앉아 벽의 TV(유튜브 플레이어)를 듣는다. 화면 코드는 assets/js/mroom.js
 *   mroom.php?embed=1  산책 화면 위에 겹쳐 여는 모양 (머리글·바닥글 없이)
 *   POST mroom.php  act=play&id=  재생 횟수 (같은 곡은 한 접속에 한 번만 센다)
 */
require __DIR__ . '/inc/page.php';
require_once DW_ROOT . '/inc/mroom.php';

if (setting('mroom_on', '1') !== '1') { redirect('index.php'); }
if (is_post()) {
    csrf_check();
    if (post('act') === 'play') {
        $id = (int)post('id');
        if (!isset($_SESSION['mroom_played'])) { $_SESSION['mroom_played'] = array(); }
        if ($id > 0 && empty($_SESSION['mroom_played'][$id]) && count($_SESSION['mroom_played']) < 300) {
            $_SESSION['mroom_played'][$id] = 1;
            q('UPDATE dw_mroom SET plays = plays + 1 WHERE id = ? AND is_active = 1', array($id));
        }
    }
    json_out(array('ok' => true));
}

$u = device_user();
$name = setting('mroom_name', '강아지 음악방');
$embed = get('embed') === '1';
$cats = mroom_cats();
$list = mroom_list();
$dog = pick_model('dog', $u);
$cfg = array(
    'api' => url('mroom.php'), 'csrf' => csrf_token(), 'cats' => $cats, 'list' => $list,
    'dog' => array('src' => $dog && model_file_ok($dog['file_path']) ? asset($dog['file_path']) : '', 'h' => $dog ? (float)$dog['height'] : 0.4, 'rot' => $dog ? (float)$dog['rot'] : 0),
    'dogName' => $u && $u['dog_name'] ? $u['dog_name'] : '우리 강아지',
);
page_head($name, 'mroom');
?>
<?php if ($embed): ?><script>document.body.classList.add('in-frame', 'mr-embed');</script><?php endif; ?>
<link rel="stylesheet" href="<?php echo h(asset('assets/css/mroom.css')); ?>">
<?php if (!$embed): ?>
<div class="mr-head">
  <h1><?php echo h($name); ?></h1>
  <p class="lead"><?php echo h($cfg['dogName']); ?>에게 들려줄 음악을 골라 보세요. 혼자 있을 때, 잠잘 때처럼 상황에 맞춰 골라 두었어요.</p>
</div>
<?php endif; ?>

<section class="mr-room" id="mrRoom" aria-label="음악방">
  <div class="mr-tv">
    <div class="mr-screen">
      <div id="ytPlayer"></div>
      <div class="mr-off" id="tvOff"><b>♪</b><span>아래에서 곡을 고르면<br>여기 TV 에서 나와요</span></div>
    </div>
  </div>
  <div class="mr-now" id="mrNow" aria-live="polite"></div>
</section>

<div class="mr-ctrl" role="group" aria-label="재생 조작">
  <button type="button" id="mrPrev" class="mr-btn" aria-label="이전 곡"><svg viewBox="0 0 24 24"><path d="M6 5v14M19 5 9 12l10 7z"/></svg></button>
  <button type="button" id="mrPlay" class="mr-btn big" aria-label="재생"><svg class="i-play" viewBox="0 0 24 24"><path d="M7 4.5v15l12.5-7.5z"/></svg><svg class="i-pause" viewBox="0 0 24 24"><path d="M7 5h3.5v14H7zM13.5 5H17v14h-3.5z"/></svg></button>
  <button type="button" id="mrNext" class="mr-btn" aria-label="다음 곡"><svg viewBox="0 0 24 24"><path d="M18 5v14M5 5l10 7-10 7z"/></svg></button>
  <button type="button" id="mrRepeat" class="mr-opt" aria-pressed="false" title="같은 곡 되풀이">한 곡 반복</button>
  <button type="button" id="mrShuffle" class="mr-opt" aria-pressed="false" title="섞어 듣기">섞어 듣기</button>
  <label class="mr-walkchk" title="켜 두면 음악방에서 고른 곡이 산책하는 동안 계속 나와요 (다음 산책에도)"><input type="checkbox" id="mrWalk"><span>산책하면서 듣기</span></label>
  <label class="mr-vol" title="소리 크기"><svg viewBox="0 0 24 24"><path d="M4 9.5h4L13 5v14l-5-4.5H4z"/><path d="M16.5 9a4 4 0 0 1 0 6" fill="none"/></svg><input type="range" id="mrVol" min="0" max="100" value="40" aria-label="소리 크기"></label>
</div>
<p class="mr-tip">강아지 귀는 사람보다 훨씬 예민해요. 사람이 듣기에 조금 작다 싶은 소리로 틀어 주세요. 유튜브 영상이라 광고가 나올 수 있어요.</p>

<nav class="mr-cats" id="mrCats" aria-label="칸 고르기">
  <?php foreach ($cats as $c => $n): ?><button type="button" data-cat="<?php echo h($c); ?>"><?php echo h($n); ?> <small><?php echo count($list[$c]); ?></small></button><?php endforeach; ?>
</nav>
<ol class="mr-list" id="mrList"></ol>

<script type="importmap">
{ "imports": { "three": "<?php echo h(url('assets/vendor/three/three.module.min.js')); ?>", "three/addons/": "<?php echo h(url('assets/vendor/three/addons/')); ?>" } }
</script>
<script>window.MROOM_CFG = <?php echo json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;</script>
<script type="module" src="<?php echo h(asset('assets/js/mroom.js')); ?>"></script>
<?php if ($embed) { echo app_script() . "</main>\n</body>\n</html>\n"; } else { page_foot(); }
