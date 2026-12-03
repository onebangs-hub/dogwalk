<?php
/** 옷 올리기: 무늬 한 장(또는 색 하나)만 올리면 모든 강아지가 그 옷을 입습니다.
 *  강아지마다 몸에 맞춘 조끼 모양(assets/models/vest/)이 따로 준비돼 있고, 여기서는 그 위에 입힐 무늬만 정합니다.
 *  - 올린 옷은 언제나 포인트 상점에서 포인트로 팝니다 (가상 옷·모자 등). 실제 쇼핑몰 상품 링크는 admin/mall.php 에서 따로 올립니다
 *  - 무늬 그림은 브라우저에서 줄여서 보내고(휴대폰 사진도 가볍게), 서버는 받은 그림을 확인해 저장만 합니다
 *  - 아래 3D 미리보기는 게임과 같은 코드(assets/js/dogvest.js)로 그려서 게임에서 보이는 모습과 같습니다 */
require __DIR__ . '/_layout.php';

if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    $old = $id ? row("SELECT * FROM dw_items WHERE id = ? AND kind = 'wear' AND slot = 'body'", array($id)) : null;
    if ($act === 'toggle' && $old) {
        q('UPDATE dw_items SET is_active = 1 - is_active WHERE id = ?', array($id));
        flash($old['name'] . ' 공개 상태를 바꿨습니다.');
    } elseif ($act === 'delete' && $old) {
        shop_item_delete($old);
        flash($old['name'] . '을(를) 지웠습니다.');
    } elseif ($act === 'save') {
        $ok = true;
        if ($id && !$old) { flash('고칠 옷을 찾지 못했습니다.', 'warn'); $ok = false; }
        $mode = in_array(post('mode'), array('tile', 'print', 'solid'), true) ? post('mode') : 'tile';
        $cfg = dress_cfg(json_encode(array('mode' => $mode, 'color' => post('color'), 'rep' => post('rep'), 'size' => post('size'), 'pos' => post('pos'))));
        $name = cut(post('name'), 60);
        if ($ok && $name === '') { flash('옷 이름을 적어 주세요.', 'warn'); $ok = false; }
        // 무늬 그림
        $tex = $old ? (string)$old['dress_tex'] : '';
        $newTex = '';
        if ($ok && $mode !== 'solid') {
            $err = '';
            $newTex = admin_save_image_data('pat_data', 'dress_', $err);
            if ($newTex === '' && $err === '' && !empty($_FILES['pat']['name'])) {       // 브라우저가 줄이지 못했을 때: 올린 파일 그대로
                $up = upload_to('pat', 'uploads/items', array('jpg', 'jpeg', 'png', 'webp'), 6);
                if ($up[0] && @getimagesize(DW_ROOT . '/' . $up[1])) { $newTex = $up[1]; }
                else { if ($up[0]) { remove_upload($up[1]); } $err = $up[0] ? '이미지 파일이 아닙니다.' : $up[1]; }
            }
            if ($err !== '') { flash('무늬 그림: ' . $err, 'warn'); $ok = false; }
            elseif ($newTex === '' && $tex === '') { flash('무늬 그림을 올려 주세요. (색만 쓰려면 [단색] 을 고르세요)', 'warn'); $ok = false; }
        }
        // 상점 카드 사진: 올린 상품 사진이 먼저, 없으면 미리보기 화면을 찍은 것
        $thumb = $old ? (string)$old['thumb_path'] : '';
        $newThumb = '';
        if ($ok) {
            $err = '';
            if (!empty($_FILES['thumb']['name'])) {
                $tu = upload_to('thumb', 'uploads/items', array('jpg', 'jpeg', 'png', 'webp'), 3);
                if ($tu[0] && @getimagesize(DW_ROOT . '/' . $tu[1])) { $newThumb = $tu[1]; }
                else { if ($tu[0]) { remove_upload($tu[1]); } flash('상품 사진: ' . ($tu[0] ? '이미지 파일이 아닙니다.' : $tu[1]), 'warn'); $ok = false; }
            } else {
                $newThumb = admin_save_image_data('thumb_data', 'dressth_', $err);              // 못 찍어도 옷은 올린다
            }
        }
        if ($ok) {
            $texFinal = $mode === 'solid' ? '' : ($newTex !== '' ? $newTex : $tex);
            if ($old && $texFinal !== $tex && strpos($tex, 'uploads/') === 0) { remove_upload($tex); }                  // 바뀐 무늬 그림은 옛것을 지운다
            $thumbFinal = $newThumb !== '' ? $newThumb : $thumb;
            if ($old && $thumbFinal !== $thumb && strpos($thumb, 'uploads/') === 0) { remove_upload($thumb); }
            $price = clampi(post('price'), 0, 1000000);
            $sort = clampi(post('sort'), 0, 9999);
            $desc = cut(post('description'), 200);
            $json = json_encode($cfg);
            if ($old) {
                q("UPDATE dw_items SET name = ?, description = ?, dress_tex = ?, thumb_path = ?, price = ?, buy_url = '', section = 'point', mall_price = '', dress_cfg = ?, sort = ? WHERE id = ?",
                    array($name, $desc, $texFinal, $thumbFinal, $price, $json, $sort, $id));
                flash($name . '을(를) 고쳤습니다.');
            } else {
                q('INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, section, mall_price, dress_cfg, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
                   VALUES (\'wear\', \'body\', ?, ?, \'\', \'\', ?, 0, ?, ?, 0, \'\', \'point\', \'\', ?, 1, 0, 0, 0, 0, ?, 1, ?)',
                    array($name, $desc, $texFinal, $thumbFinal, $price, $json, $sort, now()));
                flash($name . '을(를) 포인트 상점에 올렸습니다. 모든 강아지가 입을 수 있어요.');
            }
        }
    }
    redirect('admin/dress.php');
}

