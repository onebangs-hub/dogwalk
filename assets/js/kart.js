/*
 * 도그워크(DogWalk) 게임장 - 멍멍 카트
 *   내 보호자 캐릭터가 카트를 몰고, 내 강아지가 뒷자리에 탄다. 다른 강아지 셋이 모는 카트와 한강 공원 서킷을 세 바퀴 달린다.
 *   조작: ←→ 방향 · ↑ 가속 · ↓ 브레이크 · Shift 드리프트 · Ctrl/Space 부스터 · R 길로 돌아가기 · Esc 멈춤
 *   드리프트로 미끄러지며 돌면 게이지가 차고, 다 차면 부스터(최대 2개)가 생긴다. 출발 신호에 맞춰 가속하면 출발 부스터.
 *   휴대폰은 자동으로 달리고 화면 단추로 조작한다.
 *   물리는 땅 위 2차원(앞뒤 속도 + 미끄러짐)으로 단순하게 하고, 길은 중심선 점들로 '얼마나 왔는지·길에서 얼마나 벗어났는지'를 잰다.
 */
import * as THREE from 'three';
import { gltfLoader } from './gltf.js';                     // GLB 읽기 (Draco 압축 모델 포함)

const C = window.KART || {};
const $ = (id) => document.getElementById(id);
const LAPS = C.laps || 3;
const TOUCH = matchMedia('(pointer: coarse)').matches || 'ontouchstart' in window;
const clamp = (v, a, b) => (v < a ? a : v > b ? b : v);
const wrapA = (a) => { while (a > Math.PI) a -= Math.PI * 2; while (a < -Math.PI) a += Math.PI * 2; return a; };

/* ---------- 화면 ---------- */
const view = $('view');
const renderer = new THREE.WebGLRenderer({ antialias: !TOUCH, powerPreference: 'high-performance' });
renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, TOUCH ? 1.25 : 1.6));
renderer.setSize(innerWidth, innerHeight);
renderer.outputColorSpace = THREE.SRGBColorSpace;
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
view.appendChild(renderer.domElement);
const scene = new THREE.Scene();
const camera = new THREE.PerspectiveCamera(70, innerWidth / innerHeight, 0.3, 1600);
addEventListener('resize', () => { renderer.setSize(innerWidth, innerHeight); camera.aspect = innerWidth / innerHeight; camera.updateProjectionMatrix(); });

function canvasTex(w, h, draw, repeat) {
  const c = document.createElement('canvas'); c.width = w; c.height = h; draw(c.getContext('2d'), w, h);
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4;
  if (repeat) { t.wrapS = t.wrapT = THREE.RepeatWrapping; }
  return t;
}
// 하늘: 위는 파랗고 아래는 밝게
scene.background = canvasTex(4, 256, (g, w, h) => { const gr = g.createLinearGradient(0, 0, 0, h); gr.addColorStop(0, '#5aa7e8'); gr.addColorStop(0.55, '#a9d6f5'); gr.addColorStop(1, '#eaf6ff'); g.fillStyle = gr; g.fillRect(0, 0, w, h); });
scene.fog = new THREE.Fog(0xcfe6f5, 180, 720);
scene.add(new THREE.HemisphereLight(0xdff1ff, 0x5c7a3a, 1.05));
const sun = new THREE.DirectionalLight(0xfff3dd, 2.1);
sun.position.set(60, 120, 40); sun.castShadow = true;
sun.shadow.mapSize.set(TOUCH ? 1024 : 2048, TOUCH ? 1024 : 2048);
Object.assign(sun.shadow.camera, { left: -40, right: 40, top: 40, bottom: -40, near: 10, far: 300 });
sun.shadow.bias = -0.0006;
scene.add(sun, sun.target);

/* ---------- 서킷: 한강 공원을 도는 닫힌 길 ---------- */
const W = 14;                                          // 길 폭(m)
// 구불구불 어려운 코스 (약 1.5km): 출발 뒤 시케인 → 넓은 오른쪽 → 머리핀(V) → S자 → 왼쪽 큰 고리 → 뾰족한 머리핀 → 마지막 직선
const CTRL = [[0, 0], [100, 0], [150, 15], [158, 55], [125, 80], [145, 115], [200, 135], [240, 175], [230, 230], [185, 250], [150, 215], [125, 190], [95, 225], [55, 262],
  [0, 255], [-30, 215], [5, 180], [-15, 140], [-70, 145], [-110, 185], [-165, 200], [-205, 165], [-195, 110], [-150, 110], [-135, 70], [-170, 40], [-120, 10], [-60, 15]];
const curve = new THREE.CatmullRomCurve3(CTRL.map((p) => new THREE.Vector3(p[0], 0, p[1])), true, 'centripetal');
const N = 1200;
const P = curve.getSpacedPoints(N).slice(0, N);       // 같은 간격의 중심선 점
const LEN = curve.getLength(), DS = LEN / N;
const T = [], R = [];                                  // 앞 방향, 오른쪽 방향
for (let i = 0; i < N; i++) {
  const a = P[(i - 1 + N) % N], b = P[(i + 1) % N];
  const t = new THREE.Vector3(b.x - a.x, 0, b.z - a.z).normalize();
  T.push(t); R.push(new THREE.Vector3(-t.z, 0, t.x));
}
const turnAhead = (i, k) => Math.abs(wrapA(Math.atan2(T[(i + k) % N].x, T[(i + k) % N].z) - Math.atan2(T[i].x, T[i].z)));

function ribbon(off0, off1, y, vScale) {             // 중심선을 따라 off0~off1(오른쪽 +) 띠
  const pos = [], uv = [], idx = [];
  let s = 0;
  for (let i = 0; i <= N; i++) {
    const k = i % N, p = P[k], r = R[k];
    pos.push(p.x + r.x * off0, y, p.z + r.z * off0, p.x + r.x * off1, y, p.z + r.z * off1);
    uv.push(0, s / vScale, 1, s / vScale);
    s += DS;
    if (i < N) { const a = i * 2; idx.push(a, a + 1, a + 2, a + 1, a + 3, a + 2); }   // 면이 위를 보게 (아래를 보면 안 그려진다)
  }
  const g = new THREE.BufferGeometry();
  g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
  g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
  g.setIndex(idx); g.computeVertexNormals();
  return g;
}
const asphalt = canvasTex(256, 512, (g, w, h) => {
  g.fillStyle = '#4a4d52'; g.fillRect(0, 0, w, h);
  for (let i = 0; i < 9000; i++) { const v = 60 + Math.random() * 40 | 0; g.fillStyle = `rgba(${v},${v},${v + 4},0.35)`; g.fillRect(Math.random() * w, Math.random() * h, 2, 2); }
  g.fillStyle = '#f4f1e6'; g.fillRect(w / 2 - 3, 0, 6, h * 0.45);              // 가운데 점선
  g.fillStyle = 'rgba(255,255,255,.85)'; g.fillRect(6, 0, 5, h); g.fillRect(w - 11, 0, 5, h);   // 가장자리 선
}, true);
const road = new THREE.Mesh(ribbon(-W / 2, W / 2, 0.03, 12), new THREE.MeshStandardMaterial({ map: asphalt, roughness: 0.92 }));
road.receiveShadow = true; scene.add(road);
const curbTex = canvasTex(64, 128, (g, w, h) => { g.fillStyle = '#e8463b'; g.fillRect(0, 0, w, h / 2); g.fillStyle = '#f7f4ee'; g.fillRect(0, h / 2, w, h / 2); }, true);
const curbMat = new THREE.MeshStandardMaterial({ map: curbTex, roughness: 0.8 });
[[-W / 2 - 1.3, -W / 2], [W / 2, W / 2 + 1.3]].forEach((o) => { const m = new THREE.Mesh(ribbon(o[0], o[1], 0.05, 3), curbMat); m.receiveShadow = true; scene.add(m); });
// 잔디
const grassTex = canvasTex(256, 256, (g, w, h) => {
  g.fillStyle = '#6fae4a'; g.fillRect(0, 0, w, h);
  for (let i = 0; i < 6000; i++) { g.fillStyle = Math.random() < 0.5 ? 'rgba(90,150,60,.5)' : 'rgba(140,195,95,.45)'; g.fillRect(Math.random() * w, Math.random() * h, 2, 3); }
}, true);
grassTex.repeat.set(140, 140);
const ground = new THREE.Mesh(new THREE.PlaneGeometry(1400, 1400), new THREE.MeshStandardMaterial({ map: grassTex, roughness: 1 }));
ground.rotation.x = -Math.PI / 2; ground.position.set(20, 0, 120); ground.receiveShadow = true; scene.add(ground);
// 한강과 건너편 도시
const river = new THREE.Mesh(new THREE.PlaneGeometry(1600, 260), new THREE.MeshStandardMaterial({ color: 0x3f86c4, roughness: 0.25, metalness: 0.15 }));
river.rotation.x = -Math.PI / 2; river.position.set(20, 0.05, 420); scene.add(river);
{
  const geo = new THREE.BoxGeometry(1, 1, 1), mat = new THREE.MeshStandardMaterial({ color: 0x9fb2c6, roughness: 0.7 });
  const city = new THREE.InstancedMesh(geo, mat, 70), m4 = new THREE.Matrix4(), col = new THREE.Color();
  for (let i = 0; i < 70; i++) {
    const h = 20 + Math.random() * 70, w = 14 + Math.random() * 18;
    m4.compose(new THREE.Vector3(-560 + i * 16 + Math.random() * 6, h / 2, 580 + Math.random() * 60), new THREE.Quaternion(), new THREE.Vector3(w, h, 12 + Math.random() * 10));
    city.setMatrixAt(i, m4); city.setColorAt(i, col.setHSL(0.58, 0.12, 0.62 + Math.random() * 0.15));
  }
  scene.add(city);
  const bridge = new THREE.Mesh(new THREE.BoxGeometry(14, 3, 300), new THREE.MeshStandardMaterial({ color: 0xd9d4c7 }));
  bridge.position.set(330, 9, 420); scene.add(bridge);
}
// 길과 겹치지 않는 곳에 나무
function nearTrack(x, z, gap) {
  for (let i = 0; i < N; i += 6) { const dx = P[i].x - x, dz = P[i].z - z; if (dx * dx + dz * dz < gap * gap) return true; }
  return false;
}
{
  const trunk = new THREE.InstancedMesh(new THREE.CylinderGeometry(0.25, 0.35, 2.4, 6), new THREE.MeshStandardMaterial({ color: 0x7a5534 }), 360);
  const crown = new THREE.InstancedMesh(new THREE.IcosahedronGeometry(1.9, 0), new THREE.MeshStandardMaterial({ color: 0x3f8f3a, flatShading: true }), 360);
  trunk.castShadow = crown.castShadow = true;
  const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), col = new THREE.Color(); let n = 0;
  for (let tries = 0; tries < 4000 && n < 360; tries++) {
    const x = -320 + Math.random() * 680, z = -150 + Math.random() * 430;
    if (z > 285 || nearTrack(x, z, W / 2 + 9)) continue;
    const s = 0.8 + Math.random() * 0.9;
    m4.compose(new THREE.Vector3(x, 1.2 * s, z), q, new THREE.Vector3(s, s, s)); trunk.setMatrixAt(n, m4);
    m4.compose(new THREE.Vector3(x, 3.4 * s, z), q.setFromEuler(new THREE.Euler(0, Math.random() * 6, 0)), new THREE.Vector3(s, s * 1.15, s)); crown.setMatrixAt(n, m4);
    crown.setColorAt(n, col.setHSL(0.27 + Math.random() * 0.06, 0.5, 0.32 + Math.random() * 0.12)); q.identity();
    n++;
  }
  trunk.count = crown.count = n; scene.add(trunk, crown);
}
// 길 바깥 울타리(타이어 벽): 부딪히면 튕겨 나온다
const WALL = W / 2 + 3.4;
{
  const geo = new THREE.CylinderGeometry(0.55, 0.55, 0.9, 10), cnt = Math.floor(N / 3) * 2;
  const tires = new THREE.InstancedMesh(geo, new THREE.MeshStandardMaterial({ roughness: 0.9 }), cnt), m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), col = new THREE.Color();
  let n = 0;
  for (let i = 0; i < N; i += 3) {
    [-1, 1].forEach((sd) => {
      const p = P[i], r = R[i], x = p.x + r.x * sd * (WALL + 0.6), z = p.z + r.z * sd * (WALL + 0.6);
      m4.compose(new THREE.Vector3(x, 0.45, z), q, new THREE.Vector3(1, 1, 1)); tires.setMatrixAt(n, m4);
      tires.setColorAt(n, col.set(((i / 3) | 0) % 4 === 0 ? 0xf2f2f2 : ((i / 3) | 0) % 4 === 2 ? 0xe8463b : 0x26282c)); n++;
    });
  }
  tires.count = n; tires.receiveShadow = true; scene.add(tires);
}
// 출발선과 아치
{
  const chk = canvasTex(256, 32, (g, w, h) => { for (let x = 0; x < 16; x++) for (let y = 0; y < 2; y++) { g.fillStyle = (x + y) % 2 ? '#111' : '#fff'; g.fillRect(x * 16, y * 16, 16, 16); } });
  const line = new THREE.Mesh(new THREE.PlaneGeometry(W, 2.2), new THREE.MeshStandardMaterial({ map: chk }));
  line.rotation.order = 'YXZ'; line.rotation.set(-Math.PI / 2, Math.atan2(T[0].x, T[0].z), 0); line.position.set(P[0].x, 0.06, P[0].z); line.receiveShadow = true; scene.add(line);
  const arch = new THREE.Group(), pm = new THREE.MeshStandardMaterial({ color: 0x3e2817 });
  [-1, 1].forEach((s) => { const p = new THREE.Mesh(new THREE.CylinderGeometry(0.35, 0.35, 7, 10), pm); p.position.set(s * (W / 2 + 1.5), 3.5, 0); p.castShadow = true; arch.add(p); });
  const ban = canvasTex(1024, 160, (g, w, h) => {
    g.fillStyle = '#ffb347'; g.fillRect(0, 0, w, h); g.fillStyle = '#3e2817'; g.fillRect(0, h - 14, w, 14);
    g.font = '900 92px sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText('DOGWALK  멍멍 카트', w / 2, h / 2 - 4);
  });
  const b = new THREE.Mesh(new THREE.BoxGeometry(W + 4, 2, 0.3), [pm, pm, pm, pm, new THREE.MeshStandardMaterial({ map: ban }), new THREE.MeshStandardMaterial({ map: ban })]);
  b.position.y = 6.6; b.castShadow = true; arch.add(b);
  arch.position.copy(P[0]); arch.rotation.y = Math.atan2(T[0].x, T[0].z); scene.add(arch);
}
// 가속 발판
const PADS = [Math.round(N * 0.08), Math.round(N * 0.36), Math.round(N * 0.6), Math.round(N * 0.83)].map((i, k) => ({ i, off: [-3, 3, 0, -2][k] }));
{
  const arrow = canvasTex(128, 256, (g, w, h) => {
    g.fillStyle = '#ffd400'; g.fillRect(0, 0, w, h);
    g.fillStyle = '#ff6a00';
    for (let k = 0; k < 3; k++) { const y = 30 + k * 75; g.beginPath(); g.moveTo(14, y + 50); g.lineTo(w / 2, y); g.lineTo(w - 14, y + 50); g.lineTo(w - 34, y + 50); g.lineTo(w / 2, y + 22); g.lineTo(34, y + 50); g.fill(); }
  });
  const mat = new THREE.MeshBasicMaterial({ map: arrow });
  PADS.forEach((p) => {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(3.2, 6), mat), c = P[p.i], r = R[p.i];
    m.position.set(c.x + r.x * p.off, 0.07, c.z + r.z * p.off);
    m.rotation.order = 'YXZ'; m.rotation.set(-Math.PI / 2, Math.atan2(T[p.i].x, T[p.i].z), 0);
    scene.add(m);
  });
}

