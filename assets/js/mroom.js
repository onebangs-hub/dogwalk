/**
 * 도그워크 - 강아지 음악방 (mroom.php)
 *   - 작은 3D 방: 벽의 TV(유튜브 플레이어, HTML), 방석에 앉은 내 강아지, 양옆 스피커. 음악이 나오면 강아지가 몸을 살랑이고 음표가 떠오른다
 *     (잠잘 때 칸이면 음표 대신 Z 가 떠오르고 강아지가 천천히 숨 쉰다)
 *   - 재생은 유튜브 IFrame Player API 로만 한다 (플레이어는 늘 화면에 보인다)
 */
import * as THREE from 'three';
import { gltfLoader } from './gltf.js';                     // GLB 읽기 (Draco 압축 모델 포함)

const C = window.MROOM_CFG || {};
const $ = (id) => document.getElementById(id);
const room = $('mrRoom');
const store = (k, v) => { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { /* 저장소를 못 쓰면 무시 */ } return null; };
const esc = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ---------- 3D 방 ---------- */
const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: false });
renderer.setPixelRatio(Math.min(2, window.devicePixelRatio || 1));
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.shadowMap.enabled = true; renderer.shadowMap.type = THREE.PCFSoftShadowMap;
room.prepend(renderer.domElement);
const scene = new THREE.Scene();
scene.background = new THREE.Color(0xf3e3c7);
const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 50);
scene.add(new THREE.HemisphereLight(0xfff6e8, 0xb08a60, 1.25));
const sun = new THREE.DirectionalLight(0xffe7c2, 1.6);
sun.position.set(2.2, 4.5, 3.2); sun.castShadow = true; sun.shadow.mapSize.set(1024, 1024);
Object.assign(sun.shadow.camera, { left: -3, right: 3, top: 3, bottom: -3, near: 0.5, far: 12 });
scene.add(sun);
const lampLight = new THREE.PointLight(0xffc27a, 0, 4, 1.6); lampLight.position.set(-1.75, 1.25, 0.2); scene.add(lampLight);

const mat = (color, rough = 0.85, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: rough, ...extra });
const add = (geo, m, x, y, z, parent = scene) => { const o = new THREE.Mesh(geo, m); o.position.set(x, y, z); o.castShadow = true; o.receiveShadow = true; parent.add(o); return o; };
// 벽·바닥·걸레받이·러그
add(new THREE.PlaneGeometry(14, 6), mat(0xf6e9d4), 0, 3, -2.2).castShadow = false;
const floor = add(new THREE.PlaneGeometry(14, 10), mat(0xc79a68, 0.75), 0, 0, 1.8); floor.rotation.x = -Math.PI / 2; floor.castShadow = false;
add(new THREE.BoxGeometry(14, 0.14, 0.05), mat(0xe2c9a4), 0, 0.07, -2.17);
for (let i = -6; i < 7; i++) add(new THREE.BoxGeometry(0.012, 0.002, 10), mat(0xb3875a), i * 0.55, 0.001, 1.8).castShadow = false;   // 마루 줄
const rug = add(new THREE.CircleGeometry(1.25, 48), mat(0xf2d6a2, 0.95), 0, 0.004, 0.45); rug.rotation.x = -Math.PI / 2; rug.scale.set(1.25, 1, 1); rug.castShadow = false;
const rugRing = add(new THREE.RingGeometry(1.05, 1.13, 48), mat(0xd99a4e, 0.95), 0, 0.006, 0.45); rugRing.rotation.x = -Math.PI / 2; rugRing.scale.set(1.25, 1, 1); rugRing.castShadow = false;
// 방석 (도톰한 도넛 + 가운데)
const cushion = new THREE.Group(); cushion.position.set(0, 0, 0.55); scene.add(cushion);
add(new THREE.TorusGeometry(0.42, 0.13, 18, 40), mat(0x8b5a3c, 0.9), 0, 0.12, 0, cushion).rotation.x = Math.PI / 2;
add(new THREE.CylinderGeometry(0.42, 0.42, 0.1, 40), mat(0xe9c49a, 0.95), 0, 0.07, 0, cushion);
// 스피커 두 개 (음악에 맞춰 울렁인다)
const speakers = [-1, 1].map((s) => {
  const g = new THREE.Group(); g.position.set(s * 1.75, 0, -1.55); g.rotation.y = -s * 0.25; scene.add(g);
  add(new THREE.BoxGeometry(0.5, 0.95, 0.42), mat(0x4a3628, 0.6), 0, 0.475, 0, g);
  const cone = add(new THREE.CylinderGeometry(0.15, 0.15, 0.03, 32), mat(0x1d1712, 0.4), 0, 0.36, 0.215, g); cone.rotation.x = Math.PI / 2;
  const tw = add(new THREE.CylinderGeometry(0.06, 0.06, 0.03, 24), mat(0x1d1712, 0.4), 0, 0.72, 0.215, g); tw.rotation.x = Math.PI / 2;
  return { g, cone, tw };
});
// 스탠드와 화분
const lamp = new THREE.Group(); lamp.position.set(-2.35, 0, -0.6); scene.add(lamp);
add(new THREE.CylinderGeometry(0.16, 0.18, 0.04, 24), mat(0x3b2d22), 0, 0.02, 0, lamp);
add(new THREE.CylinderGeometry(0.02, 0.02, 1.3, 12), mat(0x3b2d22), 0, 0.67, 0, lamp);
const shade = add(new THREE.CylinderGeometry(0.17, 0.28, 0.3, 28, 1, true), mat(0xfff1d6, 0.9, { side: THREE.DoubleSide, emissive: 0xffc27a, emissiveIntensity: 0.15 }), 0, 1.4, 0, lamp);
const plant = new THREE.Group(); plant.position.set(2.4, 0, -0.5); scene.add(plant);
add(new THREE.CylinderGeometry(0.2, 0.15, 0.38, 20), mat(0xd27d4e), 0, 0.19, 0, plant);
for (let i = 0; i < 7; i++) { const l = add(new THREE.SphereGeometry(0.16, 12, 10), mat(0x5b9a56, 0.8), Math.sin(i * 2.4) * 0.14, 0.48 + (i % 3) * 0.14, Math.cos(i * 2.4) * 0.12, plant); l.scale.set(0.8, 1.25, 0.8); }

