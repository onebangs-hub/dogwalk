/*
 * 도그워크(DogWalk) 게임장 - 멍멍 카트
 *   내 보호자 캐릭터가 카트를 몰고, 내 강아지가 뒷자리에 탄다. 다른 강아지 셋이 모는 카트와 한강 공원 서킷을 세 바퀴 달린다.
 *   조작: ←→ 방향 · ↑ 가속 · ↓ 브레이크 · Shift 드리프트 · Ctrl/Space 부스터 · R 길로 돌아가기 · Esc 멈춤
 *   드리프트로 미끄러지며 돌면 게이지가 차고, 다 차면 부스터(최대 2개)가 생긴다. 출발 신호에 맞춰 가속하면 출발 부스터.
 *   휴대폰은 자동으로 달리고 화면 단추로 조작한다.
 *   물리는 땅 위 2차원(앞뒤 속도 + 미끄러짐)으로 단순하게 하고, 길은 중심선 점들로 '얼마나 왔는지·길에서 얼마나 벗어났는지'를 잰다.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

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
const CTRL = [[0, 0], [140, 0], [205, 45], [210, 125], [160, 175], [80, 160], [40, 215], [-50, 245], [-140, 205], [-165, 115], [-110, 65], [-55, 95], [-25, 40]];
const curve = new THREE.CatmullRomCurve3(CTRL.map((p) => new THREE.Vector3(p[0], 0, p[1])), true, 'centripetal');
const N = 900;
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
/* ---------- 카트 ---------- */
const loader = new GLTFLoader();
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
  const g = new THREE.Group(), body = new THREE.Group(); g.add(body);
  const paint = new THREE.MeshStandardMaterial({ color, roughness: 0.35, metalness: 0.15 });
  const dark = new THREE.MeshStandardMaterial({ color: 0x24262b, roughness: 0.7 });
  const chrome = new THREE.MeshStandardMaterial({ color: 0xd8dde3, roughness: 0.25, metalness: 0.8 });
  const add = (geo, mat, x, y, z, rx = 0, ry = 0, rz = 0) => { const m = new THREE.Mesh(geo, mat); m.position.set(x, y, z); m.rotation.set(rx, ry, rz); m.castShadow = true; body.add(m); return m; };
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
  const wheel = new THREE.Group(); wheel.position.set(0, 0.8, 0.28); wheel.rotation.x = -0.75; body.add(wheel);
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
  const flames = [-0.24, 0.24].map((x) => { const f = new THREE.Mesh(new THREE.ConeGeometry(0.11, 0.7, 10), flameMat); f.rotation.x = -Math.PI / 2; f.position.set(x, 0.38, -1.7); f.visible = false; body.add(f); return f; });
  const shadow = new THREE.Mesh(new THREE.CircleGeometry(1.3, 20), new THREE.MeshBasicMaterial({ color: 0x000000, transparent: true, opacity: 0.22, depthWrite: false }));
  shadow.rotation.x = -Math.PI / 2; shadow.scale.set(0.75, 1.15, 1); shadow.position.y = 0.04; g.add(shadow);
  scene.add(g);
  return { g, body, wheels, wheel, flames, col };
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
    wrap.position.set(-_p.x, 0.47 - _p.y, -0.2 - _p.z);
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
    _g.set(a.s === 'left' ? 0.16 : -0.16, 0.02, -0.04);                              // 핸들 테 위의 두 점 (핸들과 함께 돈다)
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
    k.lap = 0; k.cp = true; k.done = false; k.finish = 0; k.bestLap = 0; k.lapStart = 0; k.lane = side; k.padCool = 0; k.spin = 0;
    k.prog = -(N - i);
  });
}

/* ---------- 조작 ---------- */
const key = { up: false, down: false, left: false, right: false, drift: false, boost: false };
let boostEdge = false, firstGas = -1;
const KEYMAP = { ArrowUp: 'up', KeyW: 'up', ArrowDown: 'down', KeyS: 'down', ArrowLeft: 'left', KeyA: 'left', ArrowRight: 'right', KeyD: 'right',
  ShiftLeft: 'drift', ShiftRight: 'drift', ControlLeft: 'boost', ControlRight: 'boost', Space: 'boost' };