/* ---------- 선물 꾸러미 · 아이템 · 점프대 ----------
   길 곳곳에 선물 꾸러미가 줄지어 있고, 지나가며 부딪히면 아이템이 하나 생긴다 (Space/Z 로 쓰기, 하나만 들 수 있다).
   앞에 있을수록 막는 아이템, 뒤에 있을수록 따라잡는 아이템이 잘 나온다.
   뼈다귀 로켓: 앞 카트를 쫓아가 맞히면 빙글 / 물풍선: 앞으로 던져 터진 곳 둘레를 빙글 / 진흙 웅덩이: 뒤에 떨어뜨린다
   간식 부스터: 바로 빨라진다 / 멍멍 충격파: 가까운 카트를 밀어낸다 */
const ITEMS = {
  bone: { name: '뼈다귀 로켓', col: '#fff4dc' }, balloon: { name: '물풍선', col: '#5fb8ff' }, mud: { name: '진흙 웅덩이', col: '#8a5a2b' },
  treat: { name: '간식 부스터', col: '#ffb347' }, bark: { name: '멍멍 충격파', col: '#ff7a8a' },
};
const GIFT_ROWS = [0.2, 0.47, 0.74].map((f) => Math.round(N * f));
const gifts = [];
{
  const boxGeo = new THREE.BoxGeometry(1.1, 1.1, 1.1), ribGeo1 = new THREE.BoxGeometry(1.14, 1.14, 0.22), ribGeo2 = new THREE.BoxGeometry(0.22, 1.14, 1.14);
  const bowGeo = new THREE.TorusGeometry(0.2, 0.07, 8, 16);
  const cols = [0xe84a5f, 0x2f93d8, 0x4caf50, 0xffb347];
  const rib = new THREE.MeshStandardMaterial({ color: 0xfff4dc, roughness: 0.4 });
  GIFT_ROWS.forEach((i) => [-4.5, -1.5, 1.5, 4.5].forEach((off, n) => {
    const g = new THREE.Group(), m = new THREE.MeshStandardMaterial({ color: cols[n], roughness: 0.35, transparent: true, opacity: 0.95 });
    g.add(new THREE.Mesh(boxGeo, m), new THREE.Mesh(ribGeo1, rib), new THREE.Mesh(ribGeo2, rib));
    [-1, 1].forEach((s) => { const b = new THREE.Mesh(bowGeo, rib); b.position.set(s * 0.17, 0.68, 0); b.rotation.set(0, Math.PI / 2, s * 0.6); g.add(b); });
    g.children.forEach((c) => { c.castShadow = true; });
    const x = P[i].x + R[i].x * off, z = P[i].z + R[i].z * off;
    g.position.set(x, 1.2, z); g.scale.setScalar(1.3); g.userData.s = 1.3; scene.add(g);
    gifts.push({ g, x, z, t: 0, ph: Math.random() * 6 });
  }));
}
// 점프대: 길이 곧은 곳 두 군데
const RAMPS = [];
{
  const pickStraight = (a, b) => { let best = a, bv = 9; for (let i = a; i < b; i += 4) { const v = turnAhead(i, 30) + turnAhead((i - 20 + N) % N, 20); if (v < bv) { bv = v; best = i; } } return best; };
  [pickStraight(Math.round(N * 0.28), Math.round(N * 0.42)), pickStraight(Math.round(N * 0.86), Math.round(N * 0.97))].forEach((i) => {
    const stripe = canvasTex(256, 64, (g, w, h) => { for (let k = 0; k < 8; k++) { g.fillStyle = k % 2 ? '#1d1e21' : '#ffd400'; g.beginPath(); g.moveTo(k * 32, 0); g.lineTo(k * 32 + 32, 0); g.lineTo(k * 32, h); g.lineTo(k * 32 - 32, h); g.fill(); } });
    const len = 5, h = 0.75, shape = new THREE.Shape(); shape.moveTo(0, 0); shape.lineTo(len, 0); shape.lineTo(len, h); shape.closePath();
    const geo = new THREE.ExtrudeGeometry(shape, { depth: 8, bevelEnabled: false }); geo.translate(-len, 0, -4);
    const ramp = new THREE.Mesh(geo, [new THREE.MeshStandardMaterial({ map: stripe }), new THREE.MeshStandardMaterial({ color: 0x8c8f96 })]);
    ramp.castShadow = ramp.receiveShadow = true;
    ramp.rotation.y = Math.atan2(T[i].x, T[i].z) - Math.PI / 2; ramp.position.set(P[i].x, 0.02, P[i].z); scene.add(ramp);
    RAMPS.push(i);
  });
}
const projs = [], puddles = [], waves = [];
const boneGeo = (() => { const g = new THREE.Group(), m = new THREE.MeshStandardMaterial({ color: 0xfff4dc, roughness: 0.4, emissive: 0x332200 });
  const c = new THREE.Mesh(new THREE.CylinderGeometry(0.1, 0.1, 0.7, 10), m); c.rotation.x = Math.PI / 2; g.add(c);
  [[-1, -1], [-1, 1], [1, -1], [1, 1]].forEach(([a, b]) => { const s = new THREE.Mesh(new THREE.SphereGeometry(0.13, 10, 8), m); s.position.set(a * 0.1, 0, b * 0.36); g.add(s); });
  return g; })();