// 내 강아지: 방석 위에 앉힌다 (모델이 없으면 간단한 강아지 모양)
const dogWrap = new THREE.Group(); dogWrap.position.set(0, 0.12, 0.55); scene.add(dogWrap);
const dogBody = new THREE.Group(); dogWrap.add(dogBody);
let dogH = 0.62;
function fallbackDog() {
  const fur = mat(0xe6c49a, 0.95), dark = mat(0x3a2a1e, 0.5);
  add(new THREE.SphereGeometry(0.2, 20, 16), fur, 0, 0.22, 0, dogBody).scale.set(1, 0.95, 1.2);
  add(new THREE.SphereGeometry(0.16, 20, 16), fur, 0, 0.46, 0.1, dogBody);
  [-1, 1].forEach((s) => { const e = add(new THREE.SphereGeometry(0.07, 12, 10), mat(0xc99a6a), s * 0.13, 0.5, 0.06, dogBody); e.scale.set(0.7, 1.4, 0.7); });
  add(new THREE.SphereGeometry(0.03, 10, 8), dark, 0, 0.44, 0.26, dogBody);
  [-1, 1].forEach((s) => add(new THREE.SphereGeometry(0.022, 10, 8), dark, s * 0.06, 0.5, 0.23, dogBody));
  dogH = 0.6;
}
if (C.dog && C.dog.src) {
  gltfLoader().load(C.dog.src, (g) => {
    const m = g.scene; m.updateMatrixWorld(true);
    const box = new THREE.Box3().setFromObject(m), size = box.getSize(new THREE.Vector3());
    m.scale.setScalar(0.62 / (size.y || 1)); m.updateMatrixWorld(true);
    box.setFromObject(m); const c = box.getCenter(new THREE.Vector3());
    m.position.x -= c.x; m.position.z -= c.z; m.position.y -= box.min.y;
    m.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.receiveShadow = true; } });
    const w = new THREE.Group(); w.rotation.y = ((C.dog.rot || 0) * Math.PI) / 180; w.add(m);
    dogBody.add(w);
  }, undefined, fallbackDog);
} else fallbackDog();
dogWrap.rotation.y = -0.85;                                    // 보는 사람 쪽으로 비스듬히 앉는다

// 떠오르는 음표 / Z
function glyphTex(ch, color) {
  const c = document.createElement('canvas'); c.width = c.height = 128;
  const x = c.getContext('2d'); x.font = 'bold 96px sans-serif'; x.textAlign = 'center'; x.textBaseline = 'middle';
  x.lineWidth = 10; x.strokeStyle = 'rgba(255,255,255,.9)'; x.strokeText(ch, 64, 70); x.fillStyle = color; x.fillText(ch, 64, 70);
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}
const NOTE_TEX = [glyphTex('♪', '#cf6a2e'), glyphTex('♫', '#8e5bd8'), glyphTex('♪', '#2f93d8'), glyphTex('♬', '#e85d9a')];
const Z_TEX = glyphTex('z', '#6b7fb8');
const floaters = [];
function spawn(tex, x, y, z, s) {
  const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false }));
  sp.position.set(x, y, z); sp.scale.setScalar(s); scene.add(sp);
  floaters.push({ sp, t: 0, life: 2.6 + Math.random(), vx: (Math.random() - 0.5) * 0.25, ph: Math.random() * 6, s });
}