addEventListener('keydown', (e) => {
  const k = KEYMAP[e.code];
  if (k) { if (k === 'boost' && !key.boost) boostEdge = true; if (k === 'up' && !key.up) gasPressed(); key[k] = true; e.preventDefault(); }
  if (e.code === 'Escape' || e.code === 'KeyP') togglePause();
  if (e.code === 'KeyR' && race.state === 'run') resetToTrack(player);
});
addEventListener('keyup', (e) => { const k = KEYMAP[e.code]; if (k) { key[k] = false; e.preventDefault(); } });
addEventListener('blur', () => { Object.keys(key).forEach((k) => { key[k] = false; }); if (race.state === 'run') togglePause(true); });
document.querySelectorAll('#touch [data-k]').forEach((b) => {
  const k = b.dataset.k === 'brake' ? 'down' : b.dataset.k;
  const on = (e) => { e.preventDefault(); if (k === 'boost' && !key.boost) { boostEdge = true; gasPressed(); } key[k] = true; b.classList.add('on'); };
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
  let maxV = k.boost > 0 ? BOOSTV : MAXV;
  const offroad = Math.abs(k.off) > W / 2 + 0.8;
  if (offroad && k.boost <= 0) maxV = OFFV;
  // 앞뒤 속도
  if (inp.thr > 0) { if (k.v < maxV) k.v += (k.boost > 0 ? 34 : 19) * inp.thr * dt * (1 - 0.55 * k.v / maxV); else k.v -= (k.v - maxV) * 2.2 * dt; }
  else k.v -= Math.sign(k.v) * Math.min(Math.abs(k.v), 6 * dt);
  if (inp.brk > 0) k.v -= (k.v > 0 ? 34 : 9) * inp.brk * dt;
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
  nearest(k);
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
  let vt = (MAXV - 2.6 + k.skill * 2.2) * (1 - 0.42 * clamp(bend / 1.3, 0, 1));
  const gap = player.prog - k.prog;                                                   // 너무 벌어지면 조금 맞춘다
  if (gap > 140) vt *= 1.07; else if (gap < -160) vt *= 0.9;
  const boost = k.bottles > 0 && bend < 0.12 && Math.random() < 0.01;
  if (bend > 0.9 && k.v > 16 && Math.random() < 0.02) k.bottles = Math.min(2, k.bottles + (k.skill > 0.5 ? 1 : 0));   // 굽은 길을 잘 돌면 부스터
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
function placeKart(k, dt) {
  k.g.position.set(k.x, 0, k.z);
  k.g.rotation.y = k.h;
  k.steerVis += (k.steer - k.steerVis) * Math.min(1, dt * 12);
  k.body.rotation.z = -k.steerVis * Math.min(1, Math.abs(k.v) / 20) * (k.drift ? 0.09 : 0.045);   // 돌 때 살짝 기운다
  k.body.position.y = Math.sin(race.t * 30 + k.x) * 0.006 * Math.min(1, Math.abs(k.v) / 10);
  k.spin += k.v * dt / 0.27;
  k.wheels.forEach((w) => { w.spin.rotation.x = k.spin; if (w.front) w.pivot.rotation.y = -k.steerVis * 0.45; });
  k.wheel.rotation.z = k.steerVis * 1.6;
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
  eng = { o1, o2, f, g, ng, out, nb };
}
function sfx(kind) {
  if (!AC || !soundOn) return;
  const t = AC.currentTime, o = AC.createOscillator(), g = AC.createGain(); o.connect(g); g.connect(eng.out);
  if (kind === 'beep' || kind === 'go') { o.type = 'square'; o.frequency.value = kind === 'go' ? 880 : 440; g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.001, t + (kind === 'go' ? 0.6 : 0.25)); o.start(t); o.stop(t + 0.7); }
  else if (kind === 'ding') { o.type = 'triangle'; o.frequency.setValueAtTime(990, t); o.frequency.setValueAtTime(1320, t + 0.08); g.gain.setValueAtTime(0.12, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.35); o.start(t); o.stop(t + 0.4); }
  else if (kind === 'boost') {
    const s = AC.createBufferSource(), f = AC.createBiquadFilter(), gg = AC.createGain(); s.buffer = eng.nb; f.type = 'lowpass'; f.frequency.setValueAtTime(400, t); f.frequency.exponentialRampToValueAtTime(3500, t + 0.5);
    gg.gain.setValueAtTime(0.18, t); gg.gain.exponentialRampToValueAtTime(0.001, t + 0.9); s.connect(f); f.connect(gg); gg.connect(eng.out); s.start(t); s.stop(t + 1); o.disconnect();
  } else if (kind === 'bump') { o.type = 'sine'; o.frequency.setValueAtTime(120, t); o.frequency.exponentialRampToValueAtTime(50, t + 0.15); g.gain.setValueAtTime(0.25, t); g.gain.exponentialRampToValueAtTime(0.001, t + 0.18); o.start(t); o.stop(t + 0.2); }
}
function engineSound(dt) {
  if (!eng) return;
  const sp = Math.abs(player.v), base = 55 + sp * 5.5 + (player.boost > 0 ? 40 : 0);
  eng.o1.frequency.setTargetAtTime(base, AC.currentTime, 0.05); eng.o2.frequency.setTargetAtTime(base * 0.5, AC.currentTime, 0.05);
  eng.f.frequency.setTargetAtTime(500 + sp * 40, AC.currentTime, 0.05);
  eng.g.gain.setTargetAtTime(race.state === 'run' || race.state === 'count' || race.state === 'end' ? 0.04 + sp * 0.0012 : 0, AC.currentTime, 0.1);
  eng.ng.gain.setTargetAtTime(player.drift && race.state === 'run' ? 0.06 + player.slip * 0.1 : 0, AC.currentTime, 0.04);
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
    race.state = 'run'; sfx('go'); el.textContent = 'GO!'; el.classList.add('go'); setTimeout(() => el.classList.add('hidden'), 700);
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
}

/* ---------- 불러오기 ---------- */
(async () => {
  const jobs = [loadModel(C.owner && C.owner.src, C.owner ? C.owner.h : 1.65, C.owner ? C.owner.rot : 0), loadModel(C.dog && C.dog.src, C.dog ? C.dog.h : 0.4, C.dog ? C.dog.rot : 0)];
  ais.forEach((k) => jobs.push(loadModel(k.src && k.src.src, Math.max(0.62, k.src && k.src.h ? k.src.h * 1.15 : 0.62), k.src ? k.src.rot : 0)));
  const res = await Promise.all(jobs);
  seatDriver(player, res[0]);
  if (res[1]) { const s = Math.min(1, 0.55 / (C.dog.h || 0.4)); res[1].wrap.scale.setScalar(s); seatDog(player, res[1], 0, 0.62, -0.82); }
  ais.forEach((k, i) => seatDog(k, res[2 + i], 0, 0.4, -0.12));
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
        step(player, pin, FIX);
        ais.forEach((k) => step(k, aiInput(k, FIX), FIX));
        collide();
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
  if (race.state !== 'menu') followCam(dt);
  engineSound(dt);
  renderer.render(scene, camera);
}
frame();
window.__kart = { karts, race, player, P, N, LEN, start, step, aiInput, collide, placeGrid };