function rankOf(k) { const order = [...karts].sort((a, b) => b.prog - a.prog); return order.indexOf(k) + 1; }
function rollItem(k) {
  const r = rankOf(k), table = r === 1 ? { mud: 40, bark: 25, balloon: 25, treat: 10 } : r === 2 ? { balloon: 30, bone: 25, mud: 20, treat: 15, bark: 10 } : { bone: 35, treat: 30, balloon: 20, bark: 15 };
  let sum = 0; for (const n in table) sum += table[n];
  let x = Math.random() * sum; for (const n in table) { x -= table[n]; if (x <= 0) return n; }
  return 'treat';
}
function spinOut(k, sec, by) {
  if (k.spinT > 0 || k.shield > 0) return;
  k.spinT = sec; k.drift = false; k.v *= 0.45;
  if (k.isPlayer) { flash('빙글빙글~', 1); sfx('hit'); } else if (by && by.isPlayer) { flash(k.name + ' 맞혔다!', 1); sfx('hit'); }
}
function useItem(k) {
  const it = k.item; if (!it) return;
  k.item = null; k.itemHold = 0;
  const fx = Math.sin(k.h), fz = Math.cos(k.h);
  if (it === 'treat') { k.boost = Math.max(k.boost, 1.7); if (k.isPlayer) sfx('boost'); }
  else if (it === 'bone') {
    const m = boneGeo.clone(); scene.add(m);
    projs.push({ kind: 'bone', m, x: k.x + fx * 2, z: k.z + fz * 2, h: k.h, v: Math.max(42, k.v + 18), life: 4, owner: k, idx: k.idx, target: null });
    if (k.isPlayer) sfx('throw');
  } else if (it === 'balloon') {
    const m = new THREE.Mesh(new THREE.SphereGeometry(0.38, 14, 10), new THREE.MeshStandardMaterial({ color: 0x5fb8ff, roughness: 0.15, transparent: true, opacity: 0.85 })); scene.add(m);
    const d = 18 + Math.max(0, k.v) * 0.55;
    projs.push({ kind: 'balloon', m, x0: k.x, z0: k.z, x1: k.x + fx * d, z1: k.z + fz * d, t: 0, dur: 0.75, owner: k });
    if (k.isPlayer) sfx('throw');
  } else if (it === 'mud') {
    const m = new THREE.Mesh(new THREE.CircleGeometry(2.1, 18), new THREE.MeshStandardMaterial({ color: 0x6b4423, roughness: 0.3 }));
    m.rotation.x = -Math.PI / 2; m.scale.set(1, 0.8, 1); const x = k.x - fx * 3, z = k.z - fz * 3; m.position.set(x, 0.07, z); scene.add(m);
    puddles.push({ m, x, z, life: 25, owner: k, safe: 0.8 });
  } else if (it === 'bark') {
    const m = new THREE.Mesh(new THREE.RingGeometry(0.8, 1.2, 32), new THREE.MeshBasicMaterial({ color: 0xff7a8a, transparent: true, opacity: 0.8, side: THREE.DoubleSide }));
    m.rotation.x = -Math.PI / 2; m.position.set(k.x, 0.6, k.z); scene.add(m); waves.push({ m, t: 0, owner: k });
    karts.forEach((o) => {
      if (o === k) return; const dx = o.x - k.x, dz = o.z - k.z, d = Math.hypot(dx, dz);
      if (d < 10) { o.x += dx / (d || 1) * (10 - d) * 0.35; o.z += dz / (d || 1) * (10 - d) * 0.35; spinOut(o, 0.8, k); }
    });
    if (k.isPlayer) sfx('bark');
  }
}
function itemsTick(dt) {
  // 선물 꾸러미: 돌고, 부딪히면 아이템
  gifts.forEach((b) => {
    if (b.t > 0) { b.t -= dt; b.g.visible = b.t <= 0; if (b.t <= 0) b.g.scale.setScalar(0.01); return; }
    const S = b.g.userData.s || 1;
    if (b.g.scale.x < S) b.g.scale.setScalar(Math.min(S, b.g.scale.x + dt * 3));
    for (const k of karts) {
      if ((k.x - b.x) ** 2 + (k.z - b.z) ** 2 < 2.2 * 2.2 && k.y < 1.5) {
        b.t = 3.5; b.g.visible = false;
        if (k.isPlayer) sfx('pick');                                  // 이미 아이템이 있어도 먹은 소리는 난다
        if (!k.item && !k.rolling) { k.rolling = 0.8; k.itemNext = rollItem(k); }
        break;
      }
    }
  });
  karts.forEach((k) => {
    if (k.rolling > 0) { k.rolling -= dt; if (k.rolling <= 0) { k.rolling = 0; k.item = k.itemNext; k.itemHold = 0; } }   // 잠깐 돌아가다 정해진다
    if (k.item) k.itemHold = (k.itemHold || 0) + dt;
    if (k.shield > 0) k.shield -= dt;
  });
  // 날아가는 것들
  for (let n = projs.length - 1; n >= 0; n--) {
    const p = projs[n];
    if (p.kind === 'bone') {
      p.life -= dt;
      if (!p.target || p.target.done) {                                                    // 앞에서 가장 가까운 카트를 쫓는다
        let best = null, bd = 120; karts.forEach((o) => { if (o === p.owner) return; const g = o.prog - p.owner.prog; if (g > 0 && g < bd) { bd = g; best = o; } }); p.target = best;
      }
      let want;
      if (p.target && Math.hypot(p.target.x - p.x, p.target.z - p.z) < 28) want = Math.atan2(p.target.x - p.x, p.target.z - p.z);
      else { let bi = p.idx, bd = 1e9; for (let d = -5; d <= 25; d++) { const i = (p.idx + d + N) % N, s = (P[i].x - p.x) ** 2 + (P[i].z - p.z) ** 2; if (s < bd) { bd = s; bi = i; } } p.idx = bi; const t = (bi + 12) % N; want = Math.atan2(P[t].x - p.x, P[t].z - p.z); }
      p.h += clamp(wrapA(want - p.h), -4 * dt, 4 * dt);
      p.x += Math.sin(p.h) * p.v * dt; p.z += Math.cos(p.h) * p.v * dt;
      p.m.position.set(p.x, 0.7, p.z); p.m.rotation.set(0, p.h, 0); p.m.rotateZ(race.t * 14);
      const hit = karts.find((o) => o !== p.owner && (o.x - p.x) ** 2 + (o.z - p.z) ** 2 < 1.5 * 1.5);
      if (hit) spinOut(hit, 1.3, p.owner);
      if (hit || p.life <= 0) { scene.remove(p.m); projs.splice(n, 1); }
    } else if (p.kind === 'balloon') {
      p.t += dt; const u = Math.min(1, p.t / p.dur);
      p.m.position.set(p.x0 + (p.x1 - p.x0) * u, 0.9 + Math.sin(u * Math.PI) * 4, p.z0 + (p.z1 - p.z0) * u);
      if (u >= 1) {
        karts.forEach((o) => { if (o !== p.owner && (o.x - p.x1) ** 2 + (o.z - p.z1) ** 2 < 4 * 4) spinOut(o, 1.0, p.owner); });
        const sp = new THREE.Mesh(new THREE.CircleGeometry(3.2, 20), new THREE.MeshBasicMaterial({ color: 0x8fd0ff, transparent: true, opacity: 0.6 }));
        sp.rotation.x = -Math.PI / 2; sp.position.set(p.x1, 0.08, p.z1); scene.add(sp); waves.push({ m: sp, t: 0, splash: true });
        if (p.owner.isPlayer || Math.hypot(player.x - p.x1, player.z - p.z1) < 25) sfx('splash');
        scene.remove(p.m); projs.splice(n, 1);
      }
    }
  }
  for (let n = puddles.length - 1; n >= 0; n--) {
    const q = puddles[n]; q.life -= dt; if (q.safe > 0) q.safe -= dt;
    const hit = karts.find((o) => (q.safe <= 0 || o !== q.owner) && o.y < 0.3 && (o.x - q.x) ** 2 + (o.z - q.z) ** 2 < 2.1 * 2.1);
    if (hit) { spinOut(hit, 0.9, q.owner); q.life = Math.min(q.life, 0.4); }
    if (q.life <= 0) { scene.remove(q.m); puddles.splice(n, 1); } else if (q.life < 0.5) q.m.scale.setScalar(Math.max(0.01, q.life * 2));
  }
  for (let n = waves.length - 1; n >= 0; n--) {
    const w = waves[n]; w.t += dt;
    if (w.splash) { w.m.material.opacity = Math.max(0, 0.6 - w.t); if (w.t > 0.6) { scene.remove(w.m); waves.splice(n, 1); } continue; }
    w.m.scale.setScalar(1 + w.t * 18); w.m.material.opacity = Math.max(0, 0.8 - w.t * 1.6);
    if (w.t > 0.5) { scene.remove(w.m); waves.splice(n, 1); }
  }
}
function itemsReset() {
  if (typeof skidReset === 'function') skidReset();
  projs.splice(0).forEach((p) => scene.remove(p.m)); puddles.splice(0).forEach((p) => scene.remove(p.m)); waves.splice(0).forEach((p) => scene.remove(p.m));
  gifts.forEach((b) => { b.t = 0; b.g.visible = true; b.g.scale.setScalar(b.g.userData.s || 1); });
  karts.forEach((k) => { k.item = null; k.rolling = 0; k.itemHold = 0; k.spinT = 0; k.shield = 0; k.y = 0; k.vy = 0; });
}
function aiItem(k) {                                       // 컴퓨터가 아이템을 쓰는 때
  if (!k.item || k.done) return false;
  const ahead = karts.some((o) => o !== k && o.prog - k.prog > 0 && o.prog - k.prog < 60);
  const close = karts.some((o) => o !== k && Math.hypot(o.x - k.x, o.z - k.z) < 8);
  const behind = karts.some((o) => o !== k && k.prog - o.prog > 0 && k.prog - o.prog < 25);
  const t = k.itemHold;
  if (t < 1) return false;
  switch (k.item) {
    case 'bone': return ahead || t > 8;
    case 'balloon': return (ahead && karts.some((o) => o !== k && o.prog - k.prog > 8 && o.prog - k.prog < 30)) || t > 8;
    case 'mud': return behind || t > 6;
    case 'treat': return turnAhead(k.idx, 30) < 0.25 || t > 5;
    case 'bark': return close || t > 7;
  }
  return t > 6;
}