function resize() {
  const w = room.clientWidth, h = room.clientHeight;
  renderer.setSize(w, h, false); camera.aspect = w / h;
  // 좁은 화면일수록 조금 물러나 방석·강아지가 TV 아래에 다 들어오게
  const back = w < 480 ? 5.6 : w < 760 ? 5.0 : 4.6;
  camera.fov = w / h < 0.9 ? 48 : 38; camera.updateProjectionMatrix();
  camera.position.set(0, 1.6, back);
  // TV(HTML) 아래 빈 곳 한가운데에 방석이 오도록 바라보는 높이를 맞춘다
  const tv = room.querySelector('.mr-tv'), r0 = room.getBoundingClientRect(), r1 = tv.getBoundingClientRect();
  const fb = Math.min(0.8, (r1.bottom - r0.top) / Math.max(1, h)), want = fb + (1 - fb) * 0.5;
  const p = new THREE.Vector3(); let lo = -2, hi = 4;
  for (let i = 0; i < 24; i++) {
    const ly = (lo + hi) / 2; camera.lookAt(0, ly, 0); camera.updateMatrixWorld(true);
    p.set(0, 0.3, 0.55).project(camera);
    if ((1 - p.y) / 2 < want) lo = ly; else hi = ly;
  }
  camera.lookAt(0, (lo + hi) / 2, 0);
}
new ResizeObserver(resize).observe(room); resize();

/* ---------- 재생 상태 ---------- */
const S = { cat: null, queue: [], idx: -1, playing: false, repeat: store('mr_repeat') === '1', shuffle: store('mr_shuffle') === '1', vol: Math.max(0, Math.min(100, parseInt(store('mr_vol') || '40', 10))), errRun: 0 };
let player = null, ytReady = false, pendingStart = null;

function nowMsg(t, sec) {
  const el = $('mrNow'); el.textContent = t;
  clearTimeout(nowMsg.tm);
  if (sec) nowMsg.tm = setTimeout(() => { const s = S.queue[S.idx]; el.textContent = s ? '♪ ' + s.title : ''; }, sec * 1000);
}
function setPlaying(on) {
  S.playing = on; room.classList.toggle('on', on);
  $('mrPlay').classList.toggle('playing', on); $('mrPlay').setAttribute('aria-label', on ? '멈춤' : '재생');
}
function drawList() {
  const items = C.list[S.cat] || [];
  const cur = S.queue[S.idx];
  $('mrList').innerHTML = items.length ? items.map((s, i) => `<li data-i="${i}" class="${cur && cur.id === s.id && S.qcat === S.cat ? 'on' : ''}">
      <span class="n">${cur && cur.id === s.id && S.qcat === S.cat ? (S.playing ? '♪' : '❚❚') : i + 1}</span>
      <img src="https://i.ytimg.com/vi/${esc(s.yt)}/mqdefault.jpg" alt="" loading="lazy">
      <span class="t"><b>${esc(s.title)}</b><span>${esc(s.ch)}</span></span><span class="len">${esc(s.len)}</span></li>`).join('')
    : '<li class="none">이 칸에는 아직 곡이 없어요. 다른 칸을 골라 보세요.</li>';
  document.querySelectorAll('#mrCats button').forEach((b) => b.classList.toggle('on', b.dataset.cat === S.cat));
}
function pickCat(c) { S.cat = c; store('mr_cat', c); drawList(); }