$edit = null;
if ((int)get('id')) { $edit = row("SELECT * FROM dw_items WHERE id = ? AND kind = 'wear' AND slot = 'body'", array((int)get('id'))); }
$cfg = dress_cfg($edit ? $edit['dress_cfg'] : '{}');
$garments = rows("SELECT * FROM dw_items WHERE kind = 'wear' AND slot = 'body' ORDER BY sort, id");
$modeName = array('tile' => '반복 무늬', 'print' => '그림 한 장', 'solid' => '단색');
// 미리보기에 쓰는 강아지: 조끼 모양 파일이 있는 강아지만
$dogs = array();
foreach (rows("SELECT * FROM dw_models WHERE kind = 'dog' AND is_active = 1 ORDER BY sort, id") as $dm) {
    $vf = 'assets/models/vest/' . pathinfo($dm['file_path'], PATHINFO_FILENAME) . '.glb';
    $dogs[] = array('id' => (int)$dm['id'], 'name' => $dm['name'], 'model' => model_file_ok($dm['file_path']) ? asset($dm['file_path']) : '',
        'vest' => model_file_ok($vf) ? asset($vf) : '', 'rot' => (float)$dm['rot']);
}
$init = array('mode' => $cfg['mode'], 'color' => $cfg['color'], 'rep' => $cfg['rep'], 'size' => $cfg['size'], 'pos' => $cfg['pos'],
    'tex' => $edit && $edit['dress_tex'] !== '' && model_file_ok($edit['dress_tex']) ? asset($edit['dress_tex']) : '');