/* ---------- 카트 ---------- */
const loader = gltfLoader();
function loadModel(src, h, rot) {
  return new Promise((ok) => {
    if (!src) { ok(null); return; }
    loader.load(src, (g) => {
      const m = g.scene; m.updateMatrixWorld(true);
      const box = new THREE.Box3().setFromObject(m), size = box.getSize(new THREE.Vector3());
      m.scale.setScalar(h / (size.y || 1)); m.updateMatrixWorld(true);
      box.setFromObject(m); const c = box.getCenter(new THREE.Vector3());
      m.position.x -= c.x; m.position.z -= c.z; m.position.y -= box.min.y;
      m.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.frustumCulled = false; } });
      const wrap = new THREE.Group(); wrap.rotation.y = (rot || 0) * Math.PI / 180; wrap.add(m);
      ok({ wrap, model: m, clips: g.animations || [] });
    }, undefined, () => ok(null));
  });
}
const COLORS = [0xff9f1c, 0x2f93d8, 0x4caf50, 0xe85d9a, 0x8e6bd8];
function makeKart(color) {
  const g = new THREE.Group(), body = new THREE.Group(), proc = new THREE.Group(); g.add(body); body.add(proc);   // proc: 모델을 받기 전 임시 카트
  const paint = new THREE.MeshStandardMaterial({ color, roughness: 0.35, metalness: 0.15 });
  const dark = new THREE.MeshStandardMaterial({ color: 0x24262b, roughness: 0.7 });
  const chrome = new THREE.MeshStandardMaterial({ color: 0xd8dde3, roughness: 0.25, metalness: 0.8 });
  const add = (geo, mat, x, y, z, rx = 0, ry = 0, rz = 0) => { const m = new THREE.Mesh(geo, mat); m.position.set(x, y, z); m.rotation.set(rx, ry, rz); m.castShadow = true; proc.add(m); return m; };
  add(new THREE.BoxGeometry(1.25, 0.14, 2.1), dark, 0, 0.22, 0);                       // 바닥 판
  add(new THREE.BoxGeometry(1.05, 0.32, 0.9), paint, 0, 0.42, 0.62);                    // 앞 몸통
  add(new THREE.CylinderGeometry(0.16, 0.52, 0.7, 4, 1), paint, 0, 0.4, 1.12, Math.PI / 2, Math.PI / 4, 0);   // 뾰족한 코
  add(new THREE.BoxGeometry(0.3, 0.3, 1.2), paint, -0.62, 0.36, -0.05);                 // 옆 날개
  add(new THREE.BoxGeometry(0.3, 0.3, 1.2), paint, 0.62, 0.36, -0.05);
  add(new THREE.BoxGeometry(0.85, 0.55, 0.14), dark, 0, 0.6, -0.42, -0.25);             // 등받이
  add(new THREE.BoxGeometry(0.8, 0.12, 0.6), dark, 0, 0.34, -0.15);                     // 의자
  add(new THREE.BoxGeometry(1.3, 0.12, 0.3), paint, 0, 0.42, -1.02);                    // 뒤 범퍼
  add(new THREE.BoxGeometry(0.9, 0.36, 0.55), paint, 0, 0.5, -0.82);                    // 강아지 자리(뒤 바구니)
  add(new THREE.BoxGeometry(1.5, 0.08, 0.34), paint, 0, 0.95, -1.02);                   // 뒤 날개
  [-0.55, 0.55].forEach((x) => add(new THREE.BoxGeometry(0.06, 0.45, 0.06), dark, x, 0.72, -1.02));
  [-0.24, 0.24].forEach((x) => add(new THREE.CylinderGeometry(0.07, 0.08, 0.4, 10), chrome, x, 0.38, -1.2, Math.PI / 2));   // 배기관
  const col = add(new THREE.CylinderGeometry(0.03, 0.03, 0.55, 8), dark, 0, 0.62, 0.42, -0.75);
  const wheel = new THREE.Group(); wheel.position.set(0, 0.8, 0.28); wheel.rotation.x = -0.75; proc.add(wheel);
  const rim = new THREE.Mesh(new THREE.TorusGeometry(0.17, 0.028, 8, 20), dark); wheel.add(rim);
  const spoke = new THREE.Mesh(new THREE.BoxGeometry(0.32, 0.03, 0.03), dark); wheel.add(spoke);
  const wheels = [];
  [[-0.66, 0.72], [0.66, 0.72], [-0.68, -0.72], [0.68, -0.72]].forEach((p, k) => {
    const pivot = new THREE.Group(); pivot.position.set(p[0], 0.27, p[1]); g.add(pivot);
    const tire = new THREE.Mesh(new THREE.CylinderGeometry(0.27, 0.27, k < 2 ? 0.22 : 0.3, 16), dark); tire.rotation.z = Math.PI / 2; tire.castShadow = true;
    const hub = new THREE.Mesh(new THREE.CylinderGeometry(0.13, 0.13, (k < 2 ? 0.22 : 0.3) + 0.01, 10), paint); hub.rotation.z = Math.PI / 2;
    const spin = new THREE.Group(); spin.add(tire, hub); pivot.add(spin);
    wheels.push({ pivot, spin, front: k < 2 });
  });
  const flameMat = new THREE.MeshBasicMaterial({ color: 0xffa64d, transparent: true, opacity: 0.9 });
  const flames = [-0.27, 0.27].map((x) => { const f = new THREE.Mesh(new THREE.ConeGeometry(0.11, 0.7, 10), flameMat); f.rotation.x = -Math.PI / 2; f.position.set(x, 0.36, -1.55); f.visible = false; body.add(f); return f; });
  const shadow = new THREE.Mesh(new THREE.CircleGeometry(1.3, 20), new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.22, depthWrite: false }));
  shadow.rotation.x = -Math.PI / 2; shadow.scale.set(0.75, 1.15, 1); shadow.position.y = 0.04; g.add(shadow);
  scene.add(g);
  return { g, body, proc, wheels, wheel, flames, col, color, wheelAxis: 'z', grip: [0.02, -0.04] };
}

/* Blender 로 만든 장난감 자동차(assets/models/kart/kart.glb): 몸통(Chassis) · 바퀴 넷(Wheel_FL/FR/RL/RR) · 핸들(SteerWheel).
   몸통색 재질(Paint)만 카트마다 바꾼다. 못 받으면 위의 임시 카트로 달린다 */
function dressKart(k, gltf) {
  const src = gltf.scene, get = (n) => src.getObjectByName(n);
  const paint = {};
  const recolor = (o) => o.traverse((m) => {
    if (!m.isMesh) return; m.castShadow = true; m.receiveShadow = true;
    if (m.material && m.material.name === 'Paint') { if (!paint[m.material.uuid]) { paint[m.material.uuid] = m.material.clone(); paint[m.material.uuid].color.setHex(k.color); } m.material = paint[m.material.uuid]; }
  });
  const ch = get('Chassis'); if (!ch) return;
  k.body.remove(k.proc);
  const body = ch.clone(); recolor(body); k.body.add(body);
  const names = ['Wheel_FL', 'Wheel_FR', 'Wheel_RL', 'Wheel_RR'];
  k.wheels.forEach((w, i) => {
    const n = get(names[i]); if (!n) return;
    w.pivot.position.copy(n.position);
    w.spin.clear(); const c = n.clone(); c.position.set(0, 0, 0); recolor(c); w.spin.add(c);
  });
  const sw = get('SteerWheel');
  if (sw) {
    const hold = new THREE.Group(); hold.position.copy(sw.position); hold.quaternion.copy(sw.quaternion); k.body.add(hold);
    const c = sw.clone(); c.position.set(0, 0, 0); c.quaternion.identity(); recolor(c); hold.add(c);
    k.wheel = c; k.wheelAxis = 'y'; k.grip = [0, 0];                                 // 핸들은 자기 축(y)으로 돈다
  }
}

/* 사람 팔을 핸들로: 어깨·팔꿈치를 차례로 돌려 손목을 목표에 맞춘다 (CCD) */
const _a = new THREE.Vector3(), _b = new THREE.Vector3(), _p = new THREE.Vector3(), _e = new THREE.Vector3(), _q = new THREE.Quaternion(), _w = new THREE.Quaternion(), _pw = new THREE.Quaternion();
function ikArm(arm, fore, hand, target) {
  for (let it = 0; it < 6; it++) {
    for (const b of [fore, arm]) {
      b.getWorldPosition(_p); hand.getWorldPosition(_e);
      _a.subVectors(_e, _p).normalize(); _b.subVectors(target, _p).normalize();
      _q.setFromUnitVectors(_a, _b);
      b.getWorldQuaternion(_w); b.parent.getWorldQuaternion(_pw);
      b.quaternion.copy(_pw.invert().multiply(_q).multiply(_w)); b.updateMatrixWorld(true);
    }
  }
}
function boneOf(model, re) { let b = null; model.traverse((o) => { if (!b && o.isBone && re.test(o.name)) b = o; }); return b; }

/* 운전하는 사람(보호자): 앉은 동작에 상체를 세우고 두 손을 핸들에 */
function seatDriver(k, res) {
  if (!res) return;
  const { wrap, model, clips } = res;
  k.body.add(wrap);
  const mixer = new THREE.AnimationMixer(model);
  const pick = (re) => clips.find((c) => re.test(c.name));
  const sit = pick(/sit/i) || pick(/idle|stand/i) || clips[0];
  if (sit) mixer.clipAction(sit).play();
  mixer.update(0); model.updateMatrixWorld(true);
  const upper = [/spine1$/i, /spine2$/i, /neck$/i].map((re) => boneOf(model, re)).filter(Boolean).map((b) => ({ b, rest: b.quaternion.clone() }));
  const hips = boneOf(model, /hips$/i);
  // 엉덩이를 의자 위에 맞춘다
  wrap.position.set(0, 0, 0); k.body.updateMatrixWorld(true);
  if (hips && /sit/i.test(sit ? sit.name : '')) {
    hips.getWorldPosition(_p); k.body.worldToLocal(_p);
    wrap.position.set(-_p.x, 0.52 - _p.y, -0.24 - _p.z);
  } else { wrap.position.set(0, 0.25, -0.2); }
  const arms = ['left', 'right'].map((s) => ({ s, arm: boneOf(model, new RegExp(s + 'arm$', 'i')), fore: boneOf(model, new RegExp(s + 'forearm$', 'i')), hand: boneOf(model, new RegExp(s + 'hand$', 'i')) }))
    .filter((a) => a.arm && a.fore && a.hand);
  const head = boneOf(model, /head$/i);
  k.driver = { mixer, upper, arms, head, sitPose: !!(sit && /sit/i.test(sit.name)) };
}
const _g = new THREE.Vector3();
function poseDriver(k, dt) {
  const D = k.driver; if (!D) return;
  D.mixer.update(dt);
  if (D.sitPose) D.upper.forEach((u) => u.b.quaternion.slerp(u.rest, 0.75));       // 등을 곧게
  if (D.head) D.head.rotation.y += -k.steerVis * 0.35;
  k.body.updateMatrixWorld(true);
  D.arms.forEach((a) => {                                                             // 핸들 양쪽을 잡는다 (핸들이 돌면 손도 같이)
    _g.set(a.s === 'left' ? 0.16 : -0.16, k.grip[0], k.grip[1]);                              // 핸들 테 위의 두 점 (핸들과 함께 돈다)
    k.wheel.localToWorld(_g);
    ikArm(a.arm, a.fore, a.hand, _g);
  });
}
/* 강아지(뒷자리 또는 운전석): 서 있는 동작 그대로 */
function seatDog(k, res, x, y, z) {
  if (!res) return;
  k.body.add(res.wrap); res.wrap.position.set(x, y, z);
  const mixer = new THREE.AnimationMixer(res.model);
  const c = res.clips.find((c) => /idle|stand|breath/i.test(c.name)) || res.clips.find((c) => !/walk|run/i.test(c.name)) || res.clips[0];
  if (c) mixer.clipAction(c).play();
  k.dogMix = mixer;
}