function loadYT() {
  if (window.YT && window.YT.Player) { onYT(); return; }
  window.onYouTubeIframeAPIReady = onYT;
  const s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; s.async = true;
  s.onerror = () => nowMsg('유튜브에 연결하지 못했어요. 잠시 뒤 다시 눌러 주세요.', 4);
  document.head.appendChild(s);
}
function onYT() {
  if (player) return;
  player = new window.YT.Player('ytPlayer', {
    width: '100%', height: '100%',
    playerVars: { playsinline: 1, rel: 0, controls: 1, origin: location.origin },
    events: {
      onReady: () => { ytReady = true; player.setVolume(S.vol); if (pendingStart) { const p = pendingStart; pendingStart = null; start(p); } },
      onStateChange: (e) => {
        const st = e.data, Y = window.YT.PlayerState;
        if (st === Y.PLAYING) { S.errRun = 0; setPlaying(true); drawList(); }
        else if (st === Y.PAUSED || st === Y.CUED) { setPlaying(false); drawList(); }
        else if (st === Y.ENDED) { setPlaying(false); if (S.repeat) { player.seekTo(0); player.playVideo(); } else next(true); }
      },
      onError: () => {                                            // 지울 수도, 퍼가기를 막을 수도 있다: 다음 곡으로
        S.errRun++; setPlaying(false);
        if (S.errRun >= Math.max(1, S.queue.length)) { nowMsg('지금은 이 칸의 곡을 틀 수 없어요. 다른 칸을 골라 주세요.'); return; }
        nowMsg('이 곡은 지금 틀 수 없어 다음 곡으로 넘어가요.', 3);
        setTimeout(() => next(true), 1500);
      },
    },
  });
}
function start(i) {
  const s = S.queue[i]; if (!s) return;
  S.idx = i; room.classList.add('has'); nowMsg('♪ ' + s.title);
  if (!ytReady) { pendingStart = i; loadYT(); return; }
  player.loadVideoById(s.yt);
  walkKeep();
  fetch(C.api, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
    body: 'act=play&id=' + s.id + '&csrf=' + encodeURIComponent(C.csrf) }).catch(() => { });
  drawList();
}
function playFrom(cat, i) { S.qcat = cat; S.queue = (C.list[cat] || []).slice(); start(i); }
function next(auto) {
  if (!S.queue.length) return;
  let i = S.shuffle && S.queue.length > 1 ? (S.idx + 1 + Math.floor(Math.random() * (S.queue.length - 1))) % S.queue.length : S.idx + 1;
  if (i >= S.queue.length) { if (auto && !S.shuffle) i = 0; else i = 0; }
  start(i);
}
function prev() {
  if (!S.queue.length) return;
  if (player && ytReady && player.getCurrentTime && player.getCurrentTime() > 4) { player.seekTo(0); return; }   // 곡 앞부분이 아니면 처음부터
  start((S.idx - 1 + S.queue.length) % S.queue.length);
}

$('mrCats').addEventListener('click', (e) => { const b = e.target.closest('button'); if (b) pickCat(b.dataset.cat); });
$('mrList').addEventListener('click', (e) => {
  const li = e.target.closest('li[data-i]'); if (!li) return;
  const i = +li.dataset.i, s = (C.list[S.cat] || [])[i], cur = S.queue[S.idx];
  if (cur && s && cur.id === s.id && S.qcat === S.cat && player && ytReady) { S.playing ? player.pauseVideo() : player.playVideo(); return; }
  playFrom(S.cat, i);
});
$('mrPlay').addEventListener('click', () => {
  if (S.idx < 0) { const items = C.list[S.cat] || []; if (items.length) playFrom(S.cat, S.shuffle ? Math.floor(Math.random() * items.length) : 0); else nowMsg('이 칸에는 아직 곡이 없어요.', 3); return; }
  if (!player || !ytReady) return;
  S.playing ? player.pauseVideo() : player.playVideo();
});
$('mrNext').addEventListener('click', () => next(false));
// 산책하면서 듣기 (체크하면 계속 켜져 있다): 음악방에서 곡을 고를 때마다 그 곡과 칸 목록을 남겨 두고,
// 음악방을 닫으면 산책 화면 구석의 작은 TV 에서 이어 튼다. 다음 산책을 시작할 때도 마지막 곡부터 다시 나온다
const walkOn = () => store('dw_walkmusic_on') === '1';
function walkData() {
  let queue = S.queue, idx = S.idx;
  if (idx < 0 || !queue.length) { queue = (C.list[S.cat] || []).slice(); idx = 0; }
  if (!queue.length) return null;
  return { queue: queue.map((s) => ({ id: s.id, yt: s.yt, title: s.title })), idx };
}
function walkKeep() {
  if (!walkOn()) return;
  const data = walkData(); if (!data) return;
  try { localStorage.setItem('dw_walkmusic', JSON.stringify(data)); } catch (e) { /* 저장 못 해도 이번 곡은 나온다 */ }
  let inWalk = false;
  try { inWalk = window.parent !== window && !!window.parent.dwWalkMusic; } catch (e) { inWalk = false; }
  if (inWalk) window.parent.postMessage({ type: 'dw-walkmusic-pick', data }, location.origin);   // 음악방을 닫으면 이어 튼다
}
$('mrWalk').checked = walkOn();
$('mrWalk').addEventListener('change', (e) => {
  store('dw_walkmusic_on', e.target.checked ? '1' : '0');
  if (e.target.checked) { walkKeep(); nowMsg(S.idx >= 0 ? '음악방을 닫아도 이 곡이 산책 화면에서 이어서 나와요.' : '곡을 고르면 산책하는 동안 계속 나와요.', 4); }
  else nowMsg('산책하면서 듣기를 껐어요.', 3);
});
$('mrPrev').addEventListener('click', prev);
const opt = (id, key) => { const b = $(id); b.setAttribute('aria-pressed', S[key] ? 'true' : 'false');
  b.addEventListener('click', () => { S[key] = !S[key]; b.setAttribute('aria-pressed', S[key] ? 'true' : 'false'); store('mr_' + key, S[key] ? '1' : '0'); }); };