$jf = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
admin_head('옷 올리기', 'dress.php', '<b>옷은 한 벌만 올리면 됩니다.</b> 천 무늬 그림이나 색을 고르면 <b>모든 강아지가 그 옷을 입습니다</b> (강아지마다 따로 올릴 필요가 없습니다). 올린 옷은 게임의 <b>포인트 상점</b>에서 포인트로 팔립니다. 실제 쇼핑몰 상품 링크는 <a href="mall.php">쇼핑몰 상품</a>에서 따로 올리세요.');
?>
<style>
.dr-grid { display: grid; grid-template-columns: minmax(300px, 440px) 1fr; gap: 16px; align-items: start; }
@media (max-width: 900px) { .dr-grid { grid-template-columns: 1fr; } }
.dr-view { position: relative; }
#view { display: block; width: 100%; aspect-ratio: 1; border-radius: 14px; background: radial-gradient(circle at 50% 38%, #fffdf8, #e9eef2); touch-action: none; cursor: grab; }
#view:active { cursor: grabbing; }
.dr-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 10px; }
.dr-bar select { max-width: 190px; }
.dr-bar label { white-space: nowrap; }
.seg { display: flex; gap: 6px; flex-wrap: wrap; }
.seg label { display: flex; flex-direction: row; align-items: center; gap: 6px; padding: 8px 13px; border: 1px solid #d5dbe2; border-radius: 999px; cursor: pointer; font-size: 13px; background: #fff; font-weight: 600; }
.seg input { margin: 0; }
.seg label:has(input:checked) { background: #141413; border-color: #141413; color: #fff; }
.dr-note { margin: 4px 0 0; }
#dForm .row { align-items: end; }
.dr-garment img { width: 64px; height: 64px; object-fit: contain; display: block; }
.dr-one { margin: 0 0 12px; padding: 10px 13px; border-radius: 10px; background: #e7f5ec; color: #14532d; font-size: 13px; line-height: 1.55; }
.dr-all { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
.dr-all figure { margin: 0; text-align: center; }
.dr-all canvas { display: block; width: 100%; aspect-ratio: 1; border-radius: 12px; background: radial-gradient(circle at 50% 38%, #fffdf8, #e9eef2); }
.dr-all figcaption { margin-top: 5px; font-size: 13px; font-weight: 600; color: #1c2430; }
.dr-all figcaption small { display: block; min-height: 1.4em; font-weight: 400; color: #7a8493; font-size: 11px; }
</style>
<div class="dr-grid">
  <div class="card dr-view">
    <h2>입혀 본 모습</h2>
    <canvas id="view" width="440" height="440"></canvas>
    <div class="dr-bar">
      <label style="display:flex;flex-direction:row;align-items:center;gap:6px">미리 볼 강아지
        <select id="dogSel"><?php foreach ($dogs as $d): ?><option value="<?php echo (int)$d['id']; ?>" <?php echo $d['vest'] === '' || $d['model'] === '' ? 'disabled' : ''; ?>><?php echo h($d['name']) . ($d['vest'] === '' ? ' (옷 모양 없음)' : ''); ?></option><?php endforeach; ?></select></label>
      <button type="button" class="b sm" id="spinBtn">돌리기 멈춤</button>
      <span class="hint" id="stat">준비 중...</span>
    </div>
    <p class="hint dr-note"><b>강아지를 고르는 칸은 미리 보기용입니다.</b> 옷은 한 번만 올리면 모든 강아지가 입습니다. 끌어서 돌려 보세요. 여기서 보이는 모습이 게임에서 입었을 때와 같습니다.</p>
  </div>

  <div class="card">
    <h2><?php echo $edit ? '옷 고치기' : '새 옷'; ?><?php if ($edit): ?> <a class="hint" href="dress.php" style="margin-left:8px">새 옷 올리기</a><?php endif; ?></h2>
    <form method="post" enctype="multipart/form-data" id="dForm" class="f">
      <?php echo csrf_field(); ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
      <input type="hidden" name="pat_data" id="patData"><input type="hidden" name="thumb_data" id="thumbData">

      <p class="dr-one">✔ <b>한 번만 올리면 끝!</b> 이 옷은 <b>모든 강아지(<?php echo count($dogs); ?>마리)</b>가 입습니다. 강아지마다 따로 올리지 않아도 됩니다. 올린 옷은 포인트 상점에서 포인트로 팔립니다.</p>

      <h3 style="margin:0">1. 무늬</h3>
      <div class="seg" id="modeSeg">
        <label><input type="radio" name="mode" value="tile" <?php echo $cfg['mode'] === 'tile' ? 'checked' : ''; ?>> 반복 무늬 <small>(천 무늬를 가득)</small></label>
        <label><input type="radio" name="mode" value="print" <?php echo $cfg['mode'] === 'print' ? 'checked' : ''; ?>> 그림 한 장 <small>(등에 찍기)</small></label>
        <label><input type="radio" name="mode" value="solid" <?php echo $cfg['mode'] === 'solid' ? 'checked' : ''; ?>> 단색</label>
      </div>
      <div class="row">
        <label data-mode="tile print">무늬 그림 <small>jpg, png, webp (휴대폰 사진도 됩니다). 올리면 자동으로 줄여서 보냅니다<?php echo $edit && $init['tex'] !== '' ? ' · 지금 쓰는 그림이 있습니다. 새로 고르면 바뀝니다' : ''; ?></small>
          <input type="file" id="patInp" name="pat" accept="image/*"></label>
        <label>바탕 색 <small>그림 뒤와 단색 옷에 쓰입니다</small><input type="color" name="color" id="colInp" value="<?php echo h($cfg['color']); ?>"></label>
      </div>
      <div class="row">
        <label data-mode="tile">무늬 반복 <small>많을수록 무늬가 작아집니다 (<span id="repOut"><?php echo (int)$cfg['rep']; ?></span>)</small><input type="range" name="rep" id="repInp" min="1" max="24" value="<?php echo (int)$cfg['rep']; ?>"></label>
        <label data-mode="print">그림 크기 <small>몸 둘레에 대한 % (<span id="sizeOut"><?php echo (int)$cfg['size']; ?></span>)</small><input type="range" name="size" id="sizeInp" min="8" max="90" value="<?php echo (int)$cfg['size']; ?>"></label>
        <label data-mode="print">그림 위치 <small>0 = 머리 쪽, 100 = 엉덩이 쪽 (<span id="posOut"><?php echo (int)$cfg['pos']; ?></span>)</small><input type="range" name="pos" id="posInp" min="0" max="100" value="<?php echo (int)$cfg['pos']; ?>"></label>
      </div>

      <h3 style="margin:6px 0 0">2. 이름과 값</h3>
      <div class="row">
        <label>옷 이름<input type="text" name="name" maxlength="60" required value="<?php echo h($edit ? $edit['name'] : ''); ?>" placeholder="체크 꽃 조끼"></label>
        <label>값 (포인트) <small>0 이면 무료</small><input type="number" name="price" min="0" max="1000000" value="<?php echo $edit ? (int)$edit['price'] : 600; ?>"></label>
        <label>순서<input type="number" name="sort" min="0" max="9999" value="<?php echo $edit ? (int)$edit['sort'] : 100; ?>"></label>
      </div>
      <div class="row">
        <label>설명<input type="text" name="description" maxlength="200" value="<?php echo h($edit ? $edit['description'] : ''); ?>" placeholder="감청 깅엄 체크에 빨간 꽃을 수놓은 조끼"></label>
      </div>
      <div class="row">
        <label>상점 카드 사진 <small>비우면 위 미리보기 모습이 자동으로 쓰입니다. 실제 상품 사진을 쓰려면 올리세요<?php echo $edit && $edit['thumb_path'] !== '' ? ' (지금 사진이 있습니다)' : ''; ?></small><input type="file" id="thumbInp" name="thumb" accept=".jpg,.jpeg,.png,.webp"></label>
      </div>
      <div><button class="b pri" id="saveBtn"><?php echo $edit ? '저장' : '포인트 상점에 올리기'; ?></button> <span class="hint" id="saveStat"></span></div>
    </form>
  </div>
</div>

<div class="card"><h2>모든 강아지가 입은 모습 <small class="hint" id="galStat"></small></h2>
  <p class="hint" style="margin:0 0 12px">옷을 한 번 올리면 아래 강아지가 모두 같은 옷을 입습니다. 무늬나 색을 바꾸면 여기도 바로 바뀝니다.</p>
  <div class="dr-all" id="drAll">
  <?php foreach ($dogs as $d): ?>
    <figure data-dog="<?php echo (int)$d['id']; ?>"><canvas width="320" height="320"></canvas><figcaption><?php echo h($d['name']); ?><small><?php echo $d['vest'] === '' || $d['model'] === '' ? '옷 모양 파일 없음' : '불러오는 중...'; ?></small></figcaption></figure>
  <?php endforeach; if (!$dogs): ?><p class="empty">등록된 강아지가 없습니다.</p><?php endif; ?>
  </div>
</div>

<div class="card"><h2>올린 옷 <small class="hint"><?php echo count($garments); ?>벌 · 모두 포인트 상점에서 팔립니다</small></h2>
  <div class="table-wrap"><table><thead><tr><th>사진</th><th>이름</th><th>무늬</th><th class="num">값</th><th>공개</th><th>관리</th></tr></thead><tbody>
  <?php foreach ($garments as $g): $gc = dress_cfg($g['dress_cfg']); ?>
    <tr class="dr-garment">
      <td><?php if (model_file_ok($g['thumb_path'])): ?><img src="<?php echo h(url($g['thumb_path'])); ?>" alt=""><?php else: ?><?php echo badge('사진 없음', ''); ?><?php endif; ?></td>
      <td><b><?php echo h($g['name']); ?></b><br><span class="hint"><?php echo h($g['description']); ?></span></td>
      <td><?php echo h($modeName[$gc['mode']]); ?><?php if ($gc['mode'] !== 'solid' && !model_file_ok($g['dress_tex'])): ?><br><?php echo badge('그림 없음', 'no'); ?><?php endif; ?></td>
      <td class="num"><?php echo (int)$g['price'] > 0 ? nf($g['price']) . 'P' : '무료'; ?></td>
      <td><?php echo $g['is_active'] ? badge('공개', 'ok') : badge('숨김', 'no'); ?></td>
      <td><div class="acts"><a class="b sm pri" href="dress.php?id=<?php echo (int)$g['id']; ?>">수정</a>
        <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$g['id']; ?>">
          <button class="b sm" name="act" value="toggle"><?php echo $g['is_active'] ? '숨기기' : '공개'; ?></button>
          <button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($g['name'] . '을(를) 지울까요? 이 옷을 산 회원의 기록도 함께 지워집니다.'); ?>">삭제</button></form></div></td>
    </tr>
  <?php endforeach; if (!$garments): ?><tr><td colspan="6" class="empty">아직 올린 옷이 없습니다. 위에서 한 벌 올려 보세요.</td></tr><?php endif; ?>
  </tbody></table></div>
  <p class="hint">새 강아지를 추가했다면 그 강아지의 <b>옷 모양 파일</b>(assets/models/vest/강아지파일이름.glb)도 함께 넣어야 옷을 입힐 수 있습니다. 모양 파일이 없는 강아지는 위 목록에서 (옷 모양 없음) 으로 표시됩니다.</p>
</div>

<script type="importmap">
{ "imports": { "three": "<?php echo h(url('assets/vendor/three/three.module.min.js')); ?>", "three/addons/": "<?php echo h(url('assets/vendor/three/addons/')); ?>", "dogvest": "<?php echo h(asset('assets/js/dogvest.js')); ?>" } }
</script>
<script type="module">
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import * as DV from 'dogvest';

const $ = (id) => document.getElementById(id);
const DOGS = <?php echo json_encode($dogs, $jf); ?>;
const INIT = <?php echo json_encode($init, $jf); ?>;
const st = { mode: INIT.mode, tex: INIT.tex, color: INIT.color, rep: INIT.rep, size: INIT.size, pos: INIT.pos, data: '', file: null };
const stat = $('stat');

/* ---- 폼: 고른 방식에 맞는 칸만 보인다 ---- */
function syncForm() {
  const f = $('dForm'), mode = f.querySelector('[name=mode]:checked').value;
  st.mode = mode;
  f.querySelectorAll('[data-mode]').forEach((e) => e.classList.toggle('hidden', e.getAttribute('data-mode').split(' ').indexOf(mode) < 0));
}

/* ---- 그림 줄이기: 큰 사진도 브라우저에서 줄여 보낸다 (반복 무늬는 1024px JPEG, 그림 한 장은 1400px, 투명하면 PNG) ---- */
function fileToData(file, mode) {
  return new Promise((res, rej) => {
    const url = URL.createObjectURL(file), im = new Image();
    im.onload = () => {
      URL.revokeObjectURL(url);
      const max = mode === 'print' ? 1400 : 1024, k = Math.min(1, max / Math.max(im.naturalWidth, im.naturalHeight, 1));
      const w = Math.max(1, Math.round(im.naturalWidth * k)), h = Math.max(1, Math.round(im.naturalHeight * k));
      const c = document.createElement('canvas'); c.width = w; c.height = h;
      const x = c.getContext('2d'); x.drawImage(im, 0, 0, w, h);
      let alpha = false;
      if (mode === 'print') { const d = x.getImageData(0, 0, w, h).data; for (let i = 3; i < d.length; i += 16) { if (d[i] < 250) { alpha = true; break; } } }
      res(alpha ? c.toDataURL('image/png') : c.toDataURL('image/jpeg', 0.92));
    };
    im.onerror = () => { URL.revokeObjectURL(url); rej(new Error('이미지를 읽지 못했습니다')); };
    im.src = url;
  });
}
async function loadFile() {
  if (!st.file) return;
  try { st.data = await fileToData(st.file, st.mode === 'print' ? 'print' : 'tile'); st.tex = st.data; $('patData').value = st.data; refresh(); }
  catch (e) { stat.textContent = e.message + ' (jpg·png 로 올려 주세요)'; }
}

/* ---- 3D 미리보기 (게임과 같은 dogvest.js) ---- */
const cv = $('view');
const renderer = new THREE.WebGLRenderer({ canvas: cv, antialias: true, alpha: true, preserveDrawingBuffer: true });
renderer.setClearColor(0x000000, 0);
renderer.outputColorSpace = THREE.SRGBColorSpace;
DV.setAnisotropy(renderer.capabilities.getMaxAnisotropy());
const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(30, 1, 0.05, 100);
scene.add(new THREE.HemisphereLight(0xffffff, 0xcdbfa6, 1.9));
const sun = new THREE.DirectionalLight(0xffffff, 2.3); sun.position.set(2.5, 3.5, 3); scene.add(sun);
const fill = new THREE.DirectionalLight(0xffffff, 0.9); fill.position.set(-3, 1.5, -2.5); scene.add(fill);
const stage = new THREE.Group(); scene.add(stage);
function resize() {
  const w = Math.max(200, cv.clientWidth);
  renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
  renderer.setSize(w, w, false);
}
window.addEventListener('resize', resize);
resize();
camera.position.set(0, 0.95, 3.5); camera.lookAt(0, 0.42, 0);

let cur = null, loadTok = 0, spin = true, yawGoal = null;
function dispose(o) {
  o.traverse((n) => {
    if (n.geometry) n.geometry.dispose();
    [].concat(n.material || []).forEach((m) => { if (m.map) m.map.dispose(); m.dispose(); });
  });
}
const garment = () => ({ mode: st.mode, tex: st.tex, color: st.color, rep: st.rep, size: st.size, pos: st.pos });
/* 강아지 모델마다 처음 바라보는 쪽이 달라서, 조끼의 머리 쪽과 엉덩이 쪽 자리로 앞을 알아내 모두 같은 쪽(+z)을 보게 돌린다 (게임은 엉덩이→가슴 방향으로 맞춘다) */
function facingYaw(shape) {
  const uv = shape.geo.attributes.uv, pos = shape.geo.attributes.position, span = shape.vmax - shape.vmin;
  const lo = shape.vmin + span * 0.15, hi = shape.vmax - span * 0.15;
  let fx = 0, fz = 0, nf = 0, bx = 0, bz = 0, nb = 0;
  for (let i = 0; i < uv.count; i++) {
    const v = uv.getY(i);
    if (v <= lo) { fx += pos.getX(i); fz += pos.getZ(i); nf++; } else if (v >= hi) { bx += pos.getX(i); bz += pos.getZ(i); nb++; }
  }
  return nf && nb ? -Math.atan2(fx / nf - bx / nb, fz / nf - bz / nb) : 0;
}
const loadGlb = (url) => new Promise((res, rej) => new GLTFLoader().load(url, res, undefined, rej));
/* 강아지 모델을 키 1 로 맞춰 바닥 가운데에 세우고, 모두 같은 쪽을 보게 돌린 묶음을 만든다 */
function buildDog(gl, shape, d) {
  const root = gl.scene;
  root.updateMatrixWorld(true);
  const box = new THREE.Box3().setFromObject(root), size = box.getSize(new THREE.Vector3());
  root.scale.setScalar(1 / (size.y || 1));                        // 키를 1 로 맞춘다
  root.updateMatrixWorld(true);
  box.setFromObject(root);
  const c = box.getCenter(new THREE.Vector3());
  root.position.set(-c.x, -box.min.y, -c.z);
  const wrap = new THREE.Group(); wrap.rotation.y = (d.rot || 0) * Math.PI / 180 + facingYaw(shape); wrap.add(root);
  return { root: root, wrap: wrap };
}
async function showDog(d) {
  const tok = ++loadTok;
  if (cur) { stage.remove(cur.wrap); dispose(cur.wrap); cur = null; }
  if (!d || !d.model || !d.vest) { stat.textContent = '이 강아지는 옷 모양 파일이 없습니다.'; return; }
  stat.textContent = '불러오는 중...';
  try {
    const [gl, shape] = await Promise.all([loadGlb(d.model), DV.loadShape(d.vest)]);
    if (tok !== loadTok) return;
    const dg = buildDog(gl, shape, d), root = dg.root, wrap = dg.wrap;
    stage.add(wrap);
    const g = garment(), tex = await DV.garmentTexture(g, shape);
    if (tok !== loadTok) { dispose(wrap); stage.remove(wrap); if (tex) tex.dispose(); return; }
    const sm = DV.attach(root, shape, DV.garmentMaterial(g, tex));
    if (!sm) { stat.textContent = '옷을 붙이지 못했습니다.'; return; }
    cur = { wrap: wrap, sm: sm, shape: shape, dog: d };
    stat.textContent = d.name + ' · 끌어서 돌려 보세요';
  } catch (e) { if (tok === loadTok) stat.textContent = '불러오지 못했습니다: ' + (e && e.message ? e.message : e); }
}
let rs = 0, rt = 0;
function refresh() {                                              // 무늬가 바뀌면 옷만 다시 입힌다 (슬라이더를 끌 때 너무 자주 하지 않게 잠깐 모은다)
  galRefresh();
  clearTimeout(rt);
  rt = setTimeout(async () => {
    if (!cur) return;
    const my = ++rs, g = garment();
    const tex = await DV.garmentTexture(g, cur.shape);
    if (my !== rs || !cur) { if (tex) tex.dispose(); return; }
    const old = cur.sm.material;
    cur.sm.material = DV.garmentMaterial(g, tex);
    if (old) { if (old.map) old.map.dispose(); old.dispose(); }
  }, 60);
}
/* 투명한 가장자리를 잘라 내고 강아지가 꽉 차는 정사각형 그림(360px)으로 만든다 */
function trimmed(src) {
  const w = src.width, h = src.height, t = document.createElement('canvas'); t.width = w; t.height = h;
  const x = t.getContext('2d'); x.drawImage(src, 0, 0);
  const d = x.getImageData(0, 0, w, h).data;
  let x0 = w, y0 = h, x1 = -1, y1 = -1;
  for (let yy = 0; yy < h; yy++) for (let xx = 0; xx < w; xx++) { if (d[(yy * w + xx) * 4 + 3] > 8) { if (xx < x0) x0 = xx; if (xx > x1) x1 = xx; if (yy < y0) y0 = yy; if (yy > y1) y1 = yy; } }
  if (x1 < 0) return src.toDataURL('image/png');
  const side = Math.max(x1 - x0, y1 - y0) * 1.12, cx = (x0 + x1) / 2, cy = (y0 + y1) / 2;
  const o = document.createElement('canvas'); o.width = o.height = 360;
  const ox = o.getContext('2d'); ox.imageSmoothingQuality = 'high';
  ox.drawImage(t, cx - side / 2, cy - side / 2, side, side, 0, 0, 360, 360);
  return o.toDataURL('image/png');
}
function snapshot() {                                             // 상점 카드 사진: 비스듬히 본 모습 (그림 한 장은 등 그림이 보이게 뒤쪽 위에서)
  const keep = stage.rotation.y, kp = camera.position.clone(), pr = renderer.getPixelRatio();
  renderer.setPixelRatio(1); renderer.setSize(720, 720, false);   // 크게 그려서 줄이면 또렷하다
  stage.rotation.y = -2.35;
  if (st.mode === 'print') camera.position.set(0, 1.9, 2.6); else camera.position.set(0, 1.35, 3.2);
  camera.lookAt(0, st.mode === 'print' ? 0.4 : 0.36, 0);
  renderer.render(scene, camera);
  let data = '';
  try { data = trimmed(cv); } finally {
    stage.rotation.y = keep; camera.position.copy(kp); camera.lookAt(0, 0.42, 0);
    renderer.setPixelRatio(pr); resize();
  }
  return data;
}
/* ---- 모든 강아지가 입은 모습: 한 번 올린 옷이 강아지마다 어떻게 보이는지 한눈에 (강아지마다 따로 올리는 것이 아님) ---- */
const GW = 320;
const GAL = DOGS.map((d) => { const fig = document.querySelector('#drAll figure[data-dog="' + d.id + '"]'); return { d: d, cv: fig ? fig.querySelector('canvas') : null, msg: fig ? fig.querySelector('small') : null, wrap: null, sm: null, shape: null }; }).filter((it) => it.cv);
const galStat = $('galStat');
let gr = null, gscene = null, gcam = null, gstage = null, gVer = 0, gTimer = 0;
function galInit() {
  gr = new THREE.WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
  gr.setClearColor(0x000000, 0);
  gr.outputColorSpace = THREE.SRGBColorSpace;
  gr.setPixelRatio(1); gr.setSize(GW, GW, false);
  gscene = new THREE.Scene();
  gcam = new THREE.PerspectiveCamera(30, 1, 0.05, 100);
  gscene.add(new THREE.HemisphereLight(0xffffff, 0xcdbfa6, 1.9));
  const gs = new THREE.DirectionalLight(0xffffff, 2.3); gs.position.set(2.5, 3.5, 3); gscene.add(gs);
  const gf = new THREE.DirectionalLight(0xffffff, 0.9); gf.position.set(-3, 1.5, -2.5); gscene.add(gf);
  gstage = new THREE.Group(); gstage.rotation.y = -2.35; gscene.add(gstage);       // 카드 사진과 같은 비스듬한 각도
}
function galDraw(it) {
  GAL.forEach((o) => { if (o.wrap) o.wrap.visible = o === it; });
  const pr = st.mode === 'print';                                 // 그림 한 장은 등 그림이 보이게 뒤쪽 위에서
  gcam.position.set(0, pr ? 1.9 : 1.35, pr ? 2.6 : 3.2);
  gcam.lookAt(0, pr ? 0.4 : 0.36, 0);
  gr.render(gscene, gcam);
  const c = it.cv.getContext('2d');
  c.clearRect(0, 0, it.cv.width, it.cv.height);
  c.drawImage(gr.domElement, 0, 0, it.cv.width, it.cv.height);
}
async function galBuild() {
  const todo = GAL.filter((it) => it.d.model && it.d.vest);
  if (!todo.length) { galStat.textContent = ''; return; }
  galInit();
  let n = 0;
  for (const it of todo) {
    galStat.textContent = '불러오는 중 (' + n + '/' + todo.length + ')';
    try {
      const v = gVer;
      const [gl, shape] = await Promise.all([loadGlb(it.d.model), DV.loadShape(it.d.vest)]);
      const dg = buildDog(gl, shape, it.d);
      gstage.add(dg.wrap);
      const g = garment(), tex = await DV.garmentTexture(g, shape, 1024);
      const sm = DV.attach(dg.root, shape, DV.garmentMaterial(g, tex));
      if (!sm) { gstage.remove(dg.wrap); dispose(dg.wrap); it.msg.textContent = '옷을 붙이지 못했습니다'; n++; continue; }
      it.wrap = dg.wrap; it.sm = sm; it.shape = shape;
      galDraw(it);
      it.msg.textContent = '';
      if (v !== gVer) galRefresh();                               // 불러오는 동안 무늬가 바뀌었으면 다시 입힌다
    } catch (e) { it.msg.textContent = '불러오지 못했습니다'; }
    n++;
  }
  galStat.textContent = '';
}
function galRefresh() {                                           // 무늬가 바뀌면 이미 불러온 강아지들에게 새 무늬를 입히고 다시 그린다
  gVer++;
  clearTimeout(gTimer);
  gTimer = setTimeout(async () => {
    const my = gVer, g = garment();
    for (const it of GAL) {
      if (!it.sm) continue;
      const tex = await DV.garmentTexture(g, it.shape, 1024);
      if (my !== gVer) { if (tex) tex.dispose(); return; }        // 그 사이 또 바뀌었다
      const old = it.sm.material;
      it.sm.material = DV.garmentMaterial(g, tex);
      if (old) { if (old.map) old.map.dispose(); old.dispose(); }
      galDraw(it);
    }
  }, 250);
}
window.__dressGallery = { GAL: GAL, get ready() { return GAL.filter((it) => it.sm).length; } };

// 끌어서 돌리기
let drag = null;
cv.addEventListener('pointerdown', (e) => { drag = { x: e.clientX, y: stage.rotation.y }; spin = false; $('spinBtn').textContent = '돌리기 시작'; cv.setPointerCapture(e.pointerId); });
cv.addEventListener('pointermove', (e) => { if (drag) stage.rotation.y = drag.y + (e.clientX - drag.x) * 0.012; });
cv.addEventListener('pointerup', () => { drag = null; });
$('spinBtn').addEventListener('click', () => { spin = !spin; $('spinBtn').textContent = spin ? '돌리기 멈춤' : '돌리기 시작'; });
(function loop() {
  requestAnimationFrame(loop);
  if (spin && !drag) stage.rotation.y += 0.006;
  renderer.render(scene, camera);
}());
window.__dressPreview = { st, snapshot, get cur() { return cur; }, stage, camera, renderer };

/* ---- 이벤트 ---- */
$('modeSeg').addEventListener('change', () => { syncForm(); if (st.file) loadFile(); else refresh(); });
$('patInp').addEventListener('change', (e) => { st.file = e.target.files[0] || null; if (st.file) { stat.textContent = '그림 줄이는 중...'; loadFile().then(() => { if (cur) stat.textContent = cur.dog.name + ' · 끌어서 돌려 보세요'; }); } });
$('colInp').addEventListener('input', (e) => { st.color = e.target.value; refresh(); });
[['repInp', 'repOut', 'rep'], ['sizeInp', 'sizeOut', 'size'], ['posInp', 'posOut', 'pos']].forEach((a) => {
  $(a[0]).addEventListener('input', (e) => { st[a[2]] = +e.target.value; $(a[1]).textContent = e.target.value; refresh(); });
});
$('dogSel').addEventListener('change', () => showDog(DOGS.find((d) => d.id === +$('dogSel').value)));
$('dForm').addEventListener('submit', () => {
  if (st.data) {                                                  // 줄여 둔 그림만 보낸다 (원본 파일은 보내지 않는다)
    $('patData').value = st.data;
    try { $('patInp').value = ''; } catch (e) { /* 지우지 못해도 서버가 줄인 그림을 먼저 쓴다 */ }
  }
  if (!$('thumbInp').files.length && cur) { try { $('thumbData').value = snapshot(); } catch (e) { /* 못 찍으면 사진 없이 올린다 */ } }
  $('saveStat').textContent = '올리는 중...';
});
syncForm();
const first = DOGS.find((d) => d.vest && d.model);
if (first) { $('dogSel').value = first.id; } else { stat.textContent = '옷 모양 파일이 있는 강아지가 없습니다.'; }
(first ? showDog(first) : Promise.resolve()).then(galBuild);          // 큰 미리보기가 먼저, 그다음 모든 강아지
</script>
<?php admin_foot();