/* ---------- 경주 상태 ---------- */
const karts = [];
function newKart(i, color, isPlayer, name) {
  const v = makeKart(color);
  const k = { ...v, isPlayer, name, x: 0, z: 0, h: 0, va: 0, v: 0, steer: 0, steerVis: 0, drift: false, slip: 0, boost: 0, gauge: 0, bottles: 0, idx: 0, lap: 0, cp: true,
    lapStart: 0, bestLap: 0, done: false, finish: 0, prog: 0, skill: 0, lane: 0, laneT: 0, off: 0, wrong: 0, padCool: 0, spin: 0 };
  karts.push(k); return k;
}
const player = newKart(0, COLORS[0], true, C.nick || '나');
const ais = (C.rivals && C.rivals.length ? C.rivals : [{ name: '콩이' }, { name: '두부' }, { name: '보리' }]).slice(0, 3)
  .map((r, i) => { const k = newKart(i + 1, COLORS[i + 1], false, r.name || '강아지'); k.skill = [0.25, 0.55, 0.85][i]; k.src = r; return k; });

function placeGrid() {
  const order = [...ais, player];                                                     // 나는 맨 뒤에서 출발
  order.forEach((k, n) => {
    const i = (N - 8 - Math.floor(n / 2) * 9) % N, side = n % 2 ? 3 : -3;
    k.idx = i; k.x = P[i].x + R[i].x * side; k.z = P[i].z + R[i].z * side;
    k.h = k.va = Math.atan2(T[i].x, T[i].z); k.v = 0; k.steer = k.steerVis = 0; k.drift = false; k.boost = 0; k.gauge = 0; k.bottles = 0;
    k.lap = 0; k.cp = true; k.done = false; k.finish = 0; k.bestLap = 0; k.lapStart = 0; k.lane = side; k.padCool = 0; k.spin = 0; k.rub = 1;
    k.prog = -(N - i);
  });
  itemsReset();
}

/* ---------- 조작 ---------- */
const key = { up: false, down: false, left: false, right: false, drift: false, boost: false, item: false };
let boostEdge = false, itemEdge = false, firstGas = -1;
const KEYMAP = { ArrowUp: 'up', KeyW: 'up', ArrowDown: 'down', KeyS: 'down', ArrowLeft: 'left', KeyA: 'left', ArrowRight: 'right', KeyD: 'right',
  ShiftLeft: 'drift', ShiftRight: 'drift', ControlLeft: 'boost', ControlRight: 'boost', KeyX: 'boost', Space: 'item', KeyZ: 'item' };
addEventListener('keydown', (e) => {
  const k = KEYMAP[e.code];
  if (k) { if (k === 'boost' && !key.boost) boostEdge = true; if (k === 'item' && !key.item) itemEdge = true; if (k === 'up' && !key.up) gasPressed(); key[k] = true; e.preventDefault(); }
  if (e.code === 'Escape' || e.code === 'KeyP') togglePause();
  if (e.code === 'KeyR' && race.state === 'run') resetToTrack(player);
});
addEventListener('keyup', (e) => { const k = KEYMAP[e.code]; if (k) { key[k] = false; e.preventDefault(); } });
addEventListener('blur', () => { Object.keys(key).forEach((k) => { key[k] = false; }); if (race.state === 'run') togglePause(true); });
document.querySelectorAll('#touch [data-k]').forEach((b) => {
  const k = b.dataset.k === 'brake' ? 'down' : b.dataset.k;
  const on = (e) => { e.preventDefault(); if (k === 'boost' && !key.boost) { boostEdge = true; gasPressed(); } if (k === 'item' && !key.item) itemEdge = true; key[k] = true; b.classList.add('on'); };
  const off = (e) => { e.preventDefault(); key[k] = false; b.classList.remove('on'); };
  b.addEventListener('pointerdown', on); b.addEventListener('pointerup', off); b.addEventListener('pointercancel', off); b.addEventListener('pointerleave', off);
});
function gasPressed() { if (firstGas < 0 && race.state !== 'menu') firstGas = race.t; }

/* ---------- 물리 ---------- */
const MAXV = 27, BOOSTV = 37, OFFV = 12;
function nearest(k) {                                   // 지난번 자리 둘레에서 가장 가까운 중심선 점
  let best = k.idx, bd = Infinity;
  for (let d = -25; d <= 45; d++) {
    const i = (k.idx + d + N) % N, dx = P[i].x - k.x, dz = P[i].z - k.z, s = dx * dx + dz * dz;
    if (s < bd) { bd = s; best = i; }
  }
  const prev = k.idx; k.idx = best;
  k.off = (k.x - P[best].x) * R[best].x + (k.z - P[best].z) * R[best].z;
  if (prev > N * 0.8 && best < N * 0.2) {               // 출발선을 앞으로 넘었다
    if (k.cp) { k.lap++; k.cp = false; lapDone(k); }
  } else if (prev < N * 0.2 && best > N * 0.8) { k.lap--; k.cp = true; }   // 거꾸로 넘었다
  if (best > N * 0.45 && best < N * 0.6) k.cp = true;  // 중간을 지나야 한 바퀴로 친다
  k.prog = k.lap * N + best;
}
function lapDone(k) {
  const now = race.t;
  if (k.lap >= 2) { const lt = now - k.lapStart; if (!k.bestLap || lt < k.bestLap) k.bestLap = lt; }
  k.lapStart = now;
  if (k.lap > LAPS && !k.done) { k.done = true; k.finish = now; race.finished.push(k); if (k.isPlayer) playerFinished(); }
  else if (k.isPlayer && k.lap === LAPS) flash('마지막 바퀴!', 1.6);
  else if (k.isPlayer && k.lap > 1) flash(k.lap + '번째 바퀴', 1.2);
}
function resetToTrack(k) {
  const i = k.idx; k.x = P[i].x; k.z = P[i].z; k.h = k.va = Math.atan2(T[i].x, T[i].z); k.v = 0; k.drift = false;
}
function step(k, inp, dt) {
  if (k.spinT > 0) { k.spinT -= dt; inp = { thr: 0, brk: 0, st: 0, drift: false, boost: false }; k.v -= k.v * 1.8 * dt; }   // 맞아서 빙글 도는 동안은 조작이 안 된다
  if (k.y > 0 || k.vy > 0) {                                                            // 점프대에서 뜬 동안: 방향·가속이 안 먹는다
    k.vy -= 22 * dt; k.y += k.vy * dt;
    if (k.y <= 0) { k.y = 0; k.vy = 0; if (k.isPlayer) sfx('bump'); }
    inp = { thr: 0, brk: 0, st: 0, drift: false, boost: inp.boost };
  }
  let maxV = (k.boost > 0 ? BOOSTV : MAXV) * (k.isPlayer ? 1 : (k.rub || 1));      // 컴퓨터는 거리에 따라 조금 빠르거나 느리다
  const offroad = Math.abs(k.off) > W / 2 + 0.8;
  if (offroad && k.boost <= 0) maxV = OFFV;
  // 앞뒤 속도
  if (inp.thr > 0) { if (k.v < maxV) k.v += (k.boost > 0 ? 34 : 19) * inp.thr * dt * (1 - 0.55 * k.v / maxV); else k.v -= (k.v - maxV) * 2.2 * dt; }
  else k.v -= Math.sign(k.v) * Math.min(Math.abs(k.v), 6 * dt);
  if (inp.brk > 0) k.v -= (k.v > 0 ? 34 : 9) * inp.brk * dt;
  k.braking = inp.brk > 0 && k.v > 12;
  if (k.v < -7) k.v = -7;
  if (offroad) k.v -= k.v * 0.9 * dt;
  // 방향: 빠를수록 조금 덜 돈다. 드리프트 중에는 더 많이 돌고, 달리는 방향(va)은 늦게 따라와 미끄러진다
  k.steer += (inp.st - k.steer) * Math.min(1, dt * 10);
  const sp = Math.abs(k.v);
  if (inp.drift && Math.abs(k.steer) > 0.3 && sp > 11 && !k.drift) { k.drift = true; k.driftDir = Math.sign(k.steer); }
  if (k.drift && (!inp.drift || sp < 7)) k.drift = false;
  let rate = k.steer * 2.0 * clamp(sp / 7, 0, 1) * (1 - 0.32 * clamp(sp / BOOSTV, 0, 1));
  if (k.drift) rate = (k.steer * 1.25 + k.driftDir * 0.75) * 1.7 * (1 - 0.2 * clamp(sp / BOOSTV, 0, 1));
  k.h -= rate * dt * Math.sign(k.v || 1);
  const grip = k.drift ? 2.0 : 11;
  k.va += wrapA(k.h - k.va) * Math.min(1, grip * dt);
  k.slip = Math.abs(wrapA(k.h - k.va));
  if (k.drift) { k.v -= k.v * 0.16 * dt; k.gauge += k.slip * sp * 0.0105 * dt; }
  else if (sp > 15 && !offroad) k.gauge += 0.006 * dt;                                // 그냥 달려도 아주 조금씩
  if (k.gauge >= 1) { k.gauge = 0; if (k.bottles < 2) { k.bottles++; if (k.isPlayer) { flash('부스터 생김!', 1); sfx('ding'); } } }
  // 부스터
  if (inp.boost && k.bottles > 0 && k.boost <= 0.2) { k.bottles--; k.boost = 2.3; if (k.isPlayer) sfx('boost'); }
  if (k.boost > 0) k.boost -= dt;
  // 가속 발판
  if (k.padCool > 0) k.padCool -= dt;
  for (const p of PADS) {
    const d = Math.abs(((k.idx - p.i + N + N / 2) % N) - N / 2);
    if (d < 3 && Math.abs(k.off - p.off) < 2.2 && k.padCool <= 0) { k.boost = Math.max(k.boost, 1.1); k.padCool = 1.2; if (k.isPlayer) sfx('boost'); }
  }
  // 움직이기
  k.x += Math.sin(k.va) * k.v * dt; k.z += Math.cos(k.va) * k.v * dt;
  const before = k.idx;
  nearest(k);
  for (const r of RAMPS) {                                                              // 점프대 끝을 지나면 뛰어오른다
    if (k.y === 0 && k.v > 10 && Math.abs(k.off) < 4.2 && before !== k.idx && ((before - r + N) % N) > N - 6 && ((k.idx - r + N) % N) < 6) { k.vy = Math.min(9, k.v * 0.3); k.y = 0.01; }
  }
  // 타이어 벽
  if (Math.abs(k.off) > WALL) {
    const i = k.idx, s = Math.sign(k.off), back = Math.abs(k.off) - WALL;
    k.x -= R[i].x * s * back; k.z -= R[i].z * s * back; k.off = s * WALL;
    const along = Math.atan2(T[i].x, T[i].z);
    if (Math.abs(k.v) > 6 && k.isPlayer) sfx('bump');
    k.v *= 0.62; k.h += wrapA(along - k.h) * 0.35; k.va = k.h; k.drift = false;
  }
  // 거꾸로 달리기 알림
  const dir = Math.abs(wrapA(k.h - Math.atan2(T[k.idx].x, T[k.idx].z)));
  k.wrong = dir > 2.2 && k.v > 4 ? k.wrong + dt : 0;
}
function aiInput(k, dt) {
  if (k.done) return { thr: 0.4, brk: 0, st: 0, drift: false, boost: false };
  k.laneT -= dt;
  if (k.laneT <= 0) { k.laneT = 2 + Math.random() * 3; k.lane = (Math.random() - 0.5) * (W - 5); }
  const look = 10 + Math.floor(Math.max(0, k.v) * 0.55);
  const t = (k.idx + look) % N, tx = P[t].x + R[t].x * k.lane, tz = P[t].z + R[t].z * k.lane;
  const want = Math.atan2(tx - k.x, tz - k.z), diff = wrapA(want - k.h);
  const st = clamp(-diff * 2.6, -1, 1);
  const bend = turnAhead(k.idx, 40);
  // 비등비등하게: 나보다 뒤에 있으면 점점 빨라지고, 앞서 나가면 조금 늦춰 늘 가까이에서 다툰다 (거리는 중심선 점 수, 한 점 약 1.2m)
  const gap = player.prog - k.prog;
  const rub = gap > 0 ? 1 + clamp(gap / 80, 0, 1) * 0.22 : 1 - clamp(-gap / 160, 0, 1) * 0.05;   // 앞서도 거의 늦추지 않는다
  k.rub += ((rub || 1) - (k.rub || 1)) * Math.min(1, dt * 1.5);
  const sharp = Math.max(bend, turnAhead(k.idx, 22) * 1.4);                           // 머리핀은 가까이서도 본다
  let vt = (MAXV + 0.6 + k.skill * 1.6) * k.rub * (1 - 0.47 * clamp(sharp / 1.8, 0, 1));
  if (player.boost > 0 && gap > -40 && gap < 60) vt *= 1.05;                          // 내가 부스터를 쓰면 가까운 카트도 힘을 낸다
  k.gauge += (bend > 0.5 && k.v > 14 ? 0.16 : 0.02) * dt;                             // 굽은 길을 돌며 부스터 게이지를 모은다
  if (k.gauge >= 1) { k.gauge = 0; k.bottles = Math.min(2, k.bottles + 1); }
  const boost = k.bottles > 0 && bend < 0.2 && (gap > 0 || Math.random() < 0.01);   // 곧은 길이면 부스터를 아끼지 않는다
  return { thr: k.v < vt ? 1 : 0, brk: k.v > vt + 3 ? 0.5 : 0, st, drift: false, boost };
}
function collide() {
  for (let a = 0; a < karts.length; a++) for (let b = a + 1; b < karts.length; b++) {
    const A = karts[a], B = karts[b], dx = B.x - A.x, dz = B.z - A.z, d2 = dx * dx + dz * dz;
    if (d2 > 0.01 && d2 < 2.1 * 2.1) {
      const d = Math.sqrt(d2), push = (2.1 - d) / 2, nx = dx / d, nz = dz / d;
      A.x -= nx * push; A.z -= nz * push; B.x += nx * push; B.z += nz * push;
      const dv = (A.v - B.v) * 0.25; A.v -= dv; B.v += dv;
      if ((A.isPlayer || B.isPlayer) && Math.abs(dv) > 0.8) sfx('bump');
    }
  }
}