opt('mrRepeat', 'repeat'); opt('mrShuffle', 'shuffle');
$('mrVol').value = S.vol;
$('mrVol').addEventListener('input', (e) => { S.vol = +e.target.value; store('mr_vol', String(S.vol)); if (player && ytReady) player.setVolume(S.vol); });

const cats = Object.keys(C.cats || {});
const saved = store('mr_cat');
pickCat(cats.indexOf(saved) >= 0 ? saved : (cats.find((c) => (C.list[c] || []).length) || cats[0]));

/* ---------- 움직임 ---------- */
const clock = new THREE.Clock(); let el = 0, spawnT = 0, beat = 0;
function frame() {
  requestAnimationFrame(frame);
  const dt = Math.min(0.05, clock.getDelta()); el += dt;
  const sleep = S.qcat === 'sleep', on = S.playing;
  beat += dt * (on ? (sleep ? 1.2 : 2.2) : 0.8);
  // 강아지: 늘 천천히 숨 쉬고, 음악이 나오면 살랑살랑
  const br = Math.sin(el * (sleep && on ? 1.4 : 2.4));
  dogBody.scale.set(1 + br * 0.012, 1 + br * 0.018, 1 + br * 0.012);
  const sway = on && !sleep ? 1 : 0;
  dogBody.rotation.z += ((sway ? Math.sin(beat * Math.PI) * 0.07 : 0) - dogBody.rotation.z) * Math.min(1, dt * 6);
  dogBody.rotation.x += ((sleep && on ? 0.12 : 0) - dogBody.rotation.x) * Math.min(1, dt * 2);   // 잠잘 때는 고개를 살짝 숙인다
  dogBody.position.y = sway ? Math.abs(Math.sin(beat * Math.PI)) * 0.025 : 0;
  // 스피커 울렁임, 스탠드 불
  const pulse = on ? Math.pow(Math.abs(Math.sin(beat * Math.PI)), 6) : 0;
  speakers.forEach((s) => { s.cone.scale.set(1 + pulse * 0.18, 1, 1 + pulse * 0.18); s.tw.scale.set(1 + pulse * 0.1, 1, 1 + pulse * 0.1); });
  lampLight.intensity += ((on ? 1.2 : 0.35) - lampLight.intensity) * Math.min(1, dt * 2);
  shade.material.emissiveIntensity = 0.12 + lampLight.intensity * 0.25;
  // 음표 / Z
  if (on) {
    spawnT -= dt;
    if (spawnT <= 0) {
      if (sleep) { spawnT = 1.1; spawn(Z_TEX, 0.12, dogH + 0.25, 0.6, 0.18 + Math.random() * 0.08); }
      else { spawnT = 0.45 + Math.random() * 0.3; const s = speakers[Math.random() < 0.5 ? 0 : 1].g.position; spawn(NOTE_TEX[Math.floor(Math.random() * NOTE_TEX.length)], s.x * 0.92, 1.05, s.z + 0.3, 0.26 + Math.random() * 0.1); }
    }
  }
  for (let i = floaters.length - 1; i >= 0; i--) {
    const f = floaters[i]; f.t += dt;
    const k = f.t / f.life;
    f.sp.position.y += dt * 0.42; f.sp.position.x += (f.vx + Math.sin(f.t * 2.4 + f.ph) * 0.18) * dt;
    f.sp.material.opacity = k < 0.15 ? k / 0.15 : 1 - Math.max(0, (k - 0.6) / 0.4);
    f.sp.scale.setScalar(f.s * (0.7 + Math.min(1, k * 3) * 0.3));
    if (k >= 1) { scene.remove(f.sp); f.sp.material.dispose(); floaters.splice(i, 1); }
  }
  renderer.render(scene, camera);
}
frame();