/* ---------- 카메라·그리기 ---------- */
const camPos = new THREE.Vector3(), camLook = new THREE.Vector3();
/* ---------- 스키드 마크: 미끄러지거나 세게 멈추면 뒷바퀴 자리에 검은 자국이 남는다 (오래된 것부터 덮어쓴다) ---------- */
const SKID_MAX = 2400;
const skidGeo = new THREE.BufferGeometry();
skidGeo.setAttribute('position', new THREE.Float32BufferAttribute(new Float32Array(SKID_MAX * 4 * 3), 3));
skidGeo.setAttribute('color', new THREE.Float32BufferAttribute(new Float32Array(SKID_MAX * 4 * 4), 4));
{ const idx = new Uint32Array(SKID_MAX * 6); for (let i = 0; i < SKID_MAX; i++) { const a = i * 4; idx.set([a, a + 2, a + 1, a + 1, a + 2, a + 3], i * 6); } skidGeo.setIndex(new THREE.BufferAttribute(idx, 1)); }
const skidMesh = new THREE.Mesh(skidGeo, new THREE.MeshBasicMaterial({ vertexColors: true, transparent: true, depthWrite: false, side: THREE.DoubleSide, polygonOffset: true, polygonOffsetFactor: -2 }));
skidMesh.frustumCulled = false; skidMesh.renderOrder = 1; scene.add(skidMesh);
let skidN = 0;
function skidAmount(k) {                                     // 0 = 안 미끄러짐, 1 = 많이
  if (k.y > 0 || Math.abs(k.v) < 6) return 0;
  let a = 0;
  if (k.drift) a = 0.55 + k.slip * 1.4;
  else if (k.slip > 0.1) a = (k.slip - 0.1) * 4;
  if (k.braking) a = Math.max(a, 0.7);
  if (k.spinT > 0) a = 1;
  return clamp(a, 0, 1);
}
const _sk = [0, 0];
function rearWheel(k, side) { const lx = side * 0.62, lz = -0.66, c = Math.cos(k.h), s = Math.sin(k.h); _sk[0] = k.x + lx * c + lz * s; _sk[1] = k.z - lx * s + lz * c; return _sk; }
function skidMarks(k) {
  const a = skidAmount(k);
  k.skid = a;
  if (!k.skidLast) k.skidLast = [null, null];
  [-1, 1].forEach((side, n) => {
    const p = rearWheel(k, side), L = k.skidLast[n];
    if (a < 0.08 || Math.abs(k.off) > W / 2 + 1.5) { k.skidLast[n] = null; return; }    // 잔디에는 안 남긴다
    if (!L) { k.skidLast[n] = [p[0], p[1]]; return; }
    const dx = p[0] - L[0], dz = p[1] - L[1], d = Math.hypot(dx, dz);
    if (d < 0.35) return;
    if (d > 3) { k.skidLast[n] = [p[0], p[1]]; return; }
    const nx = -dz / d * 0.15, nz = dx / d * 0.15, i = skidN % SKID_MAX, pos = skidGeo.attributes.position.array, col = skidGeo.attributes.color.array, y = 0.045;
    pos.set([L[0] + nx, y, L[1] + nz, L[0] - nx, y, L[1] - nz, p[0] + nx, y, p[1] + nz, p[0] - nx, y, p[1] - nz], i * 12);
    const al = 0.4 + a * 0.45;
    for (let v = 0; v < 4; v++) col.set([0.02, 0.02, 0.025, al], i * 16 + v * 4);
    skidN++; k.skidLast[n] = [p[0], p[1]];
    skidGeo.attributes.position.needsUpdate = true; skidGeo.attributes.color.needsUpdate = true;
  });
}
function skidReset() {
  skidGeo.attributes.position.array.fill(0); skidGeo.attributes.color.array.fill(0); skidN = 0;
  skidGeo.attributes.position.needsUpdate = true; skidGeo.attributes.color.needsUpdate = true;
  karts.forEach((k) => { k.skidLast = null; k.skid = 0; });
}

function placeKart(k, dt) {
  k.g.position.set(k.x, (k.y || 0) * 1.0, k.z);
  k.g.rotation.y = k.h + (k.spinT > 0 ? k.spinT * 9 : 0);                              // 빙글
  k.body.rotation.x = k.y > 0 ? clamp(-(k.vy || 0) * 0.05, -0.35, 0.35) : 0;
  k.steerVis += (k.steer - k.steerVis) * Math.min(1, dt * 12);
  k.body.rotation.z = -k.steerVis * Math.min(1, Math.abs(k.v) / 20) * (k.drift ? 0.09 : 0.045);   // 돌 때 살짝 기운다
  k.body.position.y = Math.sin(race.t * 30 + k.x) * 0.006 * Math.min(1, Math.abs(k.v) / 10);
  k.spin += k.v * dt / 0.27;
  k.wheels.forEach((w) => { w.spin.rotation.x = k.spin; if (w.front) w.pivot.rotation.y = -k.steerVis * 0.45; });
  k.wheel.rotation[k.wheelAxis] = k.steerVis * 1.6 * (k.wheelAxis === 'y' ? -1 : 1);
  k.flames.forEach((f) => { f.visible = k.boost > 0; f.scale.set(1, 0.8 + Math.random() * 0.6, 1); });
  if (k.dogMix) k.dogMix.update(dt);
  poseDriver(k, dt);
}
function followCam(dt, snap) {
  const k = player, f = new THREE.Vector3(Math.sin(k.h), 0, Math.cos(k.h)), fv = new THREE.Vector3(Math.sin(k.va), 0, Math.cos(k.va));
  const back = 6.2 + Math.min(1.6, Math.max(0, k.v) * 0.04);
  const want = new THREE.Vector3(k.x, 0, k.z).addScaledVector(fv.lerp(f, 0.5).normalize(), -back).add(new THREE.Vector3(0, 2.55, 0));
  const look = new THREE.Vector3(k.x, 1.0, k.z).addScaledVector(f, 4.5);
  const a = snap ? 1 : 1 - Math.exp(-6 * dt);
  camPos.lerp(want, a); camLook.lerp(look, snap ? 1 : 1 - Math.exp(-9 * dt));
  camera.position.copy(camPos); camera.lookAt(camLook);
  const fov = 70 + (k.boost > 0 ? 12 : 0) + Math.max(0, k.v) * 0.12;
  camera.fov += (fov - camera.fov) * Math.min(1, dt * 4); camera.updateProjectionMatrix();
  sun.position.set(k.x + 60, 120, k.z + 40); sun.target.position.set(k.x, 0, k.z);
}

/* ---------- 작은 지도 ---------- */
const map = $('map'), mg = map.getContext('2d');
const mapBg = document.createElement('canvas'); mapBg.width = map.width; mapBg.height = map.height;
let mapF = null;
{
  let x0 = Infinity, x1 = -Infinity, z0 = Infinity, z1 = -Infinity;
  P.forEach((p) => { x0 = Math.min(x0, p.x); x1 = Math.max(x1, p.x); z0 = Math.min(z0, p.z); z1 = Math.max(z1, p.z); });
  const s = (map.width - 24) / Math.max(x1 - x0, z1 - z0), ox = (map.width - (x1 - x0) * s) / 2, oz = (map.height - (z1 - z0) * s) / 2;
  mapF = (x, z) => [map.width - (ox + (x - x0) * s), map.height - (oz + (z - z0) * s)];   // 위에서 본 모양 (도시 쪽이 위)
  const g = mapBg.getContext('2d');
  g.lineJoin = 'round'; g.lineCap = 'round';
  [['rgba(0,0,0,.35)', 9], ['#f4efe4', 6]].forEach(([c, w]) => { g.strokeStyle = c; g.lineWidth = w; g.beginPath(); P.forEach((p, i) => { const q = mapF(p.x, p.z); i ? g.lineTo(q[0], q[1]) : g.moveTo(q[0], q[1]); }); g.closePath(); g.stroke(); });
  const s0 = mapF(P[0].x, P[0].z); g.fillStyle = '#111'; g.fillRect(s0[0] - 4, s0[1] - 4, 8, 8);
}
function drawMap() {
  mg.clearRect(0, 0, map.width, map.height); mg.drawImage(mapBg, 0, 0);
  karts.forEach((k) => { if (k.isPlayer) return; const q = mapF(k.x, k.z); mg.fillStyle = '#' + COLORS[karts.indexOf(k)].toString(16).padStart(6, '0'); mg.beginPath(); mg.arc(q[0], q[1], 4, 0, 7); mg.fill(); });
  const q = mapF(player.x, player.z); mg.fillStyle = '#fff'; mg.beginPath(); mg.arc(q[0], q[1], 6.5, 0, 7); mg.fill(); mg.fillStyle = '#ff7a00'; mg.beginPath(); mg.arc(q[0], q[1], 4.5, 0, 7); mg.fill();
}

/* ---------- 소리 (WebAudio 로 만든다) ---------- */
let AC = null, eng = null, soundOn = true;
try { soundOn = localStorage.getItem('dw_kart_sound') !== '0'; } catch (e) { }
$('chkSound').checked = soundOn;
$('chkSound').addEventListener('change', (e) => { soundOn = e.target.checked; try { localStorage.setItem('dw_kart_sound', soundOn ? '1' : '0'); } catch (er) { } if (eng) eng.out.gain.value = soundOn ? 1 : 0; });
function audioInit() {
  if (AC) return;
  try { AC = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { return; }
  const out = AC.createGain(); out.gain.value = soundOn ? 1 : 0; out.connect(AC.destination);
  const o1 = AC.createOscillator(), o2 = AC.createOscillator(), f = AC.createBiquadFilter(), g = AC.createGain();
  o1.type = 'sawtooth'; o2.type = 'square'; f.type = 'lowpass'; f.frequency.value = 700; g.gain.value = 0.045;
  o1.connect(f); o2.connect(f); f.connect(g); g.connect(out); o1.start(); o2.start();
  const nb = AC.createBuffer(1, AC.sampleRate, AC.sampleRate), d = nb.getChannelData(0); for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
  const ns = AC.createBufferSource(); ns.buffer = nb; ns.loop = true;
  const nf = AC.createBiquadFilter(); nf.type = 'bandpass'; nf.frequency.value = 2600; nf.Q.value = 1.4;
  const ng = AC.createGain(); ng.gain.value = 0; ns.connect(nf); nf.connect(ng); ng.connect(out); ns.start();
  // 끽~ 타이어 소리: 높은 음(살짝 떨리는)과 좁은 대역 잡음을 섞는다
  const sq1 = AC.createOscillator(), sq2 = AC.createOscillator(), lfo = AC.createOscillator(), lg = AC.createGain(), sqf = AC.createBiquadFilter(), sqg = AC.createGain();
  sq1.type = 'sawtooth'; sq1.frequency.value = 1180; sq2.type = 'square'; sq2.frequency.value = 1730; lfo.frequency.value = 11; lg.gain.value = 55;
  lfo.connect(lg); lg.connect(sq1.frequency); lg.connect(sq2.frequency);
  sqf.type = 'bandpass'; sqf.frequency.value = 1500; sqf.Q.value = 3.5; sqg.gain.value = 0;
  sq1.connect(sqf); sq2.connect(sqf); sqf.connect(sqg); sqg.connect(out); sq1.start(); sq2.start(); lfo.start();
  const sn = AC.createBufferSource(); sn.buffer = nb; sn.loop = true; const snf = AC.createBiquadFilter(); snf.type = 'bandpass'; snf.frequency.value = 3200; snf.Q.value = 5;
  sn.connect(snf); snf.connect(sqg); sn.start();
  eng = { o1, o2, f, g, ng, out, nb, sample: null, rev: null, sqg, sq1, sq2 };
  // 달리는 소리: 올려 준 엔진 소리를 이어지게 잘라 둔 것(kart_engine.mp3)을 되풀이하며 속도에 맞춰 높낮이를 바꾼다. 못 받으면 만든 소리 그대로
  const get = (url) => fetch(url).then((r) => r.arrayBuffer()).then((b) => new Promise((ok, no) => AC.decodeAudioData(b, ok, no)));
  if (C.engineSound) get(C.engineSound).then((buf) => {
    const src = AC.createBufferSource(), sg = AC.createGain(); src.buffer = buf; src.loop = true;
    src.loopStart = 0.05; src.loopEnd = Math.max(0.2, buf.duration - 0.05);                 // mp3 앞뒤의 빈 곳을 빼야 끊김 없이 이어진다
    sg.gain.value = 0; src.connect(sg); sg.connect(out); src.start();
    eng.sample = { src, sg }; g.gain.value = 0;
  }).catch(() => { });
  if (C.revSound) get(C.revSound).then((buf) => { eng.rev = buf; }).catch(() => { });
  if (C.pickSound) get(C.pickSound).then((buf) => { eng.pick = buf; }).catch(() => { });
  // 끽~ 소리: 올려 준 브레이크 소리의 이어지는 부분을 잘라 둔 것(kart_skid.mp3, 2.4초 되풀이). 못 받으면 만든 소리 그대로
  if (C.skidSound) get(C.skidSound).then((buf) => {
    const src = AC.createBufferSource(), sg = AC.createGain(); src.buffer = buf; src.loop = true;
    src.loopStart = 0.25; src.loopEnd = Math.min(buf.duration, 2.65);
    sg.gain.value = 0; src.connect(sg); sg.connect(out); src.start(0, 0.25);
    eng.skidS = { src, sg };
  }).catch(() => { });
  // 배경음악: 앞의 빈 곳을 건너뛰고 박자 길이(bgmLoop초)만큼 끊김 없이 되풀이한다
  if (C.bgm) get(C.bgm).then((buf) => {
    const ch = buf.getChannelData(0); let st = 0; while (st < ch.length && Math.abs(ch[st]) < 1e-3) st++;
    const s0 = st / buf.sampleRate, L = +C.bgmLoop || 0;
    const src = AC.createBufferSource(), bg = AC.createGain(); src.buffer = buf; src.loop = true;
    src.loopStart = s0; src.loopEnd = L > 1 && s0 + L <= buf.duration + 0.05 ? Math.min(buf.duration, s0 + L) : buf.duration;
    bg.gain.value = 0; src.connect(bg); bg.connect(out); src.start(0, s0);
    bg.gain.setTargetAtTime(0.8, AC.currentTime, 0.4);                                      // 천천히 커진다
    eng.bgm = { src, bg };
  }).catch(() => { });
}
function sfx(kind) {
  if (!AC || !soundOn) return;
  if (kind === 'pick') {                                            // 선물꾸러미: 올려 준 소리, 없으면 띵
    if (!eng.pick) return sfx('ding');
    const s = AC.createBufferSource(), g = AC.createGain(), t = AC.currentTime; s.buffer = eng.pick; g.gain.value = 1.6; s.connect(g); g.connect(eng.out); s.start();
    if (eng.bgm) { const bg = eng.bgm.bg.gain; bg.cancelScheduledValues(t); bg.setTargetAtTime(0.3, t, 0.03); bg.setTargetAtTime(0.8, t + 0.9, 0.25); }   // 배경음악을 잠깐 줄여 잘 들리게
    return;
  }
  const t = AC.currentTime, o = AC.createOscillator(), g = AC.createGain(); o.connect(g); g.connect(eng.out);
  if (kind === 'beep' || kind === 'go') { o.type = 'square'; o.frequency.value = kind === 'go' ? 880 : 440; g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.001, t + (kind === 'go' ? 0.6 : 0.25)); o.start(t); o.stop(t + 0.7); }
  else if (kind === 'ding') { o.type = 'triangle'; o.frequency.setValueAtTime(990, t); o.frequency.setValueAtTime(1320, t + 0.08); g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.35); o.start(t); o.stop(t + 0.4); }
  else if (kind === 'boost') {
    const s = AC.createBufferSource(), f = AC.createBiquadFilter(), gg = AC.createGain(); s.buffer = eng.nb; f.type = 'lowpass'; f.frequency.setValueAtTime(400, t); f.frequency.exponentialRampToValueAtTime(3500, t + 0.5);
    gg.gain.setValueAtTime(0.18, t); gg.gain.exponentialRampToValueAtTime(0.001, t + 0.9); s.connect(f); f.connect(gg); gg.connect(eng.out); s.start(t); s.stop(t + 1); o.disconnect();
  } else if (kind === 'hit' || kind === 'bark') {
    o.type = kind === 'bark' ? 'sawtooth' : 'square'; o.frequency.setValueAtTime(kind === 'bark' ? 320 : 600, t); o.frequency.exponentialRampToValueAtTime(kind === 'bark' ? 180 : 120, t + 0.25);
    g.gain.setValueAtTime(0.14, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.3); o.start(t); o.stop(t + 0.32);
  } else if (kind === 'throw' || kind === 'splash') {
    const s = AC.createBufferSource(), f = AC.createBiquadFilter(), gg = AC.createGain(); s.buffer = eng.nb; f.type = kind === 'splash' ? 'lowpass' : 'highpass'; f.frequency.value = kind === 'splash' ? 900 : 2500;
    gg.gain.setValueAtTime(0.16, t); gg.gain.exponentialRampToValueAtTime(0.001, t + 0.35); s.connect(f); f.connect(gg); gg.connect(eng.out); s.start(t); s.stop(t + 0.4); o.disconnect();
  } else if (kind === 'bump') { o.type = 'sine'; o.frequency.setValueAtTime(120, t); o.frequency.exponentialRampToValueAtTime(50, t + 0.15); g.gain.setValueAtTime(0.25, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.18); o.start(t); o.stop(t + 0.2); }
}
function engineSound(dt) {
  if (!eng) return;
  const sp = Math.abs(player.v), base = 55 + sp * 5.5 + (player.boost > 0 ? 40 : 0);
  const live = race.state === 'run' || race.state === 'count' || race.state === 'end';
  if (eng.sample) {                                                                     // 엔진 소리 파일: 빠를수록 높고 크게
    const k = clamp(sp / BOOSTV, 0, 1), on = live && !race.paused;
    eng.sample.src.playbackRate.setTargetAtTime(0.62 + k * 0.78 + (player.boost > 0 ? 0.12 : 0), AC.currentTime, 0.08);
    eng.sample.sg.gain.setTargetAtTime(on ? 0.16 + k * 0.42 + (player.y > 0 ? -0.08 : 0) : 0, AC.currentTime, 0.12);
    skidSound();
    return;
  }
  eng.o1.frequency.setTargetAtTime(base, AC.currentTime, 0.05); eng.o2.frequency.setTargetAtTime(base * 0.5, AC.currentTime, 0.05);
  eng.f.frequency.setTargetAtTime(500 + sp * 40, AC.currentTime, 0.05);
  eng.g.gain.setTargetAtTime(race.state === 'run' || race.state === 'count' || race.state === 'end' ? 0.04 + sp * 0.0012 : 0, AC.currentTime, 0.1);
  skidSound();
}
function skidSound() {                                           // 미끄러지는 만큼 끽~
  const a = race.state === 'run' && !race.paused ? (player.skid || 0) : 0, t = AC.currentTime;
  eng.ng.gain.setTargetAtTime(0, t, 0.05);
  const sp = clamp(Math.abs(player.v) / BOOSTV, 0, 1), on = a > 0.08;
  if (eng.skidS) {                                                  // 올려 준 소리가 있으면 그것만
    eng.sqg.gain.setTargetAtTime(0, t, 0.05);
    eng.skidS.sg.gain.setTargetAtTime(on ? 0.3 + a * 0.4 : 0, t, on ? 0.025 : 0.09);
    eng.skidS.src.playbackRate.setTargetAtTime(0.92 + sp * 0.16, t, 0.1);
    return;
  }
  eng.sqg.gain.setTargetAtTime(on ? 0.05 + a * 0.11 : 0, t, on ? 0.03 : 0.08);
  eng.sq1.detune.setTargetAtTime(sp * 300 - 150, t, 0.1); eng.sq2.detune.setTargetAtTime(sp * 300 - 150, t, 0.1);
}

/* ---------- 경주 진행 ---------- */
const race = { state: 'menu', t: -3, finished: [], paused: false, posted: false };
let msgT = 0;
function flash(t, sec) { $('hMsg').textContent = t; $('hMsg').classList.add('on'); msgT = sec || 1.2; }
const fmt = (s) => { s = Math.max(0, s); const m = Math.floor(s / 60), r = s - m * 60; return m + ':' + (r < 10 ? '0' : '') + r.toFixed(2); };
function start() {
  placeGrid(); race.t = -3.2; race.state = 'count'; race.finished = []; race.posted = false; firstGas = -1; boostEdge = false;
  $('intro').classList.add('hidden'); $('result').classList.add('hidden'); $('pause').classList.add('hidden');
  $('hud').classList.remove('hidden'); if (TOUCH) $('touch').classList.remove('hidden');
  karts.forEach((k) => placeKart(k, 0.016)); followCam(0.016, true);
  lastBeep = 4;
}
let lastBeep = 4;
function countdown() {
  const left = Math.ceil(-race.t), el = $('count');
  if (race.t < 0) {
    if (left !== lastBeep && left <= 3) { lastBeep = left; sfx('beep'); el.textContent = left; el.classList.remove('hidden'); el.classList.remove('go'); void el.offsetWidth; el.classList.add('pop'); }
  } else {
    race.state = 'run'; sfx('go');
    if (eng && eng.rev && soundOn) {                                                     // 출발할 때 붕~ 하고 힘차게 (올려 준 소리 앞부분)
      const s = AC.createBufferSource(), g = AC.createGain(); s.buffer = eng.rev; s.connect(g); g.connect(eng.out);
      g.gain.setValueAtTime(0.5, AC.currentTime); g.gain.setTargetAtTime(0, AC.currentTime + 1.6, 0.35); s.start(AC.currentTime, 0.4, 2.6);
    } el.textContent = 'GO!'; el.classList.add('go'); setTimeout(() => el.classList.add('hidden'), 700);
    karts.forEach((k) => { k.lapStart = 0; });
    if (firstGas > -0.4 && firstGas <= 0) { player.boost = 1.4; sfx('boost'); flash('출발 부스터!', 1.2); }   // 신호에 맞춰 밟았다
  }
}
function playerFinished() {
  race.state = 'end';
  const place = race.finished.indexOf(player) + 1;
  flash(place === 1 ? '1등으로 들어왔어요!' : place + '등으로 들어왔어요', 2.5);
  setTimeout(() => showResult(place), 2600);
}
function showResult(place) {
  const ms = Math.round(player.finish * 1000), lap = Math.round(player.bestLap * 1000);
  $('rTitle').textContent = place === 1 ? '우승!' : '완주!';
  $('rPlace').textContent = place + '등'; $('rTime').textContent = fmt(player.finish); $('rLap').textContent = player.bestLap ? fmt(player.bestLap) : '-';
  $('rNote').textContent = '기록을 저장하는 중…';
  $('result').classList.remove('hidden'); $('touch').classList.add('hidden');
  if (race.posted) return; race.posted = true;
  fetch(C.api + '?action=game_score', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': C.csrf, 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify({ game: C.game, ms, best_lap: lap, place }) })
    .then((r) => r.json()).then((j) => {
      if (!j || !j.ok) { $('rNote').textContent = (j && j.msg) || '기록을 저장하지 못했어요.'; return; }
      let t = (j.newBest ? '내 최고 기록! ' : '내 최고 기록 ' + fmt(j.best / 1000) + ' · ') + '전체 ' + j.rank + '위';
      if (j.pts) t += ' · 완주 포인트 ' + j.pts + 'P 받았어요';
      $('rNote').textContent = t;
    }).catch(() => { $('rNote').textContent = '기록을 저장하지 못했어요. 연결을 확인해 주세요.'; });
}
function togglePause(force) {
  if (race.state !== 'run' && race.state !== 'count') return;
  race.paused = force === true ? true : !race.paused;
  $('pause').classList.toggle('hidden', !race.paused);
  if (AC) { if (race.paused) AC.suspend(); else AC.resume(); }
}
$('btnPause').addEventListener('click', () => togglePause());
$('btnResume').addEventListener('click', () => togglePause());
$('btnRestart').addEventListener('click', () => { race.paused = false; if (AC) AC.resume(); start(); });
$('btnAgain').addEventListener('click', () => start());
$('btnGo').addEventListener('click', () => { audioInit(); if (AC && AC.state === 'suspended') AC.resume(); start(); });
document.addEventListener('visibilitychange', () => { if (document.hidden && race.state === 'run') togglePause(true); });

function hud() {
  $('hLap').textContent = Math.min(LAPS, Math.max(1, player.lap)) + '/' + LAPS;
  $('hTime').textContent = fmt(race.state === 'end' ? player.finish : Math.max(0, race.t));
  const order = [...karts].sort((a, b) => (b.done - a.done) || (a.done && b.done ? a.finish - b.finish : b.prog - a.prog));
  $('hPos').textContent = (order.indexOf(player) + 1) + '/' + karts.length;
  $('hSpd').textContent = Math.round(Math.abs(player.v) * 3.6 * 1.35);                // 게임다운 속도감으로 보여 준다
  $('hGauge').style.width = (player.gauge * 100).toFixed(1) + '%';
  [...$('hBottles').children].forEach((b, i) => b.classList.toggle('on', i < player.bottles));
  if (player.wrong > 1) flash('거꾸로 달리고 있어요', 0.3);
  const it = player.rolling > 0 ? Object.keys(ITEMS)[Math.floor(race.t * 12) % 5] : player.item;   // 꾸러미를 열 때는 잠깐 돌아간다
  const slot = $('hItem');
  if (slot.dataset.it !== (it || '') + (player.rolling > 0 ? 'r' : '')) {
    slot.dataset.it = (it || '') + (player.rolling > 0 ? 'r' : '');
    slot.classList.toggle('on', !!it); slot.classList.toggle('roll', player.rolling > 0);
    $('hItemN').textContent = it ? ITEMS[it].name : '아이템 없음';
    slot.querySelector('i').style.background = it ? ITEMS[it].col : '';
    slot.querySelector('i').className = it ? 'it-' + it : '';
  }
}

/* ---------- 불러오기 ---------- */
(async () => {
  const jobs = [loadModel(C.owner && C.owner.src, C.owner ? C.owner.h : 1.65, C.owner ? C.owner.rot : 0), loadModel(C.dog && C.dog.src, C.dog ? C.dog.h : 0.4, C.dog ? C.dog.rot : 0)];
  ais.forEach((k) => jobs.push(loadModel(k.src && k.src.src, Math.max(0.62, k.src && k.src.h ? k.src.h * 1.15 : 0.62), k.src ? k.src.rot : 0)));
  const kartJob = C.kartModel ? new Promise((ok) => loader.load(C.kartModel, ok, undefined, () => ok(null))) : Promise.resolve(null);
  const [res, kg] = await Promise.all([Promise.all(jobs), kartJob]);
  if (kg) karts.forEach((k) => dressKart(k, kg));
  seatDriver(player, res[0]);
  if (res[1]) { const s = Math.min(1, 0.55 / (C.dog.h || 0.4)); res[1].wrap.scale.setScalar(s); seatDog(player, res[1], 0, 0.62, -0.82); }
  ais.forEach((k, i) => seatDog(k, res[2 + i], 0, 0.48, -0.24));
  placeGrid(); karts.forEach((k) => placeKart(k, 0.016)); followCam(0.016, true);
  $('load').textContent = res[0] ? '준비됐어요!' : '캐릭터를 불러오지 못해 기본 카트로 달립니다.';
  $('btnGo').disabled = false; $('btnGo').focus();
})();
if (TOUCH) document.body.classList.add('touch');

/* ---------- 한 장면씩 ---------- */
const clock = new THREE.Clock(); let acc = 0;
const FIX = 1 / 120;
function frame() {
  requestAnimationFrame(frame);
  const dt = Math.min(0.05, clock.getDelta());
  if (!race.paused && (race.state === 'count' || race.state === 'run' || race.state === 'end')) {
    race.t += dt;
    if (race.state === 'count') countdown();
    acc += dt;
    while (acc >= FIX) {
      acc -= FIX;
      if (race.state === 'run' || race.state === 'end') {
        const auto = TOUCH && !key.down;
        const pin = player.done ? aiInput(player, FIX) : { thr: key.up || auto ? 1 : 0, brk: key.down ? 1 : 0, st: (key.right ? 1 : 0) - (key.left ? 1 : 0), drift: key.drift, boost: boostEdge };
        boostEdge = false;
        if (itemEdge && !player.done && player.spinT <= 0) useItem(player);
        itemEdge = false;
        step(player, pin, FIX);
        ais.forEach((k) => { step(k, aiInput(k, FIX), FIX); if (k.spinT <= 0 && aiItem(k)) useItem(k); });
        collide(); itemsTick(FIX);
        karts.forEach(skidMarks);
      }
    }
    if (msgT > 0) { msgT -= dt; if (msgT <= 0) $('hMsg').classList.remove('on'); }
    hud(); drawMap();
  } else if (race.state === 'menu') {
    // 처음 화면: 카트 둘레를 천천히 돈다
    const a = performance.now() / 4000, k = player;
    camera.position.set(k.x + Math.sin(a) * 6, 2.4, k.z + Math.cos(a) * 6); camera.lookAt(k.x, 0.9, k.z);
  }
  karts.forEach((k) => placeKart(k, race.paused ? 0 : dt));
  gifts.forEach((b) => { b.g.rotation.y += dt * 1.6; b.g.position.y = 1.25 + Math.sin(performance.now() / 400 + b.ph) * 0.15; });
  if (race.state !== 'menu') followCam(dt);
  engineSound(dt);
  renderer.render(scene, camera);
}
frame();
window.__kart = { karts, race, player, P, N, LEN, start, step, aiInput, collide, placeGrid, itemsTick, useItem, aiItem, gifts, skidMarks, skidReset, get skidN() { return skidN; }, get eng() { return eng; } };
