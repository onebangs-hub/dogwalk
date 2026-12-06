/* 도그워크(DogWalk) - 3D 강아지 산책 (Three.js) */
import * as THREE from 'three';
import { gltfLoader } from './gltf.js';                     // GLB 읽기 (Draco 압축 모델 포함)
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';
import * as DV from 'dogvest';                                   // 강아지 옷(조끼): assets/js/dogvest.js

const CFG = Object.assign({
  api: 'api.php', leash: 4, treatCount: 30,
  sceneSeongsu: '', sceneYeongdong: '', sceneHannam: '', sceneApartment: '', sceneNamsan: '',
  dogModel: '', dogHeight: 0.4, dogModelRot: 0, dogWalkRef: 0.5, dogRunRef: 2.2,
  ownerModel: '', ownerHeight: 1.65, ownerModelRot: 0, ownerWalkRef: 1.0, ownerRunRef: 3.0,
  walkSpeed: 1.4, runSpeed: 3.6,
  startX: 250, startZ: -4.2, startHeading: -90, dogColors: [], dogColor: 'none', login: false, csrf: '', vests: {}, presence: false, look: 'real', outline: 1, world: null, ads: [], music: [], musicVolume: 40, stepSound: '', dogBark: '',
}, window.DOGWALK_CFG || {});

const $ = (id) => document.getElementById(id);
const DBG = {};   // 자동 점검용 (window.__dogwalk.dbg)
const TAU = Math.PI * 2;
const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
function lerpAngle(a, b, t) {
  const d = ((b - a + Math.PI) % TAU + TAU) % TAU - Math.PI;
  return a + d * t;
}
function seeded(seed) {
  let a = seed >>> 0;
  return function () {
    a = (a + 0x6D2B79F5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
const rand = seeded(20261123);

// 털 색: 관리자에서 정한 목록(CFG.dogColors)을 쓴다. key 'none' 은 모델 원래 색
const COATS = { none: 0xe6c89a };
(CFG.dogColors || []).forEach((c) => { COATS[c.key] = parseInt(String(c.hex).replace('#', ''), 16); });

/* ------------------------------------------------------------------ */
/* 렌더러 / 장면                                                        */
/* ------------------------------------------------------------------ */
const canvas = $('scene');
const renderer = new THREE.WebGLRenderer({ canvas, antialias: true });
renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
renderer.shadowMap.enabled = true;
renderer.shadowMap.type = THREE.PCFSoftShadowMap;
renderer.toneMapping = THREE.ACESFilmicToneMapping;
renderer.toneMappingExposure = 1.12;
// 화면 스타일: 'cartoon' 이면 반짝임 없는 고른 조명, 선명한 색, 캐릭터 외곽선으로 만화 느낌을 낸다
const TOON = CFG.look === 'cartoon';
if (TOON) { renderer.toneMapping = THREE.NoToneMapping; document.body.classList.add('look-cartoon'); }
const outlineK = { value: 0.001 };   // 외곽선용: 깊이 1m 에서 화면 1픽셀의 길이 (매 프레임 갱신)

/* 화면 준비 중 가림막 (아래 updatePrep 에서 쓴다) */
const prepEl = document.getElementById('prep'), prepBarEl = document.getElementById('prepBar');
const prepState = { loaded: 0, total: 0, done: false, t: 0, p: 0, gone: !prepEl, frames: 0, t0: performance.now(), need: 0, got: 0 };
if (prepEl) {
  THREE.DefaultLoadingManager.onProgress = (url, loaded, total) => { prepState.loaded = loaded; prepState.total = total; };
  THREE.DefaultLoadingManager.onLoad = () => { prepState.done = true; };
  THREE.DefaultLoadingManager.onError = () => { prepState.loaded++; };
}
/* 강아지·보호자처럼 꼭 있어야 하는 것만 센다 (나무·건물 같은 꾸밈은 들어오는 대로 나타난다) */
function prepNeed() { prepState.need++; }
function prepGot() { prepState.got++; }
const scene = new THREE.Scene();
scene.background = new THREE.Color(0x9fd4f5);
scene.fog = new THREE.Fog(0x9fd4f5, 160, 1500);

const camera = new THREE.PerspectiveCamera(55, 1, 0.3, 3000);

const hemi = new THREE.HemisphereLight(0xffffff, 0x6b8f4e, 0.9);
scene.add(hemi);
const sun = new THREE.DirectionalLight(0xfff4d6, 1.6);
sun.castShadow = true;
sun.shadow.mapSize.set(2048, 2048);
sun.shadow.camera.left = -32; sun.shadow.camera.right = 32;
sun.shadow.camera.top = 32; sun.shadow.camera.bottom = -32;
sun.shadow.camera.near = 1; sun.shadow.camera.far = 260;
sun.shadow.bias = -0.0006;
scene.add(sun, sun.target);
const sunOffset = new THREE.Vector3(40, 60, 20);

const mat = (color, opt) => new THREE.MeshStandardMaterial(Object.assign({ color, roughness: 0.9, metalness: 0 }, opt || {}));

/* ------------------------------------------------------------------ */
/* 질감과 자연물: 코드로 만드는 텍스처, 물, 하늘, 나무                    */
/* ------------------------------------------------------------------ */
const MAX_ANISO = renderer.capabilities.getMaxAnisotropy();
DV.setAnisotropy(MAX_ANISO);

/* 이어 붙여도 경계가 보이지 않는 값 노이즈 */
function hash2(i, j) {
  const s = Math.sin(i * 127.1 + j * 311.7) * 43758.5453;
  return s - Math.floor(s);
}
function vnoise(x, y, period) {
  const xi = Math.floor(x), yi = Math.floor(y), xf = x - xi, yf = y - yi;
  const w = (n) => ((n % period) + period) % period;
  const a = hash2(w(xi), w(yi)), b = hash2(w(xi + 1), w(yi)), c = hash2(w(xi), w(yi + 1)), d = hash2(w(xi + 1), w(yi + 1));
  const u = xf * xf * (3 - 2 * xf), v = yf * yf * (3 - 2 * yf);
  return a + (b - a) * u + (c - a) * v + (a - b - c + d) * u * v;
}
function fbm(u, v, base, oct) {
  let sum = 0, amp = 0.5, f = base, norm = 0;
  for (let o = 0; o < oct; o++) { sum += vnoise(u * f, v * f, f) * amp; norm += amp; amp *= 0.5; f *= 2; }
  return sum / norm;
}
function noise3(x, y, z) {
  const a = Math.sin(x * 1.7 + y * 2.3 + z * 1.3) + Math.sin(x * 3.1 - z * 2.7 + y * 0.7) * 0.5 + Math.sin(y * 4.3 + z * 3.7 - x * 2.1) * 0.25;
  return a / 1.75;
}
/* 바닥·길 무늬 크기. 작을수록 첫 화면이 빨리 열린다 (여러 번 반복해 깔리므로 눈에 잘 띄지 않는다) */
const TEX_BIG = 352, TEX_SMALL = 192;
/* fn(u, v) -> [r, g, b] (0..255) 로 반복 텍스처를 만든다 */
/* 무늬 그림은 미리 그려 둔 파일(assets/img/tex/<이름>.jpg)을 읽는다. 첫 화면에서 수백만 번 계산하지 않아도 된다.
   파일이 없거나 못 읽으면 예전처럼 코드로 그린다. 무늬 식(TEX·edgeAlpha)을 바꾸면 브라우저 콘솔에서 __dogwalk.bakeAllTextures() 로 다시 그려 jpg 로 저장하고 ver 를 올린다 */
const TEX_BAKED = { dir: new URL('../img/tex/', import.meta.url).href, ver: 1,
  keys: new Set(['tex_grass', 'tex_forestGrass', 'tex_autumnGrass', 'tex_soil', 'tex_asphalt', 'tex_paving', 'tex_stone', 'tex_bark', 'tex_leaf', 'edge0', 'edge1', 'edge2', 'edge3']) };
const _tileCache = new Map(), _tileUsers = new Map();            // 같은 무늬는 한 번만 그린다 (그림은 같고 되풀이 횟수만 다르다)
function tileCanvas(size, fn) {
  const cv = document.createElement('canvas');
  cv.width = cv.height = size;
  const g = cv.getContext('2d'), img = g.createImageData(size, size), d = img.data;
  for (let y = 0; y < size; y++) {
    for (let x = 0; x < size; x++) {
      const c = fn(x / size, y / size), o = (y * size + x) * 4;
      d[o] = c[0]; d[o + 1] = c[1]; d[o + 2] = c[2]; d[o + 3] = 255;
    }
  }
  g.putImageData(img, 0, 0);
  return cv;
}
function tileTexture(size, fn, repeatX, repeatY, key) {
  if (key && _tileCache.has(key)) {
    const base = _tileCache.get(key), t = base.clone();          // 그림(source)은 같이 쓴다: GPU 에도 한 번만 올라간다
    t.repeat.set(repeatX || 1, repeatY || 1);
    if (base.image) t.needsUpdate = true; else _tileUsers.get(key).push(t);   // 그림 파일을 아직 읽는 중이면 다 읽은 뒤에 올린다
    return t;
  }
  const baked = key && !window.__noBaked && TEX_BAKED.keys.has(key);
  const tex = baked ? new THREE.Texture() : new THREE.CanvasTexture(tileCanvas(size, fn));
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
  tex.repeat.set(repeatX || 1, repeatY || 1);
  tex.anisotropy = MAX_ANISO;
  if (!key) return tex;
  _tileCache.set(key, tex); _tileUsers.set(key, []);
  if (baked) {
    const im = new Image();
    prepNeed();                                                  // 바닥 무늬가 들어온 뒤에 준비 화면을 연다
    const put = (src) => {
      tex.image = src;                                           // 사본들도 같은 그림을 본다
      _tileUsers.get(key).forEach((t) => { t.needsUpdate = true; }); _tileUsers.set(key, []);
      prepGot();
    };
    im.onload = () => put(im);
    im.onerror = () => { console.warn('무늬 그림을 읽지 못해 직접 그립니다: ' + key); put(tileCanvas(size, fn)); };
    im.src = TEX_BAKED.dir + key + '.jpg?v=' + TEX_BAKED.ver;
  }
  return tileTexture(size, fn, repeatX, repeatY, key);           // 처음 것도 사본을 준다 (원본은 깨끗하게 둔다)
}
/* 무늬 그림 파일을 다시 만들 때 쓴다: 모든 무늬를 코드로 그려 캔버스로 돌려준다 */
function bakeAllTextures() {
  window.__noBaked = true; _tileCache.clear(); _tileUsers.clear();
  ['grass', 'forestGrass', 'autumnGrass', 'soil', 'asphalt', 'paving', 'stone', 'bark', 'leaf'].forEach((n) => TEX[n](1, 1));
  [0, 1, 2, 3].forEach((m) => edgeAlpha(m, 1, 1));
  const out = {}; _tileCache.forEach((t, k) => { out[k] = t.image; });
  return out;
}
/* 넓은 바닥이 같은 무늬로 되풀이되어 보이지 않도록, 자리에 따라 바탕색을 밝히거나 어둡게 한다.
   큰 얼룩(macro)은 볕과 그늘이 번갈아 드는 땅빛, 잔 얼룩(dapple)은 나뭇잎 사이로 떨어지는 그늘이다. */
function groundShade(m, macro, dapple) {
  const f = (n) => n.toFixed(3);
  m.onBeforeCompile = (sh) => {
    sh.vertexShader = 'varying vec2 vDwXZ;\n' + sh.vertexShader.replace('#include <fog_vertex>',
      '#include <fog_vertex>\n\tvDwXZ = ( modelMatrix * vec4( transformed, 1.0 ) ).xz;');
    sh.fragmentShader = 'varying vec2 vDwXZ;\n' + sh.fragmentShader.replace('#include <map_fragment>', `#include <map_fragment>
	float dwM = sin( vDwXZ.x * 0.047 + 1.3 ) * sin( vDwXZ.y * 0.039 - 0.7 ) + 0.7 * sin( vDwXZ.x * 0.017 - 2.1 ) * sin( vDwXZ.y * 0.023 + 1.1 );
	float dwD = sin( vDwXZ.x * 0.38 + 1.9 * sin( vDwXZ.y * 0.19 + 0.4 ) ) * sin( vDwXZ.y * 0.31 - 1.6 * sin( vDwXZ.x * 0.15 ) );
	float dwK = 1.0 + ${f(macro)} * dwM - ${f(dapple)} * smoothstep( 0.15, 0.95, dwD );
	diffuseColor.rgb *= vec3( dwK + 0.035 * dwM, dwK, dwK - 0.02 * dwM );`);
  };
  m.customProgramCacheKey = () => 'dwShade' + f(macro) + '_' + f(dapple);
  return m;
}
/* 길 가장자리가 풀밭에 번져 들어가게 하는 투명 무늬 (가장자리만 들쑥날쑥 지운다).
   mode 0 = u 를 가로질러 양쪽 (u 가 0~2 인 띠), 1 = v 를 가로질러 양쪽 (평면), 2 = v 가 큰 쪽 한 쪽만 (길 옆에 덧대는 흙 어깨), 3 = 가운데에서 둥글게 (둥근 마당) */
function edgeAlpha(mode, rx, ry) {
  const t = tileTexture(TEX_SMALL, (u, v) => {
    const e = mode === 0 ? Math.abs(u - 0.5) * 2 : mode === 1 ? Math.abs(v - 0.5) * 2 : mode === 3 ? Math.min(1, Math.hypot(u - 0.5, v - 0.5) * 2) : v;
    const wob = (fbm(u, v, 3, 3) - 0.5) * 0.3 + (fbm(u + 0.4, v + 0.7, 9, 2) - 0.5) * 0.16;
    const k = 1 - sstep((mode === 2 ? 0.22 : 0.62) + wob, mode === 2 ? 0.92 : 1.0, e);
    return [k * 255, k * 255, k * 255];
  }, rx, ry, 'edge' + mode);
  t.colorSpace = THREE.NoColorSpace;
  return t;
}
const mixc = (a, b, t) => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t];

const TEX = {
  // 잔디: 얼룩 + 잔 결
  grass(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const patch = fbm(u, v, 4, 4), fine = fbm(u, v, 64, 2), blade = vnoise(u * 180, v * 40, 180);
      let c = mixc([88, 100, 56], [118, 130, 70], patch);
      c = mixc(c, [140, 150, 88], Math.max(0, fine - 0.55) * 1.2);
      const k = 0.82 + blade * 0.3;
      return [c[0] * k, c[1] * k, c[2] * k];
    }, rx, ry, 'tex_grass');
  },
  // 숲 바닥 잔디: 볕과 그늘이 섞여 얼룩덜룩한 풀밭 (서울숲)
  forestGrass(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const patch = fbm(u, v, 3, 4), sun = fbm(u + 0.37, v + 0.11, 9, 3), dry = fbm(u + 0.6, v + 0.2, 26, 2), blade = vnoise(u * 150, v * 38, 150);
      let c = mixc([82, 92, 54], [120, 132, 72], patch);                     // 그늘진 짙은 풀 ~ 볕 든 밝은 풀
      c = mixc(c, [146, 154, 94], Math.max(0, sun - 0.52) * 1.3);            // 볕이 고인 자리
      c = mixc(c, [150, 138, 92], Math.max(0, dry - 0.68) * 1.5);            // 군데군데 마른 풀
      const k = 0.88 + blade * 0.24;
      return [c[0] * k, c[1] * k, c[2] * k];
    }, rx, ry, 'tex_forestGrass');
  },
  // 가을 풀밭: 누렇게 마른 풀과 떨어진 잎
  autumnGrass(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const patch = fbm(u, v, 3, 4), sun = fbm(u + 0.37, v + 0.11, 9, 3), fall = fbm(u + 0.6, v + 0.2, 22, 2), blade = vnoise(u * 150, v * 38, 150);
      let c = mixc([108, 114, 62], [176, 160, 86], patch);                  // 시든 풀 ~ 누런 풀
      c = mixc(c, [202, 180, 102], Math.max(0, sun - 0.48) * 1.5);          // 볕이 고인 자리
      c = mixc(c, [170, 106, 52], Math.max(0, fall - 0.6) * 1.7);           // 떨어진 잎이 쌓인 자리
      const k = 0.9 + blade * 0.22;
      return [c[0] * k, c[1] * k, c[2] * k];
    }, rx, ry, 'tex_autumnGrass');
  },
  // 흙길: 밟혀 다져진 마른 흙과 작은 돌
  soil(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const patch = fbm(u, v, 4, 4), worn = fbm(u + 0.2, v + 0.6, 11, 3), peb = vnoise(u * 80, v * 80, 80), grain = hash2(Math.floor(u * 512), Math.floor(v * 512));
      let c = mixc([146, 120, 90], [198, 176, 142], patch);                  // 축축한 흙 ~ 마른 흙
      c = mixc(c, [124, 100, 74], Math.max(0, worn - 0.56) * 1.3);           // 자주 밟혀 팬 자리
      if (peb > 0.85) c = mixc(c, [198, 192, 180], (peb - 0.85) * 4.5);      // 드러난 잔돌
      const k = 0.93 + grain * 0.14;
      return [c[0] * k, c[1] * k, c[2] * k];
    }, rx, ry, 'tex_soil');
  },
  // 아스팔트: 잔 알갱이 + 얼룩
  asphalt(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const grain = hash2(Math.floor(u * 512), Math.floor(v * 512)), blot = fbm(u, v, 6, 3), crack = fbm(u, v, 24, 2);
      const k = 58 + grain * 34 + blot * 22 - (crack > 0.72 ? 14 : 0);
      return [k * 0.94, k * 1.0, k * 1.06];
    }, rx, ry, 'tex_asphalt');
  },
  // 보행로: 줄눈이 있는 블록 포장
  paving(rx, ry) {
    return tileTexture(TEX_BIG, (u, v) => {
      const cols = 8, rows = 16;
      const row = Math.floor(v * rows), off = row % 2 ? 0.5 : 0;
      const fx = (u * cols + off) % 1, fy = (v * rows) % 1;
      const joint = fx < 0.035 || fy < 0.07;
      const tone = hash2(Math.floor(u * cols + off) % cols, row), grain = hash2(Math.floor(u * 512), Math.floor(v * 512));
      const k = joint ? 0.72 : 0.92 + tone * 0.14 + grain * 0.06;
      return [196 * k, 180 * k, 156 * k];
    }, rx, ry, 'tex_paving');
  },
  // 돌 제방
  stone(rx, ry) {
    return tileTexture(TEX_SMALL, (u, v) => {
      const a = fbm(u, v, 8, 4), g = hash2(Math.floor(u * 256), Math.floor(v * 256));
      const k = 110 + a * 60 + g * 16;
      return [k, k * 0.98, k * 0.93];
    }, rx, ry, 'tex_stone');
  },
  // 나무껍질: 세로 결
  bark() {
    return tileTexture(TEX_SMALL, (u, v) => {
      const s = vnoise(u * 28, v * 5, 28), f = fbm(u, v, 16, 3);
      const k = 0.55 + s * 0.5 + f * 0.25;
      return [175 * k, 131 * k, 94 * k];
    }, 2, 2, 'tex_bark');
  },
  // 잎: 밝고 어두운 잎 무더기
  leaf() {
    return tileTexture(TEX_SMALL, (u, v) => {
      const a = fbm(u, v, 24, 3), b = vnoise(u * 90, v * 90, 90);
      const k = 0.66 + a * 0.42 + (b - 0.5) * 0.3;
      return [106 * k, 120 * k, 71 * k];
    }, 7, 5, 'tex_leaf');
  },
};
/* 하늘: 위는 짙고 지평선은 밝은 그러데이션, 해 주변이 밝다 */
const skyUniforms = {
  uTop: { value: new THREE.Color(0x4f95d6) }, uHorizon: { value: new THREE.Color(0xcfe6f5) },
  uSunDir: { value: new THREE.Vector3(0.5, 0.8, 0.2) }, uSunColor: { value: new THREE.Color(0xfff4d6) }, uGlow: { value: 0.35 },
};
const skyDome = new THREE.Mesh(new THREE.SphereGeometry(2600, 32, 16), new THREE.ShaderMaterial({
  uniforms: skyUniforms, side: THREE.BackSide, depthWrite: false, fog: false,
  vertexShader: 'varying vec3 vDir; void main(){ vDir = normalize(position); gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
  fragmentShader: `
    uniform vec3 uTop, uHorizon, uSunDir, uSunColor; uniform float uGlow; varying vec3 vDir;
    void main(){
      vec3 d = normalize(vDir);
      float h = clamp(d.y, 0.0, 1.0);
      vec3 col = mix(uHorizon, uTop, pow(h, 0.55));
      float s = max(dot(d, normalize(uSunDir)), 0.0);
      col += uSunColor * (pow(s, 6.0) * uGlow * 0.5 + pow(s, 600.0) * 1.5);
      gl_FragColor = vec4(col, 1.0);
      #include <tonemapping_fragment>
      #include <colorspace_fragment>
    }`,
}));
skyDome.renderOrder = -10; skyDome.frustumCulled = false;
scene.add(skyDome);

// 낮 하늘: 하늘 사진을 하늘 띠(지평선 아래 5도 ~ 위 65도)에 두르고, 위쪽은 사진의 맨 윗부분 색으로 자연스럽게 잇는다
const DAY_SKY_TOP = 0x0141a9;
let daySky = null;
new THREE.TextureLoader().load('assets/img/sky_day.jpg', (tex) => {
  tex.colorSpace = THREE.SRGBColorSpace; tex.wrapS = THREE.MirroredRepeatWrapping; tex.repeat.x = 2;   // 좌우를 뒤집어 이어 붙여 이음매가 없다
  const ac = document.createElement('canvas'); ac.width = 4; ac.height = 128;
  const ag = ac.getContext('2d'), gr = ag.createLinearGradient(0, 0, 0, 128);
  gr.addColorStop(0, '#000'); gr.addColorStop(0.2, '#fff'); gr.addColorStop(1, '#fff'); ag.fillStyle = gr; ag.fillRect(0, 0, 4, 128);
  daySky = new THREE.Mesh(new THREE.SphereGeometry(2500, 48, 12, 0, TAU, Math.PI * 25 / 180, Math.PI * 70 / 180),
    new THREE.MeshBasicMaterial({ map: tex, alphaMap: new THREE.CanvasTexture(ac), transparent: true, side: THREE.BackSide, fog: false, depthWrite: false, toneMapped: false }));
  daySky.renderOrder = -9.5; daySky.frustumCulled = false; daySky.visible = false;
  scene.add(daySky);
  applyTime(game.timeOfDay);
});

/* 강물: 잔물결 법선 + 하늘 반사(프레넬) + 햇빛 반짝임 */
const waterUniforms = THREE.UniformsUtils.merge([THREE.UniformsLib.fog, {
  uTime: { value: 0 },
  uDeep: { value: new THREE.Color(0x2f5560) }, uTop: { value: new THREE.Color(0x4f95d6) }, uHorizon: { value: new THREE.Color(0xcfe6f5) },
  uSunDir: { value: new THREE.Vector3(0.5, 0.8, 0.2) }, uSunColor: { value: new THREE.Color(0xfff4d6) }, uSpec: { value: 1.0 },
}]);
const waterMat = new THREE.ShaderMaterial({
  uniforms: waterUniforms, fog: true, transparent: true, depthWrite: false,
  vertexShader: `
    varying vec3 vWorld;
    #include <fog_pars_vertex>
    void main(){
      vec4 wp = modelMatrix * vec4(position, 1.0);
      vWorld = wp.xyz;
      vec4 mvPosition = viewMatrix * wp;
      gl_Position = projectionMatrix * mvPosition;
      #include <fog_vertex>
    }`,
  fragmentShader: `
    uniform float uTime, uSpec; uniform vec3 uDeep, uTop, uHorizon, uSunDir, uSunColor;
    varying vec3 vWorld;
    #include <fog_pars_fragment>
    float hash(vec2 p){ return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
    float noise(vec2 p){ vec2 i = floor(p), f = fract(p); f = f * f * (3.0 - 2.0 * f);
      return mix(mix(hash(i), hash(i + vec2(1, 0)), f.x), mix(hash(i + vec2(0, 1)), hash(i + vec2(1, 1)), f.x), f.y); }
    float height(vec2 p){
      float t = uTime;
      float h = sin(dot(p, vec2(0.18, 0.06)) + t * 0.9) * 0.5 + sin(dot(p, vec2(-0.07, 0.21)) + t * 0.7) * 0.35;
      h += noise(p * 0.35 + vec2(t * 0.3, t * 0.1)) * 1.0 + noise(p * 1.1 - vec2(t * 0.45, -t * 0.25)) * 0.4 + noise(p * 2.9 + vec2(-t * 0.5, t * 0.7)) * 0.12;
      return h;
    }
    void main(){
      vec2 p = vWorld.xz;
      float dist = length(cameraPosition - vWorld);
      float e = 0.25, fade = clamp(60.0 / dist, 0.12, 1.0);          // 멀수록 물결을 약하게
      float h0 = height(p), hx = height(p + vec2(e, 0.0)), hz = height(p + vec2(0.0, e));
      vec3 n = normalize(vec3(-(hx - h0) / e * 0.11 * fade, 1.0, -(hz - h0) / e * 0.11 * fade));
      vec3 V = normalize(cameraPosition - vWorld);
      float fres = 0.05 + 0.62 * pow(1.0 - max(dot(n, V), 0.0), 4.0);
      vec3 R = reflect(-V, n);
      vec3 sky = mix(uHorizon, uTop, pow(clamp(R.y * 1.6, 0.0, 1.0), 0.6)) * 0.86;
      vec3 col = mix(uDeep, sky, clamp(fres, 0.0, 1.0));
      float s = max(dot(R, normalize(uSunDir)), 0.0);
      col += uSunColor * (pow(s, 220.0) * 1.2 + pow(s, 30.0) * 0.08) * uSpec;
      // 맑은 물: 내려다보면 바닥이 비치고, 비스듬히 볼수록 하늘을 비추며 불투명해진다
      float alpha = mix(0.6, 1.0, clamp(fres * 1.55, 0.0, 1.0));
      gl_FragColor = vec4(col, alpha);
      #include <tonemapping_fragment>
      #include <colorspace_fragment>
      #include <fog_fragment>
    }`,
});

/* ------------------------------------------------------------------ */
/* 한강 남쪽 강변 (영동대교 - 성수대교 - 한남대교)                        */
/*   방향: -z 가 북쪽(강), +z 가 남쪽(올림픽대로, 압구정), +x 가 동쪽      */
/*   실제 약 4km 구간을 660m 로 압축했다                                 */
/* ------------------------------------------------------------------ */
const COURSE = { x0: -330, x1: 330, zMin: -9.2, zMax: 21 };
const RIVER = { edge: -12, far: -300 };         // 남쪽 물가, 북쪽 물가
const DECK_Y = 13;                              // 다리 상판 높이
const BRIDGE_Z0 = -345, BRIDGE_Z1 = 95;         // 다리가 놓이는 구간(북 -> 남)
const BRIDGES = [
  { key: 'yeongdong', name: '영동대교', x: 300, type: 'girder', width: 22, span: 44 },
  { key: 'seongsu', name: '성수대교', x: 80, type: 'truss', width: 20, span: 88 },
  { key: 'hannam', name: '한남대교', x: -300, type: 'wide', width: 36, span: 29 },
];
// 출발 지점과 방향: 고른 코스(CFG.start*)를 따른다. 기본은 영동대교 쪽에서 서쪽(한남대교)으로
const START = { x: CFG.startX, z: CFG.startZ, heading: CFG.startHeading * Math.PI / 180 };
// 관리자가 만든 다른 배경(공원 등). 없으면 한강 강변
const WORLD = CFG.world && CFG.world.type === 'custom' ? CFG.world : null;
/* 애견카페: 코스 중간의 카페 문으로 들어가면 멀리 떨어진 뒤뜰(z = CAFE_Z 둘레)로 옮겨 간다. 그곳은 굽이도 언덕도 없는 평지다.
   산책 코스의 어떤 것과도 겹치지 않는 빈 쪽(바다가 남쪽이면 북쪽)에 둔다. 너무 멀면 뼈대 모델의 그림자가 거칠어지므로 1.3km 만 떨어뜨린다 */
const CAFE_Z = WORLD && WORLD.sea === 'south' ? -1300 : 1300, CAFE_R = 400;
const inYard = (z) => Math.abs(z - CAFE_Z) < CAFE_R;
const cafe = { on: !!CFG.cafe, site: null, inside: false, busy: false, ready: null, group: null, npcs: [], others: new Map(), last: -1, seen: {}, synced: false, lampI: 0, says: [], seat: 0 };
const SHOP = CFG.shop || null;                           // 애견상점 (관리자 > 애견상점)
const VET = CFG.vet || null;                             // AI 동물병원 (관리자 > AI 동물병원)
const vet = { on: !!VET, site: null, group: null, markIn: null, cols: [], told: false, enter: false, open: false, sid: '', busy: false, talkUntil: 0, think: false, doc: null };
const shop = { on: !!SHOP, site: null, group: null, markIn: null, told: false, enter: false, open: false, sec: 'point', tab: 'all', focus: 0, msg: '', msgWarn: false, items: SHOP ? (SHOP.items || []) : [], points: SHOP ? (SHOP.points | 0) : 0 };
const SHOP_W = 3.4, SHOP_D = 2.4;                       // 가게 건물 크기 (코드로 짓는 작은 가게. 모델 파일을 읽지 않는다)
let _shopGeo = null, _shopMats = null;                  // 가게 모양과 재질 (가게를 지을 때 한 번 만든다. 세상을 짓는 코드보다 앞에 둔다)
const HAN_CAFE = { x: 6, z: 11.4 };                     // 한강 코스의 카페 자리 (잔디밭, 문은 강 쪽)
if (WORLD) {
  WORLD.w = clamp(+WORLD.w || 160, 40, 600); WORLD.d = clamp(+WORLD.d || 120, 40, 600);
  COURSE.x0 = -WORLD.w / 2; COURSE.x1 = WORLD.w / 2; COURSE.zMin = -WORLD.d / 2; COURSE.zMax = WORLD.d / 2;
  WORLD.pa = WORLD.w * 0.36; WORLD.pb = WORLD.d * 0.34;                     // 둘레길(타원) 반지름
  WORLD.loop = WORLD.path === 'loop' || WORLD.path === 'trail';
  // 바다가 있는 배경: 산책로(z = 0) 옆 모래사장을 지나 물가에서 몇 걸음까지만 들어갈 수 있다
  WORLD.seaDir = WORLD.sea === 'south' ? 1 : WORLD.sea === 'north' ? -1 : 0;
  WORLD.shore = 3 + clamp(+WORLD.beach || 28, 8, 120);
  // 구불구불한 길: 동서로 가되 좌우로 굽이친다. pathZ(x) = 길 가운데의 z, pathS(x) = 그 기울기
  WORLD.curve = WORLD.path === 'curve';
  WORLD.pathZ = WORLD.curve ? (x) => 7.5 * Math.sin(x / 26) + 4.5 * Math.sin(x / 11.5 + 1.3) + 3 * Math.sin(x / 61 + 0.6) : () => 0;
  WORLD.pathS = WORLD.curve ? (x) => 7.5 / 26 * Math.cos(x / 26) + 4.5 / 11.5 * Math.cos(x / 11.5 + 1.3) + 3 / 61 * Math.cos(x / 61 + 0.6) : () => 0;
  // 물가까지의 거리(바다 쪽이 +). 굽은 길에서는 물가도 길을 따라 들쭉날쭉하고, 길에서 적어도 6m 는 떨어진다
  WORLD.shoreAt = WORLD.curve && WORLD.seaDir
    ? (x) => { const pz = WORLD.seaDir * WORLD.pathZ(x); return Math.max(pz + 6, pz * 0.55 + WORLD.shore + 5 * Math.sin(x / 37 + 2) + 2.5 * Math.sin(x / 13.7)); }
    : () => WORLD.shore;
  // 굽은 바닷길에서는 길과 모래 사이에 들쭉날쭉한 풀밭 띠를 둔다 (길 가운데에서 모래가 시작되는 곳까지의 거리)
  WORLD.vergeAt = WORLD.curve && WORLD.seaDir ? (x) => 3.6 + 0.9 * Math.sin(x / 7.3) + 0.5 * Math.sin(x / 3.1 + 1) : () => 2.4;
  const shoreMax = WORLD.curve ? WORLD.shore + 17 : WORLD.shore;
  if (WORLD.seaDir > 0) COURSE.zMax = shoreMax + 2.5; else if (WORLD.seaDir < 0) COURSE.zMin = -shoreMax - 2.5;
  START.x = clamp(START.x, COURSE.x0 + 3, COURSE.x1 - 3); START.z = clamp(START.z, COURSE.zMin + 3, COURSE.zMax - 3);
  // 구불구불한 둘레길: 타원을 따라 돌되 안팎으로 굽이친다 (출발 지점 앞뒤는 타원 그대로). loopK(t) = 타원 반지름에 곱하는 값
  const lt0 = Math.atan2(START.z / WORLD.pb, START.x / WORLD.pa);
  WORLD.loopK = WORLD.path === 'trail'
    ? (t) => { const u = Math.atan2(Math.sin(t - lt0), Math.cos(t - lt0)); return 1 + sstep(0.95, 1.45, Math.abs(u)) * (0.12 * Math.sin(3 * u + 2.6) + 0.09 * Math.sin(5 * u + 0.5) + 0.05 * Math.sin(7 * u + 4.2)); }
    : () => 1;
  WORLD.loopPt = (t) => { const k = WORLD.loopK(t); return [WORLD.pa * k * Math.cos(t), WORLD.pb * k * Math.sin(t)]; };
  if (WORLD.curve) {                                    // 길 위에서, 길이 뻗은 쪽을 보고 출발한다
    const sl = WORLD.pathS(START.x), fw = Math.sin(START.heading) >= 0 ? 1 : -1;
    START.z = WORLD.pathZ(START.x); START.heading = Math.atan2(fw, fw * sl);
  }
}
/* ------------------------------------------------------------------ */
/* 한강 강변의 굽이와 높낮이                                            */
/* ------------------------------------------------------------------ */
/* 놀이 계산(걷기, 충돌, 강아지, 간식)은 곧은 좌표 그대로 하고, 화면에 그릴 때만 셰이더가 모든 물체를
   강변의 굽이만큼 옆으로 밀고(bendZ) 땅 높이만큼 올린다(groundY). 다리 가까이에서는 둘 다 0 이 되어 다리는 제자리에 있다.
   - 보통 물체(나무, 벤치, 강아지…): 물체의 원점에서 구한 값으로 통째로 옮긴다
   - 길게 누운 땅과 길(WARP_VERT): 꼭짓점마다 따로 옮겨 굽은 띠가 된다 */
const HILLS = WORLD ? clamp(+WORLD.hills || 0, 0, 2) : 0;                        // 직접 만든 배경의 언덕 높이 배수 (0 이면 평지)
const WARP = !WORLD || HILLS > 0;
/* 직접 만든 배경의 언덕: 완만한 굴곡 둘에 봉긋한 언덕 하나. WZ 는 평평하게 다질 자리(연못, 큰 건물 터) */
const HK = WORLD ? { a1: 1.2 * HILLS, a2: 0.9 * HILLS, a3: 3.2 * HILLS, hx: -0.27 * WORLD.w, hz: (WORLD.seaDir ? -0.3 * WORLD.seaDir : 0.3) * WORLD.d, hr: Math.max(14, Math.min(0.12 * WORLD.w, 30)) } : null;     // 봉긋한 언덕은 육지 쪽에
const WZ = [];
function hillsY(x, z) {
  if (inYard(z)) return 0;
  let h = HK.a1 * (0.5 + 0.5 * Math.sin(x / 21 + 0.6 + 0.8 * Math.sin(z / 27))) + HK.a2 * (0.5 + 0.5 * Math.sin(z / 15 - 0.4 + 0.7 * Math.sin(x / 33)));
  const dx = x - HK.hx, dz = z - HK.hz; h += HK.a3 * Math.exp(-(dx * dx + dz * dz) / (HK.hr * HK.hr));
  for (let i = 0; i < WZ.length; i++) {
    const zn = WZ[i], d = zn.hx !== undefined ? Math.hypot(Math.max(Math.abs(x - zn.x) - zn.hx, 0), Math.max(Math.abs(z - zn.z) - zn.hz, 0)) : Math.max(Math.hypot(x - zn.x, z - zn.z) - zn.r, 0);
    h += (zn.hc - h) * (1 - sstep(zn.e0, zn.e1, d));
  }
  if (WORLD.seaDir) {                                         // 바다가 있으면 길가(풀밭 띠 끝)부터 물가 4m 앞까지 고르게 낮아져 0 이 된다
    const zs = z * WORLD.seaDir, v = WORLD.seaDir * WORLD.pathZ(x) + WORLD.vergeAt(x), sh = WORLD.shoreAt(x) - 4;
    h *= clamp((sh - zs) / Math.max(1, sh - v), 0, 1);
  }
  return h;
}
/* 다질 자리를 더한다: 둥근 자리 {x, z, r} 또는 네모 자리 {x, z, hx, hz}. e0~e1: 가장자리에서 언덕으로 이어지는 폭, hc: 다진 높이(없으면 그 자리의 높이) */
function warpZone(zn) { if (HILLS) { if (zn.hc === undefined) zn.hc = hillsY(zn.x, zn.z); WZ.push(zn); } return zn; }
const WK = { a1: 13, k1: 52, p1: 0.5, a2: 4, k2: 27, p2: 2.1, h1: 2.6, hk1: 38, hp1: 0.4, h2: 1.0, hk2: 17, hp2: 2.0, mound: 1.7, ramp: 70 };
const sstep = (a, b, x) => { const t = clamp((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
function warpFade(x) { let f = 1; for (let i = 0; i < BRIDGES.length; i++) { const b = BRIDGES[i], r = b.width / 2 + 6; f *= sstep(r, r + WK.ramp, Math.abs(x - b.x)); } return f; }
function bendZ(x, z) {
  if (!WARP || WORLD || inYard(z)) return 0;
  return (WK.a1 * Math.sin(x / WK.k1 + WK.p1) + WK.a2 * Math.sin(x / WK.k2 + WK.p2)) * warpFade(x) * sstep(-70, -14, z);
}
function bendS(x, z) { return WARP && !WORLD ? bendZ(x + 0.5, z) - bendZ(x - 0.5, z) : 0; }                // 굽이의 기울기 (dz/dx)
function hanY(x, z, k) {
  const base = WK.h1 * (0.5 + 0.5 * Math.sin(x / WK.hk1 + WK.hp1)) + WK.h2 * (0.5 + 0.5 * Math.sin(x / WK.hk2 + WK.hp2));
  const lawn = sstep(3.5, 7.5, z) * (1 - sstep(17, 21.5, z)), m = 0.5 + 0.5 * Math.sin(x / 14 + 2 * Math.sin(z / 9));   // 잔디밭의 낮은 언덕
  return (base + WK.mound * m * m * lawn * k) * sstep(-12, -9, z) * warpFade(x);
}
/* 한강 카페 터: 건물과 앞마당 자리는 평평하게 다진다 (가장자리 e1 미터에 걸쳐 둘레 잔디밭으로 이어진다) */
const HAN_PAD = !WORLD && cafe.on ? { x: HAN_CAFE.x, z: HAN_CAFE.z - 1.2, hx: 5.4, hz: 4.7, e1: 3.2, hc: hanY(HAN_CAFE.x, HAN_CAFE.z - 1.2, 0.55) } : null;
function groundY(x, z) {
  if (!WARP || inYard(z)) return 0;
  if (WORLD) return hillsY(x, z);
  const y = hanY(x, z, 1);
  if (!HAN_PAD) return y;
  const k = 1 - sstep(0, HAN_PAD.e1, Math.hypot(Math.max(Math.abs(x - HAN_PAD.x) - HAN_PAD.hx, 0), Math.max(Math.abs(z - HAN_PAD.z) - HAN_PAD.hz, 0)));
  return y + (HAN_PAD.hc - y) * k;
}
/* 곧은 좌표의 방향 h 가 화면에서 보이는 방향 */
function warpYaw(h, x, z) {
  const sl = bendS(x, z);
  return sl ? Math.atan2(Math.sin(h), Math.cos(h) + sl * Math.sin(h)) : h;
}
/* 점 p 가 화면에서 (ty, tz) 만큼만 밀리도록, 셰이더가 그 자리에서 더할 값과의 차이를 미리 넣는다 (손에 든 줄, 입에 문 공처럼 몸에 붙은 것) */
function warpPin(p, ty, tz) { p.y += ty - groundY(p.x, p.z); p.z += tz - bendZ(p.x, p.z); }
const _wr = new THREE.Vector3();
/* 셰이더가 이 캐릭터를 옮기는 기준점: 스킨 메시의 원점 (없으면 발 위치) */
function warpRef(ch) {
  if (ch.model && (!ch.warpMesh || !ch.warpMesh.parent || !ch.model.parent)) { ch.warpMesh = null; ch.model.traverse((o) => { if (!ch.warpMesh && o.isSkinnedMesh) ch.warpMesh = o; }); }
  return ch.model && ch.warpMesh ? ch.warpMesh.getWorldPosition(_wr) : _wr.copy(ch.pos);
}
const vertMode = (mesh) => {                              // 꼭짓점마다 옮기는 물체로 표시
  (Array.isArray(mesh.material) ? mesh.material : [mesh.material]).forEach((m) => { m.defines = Object.assign({}, m.defines, { WARP_VERT: '' }); m.needsUpdate = true; });
  return mesh;
};
/* 셰이더에 굽이와 높낮이를 심는다. 첫 화면을 그리기 전에 한 번만 부른다 (한강: 바로, 직접 만든 배경: 다질 자리를 다 정한 뒤) */
function warpInstall() {
  const f = (n) => { const t = String(+(+n).toFixed(5)); return /[.e]/.test(t) ? t : t + '.0'; };
  let body;
  if (WORLD) {
    body = `\tfloat h = ${f(HK.a1)} * ( 0.5 + 0.5 * sin( p.x / 21.0 + 0.6 + 0.8 * sin( p.z / 27.0 ) ) ) + ${f(HK.a2)} * ( 0.5 + 0.5 * sin( p.z / 15.0 - 0.4 + 0.7 * sin( p.x / 33.0 ) ) );\n`
      + `\tvec2 hd = p.xz - vec2( ${f(HK.hx)}, ${f(HK.hz)} ); h += ${f(HK.a3)} * exp( - dot( hd, hd ) / ${f(HK.hr * HK.hr)} );\n`;
    WZ.forEach((zn) => {
      const d = zn.hx !== undefined ? `length( max( abs( p.xz - vec2( ${f(zn.x)}, ${f(zn.z)} ) ) - vec2( ${f(zn.hx)}, ${f(zn.hz)} ), 0.0 ) )` : `max( distance( p.xz, vec2( ${f(zn.x)}, ${f(zn.z)} ) ) - ${f(zn.r)}, 0.0 )`;
      body += `\th = mix( h, ${f(zn.hc)}, 1.0 - smoothstep( ${f(zn.e0)}, ${f(zn.e1)}, ${d} ) );\n`;
    });
    if (WORLD.seaDir) {                                       // hillsY 의 바다 쪽 계산과 같은 식
      const sd = f(WORLD.seaDir);
      body += WORLD.curve
        ? `\tfloat pz = ${sd} * ( 7.5 * sin( p.x / 26.0 ) + 4.5 * sin( p.x / 11.5 + 1.3 ) + 3.0 * sin( p.x / 61.0 + 0.6 ) );\n`
          + `\tfloat vg = pz + 3.6 + 0.9 * sin( p.x / 7.3 ) + 0.5 * sin( p.x / 3.1 + 1.0 );\n`
          + `\tfloat sh = max( pz + 6.0, pz * 0.55 + ${f(WORLD.shore)} + 5.0 * sin( p.x / 37.0 + 2.0 ) + 2.5 * sin( p.x / 13.7 ) ) - 4.0;\n`
        : `\tfloat vg = 2.4; float sh = ${f(WORLD.shore)} - 4.0;\n`;
      body += `\th *= clamp( ( sh - p.z * ${sd} ) / max( 1.0, sh - vg ), 0.0, 1.0 );\n`;
    }
    body = '\tif ( abs( p.z - ( ' + f(CAFE_Z) + ' ) ) < ' + f(CAFE_R) + ' ) return vec3( 0.0 );\n' + body + '\treturn vec3( 0.0, h, 0.0 );';
  } else {
    const fade = BRIDGES.map((b) => 'f *= smoothstep(' + f(b.width / 2 + 6) + ', ' + f(b.width / 2 + 6 + WK.ramp) + ', abs(p.x - (' + f(b.x) + ')));').join(' ');
    const pad = HAN_PAD ? `\n\ty = mix( y, ${f(HAN_PAD.hc)}, 1.0 - smoothstep( 0.0, ${f(HAN_PAD.e1)}, length( max( abs( p.xz - vec2( ${f(HAN_PAD.x)}, ${f(HAN_PAD.z)} ) ) - vec2( ${f(HAN_PAD.hx)}, ${f(HAN_PAD.hz)} ), 0.0 ) ) ) );` : '';
    body = `\tif ( abs( p.z - ( ${f(CAFE_Z)} ) ) < ${f(CAFE_R)} ) return vec3( 0.0 );
\tfloat f = 1.0; ${fade}
	float dz = ( ${f(WK.a1)} * sin( p.x / ${f(WK.k1)} + ${f(WK.p1)} ) + ${f(WK.a2)} * sin( p.x / ${f(WK.k2)} + ${f(WK.p2)} ) ) * f * smoothstep( -70.0, -14.0, p.z );
	float base = ${f(WK.h1)} * ( 0.5 + 0.5 * sin( p.x / ${f(WK.hk1)} + ${f(WK.hp1)} ) ) + ${f(WK.h2)} * ( 0.5 + 0.5 * sin( p.x / ${f(WK.hk2)} + ${f(WK.hp2)} ) );
	float lawn = smoothstep( 3.5, 7.5, p.z ) * ( 1.0 - smoothstep( 17.0, 21.5, p.z ) );
	float m = 0.5 + 0.5 * sin( p.x / 14.0 + 2.0 * sin( p.z / 9.0 ) );
	float y = ( base + ${f(WK.mound)} * m * m * lawn ) * smoothstep( -12.0, -9.0, p.z ) * f;${pad}
	return vec3( 0.0, y, dz );`;
  }
  THREE.ShaderChunk.common += `
vec3 dwWarp( vec3 p ) {
${body}
}
`;
  THREE.ShaderChunk.project_vertex = `
vec4 mvPosition = vec4( transformed, 1.0 );
#ifdef USE_BATCHING
	mvPosition = batchingMatrix * mvPosition;
#endif
#ifdef USE_INSTANCING
	mvPosition = instanceMatrix * mvPosition;
#endif
mvPosition = modelMatrix * mvPosition;
#if defined( DW_NOWARP )
	vec3 dwOff = vec3( 0.0 );                 // 따로 그리는 작은 화면(동물병원 의사 선생님)은 옮기지 않는다
#elif defined( WARP_VERT )
	vec3 dwOff = dwWarp( mvPosition.xyz );
#else
	#ifdef USE_INSTANCING
		vec3 dwOff = dwWarp( ( modelMatrix * vec4( instanceMatrix[ 3 ].xyz, 1.0 ) ).xyz );
	#else
		vec3 dwOff = dwWarp( modelMatrix[ 3 ].xyz );
	#endif
#endif
mvPosition.xyz += dwOff;
mvPosition = viewMatrix * mvPosition;
gl_Position = projectionMatrix * mvPosition;
`;
  THREE.ShaderChunk.worldpos_vertex = THREE.ShaderChunk.worldpos_vertex.replace('worldPosition = modelMatrix * worldPosition;', 'worldPosition = modelMatrix * worldPosition;\n\tworldPosition.xyz += dwOff;');
  // 물체가 옮겨진 자리와 곧은 좌표의 자리가 달라 화면 가장자리에서 사라지지 않도록, 화면 밖 걸러내기를 끈다 (나중에 읽어 온 모델 포함)
  setInterval(() => scene.traverse((o) => { if (o.isMesh && o.frustumCulled) o.frustumCulled = false; }), 1500);
}
if (WARP && !WORLD) warpInstall();

/* ------------------------------------------------------------------ */
/* 벤치: 나무 널 의자와 '앉아 쉴 수 있다' 표시                           */
/* ------------------------------------------------------------------ */
let _benchGeo = null, _benchMats = null, _restTex = null;
function benchBuild() {
  if (_benchGeo) return;
  const W = 1.8, wood = [], dark = [], grey = [];
  for (let i = 0; i < 5; i++) wood.push(new THREE.BoxGeometry(W, 0.06, 0.105).translate(0, 0.45, -0.26 + i * 0.13));       // 앉는 널 다섯 장
  for (let i = 0; i < 3; i++) {                                                                                            // 등받이 널 세 장 (조금 뒤로 눕힌다)
    const g = new THREE.BoxGeometry(W, 0.155, 0.055); g.rotateX(-0.14); g.translate(0, 0.73 + i * 0.21, -0.32 - i * 0.03);
    wood.push(g);
  }
  [-1, 1].forEach((sx) => {
    dark.push(new THREE.BoxGeometry(0.09, 0.075, 0.58).translate(sx * 0.87, 0.73, -0.02));                                 // 짙은 팔걸이
    dark.push(new THREE.BoxGeometry(0.09, 0.075, 0.12).rotateX(0.5).translate(sx * 0.87, 0.75, -0.33));
    grey.push(new THREE.BoxGeometry(0.105, 0.46, 0.105).translate(sx * 0.78, 0.23, 0.19));                                 // 다리
    grey.push(new THREE.BoxGeometry(0.105, 0.46, 0.105).translate(sx * 0.78, 0.23, -0.21));
    const post = new THREE.BoxGeometry(0.08, 0.78, 0.08); post.rotateX(-0.14); post.translate(sx * 0.78, 0.82, -0.29);     // 등받이 기둥
    grey.push(post);
    grey.push(new THREE.BoxGeometry(0.07, 0.3, 0.07).translate(sx * 0.87, 0.59, 0.22));                                    // 팔걸이 앞 기둥
    grey.push(new THREE.BoxGeometry(0.06, 0.06, 0.5).translate(sx * 0.78, 0.41, -0.02));                                   // 널을 받치는 가로대
  });
  _benchGeo = mergeGeometries([mergeGeometries(wood), mergeGeometries(dark), mergeGeometries(grey)], true);
  _benchMats = [mat(0xdda260), mat(0x30221a, { roughness: 0.55 }), mat(0xcac7c1, { roughness: 0.6 })];
}
/* 물체 위에 뜨는 작은 표시 (벤치: 앉아 쉬기, 간식: 간식) */
const _badgeTex = {};
function badgeSprite(kind) {
  if (!_badgeTex[kind]) {
    const c = document.createElement('canvas'); c.width = 176; c.height = 136;
    const g = c.getContext('2d'), INK = '#1b4a2a';
    g.lineWidth = 5; g.lineJoin = 'round'; g.lineCap = 'round'; g.strokeStyle = INK; g.fillStyle = '#fff8e6';
    g.beginPath();
    if (g.roundRect) g.roundRect(4, 4, 168, 94, 24); else g.rect(4, 4, 168, 94);
    g.moveTo(78, 96); g.lineTo(88, 116); g.lineTo(98, 96);
    g.fill(); g.stroke();
    g.fillStyle = '#fff8e6'; g.fillRect(80, 92, 16, 7);                                   // 꼬리와 풍선 사이의 선을 지운다
    g.strokeStyle = INK; g.fillStyle = INK;
    if (kind === 'shop') {                                                                // 가게 그림 (차양이 있는 집)
      g.beginPath(); g.moveTo(26, 62); g.lineTo(26, 40); g.lineTo(52, 24); g.lineTo(78, 40); g.lineTo(78, 62); g.closePath(); g.stroke();
      g.lineWidth = 4;
      g.beginPath(); g.moveTo(22, 46); g.lineTo(82, 46); g.stroke();
      g.beginPath(); g.rect(44, 48, 16, 14); g.stroke();
    } else if (kind === 'treat') {                                                        // 뼈다귀 그림
      g.save(); g.translate(48, 51); g.rotate(-0.35);
      g.beginPath();
      if (g.roundRect) g.roundRect(-17, -7, 34, 14, 7); else g.rect(-17, -7, 34, 14);
      g.fill();
      [[-17, -9], [-17, 9], [17, -9], [17, 9]].forEach((xy) => { g.beginPath(); g.arc(xy[0], xy[1], 9.5, 0, 6.3); g.fill(); });
      g.restore();
    } else {                                                                              // 앉은 사람 그림
      g.beginPath(); g.arc(40, 30, 9, 0, 6.3); g.fill();
      g.lineWidth = 8;
      g.beginPath(); g.moveTo(40, 42); g.lineTo(42, 61); g.lineTo(64, 62); g.stroke();    // 몸통과 허벅지
      g.lineWidth = 7;
      g.beginPath(); g.moveTo(64, 62); g.lineTo(65, 78); g.stroke();                      // 정강이
      g.lineWidth = 5;
      g.beginPath(); g.moveTo(26, 78); g.lineTo(70, 78); g.stroke();                      // 의자 선
      g.beginPath(); g.moveTo(30, 78); g.lineTo(30, 62); g.stroke();
    }
    g.font = '700 34px Pretendard, Outfit, -apple-system, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle';
    g.fillText(kind === 'treat' ? '간식' : kind === 'shop' ? '상점' : '쉬기', 124, 52);
    _badgeTex[kind] = new THREE.CanvasTexture(c); _badgeTex[kind].colorSpace = THREE.SRGBColorSpace;
  }
  const k = kind === 'treat' ? 0.0034 : kind === 'shop' ? 0.0052 : 0.0042;
  const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: _badgeTex[kind], transparent: true, depthWrite: false, fog: false, opacity: 0.95 }));
  sp.scale.set(176 * k, 136 * k, 1); sp.center.set(0.5, 0); sp.renderOrder = 29; sp.visible = false;
  return sp;
}
/* 작은 물체의 가장자리 선: 뒤집은 겉면을 조금 부풀려 뒤에 겹쳐 그린다 (뼈대가 없는 물체용) */
function edgeOutline(root, grow, color) {
  const list = [], v = new THREE.Vector3();
  root.traverse((o) => { if (o.isMesh && !o.userData.outline) list.push(o); });
  list.forEach((o) => {
    o.geometry.computeBoundingBox(); o.geometry.boundingBox.getSize(v);
    const line = new THREE.Mesh(o.geometry, new THREE.MeshBasicMaterial({ color: color === undefined ? 0x4a372c : color, side: THREE.BackSide, fog: true }));
    line.scale.set(1 + 2 * grow / Math.max(0.02, v.x), 1 + 2 * grow / Math.max(0.02, v.y), 1 + 2 * grow / Math.max(0.02, v.z));
    line.userData.outline = true; line.castShadow = false; line.receiveShadow = false;
    o.add(line);
  });
}
/* 벤치 하나를 놓는다. 표시는 땅의 높낮이와 굽이를 미리 더해 둔다 (스프라이트는 셰이더가 옮겨 주지 않는다) */
function placeBench(x, z, yaw, heading) {
  benchBuild();
  const g = new THREE.Mesh(_benchGeo, _benchMats);
  g.castShadow = true; g.receiveShadow = true;
  g.position.set(x, 0, z); g.rotation.y = yaw; scene.add(g);
  const sign = badgeSprite('rest');
  sign.position.set(x, 1.35 + groundY(x, z), z + bendZ(x, z));
  scene.add(sign);
  const b = { x: x, z: z, heading: heading, sign: sign, signY: sign.position.y };
  benches.push(b); colliders.push({ x: x, z: z, r: 0.95 });
  return b;
}

/* x 를 따라 굽은 띠 (z = f0(x) ~ f1(x)). uv: u 는 x 방향 0~1, v 는 f0 쪽이 1 */
function ribbonGeo(x0, x1, n, f0, f1, y) {
  const pos = [], uv = [], nor = [], idx = [], up = f1((x0 + x1) / 2) > f0((x0 + x1) / 2);
  for (let i = 0; i <= n; i++) {
    const x = x0 + (x1 - x0) * i / n;
    pos.push(x, y, f0(x), x, y, f1(x)); uv.push(i / n, 1, i / n, 0); nor.push(0, 1, 0, 0, 1, 0);
    if (i < n) { const k = i * 2; if (up) idx.push(k, k + 1, k + 2, k + 1, k + 3, k + 2); else idx.push(k, k + 2, k + 1, k + 1, k + 2, k + 3); }
  }
  const g = new THREE.BufferGeometry();
  g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2));
  g.setAttribute('normal', new THREE.Float32BufferAttribute(nor, 3)); g.setIndex(idx);
  return g;
}

const colliders = [];   // {x, z, r, tag}
/* 카페·상점 문 앞처럼 비워 두어야 하는 자리 (울타리·화단이 길을 막지 않게) */
const openZones = [];   // {x, z, r}
const openSpot = (x, z, pad) => openZones.some((o) => Math.hypot(x - o.x, z - o.z) < o.r + (pad || 0));
const interests = [];   // 강아지가 냄새 맡는 지점 {x, z, r}
const flowerSpots = []; // 잔디밭 꽃무더기 후보 {x, z} (세상을 다 지은 뒤 plantFlowers 가 겹친 것을 빼고 심는다)
const benches = [];     // {x, z, heading}
const lamps = [];       // 가로등 위치 {x, z}
const lampLights = [];  // 보호자 근처 가로등에만 붙는 조명 묶음
const lampBulbMat = new THREE.MeshStandardMaterial({ color: 0xfff3c4, emissive: 0xffd676, emissiveIntensity: 0.2 });
const windowMats = [];  // 밤에 창문이 밝아지는 건물 재질
const clouds = [];
const traffic = [];     // 올림픽대로 차량
let trafficMesh = null;
let cloudMatRef = null;

function flat(geo, color, y, opt) {
  const m = new THREE.Mesh(geo, mat(color, opt));
  m.rotation.x = -Math.PI / 2;
  m.position.y = y;
  m.receiveShadow = true;
  scene.add(m);
  return m;
}
function block(w, h, d, material, x, y, z, parent) {
  const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d), material);
  m.position.set(x, y, z);
  (parent || scene).add(m);
  return m;
}
function nearBridge(x, pad) {
  return BRIDGES.some((b) => Math.abs(x - b.x) < b.width / 2 + pad);
}
/* 창문이 그려진 건물 재질 (캔버스 텍스처) */
function buildingMat(wall, glass, cols, rows) {
  const cv = document.createElement('canvas');
  cv.width = 128; cv.height = 256;
  const g = cv.getContext('2d');
  g.fillStyle = wall; g.fillRect(0, 0, 128, 256);
  const cw = 128 / cols, rh = 256 / rows;
  for (let r = 0; r < rows; r++) {
    for (let c = 0; c < cols; c++) {
      g.fillStyle = glass;
      g.globalAlpha = 0.55 + rand() * 0.45;
      g.fillRect(c * cw + cw * 0.16, r * rh + rh * 0.24, cw * 0.68, rh * 0.5);
    }
  }
  g.globalAlpha = 1;
  const tex = new THREE.CanvasTexture(cv);
  tex.colorSpace = THREE.SRGBColorSpace;
  const m = new THREE.MeshStandardMaterial({ map: tex, emissiveMap: tex, emissive: 0xffd9a0, emissiveIntensity: 0, roughness: 0.85 });
  windowMats.push(m);
  return m;
}
/* 글자가 적힌 안내판 재질 */
function signMat(text) {
  const cv = document.createElement('canvas');
  cv.width = 512; cv.height = 160;
  const g = cv.getContext('2d');
  g.fillStyle = '#141413'; g.fillRect(0, 0, 512, 160);
  g.fillStyle = '#f37338'; g.beginPath(); g.arc(56, 80, 12, 0, TAU); g.fill();
  g.fillStyle = '#f3f0ee';
  g.font = '500 76px Pretendard, Outfit, -apple-system, sans-serif';
  g.textBaseline = 'middle';
  g.fillText(text, 92, 86);
  const tex = new THREE.CanvasTexture(cv);
  tex.colorSpace = THREE.SRGBColorSpace;
  return new THREE.MeshStandardMaterial({ map: tex, roughness: 0.7 });
}

/* ------------------------------------------------------------------ */
/* 광고판: 관리자가 배경마다 세울 개수를 정하고, 칸마다 사진과 링크를 넣는다 */
/* ------------------------------------------------------------------ */
const ADS = (Array.isArray(CFG.ads) ? CFG.ads : []).slice(0, 8);
const billboards = [];                              // {hit, url, x, z, h} hit: 누를 자리(스프라이트)
const AD = { w: 4.6, h: 2.3, base: 3.0, win: 0 };   // 판 크기, 판 아래 높이, 밤 밝기
const AD_FONT = 'Pretendard, Outfit, -apple-system, sans-serif';
/* 사진이 없는 광고판: '광고문의' */
function adEmptyTex(note) {
  const c = document.createElement('canvas'); c.width = 1024; c.height = 512;
  const g = c.getContext('2d');
  const grad = g.createLinearGradient(0, 0, 0, 512);
  grad.addColorStop(0, '#fbfaf7'); grad.addColorStop(1, '#e8e3da');
  g.fillStyle = grad; g.fillRect(0, 0, 1024, 512);
  g.strokeStyle = '#cfc8bb'; g.lineWidth = 9; g.strokeRect(30, 30, 964, 452);
  g.textAlign = 'center'; g.textBaseline = 'middle';
  g.fillStyle = '#141413'; g.font = '700 152px ' + AD_FONT;
  g.fillText('광고문의', 512, note ? 214 : 256);
  if (note) { g.fillStyle = '#4a4844'; g.font = '600 70px ' + AD_FONT; g.fillText(note, 512, 348); }
  const t = new THREE.CanvasTexture(c);
  t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = MAX_ANISO;
  return t;
}
/* 광고판 앞면 재질. 사진은 판에 꽉 차게 넣고 (넘치는 쪽은 잘라낸다) 밤에는 불이 들어온다 */
function adFaceMat(ad) {
  const m = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.62 });
  const put = (tex) => { m.map = tex; m.emissiveMap = tex; m.emissive.setHex(0xffffff); m.emissiveIntensity = AD.win; m.needsUpdate = true; };
  if (ad.img) {
    new THREE.TextureLoader().load(ad.img, (t) => {
      t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = MAX_ANISO;
      const iw = (t.image && t.image.width) || 2, ih = (t.image && t.image.height) || 1;
      const want = AD.w / AD.h, got = iw / ih, k = want > got ? got / want : want / got;
      if (got > want) { t.repeat.set(k, 1); t.offset.set((1 - k) / 2, 0); } else { t.repeat.set(1, k); t.offset.set(0, (1 - k) / 2); }
      put(t);
    }, undefined, () => put(adEmptyTex(ad.note)));
  } else put(adEmptyTex(ad.note));
  windowMats.push(m);
  return m;
}
/* 광고판 하나를 세운다. heading 은 판이 바라보는 방향 (보통 길 쪽) */
function placeBillboard(ad, x, z, heading) {
  const yaw = warpYaw(heading, x, z), cy = AD.base + AD.h / 2;
  const g = new THREE.Group();
  g.position.set(x, 0, z); g.rotation.y = yaw; scene.add(g);
  const steel = mat(0xb6babd, { roughness: 0.5, metalness: 0.18 }), dark = mat(0x3f464a, { roughness: 0.65 }), frame = mat(0xf2efe8, { roughness: 0.7 });
  const foot = new THREE.Mesh(new THREE.CylinderGeometry(0.42, 0.54, 0.3, 12), dark);        // 기둥은 판 뒤에 선다
  foot.position.set(0, 0.14, -0.3); foot.receiveShadow = true; g.add(foot);
  const pole = new THREE.Mesh(new THREE.CylinderGeometry(0.16, 0.21, cy + 0.2, 12), steel);
  pole.position.set(0, (cy + 0.2) / 2, -0.3); pole.castShadow = true; g.add(pole);
  block(0.3, 0.3, 0.44, steel, 0, cy, -0.16, g);                                             // 기둥과 판을 잇는 받침
  const panel = new THREE.Mesh(new THREE.BoxGeometry(AD.w, AD.h, 0.16), [dark, dark, dark, dark, adFaceMat(ad), dark]);
  panel.position.y = cy; panel.castShadow = true; g.add(panel);
  block(AD.w + 0.24, 0.14, 0.26, frame, 0, cy + AD.h / 2 + 0.05, 0, g).castShadow = true;        // 흰 테두리
  block(AD.w + 0.24, 0.14, 0.26, frame, 0, cy - AD.h / 2 - 0.05, 0, g).castShadow = true;
  [-1, 1].forEach((sx) => { block(0.14, AD.h + 0.32, 0.26, frame, sx * (AD.w / 2 + 0.05), cy, 0, g).castShadow = true; });
  block(AD.w * 0.92, 0.07, 0.46, dark, 0, AD.base - 0.3, 0.22, g);                               // 아래 발판
  [-1, 0, 1].forEach((i) => {                                                                     // 판을 비추는 조명
    const lamp = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.13, 0.22, 8), lampBulbMat);
    lamp.rotation.x = -0.95; lamp.position.set(i * AD.w * 0.31, AD.base - 0.17, 0.4); g.add(lamp);
  });
  colliders.push({ x: x, z: z, r: 0.65 });
  // 누를 자리: 셰이더가 화면에서 옮긴 자리에 맞춰 둔다 (레이캐스트는 굽이와 높낮이를 모른다)
  const hit = new THREE.Sprite(new THREE.SpriteMaterial({ transparent: true, opacity: 0, depthWrite: false, depthTest: false, fog: false }));
  hit.scale.set(AD.w, AD.h, 1); hit.position.set(x, cy + groundY(x, z), z + bendZ(x, z));
  hit.renderOrder = -1; scene.add(hit);
  billboards.push({ hit: hit, url: ad.url || '', x: x, z: z, nx: Math.sin(heading), nz: Math.cos(heading) });
}

/* 다리: GLB 가 없을 때 쓰는 기본 다리 */
function buildBridge(b) {
  const g = new THREE.Group();
  g.position.x = b.x;
  const L = BRIDGE_Z1 - BRIDGE_Z0, zc = (BRIDGE_Z0 + BRIDGE_Z1) / 2, w = b.width;
  const concrete = mat(0xb9b7b0), dark = mat(0x3d4246, { roughness: 0.8 });
  const steel = b.type === 'truss' ? mat(0xd9542b, { roughness: 0.6 }) : mat(b.type === 'girder' ? 0x6f8796 : 0xa9a7a0, { roughness: 0.7 });
  // 상판, 난간
  block(w, 0.9, L, dark, 0, DECK_Y, zc, g);
  block(w + 0.6, 0.5, L, concrete, 0, DECK_Y - 0.65, zc, g);
  [-1, 1].forEach((s) => block(0.25, 1.1, L, concrete, s * (w / 2 + 0.1), DECK_Y + 0.9, zc, g));
  // 가로등
  const postN = Math.floor(L / 30);
  const posts = new THREE.InstancedMesh(new THREE.BoxGeometry(0.22, 8, 0.22), mat(0x4a5054), postN * 2);
  const bulbs = new THREE.InstancedMesh(new THREE.SphereGeometry(0.42, 8, 6), lampBulbMat, postN * 2);
  const m4 = new THREE.Matrix4();
  for (let i = 0; i < postN; i++) {
    [-1, 1].forEach((s, k) => {
      const z = BRIDGE_Z0 + 15 + i * 30, x = s * (w / 2 - 0.4);
      posts.setMatrixAt(i * 2 + k, m4.makeTranslation(x, DECK_Y + 4.4, z));
      bulbs.setMatrixAt(i * 2 + k, m4.makeTranslation(x - s * 0.9, DECK_Y + 8.3, z));
    });
  }
  posts.frustumCulled = false; bulbs.frustumCulled = false;
  g.add(posts, bulbs);
  // 교각 (산책로와 자전거도로 위는 비운다)
  const piers = [];
  for (let z = BRIDGE_Z0 + b.span / 2; z < BRIDGE_Z1; z += b.span) {
    let pz = z;
    if (pz > -9 && pz < 4.5) pz = pz < -2 ? -11.5 : 8;
    piers.push(pz);
  }
  const h = DECK_Y + 3;
  piers.forEach((pz) => {
    if (b.type === 'truss') {
      const p = new THREE.Mesh(new THREE.CylinderGeometry(3, 3.4, h, 18), concrete);
      p.scale.x = w * 0.5 / 3; p.position.set(0, h / 2 - 4, pz); g.add(p);
    } else if (b.type === 'girder') {
      [-1, 1].forEach((s) => {
        const p = new THREE.Mesh(new THREE.CylinderGeometry(1.3, 1.3, h, 12), concrete);
        p.position.set(s * w * 0.28, h / 2 - 4, pz); g.add(p);
      });
      block(w * 0.86, 1.6, 2.8, concrete, 0, DECK_Y - 1.9, pz, g);
    } else {
      block(w * 0.84, h, 2.2, concrete, 0, h / 2 - 4, pz, g);
    }
    if (pz > COURSE.zMin - 3 && pz < COURSE.zMax + 3) {
      const n = b.type === 'wide' ? 7 : b.type === 'truss' ? 3 : 2;
      for (let k = 0; k < n; k++) {
        const ox = n === 2 ? (k ? 1 : -1) * w * 0.28 : (k / (n - 1) - 0.5) * w * (b.type === 'wide' ? 0.8 : 0.6);
        colliders.push({ x: b.x + ox, z: pz, r: b.type === 'wide' ? 2.3 : b.type === 'truss' ? 3.2 : 1.6, tag: b.key });
      }
    }
  });
  // 상판 아래 구조
  if (b.type === 'truss') {
    const beams = [];
    const depth = (u) => 3.2 + 6.5 * Math.pow(Math.abs(u - 0.5) * 2, 2);
    const sorted = piers.slice().sort((p, q) => p - q);
    for (let i = 0; i < sorted.length - 1; i++) {
      const z0 = sorted[i], z1 = sorted[i + 1], N = 10;
      [-1, 1].forEach((s) => {
        const x = s * (w / 2 - 0.6);
        for (let k = 0; k < N; k++) {
          const u0 = k / N, u1 = (k + 1) / N;
          const za = z0 + (z1 - z0) * u0, zb = z0 + (z1 - z0) * u1;
          const ya = DECK_Y - 1 - depth(u0), yb = DECK_Y - 1 - depth(u1), yt = DECK_Y - 1;
          beams.push([x, ya, za, x, yb, zb, 0.55]);                 // 하현재
          beams.push([x, ya, za, x, yt, za, 0.35]);                 // 수직재
          if (k % 2) beams.push([x, yt, za, x, yb, zb, 0.35]); else beams.push([x, ya, za, x, yt, zb, 0.35]);   // 사재
        }
      });
      for (let k = 0; k <= 10; k += 2) {                            // 가로 보
        const u = k / 10, z = z0 + (z1 - z0) * u, y = DECK_Y - 1 - depth(u);
        beams.push([-(w / 2 - 0.6), y, z, w / 2 - 0.6, y, z, 0.3]);
      }
    }
    const im = new THREE.InstancedMesh(new THREE.BoxGeometry(1, 1, 1), steel, beams.length);
    const a = new THREE.Vector3(), c = new THREE.Vector3(), q = new THREE.Quaternion(), sc = new THREE.Vector3(), zAxis = new THREE.Vector3(0, 0, 1);
    beams.forEach((bm, i) => {
      a.set(bm[0], bm[1], bm[2]); c.set(bm[3], bm[4], bm[5]);
      const len = a.distanceTo(c);
      q.setFromUnitVectors(zAxis, c.clone().sub(a).normalize());
      sc.set(bm[6], bm[6], len);
      im.setMatrixAt(i, m4.compose(a.add(c).multiplyScalar(0.5), q, sc));
    });
    im.frustumCulled = false; im.castShadow = true;
    g.add(im);
  } else {
    const n = b.type === 'wide' ? 6 : 4;
    for (let k = 0; k < n; k++) block(1.2, 2, L, steel, (k / (n - 1) - 0.5) * w * 0.8, DECK_Y - 1.9, zc, g);
  }
  g.traverse((o) => { if (o.isMesh && !o.isInstancedMesh) { o.castShadow = true; o.receiveShadow = true; } });
  scene.add(g);
  b.group = g;
}

/* Tripo 등으로 만든 다리 구간 GLB 를 이어 붙여 강을 건너게 한다 */
function loadSceneModel(url, done) {
  gltfLoader().load(url, (gltf) => {
    const m = gltf.scene;
    m.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.receiveShadow = true; o.frustumCulled = false; } });
    done(m);
  }, undefined, () => { /* 못 읽으면 기본 모양 유지 */ });
}
function fitModel(m, opt) {
  // 긴 쪽을 z 축으로 돌리고, 원하는 폭/길이/높이에 맞춰 크기를 정한 뒤 바닥을 y=0 에 놓는다
  const wrap = new THREE.Group();
  wrap.add(m);
  let box = new THREE.Box3().setFromObject(m), size = box.getSize(new THREE.Vector3());
  if (opt.longAxis === 'z' && size.x > size.z) { m.rotation.y = Math.PI / 2; }
  if (opt.longAxis === 'x' && size.z > size.x) { m.rotation.y = Math.PI / 2; }
  m.updateMatrixWorld(true);
  box = new THREE.Box3().setFromObject(m); size = box.getSize(new THREE.Vector3());
  let s = 1;
  if (opt.width) s = opt.width / (opt.longAxis === 'z' ? size.x : size.z);
  else if (opt.length) s = opt.length / Math.max(size.x, size.z);
  else if (opt.height) s = opt.height / size.y;
  m.scale.multiplyScalar(s);
  m.updateMatrixWorld(true);
  box = new THREE.Box3().setFromObject(m); size = box.getSize(new THREE.Vector3());
  const c = box.getCenter(new THREE.Vector3());
  m.position.x -= c.x; m.position.z -= c.z; m.position.y -= box.min.y;
  wrap.userData.size = size;
  return wrap;
}
function useBridgeModel(b, model, modelWidth) {
  // modelWidth: 다른 다리의 모델을 빌려 쓸 때 그 모델의 원래 폭 (폭만 줄여서 쓴다)
  const unit = fitModel(model, { longAxis: 'z', width: (modelWidth || b.width) * 1.1 });
  const size = unit.userData.size;
  const g = new THREE.Group();
  g.position.x = b.x;
  if (modelWidth) g.scale.x = b.width / modelWidth;
  const sink = Math.max(0, size.y * 0.12);                 // 교각 밑동을 물과 땅에 살짝 묻는다
  const n = Math.ceil((BRIDGE_Z1 - BRIDGE_Z0) / size.z);
  for (let i = 0; i < n; i++) {
    const piece = i === 0 ? unit : unit.clone();
    piece.position.set(0, -sink, BRIDGE_Z0 + size.z * (i + 0.5));
    g.add(piece);
  }
  if (b.group) scene.remove(b.group);
  for (let i = colliders.length - 1; i >= 0; i--) if (colliders[i].tag === b.key) colliders.splice(i, 1);
  scene.add(g);
  b.group = g;
}

function buildWorld() {
  // 애견카페·동물병원은 길가에 3D 건물을 두지 않는다. 화면 위 [애견카페] [동물병원] 단추로 들어가고, 나오면 들어간 그 자리에 선다
  const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new THREE.Vector3(), p = new THREE.Vector3();
  const col = new THREE.Color();
  const yAxis = new THREE.Vector3(0, 1, 0);
  const LEN = 760;   // 산책로가 깔리는 길이 (코스보다 조금 길게)

  // 땅, 강
  // 길게 누운 덩어리와 띠: x 방향으로 잘게 나눠 두면 셰이더가 강변의 굽이와 높낮이를 따라 휘어 준다
  const longBlock = (w, h, d, material, x, y, z, dseg) => {
    const m = new THREE.Mesh(new THREE.BoxGeometry(w, h, d, Math.ceil(w / (w > 1000 ? 4 : 2)), 1, dseg || 1), material);
    m.position.set(x, y, z); m.frustumCulled = false; scene.add(m); return vertMode(m);
  };
  const longPlane = (w, d, material, y, z) => {
    const m = new THREE.Mesh(new THREE.PlaneGeometry(w, d, Math.ceil(w / 2), 1), material);
    m.rotation.x = -Math.PI / 2; m.position.set(0, y, z); m.receiveShadow = true; m.frustumCulled = false; scene.add(m); return vertMode(m);
  };
  // 땅: 강변 가까이는 촘촘하게(굽이와 오르내림, 잔디 언덕이 드러나게), 멀리는 성기게 나눈 격자
  const grassMat = groundShade(new THREE.MeshStandardMaterial({ map: TEX.forestGrass(2400 / 6, 700 / 6), roughness: 0.95 }), 0.16, 0.12);   // 서울숲과 같은 얼룩덜룩한 풀밭
  const gxs = [], gzs = [-12, -11.25, -10.5, -9.75, -9, 3], gp = [], gu = [], gn = [], gi = [];
  for (let x = -1200; x < -480; x += 24) gxs.push(x);
  for (let x = -480; x < 480; x += 2) gxs.push(x);
  for (let x = 480; x <= 1200; x += 24) gxs.push(x);
  for (let z = 3.5; z <= 21.5; z += 1) gzs.push(z);
  gzs.push(22.5, 30, 60, 688);
  gzs.forEach((z) => gxs.forEach((x) => {
    const hx = groundY(x + 0.5, z) - groundY(x - 0.5, z), hz = groundY(x, z + 0.5) - groundY(x, z - 0.5), nl = Math.hypot(hx, 1, hz);
    gp.push(x, 0, z); gu.push((x + 1200) / 2400, 1 - (z + 12) / 700); gn.push(-hx / nl, 1 / nl, -hz / nl);
  }));
  for (let j = 0, NX = gxs.length; j < gzs.length - 1; j++) for (let i = 0; i < NX - 1; i++) { const a = j * NX + i, c = a + NX; gi.push(a, c, a + 1, a + 1, c, c + 1); }
  const groundGeo = new THREE.BufferGeometry();
  groundGeo.setAttribute('position', new THREE.Float32BufferAttribute(gp, 3)); groundGeo.setAttribute('uv', new THREE.Float32BufferAttribute(gu, 2));
  groundGeo.setAttribute('normal', new THREE.Float32BufferAttribute(gn, 3)); groundGeo.setIndex(gi);
  const ground = vertMode(new THREE.Mesh(groundGeo, grassMat));
  ground.receiveShadow = true; ground.frustumCulled = false; scene.add(ground);
  // 강물은 굽지 않는다. 강변이 남쪽으로 굽은 곳에서도 물이 보이도록 땅 밑으로 넉넉히 깔아 둔다
  const water = new THREE.Mesh(new THREE.PlaneGeometry(2600, RIVER.edge - RIVER.far + 68, 1, 1), waterMat);
  water.rotation.x = -Math.PI / 2; water.position.set(0, -0.7, (RIVER.edge + RIVER.far) / 2 + 30); scene.add(water);
  const stoneTex = TEX.stone(2400 / 4, 2);
  const bank = longBlock(2400, 1.6, 5, new THREE.MeshStandardMaterial({ map: stoneTex, bumpMap: stoneTex, bumpScale: 2, roughness: 0.95 }), 0, -0.55, RIVER.edge + 1.2, 4);
  bank.rotation.x = 0.28; bank.receiveShadow = true;
  const rockTex = TEX.stone(1, 1);
  const rocks = new THREE.InstancedMesh(new THREE.DodecahedronGeometry(0.55, 1), new THREE.MeshStandardMaterial({ map: rockTex, bumpMap: rockTex, bumpScale: 3, roughness: 0.95, flatShading: true }), 420);
  for (let i = 0; i < 420; i++) {
    p.set(-420 + rand() * 840, -0.3 + rand() * 0.25, RIVER.edge + 0.2 + rand() * 2.8);
    q.setFromAxisAngle(yAxis, rand() * TAU); s.set(0.5 + rand() * 1.3, 0.4 + rand() * 0.6, 0.5 + rand() * 1.1);
    rocks.setMatrixAt(i, m4.compose(p, q, s));
  }
  rocks.frustumCulled = false; rocks.castShadow = true; rocks.receiveShadow = true; scene.add(rocks);

  // 산책로(보행로), 자전거도로
  const paveTex = TEX.paving(LEN / 2.4, 2);
  longPlane(LEN, 4.6, new THREE.MeshStandardMaterial({ map: paveTex, bumpMap: paveTex, bumpScale: 1.2, roughness: 0.92, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -4 }), 0.03, -4.2);
  const asphaltTex = TEX.asphalt(LEN / 3.6, 1);
  longPlane(LEN, 3.6, new THREE.MeshStandardMaterial({ map: asphaltTex, bumpMap: asphaltTex, bumpScale: 1.5, roughness: 0.9, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -4 }), 0.03, 0.4);
  const curbMat = new THREE.MeshStandardMaterial({ map: TEX.stone(LEN / 1.2, 1), roughness: 0.9 });
  [[-1.65, 0.5, 0.12], [-6.55, 0.14, 0.07], [2.27, 0.14, 0.07]].forEach((c) => {            // 경계석
    longBlock(LEN, c[2], c[1], curbMat, 0, c[2] / 2, c[0]).receiveShadow = true;
  });
  const lineMat = new THREE.MeshBasicMaterial({ color: 0xe9e6df, polygonOffset: true, polygonOffsetFactor: -4, polygonOffsetUnits: -8 });
  [-1.25, 2.05].forEach((z) => {                                                              // 자전거도로 가장자리 실선
    longPlane(LEN, 0.1, lineMat, 0.045, z).receiveShadow = false;
  });
  // 가운데 노란 점선: 6m 마다 2.4m 씩 칠한 그림을 길게 이어 붙인 띠
  const dc = document.createElement('canvas'); dc.width = 64; dc.height = 4;
  const dg = dc.getContext('2d'); dg.fillStyle = '#e8c94a'; dg.fillRect(6, 0, 26, 4);
  const dashT = new THREE.CanvasTexture(dc); dashT.wrapS = THREE.RepeatWrapping; dashT.repeat.set(LEN / 6, 1); dashT.colorSpace = THREE.SRGBColorSpace;
  longPlane(LEN, 0.1, new THREE.MeshBasicMaterial({ map: dashT, alphaTest: 0.5, polygonOffset: true, polygonOffsetFactor: -4, polygonOffsetUnits: -8 }), 0.045, 0.4).receiveShadow = false;

  // 길 가장자리를 풀밭에 녹이는 흙 어깨와 잔돌 (서울숲과 같은 방식). 길 쪽은 꽉 차고 풀밭 쪽으로 갈수록 풀린다
  const shoulder = (zc, w, flip) => {
    const aT = edgeAlpha(2, LEN / 2.4, flip ? -1 : 1);
    const m = new THREE.MeshStandardMaterial({ map: TEX.soil(LEN / 2.4, 1.2), alphaMap: aT, transparent: true, depthWrite: false, roughness: 0.95,
      polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -2 });
    groundShade(m, 0.1, 0.1);
    longPlane(LEN, w, m, 0.028, zc).receiveShadow = true;
  };
  shoulder(-7.8, 2.6, true);                                    // 산책로 바깥쪽 (강 쪽)
  shoulder(3.6, 2.6, false);                                    // 자전거도로 바깥쪽 (잔디 언덕 쪽)
  {
    const pebTex = TEX.stone(1, 1), prand = seeded(70117), e3 = new THREE.Euler(), pebN = 460;   // 잔돌만의 제비뽑기: 다른 자리들이 밀리지 않게
    const peb = new THREE.InstancedMesh(new THREE.DodecahedronGeometry(0.17, 1), new THREE.MeshStandardMaterial({ map: pebTex, bumpMap: pebTex, bumpScale: 2, roughness: 1, flatShading: true }), pebN);
    for (let i = 0; i < pebN; i++) {
      const x = COURSE.x0 - 40 + prand() * (COURSE.x1 - COURSE.x0 + 80);
      const z = prand() < 0.55 ? -6.7 - prand() * 2.4 : 2.4 + prand() * 2.4, sc = 0.45 + prand() * 0.95;
      q.setFromEuler(e3.set(prand() * TAU, prand() * TAU, prand() * TAU));
      peb.setMatrixAt(i, m4.compose(p.set(x, 0.02, z), q, s.set(sc, sc * (0.6 + prand() * 0.4), sc)));
      peb.setColorAt(i, col.setHSL(0.08 + prand() * 0.04, 0.07 + prand() * 0.1, 0.36 + prand() * 0.24));
    }
    peb.frustumCulled = false; peb.castShadow = true; peb.receiveShadow = true; peb.instanceColor.needsUpdate = true; scene.add(peb); vertMode(peb);
  }
  // 풀 덤불: 길 가장자리와 물가에 심어 잔디가 평평해 보이지 않게 한다 (Tripo 풀 덤불 모델. 예전 9000 포기에서 6~7 포기마다 3 포기만 남겨 심는다)
  const tuftItems = [];
  for (let i = 0; i < 9000; i++) {
    const x = COURSE.x0 - 30 + rand() * (COURSE.x1 - COURSE.x0 + 60), r = rand();
    const z = r < 0.3 ? -9.5 + rand() * 2.8 : r < 0.75 ? 2.5 + rand() * 4.5 : 7 + rand() * 14;
    const sc = 0.55 + rand() * 0.6, ry = rand() * TAU, hv = 0.8 + rand() * 0.55, b = 0.86 + rand() * 0.3, w = -0.08 + rand() * 0.3;
    rand();
    if (r < 0.75 ? i % 7 < 3 : i % 7 < 1) tuftItems.push({ x, z, ry, sx: sc, sy: sc * hv, c: natTint(b, w) });     // 길가는 촘촘히, 넓은 잔디밭은 드문드문
  }
  natureField('grass', tuftItems, { range: [10, 32, 100], shadow: 0, near: 6 });
  {                                                             // 꽃무더기(데이지·호스타) 자리: 자전거도로 너머 잔디 언덕
    const frand = seeded(52211), N = Math.round((COURSE.x1 - COURSE.x0 + 40) / 8);
    for (let i = 0; i < N; i++) flowerSpots.push({ x: COURSE.x0 - 20 + frand() * (COURSE.x1 - COURSE.x0 + 40), z: 5.2 + frand() * 14 });
  }

  // 올림픽대로 둑과 도로, 방음벽
  const slope = longBlock(2400, 0.4, 9.6, new THREE.MeshStandardMaterial({ map: TEX.grass(2400 / 9, 1), color: 0xd8e6d0, roughness: 0.95 }), 0, 2.5, 26, 2); slope.rotation.x = -0.56; slope.receiveShadow = true;
  longBlock(2400, 0.7, 20, new THREE.MeshStandardMaterial({ map: TEX.asphalt(2400 / 6, 3), roughness: 0.9 }), 0, 4.9, 40).receiveShadow = true;
  longBlock(2400, 2.4, 0.3, new THREE.MeshStandardMaterial({ color: 0xa8bdb6, transparent: true, opacity: 0.72, roughness: 0.3 }), 0, 6.4, 30.3);
  longBlock(2400, 5.2, 0.6, mat(0x9a988f), 0, 2.4, 50);
  const carColors = [0xf3f0ee, 0x2a2d31, 0x9aa0a6, 0xb5341f, 0x2f4f7a, 0xd8d3c7];
  trafficMesh = new THREE.InstancedMesh(new THREE.BoxGeometry(4.2, 1.4, 1.8), mat(0xffffff, { roughness: 0.5 }), 26);
  for (let i = 0; i < 26; i++) {
    const dir = i % 2 ? 1 : -1;
    traffic.push({ x: -700 + rand() * 1400, z: dir > 0 ? 34 + (i % 4 > 1 ? 3.4 : 0) : 43 + (i % 4 > 1 ? 3.4 : 0), v: dir * (17 + rand() * 9) });
    trafficMesh.setColorAt(i, col.setHex(carColors[i % carColors.length]));
  }
  trafficMesh.frustumCulled = false; trafficMesh.instanceColor.needsUpdate = true; scene.add(trafficMesh);

  // 남쪽: 압구정 아파트 (GLB 가 없으면 기본 건물)
  const aptGroup = new THREE.Group(); scene.add(aptGroup);
  const aptMat = buildingMat('#d9cdb4', '#6f7f8c', 10, 14);
  const aptSlots = [];
  for (let r = 0; r < 2; r++) {
    for (let x = -640 + r * 38; x <= 640; x += 76) {
      if (nearBridge(x, 30)) continue;
      aptSlots.push({ x, z: 84 + r * 46, h: 38 + (r ? 4 : 0) });
    }
  }
  aptSlots.forEach((a) => { const m = block(62, a.h, 13, aptMat, a.x, a.h / 2 + 4, a.z, aptGroup); m.castShadow = false; });
  longBlock(2400, 4, 160, mat(0x7f8c74), 0, 2, 132);
  if (CFG.sceneApartment) {
    loadSceneModel(CFG.sceneApartment, (model) => {
      const unit = fitModel(model, { longAxis: 'x', length: 64 });
      aptGroup.clear();
      aptSlots.forEach((a, i) => { const c = i ? unit.clone() : unit; c.position.set(a.x, 4, a.z); aptGroup.add(c); });
    });
  }

  // 북쪽 강변: 강변북로, 성수/옥수 건물, 멀리 산
  const north = flat(new THREE.PlaneGeometry(2600, 900), 0x7d9a72, 0.4); north.position.z = RIVER.far - 446;
  block(2400, 5, 6, mat(0x8c8a82), 0, 1.2, RIVER.far - 1);
  block(2400, 0.8, 16, mat(0x44494d), 0, 6, RIVER.far - 12);
  const skyMats = [buildingMat('#c9c4b8', '#5d6b78', 8, 16), buildingMat('#b7b2a6', '#4c5a66', 8, 16), buildingMat('#3d4a57', '#9fc0d6', 6, 22)];
  for (let i = 0; i < 90; i++) {
    const x = -900 + rand() * 1800, z = RIVER.far - 40 - rand() * 190;
    if (nearBridge(x, 14)) continue;
    const h = 22 + rand() * rand() * 70, w = 22 + rand() * 26;
    block(w, h, 16 + rand() * 12, skyMats[i % 2], x, h / 2 + 0.4, z);
  }
  [[108, 150], [136, 172], [168, 132], [52, 118]].forEach((t) => block(24, t[1], 24, skyMats[2], t[0], t[1] / 2, RIVER.far - 52 - rand() * 30));   // 성수 쪽 고층
  const hillMat = mat(0x4f7350, { flatShading: true });
  [[-900, 260, 150, -1050], [-300, 420, 190, -1250], [350, 380, 170, -1200], [900, 300, 160, -1100], [60, 150, 60, -640]].forEach((hd) => {
    const hill = new THREE.Mesh(new THREE.SphereGeometry(1, 14, 8, 0, TAU, 0, Math.PI / 2), hillMat);
    hill.scale.set(hd[1], hd[2], hd[1] * 0.7); hill.position.set(hd[0], 0, hd[3]); scene.add(hill);
  });
  // 남산과 타워 (한남대교 북쪽)
  const namsan = new THREE.Group(); namsan.position.set(-430, 0, -760); scene.add(namsan);
  const nsHill = new THREE.Mesh(new THREE.SphereGeometry(1, 16, 8, 0, TAU, 0, Math.PI / 2), hillMat);
  nsHill.scale.set(280, 120, 200); namsan.add(nsHill);
  const tw = mat(0xd8d5cf);
  const shaft = new THREE.Mesh(new THREE.CylinderGeometry(3, 4.5, 64, 10), tw); shaft.position.y = 150; namsan.add(shaft);
  const pod = new THREE.Mesh(new THREE.CylinderGeometry(9, 7, 12, 14), tw); pod.position.y = 176; namsan.add(pod);
  const mast = new THREE.Mesh(new THREE.CylinderGeometry(0.8, 1.6, 52, 6), mat(0xc8402b)); mast.position.y = 208; namsan.add(mast);
  if (!CFG.sceneNamsan) propKit('assets/models/hangang/').prop('namsan_tower').then((root) => { if (root) { namsan.clear(); namsan.add(root); } });
  if (CFG.sceneNamsan) {
    loadSceneModel(CFG.sceneNamsan, (model) => {
      const unit = fitModel(model, { longAxis: 'x', length: 520 });
      namsan.clear(); namsan.add(unit);
    });
  }

  // 다리 3개
  BRIDGES.forEach((b) => {
    buildBridge(b);
    const url = CFG['scene' + b.key.charAt(0).toUpperCase() + b.key.slice(1)];
    if (url) loadSceneModel(url, (model) => useBridgeModel(b, model));
    else if (b.key === 'yeongdong' && CFG.sceneHannam) {
      // 영동대교 모델이 없으면 같은 거더교인 한남대교 모델을 폭만 줄여 쓴다
      loadSceneModel(CFG.sceneHannam, (model) => useBridgeModel(b, model, 36));
    }
    // 다리 이름 안내판
    const sx = b.x + b.width / 2 + 5;
    const post = block(0.14, 2.4, 0.14, mat(0x3c4a44), sx, 1.2, 3.2); post.castShadow = true;
    const sign = block(0.08, 0.85, 2.7, signMat(b.name), sx, 2.55, 3.2);
    sign.material = [sign.material, sign.material, mat(0x141413), mat(0x141413), mat(0x141413), mat(0x141413)];
    sign.castShadow = true;
    colliders.push({ x: sx, z: 3.2, r: 0.3 });
  });

  // 가로등 (보행로와 자전거도로 사이)
  const poleN = Math.floor((COURSE.x1 - COURSE.x0 + 40) / 30);
  const poles = new THREE.InstancedMesh(new THREE.CylinderGeometry(0.06, 0.09, 4.2, 8), mat(0x3c4a44, { roughness: 0.6 }), poleN);
  const bulbs = new THREE.InstancedMesh(new THREE.SphereGeometry(0.22, 12, 8), lampBulbMat, poleN);
  q.identity(); s.setScalar(1);
  for (let i = 0; i < poleN; i++) {
    const x = COURSE.x0 - 14 + i * 30, z = -1.65;
    poles.setMatrixAt(i, m4.compose(p.set(x, 2.1, z), q, s));
    bulbs.setMatrixAt(i, m4.compose(p.set(x, 4.3, z), q, s));
    lamps.push({ x, z });
    colliders.push({ x, z, r: 0.25 });
    interests.push({ x, z, r: 0.25 });
  }
  poles.castShadow = true; poles.frustumCulled = false; bulbs.frustumCulled = false;
  scene.add(poles, bulbs);
  for (let i = 0; i < 5; i++) {
    const light = new THREE.PointLight(0xffd88a, 0, 30, 1.5);
    light.position.set(0, 4.1, -1.65);
    scene.add(light);
    lampLights.push(light);
  }

  // 벤치 (강을 바라본다)
  for (let x = COURSE.x0 + 25; x < COURSE.x1; x += 62) {
    if (nearBridge(x, 6)) continue;
    const z = -7.9, heading = Math.PI;
    placeBench(x, z, warpYaw(heading, x, z), heading);
  }

  // 덤불 (길 가장자리, 냄새 맡는 지점)
  const bushPos = [];
  for (let x = COURSE.x0 + 6; x < COURSE.x1; x += 11) {
    const river = Math.round(x / 11) % 2 === 0;
    const bx = x + (rand() - 0.5) * 3, bz = river ? -7.2 - rand() * 0.8 : 3.2 + rand() * 0.9;
    if (nearBridge(bx, 3)) continue;
    if (cafe.on && !river && Math.abs(bx - HAN_CAFE.x) < 4.5) continue;      // 애견카페로 들어가는 길목은 비워 둔다
    if (benches.some((b) => Math.hypot(b.x - bx, b.z - bz) < 2.6)) continue;
    bushPos.push({ x: bx, z: bz, s: 0.8 + rand() * 0.5 });
  }
  const bushItems = [];
  bushPos.forEach((b) => {
    const ry = rand() * TAU, br = 0.85 + rand() * 0.25;
    rand();
    bushItems.push(bushItem(b.x, b.z, b.s, ry, br));
    colliders.push({ x: b.x, z: b.z, r: 0.5 * b.s });
    interests.push({ x: b.x, z: b.z, r: 0.55 * b.s });
  });
  natureField('grass', bushItems, { range: [14, 40, 120], shadow: 1, near: 10 });

  // Blender 로 만든 한강공원 지형지물 (assets/models/hangang/*.glb). 곧은 좌표에 놓으면 셰이더가 강변의 굽이와 높이를 따라 옮긴다
  const kit = propKit('assets/models/hangang/'), spots = cafe.site ? [{ x: HAN_CAFE.x, z: HAN_CAFE.z - 1.2, r: 8.2 }] : [];
  // 놓기: 강을 바라보는 방향(h = Math.PI)이 기본. cs: 막는 자리 [옆으로 어긋남, 반지름] 여러 개
  const put = (name, x, z, h, sc, cs, y) => {
    const ry = warpYaw(h, x, z); kit.place(name, x, y || 0, z, ry, sc || 1);
    (cs || []).forEach((c) => { const o = { x: x + Math.cos(ry) * c[0], z: z - Math.sin(ry) * c[0], r: c[1] }; colliders.push(o); spots.push(o); });
    spots.push({ x, z, r: 4.5 });
  };
  put('pavilion', -180, 15, Math.PI, 1, [[0, 2.7]]); put('pavilion', 192, 15.5, Math.PI, 1, [[0, 2.7]]);                    // 정자
  [[-250, 10], [-62, 10.5], [132, 10], [252, 10.5]].forEach((a) => put('pergola', a[0], a[1], Math.PI, 1, [[-1.3, 1.2], [1.3, 1.2]]));   // 파고라 쉼터
  put('store', -122, 16.5, Math.PI, 1, [[-3, 2.4], [0, 2.4], [3, 2.4]]); put('store', 216, 16.5, Math.PI, 1, [[-3, 2.4], [0, 2.4], [3, 2.4]]);   // 매점
  put('gym', -22, 13, Math.PI, 1, [[-2, 1.9], [2, 1.9]]); put('gym', 162, 13.5, Math.PI, 1, [[-2, 1.9], [2, 1.9]]);       // 운동기구
  put('bikes', -216, 6.2, 0, 1, [[-2.2, 1.0], [0, 1.0], [2.2, 1.0]]); put('bikes', 40, 6.2, 0, 1, [[-2.2, 1.0], [0, 1.0], [2.2, 1.0]]);   // 자전거 대여소
  put('deck', -40, -9.7, Math.PI, 1); put('deck', 176, -9.7, Math.PI, 1);                                                               // 강 쪽으로 내민 전망 데크
  put('dock', -118, -19.5, Math.PI, 1, null, -0.45);                                                                              // 수상 선착장
  const boats = [];
  for (let i = 0; i < 7; i++) boats.push([-158 + rand() * 80, -0.62, -24 - rand() * 24, rand() * TAU, 1, 1, 1]);            // 오리배
  kit.scatter('duckboat', boats);
  // 버드나무와 갈대: 물가 비탈에 (걸어 다니는 곳 바깥)
  const willows = [], reedL = [];
  for (let x = COURSE.x0 - 20; x < COURSE.x1 + 20; x += 38 + rand() * 16) {
    if (nearBridge(x, 12) || Math.abs(x + 40) < 9 || Math.abs(x - 176) < 9 || Math.abs(x + 118) < 14) continue;
    if (Math.abs(x - START.x) < 14) continue;                    // 출발 지점에서는 늘어진 가지가 화면을 가리지 않게
    const sc = 0.72 + rand() * 0.22; willows.push([x, -0.3, -11.5 - rand() * 0.5, rand() * TAU, sc, sc * (0.95 + rand() * 0.2), sc]);
  }
  kit.scatter('willow', willows);
  for (let i = 0; i < 340; i++) {
    const x = COURSE.x0 - 60 + rand() * (COURSE.x1 - COURSE.x0 + 120), back = i % 6 === 0, z = back ? 19.6 + rand() * 1.6 : -11.9 + rand() * 2.1, sc = 0.7 + rand() * 0.7;
    if (nearBridge(x, 3) || Math.abs(x + 40) < 4.5 || Math.abs(x - 176) < 4.5) continue;
    reedL.push([x, back ? 0 : -0.1, z, rand() * TAU, sc, sc * (0.8 + rand() * 0.5), sc]);
  }
  kit.scatter('reeds', reedL, false);
  // 피크닉 텐트: 잔디밭 여기저기, 저마다 다른 색
  const tentL = [], tentC = [0xff8a5b, 0x5bb8ff, 0xffd24a, 0x7bd67b, 0xf27fb0, 0xf2efe6, 0x9a8cf0];
  for (let i = 0, guard2 = 0; tentL.length < 16 && guard2 < 600; guard2++) {
    const x = COURSE.x0 + 20 + rand() * (COURSE.x1 - COURSE.x0 - 40), z = 8.5 + rand() * 10;
    if (nearBridge(x, 12) || spots.some((o) => Math.hypot(o.x - x, o.z - z) < o.r + 3.2)) continue;
    tentL.push([x, 0, z, rand() * TAU, 1, 1, 1, 0, 0, tentC[i++ % tentC.length]]);
    const o = { x, z, r: 1.25 }; colliders.push(o); interests.push({ x, z, r: 1.3 }); spots.push({ x, z, r: 3 });
  }
  kit.scatter('tent', tentL);
  // 강 위의 유람선(천천히 오간다), 멀리 동쪽의 초고층 건물
  kit.place('cruise', 140, -0.9, -150, 0, 1, false).then((o) => { cruiseShip = o; });
  kit.place('supertall', 1080, 4, 430, 0.4, 1, false);

  // 애견상점: 잔디밭 앞쪽, 길을 보고 서는 작은 가게 (관리자 > 애견상점)
  if (false && shop.on && !shop.site) {                         // (예전: 한강 잔디밭의 애견상점 건물. 이제 메뉴로만 들어간다)
    let shx = 96;
    for (let k = 0; k < 24; k++) {
      if (!nearBridge(shx, 24) && Math.abs(shx - HAN_CAFE.x) > 26 && Math.abs(shx - START.x) > 20 &&
          !spots.some((o) => Math.hypot(o.x - shx, o.z - 10.5) < o.r + 4.4)) break;
      shx -= 15;
    }
    shop.site = { x: shx, z: 10.5, ry: Math.PI };
    spots.push({ x: shx, z: 10.5, r: 5.2 });
    shopBuild();
  }
  // 동물병원: 잔디밭 앞쪽, 상점·카페와 떨어진 곳
  if (false && vet.on && !vet.site) {                           // (예전: 한강 잔디밭의 동물병원 건물. 이제 단추로만 들어간다)
    let vx = -64;
    for (let k = 0; k < 30; k++) {
      if (!nearBridge(vx, 26) && Math.abs(vx - HAN_CAFE.x) > 28 && Math.abs(vx - START.x) > 20 && !(shop.site && Math.abs(vx - shop.site.x) < 26) &&
          !spots.some((o) => Math.hypot(o.x - vx, o.z - 11.6) < o.r + 5.4)) break;
      vx += k % 2 ? 19 * (k + 1) : -19 * (k + 1);
    }
    vet.site = { x: vx, z: 11.6, ry: Math.PI };
    spots.push({ x: vx, z: 11.6, r: 6.4 });
    vetBuild();
  }

  // 광고판: 잔디밭 앞쪽에 서서 산책로를 바라본다 (관리자 > 광고판)
  if (ADS.length) {
    const adStep = (COURSE.x1 - COURSE.x0 - 80) / ADS.length;
    ADS.forEach((ad, i) => {
      const z = 6.2;
      let x = COURSE.x0 + 46 + adStep * (i + 0.5);
      for (let k = 0; k < 14; k++) {
        if (!nearBridge(x, 18) && Math.abs(x - HAN_CAFE.x) > 13 && Math.abs(x - START.x) > 16 &&
            !spots.some((o) => Math.hypot(o.x - x, o.z - z) < o.r + 3.6) && !bushPos.some((o) => Math.abs(o.x - x) < 3.2 && o.z > 0)) break;
        x += 8;
      }
      placeBillboard(ad, x, z, Math.PI);
      spots.push({ x: x, z: z, r: 5 });
    });
  }

  // 나무 (잔디밭): 세 가지 모양을 섞어 심는다
  const trees = [];
  let guard = 0;
  while (trees.length < 96 && guard++ < 8000) {
    const x = COURSE.x0 - 40 + rand() * (COURSE.x1 - COURSE.x0 + 80), z = 6.5 + rand() * 14;
    if (nearBridge(x, 6) || spots.some((o) => Math.hypot(o.x - x, o.z - z) < o.r + 1.5)) continue;
    if (trees.some((t) => Math.hypot(t.x - x, t.z - z) < 5.6)) continue;
    const r = rand();
    trees.push({ x, z, s: 0.85 + rand() * 0.5, kind: r < 0.5 ? 'round' : r < 0.75 ? 'tall' : 'small' });
  }
  const oakItems = [];                                         // 참나무 (Tripo 모델). 제비뽑기 횟수는 예전과 같게 둔다 (뒤에 놓이는 것들의 자리가 바뀌지 않게)
  trees.forEach((t) => {
    const ry = rand() * TAU, hv = rand(), c1 = rand(), c2 = rand(), c3 = rand();
    oakItems.push({ x: t.x, z: t.z, ry, sx: OAK_SIZE[t.kind][0] * t.s, sy: OAK_SIZE[t.kind][1] * t.s * (0.92 + hv * 0.22), c: natTint(0.9 + c1 * 0.22, -0.1 + c2 * 0.32 + c3 * 0.0) });
    colliders.push({ x: t.x, z: t.z, r: 0.42 * t.s });
    interests.push({ x: t.x, z: t.z, r: 0.42 * t.s });
  });
  natureField('oak', oakItems, { range: [34, 105, 280], shadow: 1 });

  // 꽃 (잔디밭과 물가)
  const flowerColors = [0xff6f91, 0xffd166, 0xffffff, 0xc77dff, 0xff9f6b];
  const flowerN = 700;
  const flowers = new THREE.InstancedMesh(new THREE.SphereGeometry(0.07, 6, 5), mat(0xffffff), flowerN);
  q.identity(); s.setScalar(1);
  for (let i = 0; i < flowerN; i++) {
    const x = COURSE.x0 - 30 + rand() * (COURSE.x1 - COURSE.x0 + 60);
    const z = rand() < 0.3 ? -9.4 + rand() * 2.4 : 2.6 + rand() * 18;
    flowers.setMatrixAt(i, m4.compose(p.set(x, 0.08, z), q, s));
    flowers.setColorAt(i, col.setHex(flowerColors[i % flowerColors.length]));
  }
  flowers.frustumCulled = false; flowers.instanceColor.needsUpdate = true;
  scene.add(flowers);

  // 구름
  const cloudMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.85, fog: false, depthWrite: false });
  const puff = new THREE.SphereGeometry(1, 10, 8);
  for (let i = 0; i < 18; i++) {
    const g = new THREE.Group();
    const n = 3 + Math.floor(rand() * 3);
    for (let k = 0; k < n; k++) {
      const c = new THREE.Mesh(puff, cloudMat);
      c.position.set(k * 9 - n * 4, rand() * 3, rand() * 6);
      c.scale.set(9 + rand() * 7, 4.5 + rand() * 3, 8 + rand() * 4);
      g.add(c);
    }
    g.position.set((rand() - 0.5) * 1500, 150 + rand() * 90, -200 - rand() * 800);
    scene.add(g);
    clouds.push(g);
  }
  cloudMatRef = cloudMat;
}

/* ------------------------------------------------------------------ */
/* 관리자가 만든 배경: 바닥, 길, 나무, 연못, 벤치, 가로등, 올린 3D 모델      */
/* ------------------------------------------------------------------ */
/* Blender 로 만든 소품(GLB)을 읽어 놓는 도우미. prop: 읽기, scatter: 하나를 여러 자리에, place: 한 자리에 */
/* 파일 크기를 줄이려고 꼭짓점을 int16 으로 접어 둔 모델은, 좌표를 실수로 펴 준 뒤에 옮겨야 한다.
   (접힌 채로 옮기면 값이 1 을 넘지 못해 아파트 동 같은 큰 물건이 2m 상자로 찌그러진다) */
function deQuant(geo) {
  ['position', 'normal', 'tangent'].forEach((k) => {
    const a = geo.attributes[k];
    if (!a || a.array instanceof Float32Array) return;
    const n = a.itemSize, out = new Float32Array(a.count * n);
    for (let i = 0; i < a.count; i++) {
      for (let j = 0; j < n; j++) { out[i * n + j] = a.getComponent(i, j); }   // getComponent 가 접힌 값을 펴 준다 (엮인 버퍼도 안전)
    }
    geo.setAttribute(k, new THREE.BufferAttribute(out, n));
  });
  return geo;
}
function propKit(base) {
  const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), e = new THREE.Euler(), v = new THREE.Vector3(), sc = new THREE.Vector3(), col = new THREE.Color(), cache = {};
  const prop = (name) => cache[name] || (cache[name] = new Promise((res) => {
    gltfLoader().load(base + name + '.glb', (g) => res(g.scene), undefined, () => { console.warn('모델을 읽지 못했습니다: ' + base + name); res(null); });
  }));
  // list: [x, y, z, ry, sx, sy, sz, rx, rz, 색]. 동서로 70m 씩 묶어 화면 밖 묶음은 그리지 않는다
  const scatter = (name, list, shadow) => prop(name).then((root) => {
    list = list.filter((t) => !siteReserved(t[0], t[2], 0.4));           // 애견카페·상점 터는 비워 둔다
    if (!root || !list.length) return;
    root.updateMatrixWorld(true);
    const groups = {};
    list.forEach((t) => { const k = Math.floor((t[0] + 2000) / 70); (groups[k] || (groups[k] = [])).push(t); });
    root.traverse((o) => {
      if (!o.isMesh) return;
      const geo = deQuant(o.geometry.clone()).applyMatrix4(o.matrixWorld);
      Object.keys(groups).forEach((k) => {
        const g = groups[k], im = new THREE.InstancedMesh(geo, o.material, g.length);
        g.forEach((t, i) => {
          im.setMatrixAt(i, m4.compose(v.set(t[0], t[1], t[2]), q.setFromEuler(e.set(t[7] || 0, t[3], t[8] || 0)), sc.set(t[4], t[5], t[6])));
          if (t[9] !== undefined) im.setColorAt(i, col.setHex(t[9]));
        });
        if (im.instanceColor) im.instanceColor.needsUpdate = true;
        im.castShadow = shadow !== false; im.receiveShadow = true; im.computeBoundingSphere(); scene.add(im);
      });
    });
  });
  const place = (name, x, y, z, ry, s, shadow) => prop(name).then((root) => {
    if (!root || siteReserved(x, z, 0.4)) return null;
    const o = root.clone(); o.position.set(x, y, z); o.rotation.y = ry; o.scale.setScalar(s);
    o.traverse((n) => { if (n.isMesh) { n.castShadow = shadow !== false; n.receiveShadow = shadow !== false; } });
    scene.add(o);
    return o;
  });
  return { prop, scatter, place };
}

/* ------------------------------------------------------------------ */
/* 나무와 풀 덤불 심기 (Tripo 모델: 참나무, 풀 덤불) — 거리에 따라 모양을 바꿔 그린다              */
/* ------------------------------------------------------------------ */
/* assets/models/nature/oak.glb, grass.glb 에는 L0(가까이) L1(중간) L2(멀리) 세 단계의 모양과 무늬 한 장이 들어 있다.
   심을 자리마다 카메라와의 거리에 맞는 한 단계만 그리고, 아주 멀리 있거나 카메라 뒤쪽에 있는 것은 그리지 않는다.
   (코스 하나에 수백 그루·수천 포기가 있어도 화면에 보이는 몫만 그려서 가볍다) 가을에는 *_autumn.jpg 무늬를 쓴다. */
const NATURE = { models: {}, texs: {}, mats: {}, fields: [] };
function natureModel(name) {
  return NATURE.models[name] || (NATURE.models[name] = new Promise((res) => {
    gltfLoader().load('assets/models/nature/' + name + '.glb', (g) => {
      const lods = [];
      g.scene.updateMatrixWorld(true);
      g.scene.traverse((o) => {
        if (o.isMesh && /^L\d$/.test(o.name)) lods[+o.name[1]] = { geo: deQuant(o.geometry.clone()).applyMatrix4(o.matrixWorld), map: o.material.map, vc: !!o.geometry.attributes.color };
      });
      res(lods.filter(Boolean));
    }, undefined, () => { console.warn('나무·풀 모델을 읽지 못했습니다: ' + name); res(null); });
  }));
}
function natureTex(file) {
  return NATURE.texs[file] || (NATURE.texs[file] = new Promise((res) => {
    new THREE.TextureLoader().load('assets/models/nature/' + file + '.jpg', (t) => {
      t.colorSpace = THREE.SRGBColorSpace; t.flipY = false; t.anisotropy = MAX_ANISO; res(t);
    }, undefined, () => res(null));
  }));
}
function natureMat(key, map) {
  return NATURE.mats[key] || (NATURE.mats[key] = new THREE.MeshStandardMaterial({ map, roughness: 1, metalness: 0, side: THREE.DoubleSide }));
}
const _natM4 = new THREE.Matrix4(), _natQ = new THREE.Quaternion(), _natP = new THREE.Vector3(), _natS = new THREE.Vector3(), _natE = new THREE.Euler(), _natD = new THREE.Vector3();
/* items: [{ x, z, y?, ry?, sx, sy?, sz?, c?: [r, g, b] }] (sy, sz 를 빼면 sx 와 같다, c 는 색을 곱하는 값).
   o: { range: [가까이, 중간, 멀리 한계(m)], shadow: 그림자를 만드는 단계 수(기본 1), autumn: 가을 무늬,
        near: 방향과 상관없이 늘 그리는 둘레(m, 기본 24: 뒤쪽 나무의 그림자도 화면에 드리우므로) } */
function natureField(name, items, o) {
  o = o || {};
  const list = items.filter((t) => !siteReserved(t.x, t.z, 0.3));     // 애견카페·상점 터는 비워 둔다
  const n = list.length;
  if (!n) return null;
  const f = { n, M: new Float32Array(n * 16), C: new Float32Array(n * 3), X: new Float32Array(n), Z: new Float32Array(n), range: o.range || [30, 100, 260], near2: (o.near === undefined ? 24 : o.near) ** 2, ims: null, lx: 1e9, lz: 1e9, lyaw: 9, lt: -9 };
  list.forEach((t, i) => {
    _natQ.setFromEuler(_natE.set(0, t.ry || 0, 0));
    _natM4.compose(_natP.set(t.x, t.y || 0, t.z), _natQ, _natS.set(t.sx, t.sy === undefined ? t.sx : t.sy, t.sz === undefined ? t.sx : t.sz)).toArray(f.M, i * 16);
    const c = t.c || [1, 1, 1];
    f.C[i * 3] = c[0]; f.C[i * 3 + 1] = c[1]; f.C[i * 3 + 2] = c[2];
    f.X[i] = t.x; f.Z[i] = t.z + bendZ(t.x, t.z);                       // 화면에 보이는 자리 기준으로 거리를 잰다
  });
  Promise.all([natureModel(name), o.autumn ? natureTex(name + '_autumn') : null]).then(([lods, aut]) => {
    if (!lods || !lods.length) return;
    const mat = lods[0].vc ? (NATURE.mats[name + 'V'] || (NATURE.mats[name + 'V'] = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.95, metalness: 0, side: THREE.DoubleSide })))
      : natureMat(name + (aut ? 'A' : 'S'), aut || lods[0].map);
    f.ims = lods.map((lod, li) => {
      const im = new THREE.InstancedMesh(lod.geo, mat, n);
      im.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
      im.instanceColor = new THREE.InstancedBufferAttribute(new Float32Array(n * 3), 3); im.instanceColor.setUsage(THREE.DynamicDrawUsage);
      im.count = 0; im.frustumCulled = false;
      im.castShadow = li < (o.shadow === undefined ? 1 : o.shadow); im.receiveShadow = li < lods.length - 1;
      scene.add(im);
      return im;
    });
    natureUpdate(f, true, 0);
  });
  NATURE.fields.push(f);
  return f;
}
/* 잔디밭 꽃무더기: Tripo 데이지(흰 꽃)와 호스타(분홍 꽃). 자리마다 한 종류를 2~5 포기 모아 심는다.
   나무·벤치·건물(막는 자리), 카페·상점 터, 출발 자리는 피한다. 모델은 꼭짓점 색 모델 3단계(가까이·중간·멀리) */
function plantFlowers() {
  if (!flowerSpots.length) return;
  const frand = seeded(90731), sets = { daisy: [], hosta: [] };
  const clear = (x, z) => !siteReserved(x, z, 0.4) && !openSpot(x, z, 0.3) && Math.hypot(x - START.x, z - START.z) > 3 &&
    !colliders.some((c) => Math.hypot(x - c.x, z - c.z) < c.r + 0.6);
  flowerSpots.forEach((sp) => {
    const kind = frand() < 0.55 ? 'daisy' : 'hosta', k = 2 + Math.floor(frand() * 4), rad = 0.9 + frand() * 1.0;
    for (let j = 0; j < k; j++) {
      const a = frand() * TAU, r = j ? rad * (0.4 + frand() * 0.6) : 0, x = sp.x + Math.cos(a) * r, z = sp.z + Math.sin(a) * r;
      const s = kind === 'daisy' ? 0.95 + frand() * 0.35 : 1.0 + frand() * 0.35, b = 1.0 + frand() * 0.14;   // 데이지 키 80cm~1.1m, 호스타 폭 1~1.35m
      if (clear(x, z)) sets[kind].push({ x, z, ry: frand() * TAU, sx: s, sy: s * (0.9 + frand() * 0.2), c: [b, b, b] });
    }
  });
  DBG.flowers = sets.daisy.length + sets.hosta.length; DBG.flowerAt = sets.daisy.concat(sets.hosta).map((t) => [t.x, t.z]);
  natureField('daisy', sets.daisy, { range: [9, 26, 70], shadow: 1, near: 6 });
  natureField('hosta', sets.hosta, { range: [9, 26, 70], shadow: 1, near: 6 });
}
function natureUpdate(f, force, now) {
  if (!f.ims) return;
  const cx = camera.position.x, cz = camera.position.z;
  camera.getWorldDirection(_natD);
  const hl = Math.hypot(_natD.x, _natD.z), fx = _natD.x / (hl || 1), fz = _natD.z / (hl || 1), yaw = Math.atan2(_natD.x, _natD.z);
  let dy = Math.abs(yaw - f.lyaw); if (dy > Math.PI) dy = 2 * Math.PI - dy;
  if (!force && Math.hypot(cx - f.lx, cz - f.lz) < 2.2 && dy < 0.12 && now - f.lt < 1.5) return;
  f.lx = cx; f.lz = cz; f.lyaw = yaw; f.lt = now;
  const L = f.ims.length, cnt = new Array(L).fill(0), r = f.range, maxD2 = r[L - 1] * r[L - 1], cone = hl > 0.3;
  const b2 = [r[0] * r[0], r[1] * r[1]];
  for (let i = 0; i < f.n; i++) {
    const dx = f.X[i] - cx, dz = f.Z[i] - cz, d2 = dx * dx + dz * dz;
    if (d2 > maxD2) continue;
    if (cone && d2 > f.near2 && dx * fx + dz * fz < 0.17 * Math.sqrt(d2)) continue;     // 가까운 둘레 밖에서 카메라 옆·뒤쪽(약 80도 넘게 벗어난 것)은 건너뛴다
    const li = Math.min(d2 < b2[0] ? 0 : d2 < b2[1] ? 1 : 2, L - 1), im = f.ims[li], k = cnt[li]++;
    im.instanceMatrix.array.set(f.M.subarray(i * 16, i * 16 + 16), k * 16);
    im.instanceColor.array.set(f.C.subarray(i * 3, i * 3 + 3), k * 3);
  }
  for (let li = 0; li < L; li++) {
    const im = f.ims[li]; im.count = cnt[li]; im.instanceMatrix.needsUpdate = true; im.instanceColor.needsUpdate = true;
  }
}
function natureTick() {
  const now = performance.now() / 1000;
  for (let i = 0; i < NATURE.fields.length; i++) natureUpdate(NATURE.fields[i], false, now);
}
/* 색을 곱하는 값: 밝기 b, 따뜻함 w (+ 이면 노랗게, - 이면 푸르게) */
const natTint = (b, w) => [b * (1 + w * 0.5), b, b * (1 - w * 0.55)];
/* 덤불 자리(냄새 맡는 지점)에 놓는 풀 덤불: 같은 모델을 키 큰 풀무더기로 키워 쓴다. s: 예전 덤불 크기(0.8~1.3) */
function bushItem(x, z, s, ry, br, w, hv) {
  return { x, z, ry, sx: 1.7 * s, sy: 3.1 * s * (hv || 1), sz: 2.0 * s, c: natTint(br, w === undefined ? 0.05 : w) };
}
/* 참나무 크기(가로, 세로 m): 모양 종류별 */
const OAK_SIZE = { round: [8.2, 7.6], tall: [6.0, 10.4], small: [5.6, 5.0] };
function oakItem(t, kind, aut, rnd) {
  const sz = OAK_SIZE[kind] || OAK_SIZE.round, s = t.s || 1, w = sz[0] * s, h = sz[1] * s * (0.92 + rnd() * 0.22);
  const c = aut ? natTint(0.86 + rnd() * 0.26, -0.15 + rnd() * 0.5) : natTint(0.9 + rnd() * 0.22, -0.1 + rnd() * 0.32);
  return { x: t.x, z: t.z, ry: rnd() * TAU, sx: w, sy: h, c };
}

/* 제주 해안길 꾸미기: 현무암 돌담과 밭담, 야자수, 유채밭, 초가 돌집, 돌하르방, 갯바위, 방파제와 등대,
   멀리 오름과 한라산 자락, 바다 위 섬과 풍력발전기. 소품은 Blender 로 만든 모델(assets/models/jeju/*.glb)을 쓴다.
   길은 P.pathZ(x) 를 따라 동서로 나 있고 dir(+1 남쪽, -1 북쪽) 쪽이 바다, 반대쪽이 육지다. */
let turbines = [];
function buildJeju(P, dir) {
  const W = P.w, land = -dir, pathZ = P.pathZ, pathS = P.pathS, shoreAt = P.shoreAt;
  const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), e = new THREE.Euler(), v = new THREE.Vector3(), sc = new THREE.Vector3();
  const kit = propKit('assets/models/jeju/'), prop = kit.prop, scatter = kit.scatter, place = kit.place;
  // 길 가운데에서 육지 쪽(+) 또는 바다 쪽(-)으로 d 만큼 떨어진 점
  const side = (x, d) => { const sl = pathS(x), nl = Math.hypot(1, sl); return [x - land * d * sl / nl, pathZ(x) + land * d / nl]; };
  const gap = (x) => Math.abs(((x + W / 2 + 460) % 46) - 23) < 2.3 || Math.abs(x - START.x) < 2.6;     // 돌담이 트인 곳

  // 현무암 돌담: 4m 토막을 길의 굽이를 따라 이어 놓는다 (육지 쪽 길가, 군데군데 드나드는 틈)
  const walls = [], WALL = 3.9;
  let a = side(-W / 2 - 24, WALL), s0 = a, acc = 0;
  for (let x = -W / 2 - 24 + 0.25; x < W / 2 + 24; x += 0.25) {
    const b = side(x, WALL); acc += Math.hypot(b[0] - a[0], b[1] - a[1]); a = b;
    if (acc < 3.92) continue;
    const mx = (s0[0] + b[0]) / 2, mz = (s0[1] + b[1]) / 2, ry = Math.atan2(-(b[1] - s0[1]), b[0] - s0[0]);
    if (!gap(mx) && !shopReserved(mx, mz, 0.9) && !vetReserved(mx, mz, 0.9)) {                  // 상점 문 앞도 돌담을 틔운다
      walls.push([mx, 0, mz, ry + (rand() < 0.5 ? Math.PI : 0), 1.02, 0.9 + rand() * 0.28, 0.95 + rand() * 0.2]);
      for (let k = 0; k < 3; k++) colliders.push({ x: s0[0] + (b[0] - s0[0]) * (k + 0.5) / 3, z: s0[1] + (b[1] - s0[1]) * (k + 0.5) / 3, r: 0.62 });
    }
    s0 = b; acc = 0;
  }
  // 밭담: 유채밭을 조각조각 나누는 돌담
  for (let x = -W / 2 + 18; x < W / 2 + 10; x += 34 + rand() * 22) {
    for (let k = 0; k < 9; k++) {
      const d = 12.5 + k * 3.88, wob = Math.sin(k * 0.8 + x) * 0.9;
      walls.push([x + wob, 0, pathZ(x) + land * d, Math.PI / 2 + Math.cos(k * 0.8 + x) * 0.18, 1.02, 0.8 + rand() * 0.25, 0.95 + rand() * 0.2]);
      if (k < 4) for (let j = -1; j <= 1; j++) colliders.push({ x: x + wob, z: pathZ(x) + land * (d + j * 1.3), r: 0.62 });
    }
  }
  scatter('wall', walls, false);

  // 야자수: 돌담 뒤 가로수
  const palmA = [], palmB = [];
  for (let x = -W / 2 - 20; x < W / 2 + 20; x += 14 + rand() * 6) {
    const p = side(x + rand() * 2, 5.9 + rand() * 1.6), s = 0.82 + rand() * 0.4;
    (rand() < 0.55 ? palmA : palmB).push([p[0], 0, p[1], rand() * TAU, s, s * (0.92 + rand() * 0.2), s]);
    colliders.push({ x: p[0], z: p[1], r: 0.36 }); interests.push({ x: p[0], z: p[1], r: 0.36 });
  }
  scatter('palm_a', palmA); scatter('palm_b', palmB);

  // 초가 돌집: 마을처럼 두세 채씩 모여 있다 (문이 바다 쪽을 본다)
  const houses = [-0.41, -0.345, -0.07, 0.13, 0.19, 0.4].map((k, i) => {
    const x = k * W, d = 17 + (i % 2) * 8 + rand() * 2;
    return { x, z: pathZ(x) + land * d, ry: (dir > 0 ? 0 : Math.PI) + (rand() - 0.5) * 0.5, s: 0.92 + rand() * 0.16 };
  });
  houses.forEach((h) => {
    place('house', h.x, 0, h.z, h.ry, h.s);
    for (let j = -1; j <= 1; j++) colliders.push({ x: h.x + Math.cos(h.ry) * j * 2.5, z: h.z - Math.sin(h.ry) * j * 2.5, r: 2.7 });
  });

  // 유채밭: 돌담 뒤로 넓게 펼쳐진 노란 꽃밭
  const fc = document.createElement('canvas'); fc.width = fc.height = 256;
  const g = fc.getContext('2d'); g.fillStyle = '#5c8a2e'; g.fillRect(0, 0, 256, 256);
  for (let i = 0; i < 5200; i++) { g.fillStyle = rand() < 0.8 ? 'rgba(' + (236 + rand() * 19 | 0) + ',' + (196 + rand() * 30 | 0) + ',20,0.95)' : 'rgba(70,110,36,0.9)'; g.fillRect(rand() * 256, rand() * 256, 2 + rand() * 2.5, 2 + rand() * 2.5); }
  const fieldT = new THREE.CanvasTexture(fc); fieldT.wrapS = fieldT.wrapT = THREE.RepeatWrapping; fieldT.colorSpace = THREE.SRGBColorSpace; fieldT.anisotropy = MAX_ANISO;
  const FW = W + 240, fieldEnd = 68;
  fieldT.repeat.set(FW / 7, 8);
  const field = new THREE.Mesh(ribbonGeo(-FW / 2, FW / 2, Math.ceil(FW / 3), (x) => pathZ(x) + land * 9.5 * Math.hypot(1, pathS(x)), () => land * fieldEnd, 0.03), new THREE.MeshStandardMaterial({ map: fieldT, roughness: 1 }));
  field.receiveShadow = true; field.frustumCulled = false; scene.add(field); if (WARP) vertMode(field);
  // 길 가까운 쪽에는 유채 포기를 세운다: 초록 줄기 끝에 노란 꽃송이 (십자로 세운 그림 두 장)
  const cc = document.createElement('canvas'); cc.width = cc.height = 128;
  const cg = cc.getContext('2d');
  for (let i = 0; i < 9; i++) {
    const bx = 14 + i * 12.5 + (rand() - 0.5) * 8, top = 16 + rand() * 46, lean = (rand() - 0.5) * 16;
    cg.strokeStyle = 'rgb(' + (60 + rand() * 30 | 0) + ',' + (112 + rand() * 30 | 0) + ',38)'; cg.lineWidth = 2.6;
    cg.beginPath(); cg.moveTo(bx, 128); cg.quadraticCurveTo(bx, 70, bx + lean, top); cg.stroke();
    for (let k = 0; k < 3; k++) { const ly = 60 + rand() * 60; cg.beginPath(); cg.moveTo(bx, ly); cg.lineTo(bx + (rand() < 0.5 ? -1 : 1) * (7 + rand() * 8), ly - 6 - rand() * 6); cg.stroke(); }   // 잎
    for (let k = 0; k < 16; k++) {                             // 꽃송이
      cg.fillStyle = 'rgb(' + (240 + rand() * 15 | 0) + ',' + (196 + rand() * 40 | 0) + ',' + (rand() * 40 | 0) + ')';
      cg.beginPath(); cg.arc(bx + lean + (rand() - 0.5) * 15, top + (rand() - 0.25) * 24, 2.6 + rand() * 2.2, 0, TAU); cg.fill();
    }
  }
  const canolaT = new THREE.CanvasTexture(cc); canolaT.colorSpace = THREE.SRGBColorSpace;
  const tA = new THREE.PlaneGeometry(1.0, 0.84).translate(0, 0.42, 0), tB = tA.clone().rotateY(Math.PI / 2);
  const tuftN = 5200, tuft = new THREE.InstancedMesh(mergeGeometries([tA, tB]), new THREE.MeshStandardMaterial({ map: canolaT, alphaTest: 0.45, side: THREE.DoubleSide, roughness: 1 }), tuftN);
  for (let i = 0; i < tuftN; i++) {
    const x = -W / 2 - 10 + rand() * (W + 20), z = pathZ(x) + land * (9.9 * Math.hypot(1, pathS(x)) + rand() * rand() * 26);
    const hid = houses.some((h) => Math.hypot(h.x - x, h.z - z) < 5.2) || siteReserved(x, z, 0.6), k = 0.7 + rand() * 0.45;
    tuft.setMatrixAt(i, m4.compose(v.set(x, hid ? -3 : 0, z), q.setFromEuler(e.set(0, rand() * 3, 0)), sc.set(k, k * (0.8 + rand() * 0.4), k)));
  }
  tuft.frustumCulled = false; scene.add(tuft);

  // 돌하르방 한 쌍: 출발 지점 앞 길 양옆에서 걸어오는 사람을 맞는다
  const fw = Math.sin(START.heading) >= 0 ? 1 : -1, hx = START.x + fw * 6, hsl = pathS(hx), hry = Math.atan2(-fw, -fw * hsl);
  [3.05, -3.05].forEach((d) => { const p = side(hx, d); place('hareubang', p[0], 0, p[1], hry + (d > 0 ? 1 : -1) * land * fw * 0.3, 0.86); colliders.push({ x: p[0], z: p[1], r: 0.6 }); });

  // 갯바위: 물가와 얕은 바다를 덮은 검은 화산암. 큰 바위는 돌아가야 한다
  const rocks = [[], [], []];
  for (let i = 0; i < 330; i++) {
    const x = -W / 2 - 40 + rand() * (W + 80), off = (rand() - 0.42) * 17, s = 0.28 + rand() * rand() * 1.45, d = shoreAt(x) + off;
    if (d - dir * pathZ(x) < 3.6 + s * 1.7) continue;                                // 길은 비워 둔다
    rocks[i % 3].push([x, off > 0 ? -0.12 * s - off * 0.035 : -0.04 * s, dir * d, rand() * TAU, s * (0.8 + rand() * 0.5), s * (0.75 + rand() * 0.5), s * (0.8 + rand() * 0.5), (rand() - 0.5) * 0.3, (rand() - 0.5) * 0.3]);
    if (off < 2.5 && s > 0.62) colliders.push({ x, z: dir * d, r: s * 1.05 });
    else if (off < 2.5 && s > 0.4) interests.push({ x, z: dir * d, r: s });
  }
  for (let i = 0; i < 80; i++) {                                                     // 모래밭 여기저기 박힌 작은 돌
    const x = -W / 2 - 20 + rand() * (W + 40), p0 = dir * pathZ(x) + P.vergeAt(x) + 1.2, d = p0 + rand() * Math.max(0, shoreAt(x) - p0), s = 0.16 + rand() * 0.3;
    rocks[i % 3].push([x, -0.05 * s, dir * d, rand() * TAU, s * (0.8 + rand() * 0.5), s * (0.7 + rand() * 0.4), s * (0.8 + rand() * 0.5), (rand() - 0.5) * 0.3, (rand() - 0.5) * 0.3]);
    if (s > 0.3) interests.push({ x, z: dir * d, r: s });
  }
  const pebN = 1400, peb = new THREE.InstancedMesh(new THREE.DodecahedronGeometry(1, 0), new THREE.MeshStandardMaterial({ color: 0x5d5a56, roughness: 1, flatShading: true }), pebN), pc = new THREE.Color();
  for (let i = 0; i < pebN; i++) {                                                   // 자갈
    const x = -W / 2 - 20 + rand() * (W + 40), p0 = dir * pathZ(x) + P.vergeAt(x) + 0.3, d = p0 + rand() * Math.max(0, shoreAt(x) + 1.5 - p0), s = 0.05 + rand() * rand() * 0.17;
    peb.setMatrixAt(i, m4.compose(v.set(x, s * 0.25, dir * d), q.setFromEuler(e.set(rand() * 3, rand() * 3, rand() * 3)), sc.set(s * (1 + rand() * 0.5), s * 0.6, s)));
    peb.setColorAt(i, pc.setScalar(0.55 + rand() * 0.6));
  }
  peb.receiveShadow = true; peb.frustumCulled = false; peb.instanceColor.needsUpdate = true; scene.add(peb);
  for (let i = 0; i < 46; i++) {                                                     // 물에 반쯤 잠긴 너럭바위
    const x = -W / 2 - 40 + rand() * (W + 80), d = shoreAt(x) + 3.5 + rand() * 9, s = 1.6 + rand() * 1.8;
    rocks[1].push([x, -0.5 - rand() * 0.25, dir * d, rand() * TAU, s, 1.1 + rand() * 0.5, s * (0.7 + rand() * 0.5), 0, 0]);
  }
  scatter('rock_a', rocks[0]); scatter('rock_b', rocks[1]); scatter('rock_c', rocks[2]);

  // 방파제와 등대 (동쪽 끝)
  const jx = W / 2 - 34, jl = 48, j0 = Math.max(shoreAt(jx) - 7, dir * pathZ(jx) + 5);
  const jetty = new THREE.Mesh(new THREE.BoxGeometry(5.4, 1.7, jl), new THREE.MeshStandardMaterial({ map: TEX.stone(1.5, 12), color: 0x9a9792, roughness: 1 }));
  jetty.position.set(jx, 0.5, dir * (j0 + jl / 2)); jetty.castShadow = jetty.receiveShadow = true; scene.add(jetty);
  for (let d = j0 + 1; d < shoreAt(jx) + 4; d += 2.2) colliders.push({ x: jx, z: dir * d, r: 2.9 });
  place('lighthouse', jx, 1.3, dir * (j0 + jl - 4), dir > 0 ? Math.PI : 0, 1);

  // 멀리 보이는 것들: 오름과 한라산 자락(육지), 성산일출봉을 닮은 섬(바다)
  prop('backdrop').then((root) => {
    if (!root) return;
    root.position.y = 0.05; root.rotation.y = dir > 0 ? 0 : Math.PI; scene.add(root);
    root.traverse((n) => { if (n.isMesh) n.receiveShadow = false; });
  });
  place('islet', -W * 0.62, -1, dir * (P.shore + 840), 0.6, 2.1, false);

  // 바다 위 풍력발전기: 먼바다에 줄지어 천천히 돈다
  const white = new THREE.MeshStandardMaterial({ color: 0xf2f0ea, roughness: 0.7 });
  turbines = [];
  for (let i = 0; i < 5; i++) {
    const t = new THREE.Group(), hub = new THREE.Group(), H = 70;
    const tower = new THREE.Mesh(new THREE.CylinderGeometry(1.1, 2.2, H, 10), white); tower.position.y = H / 2; t.add(tower);
    const nac = new THREE.Mesh(new THREE.BoxGeometry(3, 3, 8), white); nac.position.set(0, H, 0); t.add(nac);
    for (let k = 0; k < 3; k++) { const bl = new THREE.Mesh(new THREE.ConeGeometry(1.5, 38, 4).translate(0, 19, 0), white); bl.scale.z = 0.25; bl.rotation.z = k * TAU / 3; hub.add(bl); }
    hub.position.set(0, H, -dir * 4.6); t.add(hub);
    t.position.set(W * 0.2 + i * 85, 0, dir * (P.shore + 330 + (i % 2) * 40)); scene.add(t); turbines.push({ hub, sp: 0.5 + i * 0.07 });
  }
}

/* 서울숲 꾸미기: 군마상, 사슴 우리, 야외무대, 놀이터, 조각, 피크닉 탁자, 언덕 위 쉼터와 억새, 멀리 성수동 고층 건물.
   Blender 로 만든 모델(assets/models/seoulforest/*.glb)을 쓴다. 언덕을 다질 곳을 먼저 알아야 하므로 자리부터 잡고,
   돌려준 함수가 나중에 모델을 놓는다 */
function planSeoulForest(P, free, keep, onPath) {
  const W = P.w, D = P.d, kit = propKit('assets/models/seoulforest/'), hk = propKit('assets/models/hangang/');
  // 바라는 자리(땅 크기에 대한 비율) 가까이에서 길, 연못, 놓인 모델을 피해 빈 곳을 찾는다
  const claim = (fx, fz, r, flat) => {
    for (let k = 0; k < 70; k++) {
      const a = k * 2.4, d = k * 0.8, x = fx * W / 2 + Math.cos(a) * d, z = fz * D / 2 + Math.sin(a) * d;
      if (Math.abs(x) > W / 2 - r - 1 || Math.abs(z) > D / 2 - r - 1 || !free(x, z, r)) continue;
      const o = { x, z, r }; keep.push(o); if (flat) warpZone({ x, z, r: r + 0.5, e0: 0, e1: 5 });
      return o;
    }
    return null;
  };
  const sl = Math.hypot(START.x, START.z) || 1;
  const S = {
    horses: claim((START.x + START.x / sl * 13) / (W / 2), (START.z + START.z / sl * 13) / (D / 2), 5.2, true),    // 군마상: 출발 지점 바깥쪽
    deer: claim(-0.76, -0.72, 9.5), stage: claim(0.72, 0.7, 7.6, true), play: claim(0, 0.47, 6.6, true),
    sc1: claim(-0.47, -0.1, 2.4), sc2: claim(-0.44, 0.15, 2.4), rest: claim(HK.hx / (W / 2), HK.hz / (D / 2), 3.4),
    tables: [[0.3, -0.45], [-0.25, -0.42], [0.27, 0.5], [-0.6, 0.02], [0.52, -0.72]].map((a) => claim(a[0], a[1], 2.2)).filter(Boolean),
  };
  return () => {
    const face = (o) => Math.atan2(-o.x, -o.z);                // 공원 한가운데를 보는 방향
    const block3 = (o, ry, d, r) => { for (let j = -1; j <= 1; j++) colliders.push({ x: o.x + Math.cos(ry) * j * d, z: o.z - Math.sin(ry) * j * d, r }); };
    if (S.horses) { const ry = face(S.horses); kit.place('horses', S.horses.x, 0, S.horses.z, ry, 1); block3(S.horses, ry, 2.5, 2.7); }
    if (S.stage) { const ry = face(S.stage); kit.place('stage', S.stage.x, 0, S.stage.z, ry, 1); block3(S.stage, ry, 3.6, 3.7); }
    if (S.play) { kit.place('playground', S.play.x, 0, S.play.z, Math.PI, 1); [[-2.6, -1.2, 1.5], [0.6, -1.2, 1.4], [-2.6, 1.6, 1.0], [3.4, -0.2, 1.9], [3.3, 3.0, 1.0]].forEach((c) => colliders.push({ x: S.play.x - c[0], z: S.play.z - c[1], r: c[2] })); }
    [[S.sc1, 'sculpture_a'], [S.sc2, 'sculpture_b']].forEach((a) => { if (a[0]) { kit.place(a[1], a[0].x, 0, a[0].z, face(a[0]) + 0.5, 1); colliders.push({ x: a[0].x, z: a[0].z, r: 1.2 }); interests.push({ x: a[0].x, z: a[0].z, r: 1.3 }); } });
    kit.scatter('picnic', S.tables.map((o) => { colliders.push({ x: o.x, z: o.z, r: 1.25 }); interests.push({ x: o.x, z: o.z, r: 1.3 }); return [o.x, 0, o.z, rand() * TAU, 1, 1, 1]; }));
    if (S.deer) {                                              // 사슴 우리: 둥근 나무 울타리 안에 꽃사슴 일곱 마리
      const o = S.deer, rx = 8.4, rz = 6.6, n = 19, fl = [], da = [], db = [];
      for (let i = 0; i < n; i++) {
        const a0 = i / n * TAU, a1 = (i + 1) / n * TAU, x0 = o.x + rx * Math.cos(a0), z0 = o.z + rz * Math.sin(a0), x1 = o.x + rx * Math.cos(a1), z1 = o.z + rz * Math.sin(a1), L = Math.hypot(x1 - x0, z1 - z0);
        fl.push([(x0 + x1) / 2, 0, (z0 + z1) / 2, Math.atan2(-(z1 - z0), x1 - x0), L / 2.5 * 1.02, 1, 1]);
        colliders.push({ x: x0, z: z0, r: 0.95 }, { x: (x0 + x1) / 2, z: (z0 + z1) / 2, r: 0.95 });
      }
      kit.scatter('fence', fl);
      for (let i = 0; i < 7; i++) { const a = i * 0.9 + rand(), d = 0.25 + rand() * 0.55, sc = 0.85 + rand() * 0.3; (i % 2 ? da : db).push([o.x + rx * d * Math.cos(a), 0, o.z + rz * d * Math.sin(a), rand() * TAU, sc, sc, sc]); }
      kit.scatter('deer_a', da); kit.scatter('deer_b', db);
      interests.push({ x: o.x + rx + 1.2, z: o.z, r: 1.2 }, { x: o.x, z: o.z + rz + 1.2, r: 1.2 });
    }
    // 언덕: 꼭대기에 쉼터, 둘레에 억새 (한강 꾸미기의 파고라와 갈대 모델을 함께 쓴다)
    if (S.rest) { hk.place('pergola', S.rest.x, 0, S.rest.z, face(S.rest), 1); colliders.push({ x: S.rest.x, z: S.rest.z, r: 1.6 }); }
    const reedL = [];
    for (let i = 0; i < 90; i++) {
      const a = rand() * TAU, d = 3 + rand() * HK.hr * 0.8, x = HK.hx + Math.cos(a) * d, z = HK.hz + Math.sin(a) * d, sc = 0.7 + rand() * 0.6;
      if (Math.abs(x) < W / 2 && Math.abs(z) < D / 2 && free(x, z, 0.4)) reedL.push([x, 0, z, rand() * TAU, sc, sc * (0.8 + rand() * 0.5), sc]);
    }
    hk.scatter('reeds', reedL, false);
    kit.place('towers', W / 2 + 240, 0, -D / 2 - 250, -0.6, 1, false);
  };
}

/* 해운대 꾸미기: 포토존 글자, 인명구조 망루, 비치발리볼장, 서핑보드 거치대, 바다 위 요트와 부표,
   서쪽 끝의 동백섬(전망 건물과 등대), 동쪽 끝의 달맞이언덕, 멀리 보이는 현수교. Blender 로 만든 모델(assets/models/haeundae/)을 쓴다 */
function planHaeundae(P, free, keep) {
  const W = P.w, dir = P.seaDir || 1, kit = propKit('assets/models/haeundae/');
  // 모래사장 위의 자리: x 에서 길가(0)부터 물가(1)까지의 비율 f
  const at = (x, f) => { const v = dir * P.pathZ(x) + P.vergeAt(x); return { x, z: dir * (v + f * (P.shoreAt(x) - v)) }; };
  const S = {
    sign: at(clamp(START.x + (Math.sin(START.heading) >= 0 ? 34 : -34), -W / 2 + 12, W / 2 - 12), 0.14),
    guards: [-0.65, -0.2, 0.26, 0.72].map((k) => at(k * W / 2, 0.8)),
    courts: [-80 / 230, 110 / 230].map((k) => at(k * W / 2, 0.5)),
    racks: [-0.82, -0.09, 0.65].map((k) => at(k * W / 2, 0.07)),
  };
  keep.push({ x: S.sign.x, z: S.sign.z, r: 7 });
  return () => {
    const toLand = dir > 0 ? Math.PI : 0, toSea = dir > 0 ? 0 : Math.PI;
    kit.place('sign', S.sign.x, 0, S.sign.z, toLand, 1);                                  // 길에서 글자가 바로 읽히게
    for (let j = -2; j <= 2; j++) colliders.push({ x: S.sign.x + j * 3.1, z: S.sign.z, r: 1.3 });
    S.guards.forEach((o) => { kit.place('lifeguard', o.x, 0, o.z, toSea, 1); colliders.push({ x: o.x, z: o.z, r: 1.7 }); });
    S.courts.forEach((o) => { kit.place('volleyball', o.x, 0, o.z, 0, 1); colliders.push({ x: o.x, z: o.z - 4.6, r: 0.35 }, { x: o.x, z: o.z + 4.6, r: 0.35 }, { x: o.x + 0.9, z: o.z + dir * 5.4, r: 0.6 }); });
    S.racks.forEach((o) => { kit.place('surfrack', o.x, 0, o.z, toLand, 1); colliders.push({ x: o.x - 0.8, z: o.z, r: 0.9 }, { x: o.x + 0.8, z: o.z, r: 0.9 }); interests.push({ x: o.x, z: o.z - dir * 1.3, r: 0.8 }); });
    // 바다: 요트 다섯 척, 수영 구역을 알리는 부표 줄
    const yachts = [];
    for (let i = 0; i < 5; i++) { const sc = 1 + rand() * 0.5; yachts.push([-W * 0.42 + i * W * 0.21 + rand() * 30, 0.05, dir * (P.shore + 70 + rand() * 120), rand() * TAU, sc, sc, sc]); }
    kit.scatter('yacht', yachts, false);
    const bn = Math.floor((W + 120) / 12), buoys = new THREE.InstancedMesh(new THREE.SphereGeometry(0.42, 10, 8), mat(0xf26a1b, { roughness: 0.5 }), bn), m4 = new THREE.Matrix4();
    for (let i = 0; i < bn; i++) { const x = -W / 2 - 60 + i * 12; buoys.setMatrixAt(i, m4.makeTranslation(x, 0.12, dir * (P.shoreAt(x) + 34))); }
    buoys.frustumCulled = false; scene.add(buoys);
    // 멀리: 서쪽 끝 동백섬, 동쪽 끝 달맞이언덕, 바다 건너 현수교
    kit.place('dongbaek', -W / 2 - 176, 0, dir * (P.shore + 14), dir > 0 ? 0 : Math.PI, 1, false);
    kit.place('dalmaji', W / 2 + 330, 0, -dir * 20, dir > 0 ? 0 : Math.PI, 1, false);
    kit.place('bridge', -W / 2 - 430, 0, dir * (P.shore + 560), 0.4, 1, false);
  };
}

/* 아파트 단지 꾸미기: 길 양쪽으로 늘어선 아파트 동, 놀이터, 작은 공원(정자와 작은 연못, 피크닉 탁자),
   운동기구와 자전거 거치대, 길가 생울타리, 들머리 안내석. 소품은 Blender 로 만든 모델을 쓴다
   (assets/models/apt/, 정자·운동기구 등은 한강 묶음, 놀이터·피크닉 탁자는 서울숲 묶음에서 가져온다). */
function planApt(P, free, keep) {
  const W = P.w, D = P.d, pathZ = P.pathZ, pathS = P.pathS;
  const kit = propKit('assets/models/apt/'), hk = propKit('assets/models/hangang/'), sk = propKit('assets/models/seoulforest/');
  const arand = seeded(60911);
  const at = (x, side, off) => {                                 // 길에서 옆으로 off 만큼 떨어진 자리
    const sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
    return { x: x + nx * side * off, z: pathZ(x) + nz * side * off, s: side };
  };
  const S = { towers: [], play: at(-W * 0.26, -1, 17), park: at(W * 0.2, 1, 19), gym: at(-W * 0.02, 1, 13), store: at(W * 0.42, -1, 16) };
  // 아파트 동: 길 양쪽에 앞줄, 그 뒤로 둘째 줄과 멀리 셋째 줄까지 세워 단지처럼 보이게 한다
  const ROWS = [{ step: 24, off: 24, jit: 3, front: true }, { step: 27, off: 47, jit: 5, shift: 13 }, { step: 32, off: 72, jit: 6, shift: 7, far: true }];
  ROWS.forEach((row, ri) => {
    for (let x = -W / 2 + 14 + (row.shift || 0), i = 0; x <= W / 2 - 10; x += row.step, i++) {
      [-1, 1].forEach((side, j) => {
        const o = at(x + (j ? row.step / 2 : 0), side, row.off + (i % 2) * row.jit);
        o.kind = (i + j + ri) % 2 ? 'tower_b' : 'tower_a';
        o.far = !!row.far;
        if (row.front && [S.play, S.park, S.gym, S.store].some((q, qi) => Math.hypot(q.x - o.x, q.z - o.z) < [16, 20, 12, 12][qi])) return;   // 앞줄만 놀이터·공원 자리를 비운다
        if (S.towers.some((t) => Math.hypot(t.x - o.x, t.z - o.z) < 19)) return;
        S.towers.push(o);
      });
    }
  });
  [S.play, S.park, S.gym, S.store].forEach((o, i) => keep.push({ x: o.x, z: o.z, r: [9, 11, 5, 5][i] }));
  S.towers.forEach((o) => {                                      // 동 자리와, 길에서 앞줄 동까지 트인 앞마당
    keep.push({ x: o.x, z: o.z, r: 13 });
    if (o.far) return;
    const base = at(o.x, o.s, 5);
    for (let t = 0.3; t < 0.95; t += 0.3) keep.push({ x: base.x + (o.x - base.x) * t, z: base.z + (o.z - base.z) * t, r: 7 });
  });
  warpZone({ x: S.park.x, z: S.park.z, r: 12, e0: 1, e1: 8, hc: 0 });
  warpZone({ x: S.play.x, z: S.play.z, r: 9, e0: 1, e1: 7, hc: 0 });
  return () => {
    const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), p = new THREE.Vector3(), s = new THREE.Vector3(), col = new THREE.Color(), e3 = new THREE.Euler();
    // 아파트 동: 현관이 길을 보도록 돌려 세운다
    const byKind = { tower_a: [], tower_b: [] };
    S.towers.forEach((o) => {
      byKind[o.kind].push([o.x, 0, o.z, (o.s > 0 ? 0 : Math.PI) + (o.far ? (arand() - 0.5) * 0.3 : 0), 1, 1, 1]);
      if (Math.abs(o.z) < D / 2 + 30) { for (let a = -1; a <= 1; a++) for (let b = -1; b <= 1; b++) colliders.push({ x: o.x + a * 5, z: o.z + b * 4, r: 3.4 }); }
    });
    Object.keys(byKind).forEach((k) => { if (byKind[k].length) kit.scatter(k, byKind[k]); });
    // 놀이터: 모래밭 턱과 놀이기구, 벤치가 있는 자리
    kit.place('sandbox', S.play.x, 0, S.play.z, arand() * 0.4, 1);
    sk.place('playground', S.play.x + 5.5, 0, S.play.z + 1.5, S.play.s > 0 ? Math.PI : 0, 1);
    colliders.push({ x: S.play.x + 5.5, z: S.play.z + 1.5, r: 3.2 }, { x: S.play.x - 3.4, z: S.play.z, r: 0.3 }, { x: S.play.x + 3.4, z: S.play.z, r: 0.3 });
    interests.push({ x: S.play.x, z: S.play.z, r: 2.6 });
    // 작은 공원: 정자, 피크닉 탁자, 작은 연못
    hk.place('pavilion', S.park.x - 6, 0, S.park.z - 4, arand() * TAU, 1);
    colliders.push({ x: S.park.x - 6, z: S.park.z - 4, r: 2.6 });
    sk.scatter('picnic', [[S.park.x + 6, 0, S.park.z - 5, 0.4, 1, 1, 1], [S.park.x + 8.5, 0, S.park.z - 1.5, -0.5, 1, 1, 1]]);
    colliders.push({ x: S.park.x + 6, z: S.park.z - 5, r: 1.4 }, { x: S.park.x + 8.5, z: S.park.z - 1.5, r: 1.4 });
    const PR = 5.2, px = S.park.x, pz = S.park.z + 4;
    const water = new THREE.Mesh(new THREE.CircleGeometry(PR, 40), waterMat);
    water.rotation.x = -Math.PI / 2; water.position.set(px, 0.06, pz); scene.add(water);
    const rimTex = TEX.stone(PR * 1.5, 1);
    const rim = new THREE.Mesh(new THREE.TorusGeometry(PR + 0.22, 0.28, 6, 44), new THREE.MeshStandardMaterial({ map: rimTex, bumpMap: rimTex, bumpScale: 2, roughness: 0.95 }));
    rim.rotation.x = Math.PI / 2; rim.position.set(px, 0.06, pz); rim.receiveShadow = true; rim.castShadow = true; scene.add(rim);
    if (WARP) { vertMode(water); vertMode(rim); }
    for (let i = 0; i < 16; i++) { const a = i / 16 * TAU; colliders.push({ x: px + Math.cos(a) * (PR + 0.3), z: pz + Math.sin(a) * (PR + 0.3), r: 1.1 }); }
    const reeds = [];
    for (let i = 0; i < 22; i++) {
      const a = arand() * TAU, r = PR + 0.8 + arand() * 1.3, sc = 0.7 + arand() * 0.7;
      reeds.push([px + Math.cos(a) * r, 0, pz + Math.sin(a) * r, arand() * TAU, sc, sc, sc]);
    }
    hk.scatter('reeds', reeds, false);
    interests.push({ x: px, z: pz - PR - 1, r: 2 });
    // 운동기구와 자전거 거치대, 관리사무소 자리의 작은 건물
    hk.place('gym', S.gym.x, 0, S.gym.z, S.gym.s > 0 ? Math.PI : 0, 1);
    colliders.push({ x: S.gym.x, z: S.gym.z, r: 2.2 });
    hk.place('store', S.store.x, 0, S.store.z, S.store.s > 0 ? Math.PI : 0, 1);
    colliders.push({ x: S.store.x, z: S.store.z, r: 2.8 });
    const bikes = [];
    S.towers.filter((o, i) => i % 3 === 0).forEach((o) => {
      const b = at(o.x + 6, o.s, 34 + 8 * o.s * 0 - 12);
      bikes.push([b.x, 0, b.z, o.s > 0 ? Math.PI : 0, 1, 1, 1]);
      colliders.push({ x: b.x, z: b.z, r: 1.3 });
    });
    hk.scatter('bikes', bikes);
    // 길가 생울타리
    const hedges = [];
    for (let x = -W / 2 + 6; x < W / 2 - 6; x += 2.45) {
      [-1, 1].forEach((side) => {
        const o = at(x, side, 3.5);
        if (Math.abs(o.z) > D / 2 - 2) return;
        if (colliders.some((c) => Math.hypot(c.x - o.x, c.z - o.z) < c.r + 1.4)) return;
        if (Math.hypot(o.x - S.play.x, o.z - S.play.z) < 11 || Math.hypot(o.x - S.park.x, o.z - S.park.z) < 13) return;
        if (openSpot(o.x, o.z, 0.8)) return;                   // 카페·상점 들어가는 길목
        hedges.push([o.x, 0, o.z, Math.atan(pathS(x)), 1, 0.9 + arand() * 0.25, 1]);
        colliders.push({ x: o.x, z: o.z, r: 0.75 }); interests.push({ x: o.x, z: o.z, r: 0.8 });
      });
    }
    kit.scatter('hedge', hedges);
    // 들머리 안내석
    const g = at(clamp(START.x + (Math.sin(START.heading) >= 0 ? -14 : 14), -W / 2 + 6, W / 2 - 6), 1, 4.6);
    kit.place('gatestone', g.x, 0, g.z, Math.atan(pathS(g.x)) + Math.PI, 1);
    colliders.push({ x: g.x, z: g.z, r: 1.7 });
  };
}

/* 자리 목록에 참나무를 심는다 (Tripo 모델. 가을이면 단풍 무늬). list: [x, y, z, 방향, 가로배율, 세로배율, 깊이배율] */
function treeBand(list, autumn) {
  if (!list.length) return;
  const brand = seeded(50733), items = [];
  list.forEach((t, i) => {
    const sz = OAK_SIZE[i % 2 ? 'tall' : 'round'];
    items.push({ x: t[0], y: t[1], z: t[2], ry: t[3], sx: sz[0] * t[4], sy: sz[1] * t[5], sz: sz[0] * t[6],
      c: autumn ? natTint(0.86 + brand() * 0.26, -0.15 + brand() * 0.5) : natTint(0.9 + brand() * 0.22, -0.1 + brand() * 0.32) });
  });
  natureField('oak', items, { range: [34, 105, 280], shadow: 1, autumn });
}

/* 동물원 꾸미기: 길 양쪽의 전시장(철망 울타리, 흙바닥, 바위 턱, 안내판, 동물), 길가의 잎 모양 아치 가로등과
   밧줄 난간, 들머리의 나무 아치. 소품은 Blender 로 만든 모델(assets/models/zoo/*.glb)을 쓴다. */
function planZoo(P, free, keep) {
  const W = P.w, D = P.d, kit = propKit('assets/models/zoo/'), pathZ = P.pathZ, pathS = P.pathS;
  const zrand = seeded(50731);                                   // 동물원만의 제비뽑기 (다른 자리들이 밀리지 않게)
  // 전시장: 길 양쪽에 번갈아 둔다. k 는 동서 위치(-1~1), side 는 -1 북 / +1 남
  const PENS = [
    { k: -0.66, side: -1, w: 30, d: 19, kind: 'giraffe' },
    { k: -0.2, side: 1, w: 26, d: 17, kind: 'zebra' },
    { k: 0.3, side: -1, w: 24, d: 15, kind: 'flamingo' },
    { k: 0.72, side: 1, w: 22, d: 14, kind: 'zebra' },
  ];
  PENS.forEach((pen) => {
    pen.x = clamp(pen.k * W / 2, -W / 2 + pen.w / 2 + 4, W / 2 - pen.w / 2 - 4);
    pen.front = pathZ(pen.x) + pen.side * 6.2;                   // 길에서 6.2m 떨어진 울타리
    pen.z = pen.front + pen.side * pen.d / 2;
    keep.push({ x: pen.x, z: pen.z, r: Math.max(pen.w, pen.d) / 2 + 1 });
    warpZone({ x: pen.x, z: pen.z, hx: pen.w / 2, hz: pen.d / 2, e0: 1, e1: 8, hc: 0 });      // 전시장 바닥은 평평하게
  });
  const gx = clamp(START.x + (Math.sin(START.heading) >= 0 ? -16 : 16), -W / 2 + 6, W / 2 - 6);
  keep.push({ x: gx, z: pathZ(gx), r: 4 });
  return () => {
    const soilT = TEX.soil(1, 1);
    // 전시장 바닥: 가장자리가 풀밭에 번지는 흙바닥
    const penFloor = (pen) => {
      const m = new THREE.MeshStandardMaterial({ map: TEX.soil(pen.w / 5, pen.d / 5), roughness: 0.95,
        alphaMap: edgeAlpha(1, pen.w / 5, 1), transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -2 });
      groundShade(m, 0.12, 0.1);
      const g = new THREE.Mesh(new THREE.PlaneGeometry(pen.w, pen.d, WARP ? Math.ceil(pen.w / 2) : 1, WARP ? Math.ceil(pen.d / 2) : 1), m);
      g.rotation.x = -Math.PI / 2; g.position.set(pen.x, 0.02, pen.z); g.receiveShadow = true; g.frustumCulled = false;
      scene.add(g); if (WARP) vertMode(g);
    };
    const fences = [], lamps = [], rails = [], ledges = [], animals = { giraffe_a: [], giraffe_b: [], zebra: [], flamingo_a: [], flamingo_b: [] };
    PENS.forEach((pen) => {
      penFloor(pen);
      const face = pen.side > 0 ? 0 : Math.PI;                   // 울타리가 길을 보는 방향
      const n = Math.max(3, Math.round(pen.w / 3));
      for (let i = 0; i < n; i++) {                              // 길 쪽 울타리 한 줄
        const x = pen.x - pen.w / 2 + 1.5 + i * 3;
        fences.push([x, 0, pen.front, face, 1, 1, 1]);
        colliders.push({ x: x, z: pen.front, r: 1.6 });
      }
      for (let sx = -1; sx <= 1; sx += 2) {                      // 옆면 울타리 (앞쪽 절반만)
        const m = Math.max(2, Math.round(pen.d / 6));
        for (let i = 0; i < m; i++) {
          const z = pen.front + pen.side * (1.5 + i * 3);
          fences.push([pen.x + sx * pen.w / 2, 0, z, Math.PI / 2, 1, 1, 1]);
          colliders.push({ x: pen.x + sx * pen.w / 2, z: z, r: 1.6 });
        }
      }
      kit.place('sign', pen.x + 3.4, 0, pen.front - pen.side * 1.1, face, 1);      // 안내판은 길 쪽에
      colliders.push({ x: pen.x + 3.4, z: pen.front - pen.side * 1.1, r: 0.9 });
      for (let i = 0; i < 3; i++) {                              // 바위 턱
        const a = zrand() * TAU, r = (0.2 + zrand() * 0.3) * Math.min(pen.w, pen.d);
        ledges.push([pen.x + Math.cos(a) * r, 0, pen.z + Math.sin(a) * r * 0.6, zrand() * TAU, 1 + zrand() * 0.8, 0.8 + zrand() * 0.6, 1 + zrand() * 0.7]);
      }
      const look = pen.side > 0 ? Math.PI : 0;                   // 길 쪽을 바라보는 동물
      if (pen.kind === 'giraffe') {
        animals.giraffe_a.push([pen.x - 4, 0, pen.z + pen.side * 1.5, look + 0.4, 1, 1, 1]);
        animals.giraffe_b.push([pen.x + 4.5, 0, pen.z - pen.side * 2, look - 0.6, 0.95, 0.95, 0.95]);
      } else if (pen.kind === 'zebra') {
        for (let i = 0; i < 3; i++) {
          animals.zebra.push([pen.x - 5 + i * 5 + zrand() * 2, 0, pen.z + (zrand() - 0.5) * pen.d * 0.5, look + (zrand() - 0.5) * 1.6, 1, 1, 1]);
        }
      } else {
        for (let i = 0; i < 9; i++) {                            // 홍학 떼
          const a = zrand() * TAU, r = zrand() * Math.min(pen.w, pen.d) * 0.33;
          animals[zrand() < 0.5 ? 'flamingo_a' : 'flamingo_b'].push([pen.x + Math.cos(a) * r, 0, pen.z + Math.sin(a) * r * 0.7, zrand() * TAU, 1, 1, 1]);
        }
      }
      interests.push({ x: pen.x, z: pen.front - pen.side * 1.4, r: 2.2 });          // 강아지가 냄새 맡는 자리
    });
    // 길가: 잎 모양 아치 가로등 (양쪽 번갈아), 밧줄 난간 (전시장이 없는 쪽)
    for (let x = -W / 2 + 10, i = 0; x < W / 2 - 6; x += 17, i++) {
      const side = i % 2 ? 1 : -1, sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
      const px = x + nx * side * 4.0, pz = pathZ(x) + nz * side * 4.0;
      if (PENS.some((pen) => Math.abs(pen.x - px) < pen.w / 2 + 1 && Math.abs(pen.z - pz) < pen.d / 2 + 1)) continue;
      lamps.push([px, 0, pz, side > 0 ? 0 : Math.PI, 1, 1, 1]);
      colliders.push({ x: px, z: pz, r: 0.45 });
    }
    for (let x = -W / 2 + 8, i = 0; x < W / 2 - 4; x += 2.4, i++) {
      const side = (Math.floor(x / 24) % 2) ? 1 : -1, sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
      const px = x + nx * side * 3.3, pz = pathZ(x) + nz * side * 3.3;
      if (PENS.some((pen) => Math.abs(pen.x - px) < pen.w / 2 + 2 && Math.abs(pen.z - pz) < pen.d / 2 + 2)) continue;
      rails.push([px, 0, pz, Math.atan(sl), 1, 1, 1]);
    }
    kit.scatter('fence', fences);
    kit.scatter('lamp_arch', lamps);
    kit.scatter('rope_rail', rails);
    kit.scatter('ledge_a', ledges.filter((t, i) => i % 2 === 0));
    kit.scatter('ledge_b', ledges.filter((t, i) => i % 2 === 1));
    Object.keys(animals).forEach((k) => { if (animals[k].length) kit.scatter(k, animals[k]); });
    animals.giraffe_a.concat(animals.giraffe_b, animals.zebra).forEach((t) => colliders.push({ x: t[0], z: t[2], r: 1.1 }));
    // 길가 식재 띠: 길과 울타리 사이를 덤불과 억새로 채운다
    const e3 = new THREE.Euler(), m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), p = new THREE.Vector3(), s = new THREE.Vector3(), col = new THREE.Color();
    const bushItems = [[], []];                                  // [푸른 것, 누런 것]
    let bn = 0;
    for (let t = 0; t < 2400 && bn < 560; t++) {
      const x = -W / 2 + zrand() * W, side = zrand() < 0.5 ? -1 : 1;
      const sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl, off = side * (4.6 + zrand() * zrand() * 9);
      const px = x + nx * off, pz = pathZ(x) + nz * off;
      if (Math.abs(pz) > D / 2 - 2) continue;
      if (PENS.some((pen) => Math.abs(pen.x - px) < pen.w / 2 + 0.6 && Math.abs(pen.z - pz) < pen.d / 2 + 0.6)) continue;
      if (colliders.some((c) => Math.hypot(c.x - px, c.z - pz) < c.r + 0.7)) continue;
      const sc = 0.7 + zrand() * 0.8;
      const ry = zrand() * TAU, hv = 0.8 + zrand() * 0.6;
      const dry = zrand() >= 0.28, c1 = zrand(), c2 = zrand();   // 푸른 풀 28%, 나머지는 누런 풀 (예전과 같은 제비뽑기 횟수)
      if (dry) zrand();
      bushItems[dry ? 1 : 0].push(bushItem(px, pz, sc, ry, 0.86 + c1 * 0.26, -0.1 + c2 * 0.3, hv));
      colliders.push({ x: px, z: pz, r: 0.45 * sc }); interests.push({ x: px, z: pz, r: 0.5 * sc });
      bn++;
    }
    natureField('grass', bushItems[0], { range: [14, 40, 120], shadow: 1, near: 10 });
    natureField('grass', bushItems[1], { range: [14, 40, 120], shadow: 1, near: 10, autumn: true });
    // 전시장 뒤: 나무를 빽빽하게 세워 바깥이 비어 보이지 않게
    const back = [];
    PENS.forEach((pen) => {
      for (let i = 0; i < 26; i++) {
        const x = pen.x - pen.w / 2 - 4 + zrand() * (pen.w + 8);
        const z = pen.z + pen.side * (pen.d / 2 + 1.5 + zrand() * 10);
        if (Math.abs(z) > D / 2 + 14) continue;
        const sc = 0.9 + zrand() * 0.8;
        back.push([x, 0, z, zrand() * TAU, sc, sc * (0.9 + zrand() * 0.3), sc]);
      }
    });
    treeBand(back, P.season === 'autumn');
    // 들머리 아치
    kit.place('gate', gx, 0, pathZ(gx), Math.atan(pathS(gx)), 1);
    colliders.push({ x: gx + Math.cos(Math.atan(pathS(gx))) * 2.6, z: pathZ(gx) + 2.6 * pathS(gx) / Math.hypot(1, pathS(gx)), r: 0.6 });
  };
}

let panoMesh = null, seaFoam = null;
/* 파도: 거품 띠 세 줄이 시간차를 두고 밀려왔다 빠진다 */
function updateSea(t) {
  for (let i = 0; i < turbines.length; i++) turbines[i].hub.rotation.z = t * turbines[i].sp;
  if (!seaFoam) return;
  for (let i = 0; i < seaFoam.lines.length; i++) {
    const k = 0.5 + 0.5 * Math.sin(t * 0.5 + i * 2.4), f = seaFoam.lines[i];   // 0: 빠짐, 1: 밀려옴
    f.position.z = seaFoam.sea * (i * 3.4 - 0.4 - k * (3.6 + i * 1.2));
    f.material.opacity = 0.2 + 0.65 * k;
    f.material.map.offset.x += 0.00012 * (i ? -1 : 1);
  }
  const k0 = 0.5 + 0.5 * Math.sin(t * 0.5);
  seaFoam.swash.position.z = seaFoam.sea * (3.6 - k0 * 3.6);       // 앞쪽 끝이 첫 거품 띠를 따라간다
}
function buildPark(P) {
  const m4 = new THREE.Matrix4(), q = new THREE.Quaternion(), s = new THREE.Vector3(), p = new THREE.Vector3();
  const col = new THREE.Color(), yAxis = new THREE.Vector3(0, 1, 0);
  const W = P.w, D = P.d, a = P.pa, b = P.pb, loader = new THREE.TextureLoader();
  const pond = +P.pond > 0 ? { x: 0, z: 0, r: clamp(+P.pond, 3, Math.min(a, b) - 8) } : null;
  if (pond && P.pondShape === 'mirror') { pond.hx = Math.min(pond.r * 1.6, a - 12); pond.hz = Math.max(3, pond.r * 0.45); }   // 거울연못: 동서로 긴 얕은 네모 연못
  const sea = P.seaDir || 0, shore = P.shore, pathZ = P.pathZ, pathS = P.pathS, shoreAt = P.shoreAt;
  const vergeAt = P.vergeAt;
  const inPond = (x, z, pad) => (sea && z * sea > sea * pathZ(x) + vergeAt(x) + 0.4 - pad) || pond && (pond.hx ? Math.abs(x - pond.x) < pond.hx + pad && Math.abs(z - pond.z) < pond.hz + pad : Math.hypot(x - pond.x, z - pond.z) < pond.r + pad);
  const spurs = [];                                            // 샛길 (자리는 꾸미기 묶음이 정해진 뒤에 고른다)
  const nearSpur = (x, z, pad) => {
    for (let i = 0; i < spurs.length; i++) {
      const pts = spurs[i].pts;
      for (let j = 0; j < pts.length - 1; j++) {
        const ax = pts[j][0], az = pts[j][1], vx = pts[j + 1][0] - ax, vz = pts[j + 1][1] - az, L2 = vx * vx + vz * vz || 1;
        let t = ((x - ax) * vx + (z - az) * vz) / L2; t = t < 0 ? 0 : t > 1 ? 1 : t;
        if (Math.hypot(x - (ax + vx * t), z - (az + vz * t)) < 1.5 + pad) return true;
      }
      const e = pts[pts.length - 1];
      if (spurs[i].plaza && Math.hypot(x - e[0], z - e[1]) < 2.8 + pad) return true;
    }
    return false;
  };
  const onPath = (x, z, pad) => {
    if (spurs.length && nearSpur(x, z, pad)) return true;
    if (P.path === 'straight') return Math.abs(z) < 2.4 + pad;
    if (P.curve) return Math.abs(z - pathZ(x)) < (2.4 + pad) * Math.hypot(1, pathS(x));
    if (!P.loop) return false;
    const k = Math.hypot(x / a, z / b);                       // 타원 위면 1 (구불구불한 둘레길은 그 방향의 loopK)
    return Math.abs(k - P.loopK(Math.atan2(z / b, x / a))) * Math.min(a, b) < (2.4 + pad) * (P.path === 'trail' ? 1.45 : 1);
  };
  const keep = [];                                             // 꾸미기 묶음이 차지한 자리 (나무와 덤불을 심지 않는다)
  openZones.length = 0;                                        // 카페·상점 문 앞 길목
  const free = (x, z, pad) => !onPath(x, z, pad) && !inPond(x, z, pad + 1) && !keep.some((o) => Math.hypot(x - o.x, z - o.z) < o.r + pad) &&
    Math.hypot(x - START.x, z - START.z) > 4 + pad && !(P.objects || []).some((o) => Math.hypot(x - o.x, z - o.z) < (+o.r || 1) + pad + 0.5);
  // 언덕이 있는 배경: 연못과 큰 건물 터는 평평하게 다진다. 자리가 다 정해지면 셰이더에 높낮이를 심는다
  if (HILLS) {
    if (pond) warpZone(pond.hx ? { x: pond.x, z: pond.z, hx: pond.hx + 1, hz: pond.hz + 1, e0: 1, e1: 9, hc: 0 } : { x: pond.x, z: pond.z, r: pond.r + 1, e0: 1, e1: 9, hc: 0 });
    (P.objects || []).filter((o) => +o.r >= 2.5).sort((u, v) => v.r - u.r).slice(0, 24).forEach((o) => warpZone({ x: +o.x || 0, z: +o.z || 0, r: +o.r + 1, e0: 0, e1: 6 }));
  }
  const themeBuild = P.theme === 'seoulforest' ? planSeoulForest(P, free, keep, onPath) : P.theme === 'haeundae' ? planHaeundae(P, free, keep) : P.theme === 'zoo' ? planZoo(P, free, keep) : P.theme === 'apt' ? planApt(P, free, keep) : null;
  // 애견카페 건물은 두지 않는다 (단추로 들어간다)
  // 애견상점 건물도 두지 않는다 (메뉴로 들어간다)
  // 동물병원 건물도 두지 않는다 (단추로 들어간다)
  // 샛길: 큰길에서 갈라져 나가는 좁은 길. 끝에는 작은 쉼터(둥근 마당)가 있기도 하다
  (function planSpurs() {
    const srand = seeded(31771), N = clamp(Math.round((W + D) / 62), 2, 8);
    for (let i = 0; i < N; i++) {
      for (let k = 0; k < 30; k++) {
        const side = srand() < 0.5 ? -1 : 1;
        let sx, sz, aa;
        if (P.loop) {
          const t = srand() * TAU, pt = P.loopPt(t), q2 = P.loopPt(t + 0.002);
          let nx = q2[1] - pt[1], nz = -(q2[0] - pt[0]); const nl = Math.hypot(nx, nz) || 1;
          sx = pt[0]; sz = pt[1]; aa = Math.atan2(nx / nl * side, nz / nl * side);
        } else {
          const x = -W / 2 + 14 + srand() * (W - 28), sl = pathS(x), nl = Math.hypot(1, sl);
          sx = x; sz = pathZ(x); aa = Math.atan2(-sl / nl * side, 1 / nl * side);
        }
        if (spurs.some((o) => Math.hypot(o.pts[0][0] - sx, o.pts[0][1] - sz) < 26)) continue;
        const STEPS = 7, len = 9 + srand() * 13, turn = (srand() - 0.5) * 0.7;
        const pts = []; let cx = sx, cz = sz, ok = true;
        for (let j = 0; j <= STEPS; j++) {
          pts.push([cx, cz]);
          if (j > 1 && (Math.abs(cx) > W / 2 - 3 || Math.abs(cz) > D / 2 - 3 || inPond(cx, cz, 2) ||
              keep.some((o) => Math.hypot(cx - o.x, cz - o.z) < o.r + 1.4) ||
              (P.objects || []).some((o) => Math.hypot(cx - o.x, cz - o.z) < (+o.r || 1) + 2))) { ok = false; break; }
          aa += turn / STEPS; cx += Math.sin(aa) * (len / STEPS); cz += Math.cos(aa) * (len / STEPS);
        }
        if (!ok || pts.length < 5) continue;
        const plaza = srand() < 0.55;
        spurs.push({ pts, plaza });
        for (let j = 1; j < pts.length; j++) keep.push({ x: pts[j][0], z: pts[j][1], r: plaza && j === pts.length - 1 ? 3.2 : 1.9 });
        break;
      }
    }
  })();
  DBG.spurs = spurs.length;
  if (HILLS) warpInstall();
  shopBuild();                                                  // 가게는 땅 높낮이가 정해진 뒤에 짓는다
  vetBuild();

  // 바닥
  const GW = W + 500, GD = D + 500;
  const groundTypes = { grass: () => [TEX.grass(GW / 9, GD / 9), 0xffffff], paving: () => [TEX.paving(GW / 2.4, GD / 2.4), 0xffffff],
    soil: () => [TEX.stone(GW / 5, GD / 5), 0xb9986a], sand: () => [TEX.stone(GW / 6, GD / 6), 0xead9ae] };
  const FOREST = P.theme === 'seoulforest';                      // 얼룩덜룩한 풀밭과 풀어진 길 가장자리는 모든 코스에 쓴다 (숲은 나무 그늘을 더 짙게)
  const AUT = P.season === 'autumn';                              // 가을: 단풍 든 나무와 누런 풀밭
  const gt = (P.ground || 'grass') === 'grass' ? [AUT ? TEX.autumnGrass(GW / 4.5, GD / 4.5) : TEX.forestGrass(GW / 4.5, GD / 4.5), 0xffffff] : (groundTypes[P.ground] || groundTypes.grass)();
  const groundMat = new THREE.MeshStandardMaterial({ map: gt[0], color: gt[1], roughness: 0.95 });
  groundShade(groundMat, 0.16, FOREST ? 0.19 : 0.12);
  if (P.groundImg) {
    loader.load(P.groundImg, (t) => { t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(GW / 8, GD / 8); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = MAX_ANISO; groundMat.map = t; groundMat.color.setHex(0xffffff); groundMat.needsUpdate = true; });
  }
  let ground;
  if (HILLS) {                                                 // 공원 안은 2.5m, 바깥은 성기게 나눈 격자. 셰이더가 꼭짓점마다 높이를 준다
    const axis = (half, inner) => { const o = []; for (let v = -half; v < -inner; v += 22) o.push(v); for (let v = -inner; v < inner; v += 2.5) o.push(v); for (let v = inner; v < half; v += 22) o.push(v); o.push(half); return o; };
    const gxs = axis(GW / 2, W / 2 + 25), gzs = axis(GD / 2, D / 2 + 25), gp = [], gu = [], gn = [], gi = [], NX = gxs.length;
    gzs.forEach((z) => gxs.forEach((x) => {
      const hx = groundY(x + 0.5, z) - groundY(x - 0.5, z), hz = groundY(x, z + 0.5) - groundY(x, z - 0.5), nl = Math.hypot(hx, 1, hz);
      gp.push(x, sea && z * sea > sea * pathZ(x) + vergeAt(x) + 0.3 ? -0.5 : 0, z); gu.push(x / GW + 0.5, 0.5 - z / GD); gn.push(-hx / nl, 1 / nl, -hz / nl);      // 모래사장 밑은 낮춰 둔다
    }));
    for (let j = 0; j < gzs.length - 1; j++) for (let i = 0; i < NX - 1; i++) { const a0 = j * NX + i, c0 = a0 + NX; gi.push(a0, c0, a0 + 1, a0 + 1, c0, c0 + 1); }
    const gg = new THREE.BufferGeometry();
    gg.setAttribute('position', new THREE.Float32BufferAttribute(gp, 3)); gg.setAttribute('uv', new THREE.Float32BufferAttribute(gu, 2)); gg.setAttribute('normal', new THREE.Float32BufferAttribute(gn, 3)); gg.setIndex(gi);
    ground = vertMode(new THREE.Mesh(gg, groundMat)); ground.frustumCulled = false;
  } else { ground = new THREE.Mesh(new THREE.PlaneGeometry(GW, GD), groundMat); ground.rotation.x = -Math.PI / 2; }
  ground.receiveShadow = true; scene.add(ground);

  // 바다: 모래사장, 젖은 모래, 넓은 바다, 밀려왔다 빠지는 파도 거품
  if (sea) {
    const far = 1600, sc = document.createElement('canvas'); sc.width = sc.height = 256;
    const sg = sc.getContext('2d'); const darkSand = P.sand === 'dark'; sg.fillStyle = darkSand ? '#6a665f' : '#ecdcb4'; sg.fillRect(0, 0, 256, 256);
    for (let i = 0; i < 9000; i++) { const v = rand(); sg.fillStyle = darkSand ? (v < 0.5 ? 'rgba(150,146,138,' + (0.2 + rand() * 0.25) + ')' : 'rgba(34,32,30,' + (0.2 + rand() * 0.3) + ')') : v < 0.5 ? 'rgba(255,248,225,' + (0.25 + rand() * 0.3) + ')' : 'rgba(176,150,104,' + (0.12 + rand() * 0.2) + ')'; sg.fillRect(rand() * 256, rand() * 256, 1 + rand() * 1.6, 1 + rand() * 1.6); }
    for (let i = 0; i < 26; i++) { sg.fillStyle = 'rgba(190,165,120,0.10)'; sg.beginPath(); sg.ellipse(rand() * 256, rand() * 256, 14 + rand() * 26, 5 + rand() * 9, rand() * 3, 0, TAU); sg.fill(); }   // 발자국처럼 살짝 팬 자리
    const sandT = new THREE.CanvasTexture(sc); sandT.wrapS = sandT.wrapT = THREE.RepeatWrapping; sandT.repeat.set(GW / 5, (shore + 60) / 5); sandT.colorSpace = THREE.SRGBColorSpace; sandT.anisotropy = MAX_ANISO;
    // 띠: 길(또는 물가)에서 잰 거리 d0 ~ d1. 굽은 길에서는 물가 곡선을 따라간다
    const segN = P.curve || HILLS ? Math.ceil(GW / 3) : 1;
    const strip = (d0, d1, y, mat, fromPath) => {
      const f0 = (x) => sea * (fromPath ? sea * pathZ(x) + vergeAt(x) : shoreAt(x) + d0), f1 = (x) => sea * (shoreAt(x) + d1);
      const m = new THREE.Mesh(ribbonGeo(-GW / 2, GW / 2, segN, f0, f1, y), mat); m.receiveShadow = true; m.frustumCulled = false; scene.add(m);
      return HILLS && mat !== waterMat ? vertMode(m) : m;
    };
    if (HILLS) {                                               // 길가에서 물가 앞까지 내려가는 비탈 + 물가의 평평한 모래
      const sandA = sandT.clone(); sandA.repeat.set(GW / 5, Math.max(2, (shore - 6) / 5)); sandA.needsUpdate = true;
      const sandB = sandT.clone(); sandB.repeat.set(GW / 5, 64 / 5); sandB.needsUpdate = true;
      strip(0, -4, 0.012, new THREE.MeshStandardMaterial({ map: sandA, color: 0xffffff, roughness: 1 }), true);
      strip(-4, 60, 0.012, new THREE.MeshStandardMaterial({ map: sandB, color: 0xffffff, roughness: 1 }));
    } else strip(0, 60, 0.012, new THREE.MeshStandardMaterial({ map: sandT, color: 0xffffff, roughness: 1 }), true);
    strip(-3.5, 60, 0.02, new THREE.MeshStandardMaterial({ color: darkSand ? 0x3a3835 : 0xa48f66, roughness: 0.95, transparent: true, opacity: 0.6 }));   // 젖은 모래
    strip(0, far, 0.05, waterMat).receiveShadow = false;
    // 파도 거품: 가장자리가 들쭉날쭉한 흰 띠
    const fc = document.createElement('canvas'); fc.width = 1024; fc.height = 64;
    const fg = fc.getContext('2d');
    for (let x = 0; x < 1024; x += 3) {
      const e = 30 + Math.sin(x * 0.021) * 9 + Math.sin(x * 0.067 + 1.3) * 6 + rand() * 7, w = 10 + Math.sin(x * 0.013 + 2) * 5 + rand() * 6;
      const gr = fg.createLinearGradient(0, e - w, 0, e + w * 0.5); gr.addColorStop(0, 'rgba(255,255,255,0)'); gr.addColorStop(0.75, 'rgba(255,255,255,0.95)'); gr.addColorStop(1, 'rgba(255,255,255,0)');
      fg.fillStyle = gr; fg.fillRect(x, 0, 3, 64);
    }
    const foamT = new THREE.CanvasTexture(fc); foamT.wrapS = THREE.RepeatWrapping; foamT.repeat.set(GW / 60, 1); foamT.colorSpace = THREE.SRGBColorSpace;
    seaFoam = { sea, shore, lines: [0, 1].map((i) => {
      const f = strip(0, 3.2, 0.07 + i * 0.004, new THREE.MeshBasicMaterial({ map: foamT.clone(), transparent: true, opacity: 0.8, depthWrite: false }));
      f.material.map.offset.x = i * 0.37; f.receiveShadow = false; return f;
    }) };
    // 거품 뒤로 얕게 밀려 올라온 물
    seaFoam.swash = strip(-3, 3, 0.04, new THREE.MeshStandardMaterial({ color: 0x8fc3d2, roughness: 0.15, transparent: true, opacity: 0.45, depthWrite: false }));
    seaFoam.swash.receiveShadow = false;
  }

  // 길: 둘레길(타원) 또는 곧은 길
  const soilPath = P.pathSurface === 'soil';
  const surf = soilPath ? [TEX.soil(1, 1), 0xffffff] : P.pathSurface === 'asphalt' ? [TEX.asphalt(1, 1), 0xffffff] : [TEX.paving(1, 1), 0xffffff];
  const pathMat = new THREE.MeshStandardMaterial({ map: surf[0], color: surf[1], roughness: 0.92, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 });
  const softEdge = soilPath;                                     // 흙길: 가장자리를 그대로 풀밭에 번지게 (u 는 길을 가로질러 0~2)
  if (softEdge) {
    pathMat.alphaMap = edgeAlpha(0, 0.5, 0.05); pathMat.transparent = true; pathMat.depthWrite = false;
    groundShade(pathMat, 0.1, 0.13);
  }
  // 포장된 길(보도블록, 아스팔트): 길보다 넓은 흙 어깨를 밑에 깔아 네모난 가장자리를 가린다
  const GRASSY = (P.ground || 'grass') === 'grass';              // 풀밭 코스에서만 흙 어깨와 잔돌을 둔다 (보도블록 광장 등에는 어울리지 않는다)
  const shoulderMat = soilPath || !GRASSY ? null : (mode, rx, ry) => {
    const m = new THREE.MeshStandardMaterial({ map: TEX.soil(rx, ry), roughness: 0.95, alphaMap: edgeAlpha(mode, mode ? rx : 0.5, mode ? 1 : 0.05), transparent: true, depthWrite: false,
      polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 });
    groundShade(m, 0.1, 0.12);
    return m;
  };
  // 잔돌: 길가에 구르는 작은 돌. 네모난 가장자리를 풀밭에 녹인다 (잔돌만의 제비뽑기를 써서 다른 자리들이 밀리지 않게)
  const edgePebbles = (n, seed, pick) => {
    const pebTex = TEX.stone(1, 1), e3 = new THREE.Euler(), prand = seeded(seed);
    const peb = new THREE.InstancedMesh(new THREE.DodecahedronGeometry(0.17, 1), new THREE.MeshStandardMaterial({ map: pebTex, bumpMap: pebTex, bumpScale: 2, roughness: 1, flatShading: true }), n);
    for (let i = 0; i < n; i++) {
      const pt = pick(prand), sc = 0.45 + prand() * 0.95;
      q.setFromEuler(e3.set(prand() * TAU, prand() * TAU, prand() * TAU));
      peb.setMatrixAt(i, m4.compose(p.set(pt[0], 0.02, pt[1]), q, s.set(sc, sc * (0.6 + prand() * 0.4), sc)));
      peb.setColorAt(i, col.setHSL(0.08 + prand() * 0.04, 0.07 + prand() * 0.1, 0.36 + prand() * 0.24));
    }
    peb.frustumCulled = false; peb.castShadow = true; peb.receiveShadow = true; peb.instanceColor.needsUpdate = true; scene.add(peb); if (WARP) vertMode(peb);
  };
  const HW = softEdge ? 3.15 : 2.3;                             // 길 반너비. 흙길은 가장자리가 풀리므로 조금 넓게 그린다
  const SHW = 3.45;                                             // 흙 어깨 반너비 (포장길 밑)
  const seaSide = sea || 0;                                     // 바다 쪽(+1/-1). 모래사장 위로는 어깨도 잔돌도 두지 않는다
  if (P.loop) {
    const N = P.path === 'trail' ? 360 : 160;
    const COLS = 6;                                             // 길을 가로로도 나눈다: 언덕에서 길이 땅에 묻히지 않게 (꼭짓점마다 높이를 받으므로 두 점만 있으면 가운데가 꺼진다)
    const ribbon = (hwIn, hwOut, y, mat) => {
      const pos = [], uv = [], idx = [];
      let len = 0, px = a, pz = 0;
      for (let i = 0; i <= N; i++) {
        const t = i / N * TAU, pt = P.loopPt(t), q2 = P.loopPt(t + 0.002), x = pt[0], z = pt[1];
        let nx = q2[1] - z, nz = -(q2[0] - x); const nl = Math.hypot(nx, nz); nx /= nl; nz /= nl;      // 바깥쪽 법선
        len += Math.hypot(x - px, z - pz); px = x; pz = z;
        for (let c = 0; c <= COLS; c++) {
          const f = c / COLS * 2 - 1, hw = f < 0 ? hwIn : hwOut;
          pos.push(x + nx * hw * f, y, z + nz * hw * f);
          uv.push(c / COLS * 2, len / 2.4);
        }
        if (i < N) for (let c = 0; c < COLS; c++) { const k = i * (COLS + 1) + c, k2 = k + COLS + 1; idx.push(k, k2, k + 1, k + 1, k2, k2 + 1); }
      }
      const g = new THREE.BufferGeometry();
      g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals();
      const ring = new THREE.Mesh(g, mat); ring.receiveShadow = true; ring.frustumCulled = false; scene.add(ring); if (WARP) vertMode(ring);
    };
    if (shoulderMat) ribbon(SHW, seaSide > 0 ? HW : SHW, 0.028, shoulderMat(0, 1, 1));
    ribbon(HW, HW, 0.03, pathMat);
    if (GRASSY) edgePebbles(210, 70114, (prand) => {
      const t = prand() * TAU, pt = P.loopPt(t), q2 = P.loopPt(t + 0.002);
      let nx = q2[1] - pt[1], nz = -(q2[0] - pt[0]); const nl = Math.hypot(nx, nz) || 1; nx /= nl; nz /= nl;
      const off = (seaSide ? -1 : (prand() < 0.5 ? -1 : 1)) * (2.2 + prand() * 2.6);
      return [pt[0] + nx * off, pt[1] + nz * off];
    });
  } else if (P.curve) {
    const X0 = -W / 2 - 60, X1 = W / 2 + 60, N = Math.ceil((X1 - X0) / 1.5), COLS = 4;
    const ribbon = (hwN, hwP, y, mat) => {
      const pos = [], uv = [], idx = []; let len = 0, px = X0, pz = pathZ(X0);
      for (let i = 0; i <= N; i++) {
        const x = X0 + (X1 - X0) * i / N, z = pathZ(x), sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
        len += Math.hypot(x - px, z - pz); px = x; pz = z;
        for (let c = 0; c <= COLS; c++) {
          const f = c / COLS * 2 - 1, hw = f < 0 ? hwN : hwP;
          pos.push(x + nx * hw * f, y, z + nz * hw * f);
          uv.push(c / COLS * 2, len / 2.4);
        }
        if (i < N) for (let c = 0; c < COLS; c++) { const k = i * (COLS + 1) + c, k2 = k + COLS + 1; idx.push(k, k + 1, k2, k + 1, k2 + 1, k2); }   // 굽은 길은 진행 방향이 반대라 감는 차례도 반대 (뒤집히면 땅이 안 보인다)
      }
      const g = new THREE.BufferGeometry();
      g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals();
      const road = new THREE.Mesh(g, mat); road.receiveShadow = true; road.frustumCulled = false; scene.add(road); if (WARP) vertMode(road);
    };
    if (shoulderMat) ribbon(seaSide < 0 ? HW : SHW, seaSide > 0 ? HW : SHW, 0.028, shoulderMat(0, 1, 1));
    ribbon(HW, HW, 0.03, pathMat);
    if (GRASSY) edgePebbles(240, 70115, (prand) => {
      const x = X0 + (X1 - X0) * prand(), sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
      const off = (seaSide ? -seaSide : (prand() < 0.5 ? -1 : 1)) * (2.3 + prand() * 2.4);
      return [x + nx * off, pathZ(x) + nz * off];
    });
  } else if (P.path === 'straight') {
    surf[0].repeat.set(W / 2.4, 2);
    if (shoulderMat && !seaSide) {
      const sh = new THREE.Mesh(new THREE.PlaneGeometry(W, 6.9, WARP ? Math.ceil(W / 2) : 1, 1), shoulderMat(1, W / 2.4, 2.9));
      sh.rotation.x = -Math.PI / 2; sh.position.y = 0.028; sh.receiveShadow = true; sh.frustumCulled = false; scene.add(sh); if (WARP) vertMode(sh);
    }
    const st = new THREE.Mesh(new THREE.PlaneGeometry(W, 4.6, WARP ? Math.ceil(W / 2) : 1, 1), pathMat); st.rotation.x = -Math.PI / 2; st.position.y = 0.03; st.receiveShadow = true; st.frustumCulled = false; scene.add(st); if (WARP) vertMode(st);
    if (GRASSY) edgePebbles(200, 70116, (prand) => {
      const x = -W / 2 + W * prand(), off = (seaSide ? -seaSide : (prand() < 0.5 ? -1 : 1)) * (2.3 + prand() * 2.4);
      return [x, off];
    });
  }
  // 샛길 바닥: 큰길과 같은 바닥으로, 조금 좁게
  if (spurs.length) {
    const SHW2 = 2.1, HW2 = softEdge ? 1.75 : 1.35;
    const strip2 = (pts, hw, y, mat) => {
      const pos = [], uv = [], idx = [], COLS = 3; let len = 0;
      for (let i = 0; i < pts.length; i++) {
        const a = pts[Math.max(0, i - 1)], b = pts[Math.min(pts.length - 1, i + 1)];
        let dx = b[0] - a[0], dz = b[1] - a[1]; const dl = Math.hypot(dx, dz) || 1; dx /= dl; dz /= dl;
        if (i) len += Math.hypot(pts[i][0] - pts[i - 1][0], pts[i][1] - pts[i - 1][1]);
        const w = hw * (i === pts.length - 1 ? 0.9 : 1);
        for (let c = 0; c <= COLS; c++) {
          const f = c / COLS * 2 - 1;
          pos.push(pts[i][0] - dz * w * f, y, pts[i][1] + dx * w * f);
          uv.push(c / COLS * 2, len / 2.4);
        }
        if (i < pts.length - 1) for (let c = 0; c < COLS; c++) { const k = i * (COLS + 1) + c, k2 = k + COLS + 1; idx.push(k, k + 1, k2, k + 1, k2 + 1, k2); }
      }
      const g = new THREE.BufferGeometry();
      g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3)); g.setAttribute('uv', new THREE.Float32BufferAttribute(uv, 2)); g.setIndex(idx); g.computeVertexNormals();
      const m = new THREE.Mesh(g, mat); m.receiveShadow = true; m.frustumCulled = false; scene.add(m); if (WARP) vertMode(m);
    };
    const plazaMat = new THREE.MeshStandardMaterial({ map: soilPath ? TEX.soil(3, 3) : P.pathSurface === 'asphalt' ? TEX.asphalt(3, 3) : TEX.paving(3, 3),
      roughness: 0.92, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -2 });
    groundShade(plazaMat, 0.1, 0.12);
    const plazaEdge = new THREE.MeshStandardMaterial({ map: TEX.soil(3, 3), roughness: 0.95, alphaMap: edgeAlpha(3, 1, 1), transparent: true, depthWrite: false,
      polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -1 });
    groundShade(plazaEdge, 0.1, 0.12);
    const disc = (c, r, y, mat) => {
      const m = new THREE.Mesh(new THREE.CircleGeometry(r, 30).rotateX(-Math.PI / 2), mat);
      m.position.set(c[0], y, c[1]); m.receiveShadow = true; m.frustumCulled = false; scene.add(m); if (WARP) vertMode(m);
    };
    spurs.forEach((sp) => {
      if (shoulderMat) strip2(sp.pts, SHW2, 0.027, shoulderMat(0, 1, 1));
      strip2(sp.pts, HW2, 0.029, pathMat);
      if (sp.plaza) {
        const e = sp.pts[sp.pts.length - 1];
        disc(e, 3.2, 0.027, plazaEdge);
        disc(e, 2.5, 0.029, soilPath ? plazaEdge : plazaMat);
      }
    });
  }

  // 연못
  if (pond && pond.hx) {
    const water = new THREE.Mesh(new THREE.PlaneGeometry(pond.hx * 2, pond.hz * 2), waterMat); water.rotation.x = -Math.PI / 2; water.position.set(pond.x, 0.06, pond.z); scene.add(water);
    const curbTex = TEX.stone(8, 1), curbMat = new THREE.MeshStandardMaterial({ map: curbTex, color: 0xd9d4cb, roughness: 0.9 });
    [[pond.hx * 2 + 1.6, 0.8, 0, pond.hz + 0.4], [pond.hx * 2 + 1.6, 0.8, 0, -pond.hz - 0.4], [0.8, pond.hz * 2, pond.hx + 0.4, 0], [0.8, pond.hz * 2, -pond.hx - 0.4, 0]].forEach((c) => {
      const curb = block(c[0], 0.22, c[1], curbMat, pond.x + c[2], 0.06, pond.z + c[3]); curb.receiveShadow = true;
    });
    for (let x = -pond.hx; x <= pond.hx; x += 2.2) for (let z = -pond.hz; z <= pond.hz; z += 2.2) colliders.push({ x: pond.x + x, z: pond.z + z, r: 1.7 });
  } else if (pond) {
    const water = new THREE.Mesh(new THREE.CircleGeometry(pond.r, 48), waterMat); water.rotation.x = -Math.PI / 2; water.position.set(pond.x, 0.05, pond.z); scene.add(water);
    const rimTex = TEX.stone(pond.r * 1.5, 1);
    const rim = new THREE.Mesh(new THREE.TorusGeometry(pond.r + 0.25, 0.3, 6, 56), new THREE.MeshStandardMaterial({ map: rimTex, bumpMap: rimTex, bumpScale: 2, roughness: 0.95 }));
    rim.rotation.x = Math.PI / 2; rim.position.set(pond.x, 0.05, pond.z); rim.receiveShadow = true; rim.castShadow = true; scene.add(rim);
    colliders.push({ x: pond.x, z: pond.z, r: pond.r + 0.5 });
  }

  // 길을 따라가는 지점 (벤치, 가로등)
  const along = (i, n, off) => {
    if (P.path === 'straight') { const x = -W / 2 + W * (i + 0.5) / n; return { x, z: off, h: off > 0 ? Math.PI : 0 }; }
    if (P.curve) {                                              // 길의 법선 쪽으로 off 만큼. 바다 쪽 벤치는 바다를 보고 앉는다
      const x = -W / 2 + W * (i + 0.5) / n, sl = pathS(x), nl = Math.hypot(1, sl), nx = -sl / nl, nz = 1 / nl;
      const toSea = sea && off * sea > 0, f = (off > 0 ? -1 : 1) * (toSea ? -1 : 1);
      return { x: x + nx * off, z: pathZ(x) + nz * off, h: Math.atan2(nx * f, nz * f) };
    }
    const t = i / n * TAU + 0.3, pt = P.loopPt(t), q2 = P.loopPt(t + 0.002); let nx = q2[1] - pt[1], nz = -(q2[0] - pt[0]); const nl = Math.hypot(nx, nz); nx /= nl; nz /= nl;
    return { x: pt[0] + nx * off, z: pt[1] + nz * off, h: Math.atan2(-nx, -nz) };
  };
  const benchN = clamp(+P.benches || 0, 0, 40);
  for (let i = 0; i < benchN; i++) {
    const o = cafeAside(along(i, benchN, 3.6), 1.2);                                   // 한 덩어리로 놓는다 (언덕에서 부품이 따로 놀지 않게)
    placeBench(o.x, o.z, o.h, o.h);
  }
  const lampN = clamp(+P.lamps || 0, 0, 60);
  if (lampN) {
    const poles = new THREE.InstancedMesh(new THREE.CylinderGeometry(0.06, 0.09, 4.2, 8), mat(0x3c4a44, { roughness: 0.6 }), lampN);
    const bulbs = new THREE.InstancedMesh(new THREE.SphereGeometry(0.22, 12, 8), lampBulbMat, lampN);
    q.identity(); s.setScalar(1);
    for (let i = 0; i < lampN; i++) {
      const o = cafeAside(along(i + 0.5, lampN, -3.1), 0.6);                 // 애견카페 문 앞은 비켜 세운다
      poles.setMatrixAt(i, m4.compose(p.set(o.x, 2.1, o.z), q, s)); bulbs.setMatrixAt(i, m4.compose(p.set(o.x, 4.3, o.z), q, s));
      lamps.push({ x: o.x, z: o.z }); colliders.push({ x: o.x, z: o.z, r: 0.25 }); interests.push({ x: o.x, z: o.z, r: 0.25 });
    }
    poles.castShadow = true; poles.frustumCulled = false; bulbs.frustumCulled = false; scene.add(poles, bulbs);
    for (let i = 0; i < 4; i++) { const light = new THREE.PointLight(0xffd88a, 0, 30, 1.5); light.position.set(0, 4.1, 0); scene.add(light); lampLights.push(light); }
  }

  // 광고판: 길 양옆에 번갈아 서서 길을 바라본다 (관리자 > 광고판)
  if (ADS.length) {
    const adN = ADS.length;
    for (let i = 0; i < adN; i++) {
      let ao = null;
      for (let k = 0; k < 8; k++) {
        const side = (i + k) % 2 ? 5.8 : -5.8;
        const c2 = cafeAside(along(i + 0.3 + k * 0.07, adN, side), 1.8);
        const edge = Math.abs(c2.x) < W / 2 - 3.2 && Math.abs(c2.z) < D / 2 - 3.2;
        const clear = !lamps.some((l) => Math.hypot(c2.x - l.x, c2.z - l.z) < 4) && !benches.some((bn) => Math.hypot(c2.x - bn.x, c2.z - bn.z) < 4) &&
          !billboards.some((bb) => Math.hypot(c2.x - bb.x, c2.z - bb.z) < 24);
        if (edge && clear && !inPond(c2.x, c2.z, 3) && !onPath(c2.x, c2.z, 2.2) && !keep.some((o2) => Math.hypot(c2.x - o2.x, c2.z - o2.z) < o2.r + 3.2) &&
            Math.hypot(c2.x - START.x, c2.z - START.z) > 7) { ao = c2; break; }
        if (!ao && k === 7) ao = c2;
      }
      placeBillboard(ADS[i], ao.x, ao.z, ao.h);
      keep.push({ x: ao.x, z: ao.z, r: 5 });                                                      // 판 앞쪽도 비워 둔다 (나무에 가리지 않게)
      keep.push({ x: ao.x + Math.sin(ao.h) * 5, z: ao.z + Math.cos(ao.h) * 5, r: 4.5 });
    }
  }

  if (P.theme === 'jeju') buildJeju(P, sea || 1);
  if (themeBuild) themeBuild();

  // 나무: 안쪽에 흩어 심고, 바깥 둘레에는 숲처럼 빽빽하게
  const trees = [], treeN = clamp(+P.trees || 0, 0, 400);
  let guard = 0;
  while (trees.length < treeN && guard++ < 12000) {
    const x = COURSE.x0 + 2 + rand() * (W - 4), z = COURSE.zMin + 2 + rand() * (D - 4);
    if (!free(x, z, 1.2) || trees.some((t) => Math.hypot(t.x - x, t.z - z) < 4.6)) continue;
    const r = rand(); trees.push({ x, z, s: 0.85 + rand() * 0.6, kind: r < 0.5 ? 'round' : r < 0.78 ? 'tall' : 'small', solid: true });
  }
  const per = 2 * (W + D);
  for (let row = 0; row < 3; row++) {
    for (let d0 = 0; d0 < per; d0 += 6.5) {
      const d = d0 + rand() * 3, off = 5 + row * 7 + rand() * 4; let x, z;
      if (d < W) { x = -W / 2 + d; z = -D / 2 - off; } else if (d < W + D) { x = W / 2 + off; z = -D / 2 + (d - W); }
      else if (d < 2 * W + D) { x = W / 2 - (d - W - D); z = D / 2 + off; } else { x = -W / 2 - off; z = D / 2 - (d - 2 * W - D); }
      if (sea && z * sea > -2) continue;                 // 바다 쪽에는 숲을 두르지 않는다
      trees.push({ x, z, s: 1.1 + rand() * 0.9, kind: rand() < 0.6 ? 'round' : 'tall', solid: false });
    }
  }
  const oakSets = [[], []];                                        // [여름 무늬, 가을 무늬]. 제비뽑기 횟수는 예전과 같게 둔다 (뒤에 놓이는 것들의 자리가 바뀌지 않게)
  trees.forEach((t) => {
    const ry = rand() * TAU, hv = rand();
    let c1, c2, c3 = 0, green = true;
    if (AUT) { green = rand() < 0.14; c1 = rand(); c2 = rand(); if (!green) c3 = rand(); }   // 가을: 단풍 든 나무, 드문드문 아직 푸른 나무
    else { c1 = rand(); c2 = rand(); c3 = rand(); }
    const sz = OAK_SIZE[t.kind], aut = AUT && !green;
    oakSets[aut ? 1 : 0].push({ x: t.x, z: t.z, ry, sx: sz[0] * t.s, sy: sz[1] * t.s * (0.92 + hv * 0.22), c: aut ? natTint(0.86 + c1 * 0.26, -0.15 + c2 * 0.5) : natTint(0.9 + c1 * 0.22, -0.1 + c2 * 0.32) });
    if (t.solid) { colliders.push({ x: t.x, z: t.z, r: 0.42 * t.s }); interests.push({ x: t.x, z: t.z, r: 0.42 * t.s }); }
  });
  natureField('oak', oakSets[0], { range: [34, 105, 280], shadow: 1 });
  natureField('oak', oakSets[1], { range: [34, 105, 280], shadow: 1, autumn: true });

  // 덤불 (냄새 맡는 지점)
  const bushPos = [], bushN = clamp(+P.bushes || 0, 0, 700);
  guard = 0;
  while (bushPos.length < bushN && guard++ < 8000) {
    const x = COURSE.x0 + 2 + rand() * (W - 4), z = COURSE.zMin + 2 + rand() * (D - 4);
    if (!free(x, z, 0.8) || trees.some((t) => t.solid && Math.hypot(t.x - x, t.z - z) < 2)) continue;
    bushPos.push({ x, z, s: 0.8 + rand() * 0.5 });
  }
  if (bushPos.length) {
    const sets = [[], []];                                         // [푸른 풀, 누런 풀]
    bushPos.forEach((bp) => {
      const ry = rand() * TAU;
      let c1, c2, c3 = 0, green = true;
      if (AUT) { green = rand() < 0.25; c1 = rand(); c2 = rand(); if (!green) c3 = rand(); }
      else { c1 = rand(); c2 = rand(); }
      sets[AUT && !green ? 1 : 0].push(bushItem(bp.x, bp.z, bp.s, ry, 0.86 + c1 * 0.26, -0.1 + c2 * 0.3));
      colliders.push({ x: bp.x, z: bp.z, r: 0.5 * bp.s }); interests.push({ x: bp.x, z: bp.z, r: 0.55 * bp.s });
    });
    natureField('grass', sets[0], { range: [14, 40, 120], shadow: 1, near: 10 });
    natureField('grass', sets[1], { range: [14, 40, 120], shadow: 1, near: 10, autumn: true });
  }

  // 풀 포기와 꽃 (잔디 바닥일 때)
  if ((P.ground || 'grass') === 'grass' && !P.groundImg) {
    const tuftN = Math.round(clamp(W * D * 0.5, 1500, 16000)), tuftItems = [];     // 풀 덤불 (예전 포기 수에서 7 포기마다 3 포기만 심는다)
    for (let i = 0; i < tuftN; i++) {
      let x = 0, z = 0;
      for (let k = 0; k < 4; k++) { x = COURSE.x0 - 6 + rand() * (W + 12); z = COURSE.zMin - 6 + rand() * (D + 12); if (!onPath(x, z, 0.2) && !inPond(x, z, 0.6)) break; }
      const sc = 0.55 + rand() * 0.6, ry = rand() * TAU, hv = 0.8 + rand() * 0.55, b = 0.86 + rand() * 0.3, w = -0.08 + rand() * 0.3;
      rand();
      if (i % 7 < 3 && !onPath(x, z, 0.2) && !inPond(x, z, 0.6)) tuftItems.push({ x, z, ry, sx: sc, sy: sc * hv, c: natTint(b, w) });     // 길 위, 모래사장·물 위에는 심지 않는다
    }
    natureField('grass', tuftItems, { range: [10, 32, 100], shadow: 0, near: 6, autumn: AUT });
    const frand = seeded(52211), FN = Math.round(clamp(W * D * 0.004, 40, 320));   // 꽃무더기(데이지·호스타) 자리: 길·물·꾸미기 묶음을 피한 잔디밭
    for (let i = 0, g = 0; i < FN && g < FN * 6; g++) {
      const x = COURSE.x0 + 2 + frand() * (W - 4), z = COURSE.zMin + 2 + frand() * (D - 4);
      if (free(x, z, 1.2) && !inPond(x, z, 1.6)) { flowerSpots.push({ x, z }); i++; }
    }
  }
  const flowerN = clamp(+P.flowers || 0, 0, 6000);
  if (flowerN) {
    const flowerColors = AUT ? [0xc2541f, 0xd98c2b, 0xe0b23c, 0x9c3f22, 0xb9772f] : [0xff6f91, 0xffd166, 0xffffff, 0xc77dff, 0xff9f6b];
    const leafGeo = new THREE.CircleGeometry(0.13, 5).rotateX(-Math.PI / 2);                 // 가을에는 바닥에 깔린 낙엽
    const flowers = new THREE.InstancedMesh(AUT ? leafGeo : new THREE.SphereGeometry(0.07, 6, 5), mat(0xffffff, AUT ? { side: THREE.DoubleSide } : undefined), flowerN);
    q.identity(); s.setScalar(1);
    for (let i = 0; i < flowerN; i++) {
      let x = 0, z = 0;
      for (let k = 0; k < 4; k++) { x = COURSE.x0 + rand() * W; z = COURSE.zMin + rand() * D; if (!onPath(x, z, 0.3) && !inPond(x, z, 0.6)) break; }
      if (AUT) { q.setFromAxisAngle(yAxis, rand() * TAU); const sc = 0.7 + rand() * 0.7; s.set(sc, 1, sc); }
      flowers.setMatrixAt(i, m4.compose(p.set(x, onPath(x, z, 0.3) ? -1 : (AUT ? 0.025 : 0.08), z), q, s)); flowers.setColorAt(i, col.setHex(flowerColors[i % flowerColors.length]));
    }
    flowers.frustumCulled = false; flowers.instanceColor.needsUpdate = true; scene.add(flowers);
  }

  // 관리자가 올린 3D 모델 (조형물, 건물, 놀이터 등)
  const protoCache = {};     // 같은 파일은 한 번만 읽고 복제해서 여러 자리에 놓는다 (가로수처럼 많이 놓아도 가볍다)
  (P.objects || []).forEach((o) => {
    const holder = new THREE.Group(); holder.position.set(+o.x || 0, +o.y || 0, +o.z || 0); scene.add(holder);
    const h = clamp(+o.h || 3, 0.1, 400), rot = (+o.rot || 0) * Math.PI / 180;
    if (!protoCache[o.url]) {
      protoCache[o.url] = new Promise((resolve) => {
        gltfLoader().load(o.url, (gltf) => {
          const m = gltf.scene; m.updateMatrixWorld(true);
          const box = new THREE.Box3().setFromObject(m), size = box.getSize(new THREE.Vector3()), c = box.getCenter(new THREE.Vector3());
          m.position.set(-c.x, -box.min.y, -c.z);
          m.traverse((n) => { if (n.isMesh) { n.castShadow = true; n.receiveShadow = true; if (n.material && n.material.transparent) n.material.depthWrite = true; } });
          const unit = new THREE.Group(); unit.add(m);
          resolve({ unit, height: size.y || 1 });
        }, undefined, () => resolve(null));
      });
    }
    protoCache[o.url].then((pr) => {
      if (!pr) return;
      const inst = pr.unit.clone(); inst.scale.setScalar(h / pr.height); inst.rotation.y = rot; holder.add(inst);
    });
    if (+o.r > 0) colliders.push({ x: +o.x || 0, z: +o.z || 0, r: +o.r });
  });

  // 하늘: 360도 사진이 있으면 그것으로, 없으면 기본 하늘과 구름
  if (P.pano) {
    loader.load(P.pano, (t) => {
      t.colorSpace = THREE.SRGBColorSpace;
      panoMesh = new THREE.Mesh(new THREE.SphereGeometry(2400, 48, 24), new THREE.MeshBasicMaterial({ map: t, side: THREE.BackSide, fog: false, depthWrite: false }));
      panoMesh.scale.x = -1; panoMesh.renderOrder = -9; panoMesh.frustumCulled = false; scene.add(panoMesh);
      skyDome.visible = false; applyTime(game.timeOfDay);
    });
  } else {
    const cloudMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.85, fog: false, depthWrite: false });
    const puff = new THREE.SphereGeometry(1, 10, 8);
    for (let i = 0; i < 16; i++) {
      const g = new THREE.Group(), n = 3 + Math.floor(rand() * 3);
      for (let k = 0; k < n; k++) { const c = new THREE.Mesh(puff, cloudMat); c.position.set(k * 9 - n * 4, rand() * 3, rand() * 6); c.scale.set(9 + rand() * 7, 4.5 + rand() * 3, 8 + rand() * 4); g.add(c); }
      const ang = rand() * TAU, rr = 400 + rand() * 700;
      g.position.set(Math.cos(ang) * rr, 150 + rand() * 90, Math.sin(ang) * rr); scene.add(g); clouds.push(g);
    }
    cloudMatRef = cloudMat;
  }
}
/* 자동 걷기가 향할 다음 지점 (만든 배경) */
function parkAutoTarget() {
  if (WORLD.path === 'straight') {
    if (owner.pos.x < COURSE.x0 + 6) game.autoDir = 1; else if (owner.pos.x > COURSE.x1 - 6) game.autoDir = -1;
    return [owner.pos.x + game.autoDir * 5, 0];
  }
  if (WORLD.curve) {
    if (owner.pos.x < COURSE.x0 + 6) game.autoDir = 1; else if (owner.pos.x > COURSE.x1 - 6) game.autoDir = -1;
    const tx = owner.pos.x + game.autoDir * 4;
    return [tx, WORLD.pathZ(tx)];
  }
  return WORLD.loopPt(Math.atan2(owner.pos.z / WORLD.pb, owner.pos.x / WORLD.pa) + game.autoDir * (WORLD.path === 'trail' ? 0.11 : 0.22));
}

function collide(pos, radius) {
  if (cafe.inside) { cafeCollide(pos, radius, radius < 0.3); return; }
  for (let i = 0; i < colliders.length; i++) {
    const c = colliders[i];
    const dx = pos.x - c.x, dz = pos.z - c.z;
    const min = c.r + radius;
    const d2 = dx * dx + dz * dz;
    if (d2 < min * min) {
      const d = Math.sqrt(d2) || 0.0001;
      pos.x = c.x + dx / d * min;
      pos.z = c.z + dz / d * min;
    }
  }
  pos.x = clamp(pos.x, COURSE.x0, COURSE.x1);
  pos.z = clamp(pos.z, COURSE.zMin, COURSE.zMax);
  if (WORLD && WORLD.curve && WORLD.seaDir) {            // 굽은 물가: 물에 몇 걸음까지만
    const lim = WORLD.shoreAt(pos.x) + 2.5;
    if (pos.z * WORLD.seaDir > lim) pos.z = lim * WORLD.seaDir;
  }
}

/* 차량, 가로등 조명, 구름 */
const _tm = new THREE.Matrix4();
let cruiseShip = null;
function updateAmbient(dt) {
  if (cruiseShip) { cruiseShip.position.x += dt * 2.2; if (cruiseShip.position.x > 760) cruiseShip.position.x = -760; }   // 한강 유람선
  if (trafficMesh) {
    for (let i = 0; i < traffic.length; i++) {
      const c = traffic[i];
      c.x += c.v * dt;
      if (c.x > 720) c.x = -720; else if (c.x < -720) c.x = 720;
      trafficMesh.setMatrixAt(i, _tm.makeRotationY(-Math.atan(bendS(c.x, c.z))).setPosition(c.x, 5.95, c.z));
    }
    trafficMesh.instanceMatrix.needsUpdate = true;
  }
  if (WORLD && lampLights.length && lampLights[0].intensity > 0) {
    // 가까운 가로등 몇 개에만 조명을 붙인다
    const near = lamps.slice().sort((u, v) => Math.hypot(u.x - owner.pos.x, u.z - owner.pos.z) - Math.hypot(v.x - owner.pos.x, v.z - owner.pos.z));
    for (let i = 0; i < lampLights.length && i < near.length; i++) lampLights[i].position.set(near[i].x, 4.1 + groundY(near[i].x, near[i].z), near[i].z);
  } else if (lampLights.length && lampLights[0].intensity > 0) {
    const base = Math.round((owner.pos.x - (COURSE.x0 - 14)) / 30) - 2;
    for (let i = 0; i < lampLights.length; i++) {
      const k = clamp(base + i, 0, lamps.length - 1);
      lampLights[i].position.set(lamps[k].x, 4.1 + groundY(lamps[k].x, lamps[k].z), lamps[k].z + bendZ(lamps[k].x, lamps[k].z));
    }
  }
  for (let i = 0; i < clouds.length; i++) {
    clouds[i].position.x += dt * 3;
    if (clouds[i].position.x > 800) clouds[i].position.x = -800;
  }
}

/* 가장 가까운 다리와 거리 */
function nearestBridge() {
  let best = BRIDGES[0], bd = Infinity;
  for (let i = 0; i < BRIDGES.length; i++) {
    const d = Math.abs(owner.pos.x - BRIDGES[i].x);
    if (d < bd) { bd = d; best = BRIDGES[i]; }
  }
  return { bridge: best, dist: bd, under: bd < best.width / 2 + 2 };
}

/* ------------------------------------------------------------------ */
/* 시간대                                                               */
/* ------------------------------------------------------------------ */
const TIMES = {
  day:    { sky: 0x9fd4f5, hemiSky: 0xffffff, hemiGround: 0x6b8f4e, hemi: 0.95, sun: 0xfff4d6, sunI: 1.7, off: [40, 60, 20],  lamp: 0,  bulb: 0.2, cloud: 0xffffff, win: 0, top: 0x3f86d6, horizon: 0xcfe4f2, deep: 0x2a525e, glow: 0.35, spec: 1.0 },
  sunset: { sky: 0xf4b183, hemiSky: 0xffd2a6, hemiGround: 0x5a6b45, hemi: 0.75, sun: 0xff9a55, sunI: 1.5, off: [-70, 24, -14], lamp: 14, bulb: 1.2, cloud: 0xffd9c2, win: 0.25, top: 0x4f67a6, horizon: 0xf7b785, deep: 0x33414c, glow: 1.0, spec: 1.4 },
  night:  { sky: 0x101a33, hemiSky: 0x8fa6d8, hemiGround: 0x1c2a22, hemi: 0.42, sun: 0xaec3ff, sunI: 0.55, off: [30, 55, -30], lamp: 60, bulb: 2.6, cloud: 0x3b4563, win: 0.9, top: 0x060a18, horizon: 0x1a243f, deep: 0x0a121d, glow: 0.12, spec: 0.45 },
};
function applyTime(key) {
  const t = TIMES[key] || TIMES.day;
  scene.background.setHex(t.horizon);
  scene.fog.color.setHex(t.horizon);
  if (panoMesh) panoMesh.material.color.setHex(key === 'night' ? 0x2b3350 : key === 'sunset' ? 0xffc9a0 : 0xffffff);
  const sd = new THREE.Vector3(t.off[0], t.off[1], t.off[2]).normalize();
  skyUniforms.uTop.value.setHex(t.top); skyUniforms.uHorizon.value.setHex(t.horizon);
  // 낮에는 구름 사진 하늘을 쓴다 (360도 사진을 올린 배경은 그 사진이 우선). 예전의 뭉게구름 모형은 쓰지 않는다
  const photoSky = !!daySky && key === 'day' && !panoMesh;
  if (daySky) daySky.visible = photoSky;
  if (photoSky) skyUniforms.uTop.value.setHex(DAY_SKY_TOP);
  for (let i = 0; i < clouds.length; i++) clouds[i].visible = false;
  skyUniforms.uSunDir.value.copy(sd); skyUniforms.uSunColor.value.setHex(t.sun); skyUniforms.uGlow.value = t.glow;
  waterUniforms.uTop.value.setHex(t.top); waterUniforms.uHorizon.value.setHex(t.horizon); waterUniforms.uDeep.value.setHex(t.deep);
  waterUniforms.uSunDir.value.copy(sd); waterUniforms.uSunColor.value.setHex(t.sun); waterUniforms.uSpec.value = t.spec;
  hemi.color.setHex(t.hemiSky); hemi.groundColor.setHex(t.hemiGround); hemi.intensity = t.hemi;
  sun.color.setHex(t.sun); sun.intensity = t.sunI;
  if (TOON) { hemi.intensity = t.hemi * 1.05 + 0.25; sun.intensity = t.sunI * 0.62; hemi.groundColor.lerp(hemi.color, 0.45); }   // 그늘이 어둡게 죽지 않는 밝고 고른 빛
  sunOffset.set(t.off[0], t.off[1], t.off[2]);
  lampLights.forEach((l) => { l.intensity = t.lamp; }); cafe.lampI = t.lamp;
  AD.win = t.win;
  windowMats.forEach((m) => { m.emissiveIntensity = t.win; });
  lampBulbMat.emissiveIntensity = t.bulb;
  if (cloudMatRef) cloudMatRef.color.setHex(t.cloud);
  document.body.style.background = '#' + t.horizon.toString(16).padStart(6, '0');
}

/* ------------------------------------------------------------------ */
/* 보호자 / 강아지 모델                                                  */
/* ------------------------------------------------------------------ */
function shadowAll(g) { g.traverse((o) => { if (o.isMesh) o.castShadow = true; }); }

function buildOwner() {
  const group = new THREE.Group(), rig = new THREE.Group();
  group.add(rig);
  const skin = mat(0xf1c9a5), shirt = mat(0xe8743b), pants = mat(0x34495e), shoe = mat(0x23262b), hair = mat(0x3a2a1e);
  const torso = new THREE.Mesh(new THREE.CapsuleGeometry(0.2, 0.42, 4, 12), shirt); torso.position.y = 1.15;
  const head = new THREE.Mesh(new THREE.SphereGeometry(0.16, 18, 14), skin); head.position.y = 1.62;
  const hairM = new THREE.Mesh(new THREE.SphereGeometry(0.17, 18, 12, 0, TAU, 0, Math.PI * 0.55), hair); hairM.position.y = 1.635;
  rig.add(torso, head, hairM);
  function limb(len, rad, m, x, y) {
    const pivot = new THREE.Group(); pivot.position.set(x, y, 0);
    const c = new THREE.Mesh(new THREE.CapsuleGeometry(rad, len - rad * 2, 4, 8), m); c.position.y = -len / 2;
    pivot.add(c); rig.add(pivot);
    return pivot;
  }
  const legL = limb(0.8, 0.08, pants, 0.1, 0.82), legR = limb(0.8, 0.08, pants, -0.1, 0.82);
  const armL = limb(0.55, 0.06, shirt, 0.27, 1.38), armR = limb(0.55, 0.06, shirt, -0.27, 1.38);
  [legL, legR].forEach((l) => {
    const sh = new THREE.Mesh(new THREE.BoxGeometry(0.13, 0.08, 0.25), shoe); sh.position.set(0, -0.78, 0.05);
    l.add(sh);
  });
  [armL, armR].forEach((a) => {
    const hand = new THREE.Mesh(new THREE.SphereGeometry(0.065, 10, 8), skin); hand.position.y = -0.55;
    a.add(hand);
  });
  shadowAll(group);
  return { group, rig, legL, legR, armL, armR, model: null, anim: null, hand: null, palm: null, fingers: null, thumb: null, pose: null, crouch: 0, crouchWant: false };
}

function buildDogRig(color) {
  const rig = new THREE.Group();
  const base = new THREE.Color(color);
  const fur = mat(base), furDark = mat(base.clone().multiplyScalar(0.78)), dark = mat(0x18181a, { roughness: 0.5 });
  const body = new THREE.Mesh(new THREE.CapsuleGeometry(0.16, 0.4, 4, 12), fur);
  body.rotation.x = Math.PI / 2; body.position.y = 0.36;
  const chest = new THREE.Mesh(new THREE.SphereGeometry(0.175, 14, 10), fur); chest.position.set(0, 0.38, 0.19);
  rig.add(body, chest);

  const head = new THREE.Group(); head.position.set(0, 0.52, 0.34);
  const skull = new THREE.Mesh(new THREE.SphereGeometry(0.15, 16, 12), fur);
  const snout = new THREE.Mesh(new THREE.SphereGeometry(0.08, 12, 10), fur); snout.position.set(0, -0.035, 0.13); snout.scale.set(1, 0.8, 1.25);
  const nose = new THREE.Mesh(new THREE.SphereGeometry(0.028, 8, 6), dark); nose.position.set(0, -0.015, 0.225);
  head.add(skull, snout, nose);
  [-1, 1].forEach((sx) => {
    const eye = new THREE.Mesh(new THREE.SphereGeometry(0.022, 8, 6), dark); eye.position.set(sx * 0.062, 0.04, 0.128);
    const ear = new THREE.Mesh(new THREE.SphereGeometry(0.07, 10, 8), furDark); ear.position.set(sx * 0.14, -0.03, -0.01); ear.scale.set(0.5, 1.35, 0.9);
    head.add(eye, ear);
  });
  rig.add(head);

  const collar = new THREE.Mesh(new THREE.TorusGeometry(0.115, 0.022, 6, 18), mat(0xd9342b, { roughness: 0.5 }));
  collar.position.set(0, 0.45, 0.25); collar.rotation.x = 1.0;
  rig.add(collar);

  const legs = [];
  [[0.095, 0.2], [-0.095, 0.2], [0.095, -0.2], [-0.095, -0.2]].forEach((xz) => {
    const pivot = new THREE.Group(); pivot.position.set(xz[0], 0.3, xz[1]);
    const c = new THREE.Mesh(new THREE.CapsuleGeometry(0.045, 0.21, 4, 8), fur); c.position.y = -0.15;
    pivot.add(c); rig.add(pivot); legs.push(pivot);
  });
  const tail = new THREE.Group(); tail.position.set(0, 0.44, -0.3); tail.rotation.x = -0.7;
  const tailM = new THREE.Mesh(new THREE.CapsuleGeometry(0.035, 0.16, 4, 8), fur); tailM.position.y = 0.11;
  tail.add(tailM); rig.add(tail);
  shadowAll(rig);
  return { rig, head, legs, tail };
}

function loadGlb(url, targetH, rotDeg, holder, done, fail) {
  gltfLoader().load(url, (gltf) => {
    const m = gltf.scene;
    m.updateMatrixWorld(true);
    const box = new THREE.Box3().setFromObject(m);
    const size = box.getSize(new THREE.Vector3());
    m.scale.setScalar(targetH / (size.y || 1));
    m.updateMatrixWorld(true);
    box.setFromObject(m);
    const c = box.getCenter(new THREE.Vector3());
    m.position.x -= c.x; m.position.z -= c.z; m.position.y -= box.min.y;
    m.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.frustumCulled = false; } });
    const wrap = new THREE.Group();
    wrap.rotation.y = (rotDeg || 0) * Math.PI / 180;
    wrap.add(m);
    holder.add(wrap);
    const bones = {};
    m.traverse((o) => { if (o.isBone) bones[o.name] = o; });
    done(wrap, m, gltf.animations || [], bones);
  }, undefined, () => { if (fail) fail(); /* 못 읽으면 쓰던 모델을 그대로 둔다 */ });
}

/* 뼈대 종류별 자세 값
   sit: 몸을 드는 각, 엉덩이를 내리는 비율(다리 길이 대비), 뒷다리 관절 각, 꼬리를 바닥에 눕히는 각
   paw: '손' 할 때 앞다리 각 / collar: 목줄 반지름, 목 뼈에서 머리 쪽으로 올리는 거리(키 대비)
   sniff: 냄새 맡을 때 고개를 더 숙이는 각, neckK / headK: 고개 각을 목과 머리에 나누는 비율
   gaits: 속도에 따라 걷기 -> 속보 -> 습보로 걸음새를 바꾸는 큰 개 */
const RIGS = {
  // 소형견 뼈대 (Hip / L_Thigh / L_Upperarm ...): 속보로 종종걸음
  small: {
    sit: { pitch: 0.85, drop: 0.56, thigh: -0.1, calf: 2.1, foot: -2.3, tail: 0, tailTip: 0 },
    paw: { up: 1.25, mid: 0.35, low: -0.5 }, collar: { r: 0.15, up: 0.05, fwd: 0 }, sniff: 0, neckK: 0.9, headK: 0.6, dip: null, gaits: false,
  },
  // 네발 뼈대 (Spine_n / n_Left_Limb_n / Tail_n): 골든리트리버 같은 중대형견
  quad: {
    sit: { pitch: 0.6, drop: 0.69, thigh: -1.73, calf: 1.78, foot: -0.72, tail: 0.55, tailTip: 0.9 },
    paw: { up: 1.2, mid: 0.2, low: -0.7 }, collar: { r: 0.14, up: 0.15, fwd: 0 }, sniff: 0.3, neckK: 1.0, headK: 0.5,
    dip: { pitch: 0.14, up: 0.8, mid: -1.24, low: 0.44 },   // 앞몸을 낮출 때: 몸 기울기, 앞다리 관절 각
    gaits: true,
  },
};
// 걸음새별로 각 발이 땅을 딛기 시작하는 때 [걷기, 속보, 습보] (한 걸음 주기 = 1)
const FOOTFALL = { HL: [0, 0, 0], FL: [0.25, 0.5, 0.5], HR: [0.5, 0.5, 0.12], FR: [0.75, 1, 0.62] };

/* 강아지 걸음: 애니메이션 클립이 없는 뼈대를 직접 움직인다.
   이동 속도에서 보폭과 걸음 수를 계산하므로 발이 미끄러지지 않는다. */
function setupDogGait(wrap, bones, D = dog) {
  if (D.anim) return;
  const names = Object.keys(bones);
  const B = (n) => bones[n] || null;
  const F = (re) => { const n = names.find((x) => re.test(x)); return n ? bones[n] : null; };
  let S = null;
  if (B('L_Thigh') && B('L_Upperarm')) {
    S = {
      rig: RIGS.small, hip: B('Hip'), pelvis: B('Pelvis'), waist: B('Waist'), chest: B('Spine02') || B('Spine01'), spine: B('Spine02'),
      neck: B('NeckTwist01'), head: B('Head'), tail: [], more: [B('Spine01'), B('NeckTwist02')],
      legs: [
        { up: B('L_Thigh'), mid: B('L_Calf'), low: B('L_Foot') }, { up: B('R_Thigh'), mid: B('R_Calf'), low: B('R_Foot') },
        { up: B('L_Upperarm'), mid: B('L_Forearm'), low: B('L_Hand') }, { up: B('R_Upperarm'), mid: B('R_Forearm'), low: B('R_Hand') },
      ],
    };
  } else if (F(/0_Left_Limb_0$/) && F(/1_Left_Limb_0$/) && F(/Spine_0$/)) {
    // 자동 리깅 결과는 모델마다 이름과 연결이 조금씩 달라서, 이름은 실마리로만 쓰고 뼈의 연결 관계로 다리·목·꼬리를 찾는다
    const isLimb = (bn) => /_Limb_\d+$/.test(bn.name);
    const hasLimb = (bn) => { let f = false; bn.traverse((c) => { if (c !== bn && c.isBone && isLimb(c)) f = true; }); return f; };
    const isMark = (bn) => /(Nose|Muzzle|Snout|Collar|Collar_R)$/i.test(bn.name);       // 자리만 알려 주는 표시 뼈 (코끝, 목줄 자리)
    const firstBone = (bn) => bn.children.filter((c) => c.isBone && !isMark(c))[0] || null;
    const spine0 = F(/Spine_0$/);
    const limb = (i, side) => {
      const ch = names.filter((n) => new RegExp(i + '_' + side + '_Limb_\\d+$').test(n)).sort().map((n) => bones[n]);
      // 어깨 뼈에 이름이 붙지 않은 경우: 이름 없는 부모 뼈가 다리의 첫 마디다
      while (ch.length && ch.length < 4 && ch[0].parent && ch[0].parent.isBone && /^bone_\d+$/.test(ch[0].parent.name)) ch.unshift(ch[0].parent);
      return { up: ch[0], mid: ch[1], low: ch[2], end: ch[3] || null };
    };
    const legs4 = [limb(0, 'Left'), limb(0, 'Right'), limb(1, 'Left'), limb(1, 'Right')];
    // 등뼈: Spine_0 에서 다리가 달리지 않은 Spine 자식을 따라간다. 목은 등뼈에서 갈라져 나온, 다리가 달리지 않은 가지 가운데 가장 앞쪽
    const spines = [spine0]; let neck = null;
    const goesOn = (c) => c.children.some((k) => k.isBone && (/Spine_\d+$/.test(k.name) || (!isLimb(k) && !hasLimb(k))));   // 다리만 달린 뼈는 등뼈가 아니다
    for (let cur = spine0; cur;) {
      const next = cur.children.filter((c) => c.isBone && /Spine_\d+$/.test(c.name) && goesOn(c))[0] || null;
      if (next) spines.push(next);
      cur = next;
    }
    const chest = spines[spines.length - 1];
    const dist2 = (x, y) => x.getWorldPosition(new THREE.Vector3()).distanceTo(y.getWorldPosition(new THREE.Vector3()));
    spines.forEach((sp) => sp.children.forEach((c) => {
      if (!c.isBone || spines.indexOf(c) >= 0 || isLimb(c) || hasLimb(c) || isMark(c) || /Tail/i.test(c.name)) return;
      let t = false; c.traverse((x) => { if (/Tail/i.test(x.name)) t = true; });
      if (t || dist2(c, sp) < 0.02 * D.H) return;
      if (!neck || dist2(c, spine0) > dist2(neck, spine0)) neck = c;
    }));
    const head = neck ? (firstBone(neck) || neck) : null;
    // 꼬리: Tail_0 에서 몸통 쪽으로 거슬러 올라가고, 끝 쪽으로는 자식을 따라 내려간 사슬
    const tail = [], stop = legs4.filter((l) => l.up).map((l) => l.up.parent);
    for (let bn = F(/Tail_0$/); bn && bn.isBone && stop.indexOf(bn) < 0 && spines.indexOf(bn) < 0 && !/Root$/.test(bn.name); bn = bn.parent) tail.unshift(bn);
    for (let bn = F(/Tail_0$/) ? firstBone(F(/Tail_0$/)) : null; bn; bn = firstBone(bn)) tail.push(bn);
    S = {
      rig: RIGS.quad, hip: spine0, waist: spines[1] || null, chest, spine: chest, neck, head, tail, more: spines, legs: legs4,
    };
  }
  if (!S || !S.hip) return;
  const hip = S.hip, chest = S.chest;
  const local = (bn) => D.group.worldToLocal(bn.getWorldPosition(new THREE.Vector3()));
  // 몸통 방향(엉덩이 -> 가슴)을 앞(+z)으로 맞춘다
  if (chest && chest !== hip) {
    D.group.updateMatrixWorld(true);
    const a = local(hip), b = local(chest);
    wrap.rotation.y -= Math.atan2(b.x - a.x, b.z - a.z);
    D.group.updateMatrixWorld(true);
  }
  const legs = S.legs.filter((l) => l.up && l.mid && l.low);
  if (legs.length < 4) return;
  // 앞다리 / 뒷다리, 왼쪽 / 오른쪽은 이름 대신 실제 위치로 가린다
  const zMid = legs.reduce((v, l) => v + local(l.up).z, 0) / legs.length;
  const xMid = legs.reduce((v, l) => v + local(l.up).x, 0) / legs.length;
  legs.forEach((l) => {
    const p = local(l.up);
    l.hind = p.z < zMid; l.left = p.x > xMid;
    l.ph = FOOTFALL[(l.hind ? 'H' : 'F') + (l.left ? 'L' : 'R')];
  });
  // 발끝 뼈와 서 있을 때의 발끝 높이: 자세가 바뀌어도 발이 땅에 잠기지 않게 하는 기준
  const under = (bn, anc) => { for (let x = bn.parent; x; x = x.parent) if (x === anc) return true; return false; };
  legs.forEach((l) => {
    if (!l.end) l.end = l.low.children.filter((c) => c.isBone)[0] || l.low;
    l.inh = under(l.up, hip) ? 1 : 0;        // 엉덩이 뼈를 기울일 때 함께 기우는 다리인지
  });
  const footY = Math.min.apply(null, legs.map((l) => local(l.end).y));
  // 모델의 생김새를 재서 맞춘다: 주둥이 끝(머리 뼈에서 수평으로 가장 먼 점)의 방향과 거리, 목이 가장 가는 곳의 둘레
  let headYaw = 0, muzzle = 0, headMax = 9, collar = S.rig.collar;
  if (S.rig.gaits && S.head) {
    const hp = local(S.head), v = new THREE.Vector3(), pts = [];
    const noseBone = S.head.children.filter((c) => c.isBone && /(Nose|Muzzle|Snout)$/i.test(c.name))[0] || null;   // 코끝 표시 뼈가 있는 모델
    let fwd = 0;
    wrap.traverse((o) => {
      if (!o.isMesh || !o.geometry.attributes.position) return;
      const pa = o.geometry.attributes.position;
      for (let i = 0; i < pa.count; i++) {
        D.group.worldToLocal(v.fromBufferAttribute(pa, i).applyMatrix4(o.matrixWorld));
        pts.push(v.x, v.y, v.z);
        if (v.y < hp.y - D.H * 0.14 || v.z < hp.z - D.H * 0.14) continue;
        const d = Math.hypot(v.x - hp.x, v.z - hp.z);
        if (d > muzzle) { muzzle = d; headYaw = -Math.atan2(v.x - hp.x, v.z - hp.z); }
        if (v.z - hp.z > fwd) fwd = v.z - hp.z;
      }
    });
    if (noseBone) {
      const np = local(noseBone); muzzle = Math.hypot(np.x - hp.x, np.z - hp.z); headYaw = -Math.atan2(np.x - hp.x, np.z - hp.z);
      // 고개를 숙일 수 있는 한도: 얼굴이 가슴 밑으로 말려 들어가지 않을 만큼만 (목이 짧고 머리가 큰 개)
      headMax = clamp(1.26 + Math.atan2(np.y - hp.y, muzzle), 0.8, 1.7) / (S.rig.neckK + S.rig.headK);
    }
    else if (Math.abs(headYaw) > 1.0) { headYaw = 0; muzzle = fwd; }   // 옆으로 너무 벗어난 점은 주둥이가 아니라 귀나 털 뭉치다: 정면으로 가장 나온 점을 주둥이로 본다
    headYaw = Math.abs(headYaw) < 0.12 ? 0 : clamp(headYaw, -0.8, 0.8);   // 고개가 옆으로 돌아간 채 만들어진 모델은 앞을 보게 되돌린다
    // 목줄 자리: 목 선을 따라가며 단면 반지름(가운데 값)이 가장 작은 곳
    const A = local(S.head === S.neck ? S.spine : S.neck), B = local(S.head), dir = B.clone().sub(A), len = dir.length() || 1, H = D.H;
    dir.multiplyScalar(1 / len);
    let best = null;
    for (let f = 0.45; f <= (S.head === S.neck ? 1.25 : 0.9); f += 0.1) {
      const c = A.clone().addScaledVector(dir, len * f), rs = [];
      for (let i = 0; i < pts.length; i += 3) {
        const x = pts[i] - c.x, y = pts[i + 1] - c.y, z = pts[i + 2] - c.z, h = x * dir.x + y * dir.y + z * dir.z;
        if (Math.abs(h) > 0.02 * H) continue;
        const r = Math.hypot(x - dir.x * h, y - dir.y * h, z - dir.z * h);
        if (r < 0.35 * H) rs.push(r);
      }
      if (rs.length < 20) continue;
      rs.sort((p, q) => p - q);
      const med = rs[rs.length >> 1];
      if (!best || med < best.med) best = { med, f };
    }
    if (best) collar = { r: clamp(best.med * 0.92 / H, 0.06, 0.3), up: len * best.f / H, fwd: 0 };
    // 목줄 표시 뼈(Collar, 그 자식이 반지름)가 있는 모델은 그 자리에 채운다: 갈기가 풍성하면 목이 가장 가는 곳을 생김새로 찾지 못한다
    const mark = S.neck && S.neck !== S.head ? S.neck.children.filter((c) => c.isBone && /Collar$/i.test(c.name))[0] : null;
    if (mark && Math.abs(dir.y) > 0.2) {
      const C = local(mark), rim = mark.children.filter((c) => c.isBone)[0], up = (C.y - A.y) / dir.y;
      collar = { r: clamp((rim ? local(rim).distanceTo(C) : (best ? best.med * 0.92 : 0.14 * H)) / H, 0.06, 0.3), up: up / H, fwd: (C.z - A.z - up * dir.z) / H };
    }
  }
  const hindUp = legs.filter((l) => l.hind)[0].up;
  if (!S.pelvis) S.pelvis = hindUp.parent !== hip && under(hindUp, hip) ? hindUp.parent : null;   // 뒷다리와 꼬리가 달린 뼈
  const legTop = local(hindUp).y;
  const driven = [hip, S.pelvis, S.waist, S.spine, S.neck, S.head].concat(S.more || [], S.tail);
  legs.forEach((l) => driven.push(l.up, l.mid, l.low));
  D.gait = {
    rig: S.rig, legs, hip, pelvis: S.pelvis, waist: S.waist, spine: S.spine, neck: S.neck, head: S.head, tail: S.tail,
    legLen: Math.max(0.08, legTop), cycle: 0, amp: 0, sit: 0, headX: 0, hipY: hip.position.y,
    mode: S.rig.gaits ? 0 : 1, gaitV: S.rig.gaits ? 0 : 1, sp: 0, wag: 0.15, wagT: 0, tailUp: 0, dip: 0, footY, headYaw, muzzle, headMax, collar, tailInh: S.tail.length && under(S.tail[0], hip) ? 1 : 0,
  };
  D.restBones = driven.filter((bn, i) => bn && driven.indexOf(bn) === i).map((bn) => ({ bone: bn, q: bn.quaternion.clone() }));
  // 목줄은 두 뼈를 잇는 선 위에 놓는다. 목과 머리가 한 뼈인 모델은 가슴 뼈에서 그 뼈로 가는 선을 쓴다
  D.bones = { head: S.head, neck: S.head === S.neck ? S.spine : (S.neck || S.spine), tail: [] };
  measureWear(D);
}

/* ------------------------------------------------------------------ */
/* 애견상점에서 산 물건 입히기 (모자, 옷, 선글라스, 목도리)             */
/* ------------------------------------------------------------------ */
/* 모델마다 생김새가 달라서, 쉴 때(기본 자세) 꼭짓점을 훑어 머리 꼭대기·얼굴·등의 자리와 크기를 잰다.
   잰 자리는 그때의 뼈를 기준으로 적어 두고(offLocal, qFix), 걸을 때마다 그 뼈를 따라 움직인다. */
/* 얼굴이 향한 쪽(yaw, headYaw 와 같은 부호)과 두 눈 사이 자리(eye, 모델 좌표). 눈 뼈가 없으면 코 뼈로 방향만 잰다.
   소형견 뼈대는 걸음새에서 주둥이 방향을 재지 않아서, 고개가 옆으로 돌아간 채 만들어진 모델(말티푸)은 안경·머리띠가 몸 방향으로 놓여 얼굴에서 벗어났다. */
function faceMark(head, loc, hp) {
  let L = null, R = null, N = null;
  head.traverse((b) => {
    if (b === head || !b.isBone) return;
    if (/^(L|Left)_?Eye|Eye_?(L|Left)$/i.test(b.name)) L = b;
    else if (/^(R|Right)_?Eye|Eye_?(R|Right)$/i.test(b.name)) R = b;
    else if (/(Nose|Muzzle|Snout)$/i.test(b.name)) N = b;
  });
  let x = 0, z = 0, eye = null;
  if (L && R) {                                                              // 두 눈을 잇는 선에 수직인 쪽이 얼굴 정면
    const a = loc(L), b = loc(R);
    eye = a.clone().add(b).multiplyScalar(0.5);
    x = b.z - a.z; z = a.x - b.x;
    if (x * (eye.x - hp.x) + z * (eye.z - hp.z) < 0) { x = -x; z = -z; }       // 머리 뼈에서 눈 쪽이 앞
  } else if (N) { const n = loc(N); x = n.x - hp.x; z = n.z - hp.z; }
  let yaw = Math.hypot(x, z) < 1e-4 ? 0 : -Math.atan2(x, z);
  if (Math.abs(yaw) < 0.12 || Math.abs(yaw) > 1.2) yaw = 0;                   // 거의 정면이거나 터무니없는 값이면 정면으로 본다
  return { yaw: yaw, eye: eye };
}
function measureWear(D) {
  D.wear = null;
  const G = D.gait;
  if (!G || !G.head || !D.model) return;
  const H = D.H || 1, grp = D.group, body = G.spine || G.chest || G.hip;
  grp.updateMatrixWorld(true);
  const loc = (bn) => grp.worldToLocal(bn.getWorldPosition(new THREE.Vector3()));
  const hp = loc(G.head), sp = loc(body), hipP = loc(G.hip);
  const BODY_MIX = 0.28;                                                     // 옷 자리: 가슴(앞) 쪽으로 당긴다 (조끼는 앞다리 뒤에 얹힌다)
  const mx = sp.x + (hipP.x - sp.x) * BODY_MIX, mz = sp.z + (hipP.z - sp.z) * BODY_MIX;
  const FM = faceMark(G.head, loc, hp);
  const yaw = G.headYaw || FM.yaw, cy = Math.cos(yaw), sy = -Math.sin(yaw);   // 주둥이 방향 (headYaw 는 그 방향의 반대 부호로 잰 값). 걸음새에서 재지 않은 뼈대는 눈·코 뼈로 잰다
  const v = new THREE.Vector3(), hw = [], hy = [], bw = [], by = [];
  let muzzle = 0, loY = 1e9, hiY = -1e9;
  D.model.traverse((o) => {
    if (!o.isMesh || !o.geometry || !o.geometry.attributes || !o.geometry.attributes.position) return;
    const pa = o.geometry.attributes.position, step = pa.count > 24000 ? 2 : 1;
    for (let i = 0; i < pa.count; i += step) {
      grp.worldToLocal(v.fromBufferAttribute(pa, i).applyMatrix4(o.matrixWorld));
      if (v.y < loY) loY = v.y;
      if (v.y > hiY) hiY = v.y;
      const dx = v.x - hp.x, dy = v.y - hp.y, dz = v.z - hp.z;
      if (dx * dx + dy * dy + dz * dz < 0.09 * H * H) {                   // 머리 둘레 (0.3H 안)
        const side = Math.abs(dx * cy - dz * sy), fwd = dx * sy + dz * cy;
        if (fwd > -0.07 * H) {                                            // 목 뒤쪽은 뺀다
          if (dy > -0.05 * H) hw.push(side);                              // 머리 위쪽 너비 (늘어진 귀는 뺀다)
          if (dy > -0.1 * H && fwd > muzzle) muzzle = fwd;
          if (side < 0.055 * H) hy.push(v.y);                             // 머리 꼭대기: 가운데 쪽만 (쫑긋한 귀는 뺀다)
        }
      }
      if (Math.abs(v.z - mz) < 0.15 * H) {                                // 등 한가운데 단면
        bw.push(Math.abs(v.x - mx));
        if (Math.abs(v.x - mx) < 0.05 * H) by.push(v.y);
      }
    }
  });
  const pct = (a, q, d) => { if (a.length < 8) return d; a.sort((x, y) => x - y); return a[Math.min(a.length - 1, Math.floor(a.length * q))] || d; };
  // 훑은 꼭짓점의 키가 실제 키와 많이 다르면(좌표를 압축해 넣은 모델 등) 재지 않고 비율로 잡는다
  const scanH = hiY - loY, odd = !(scanH > 0.45 * H && scanH < 1.7 * H);
  const headR = odd ? 0.15 * H : clamp(pct(hw, 0.75, 0.12 * H), 0.05 * H, 0.3 * H);
  const bodyR = odd ? 0.17 * H : clamp(pct(bw, 0.99, 0.14 * H), 0.06 * H, 0.42 * H);
  const headTop = odd ? hp.y + headR * 0.85 : pct(hy, 0.98, hp.y + headR * 0.8);
  const bodyTop = odd ? sp.y + bodyR * 0.75 : pct(by, 0.99, sp.y + bodyR * 0.6);
  muzzle = odd ? headR * 1.3 : Math.max(muzzle, headR * 1.2);
  const fx = sy, fz = cy;
  const pts = {                                                              // 자리(모델 좌표)와 크기(1 = 이만큼)
    head: { b: G.head, p: new THREE.Vector3(hp.x + fx * headR * 0.90, headTop - headR * 0.12, hp.z + fz * headR * 0.90), r: headR, yaw: yaw },   // 머리뼈가 뒤통수에 있어 앞으로 당겨 얹는다
    face: { b: G.head, p: FM.eye ? FM.eye.clone() : new THREE.Vector3(hp.x + fx * muzzle * 0.36, hp.y + headR * 0.42, hp.z + fz * muzzle * 0.36), r: headR * 0.72, yaw: yaw },   // 눈 뼈가 있으면 두 눈 사이에 건다
    body: { b: body, p: new THREE.Vector3(mx, bodyTop, mz), r: bodyR, yaw: 0 },
  };
  const out = { slots: {}, headR: headR, bodyR: bodyR, muzzle: muzzle, headTop: headTop, bodyTop: bodyTop, H: H };
  const qg = grp.getWorldQuaternion(new THREE.Quaternion()), qb = new THREE.Quaternion(), pb = new THREE.Vector3(), qw = new THREE.Quaternion();
  for (const k in pts) {
    const a = pts[k];
    if (!a.b) continue;
    a.b.getWorldPosition(pb); a.b.getWorldQuaternion(qb);
    const w = grp.localToWorld(a.p.clone());
    qw.setFromAxisAngle(new THREE.Vector3(0, 1, 0), -a.yaw);                 // 물건이 향할 방향: 고개가 돌아간 채 만들어진 모델은 걸을 때 고개를 앞으로 되돌리므로(rotBone headYaw) 그만큼 거꾸로 잡아야 앞을 본다
    out.slots[k] = {
      bone: a.b, r: a.r,
      off: w.sub(pb).applyQuaternion(qb.clone().invert()),                   // 뼈에서 본 자리
      fix: qb.clone().invert().multiply(qg.clone().multiply(qw)),            // 뼈에서 본 방향
    };
  }
  out.slots.neck = { collar: true, r: H * (G.collar ? G.collar.r : 0.14) };  // 목: 목줄과 같은 자리
  D.wear = out;
  if (D === dog) { DBG.wear = { headR: headR, bodyR: bodyR, muzzle: muzzle }; wearInit(); }
}

function animateDogGait(dt, t, D = dog) {
  const G = D.gait, R = G.rig, SIT = R.sit, PAW = R.paw, root = D.group, k = 1 - Math.exp(-10 * dt);
  // 카페에서 자유롭게 노는 강아지는 놀이 상태(free.pose)가 자세를 정한다
  const st = D.free && D.state === 'free' ? (D.free.pose || 'free') : D.state, tm = D.free && D.state === 'free' ? 0 : D.timer, M = D.mood || game;
  const sp = D.speed;
  // 걸음새 (큰 개): 느리면 네 박자 걷기, 빨라지면 대각선 다리가 함께 나가는 속보, 달리면 습보.
  // 경계 속도에서 오락가락하지 않도록 바뀌는 속도와 돌아오는 속도를 다르게 둔다
  G.sp += (sp - G.sp) * (1 - Math.exp(-6 * dt));
  if (R.gaits) {
    if (G.mode === 0 && G.sp > 2.0) G.mode = 1; else if (G.mode === 1 && G.sp < 1.7) G.mode = 0;
    if (G.mode === 1 && G.sp > 3.7) G.mode = 2; else if (G.mode === 2 && G.sp < 3.2) G.mode = 1;
    G.gaitV += (G.mode - G.gaitV) * (1 - Math.exp(-5 * dt));
  }
  const gA = clamp(G.gaitV, 0, 1), gB = clamp(G.gaitV - 1, 0, 1);   // 걷기 -> 속보, 속보 -> 습보
  // 걸음 수(Hz)와 보폭: 작은 강아지는 걸음이 빠르고, 큰 개는 보폭이 길다
  const freq = R.gaits ? clamp(0.95 + 0.52 * sp, 1.1, 3.1) : 2 + 1.6 * Math.min(sp, 5);
  const duty = R.gaits ? 0.63 - 0.11 * gA - 0.15 * gB : 0.55;
  const travel = sp * duty / freq;                                  // 디딘 발이 뒤로 밀리는 거리
  const swing = Math.asin(clamp(travel / (2 * G.legLen), 0, 0.62)); // 다리가 앞뒤로 벌어지는 각
  G.amp += ((sp > 0.12 ? 1 : 0) - G.amp) * k;
  if (sp > 0.05 && !DBG.freeze) G.cycle = (G.cycle + freq * dt) % 1;
  const tk = st === 'trick' && D.trickOn ? D.trick : '';
  const sitWant = sp < 0.2 && (tk === 'sit' || tk === 'paw' || st === 'poop' || st === 'rest' || (st === 'pet' && tm < 2.9) || (st === 'follow' && owner.speed < 0.2 && M.energy < 15));
  G.sit += ((sitWant ? 1 : 0) - G.sit) * (1 - Math.exp(-5 * dt));
  const sit = G.sit, A = swing * G.amp, c2 = G.cycle * TAU;
  // 손: 앉은 뒤 앞발 하나를 들어 올려 흔든다. 점프: 뛰는 동안 다리를 오므린다
  G.paw = (G.paw || 0) + ((tk === 'paw' && sit > 0.7 ? 1 : 0) - (G.paw || 0)) * (1 - Math.exp(-7 * dt));
  const paw = G.paw, jmp = clamp((D.jumpY || 0) / (D.H * 0.75), 0, 1);
  if (jmp > 0) rotBone(G.hip, root, AX_X, -0.22 * jmp);
  let pawLeg = null;
  for (let i = 0; i < G.legs.length; i++) if (!G.legs[i].hind) { pawLeg = G.legs[i]; break; }

  // 큰 개는 냄새를 맡거나 간식을 먹을 때 앞다리를 굽혀 앞몸을 낮춘다
  const dipWant = !R.dip || sp > 0.2 ? 0 : st === 'sniff' || D.drinking ? 1 : st === 'treat' ? 0.7 : 0;
  G.dip += (dipWant - G.dip) * (1 - Math.exp(-4 * dt));
  const dip = G.dip, DIP = R.dip || RIGS.quad.dip;

  // 몸통: 앉을 때 엉덩이를 내리고 앞쪽을 든다. 걸을 때는 살짝 좌우로 흔들린다
  rotBone(G.hip, root, AX_X, -SIT.pitch * sit + DIP.pitch * dip);
  const sway = Math.sin(c2) * (R.gaits ? 0.06 - 0.03 * gA - 0.03 * gB : 0.05) * G.amp;
  rotBone(G.pelvis, root, AX_Y, sway);
  rotBone(G.spine, root, AX_Y, -sway * 0.8);
  // 습보: 뒷다리를 당길 때 허리를 말고 찰 때 편다. 몸이 앞뒤로 출렁이고 머리는 수평을 지킨다
  let rock = 0;
  if (gB > 0.01) {
    const ga = gB * G.amp;
    rotBone(G.pelvis, root, AX_X, -Math.cos(c2) * 0.2 * ga);
    rock = -Math.sin(c2 - 0.9) * 0.07 * ga;
    rotBone(G.hip, root, AX_X, rock);
  }
  const happy = st === 'pet' || st === 'fetch_back' || st === 'treat' || st === 'give';
  const hasTail = G.tail.length > 0;
  // 기분 좋을 때 엉덩이를 흔든다 (꼬리 뼈가 있으면 꼬리가 크게 흔들리고 엉덩이는 조금만)
  if (happy || (sp < 0.2 && !sit)) rotBone(G.pelvis, root, AX_Y, Math.sin(t * (happy ? 18 : 7)) * (happy ? (hasTail ? 0.035 : 0.09) : (hasTail ? 0 : 0.02 + M.happiness * 0.0003)));

  const bendK = R.gaits ? 0.3 + 0.22 * gA + 0.3 * gB : 0.35 + 0.5 * Math.min(1, sp / 2);
  for (let i = 0; i < G.legs.length; i++) {
    const L = G.legs[i];
    const ph = (G.cycle + L.ph[0] + (L.ph[1] - L.ph[0]) * gA + (L.ph[2] - L.ph[1]) * gB) % 1;
    let hipA, lift = 0;
    if (ph < duty) hipA = -A + 2 * A * (ph / duty);                 // 디딤: 앞 -> 뒤
    else {
      const s = (ph - duty) / (1 - duty), e = s * s * (3 - 2 * s);  // 들어서 앞으로
      hipA = A - 2 * A * e; lift = Math.sin(Math.PI * s);
    }
    const bend = lift * G.amp * bendK;
    if (L.hind) {
      // 뒷다리: 앉으면 허벅지를 앞으로 접는다
      rotBone(L.up, root, AX_X, hipA - bend * 0.5 + SIT.thigh * sit - (1 - L.inh) * SIT.pitch * sit + 0.45 * jmp - DIP.pitch * dip * L.inh);
      rotBone(L.mid, root, AX_X, bend * 1.3 + SIT.calf * sit + 0.5 * jmp);
      rotBone(L.low, root, AX_X, -bend * 0.8 + SIT.foot * sit);
    } else {
      // 앞다리: 앉을 때 몸이 들린 만큼 다리를 세운다
      const pw = L === pawLeg ? paw : 0, wave = pw * Math.sin(t * 9) * 0.14;
      rotBone(L.up, root, AX_X, hipA - bend * 0.6 + (SIT.pitch * sit - rock - DIP.pitch * dip) * L.inh - (PAW.up + wave) * pw - 0.55 * jmp + DIP.up * dip);
      rotBone(L.mid, root, AX_X, -bend * 0.5 + PAW.mid * pw + 0.5 * jmp + DIP.mid * dip);
      rotBone(L.low, root, AX_X, bend * 1.2 + PAW.low * pw + DIP.low * dip);
    }
  }

  // 고개
  let hx = 0, hy = 0;
  if (st === 'sniff') hx = 0.8 + R.sniff + Math.sin(t * 11) * 0.05;
  else if (D.drinking) hx = 0.9 + R.sniff + Math.sin(t * 16) * 0.035;                          // 물그릇에 고개를 박고 할짝할짝
  else if (st === 'sniff_go' || st === 'treat') hx = 0.22 + R.sniff * 0.5;
  else if (st === 'pet') hx = 0.45 - R.sniff;
  else if (tk === 'sit' || tk === 'paw') hx = 0.5 - R.sniff;       // 보호자를 올려다본다
  else if (sit > 0.5) hx = 0.75 - R.sniff * 1.5;
  else if (sp < 0.2) { hx = Math.sin(t * 1.3) * 0.03; hy = Math.sin(t * 0.45) * 0.12; }
  else hx = Math.sin(c2 * 2) * (0.03 + (R.gaits ? 0.02 * (1 - gA) : 0)) * G.amp;
  G.headX += (Math.min(hx, G.headMax || 9) - G.headX) * k;
  if (G.head !== G.neck) {
    if (G.headYaw) rotBone(G.neck, root, AX_Y, G.headYaw * 0.4);
    rotBone(G.neck, root, AX_X, G.headX * R.neckK - rock * 0.8);
    rotBone(G.head, root, AX_X, G.headX * R.headK);
    rotBone(G.head, root, AX_Y, hy + G.headYaw * 0.6);
  } else {                                     // 목과 머리가 한 뼈인 모델
    rotBone(G.neck, root, AX_Y, hy + G.headYaw);
    rotBone(G.neck, root, AX_X, G.headX * (R.neckK + R.headK * 0.4) - rock * 0.8);
  }

  // 꼬리: 기분에 따라 흔들고, 달리면 뒤로 뻗고, 앉으면 바닥에 눕힌다
  if (hasTail) {
    const n = G.tail.length, kt = 1 - Math.exp(-4 * dt);
    const calm = sp < 0.2 ? 0.1 + M.happiness * 0.003 : 0.1 + 0.05 * gA;
    G.wag += ((happy ? 0.5 : calm) - G.wag) * kt;
    G.wagT += dt * (happy ? 27 : sp < 0.2 ? 7 + M.happiness * 0.06 : freq * TAU);
    G.tailUp += ((happy ? 0.6 : st === 'poop' ? 0.9 : 0.12 * gA + 0.5 * gB) - G.tailUp) * kt;
    for (let i = 0; i < n; i++) rotBone(G.tail[i], root, AX_Y, Math.sin(G.wagT - i * 0.6) * G.wag * (i === 0 ? 0.6 : 0.4));
    rotBone(G.tail[0], root, AX_X, G.tailUp * 0.55 + SIT.tail * sit * G.tailInh);
    if (n > 1) rotBone(G.tail[1], root, AX_X, G.tailUp * 0.3);
    if (n > 3) rotBone(G.tail[n - 2], root, AX_X, G.tailUp * 0.15 + SIT.tailTip * sit * G.tailInh);
  }

  // 걸을 때 몸이 살짝 오르내린다 (속보는 한 주기에 두 번, 습보는 크게 한 번)
  let hop;
  if (R.gaits) {
    const u = G.legLen * G.amp;
    hop = u * ((0.012 + 0.03 * gA) * Math.abs(Math.sin(c2)) * (1 - gB) + 0.09 * gB * (0.5 - 0.5 * Math.cos(c2 - 0.6)));
  } else hop = Math.abs(Math.sin(c2)) * 0.006 * G.amp * Math.min(1, sp);
  D.model.position.y = hop - G.legLen * SIT.drop * sit;
  // 가장 낮은 발끝이 서 있을 때 높이(+ 길 표면 두께)보다 내려가면 그만큼 몸을 들어 올린다
  let low = Infinity;
  for (let i = 0; i < G.legs.length; i++) low = Math.min(low, G.legs[i].end.getWorldPosition(_footV).y);
  const sink = G.footY + 0.03 - (low - root.position.y);
  if (sink > 0) D.model.position.y += sink;
}
const _footV = new THREE.Vector3();

/* GLB 애니메이션 제어: 속도에 따라 대기 / 걷기 / 달리기를 부드럽게 섞는다 */
function makeAnimator(model, clips, walkRef, runRef) {
  if (!clips.length) return null;
  const mixer = new THREE.AnimationMixer(model);
  const pick = (re) => clips.find((c) => re.test(c.name));
  const idleC = pick(/idle|stand|breath/i), runC = pick(/run|jog|sprint/i), sitC = pick(/sit/i);
  const walkC = pick(/walk/i) || clips.find((c) => c !== idleC && c !== runC && c !== sitC);
  const mk = (c) => {
    if (!c) return null;
    const a = mixer.clipAction(c);
    a.play(); a.setEffectiveWeight(0);
    return a;
  };
  const A = { idle: mk(idleC), walk: mk(walkC), run: mk(runC), sit: mk(sitC) };
  const w = { idle: A.idle ? 1 : 0, walk: 0, run: 0, sit: 0 };
  // 앉은 자세 바로잡기: 모델의 앉기 동작은 상체를 앞으로 숙이고 있어서, 앉아 있는 동안 허리·목을 곧게 세운다
  const bone = (re) => { let b = null; model.traverse((o) => { if (!b && o.isBone && re.test(o.name)) b = o; }); return b; };
  const spine = bone(/spine$/i), head = bone(/head$/i);
  const upper = [bone(/spine1$/i), bone(/spine2$/i), bone(/neck$/i), head].filter(Boolean).map((b) => ({ b, rest: b.quaternion.clone() }));
  // 팔은 서 있을 때(대기 동작)처럼 자연스럽게 내린다: 대기 동작의 팔 자세를 한 번 읽어 둔다
  const arms = [];
  if (A.idle && A.sit) {
    const names = [/leftshoulder$/i, /leftarm$/i, /leftforearm$/i, /lefthand$/i, /rightshoulder$/i, /rightarm$/i, /rightforearm$/i, /righthand$/i];
    A.idle.setEffectiveWeight(1); mixer.update(0);
    names.forEach((re) => { const b = bone(re); if (b) arms.push({ b, idle: b.quaternion.clone() }); });
    A.idle.setEffectiveWeight(0);
  }
  const sitUpright = (k) => {
    if (!spine || !head || k <= 0.01) return;
    upper.forEach((u) => u.b.quaternion.slerp(u.rest, k));               // 등 위쪽과 목은 곧게
    arms.forEach((u) => u.b.quaternion.slerp(u.idle, k));                // 팔은 내려놓는다
    model.updateMatrixWorld(true);
    spine.getWorldPosition(_suA); head.getWorldPosition(_suB);
    _suB.sub(_suA).normalize();                                           // 지금 허리에서 머리 쪽 방향
    _suUp.setFromMatrixColumn(model.matrixWorld, 1).normalize();          // 모델의 위쪽
    _suQ.setFromUnitVectors(_suB, _suUp);
    _suQ.slerp(_suI, 1 - k);
    spine.getWorldQuaternion(_suW); spine.parent.getWorldQuaternion(_suP);
    spine.quaternion.copy(_suP.invert().multiply(_suQ).multiply(_suW));  // 허리 전체를 세운다 (세계 기준 회전을 부모 기준으로 바꿔 넣는다)
  };
  return {
    weights: w, hasSit: !!A.sit,
    update(dt, speed, sitting) {
      let tw = clamp(speed / (walkRef * 0.6), 0, 1), tr = 0;
      const ts = sitting && A.sit ? 1 : 0;
      if (ts) { tw = 0; speed = 0; }
      if (A.run && speed > walkRef * 1.25) {
        tr = clamp((speed - walkRef * 1.25) / Math.max(0.2, runRef * 0.8 - walkRef * 1.25), 0, 1);
        tw = 1 - tr;
      }
      const ti = ts ? 0 : 1 - Math.max(tw, tr), k = 1 - Math.exp(-7 * dt);
      w.idle += (ti - w.idle) * k; w.walk += (tw - w.walk) * k; w.run += (tr - w.run) * k; w.sit += (ts - w.sit) * k;
      if (A.sit) A.sit.setEffectiveWeight(w.sit);
      if (A.idle) A.idle.setEffectiveWeight(w.idle);
      if (A.walk) {
        A.walk.setEffectiveWeight(w.walk);
        A.walk.setEffectiveTimeScale(clamp(speed / walkRef, 0.6, A.run ? 1.5 : 3.2));
      }
      if (A.run) {
        A.run.setEffectiveWeight(w.run);
        A.run.setEffectiveTimeScale(clamp(speed / runRef, 0.75, 1.4));
      }
      mixer.update(dt);
      sitUpright(w.sit);
    },
  };
}
const _suA = new THREE.Vector3(), _suB = new THREE.Vector3(), _suUp = new THREE.Vector3(), _suQ = new THREE.Quaternion(), _suI = new THREE.Quaternion(), _suW = new THREE.Quaternion(), _suP = new THREE.Quaternion();

const GRIP = { ax: 'z', ang: -1.25 };   // 오른손 손가락을 손바닥 쪽으로 마는 축과 각도
const GRIP_Q = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(GRIP.ax === 'x' ? 1 : 0, 0, GRIP.ax === 'z' ? 1 : 0), GRIP.ang);
const GRIP_THUMB_Q = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(GRIP.ax === 'x' ? 1 : 0, 0, GRIP.ax === 'z' ? 1 : 0), GRIP.ang * 0.4);

/* 뼈를 캐릭터 기준 축(앞 = +z, 옆 = x, 위 = y)으로 추가 회전 */
const _bp = new THREE.Quaternion(), _br = new THREE.Quaternion(), _bw = new THREE.Quaternion();
const AX_X = new THREE.Vector3(1, 0, 0), AX_Y = new THREE.Vector3(0, 1, 0);
function rotBone(bone, root, axis, angle) {
  if (!bone || !angle) return;
  bone.parent.getWorldQuaternion(_bp);
  root.getWorldQuaternion(_bw);
  _bp.premultiply(_bw.invert());
  _br.setFromAxisAngle(axis, angle);
  bone.quaternion.premultiply(_bp).premultiply(_br).premultiply(_bp.invert());
}
function findBone(bones, re) {
  const k = Object.keys(bones).find((n) => re.test(n));
  return k ? bones[k] : null;
}

/* ------------------------------------------------------------------ */
/* 상태                                                                 */
/* ------------------------------------------------------------------ */
if (WORLD) buildPark(WORLD); else buildWorld();
if (cafe.on) cafeExterior();
shopClear();
plantFlowers();

const owner = Object.assign(buildOwner(), {
  pos: new THREE.Vector3(START.x, 0, START.z), heading: START.heading, speed: 0, phase: 0, sitting: false, bench: null,
});
scene.add(owner.group);

const dog = {
  group: new THREE.Group(), parts: null, model: null, anim: null, gait: null, bones: null, restBones: null, headX: 0,
  pos: new THREE.Vector3(START.x + Math.sin(START.heading) * 1.4, 0, START.z + 1.1), heading: START.heading, speed: 0, phase: 0,
  state: 'follow', timer: 0, target: null, treat: null,
  wanderT: 0, wx: 0, wz: 0, sniffCool: 6, tension: 0, leashLen: CFG.leash, petCool: 0, sit: 0, bob: 0, H: CFG.dogHeight, free: null,
};
scene.add(dog.group);

function setCoat(key) {
  if (dog.parts) dog.group.remove(dog.parts.rig);
  dog.parts = buildDogRig(COATS[key] !== undefined ? COATS[key] : COATS.none);
  dog.group.add(dog.parts.rig);
  if (dog.model) dog.parts.rig.visible = false;
  applyDogTint(key);
}

/* GLB 강아지 털 색: 텍스처의 평균색을 구해, 고른 색이 되도록 재질 색을 곱한다 (명암과 털 결은 그대로 남는다) */
const _tintCanvas = document.createElement('canvas');
function texAverage(tex) {
  try {
    const img = tex && tex.image; if (!img) return null;
    _tintCanvas.width = _tintCanvas.height = 32;
    const g = _tintCanvas.getContext('2d', { willReadFrequently: true });
    g.clearRect(0, 0, 32, 32); g.drawImage(img, 0, 0, 32, 32);
    const d = g.getImageData(0, 0, 32, 32).data; let r = 0, gg = 0, b = 0, n = 0;
    for (let i = 0; i < d.length; i += 4) {
      if (d[i + 3] < 128 || d[i] + d[i + 1] + d[i + 2] < 150) continue;      // 빈 곳, 눈·코처럼 어두운 곳은 뺀다
      r += d[i]; gg += d[i + 1]; b += d[i + 2]; n++;
    }
    return n ? new THREE.Color().setRGB(r / n / 255, gg / n / 255, b / n / 255, THREE.SRGBColorSpace) : null;
  } catch (e) { return null; }
}
/* 그림(텍스처) 없이 꼭짓점 색으로 칠한 모델의 평균색 (Blender 로 만든 강아지) */
function vertexAverage(geo) {
  const c = geo && geo.attributes.color; if (!c || !c.count) return null;
  let r = 0, g = 0, b = 0; const step = Math.max(1, Math.floor(c.count / 4000));
  let n = 0; for (let i = 0; i < c.count; i += step) { r += c.getX(i); g += c.getY(i); b += c.getZ(i); n++; }
  return new THREE.Color(r / n, g / n, b / n);
}
function applyDogTint(key, model = dog.model) {
  if (!model) return;
  const target = key && key !== 'none' && COATS[key] !== undefined ? new THREE.Color(COATS[key]) : null;
  model.traverse((o) => {
    if (!o.isMesh || !o.material || !o.material.color) return;
    const m = o.material;
    if (!m.userData.baseColor) { m.userData.baseColor = m.color.clone(); m.userData.avg = texAverage(m.map) || vertexAverage(o.geometry); }
    m.color.copy(m.userData.baseColor);
    if (!target || m.userData.dark) return;                     // 눈과 코처럼 검은 부분은 물들이지 않는다
    const avg = m.userData.avg || new THREE.Color(0.8, 0.7, 0.55);
    if (avg.r + avg.g + avg.b < 0.12) { m.userData.dark = true; return; }
    m.color.r *= Math.min(2.6, target.r / Math.max(0.04, avg.r));
    m.color.g *= Math.min(2.6, target.g / Math.max(0.04, avg.g));
    m.color.b *= Math.min(2.6, target.b / Math.max(0.04, avg.b));
  });
}

const game = {
  running: false, name: '강아지', coat: 'none', timeOfDay: 'day',
  time: 0, distance: 0, treats: 0, fetches: 0, pets: 0, pooped: 0, cleaned: 0,
  happiness: 50, energy: 100, water: 70, drinks: 0, thirstToast: false, nextPoop: 120, tiredToast: false, pullToast: false, auto: false, autoDir: Math.sin(START.heading) >= 0 ? 1 : -1,
};

const cam = { yaw: START.heading + Math.PI + 0.5, pitch: 0.3, dist: 7 };
const keys = { up: false, down: false, left: false, right: false, shift: false };
const joy = { x: 0, y: 0 };
let runToggle = false;

// 리드줄
const LEASH_N = 28, LEASH_R = 6, LEASH_W = 0.007;   // 마디 수, 단면 각 수, 줄 반지름(m)
const leashGeo = new THREE.BufferGeometry();
leashGeo.setAttribute('position', new THREE.BufferAttribute(new Float32Array(LEASH_N * LEASH_R * 3), 3));
leashGeo.setAttribute('normal', new THREE.BufferAttribute(new Float32Array(LEASH_N * LEASH_R * 3), 3));
{
  const idx = [];
  for (let i = 0; i < LEASH_N - 1; i++) {
    for (let k = 0; k < LEASH_R; k++) {
      const a = i * LEASH_R + k, b = i * LEASH_R + (k + 1) % LEASH_R, c = a + LEASH_R, d = b + LEASH_R;
      idx.push(a, c, b, b, c, d);
    }
  }
  leashGeo.setIndex(idx);
}
const leashMat = mat(0xb5341f, { roughness: 0.75 });
const leash = new THREE.Mesh(leashGeo, WARP ? leashMat.clone() : leashMat);
leash.frustumCulled = false; leash.castShadow = true;
if (WARP) { vertMode(leash); leash.customDepthMaterial = new THREE.MeshDepthMaterial({ depthPacking: THREE.RGBADepthPacking }); leash.customDepthMaterial.defines = { WARP_VERT: '' }; }
scene.add(leash);
// 손잡이 고리(손에 끼워 쥐는 부분)와 목줄 쪽 고리
const leashLoop = new THREE.Mesh(new THREE.TorusGeometry(0.046, 0.008, 8, 22), leashMat);
leashLoop.castShadow = true; leashLoop.frustumCulled = false;
scene.add(leashLoop);
const leashClip = new THREE.Mesh(new THREE.SphereGeometry(0.014, 10, 8), mat(0xc9c9c9, { roughness: 0.35, metalness: 0.8 }));
leashClip.frustumCulled = false;
scene.add(leashClip);
// 목줄(목걸이): 강아지 목에 두르고, 위쪽 고리에 리드줄을 건다
const collar = new THREE.Mesh(new THREE.TorusGeometry(1, 0.11, 8, 26), mat(0xb5341f, { roughness: 0.7 }));
collar.castShadow = true; collar.frustumCulled = false; collar.visible = false;
scene.add(collar);
const collarTag = new THREE.Mesh(new THREE.CylinderGeometry(0.014, 0.014, 0.004, 12), mat(0xd8b45a, { roughness: 0.3, metalness: 0.9 }));
collarTag.frustumCulled = false; collarTag.visible = false;
scene.add(collarTag);
const _ca = new THREE.Vector3(), _cb = new THREE.Vector3(), _cz = new THREE.Vector3(0, 0, 1), _cq = new THREE.Quaternion();
const leashPts = [];
for (let i = 0; i < LEASH_N; i++) leashPts.push(new THREE.Vector3());

// 공 (테니스공 크기)
const BALL_R = 0.04;
const ball = {
  mesh: new THREE.Mesh(new THREE.SphereGeometry(BALL_R, 14, 10), mat(0xd6e23a, { roughness: 0.7 })),
  vel: new THREE.Vector3(), active: false, held: false,
};
ball.mesh.castShadow = true; ball.mesh.visible = false;
scene.add(ball.mesh);

// 간식 (뼈다귀)
const treats = [];
function buildBone() {
  const g = new THREE.Group();
  const m = mat(0xfffaf0, { roughness: 0.5, emissive: 0x554a30, emissiveIntensity: 0.35 });
  const bar = new THREE.Mesh(new THREE.CylinderGeometry(0.045, 0.045, 0.3, 8), m); bar.rotation.z = Math.PI / 2;
  g.add(bar);
  [[-0.16, 0.045], [-0.16, -0.045], [0.16, 0.045], [0.16, -0.045]].forEach((xy) => {
    const k = new THREE.Mesh(new THREE.SphereGeometry(0.06, 8, 6), m); k.position.set(xy[0], xy[1], 0);
    g.add(k);
  });
  shadowAll(g);
  if (TOON && (CFG.outline | 0) > 0) edgeOutline(g, 0.014);       // 만화풍일 때 가장자리 선 (OUTLINE 은 아직 만들어지기 전이라 설정값을 바로 본다)
  return g;
}
function randomTreatPos() {
  let x = 0, z = 0;
  for (let i = 0; i < 30; i++) {
    x = COURSE.x0 + 12 + Math.random() * (COURSE.x1 - COURSE.x0 - 24);
    const r = Math.random();
    z = r < 0.55 ? -6.2 + Math.random() * 4 : r < 0.75 ? -0.9 + Math.random() * 2.6 : 4.5 + Math.random() * 9;
    if (WORLD) {
      x = COURSE.x0 + 5 + Math.random() * (WORLD.w - 10); z = COURSE.zMin + 5 + Math.random() * (COURSE.zMax - COURSE.zMin - 10);
      if (WORLD.seaDir && z * WORLD.seaDir > WORLD.shoreAt(x) - 1.5) continue;
    }
    if (Math.hypot(x - owner.pos.x, z - owner.pos.z) > 10 &&
        !colliders.some((c) => Math.hypot(c.x - x, c.z - z) < c.r + 0.6) &&
        !treats.some((t) => Math.hypot(t.x - x, t.z - z) < 6)) break;
  }
  return [x, z];
}
function placeTreat(t) {
  const p = randomTreatPos();
  t.x = p[0]; t.z = p[1]; t.skipUntil = 0;
  t.mesh.position.set(t.x, 0.35, t.z);
  // 표시는 스프라이트라 셰이더가 옮겨 주지 않는다. 땅의 높낮이와 굽이를 미리 더해 둔다
  t.signY = 0.72 + groundY(t.x, t.z); t.sign.position.set(t.x, t.signY, t.z + bendZ(t.x, t.z));
}
for (let i = 0; i < CFG.treatCount; i++) {
  const t = { mesh: buildBone(), sign: badgeSprite('treat'), x: 0, z: 0, signY: 0, skipUntil: 0, spin: Math.random() * TAU };
  scene.add(t.mesh); scene.add(t.sign);
  treats.push(t);
  placeTreat(t);
}

// 선물 상자: 간식처럼 산책길 곳곳에 놓인다. 보호자가 다가가면 열리고, 무엇이 나올지는 서버가 정한다 (주로 포인트, 가끔 옷·악세서리). 관리자 > 포인트
const gifts = [];
function buildGiftBox() {
  const g = new THREE.Group();
  const red = mat(0xe8463c, { roughness: 0.55, emissive: 0x4a0f0a, emissiveIntensity: 0.4 }), gold = mat(0xffd34d, { roughness: 0.4, emissive: 0x5a4200, emissiveIntensity: 0.45 });
  // 조각마다 원점을 상자 한가운데 바닥에 둔다 (셰이더가 조각의 원점마다 굽이를 계산하므로, 원점이 다르면 굽은 길에서 조각이 어긋난다)
  const part = (geo, m) => { const p = new THREE.Mesh(geo, m); g.add(p); return p; };
  part(new THREE.BoxGeometry(0.36, 0.26, 0.36).translate(0, 0.13, 0), red);                    // 몸통
  part(new THREE.BoxGeometry(0.41, 0.09, 0.41).translate(0, 0.305, 0), red);                   // 뚜껑
  part(new THREE.BoxGeometry(0.09, 0.365, 0.425).translate(0, 0.18, 0), gold);                 // 리본 띠 (십자)
  part(new THREE.BoxGeometry(0.425, 0.365, 0.09).translate(0, 0.18, 0), gold);
  part(new THREE.TorusGeometry(0.07, 0.026, 6, 12).rotateY(Math.PI / 2).rotateZ(0.5).translate(-0.075, 0.41, 0), gold);    // 리본 매듭
  part(new THREE.TorusGeometry(0.07, 0.026, 6, 12).rotateY(Math.PI / 2).rotateZ(-0.5).translate(0.075, 0.41, 0), gold);
  shadowAll(g);
  if (TOON && (CFG.outline | 0) > 0) edgeOutline(g, 0.014);
  return g;
}
function placeGift(t) {
  let p = randomTreatPos();
  for (let i = 0; i < 6 && gifts.some((o) => o !== t && Math.hypot(o.x - p[0], o.z - p[1]) < 14); i++) p = randomTreatPos();   // 상자끼리는 띄엄띄엄
  t.x = p[0]; t.z = p[1]; t.pop = 0;
  t.mesh.position.set(t.x, 0.06, t.z); t.mesh.scale.setScalar(1); t.mesh.visible = !gifts.off;
}
function giftsOff() { gifts.off = true; gifts.forEach((t) => { t.mesh.visible = false; }); }
function giftOpen(t) {
  if (t.pop > 0 || gifts.wait) return;
  t.pop = 0.5; bark(2);                                        // 통 튀어 오르며 사라지고, 다른 자리에 새 상자가 놓인다
  if (!CFG.login) { if (!gifts.told) { gifts.told = true; toast('선물 상자예요! 화면을 새로 고치면 열 수 있어요.'); } return; }
  gifts.wait = true;
  fetch(CFG.api + '?action=gift_open', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: '{}' })
    .then((r) => r.json()).then((j) => {
      gifts.wait = false;
      if (!j || !j.ok) { if (j && j.cap) giftsOff(); toast((j && j.msg) || '선물 상자를 열지 못했어요.'); return; }
      game.gifts = (game.gifts || 0) + 1; game.happiness = clamp(game.happiness + 3, 0, 100);
      if (j.kind === 'item') {
        if (SHOP) shop.items.forEach((it) => { if (it.id === j.id) it.own = true; });            // 상점에서 바로 입힐 수 있게
        toast('선물 상자에서 [' + j.name + ']이(가) 나왔어요! 상점에서 입혀 보세요.');
      } else {
        toast('선물 상자에서 ' + j.amount + 'P 가 나왔어요!');
        if (typeof j.points === 'number') ptsSet(j.points);
      }
      if (j.left === 0) setTimeout(() => { giftsOff(); toast('오늘 선물 상자를 모두 열었어요. 내일 또 만나요!'); }, 3400);
    }).catch(() => { gifts.wait = false; toast('선물 상자를 열지 못했어요. 잠시 뒤 다시 걸어 보세요.'); });
}
/* 매 프레임: 상자가 통통 튀며 돌고, 보호자가 다가오면 열린다 */
function giftsTick(dt) {
  for (let i = 0; i < gifts.length; i++) {
    const t = gifts[i];
    if (!t.mesh.visible) continue;
    if (t.pop > 0) {
      t.pop -= dt;
      const k = 1 - clamp(t.pop / 0.5, 0, 1);
      t.mesh.scale.setScalar(1 + k * 0.7 - (k > 0.7 ? (k - 0.7) * 5.6 : 0)); t.mesh.position.y = 0.06 + k * 1.1; t.mesh.rotation.y += dt * 16;
      if (t.pop <= 0) placeGift(t);
      continue;
    }
    t.mesh.rotation.y = elapsed * 0.9 + t.spin;
    t.mesh.position.y = 0.06 + Math.abs(Math.sin(elapsed * 2.4 + t.spin)) * 0.09;
    if (game.running && !cafe.inside && Math.hypot(t.x - owner.pos.x, t.z - owner.pos.z) < 1.25) giftOpen(t);
  }
}
if (CFG.gift) {
  for (let i = 0; i < CFG.gift.count; i++) {
    const t = { mesh: buildGiftBox(), x: 0, z: 0, pop: 0, spin: Math.random() * TAU };
    scene.add(t.mesh); gifts.push(t);
    placeGift(t);
  }
}

// 배변
const poops = [];
const poopMat = mat(0x5b3b1f);
function spawnPoop(x, z) {
  const g = new THREE.Group();
  [[0.09, 0.05], [0.065, 0.13], [0.04, 0.19]].forEach((ry) => {
    const s = new THREE.Mesh(new THREE.SphereGeometry(ry[0], 8, 6), poopMat); s.position.y = ry[1]; s.scale.y = 0.75;
    g.add(s);
  });
  shadowAll(g);
  g.position.set(x, 0, z);
  scene.add(g);
  poops.push({ mesh: g, x, z });
}

// GLB 모델 (있을 때만). 이 둘은 준비 화면이 기다리는 대상이다
function applyDogModel(wrap, model, clips, bones) {
    dog.model = wrap; dog.warpMesh = null;                      // 모델이 바뀌면 굽이 기준 메시도 다시 찾는다
    dog.anim = makeAnimator(model, clips, CFG.dogWalkRef, CFG.dogRunRef);
    const tails = Object.keys(bones).filter((n) => /tail/i.test(n) || /^bone_\d+$/i.test(n)).sort();
    const head = findBone(bones, /head_?0|^head$|neck/i) || findBone(bones, /head/i);
    dog.bones = { head, neck: head, tail: tails.map((n) => bones[n]) };
    // 덧붙이는 동작이 누적되지 않도록 기본 자세를 기억해 두었다가 매 프레임 되돌린다
    dog.restBones = [head].concat(dog.bones.tail).filter(Boolean).map((bn) => ({ bone: bn, q: bn.quaternion.clone() }));
    setupDogGait(wrap, bones);
    if (dog.parts) dog.parts.rig.visible = false;
    applyDogTint(game.coat);
}
function applyOwnerModel(wrap, model, clips, bones) {
    owner.model = wrap; owner.warpMesh = null; owner.proto = { model, clips };          // proto: 다른 회원 실루엣을 만들 때 복제한다
    owner.anim = makeAnimator(model, clips, CFG.ownerWalkRef, CFG.ownerRunRef);
    owner.hand = findBone(bones, /(right|_r|\br).*hand$|hand.*(right|_r)$/i) || findBone(bones, /right.*hand|r_?hand/i);
    owner.palm = findBone(bones, /right.*hand.*middle_?1$/i);
    owner.fingers = Object.keys(bones).filter((n) => /right.*hand.*(index|middle|ring|pinky)_?[123]$/i.test(n)).map((n) => bones[n]);
    owner.thumb = Object.keys(bones).filter((n) => /right.*hand.*thumb_?[23]$/i.test(n)).map((n) => bones[n]);
    // 쪼그려 앉기와 팔 뻗기에 쓰는 뼈 (Mixamo 이름)
    const fb = (re) => findBone(bones, re);
    const pose = {
      hips: fb(/hips$/i), spine: fb(/spine1$/i) || fb(/spine$/i), head: fb(/head$/i), neck: fb(/neck$/i),
      spine0: fb(/spine$/i), spine2: fb(/spine2$/i), lSh: fb(/leftshoulder$/i), rSh: fb(/rightshoulder$/i),
      lArm: fb(/leftarm$/i), lFore: fb(/leftforearm$/i), lHand: fb(/lefthand$/i),
      legs: [
        { up: fb(/leftupleg$/i), mid: fb(/leftleg$/i), low: fb(/leftfoot$/i) },
        { up: fb(/rightupleg$/i), mid: fb(/rightleg$/i), low: fb(/rightfoot$/i) },
      ],
    };
    if (pose.hips && pose.spine && pose.head && pose.lArm && pose.lFore && pose.lHand && pose.legs.every((l) => l.up && l.mid && l.low)) {
      const hipY = pose.hips.position.y;                      // 서 있을 때 엉덩이 높이(모델 단위)
      pose.drop = hipY * 0.62; pose.back = hipY * 0.16;
      owner.pose = pose;
    }
    owner.rig.visible = false;
}
if (CFG.dogModel) {
  prepNeed();
  loadGlb(CFG.dogModel, CFG.dogHeight, CFG.dogModelRot, dog.group, (wrap, model, clips, bones) => { prepGot(); applyDogModel(wrap, model, clips, bones); });
}
if (CFG.ownerModel) {
  prepNeed();
  loadGlb(CFG.ownerModel, CFG.ownerHeight, CFG.ownerModelRot, owner.group, (wrap, model, clips, bones) => { prepGot(); applyOwnerModel(wrap, model, clips, bones); });
}
/* 강아지·보호자를 페이지를 새로 고치지 않고 바꿔 끼운다 (배경은 그대로 두고 모델만 다시 읽는다) */
function disposeTree(root) {
  root.traverse((o) => {
    if (o.isMesh || o.isSkinnedMesh) {
      if (o.geometry) o.geometry.dispose();
      [].concat(o.material || []).forEach((m) => {
        if (!m) return;
        ['map', 'normalMap', 'roughnessMap', 'metalnessMap', 'emissiveMap', 'aoMap'].forEach((k) => { if (m[k]) m[k].dispose(); });
        m.dispose();
      });
    }
  });
}
let swapBusy = false;
/* 강아지 옷(조끼): 강아지마다 몸에 맞춘 조끼 모양(CFG.vests[강아지 번호])을 강아지 뼈대에 그대로 붙이고 무늬만 갈아 끼운다.
   그래서 옷 한 벌(무늬 한 장)을 올리면 모든 강아지가 입는다. 강아지를 바꾸면 새 강아지에 다시 붙인다 (wearInit 이 불러 준다) */
const VEST = { mesh: null, token: 0 };
function vestDetach() {
  VEST.token++;                                                // 읽는 중이던 것도 취소한다
  if (VEST.mesh) { DV.remove(VEST.mesh); VEST.mesh = null; }
}
function vestApply(it, quiet) {
  const G = it && it.dress;
  vestDetach();
  if (!G || !dog.model) return false;
  const url = CFG.vests && CFG.vests[CFG.dogModelId];
  if (!url) { if (!quiet) toast('이 강아지는 아직 옷 모양이 없어서 입힐 수 없어요.'); return false; }
  const token = VEST.token;
  DV.loadShape(url).then((shape) => DV.garmentTexture(G, shape).then((tex) => {
    if (token !== VEST.token || !dog.model) { if (tex) tex.dispose(); return; }           // 읽는 사이에 바뀌었다
    const sm = DV.attach(dog.model, shape, DV.garmentMaterial(G, tex));
    if (!sm) return;
    VEST.mesh = sm;
    if (TOON) { toonSweep(); toonOutline(sm, OUTLINE * 0.85, 0, dogCap()); }
  })).catch(() => { if (token === VEST.token && !quiet) toast('옷을 불러오지 못했어요.'); });
  return true;
}
function swapModel(kind, d) {
  if (swapBusy || !d || !d.url) return;
  const isDog = kind === 'dog', who = isDog ? dog : owner;
  swapBusy = true;
  if (!d.quiet) toast((d.name || '모델') + ' 불러오는 중...');
  const h = parseFloat(d.h) || (isDog ? 0.4 : 1.65), rot = parseFloat(d.rot) || 0;
  if (isDog) { CFG.dogHeight = h; CFG.dogModelRot = rot; CFG.dogWalkRef = parseFloat(d.walk) || 0.5; CFG.dogRunRef = parseFloat(d.run) || 2.2; dog.H = h; }
  else { CFG.ownerHeight = h; CFG.ownerModelRot = rot; CFG.ownerWalkRef = parseFloat(d.walk) || 1.0; CFG.ownerRunRef = parseFloat(d.run) || 3.0; if ('H' in owner) owner.H = h; }
  const old = who.model;
  loadGlb(d.url, h, rot, who.group, (wrap, model, clips, bones) => {
    if (isDog) vestDetach();                                 // 옷은 새 강아지에 다시 입힌다 (applyDogModel 안의 wearInit)
    if (old) { who.group.remove(old); disposeTree(old); }
    if (isDog) { ['head', 'face', 'neck', 'body'].forEach(wearClear); applyDogModel(wrap, model, clips, bones); }
    else applyOwnerModel(wrap, model, clips, bones);
    swapBusy = false;
    if (!d.quiet) toast(d.name ? d.name + '(으)로 바꿨습니다.' : '바꿨습니다.');
    else if (d.done) toast(d.done);
  }, () => { swapBusy = false; toast('모델을 읽지 못했습니다.'); });
}

/* ------------------------------------------------------------------ */
/* UI                                                                   */
/* ------------------------------------------------------------------ */
let toastTimer = 0;
function toast(msg) {
  const el = $('toast');
  $('toastText').textContent = msg;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 3200);
}
function fmtTime(sec) {
  sec = Math.floor(sec);
  const m = Math.floor(sec / 60), s = sec % 60;
  return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
}
function fmtDist(m) { return m >= 1000 ? (m / 1000).toFixed(2) + ' km' : Math.round(m) + ' m'; }
function show(id, on) { $(id).classList.toggle('hidden', !on); }
function pick(containerId, attr, value) {
  $(containerId).querySelectorAll('button').forEach((b) => b.classList.toggle('on', b.getAttribute(attr) === value));
}
function store(key, val) {
  try {
    if (val === undefined) return window.localStorage.getItem(key);
    window.localStorage.setItem(key, val);
  } catch (e) { /* 저장소를 못 쓰면 무시 */ }
  return null;
}

function dogStatus() {
  if (cafe.inside && dog.state === 'free') return cafeStatus();
  switch (dog.state) {
    case 'trick': return dog.trickOn ? '"' + TRICKS[dog.trick].label + '" 하는 중' : '보호자에게 오는 중';
    case 'sniff_go': case 'sniff': return '냄새 맡는 중';
    case 'treat': return '간식 발견';
    case 'poop': return '볼일 보는 중';
    case 'fetch_go': return '공 쫓는 중';
    case 'fetch_back': return '공 물고 오는 중';
    case 'rest': return '쉬는 중';
    case 'pet': return '기분 좋아하는 중';
    case 'drink': return dog.drinking || dog.atBowl ? '물 마시는 중' : '물 마시러 오는 중';
    case 'give': return '공 건네는 중';
    default:
      if (game.energy < 15) return '지쳤어요';
      if (game.water < 20) return '목말라해요';
      if (owner.speed > CFG.walkSpeed * 1.4) return '신나게 달리는 중';
      if (owner.speed > 0.3) return '나란히 걷는 중';
      return '기다리는 중';
  }
}

/* 개인기: 앉아, 손, 점프, 돌아 (아래쪽 버튼 또는 숫자 1~4) */
const TRICKS = { sit: { label: '앉아', time: 3.0 }, paw: { label: '손', time: 3.4 }, jump: { label: '점프', time: 1.6 }, spin: { label: '돌아', time: 1.8 } };
function doTrick(name) {
  if (!game.running || !TRICKS[name]) return;
  if (cafe.inside) { toast('카페에서는 마음껏 놀게 두세요. 개인기는 산책길에서 해요.'); return; }
  if (owner.sitting) { toast('일어난 뒤에 시켜 주세요.'); return; }
  if (owner.crouch > 0.3 || ['follow', 'sniff', 'sniff_go'].indexOf(dog.state) < 0) { toast(dog.state === 'trick' ? '하던 것부터 끝낼게요.' : '지금은 다른 일을 하고 있어요.'); return; }
  if (game.energy < 8 && (name === 'jump' || name === 'spin')) { toast(game.name + '가 지쳤어요. 벤치에서 쉬게 해 주세요.'); return; }
  if (game.auto) setAuto(false);
  dog.state = 'trick'; dog.trick = name; dog.trickOn = false; dog.timer = 0; dog.jumpY = 0; dog.tension = 0;
  toast(game.name + ', ' + TRICKS[name].label + '!');
}

function currentAction() {
  if (cafe.inside) {                                          // 애견카페 안: 나가기, 쓰다듬기, 부르기
    if (cafe.busy) return null;
    if (owner.pos.z - CAFE_Z < -9.3) return { type: 'cafeOut', label: '카페에서 나가기' };
    if (owner.sitting) return { type: 'stand', label: '일어나기' };
    const seat = cafeSeatNear();                              // 파라솔 의자 곁: 앉으면 같은 탁자의 보호자와 대화할 수 있다
    if (seat) return { type: 'cafeSit', label: '의자에 앉기', ref: seat };
    const d = Math.hypot(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z), F = dog.free;
    if (dog.state === 'free' && dog.petCool <= 0 && d < 1.6 && owner.speed < 0.3 && dog.speed < 0.6 && !dog.drinking) return { type: 'pet', label: '쓰다듬기' };
    if (dog.state === 'free' && F && F.mode !== 'come' && F.mode !== 'stay' && d > 2.5) return { type: 'call', label: game.name + ' 부르기' };
    return null;
  }
  if (owner.sitting) return { type: 'stand', label: '일어나기' };
  let best = null, bd = 2.4;
  poops.forEach((p) => {
    const d = Math.hypot(p.x - owner.pos.x, p.z - owner.pos.z);
    if (d < bd) { bd = d; best = { type: 'clean', label: '배변 치우기', ref: p }; }
  });
  if (best) return best;
  if (cafe.site && !cafe.busy && ['poop', 'fetch_go', 'fetch_back', 'give', 'drink', 'pet', 'trick'].indexOf(dog.state) < 0 && Math.hypot(owner.pos.x - cafe.site.doorX, owner.pos.z - cafe.site.doorZ) < 2.7) return { type: 'cafeIn', label: CFG.cafe.name + ' 들어가기' };
  if (shop.site && !shop.open && !shop.enter && !cafe.inside && Math.hypot(owner.pos.x - shop.site.doorX, owner.pos.z - shop.site.doorZ) < 2.7) return { type: 'shopIn', label: (SHOP.name || '애견상점') + ' 들어가기' };
  if (vet.site && !vet.open && !vet.enter && !cafe.inside && Math.hypot(owner.pos.x - vet.site.doorX, owner.pos.z - vet.site.doorZ) < 2.7) return { type: 'vetIn', label: (VET.name || '동물병원') + ' 들어가기' };
  if (game.water < 30 && dog.drinkCool <= 0 && (dog.state === 'follow' || dog.state === 'sniff') && owner.speed < 0.3) return { type: 'water', label: '물 주기' };
  if (dog.petCool <= 0 && (dog.state === 'follow' || dog.state === 'sniff') &&
      Math.hypot(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z) < 1.5 && owner.speed < 0.3) {
    return { type: 'pet', label: '쓰다듬기' };
  }
  return best;                                                // 벤치는 [행동] 대신 의자 위 [쉬기] 표시를 눌러 앉는다
}

function doAction() {
  if (!game.running) return;
  const a = currentAction();
  if (!a) return;
  if (a.type === 'stand') { standUp(); return; }
  if (a.type === 'cafeSit') { cafeSit(a.ref); return; }
  if (a.type === 'cafeIn') { cafeEnter(); return; }
  if (a.type === 'shopIn') { shopEnter(); return; }
  if (a.type === 'vetIn') { vetEnter(); return; }
  if (a.type === 'cafeOut') { cafeLeave(); return; }
  if (a.type === 'call') { freeNext(dog, 'come'); bark(1); toast(game.name + ', 이리 와!'); return; }
  if (a.type === 'clean') {
    scene.remove(a.ref.mesh);
    poops.splice(poops.indexOf(a.ref), 1);
    game.cleaned++;
    toast('깨끗하게 치웠습니다. 매너 점수가 올라갑니다.');
  } else if (a.type === 'water') {
    giveWater();
  } else if (a.type === 'pet') {
    dog.state = 'pet'; dog.timer = 3.4; dog.petCool = 8;
    game.pets++; game.happiness = clamp(game.happiness + 5, 0, 100);
    toast(game.name + ', 잘했어!');
  }
}
/* 벤치에 앉는다 (의자 위 [쉬기] 표시를 눌렀을 때) */
const SIT_NEAR = 3.4;
function sitOn(b) {
  if (!game.running || cafe.inside || owner.sitting || !b) return;
  if (Math.hypot(b.x - owner.pos.x, b.z - owner.pos.z) > SIT_NEAR) { toast('벤치 가까이 가서 눌러 주세요.'); return; }
  owner.sitting = true; owner.bench = b;
  const fwd = owner.model ? 0.3 : 0.2;                           // 보는 쪽(의자 앞쪽)으로 조금 나와 앉는다. 종아리가 널 안에 들어가지 않게
  owner.pos.set(b.x + Math.sin(b.heading) * fwd, 0, b.z + Math.cos(b.heading) * fwd);
  owner.heading = b.heading;
  if (dog.state === 'follow' || dog.state === 'sniff' || dog.state === 'sniff_go' || dog.state === 'treat') dog.state = 'rest';
  actMenu(false);
  toast('벤치에서 쉬는 동안 체력이 회복됩니다. [행동]을 누르면 일어납니다.');
}
/* 물 주기: 보호자가 앉아 물그릇을 내밀면 강아지가 다가와 마신다. 수분이 차고 체력도 조금 돌아온다 */
const waterBowl = new THREE.Group();
(function buildBowl() {
  const bowl = new THREE.Mesh(new THREE.CylinderGeometry(1, 0.78, 0.5, 18, 1, true), mat(0x3f7fd0, { roughness: 0.5, side: THREE.DoubleSide }));
  const base = new THREE.Mesh(new THREE.CircleGeometry(0.78, 18).rotateX(-Math.PI / 2), mat(0x356bb0, { roughness: 0.6 }));
  const wat = new THREE.Mesh(new THREE.CircleGeometry(0.93, 18).rotateX(-Math.PI / 2), mat(0x9fd6f2, { roughness: 0.15 }));
  bowl.position.y = 0.25; base.position.y = 0.012; wat.position.y = 0.36; bowl.castShadow = true;
  waterBowl.add(bowl, base, wat); waterBowl.visible = false; scene.add(waterBowl);
}());
function giveWater() {
  if (!game.running || owner.sitting) return;
  if (cafe.inside) { toast('카페에서는 급수대에서 스스로 물을 마셔요.'); return; }
  if (dog.state === 'drink') return;
  if (dog.state !== 'follow' && dog.state !== 'sniff' && dog.state !== 'sniff_go') { toast('지금은 물을 줄 수 없어요. 강아지가 하던 일을 마치면 주세요.'); return; }
  if (game.water > 92) { toast(game.name + '는 아직 목마르지 않아요.'); return; }
  if (dog.drinkCool > 0) return;
  dog.state = 'drink'; dog.timer = 4.4; dog.drinkCool = 6; dog.drinking = false; dog.lapT = 0; dog.atBowl = false; dog.bowlWait = 0;
  const dx = dog.pos.x - owner.pos.x, dz = dog.pos.z - owner.pos.z, d = Math.hypot(dx, dz);
  const ux = d > 0.05 ? dx / d : Math.sin(owner.heading), uz = d > 0.05 ? dz / d : Math.cos(owner.heading);
  dog.reach = dogReach();
  const bd = clamp(d - dog.reach, 0.46, 0.62);
  dog.bowl = { x: owner.pos.x + ux * bd, z: owner.pos.z + uz * bd, r: clamp(CFG.dogHeight * 0.26, 0.085, 0.16) };
  if (game.auto) setAuto(false);
  game.drinks++;
  toast(game.name + ', 물 마시자!');
}
/* 강아지 몸 가운데에서 고개를 숙였을 때 코끝까지의 수평 거리 */
const _nose = new THREE.Vector3();
function dogReach(D = dog) {
  const h = D.gait ? D.gait.head : D.bones ? D.bones.head : null, H = D.H;
  let f = H * 0.5;
  if (h) {
    const ry = D.group.rotation.y;
    h.getWorldPosition(_nose);
    f = (_nose.x - D.group.position.x) * Math.sin(ry) + (_nose.z - D.group.position.z) * Math.cos(ry);
  }
  return clamp(f, H * 0.25, H * 1.1) + H * 0.2;
}
/* 할짝할짝 물 마시는 소리 */
function lapSound() {
  if (sound.mode === 'off' || !sound.ctx) return;
  const ctx = sound.ctx, t = ctx.currentTime, src = ctx.createBufferSource(), f = ctx.createBiquadFilter(), g = ctx.createGain();
  src.buffer = sound.noise; src.playbackRate.value = 0.5 + Math.random() * 0.25; f.type = 'bandpass'; f.frequency.value = 650 + Math.random() * 500; f.Q.value = 2.2;
  g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.16, t + 0.012); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.09);
  src.connect(f); f.connect(g); g.connect(ctx.destination); src.start(t); src.stop(t + 0.1);
}
function standUp(lost) {
  if (!owner.sitting) return;
  const b = owner.bench;
  owner.sitting = false; owner.bench = null;
  if (b && b.stool) { cafeUnsit(b, lost === true); return; }     // 애견카페의 파라솔 의자
  if (b) owner.pos.set(b.x + Math.sin(b.heading) * 1.5, 0, b.z + Math.cos(b.heading) * 1.5);   // 의자 앞쪽(트인 쪽)으로 일어선다
  if (dog.state === 'rest') dog.state = 'follow';
}

function throwBall() {
  if (!game.running || ball.active || owner.sitting) return;
  if (cafe.inside) { toast('카페 안에서는 공을 던지지 않아요.'); return; }
  if (dog.state !== 'follow' && dog.state !== 'sniff' && dog.state !== 'sniff_go') return;
  if (owner.crouch > 0.2) return;
  if (game.energy < 10) { toast('강아지가 지쳤어요. 벤치에서 쉬어 주세요.'); return; }
  const h = owner.heading;
  ball.active = true; ball.held = false; ball.mesh.visible = true;
  ball.mesh.position.set(owner.pos.x + Math.sin(h) * 0.4, 1.35, owner.pos.z + Math.cos(h) * 0.4);
  ball.vel.set(Math.sin(h) * 8.5, 5.2, Math.cos(h) * 8.5);
  dog.state = 'fetch_go'; dog.timer = 0; dog.tension = 0;
  bark(3);                                             // 공을 쫓아 멀리 달려갈 때
}
function endFetch(success) {
  ball.active = false; ball.held = false; ball.mesh.visible = false;
  dog.state = 'follow';
  if (success) {
    game.fetches++;
    game.happiness = clamp(game.happiness + 8, 0, 100);
    game.energy = clamp(game.energy - 4, 0, 100);
    toast('공을 물어 왔어요!');
  }
}

/* ------------------------------------------------------------------ */
/* 업데이트                                                              */
/* ------------------------------------------------------------------ */
function updateOwner(dt) {
  let ix = (keys.right ? 1 : 0) - (keys.left ? 1 : 0) + joy.x;
  let iy = (keys.up ? 1 : 0) - (keys.down ? 1 : 0) + joy.y;
  let len = Math.hypot(ix, iy);
  if (len > 1) { ix /= len; iy /= len; len = 1; }
  // 쓰다듬거나 공을 받는 동안에는 앉아서 강아지를 본다
  owner.crouchWant = dog.state === 'pet' ? dog.timer > 0.6 : dog.state === 'drink' ? dog.timer > 0.6 : dog.state === 'give' ? dog.timer < 1.45 : false;
  if (dog.state === 'pet' || dog.state === 'give' || dog.state === 'drink') {
    owner.speed = 0;
    const fx = dog.state === 'drink' ? dog.bowl.x : dog.pos.x, fz = dog.state === 'drink' ? dog.bowl.z : dog.pos.z;
    owner.heading = lerpAngle(owner.heading, Math.atan2(fx - owner.pos.x, fz - owner.pos.z), 1 - Math.exp(-8 * dt));
    return;
  }
  if (owner.sitting) {
    owner.speed = 0;
    if (len > 0.3) standUp(); else return;
  }
  let mx = 0, mz = 0, sp = 0, run = false;
  if (len > 0.08) {
    if (game.auto && len > 0.4) setAuto(false);            // 직접 움직이면 자동 걷기를 끈다
    run = keys.shift || runToggle;
    sp = (run ? CFG.runSpeed : CFG.walkSpeed) * len;
    const fx = -Math.sin(cam.yaw), fz = -Math.cos(cam.yaw), rx = Math.cos(cam.yaw), rz = -Math.sin(cam.yaw);
    mx = fx * iy + rx * ix; mz = fz * iy + rz * ix;
    if (WARP) mz -= bendS(owner.pos.x, owner.pos.z) * mx;       // 화면에서 누른 방향 그대로 가도록 강변의 굽이만큼 되돌린다
  } else if (game.auto) {
    // 자동 걷기: 보행로를 따라 걷고, 강아지가 볼일을 보거나 냄새를 맡으면 기다린다
    const busy = dog.state === 'trick' || dog.state === 'sniff' || dog.state === 'poop' || dog.state === 'fetch_go' || dog.state === 'fetch_back' || (dog.state === 'treat' && dog.tension > 0.2);
    if (poops.length) {                                       // 배변이 있으면 가서 치운다
      const pp = poops[0], d = Math.hypot(pp.x - owner.pos.x, pp.z - owner.pos.z);
      if (d < 1.6) { doAction(); }
      else { mx = pp.x - owner.pos.x; mz = pp.z - owner.pos.z; sp = CFG.walkSpeed; }
    } else if (!busy) {
      if (WORLD) { const tg = parkAutoTarget(); mx = tg[0] - owner.pos.x; mz = tg[1] - owner.pos.z; sp = CFG.walkSpeed; }
      else {
        if (owner.pos.x < COURSE.x0 + 8) game.autoDir = 1; else if (owner.pos.x > COURSE.x1 - 8) game.autoDir = -1;
        mx = game.autoDir * 5; mz = AUTO_LANE_Z - owner.pos.z; sp = CFG.walkSpeed;
      }
    }
  }
  if (sp > 0) {
    const ml = Math.hypot(mx, mz) || 1; mx /= ml; mz /= ml;
    const ox = owner.pos.x, oz = owner.pos.z;
    owner.pos.x += mx * sp * dt; owner.pos.z += mz * sp * dt;
    collide(owner.pos, 0.35);
    const moved = Math.hypot(owner.pos.x - ox, owner.pos.z - oz);
    owner.heading = lerpAngle(owner.heading, Math.atan2(mx, mz), 1 - Math.exp(-10 * dt));
    owner.speed = moved / dt;
    owner.phase += moved * 3.6;
    stepSound(moved, run);
    if (!cafe.inside) {
      game.distance += moved;
      game.happiness = clamp(game.happiness + moved * 0.08, 0, 100);
      game.energy = clamp(game.energy - moved * (run ? 0.12 : 0.06), 0, 100);
      game.water = clamp(game.water - moved * (run ? 0.2 : 0.12), 0, 100);    // 걷고 뛸수록 목이 마르다
    }
    // 자동 걷기 중에는 시점이 천천히 등 뒤로 돌아온다
    if (game.auto && dragId === null) cam.yaw = lerpAngle(cam.yaw, owner.heading + Math.PI, 1 - Math.exp(-0.8 * dt));
    owner.turning = false;
  } else {
    owner.speed = 0;
    // 서 있을 때 강아지가 등 뒤로 가면 몸을 돌려 강아지 쪽을 본다
    const dd = Math.hypot(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z);
    if (dd > 0.5) {
      const want = Math.atan2(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z);
      let diff = want - owner.heading; diff = Math.abs(Math.atan2(Math.sin(diff), Math.cos(diff)));
      if (diff > 1.75) owner.turning = true; else if (diff < 0.3) owner.turning = false;
      if (owner.turning) {
        owner.heading = lerpAngle(owner.heading, want, 1 - Math.exp(-4.5 * dt));
        owner.phase += dt * 5;
      }
    } else owner.turning = false;
  }
}
const AUTO_LANE_Z = -4.2;
function setAuto(on) {
  if (cafe.inside) { if (on) toast('카페 안에서는 자동 걷기를 쓰지 않아요.'); return; }
  game.auto = !!on;
  if (game.auto) {
    if (owner.sitting) standUp();
    // 지금 보는 방향에 가까운 쪽으로 걷는다
    game.autoDir = Math.sin(owner.heading) >= 0 ? 1 : -1;
  }
  $('btnAuto').classList.toggle('on', game.auto);
  $('btnAutoPad').classList.toggle('on', game.auto);
  $('btnAuto').textContent = game.auto ? '자동 걷기 끄기' : '자동 걷기';
  toast(game.auto ? '자동으로 걷습니다. 방향키를 누르면 꺼집니다.' : '자동 걷기를 껐습니다.');
}

/* 뼈를 목표 지점 쪽으로 향하게 한다 (팔 뻗기) */
const _aa = new THREE.Vector3(), _ab = new THREE.Vector3(), _aq = new THREE.Quaternion(), _ai = new THREE.Quaternion(), _ap = new THREE.Quaternion();
function aimBone(bone, child, target, w) {
  bone.getWorldPosition(_aa); child.getWorldPosition(_ab);
  _ab.sub(_aa).normalize();
  _aa.subVectors(target, _aa).normalize();
  _aq.setFromUnitVectors(_ab, _aa);
  _ai.identity().slerp(_aq, w);
  bone.parent.getWorldQuaternion(_ap);
  bone.quaternion.premultiply(_ap).premultiply(_ai).premultiply(_ap.invert());
  bone.updateMatrixWorld(true);
}
/* 쪼그려 앉아 왼손을 강아지 쪽으로 내미는 자세 (애니메이션 위에 덧입힌다) */
const _reach = new THREE.Vector3();
function applyOwnerCrouch(dt, t) {
  const P = owner.pose;
  owner.crouch += ((owner.crouchWant ? 1 : 0) - owner.crouch) * (1 - Math.exp(-7 * dt));
  const c = owner.crouch;
  if (!P || c < 0.01) return;
  const root = owner.group;
  P.hips.position.y -= P.drop * c; P.hips.position.z -= P.back * c;
  rotBone(P.spine, root, AX_X, 0.5 * c);
  rotBone(P.head, root, AX_X, -0.1 * c);
  for (let i = 0; i < 2; i++) {
    const L = P.legs[i];
    rotBone(L.up, root, AX_X, -1.72 * c);
    rotBone(L.mid, root, AX_X, 2.42 * c);
    rotBone(L.low, root, AX_X, -0.7 * c);
  }
  owner.group.updateMatrixWorld(true);
  // 손이 닿을 곳: 쓰다듬을 때는 머리와 등, 공을 받을 때는 강아지 입
  if (dog.state === 'give') dogMouth(_reach);
  else {
    if (dog.bones && dog.bones.head) dog.bones.head.getWorldPosition(_reach); else _reach.set(dog.pos.x, 0.5, dog.pos.z);
    const stroke = Math.sin(t * 6) * 0.05 - 0.04;
    _reach.x += Math.sin(dog.heading) * stroke; _reach.z += Math.cos(dog.heading) * stroke;
    _reach.y += CFG.dogHeight * 0.2;
  }
  const w = clamp((c - 0.35) / 0.5, 0, 1);
  aimBone(P.lArm, P.lFore, _reach, w);
  aimBone(P.lFore, P.lHand, _reach, w);
}

/* 자세 보정: 걷기 동작에서 상체가 뒤로 젖혀지고 어깨가 뒤로 넘어가는 것을 바로잡는다 */
const POSE = { spine: 0.2, chest: 0.08, sh: 0.22, neck: -0.12 };
function applyOwnerPosture() {
  const P = owner.pose;
  if (!P) return;
  const k = (1 - clamp(owner.crouch, 0, 1)) * (owner.sitting ? 0.3 : 1), root = owner.group;
  if (k < 0.01) return;
  rotBone(P.spine0 || P.spine, root, AX_X, POSE.spine * k);      // 허리부터 앞으로 살짝
  if (P.spine2) rotBone(P.spine2, root, AX_X, POSE.chest * k);   // 가슴을 편다
  if (P.lSh) rotBone(P.lSh, root, AX_Y, -POSE.sh * k);           // 어깨를 앞으로
  if (P.rSh) rotBone(P.rSh, root, AX_Y, POSE.sh * k);
  if (P.neck) rotBone(P.neck, root, AX_X, POSE.neck * k);        // 고개는 숙여지지 않게 되돌린다
}

/* 시선: 강아지가 가는 쪽(강아지 바로 앞 지점)을 고개를 돌려 바라본다 */
const _gaze = new THREE.Vector3(), _eye = new THREE.Vector3();
function applyOwnerGaze(dt) {
  const P = owner.pose;
  if (!P) return;
  const lead = 0.35 + Math.min(1.2, dog.speed * 0.45);
  _gaze.set(dog.pos.x + Math.sin(dog.heading) * lead, CFG.dogHeight * 0.8, dog.pos.z + Math.cos(dog.heading) * lead);
  P.head.getWorldPosition(_eye);
  const dx = _gaze.x - _eye.x, dz = _gaze.z - _eye.z, flat = Math.hypot(dx, dz);
  let yaw = Math.atan2(dx, dz) - owner.heading;
  yaw = Math.atan2(Math.sin(yaw), Math.cos(yaw));
  // 거의 등 뒤에 있으면 억지로 돌리지 않고 정면으로 되돌린다
  const behind = clamp((Math.abs(yaw) - 2.0) / 0.6, 0, 1);
  let wantYaw = clamp(yaw, -1.15, 1.15) * (1 - behind);
  let wantPitch = clamp(Math.atan2(_eye.y - _gaze.y, Math.max(0.2, flat)) * 0.75, 0, 0.62) * (1 - behind);
  if (owner.crouch > 0.3) wantPitch *= 0.5;                 // 앉으면 이미 몸이 숙여져 있다
  const k = 1 - Math.exp(-5 * dt);
  owner.gazeYaw = (owner.gazeYaw || 0) + (wantYaw - (owner.gazeYaw || 0)) * k;
  owner.gazePitch = (owner.gazePitch || 0) + (wantPitch - (owner.gazePitch || 0)) * k;
  const root = owner.group, y = owner.gazeYaw, x = owner.gazePitch;
  if (P.neck) {
    rotBone(P.spine, root, AX_Y, y * 0.15);
    rotBone(P.neck, root, AX_Y, y * 0.35); rotBone(P.neck, root, AX_X, x * 0.4);
    rotBone(P.head, root, AX_Y, y * 0.5); rotBone(P.head, root, AX_X, x * 0.6);
  } else {
    rotBone(P.spine, root, AX_Y, y * 0.2);
    rotBone(P.head, root, AX_Y, y * 0.8); rotBone(P.head, root, AX_X, x);
  }
}

function animateOwner(dt, t) {
  owner.group.position.copy(owner.pos);
  owner.group.rotation.y = warpYaw(owner.heading, owner.pos.x, owner.pos.z);
  if (owner.model) {
    if (owner.anim) owner.anim.update(dt, owner.speed, owner.sitting);
    if (owner.anim) applyOwnerCrouch(dt, t);
    if (owner.anim) applyOwnerGaze(dt);
    if (owner.anim) applyOwnerPosture();
    // 손잡이를 쥔 손: 손가락을 말아 쥔다 (애니메이션이 매 프레임 덮어쓰므로 누적되지 않음)
    if (owner.anim && owner.fingers) {
      for (let i = 0; i < owner.fingers.length; i++) owner.fingers[i].quaternion.multiply(GRIP_Q);
      for (let i = 0; i < owner.thumb.length; i++) owner.thumb[i].quaternion.multiply(GRIP_THUMB_Q);
    }
    if (owner.anim && owner.sitting && cafe.inside && cafe.seat) eatTick(owner.eat || (owner.eat = { item: null, t: 0, next: 3 }), owner.model, 'me', dt, owner.group.rotation.y);   // 카페: 먹고 마시기
    else owner.model.position.y = owner.speed > 0.2 ? Math.abs(Math.sin(owner.phase)) * 0.04 : 0;
    return;
  }
  const k = 1 - Math.exp(-12 * dt);
  let legA = 0, sitY = 0, armL = 0, armR = -0.45;
  owner.crouch += ((owner.crouchWant ? 1 : 0) - owner.crouch) * k;
  if (owner.sitting) { sitY = -0.36; }
  else if (owner.crouch > 0.05) { sitY = -0.42 * owner.crouch; armL = -1.0 * owner.crouch; }
  else if (owner.speed > 0.2) {
    const amp = owner.speed > CFG.walkSpeed * 1.4 ? 0.9 : 0.55;
    legA = Math.sin(owner.phase) * amp; armL = -legA * 0.8;
    armR = -0.45 + legA * 0.15;
  }
  owner.rig.position.y += (sitY + (owner.speed > 0.2 ? Math.abs(Math.sin(owner.phase)) * 0.03 : Math.sin(t * 2) * 0.004) - owner.rig.position.y) * k;
  const sitRot = owner.sitting ? -Math.PI / 2 : -1.3 * owner.crouch;
  owner.legL.rotation.x += (sitRot + legA - owner.legL.rotation.x) * k;
  owner.legR.rotation.x += (sitRot - legA - owner.legR.rotation.x) * k;
  owner.armL.rotation.x += (armL - owner.armL.rotation.x) * k;
  owner.armR.rotation.x += (armR - owner.armR.rotation.x) * k;
}

function dogMove(tx, tz, maxSp, dt) {
  const dx = tx - dog.pos.x, dz = tz - dog.pos.z, d = Math.hypot(dx, dz);
  if (d < 0.04) { dog.speed = 0; return d; }
  const step = Math.min(d, maxSp * dt);
  const ox = dog.pos.x, oz = dog.pos.z;
  dog.pos.x += dx / d * step; dog.pos.z += dz / d * step;
  collide(dog.pos, 0.22);
  dog.heading = lerpAngle(dog.heading, Math.atan2(dx, dz), 1 - Math.exp(-12 * dt));
  const moved = Math.hypot(dog.pos.x - ox, dog.pos.z - oz);
  dog.speed = moved / dt;
  dog.phase += moved * 9;
  return d - step;
}
function faceOwner(dt) {
  dog.heading = lerpAngle(dog.heading, Math.atan2(owner.pos.x - dog.pos.x, owner.pos.z - dog.pos.z), 1 - Math.exp(-6 * dt));
}

function updateDog(dt) {
  const tired = game.energy < 15;
  const cap = tired ? 1.1 : 6;
  const odx = dog.pos.x - owner.pos.x, odz = dog.pos.z - owner.pos.z;
  const od = Math.hypot(odx, odz);
  dog.petCool -= dt;
  dog.speed = 0;

  if (owner.sitting && (dog.state === 'follow' || dog.state === 'sniff' || dog.state === 'sniff_go')) dog.state = 'rest';

  switch (dog.state) {
    case 'follow': {
      dog.wanderT -= dt;
      if (dog.wanderT <= 0) {
        dog.wanderT = 1.5 + Math.random() * 2.5;
        dog.wx = (Math.random() - 0.5) * 1.5; dog.wz = (Math.random() - 0.35) * 1.4;
      }
      const h = owner.heading, fx = Math.sin(h), fz = Math.cos(h), sx = Math.cos(h), sz = -Math.sin(h);
      const moving = owner.speed > 0.3;
      const lead = (moving ? 1.2 : 0.6) + (moving ? dog.wz * 0.7 : 0);
      const side = -0.95 + (moving ? dog.wx * 0.7 : 0);
      const tx = owner.pos.x + fx * lead + sx * side, tz = owner.pos.z + fz * lead + sz * side;
      const d = Math.hypot(tx - dog.pos.x, tz - dog.pos.z);
      if (d > 0.3) dogMove(tx, tz, clamp(d * 2.6, 0.5, cap), dt);
      else if (!moving) faceOwner(dt);

      // 배변
      if (game.distance > game.nextPoop && moving) {
        dog.state = 'poop'; dog.timer = 3.6; bark(1); break;
      }
      // 간식
      let nt = null, nd = 7;
      for (let i = 0; i < treats.length; i++) {
        const t = treats[i];
        if (t.skipUntil > game.time) continue;
        const td = Math.hypot(t.x - dog.pos.x, t.z - dog.pos.z);
        if (td < nd) { nd = td; nt = t; }
      }
      if (nt) { dog.state = 'treat'; dog.treat = nt; dog.timer = 0; dog.tension = 0; bark(2); break; }
      // 냄새 맡기
      dog.sniffCool -= dt;
      if (dog.sniffCool <= 0 && !tired) {
        let best = null, bd = 6;
        for (let i = 0; i < interests.length; i++) {
          const it = interests[i];
          const idist = Math.hypot(it.x - dog.pos.x, it.z - dog.pos.z);
          if (idist < bd && Math.hypot(it.x - owner.pos.x, it.z - owner.pos.z) < dog.leashLen + it.r) { bd = idist; best = it; }
        }
        if (best) {
          const ddx = dog.pos.x - best.x, ddz = dog.pos.z - best.z, dl = Math.hypot(ddx, ddz) || 1;
          dog.target = { x: best.x + ddx / dl * (best.r + 0.45), z: best.z + ddz / dl * (best.r + 0.45), ix: best.x, iz: best.z };
          dog.state = 'sniff_go'; dog.timer = 5; dog.tension = 0;
          dog.sniffCool = 9 + Math.random() * 9;
        } else {
          dog.sniffCool = 1.5;
        }
      }
      break;
    }
    case 'treat': {
      const t = dog.treat;
      dog.timer += dt;
      const rem = dogMove(t.x, t.z, Math.min(cap, 3.4), dt);
      if (rem < 0.45) {
        game.treats++;
        game.happiness = clamp(game.happiness + 4, 0, 100);
        game.energy = clamp(game.energy + 3, 0, 100);
        placeTreat(t);
        dog.state = 'follow'; dog.treat = null;
        toast('간식을 찾았어요! (' + game.treats + '개)');
      } else if (dog.tension > 1.1 || dog.timer > 7) {
        t.skipUntil = game.time + 8;
        dog.state = 'follow'; dog.treat = null;
        if (!game.pullToast) { game.pullToast = true; toast('강아지가 간식 쪽으로 가고 싶어해요. 가까이 가 보세요.'); }
      }
      break;
    }
    case 'sniff_go': {
      dog.timer -= dt;
      const rem = dogMove(dog.target.x, dog.target.z, Math.min(cap, 2.2), dt);
      if (rem < 0.2) { dog.state = 'sniff'; dog.timer = 2.6 + Math.random() * 2.2; dog.tension = 0; }
      else if (dog.timer <= 0 || dog.tension > 0.8) dog.state = 'follow';
      break;
    }
    case 'sniff': {
      dog.timer -= dt;
      dog.heading = lerpAngle(dog.heading, Math.atan2(dog.target.ix - dog.pos.x, dog.target.iz - dog.pos.z), 1 - Math.exp(-8 * dt));
      game.happiness = clamp(game.happiness + 1.4 * dt, 0, 100);
      if (dog.timer <= 0) dog.state = 'follow';
      else if (dog.tension > 0.5) { dog.state = 'follow'; game.happiness = clamp(game.happiness - 1.5, 0, 100); }
      break;
    }
    case 'poop': {
      dog.timer -= dt;
      if (dog.timer <= 0) {
        spawnPoop(dog.pos.x - Math.sin(dog.heading) * 0.35, dog.pos.z - Math.cos(dog.heading) * 0.35);
        game.pooped++;
        game.nextPoop = game.distance + 200 + Math.random() * 160;
        dog.state = 'follow';
        toast('배변을 했어요. 가까이 가서 치워 주세요. (E 키)');
      }
      break;
    }
    case 'fetch_go': {
      dog.timer += dt;
      const bp = ball.mesh.position;
      const rem = dogMove(bp.x, bp.z, Math.min(cap, 5.5), dt);
      if (rem < 0.28 && bp.y < 0.35) { ball.held = true; dog.state = 'fetch_back'; dog.timer = 0; }
      else if (dog.tension > 1.5 || dog.timer > 12) endFetch(false);
      break;
    }
    case 'fetch_back': {
      dog.timer += dt;
      if (od > 0.62) dogMove(owner.pos.x, owner.pos.z, Math.min(cap, 4.2), dt);
      else { dog.state = 'give'; dog.timer = 0; }
      if (dog.timer > 15) endFetch(false);
      break;
    }
    case 'give': {
      // 보호자가 앉아서 손을 내밀고, 강아지가 문 공을 건넨다
      dog.timer += dt;
      faceOwner(dt);
      if (dog.timer > 1.0 && ball.held === true) ball.held = 'owner';
      if (dog.timer > 1.9) endFetch(true);
      break;
    }
    case 'rest': {
      if (!owner.sitting) { dog.state = 'follow'; break; }
      const b = owner.bench;
      const tx = b.x + Math.sin(b.heading) * 0.9 - Math.cos(b.heading) * 0.75;
      const tz = b.z + Math.cos(b.heading) * 0.9 + Math.sin(b.heading) * 0.75;
      if (Math.hypot(tx - dog.pos.x, tz - dog.pos.z) > 0.25) dogMove(tx, tz, 2.5, dt);
      else faceOwner(dt);
      game.energy = clamp(game.energy + 7 * dt, 0, 100);
      game.happiness = clamp(game.happiness + 0.3 * dt, 0, 100);
      break;
    }
    case 'trick': {
      // 개인기: 보호자 앞으로 와서 마주 본 뒤 시킨 동작을 한다
      dog.timer += dt;
      if (!dog.trickOn) {
        const fx = owner.pos.x + Math.sin(owner.heading) * 1.0, fz = owner.pos.z + Math.cos(owner.heading) * 1.0;
        const rem = Math.hypot(fx - dog.pos.x, fz - dog.pos.z);
        if (rem > 0.35 && dog.timer < 3) dogMove(fx, fz, Math.min(cap, 3), dt);
        else { dog.trickOn = true; dog.timer = 0; dog.spin0 = null; }
        break;
      }
      const T = dog.timer, tr = dog.trick;
      if (tr === 'spin') {
        if (dog.spin0 === null) dog.spin0 = dog.heading;
        const u = clamp(T / 1.5, 0, 1), e = u * u * (3 - 2 * u);
        dog.heading = dog.spin0 + e * TAU * 2;              // 제자리에서 두 바퀴
        if (u < 1) dog.speed = 1.3;                          // 다리는 걷는 모양으로
      } else {
        faceOwner(dt);
        if (tr === 'jump') dog.jumpY = T < 1.3 ? Math.max(0, Math.sin(Math.PI * ((T % 0.65) / 0.65))) * CFG.dogHeight * 0.75 : 0;
      }
      if (T >= TRICKS[tr].time) {
        dog.state = 'follow'; dog.trickOn = false; dog.jumpY = 0; dog.trick = '';
        game.tricks = (game.tricks || 0) + 1;
        game.happiness = clamp(game.happiness + 4, 0, 100);
        game.energy = clamp(game.energy - (tr === 'jump' || tr === 'spin' ? 2 : 0.5), 0, 100);
        toast(game.name + ', 잘했어!');
      }
      break;
    }
    case 'drink': {
      // 보호자가 내려놓은 물그릇 앞으로 가서 고개를 숙이고 마신다
      const B = dog.bowl, R = dog.reach;
      let bx = B.x - dog.pos.x, bz = B.z - dog.pos.z, bd = Math.hypot(bx, bz);
      if (!dog.atBowl) {
        dog.timer = Math.max(3.75, dog.timer - dt); dog.bowlWait += dt;
        if (bd > R + 0.04) dogMove(B.x - bx / bd * R, B.z - bz / bd * R, 1.7, dt);
        else if (bd < R - 0.05) {                              // 너무 가까우면 한두 걸음 물러선다
          const st = Math.min(R - bd, 0.55 * dt), k = bd > 0.01 ? 1 / bd : 0;
          dog.pos.x -= (k ? bx * k : Math.sin(dog.heading)) * st; dog.pos.z -= (k ? bz * k : Math.cos(dog.heading)) * st;
          collide(dog.pos, 0.22);
          dog.speed = 0.5; dog.phase += st * 9;
          if (k) dog.heading = lerpAngle(dog.heading, Math.atan2(bx, bz), 1 - Math.exp(-8 * dt));
        } else dog.atBowl = true;
        if (!dog.atBowl && dog.bowlWait > 3) {                 // 길이 막혀 못 닿으면 그릇을 코앞으로 당겨 준다
          dog.atBowl = true;
          if (bd > 0.01) { B.x = dog.pos.x + bx / bd * R; B.z = dog.pos.z + bz / bd * R; }
          else { B.x = dog.pos.x + Math.sin(dog.heading) * R; B.z = dog.pos.z + Math.cos(dog.heading) * R; }
        }
        if (dog.atBowl) dog.speed = 0;
      } else {
        dog.timer -= dt; dog.speed = 0;
        dog.heading = lerpAngle(dog.heading, Math.atan2(bx, bz), 1 - Math.exp(-9 * dt));
      }
      dog.drinking = dog.atBowl && dog.timer < 3.7 && dog.timer > 0.45;
      if (dog.drinking) {
        game.water = clamp(game.water + 31 * dt, 0, 100);
        dog.lapT -= dt; if (dog.lapT <= 0) { dog.lapT = 0.23 + Math.random() * 0.08; lapSound(); }
      }
      if (dog.timer <= 0) {
        dog.state = 'follow'; dog.drinking = false;
        game.energy = clamp(game.energy + 8, 0, 100); game.happiness = clamp(game.happiness + 3, 0, 100);
        toast(game.name + '가 물을 시원하게 마셨어요.');
      }
      break;
    }
    case 'pet': {
      // 보호자 앞으로 다가와 앉아서 쓰다듬을 받는다
      dog.timer -= dt;
      if (od > 0.62) dogMove(owner.pos.x, owner.pos.z, 1.6, dt);
      else faceOwner(dt);
      if (dog.timer <= 0) dog.state = 'follow';
      break;
    }
  }

  // 리드줄 길이 제한
  const fetching = dog.state === 'fetch_go' || dog.state === 'fetch_back' || dog.state === 'give';
  if (fetching) dog.leashLen = Math.min(15, dog.leashLen + 14 * dt);
  else dog.leashLen = Math.max(CFG.leash, dog.leashLen - 5 * dt);
  const dx = dog.pos.x - owner.pos.x, dz = dog.pos.z - owner.pos.z, d = Math.hypot(dx, dz);
  const limit = Math.max(dog.leashLen, fetching ? 0 : Math.min(d, dog.leashLen));
  if (d > limit) {
    dog.pos.x = owner.pos.x + dx / d * limit;
    dog.pos.z = owner.pos.z + dz / d * limit;
    collide(dog.pos, 0.22);
    dog.tension += dt;
    if (dog.speed < 0.5) { dog.speed = owner.speed; dog.phase += owner.speed * dt * 9; }
  } else {
    dog.tension = Math.max(0, dog.tension - dt * 2);
  }

  if (tired && !game.tiredToast) { game.tiredToast = true; toast('강아지가 지쳤어요. 벤치에 앉아 쉬어 주세요.'); }
  if (game.energy > 40) game.tiredToast = false;
  // 목마름: 가만히 있어도 조금씩 마르고, 바닥나면 기분과 체력이 떨어진다
  dog.drinkCool -= dt;
  if (dog.state !== 'drink') game.water = clamp(game.water - 0.07 * dt, 0, 100);
  if (game.water < 25 && !game.thirstToast) { game.thirstToast = true; toast(game.name + '가 목말라해요. [행동]에서 물을 주세요.'); }
  if (game.water > 50) game.thirstToast = false;
  if (game.water <= 3) { game.happiness = clamp(game.happiness - 0.6 * dt, 0, 100); game.energy = clamp(game.energy - 0.25 * dt, 0, 100); }
  waterBowl.visible = dog.state === 'drink' && owner.crouch > 0.45;      // 보호자가 앉으면 내려놓고, 일어설 때 거둔다
  if (waterBowl.visible) { waterBowl.position.set(dog.bowl.x, 0.03, dog.bowl.z); waterBowl.scale.setScalar(dog.bowl.r); }
}

function animateDog(dt, t, D = dog) {
  const st = D.free && D.state === 'free' ? (D.free.pose || 'free') : D.state, M = D.mood || game;
  if (DBG.dog && D === dog) { Object.assign(dog, DBG.dog); if (DBG.pos) D.pos.set(DBG.pos[0], 0, DBG.pos[1]); }   // 자동 점검용: 자세 고정
  D.group.position.copy(D.pos);
  D.group.position.y += D.jumpY || 0;
  D.group.rotation.y = warpYaw(D.heading, D.pos.x, D.pos.z);
  const moving = D.speed > 0.25;
  if (!D.model && !D.parts) return;
  if (D.model) {
    if (D.restBones) for (let i = 0; i < D.restBones.length; i++) D.restBones[i].bone.quaternion.copy(D.restBones[i].q);
    if (D.gait) { animateDogGait(dt, t, D); return; }
    if (D.anim) D.anim.update(dt, D.speed);
    const kk = 1 - Math.exp(-10 * dt);
    let hop = 0;
    if (st === 'pet') hop = Math.abs(Math.sin(t * 14)) * 0.05;
    else if (!D.anim && moving) hop = Math.abs(Math.sin(D.phase)) * 0.03;
    D.model.position.y = hop;
    const B = D.bones;
    if (B) {
      // 고개: 냄새 맡을 때 숙이고, 서 있을 때는 천천히 두리번거린다
      let hx = 0, hy = 0;
      if (st === 'sniff') hx = 0.75 + Math.sin(t * 11) * 0.06;
      else if (D.drinking) hx = 0.85 + Math.sin(t * 16) * 0.04;
      else if (st === 'sniff_go' || st === 'treat') hx = 0.3;
      else if (st === 'poop') hx = 0.2;
      else if (!moving) { hx = -0.08 + Math.sin(t * 1.3) * 0.03; hy = Math.sin(t * 0.45) * 0.1; }
      D.headX += (hx - D.headX) * kk;
      rotBone(B.head, D.group, AX_X, D.headX);
      rotBone(B.head, D.group, AX_Y, hy * (1 - Math.min(1, D.speed)));
      // 꼬리 흔들기
      const fast = st === 'pet' || st === 'fetch_back' || st === 'treat';
      const wagF = fast ? 19 : 5 + M.happiness * 0.07;
      const wagA = fast ? 0.55 : 0.16 + M.happiness * 0.003;
      for (let i = 0; i < B.tail.length; i++) rotBone(B.tail[i], D.group, AX_Y, Math.sin(t * wagF - i * 0.6) * wagA * (i === 0 ? 1 : 0.5));
      if (st === 'poop' && B.tail[0]) rotBone(B.tail[0], D.group, AX_X, -0.5);
    }
    return;
  }
  const P = D.parts, k = 1 - Math.exp(-12 * dt);
  const sitting = !moving && ((st === 'trick' && D.trickOn && (D.trick === 'sit' || D.trick === 'paw')) || st === 'poop' || st === 'rest' || (st === 'follow' && (owner.speed < 0.2 && M.energy < 15)));
  D.sit += ((sitting ? 1 : 0) - D.sit) * k;
  const amp = moving ? clamp(D.speed * 0.22, 0.35, 0.95) : 0;
  const sw = Math.sin(D.phase) * amp;
  P.legs[0].rotation.x = sw; P.legs[3].rotation.x = sw - D.sit * 1.25;
  P.legs[1].rotation.x = -sw; P.legs[2].rotation.x = -sw - D.sit * 1.25;
  let hop = 0;
  if (st === 'pet') hop = Math.abs(Math.sin(t * 14)) * 0.07;
  else if (moving) hop = Math.abs(Math.sin(D.phase)) * 0.02;
  P.rig.rotation.x = -0.36 * D.sit;
  P.rig.position.y = -0.07 * D.sit + hop;
  let headX = 0;
  if (st === 'sniff') headX = 0.85 + Math.sin(t * 11) * 0.07;
  else if (D.drinking) headX = 0.88 + Math.sin(t * 16) * 0.05;
  else if (st === 'sniff_go' || st === 'treat') headX = 0.3;
  else if (!moving) headX = -0.15 + Math.sin(t * 1.6) * 0.05;
  P.head.rotation.x += (headX - P.head.rotation.x) * k;
  P.head.rotation.z = !moving && st === 'follow' ? Math.sin(t * 0.7) * 0.12 : 0;
  const wag = st === 'pet' || st === 'fetch_back' ? 20 : 6 + M.happiness * 0.08;
  P.tail.rotation.z = Math.sin(t * wag) * (0.25 + M.happiness * 0.004);
  P.tail.rotation.x = st === 'poop' ? -0.1 : -0.7;
}

/* 강아지 입 위치: 머리 뼈에서 주둥이 쪽으로 조금 나간 곳 */
function dogMouth(out) {
  const h = warpYaw(dog.heading, dog.pos.x, dog.pos.z);
  if (dog.model && dog.bones && dog.bones.head) {
    dog.bones.head.getWorldPosition(out);
    const f = dog.gait && dog.gait.muzzle ? dog.gait.muzzle * 0.92 : CFG.dogHeight * 0.24, pitch = dog.gait ? dog.gait.headX : 0;
    out.x += Math.sin(h) * f * Math.cos(pitch); out.z += Math.cos(h) * f * Math.cos(pitch);
    out.y -= CFG.dogHeight * 0.04 + Math.sin(pitch) * f;
  } else {
    out.set(dog.pos.x + Math.sin(h) * 0.55, 0.47, dog.pos.z + Math.cos(h) * 0.55);
  }
  return out;
}

function updateBall(dt) {
  if (!ball.active) return;
  const p = ball.mesh.position;
  if (ball.held === 'owner') {                       // 보호자가 받아 든 공
    if (owner.pose && owner.pose.lHand) { owner.pose.lHand.getWorldPosition(p); p.y -= 0.03; }
    else p.set(owner.pos.x + Math.sin(owner.heading) * 0.3, 0.5, owner.pos.z + Math.cos(owner.heading) * 0.3);
    if (WARP) { const r = warpRef(owner); warpPin(p, groundY(r.x, r.z), bendZ(r.x, r.z)); }
    return;
  }
  if (ball.held) { dogMouth(p); if (WARP) { const r = warpRef(dog); warpPin(p, groundY(r.x, r.z), bendZ(r.x, r.z)); } return; }            // 강아지가 입에 문 공
  ball.vel.y -= 18 * dt;
  p.addScaledVector(ball.vel, dt);
  if (p.y < BALL_R) {
    p.y = BALL_R;
    if (ball.vel.y < -1.2) { ball.vel.y *= -0.45; ball.vel.x *= 0.75; ball.vel.z *= 0.75; }
    else { ball.vel.y = 0; const f = Math.exp(-2.6 * dt); ball.vel.x *= f; ball.vel.z *= f; }
  }
  if (p.z < COURSE.zMin + 0.4) { p.z = COURSE.zMin + 0.4; ball.vel.z = Math.abs(ball.vel.z) * 0.3; }   // 물가에서 튕겨 나온다
  else if (p.z > COURSE.zMax - 0.4) { p.z = COURSE.zMax - 0.4; ball.vel.z = -Math.abs(ball.vel.z) * 0.3; }
  if (p.x < COURSE.x0 + 0.5 || p.x > COURSE.x1 - 0.5) { p.x = clamp(p.x, COURSE.x0 + 0.5, COURSE.x1 - 0.5); ball.vel.x = 0; }
  ball.mesh.rotation.x += dt * 8;
}

const _lv = new THREE.Vector3(), _lt = new THREE.Vector3(), _ln = new THREE.Vector3(), _lb = new THREE.Vector3();
const _la = new THREE.Vector3(), _le = new THREE.Vector3(), _lq = new THREE.Quaternion(), _lup = new THREE.Vector3(0, 1, 0);
const LOOP_FLIP = new THREE.Quaternion().setFromAxisAngle(new THREE.Vector3(1, 0, 0), Math.PI / 2);
/* 입고 있는 물건: 자리를 잰 뼈를 따라 움직인다 (셰이더가 굽히는 세상에서도 강아지와 같이 움직이게 월드 좌표로 놓는다) */
const WORN = {};                                           // slot -> { obj, fit, url }
const _wp = new THREE.Vector3(), _wq = new THREE.Quaternion(), _ws = new THREE.Vector3(), _wo = new THREE.Vector3();
const _nc = new THREE.Vector3(), _nd = new THREE.Vector3(), _nq = new THREE.Quaternion(), _nz = new THREE.Vector3(0, 0, 1);
function wearClear(slot) {
  const w = WORN[slot];
  if (!w) return;
  if (w.obj) scene.remove(w.obj);
  delete WORN[slot];
}
/* 물건의 조각(메시)들을 한 원점(g)으로 모은다. 셰이더는 메시 원점마다 굽이·높낮이를 따로 계산하므로, 원점이 제각각이면 굽은 길에서 조각끼리, 또 강아지와 어긋난다 */
function wearFlatten(g, m) {
  g.updateMatrixWorld(true);
  const inv = g.matrixWorld.clone().invert(), parts = [];
  let plain = true;
  m.traverse((o) => { if (o.isSkinnedMesh || o.isInstancedMesh) plain = false; else if (o.isMesh) parts.push(o); });
  if (!plain || !parts.length) return;
  parts.forEach((o) => {
    const n = new THREE.Mesh(o.geometry.clone().applyMatrix4(new THREE.Matrix4().multiplyMatrices(inv, o.matrixWorld)), o.material);
    n.name = o.name; n.castShadow = o.castShadow; n.renderOrder = o.renderOrder; n.frustumCulled = false;
    g.add(n);
  });
  g.remove(m);
}
/* slot: head / face / neck / body, it: { url, scale, dx, dy, dz, rot } (없으면 벗는다) */
function wearSet(slot, it) {
  wearClear(slot);
  if (!it || !it.url) return;
  const rec = WORN[slot] = { obj: null, fit: it, url: it.url };
  gltfLoader().load(it.url, (gltf) => {
    if (WORN[slot] !== rec) return;                        // 읽는 사이에 바꿨다
    const m = gltf.scene, g = new THREE.Group();
    m.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.frustumCulled = false; } });
    const box = new THREE.Box3().setFromObject(m), size = box.getSize(new THREE.Vector3()), c = box.getCenter(new THREE.Vector3());
    const wide = Math.max(size.x, 0.001);
    m.position.set(-c.x, -(slot === 'head' ? box.min.y : slot === 'body' ? box.max.y : c.y), -c.z);   // 모자는 밑면, 옷은 윗면, 나머지는 가운데를 자리에 맞춘다
    m.scale.setScalar(2 / wide);                                              // 가로 폭을 2 로 맞춘다 (1 = 잰 반지름)
    g.add(m); wearFlatten(g, m); g.visible = false; scene.add(g);
    rec.obj = g;
    updateWear();
  }, undefined, () => { /* 못 읽으면 아무것도 입지 않는다 */ });
}
function updateWear() {
  const A = dog.wear, any = WORN.head || WORN.face || WORN.neck || WORN.body;
  if (!any) return;
  const dh = warpYaw(dog.heading, dog.pos.x, dog.pos.z);
  let py = 0, pz = 0;                                                          // 셰이더가 강아지를 옮기는 만큼: 물건도 똑같이 밀려야 굽은 길·언덕에서 몸에서 떨어지지 않는다 (목줄과 같은 방식)
  if (WARP) { const r = warpRef(dog); py = groundY(r.x, r.z); pz = bendZ(r.x, r.z); }
  for (const slot in WORN) {
    const w = WORN[slot], o = w.obj;
    if (!o) continue;
    const a = A && A.slots ? A.slots[slot] : null;
    if (!a || (!a.bone && !a.collar) || !dog.model) {                         // 뼈대를 못 읽은 모델: 대강 몸 위에 얹는다
      const H = CFG.dogHeight || 0.4;
      const up = slot === 'head' || slot === 'face' ? 0.78 : 0.62, fwd = slot === 'head' ? 0.3 : slot === 'face' ? 0.42 : slot === 'neck' ? 0.26 : 0;
      o.position.set(dog.pos.x + Math.sin(dh) * H * fwd, H * up + groundY(dog.pos.x, dog.pos.z), dog.pos.z + Math.cos(dh) * H * fwd + bendZ(dog.pos.x, dog.pos.z));
      o.quaternion.setFromAxisAngle(_nd.set(0, 1, 0), dh);
      o.scale.setScalar(H * 0.3 * (w.fit.scale || 1));
      o.visible = true;
      continue;
    }
    if (a.collar) {                                                            // 목: 목줄과 같은 자리 (목 뼈 -> 머리 뼈 방향)
      if (!dog.bones || !dog.bones.neck || !dog.bones.head) { o.visible = false; continue; }
      const C = dog.gait.collar, R = (CFG.dogHeight || 0.4) * C.r;
      dog.bones.neck.getWorldPosition(_nc); dog.bones.head.getWorldPosition(_nd);
      _nd.sub(_nc).normalize();
      o.position.copy(_nc).addScaledVector(_nd, (CFG.dogHeight || 0.4) * C.up);
      o.position.x += Math.sin(dh) * (CFG.dogHeight || 0.4) * C.fwd; o.position.z += Math.cos(dh) * (CFG.dogHeight || 0.4) * C.fwd;
      _nq.setFromUnitVectors(_nz, _nd);
      o.quaternion.copy(_nq);
      o.scale.setScalar(R * (w.fit.scale || 1));
      _wo.set(w.fit.dx || 0, w.fit.dy || 0, w.fit.dz || 0).multiplyScalar(R).applyQuaternion(_nq);
      o.position.add(_wo);
      if (WARP) warpPin(o.position, py, pz);
      o.visible = true;
      continue;
    }
    a.bone.matrixWorld.decompose(_wp, _wq, _ws);
    o.position.copy(_wo.copy(a.off).applyQuaternion(_wq)).add(_wp);
    o.quaternion.copy(_wq).multiply(a.fix);
    const sc = a.r * (w.fit.scale || 1);
    o.scale.setScalar(sc);
    if (w.fit.rot) o.rotateY(w.fit.rot * Math.PI / 180);
    _wo.set(w.fit.dx || 0, w.fit.dy || 0, w.fit.dz || 0).multiplyScalar(a.r).applyQuaternion(o.quaternion);
    o.position.add(_wo);
    if (WARP) warpPin(o.position, py, pz);
    o.visible = true;
  }
}

/* 자리 확인용: 네 자리에 작은 상자를 놓아 본다 (window.__dogwalk.wearDebug(true)) */
function wearDebug(on) {
  ['head', 'face', 'neck', 'body'].forEach((k) => {
    wearClear(k);
    if (!on) return;
    const col = { head: 0xff3b30, face: 0x34c759, neck: 0x007aff, body: 0xffcc00 }[k];
    const g = new THREE.Group();
    g.add(new THREE.Mesh(new THREE.BoxGeometry(2, k === 'body' ? 0.6 : 1, k === 'body' ? 2.6 : 1), new THREE.MeshBasicMaterial({ color: col, transparent: true, opacity: 0.7 })));
    g.visible = false; scene.add(g);
    WORN[k] = { obj: g, fit: {}, url: 'debug' };
  });
  updateWear();
}

function updateLeash() {
  leash.visible = leashLoop.visible = leashClip.visible = !cafe.inside;      // 애견카페 안에서는 목줄을 풀어 준다 (목걸이는 그대로)
  // 손 쪽: 손바닥 위치와 손잡이 고리
  const h = warpYaw(owner.heading, owner.pos.x, owner.pos.z), lx = -0.27, lz = owner.sitting ? 0.3 : 0.28;
  _la.set(owner.pos.x + lx * Math.cos(h) + lz * Math.sin(h), owner.sitting ? 0.72 : 0.86, owner.pos.z - lx * Math.sin(h) + lz * Math.cos(h));
  if (owner.model && owner.hand) {
    owner.hand.getWorldPosition(_la);
    if (owner.palm) { owner.palm.getWorldPosition(_lv); _la.lerp(_lv, 0.75); }
    owner.hand.getWorldQuaternion(_lq);
    leashLoop.quaternion.copy(_lq).multiply(LOOP_FLIP);   // 손을 감싸는 방향
  } else {
    leashLoop.quaternion.setFromAxisAngle(_lup, h);
  }
  leashLoop.position.copy(_la);
  _la.y -= 0.05;                                           // 줄은 고리 아래쪽에서 시작

  // 강아지 쪽: 목 뒤
  const dh = warpYaw(dog.heading, dog.pos.x, dog.pos.z);
  updateWear();
  _le.set(dog.pos.x + Math.sin(dh) * 0.22, 0.47, dog.pos.z + Math.cos(dh) * 0.22);
  const useCollar = !!(dog.model && dog.gait && dog.bones.neck && dog.bones.head);
  collar.visible = collarTag.visible = useCollar;
  if (useCollar) {
    // 목 뼈에서 머리 뼈로 가는 방향을 축으로 목을 감싼다
    dog.bones.neck.getWorldPosition(_ca); dog.bones.head.getWorldPosition(_cb);
    const COLLAR = dog.gait.collar, R = CFG.dogHeight * COLLAR.r;   // 목줄 크기와 위치는 뼈대마다 다르다
    _cb.sub(_ca).normalize();
    collar.position.copy(_ca).addScaledVector(_cb, CFG.dogHeight * COLLAR.up);
    collar.position.x += Math.sin(dh) * CFG.dogHeight * COLLAR.fwd; collar.position.z += Math.cos(dh) * CFG.dogHeight * COLLAR.fwd;
    _cq.setFromUnitVectors(_cz, _cb);
    collar.quaternion.copy(_cq); collar.scale.setScalar(R);
    // 리드줄 고리: 목줄의 뒤쪽 위
    _le.copy(collar.position);
    _le.x -= Math.sin(dh) * R * 0.75; _le.z -= Math.cos(dh) * R * 0.75; _le.y += R * 0.75;
    // 이름표: 목줄의 앞쪽 아래
    collarTag.position.copy(collar.position);
    collarTag.position.x += Math.sin(dh) * R * 0.85; collarTag.position.z += Math.cos(dh) * R * 0.85; collarTag.position.y -= R * 0.8;
    collarTag.rotation.set(Math.PI / 2, 0, 0); collarTag.rotation.y = dh;
  } else if (dog.model && dog.bones && dog.bones.neck) {
    dog.bones.neck.getWorldPosition(_le);
    _le.y += CFG.dogHeight * 0.13;
    _le.x -= Math.sin(dh) * CFG.dogHeight * 0.06; _le.z -= Math.cos(dh) * CFG.dogHeight * 0.06;
  } else if (dog.model) { _le.y = CFG.dogHeight * 0.75; }
  leashClip.position.copy(_le);

  // 늘어진 줄: 두 끝 사이 거리보다 조금 긴 줄이 처지는 모양(포물선 근사)
  const d = _la.distanceTo(_le);
  const slack = clamp((dog.leashLen - d) * 0.14, 0.01, 0.2);
  let sag = Math.sqrt(3 * d * slack / 8);
  // 줄이 땅에 닿지 않도록 처짐을 제한한다 (길 표면은 y = 0.02 ~ 0.035)
  const FLOOR = 0.07;
  const mid = (_la.y + _le.y) / 2 - FLOOR;
  sag = Math.min(sag, Math.max(0.01, mid * 0.9));
  for (let i = 0; i < LEASH_N; i++) {
    const u = i / (LEASH_N - 1), p = leashPts[i];
    p.lerpVectors(_la, _le, u);
    p.y = Math.max(FLOOR, p.y - sag * 4 * u * (1 - u));
  }
  if (WARP) {
    // 줄의 두 끝이 보호자, 강아지와 똑같이 밀리도록 맞춘다 (가운데는 그 사이를 고르게 잇는다)
    const ro = warpRef(owner), oy = groundY(ro.x, ro.z), oz = bendZ(ro.x, ro.z), rd = warpRef(dog), dy = groundY(rd.x, rd.z), dz = bendZ(rd.x, rd.z);
    for (let i = 0; i < LEASH_N; i++) { const u = i / (LEASH_N - 1); warpPin(leashPts[i], oy + (dy - oy) * u, oz + (dz - oz) * u); }
    warpPin(leashLoop.position, oy, oz); warpPin(leashClip.position, dy, dz);
    if (collar.visible) { warpPin(collar.position, dy, dz); warpPin(collarTag.position, dy, dz); }
  }
  const pos = leashGeo.attributes.position.array, nor = leashGeo.attributes.normal.array;
  for (let i = 0; i < LEASH_N; i++) {
    const p = leashPts[i];
    _lt.subVectors(leashPts[Math.min(i + 1, LEASH_N - 1)], leashPts[Math.max(i - 1, 0)]).normalize();
    _ln.crossVectors(_lt, _lup);
    if (_ln.lengthSq() < 1e-6) _ln.set(1, 0, 0);
    _ln.normalize();
    _lb.crossVectors(_lt, _ln);
    for (let k = 0; k < LEASH_R; k++) {
      const a = k / LEASH_R * TAU, ca = Math.cos(a), sa = Math.sin(a), o = (i * LEASH_R + k) * 3;
      const nx = _ln.x * ca + _lb.x * sa, ny = _ln.y * ca + _lb.y * sa, nz = _ln.z * ca + _lb.z * sa;
      pos[o] = p.x + nx * LEASH_W; pos[o + 1] = p.y + ny * LEASH_W; pos[o + 2] = p.z + nz * LEASH_W;
      nor[o] = nx; nor[o + 1] = ny; nor[o + 2] = nz;
    }
  }
  leashGeo.attributes.position.needsUpdate = true;
  leashGeo.attributes.normal.needsUpdate = true;
}

const camTarget = new THREE.Vector3(), camWant = new THREE.Vector3();
function updateCamera(dt, snap) {
  camTarget.set(owner.pos.x, (owner.sitting ? 1.0 : 1.25) - owner.crouch * 0.45, owner.pos.z);
  if (DBG.camDog) camTarget.set(dog.pos.x, DBG.camY || 0.4, dog.pos.z);   // 자동 점검용: 강아지를 비춘다
  let wy = 0, wz = 0;
  if (WARP) { const r = warpRef(DBG.camDog ? dog : owner); wy = groundY(r.x, r.z); wz = bendZ(r.x, r.z); camTarget.y += wy; camTarget.z += wz; }   // 화면에 보이는 자리를 따라간다
  const cp = Math.cos(cam.pitch);
  camWant.set(
    camTarget.x + Math.sin(cam.yaw) * cp * cam.dist,
    camTarget.y + Math.sin(cam.pitch) * cam.dist,
    camTarget.z + Math.cos(cam.yaw) * cp * cam.dist
  );
  if (WARP) camWant.y = Math.max(camWant.y, groundY(camWant.x, camWant.z - bendZ(camWant.x, camWant.z)) + 0.35);   // 언덕 속으로 들어가지 않게
  if (cafe.inside && Math.abs(camWant.x) < 5.6) camWant.z = Math.max(camWant.z, CAFE_Z - 9.3);                        // 애견카페 건물 속으로 들어가지 않게
  if (snap) camera.position.copy(camWant);
  else camera.position.lerp(camWant, 1 - Math.exp(-9 * dt));
  camera.lookAt(camTarget);
  skyDome.position.copy(camera.position);
  outlineK.value = 2 * Math.tan(camera.fov * Math.PI / 360) / Math.max(1, window.innerHeight);
  if (daySky) daySky.position.copy(camera.position);
  if (panoMesh) panoMesh.position.copy(camera.position);
  sun.position.copy(owner.pos).add(sunOffset); sun.position.y += wy; sun.position.z += wz;
  sun.target.position.copy(owner.pos); sun.target.position.y += wy; sun.target.position.z += wz;
}

/* 미니맵 */
const mm = $('minimap'), mctx = mm.getContext('2d');
function drawMinimap() {
  if (COMPACT.matches && !mapOn) return;                         // 휴대폰에서 지도를 접어 두었으면 그리지 않는다
  // 보호자를 가운데 둔 주변 지도 (위쪽이 북쪽 = 강)
  const W = mm.width, c = W / 2, s = W / 76, ox = owner.pos.x, oz = owner.pos.z;
  const X = (x) => c + (x - ox) * s, Z = (z) => c + (z - oz) * s;
  const ob = bendZ(ox, oz), ZW = (x, z) => c + (z + bendZ(x, z) - oz - ob) * s;      // 한강: 굽은 강변을 따라 보이는 자리
  mctx.clearRect(0, 0, W, W);
  mctx.save();
  mctx.beginPath(); mctx.arc(c, c, c, 0, TAU); mctx.clip();
  mctx.fillStyle = '#e8e2da'; mctx.fillRect(0, 0, W, W);
  if (WORLD) {
    mctx.fillStyle = '#dfe6d4'; mctx.fillRect(X(COURSE.x0), Z(COURSE.zMin), WORLD.w * s, WORLD.d * s);
    mctx.strokeStyle = '#fcfbfa'; mctx.lineWidth = 4.6 * s;
    if (WORLD.path === 'loop') { mctx.beginPath(); mctx.ellipse(X(0), Z(0), WORLD.pa * s, WORLD.pb * s, 0, 0, TAU); mctx.stroke(); }
    else if (WORLD.path === 'trail') { mctx.beginPath(); for (let t = 0; t <= TAU + 0.03; t += 0.03) { const pt = WORLD.loopPt(t); mctx.lineTo(X(pt[0]), Z(pt[1])); } mctx.stroke(); }
    else if (WORLD.path === 'straight') { mctx.beginPath(); mctx.moveTo(X(COURSE.x0), Z(0)); mctx.lineTo(X(COURSE.x1), Z(0)); mctx.stroke(); }
    else if (WORLD.curve) { mctx.beginPath(); for (let x = Math.max(COURSE.x0, ox - 42); x <= Math.min(COURSE.x1, ox + 42); x += 2) mctx.lineTo(X(x), Z(WORLD.pathZ(x))); mctx.stroke(); }
    if (+WORLD.pond > 0) { mctx.fillStyle = '#c3cfd2'; if (WORLD.pondShape === 'mirror') { const hx = Math.min(+WORLD.pond * 1.6, WORLD.pa - 12), hz = Math.max(3, +WORLD.pond * 0.45); mctx.fillRect(X(-hx), Z(-hz), hx * 2 * s, hz * 2 * s); } else { mctx.beginPath(); mctx.arc(X(0), Z(0), +WORLD.pond * s, 0, TAU); mctx.fill(); } }
    mctx.fillStyle = 'rgba(20, 20, 19, .45)';
    (WORLD.objects || []).forEach((o) => { const r = Math.max(1.5, (+o.r || 1) * s); mctx.fillRect(X(+o.x) - r, Z(+o.z) - r, r * 2, r * 2); });
  } else {
  // 강변의 굽이를 따라 그린다 (2m 간격으로 이은 선)
  const xs = []; for (let x = ox - 42; x <= ox + 42; x += 2) xs.push(x);
  const band = (z, edge) => { mctx.beginPath(); mctx.moveTo(X(xs[0]), edge); xs.forEach((x) => mctx.lineTo(X(x), ZW(x, z))); mctx.lineTo(X(xs[xs.length - 1]), edge); mctx.closePath(); mctx.fill(); };
  const lane = (z, w) => { mctx.lineWidth = w * s; mctx.beginPath(); xs.forEach((x) => mctx.lineTo(X(x), ZW(x, z))); mctx.stroke(); };
  mctx.fillStyle = '#c3cfd2'; band(RIVER.edge + 1.5, 0);                                     // 강
  mctx.strokeStyle = '#fcfbfa'; lane(-4.2, 4.6);                                             // 보행로
  mctx.strokeStyle = '#d1cdc7'; lane(0.4, 3.6);                                              // 자전거도로
  mctx.fillStyle = '#bdb8ae'; band(COURSE.zMax + 1, W);                                      // 둑
  mctx.fillStyle = 'rgba(20, 20, 19, .5)';
  BRIDGES.forEach((b) => { mctx.fillRect(X(b.x - b.width / 2), 0, b.width * s, W); });      // 다리
  }
  mctx.fillStyle = '#696969';
  benches.forEach((b) => { mctx.fillRect(X(b.x) - 2, ZW(b.x, b.z) - 2, 4, 4); });
  mctx.fillStyle = '#f37338';
  treats.forEach((t) => { mctx.beginPath(); mctx.arc(X(t.x), ZW(t.x, t.z), 2.4, 0, TAU); mctx.fill(); });
  mctx.fillStyle = '#e8463c';                                    // 선물 상자: 빨간 네모
  gifts.forEach((t) => { if (t.mesh.visible) mctx.fillRect(X(t.x) - 3, ZW(t.x, t.z) - 3, 6, 6); });
  mctx.fillStyle = '#9a3a0a';
  poops.forEach((p) => { mctx.beginPath(); mctx.arc(X(p.x), ZW(p.x, p.z), 2.8, 0, TAU); mctx.fill(); });
  if (cafe.site) {                                             // 애견카페: 초록 집 표시. 지도 밖이면 가장자리에 방향을 알리는 점
    let px = X(cafe.site.doorX), pz = ZW(cafe.site.doorX, cafe.site.doorZ);
    const dx = px - c, dz = pz - c, dl = Math.hypot(dx, dz), lim = c - 11, far = dl > lim;
    if (far) { px = c + dx / dl * lim; pz = c + dz / dl * lim; }
    mctx.fillStyle = '#2f9a4a'; mctx.strokeStyle = '#ffffff'; mctx.lineWidth = 2;
    mctx.beginPath();
    if (far) mctx.arc(px, pz, 5.5, 0, TAU);
    else { mctx.moveTo(px, pz - 9); mctx.lineTo(px + 8, pz - 2); mctx.lineTo(px + 6, pz - 2); mctx.lineTo(px + 6, pz + 6); mctx.lineTo(px - 6, pz + 6); mctx.lineTo(px - 6, pz - 2); mctx.lineTo(px - 8, pz - 2); mctx.closePath(); }
    mctx.fill(); mctx.stroke();
  }
  mctx.fillStyle = '#696969';
  mctx.beginPath(); mctx.arc(X(dog.pos.x), ZW(dog.pos.x, dog.pos.z), 3, 0, TAU); mctx.fill();
  const h = warpYaw(owner.heading, ox, oz);
  mctx.fillStyle = '#141413';
  mctx.beginPath();
  mctx.moveTo(c + Math.sin(h) * 7, c + Math.cos(h) * 7);
  mctx.lineTo(c + Math.sin(h + 2.5) * 5, c + Math.cos(h + 2.5) * 5);
  mctx.lineTo(c + Math.sin(h - 2.5) * 5, c + Math.cos(h - 2.5) * 5);
  mctx.closePath(); mctx.fill();
  mctx.restore();
}

let hudT = 0, lastHint = '';
function updateHud(dt) {
  hudT -= dt;
  if (hudT > 0) return;
  hudT = 0.15;
  $('hudTime').textContent = fmtTime(game.time);
  $('hudDist').textContent = fmtDist(game.distance);
  $('hudSteps').textContent = Math.round(game.distance / 0.7).toLocaleString('ko-KR');
  $('hudTreats').textContent = game.treats;
  $('barHappy').style.width = game.happiness.toFixed(0) + '%';
  $('barEnergy').style.width = game.energy.toFixed(0) + '%';
  $('barWater').style.width = game.water.toFixed(0) + '%';
  $('hudStatus').textContent = dogStatus();
  const nb = nearestBridge();
  $('hudNext').textContent = cafe.inside ? CFG.cafe.name : WORLD ? (WORLD.name || '산책') : nb.under ? nb.bridge.name + ' 아래' : nb.bridge.name + '까지 ' + Math.round(nb.dist) + ' m';
  const a = currentAction();
  const label = a ? a.label : '';
  if (label !== lastHint) {
    lastHint = label;
    const hint = $('hint');
    hint.classList.toggle('hidden', !a);
    if (a) {
      hint.textContent = '';
      const kbd = document.createElement('kbd'); kbd.textContent = 'E';
      hint.appendChild(kbd); hint.appendChild(document.createTextNode(label));
    }
    $('btnAct').classList.toggle('has', !!a);          // 지금 할 수 있는 행동이 있으면 버튼에 점이 켜진다
    const go = !!a && (a.type === 'cafeIn' || a.type === 'cafeOut' || a.type === 'shopIn' || a.type === 'vetIn');   // 카페·상점 문 앞: 누르면 바로 드나드는 큰 버튼
    show('btnCafeGo', go); if (go) $('btnCafeGo').textContent = label;
  }
  $('btnBall').disabled = ball.active || cafe.inside;
  if (!cafe.inside) drawMinimap();
}

/* ------------------------------------------------------------------ */
/* 진행                                                                 */
/* ------------------------------------------------------------------ */
function resetWalk() {
  Object.assign(game, {
    time: 0, distance: 0, treats: 0, fetches: 0, pets: 0, pooped: 0, cleaned: 0,
    happiness: 50, energy: 100, water: 70, drinks: 0, thirstToast: false, nextPoop: 80 + Math.random() * 70, tiredToast: false, pullToast: false,
  });
  owner.pos.set(START.x, 0, START.z); owner.heading = START.heading; owner.speed = 0; owner.sitting = false; owner.bench = null;
  dog.pos.set(START.x + Math.sin(START.heading) * 1.4, 0, START.z + 1.1); dog.heading = START.heading; dog.state = 'follow'; dog.speed = 0;
  dog.leashLen = CFG.leash; dog.tension = 0; dog.sniffCool = 6; dog.petCool = 0; dog.drinkCool = 0; dog.drinking = false; dog.treat = null;
  dog.jumpY = 0; dog.trick = ''; dog.trickOn = false; game.tricks = 0;
  if (cafe.inside) cafeClear();
  dog.free = null; cafe.told = false; shop.told = false; vet.told = false;
  cam.yaw = START.heading + Math.PI; cam.pitch = 0.3; cam.dist = 7;
  ball.active = false; ball.held = false; ball.mesh.visible = false;
  poops.forEach((p) => scene.remove(p.mesh)); poops.length = 0;
  treats.forEach(placeTreat); gifts.forEach(placeGift);
  keys.up = keys.down = keys.left = keys.right = keys.shift = false;
  joy.x = joy.y = 0; runToggle = false; $('btnRun').classList.remove('on');
  lastHint = '-';
  game.auto = false; $('btnAuto').classList.remove('on'); $('btnAutoPad').classList.remove('on'); $('btnAuto').textContent = '자동 걷기';
  owner.crouch = 0; owner.crouchWant = false;
}

/* ------------------------------------------------------------------ */
/* 소리: 기본은 보호자 발걸음 소리, 산책 화면 위쪽에서 배경음악으로 바꾸거나 끌 수 있다 */
/* ------------------------------------------------------------------ */
const sound = { quiet: new Set(), mode: 'steps', ctx: null, noise: null, acc: 0, foot: 0, audio: null, stepBuf: null, stepAt: [], stepLast: -1, barkBuf: null, barkT: 0 };
function soundCtx() {
  if (sound.ctx) return sound.ctx;
  const AC = window.AudioContext || window.webkitAudioContext;
  if (!AC) return null;
  sound.ctx = new AC();
  const len = Math.floor(sound.ctx.sampleRate * 0.25), buf = sound.ctx.createBuffer(1, len, sound.ctx.sampleRate), d = buf.getChannelData(0);
  for (let i = 0; i < len; i++) d[i] = Math.random() * 2 - 1;
  sound.noise = buf;
  // 녹음한 발소리: 파일 안의 걸음(소리가 튀는 지점)을 찾아 한 걸음씩 잘라 쓴다
  loadSound(CFG.stepSound, (b) => {
    const d = b.getChannelData(0), sr = b.sampleRate; let max = 0;
    for (let i = 0; i < d.length; i += 4) { const v = Math.abs(d[i]); if (v > max) max = v; }
    const thr = max * 0.22, gap = Math.floor(sr * 0.3), at = []; let last = -gap;
    for (let i = 0; i < d.length; i++) { if (Math.abs(d[i]) > thr && i - last > gap) { at.push(Math.max(0, i / sr - 0.02)); last = i; } else if (Math.abs(d[i]) > thr) last = i; }
    if (at.length >= 2) { sound.stepBuf = b; sound.stepAt = at; }
  });
  loadSound(CFG.dogBark, (b) => { sound.barkBuf = b; });
  return sound.ctx;
}
function loadSound(url, done) {
  if (!url) return;
  fetch(url).then((r) => r.arrayBuffer()).then((ab) => sound.ctx.decodeAudioData(ab)).then(done).catch(() => {});
}
/* 강아지 짖는 소리: 관리자가 강아지마다 올린 소리, 없으면 만들어 낸 '멍' 소리 */
function bark(times) {
  if (sound.mode === 'off' || !sound.ctx || !game.running) return;
  const ctx = sound.ctx, now = ctx.currentTime;
  if (now < sound.barkT) return;                       // 너무 자주 짖지 않게
  // 보호자에게서 멀수록 조금 작게
  const far = Math.hypot(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z), vol = clamp(1 - far / 30, 0.35, 1) * 0.8;
  if (sound.barkBuf) {
    const src = ctx.createBufferSource(), g = ctx.createGain();
    src.buffer = sound.barkBuf; src.playbackRate.value = 0.95 + Math.random() * 0.12; g.gain.value = vol;
    src.connect(g); g.connect(ctx.destination); src.start(now);
    sound.barkT = now + Math.max(2.5, sound.barkBuf.duration + 1.5);
    return;
  }
  const pk = CFG.dogHeight > 0.6 ? 0.55 : 1;           // 큰 개는 낮고 굵게 짖는다 (녹음한 소리가 없을 때)
  for (let i = 0; i < times; i++) {
    const t = now + i * (pk < 1 ? 0.36 : 0.28), o = ctx.createOscillator(), g = ctx.createGain(), f = ctx.createBiquadFilter();
    o.type = 'sawtooth'; o.frequency.setValueAtTime(520 * pk, t); o.frequency.exponentialRampToValueAtTime(780 * pk, t + 0.035); o.frequency.exponentialRampToValueAtTime(330 * pk, t + 0.16);
    f.type = 'bandpass'; f.frequency.value = 1150 * (pk < 1 ? 0.65 : 1); f.Q.value = 1.1;
    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(vol * 0.55, t + 0.015); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.19);
    o.connect(f); f.connect(g); g.connect(ctx.destination); o.start(t); o.stop(t + 0.2);
    const n = ctx.createBufferSource(), ng = ctx.createGain(), nf = ctx.createBiquadFilter();
    n.buffer = sound.noise; nf.type = 'bandpass'; nf.frequency.value = 1700; nf.Q.value = 0.7;
    ng.gain.setValueAtTime(0.0001, t); ng.gain.exponentialRampToValueAtTime(vol * 0.3, t + 0.01); ng.gain.exponentialRampToValueAtTime(0.0001, t + 0.12);
    n.connect(nf); nf.connect(ng); ng.connect(ctx.destination); n.start(t); n.stop(t + 0.14);
  }
  sound.barkT = now + 3;
}
/* 걸은 거리만큼 쌓다가 한 걸음마다 '툭' 소리를 낸다 (왼발·오른발 음색을 조금 다르게) */
function stepSound(moved, run) {
  if (sound.mode !== 'steps' || !sound.ctx || sound.quiet.size) return;
  sound.acc += moved;
  const stride = run ? 1.05 : 0.68;
  if (sound.acc < stride) return;
  sound.acc = 0; sound.foot = 1 - sound.foot;
  const ctx = sound.ctx, t = ctx.currentTime, soft = WORLD ? WORLD.ground !== 'paving' && WORLD.pathSurface === 'soil' : false;
  if (sound.stepBuf) {          // 녹음한 발소리에서 한 걸음을 골라 낸다 (같은 걸음이 연달아 나오지 않게)
    let k = Math.floor(Math.random() * sound.stepAt.length);
    if (k === sound.stepLast) k = (k + 1) % sound.stepAt.length;
    sound.stepLast = k;
    const at = sound.stepAt[k], next = k + 1 < sound.stepAt.length ? sound.stepAt[k + 1] : sound.stepBuf.duration, len = Math.min(0.55, next - at - 0.01);
    const src = ctx.createBufferSource(), g = ctx.createGain(), vol = (run ? 1 : 0.75) * (soft ? 0.7 : 1);
    src.buffer = sound.stepBuf; src.playbackRate.value = (run ? 1.08 : 0.96) + Math.random() * 0.08;
    g.gain.setValueAtTime(vol, t); g.gain.setValueAtTime(vol, t + Math.max(0.05, len - 0.06)); g.gain.linearRampToValueAtTime(0.0001, t + len);
    src.connect(g); g.connect(ctx.destination); src.start(t, at, len + 0.02);
    return;
  }
  const src = ctx.createBufferSource(); src.buffer = sound.noise; src.playbackRate.value = 0.8 + Math.random() * 0.3;
  const lp = ctx.createBiquadFilter(); lp.type = 'lowpass'; lp.frequency.value = (soft ? 520 : 900) + sound.foot * 140 + Math.random() * 120; lp.Q.value = 0.8;
  const hp = ctx.createBiquadFilter(); hp.type = 'highpass'; hp.frequency.value = 90;
  const g = ctx.createGain(), vol = (run ? 0.5 : 0.34) * (soft ? 0.8 : 1);
  g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(vol, t + 0.008); g.gain.exponentialRampToValueAtTime(0.0001, t + (soft ? 0.16 : 0.11));
  src.connect(lp); lp.connect(hp); hp.connect(g); g.connect(ctx.destination);
  src.start(t); src.stop(t + 0.2);
  // 뒤꿈치가 닿는 낮은 소리
  const o = ctx.createOscillator(), og = ctx.createGain();
  o.type = 'sine'; o.frequency.setValueAtTime(95 + sound.foot * 12, t); o.frequency.exponentialRampToValueAtTime(48, t + 0.07);
  og.gain.setValueAtTime(vol * 0.55, t); og.gain.exponentialRampToValueAtTime(0.0001, t + 0.09);
  o.connect(og); og.connect(ctx.destination); o.start(t); o.stop(t + 0.1);
}
function soundApply() {
  if (!sound.audio) { sound.audio = new Audio(); sound.audio.loop = true; sound.audio.volume = clamp(CFG.musicVolume / 100, 0, 1); }
  const m = /^m(\d+)$/.exec(sound.mode), track = m ? CFG.music[+m[1]] : null;
  if (track && game.running && !sound.quiet.size) {
    if (sound.audio.getAttribute('data-src') !== track.src) { sound.audio.src = track.src; sound.audio.setAttribute('data-src', track.src); }
    sound.audio.play().catch(() => {});
  } else sound.audio.pause();
  ambientApply();
}
/* 코스 배경 소리(파도, 숲 소리 등). 파일을 통째로 풀지 않고 흘려 들으며(긴 파일도 가볍게),
   끝나기 직전에 두 번째 재생기를 처음부터 틀어 겹쳐 이어 붙인다 → 끊기는 데 없이 되풀이된다 */
const AMB = { src: WORLD ? (WORLD.ambient || '') : (CFG.ambient || ''), el: [], g: [], gain: null, on: false, cur: 0, timer: 0, vol: -1, xf: false, fin: null, fout: null };
function ambientInit() {               // 산책을 시작하는 순간(브라우저가 소리를 허락한 때)에 한 번
  const ctx = sound.ctx;
  if (AMB.gain || !ctx || !AMB.src) return;
  AMB.gain = ctx.createGain(); AMB.gain.gain.value = 0; AMB.gain.connect(ctx.destination);
  AMB.fin = new Float32Array(24); AMB.fout = new Float32Array(24);                       // 소리 크기가 출렁이지 않게 겹치는 곡선
  for (let i = 0; i < 24; i++) { AMB.fin[i] = Math.sin(i / 23 * Math.PI / 2); AMB.fout[i] = Math.cos(i / 23 * Math.PI / 2); }
  for (let i = 0; i < 2; i++) {
    const el = new Audio(); el.preload = i ? 'none' : 'auto'; el.src = AMB.src;
    const g = ctx.createGain(); g.gain.value = i ? 0 : 1;
    ctx.createMediaElementSource(el).connect(g); g.connect(AMB.gain);
    AMB.el.push(el); AMB.g.push(g);
  }
  const p2 = AMB.el[1].play();                                                           // 두 번째 재생기도 지금 한 번 틀었다 멈춰 둔다 (나중에 스스로 틀 수 있게)
  if (p2) p2.then(() => { if (AMB.cur !== 1 && !AMB.xf) { AMB.el[1].pause(); AMB.el[1].currentTime = 0; } }).catch(() => {});
}
function ambientApply() {
  const ctx = sound.ctx, want = !!(AMB.gain && game.running && sound.mode !== 'off' && !sound.quiet.size);
  if (want === AMB.on) return;
  AMB.on = want; clearInterval(AMB.timer);
  if (!want) { AMB.el.forEach((el) => el.pause()); return; }
  const now = ctx.currentTime;
  AMB.g.forEach((g, i) => { g.gain.cancelScheduledValues(now); g.gain.setValueAtTime(i === AMB.cur ? 1 : 0, now); });
  AMB.vol = -1; AMB.xf = false; AMB.el[AMB.cur].play().catch(() => {});
  AMB.timer = setInterval(() => {
    const el = AMB.el[AMB.cur], d = el.duration;
    if (!(d > 0) || AMB.xf || (d - el.currentTime > 3.6 && !el.ended)) return;
    const nx = 1 - AMB.cur, f = clamp(d - el.currentTime - 0.15, 0.3, 3.4), t = ctx.currentTime, old = AMB.cur;
    try { AMB.el[nx].currentTime = 0; } catch (err) { /* 아직 읽는 중 */ }
    AMB.el[nx].play().catch(() => {});
    AMB.g[nx].gain.cancelScheduledValues(t); AMB.g[nx].gain.setValueCurveAtTime(AMB.fin, t, f);
    AMB.g[old].gain.cancelScheduledValues(t); AMB.g[old].gain.setValueCurveAtTime(AMB.fout, t, f);
    AMB.xf = true; AMB.cur = nx;
    setTimeout(() => { AMB.el[old].pause(); AMB.xf = false; }, (f + 0.4) * 1000);
  }, 400);
}
/* 배경 소리 크기: 물가에서 멀어지면 조금 작게, 음악을 틀었으면 더 작게 */
function ambientVolume() {
  if (!AMB.on) return;
  let near = 1;
  if (WORLD && WORLD.seaDir) near = clamp(1 - (WORLD.shoreAt(owner.pos.x) - owner.pos.z * WORLD.seaDir - 4) / 120, 0.5, 1);
  const v = (WORLD && WORLD.seaDir ? 0.65 : 0.5) * near * (/^m\d+$/.test(sound.mode) ? 0.5 : 1);
  if (Math.abs(v - AMB.vol) > 0.01) { AMB.vol = v; AMB.gain.gain.setTargetAtTime(v, sound.ctx.currentTime, 0.6); }
}
function soundStart() {           // 산책 시작 버튼을 누른 순간(브라우저가 소리를 허락하는 때)에 켠다
  const ctx = soundCtx();
  if (ctx && ctx.state === 'suspended') ctx.resume();
  sound.acc = 0;
  ambientInit();
  soundApply();
}
/* 애견카페·동물병원·음악방·게임장에 들어가 있는 동안은 산책길 배경음악·발걸음·코스 소리를 끈다 (나오면 다시 켠다) */
function soundQuiet(key, on) {
  if (on) sound.quiet.add(key); else sound.quiet.delete(key);
  soundApply();
  window.dispatchEvent(new CustomEvent('dw-quiet', { detail: Array.from(sound.quiet) }));   // 산책 음악(유튜브)도 따라 멈추고 다시 튼다
}
/* 새소리: 녹음 파일 없이 만들어 내는 짹짹·삐리리 (모든 코스 기본). 낮에는 자주, 노을에는 드문드문, 밤에는 쉰다.
   새마다 음높이·울음 모양이 다르고 왼쪽·오른쪽 멀리서 들린다. 카페·병원·음악방·게임장, 산책 음악을 듣는 동안에는 쉰다 */
const BIRD = { t: 2.5, kinds: [
  { f0: 3000, f1: 4300, n: [2, 5], len: 0.07, gap: 0.09 },        // 짹짹 (참새)
  { f0: 2400, f1: 3600, n: [1, 3], len: 0.22, gap: 0.16, wob: 28 }, // 삐리리 (떨리는 소리)
  { f0: 4200, f1: 2600, n: [2, 4], len: 0.11, gap: 0.12 },        // 내려가는 휘파람
  { f0: 1700, f1: 2300, n: [2, 2], len: 0.18, gap: 0.22 },        // 비둘기·까치처럼 낮은 소리
] };
function birdCall() {
  const ctx = sound.ctx; if (!ctx) return;
  const k = BIRD.kinds[Math.floor(Math.random() * BIRD.kinds.length)], pitch = 0.85 + Math.random() * 0.35;
  const n = k.n[0] + Math.floor(Math.random() * (k.n[1] - k.n[0] + 1));
  const out = ctx.createGain(); out.gain.value = 0.022 + Math.random() * 0.03;            // 멀리서 작게
  let node = out;
  if (ctx.createStereoPanner) { const p = ctx.createStereoPanner(); p.pan.value = Math.random() * 1.6 - 0.8; out.connect(p); node = p; }
  const hp = ctx.createBiquadFilter(); hp.type = 'highpass'; hp.frequency.value = 1200; node.connect(hp); hp.connect(ctx.destination);
  let t = ctx.currentTime + 0.05;
  for (let i = 0; i < n; i++) {
    const o = ctx.createOscillator(), g = ctx.createGain(), len = k.len * (0.8 + Math.random() * 0.4);
    o.type = 'sine';
    o.frequency.setValueAtTime(k.f0 * pitch, t); o.frequency.exponentialRampToValueAtTime(k.f1 * pitch, t + len);
    if (k.wob) { const l = ctx.createOscillator(), lg = ctx.createGain(); l.frequency.value = k.wob; lg.gain.value = 180 * pitch; l.connect(lg); lg.connect(o.frequency); l.start(t); l.stop(t + len + 0.02); }
    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(1, t + 0.012); g.gain.exponentialRampToValueAtTime(0.0001, t + len);
    o.connect(g); g.connect(out); o.start(t); o.stop(t + len + 0.02);
    t += len + k.gap * (0.8 + Math.random() * 0.5);
  }
}
function birdsTick(dt) {
  if (!game.running || !sound.ctx || sound.quiet.size || cafe.inside || game.timeOfDay === 'night') return;
  BIRD.t -= dt;
  if (BIRD.t > 0) return;
  birdCall();
  if (Math.random() < 0.35) setTimeout(birdCall, 300 + Math.random() * 900);           // 가끔 다른 새가 대답한다
  BIRD.t = game.timeOfDay === 'sunset' ? 6 + Math.random() * 9 : 2 + Math.random() * 5;
}
function soundStop() { if (sound.audio) sound.audio.pause(); ambientApply(); }
// 소리 고르기 칸은 없앴다: 늘 발걸음·코스 소리. 음악은 음악방에서 고른 곡을 산책하며 듣는다 (assets/js/walkmusic.js)
sound.mode = 'steps';

$('dogName').addEventListener('input', () => {
  if (!$('dogName').value.trim()) return;
  $('dogName').closest('.namerow').classList.remove('need'); if ($('nameNeed')) $('nameNeed').hidden = true;
});
function startWalk() {
  const name = $('dogName').value.trim().slice(0, 12);
  if (!name) {                                                   // 이름이 비어 있으면 먼저 적어 달라고 한다
    const row = $('dogName').closest('.namerow'), msg = $('nameNeed');
    row.classList.remove('need'); void row.offsetWidth; row.classList.add('need');
    if (msg) msg.hidden = false;
    $('dogName').focus();
    return;
  }
  game.name = name;
  store('dogwalk_name', name); store('dogwalk_time', game.timeOfDay);
  if (CFG.login && name && name !== CFG.dogName) {             // 이 기기의 계정에 강아지 이름을 남긴다 (다음에 와도 그대로)
    CFG.dogName = name;
    fetch(CFG.api + '?action=dog_name', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ name: name }) }).catch(() => {});
  }
  $('hudName').textContent = game.name;
  resetWalk();
  show('startLayer', false); show('resultLayer', false); show('hud', true);
  camera.clearViewOffset();
  game.running = true;
  soundStart();
  updateCamera(0, true);
  toast(game.name + '와(과) 산책을 시작합니다.');
}

/* 산책 사진: 지금 보이는 3D 화면만 그대로 담고 아래에 작은 띠(이름, 코스, 거리, 날짜)를 붙인다.
   버튼이나 조작판은 화면 위에 얹힌 것이라 사진에는 들어가지 않는다 */
function takePhoto() {
  if (!game.running || !renderer.domElement) return;
  renderer.render(scene, camera);                               // 방금 그린 그림을 바로 가져온다 (버퍼를 남기지 않는 설정이라 다시 그린다)
  const src = renderer.domElement, w = src.width, h = src.height;
  const pad = Math.max(54, Math.round(h * 0.09));
  const c = document.createElement('canvas'); c.width = w; c.height = h + pad;
  const g = c.getContext('2d');
  try { g.drawImage(src, 0, 0); } catch (e) { toast('사진을 담지 못했습니다.'); return; }
  g.fillStyle = '#fff8e6'; g.fillRect(0, h, w, pad);
  g.fillStyle = '#ef8f1e'; g.fillRect(0, h, w, Math.max(3, pad * 0.055));
  const F = (sz, bold) => (bold ? '700 ' : '500 ') + Math.round(pad * sz) + 'px Pretendard, Outfit, -apple-system, sans-serif';
  const mid = h + pad * 0.58;
  g.textBaseline = 'middle'; g.textAlign = 'left';
  g.fillStyle = '#3e2817'; g.font = F(0.34, true);
  g.fillText('도그워크', pad * 0.5, mid);
  const nameX = pad * 0.5 + g.measureText('도그워크').width + pad * 0.32;
  g.fillStyle = '#2f93b8'; g.font = F(0.3, true);
  g.fillText(game.name, nameX, mid);
  const d = new Date(), two = (n) => (n < 10 ? '0' : '') + n;
  const right = (CFG.courseName || '') + '   ' + fmtDist(game.distance) + '   ' + d.getFullYear() + '.' + two(d.getMonth() + 1) + '.' + two(d.getDate());
  g.textAlign = 'right'; g.fillStyle = 'rgba(62, 40, 23, .62)'; g.font = F(0.26);
  g.fillText(right, w - pad * 0.5, mid);
  let url = '';
  try { url = c.toDataURL('image/png'); } catch (e) { toast('사진을 담지 못했습니다.'); return; }
  const stamp = d.getFullYear() + two(d.getMonth() + 1) + two(d.getDate()) + '_' + two(d.getHours()) + two(d.getMinutes()) + two(d.getSeconds());
  const a = $('shotSave'); a.href = url; a.setAttribute('download', 'dogwalk_' + stamp + '.png');
  $('shotImg').src = url;
  photoUpload(c);
  const fl = $('flash');
  if (fl) { fl.classList.remove('on'); void fl.offsetWidth; fl.classList.add('on'); setTimeout(() => fl.classList.remove('on'), 460); }
  shutter();
  setTimeout(() => show('shotLayer', true), 240);
}
/* 찍은 사진을 사진첩에 올린다 (회원만). 올릴 때는 가로 1280 이하로 줄이고 JPEG 으로 바꿔 가볍게 보낸다 */
function photoUpload(src) {
  const st = $('shotState'), link = $('shotAlbum');
  show('shotAlbum', false);
  if (!st) return;
  if (!CFG.login) { st.className = 'shot-state warn'; st.textContent = '화면을 새로 고치면 사진첩에 모을 수 있어요.'; return; }
  st.className = 'shot-state'; st.textContent = '사진첩에 저장하는 중…';
  const k = Math.min(1, 1280 / src.width), w = Math.round(src.width * k), h = Math.round(src.height * k);
  const sm = document.createElement('canvas'); sm.width = w; sm.height = h;
  sm.getContext('2d').drawImage(src, 0, 0, w, h);
  let jpg = '';
  try { jpg = sm.toDataURL('image/jpeg', 0.85); } catch (e) { st.className = 'shot-state warn'; st.textContent = '사진을 담지 못했습니다.'; return; }
  fetch(CFG.api + '?action=photo', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf }, body: JSON.stringify({
    img: jpg, dog: game.name, course: CFG.courseName || '', distance: Math.round(game.distance) }) })
    .then((r) => r.json().catch(() => ({ ok: false, msg: '저장하지 못했습니다.' })))
    .then((r) => {
      if (r && r.ok) { st.className = 'shot-state'; st.textContent = '사진첩에 저장했습니다.'; if (link) { link.href = r.album || link.href; show('shotAlbum', true); } }
      else { st.className = 'shot-state warn'; st.textContent = (r && r.msg) || '저장하지 못했습니다.'; }
    })
    .catch(() => { st.className = 'shot-state warn'; st.textContent = '저장하지 못했습니다. 연결을 확인해 주세요.'; });
}

/* 찰칵 소리 (짧은 잡음 한 번) */
function shutter() {
  if (!sound.ctx || sound.muted) return;
  const ctx = sound.ctx, t = ctx.currentTime, len = Math.floor(ctx.sampleRate * 0.06);
  const buf = ctx.createBuffer(1, len, ctx.sampleRate), ch = buf.getChannelData(0);
  for (let i = 0; i < len; i++) ch[i] = (Math.random() * 2 - 1) * Math.pow(1 - i / len, 3);
  const srcN = ctx.createBufferSource(); srcN.buffer = buf;
  const g2 = ctx.createGain(); g2.gain.setValueAtTime(0.22, t); g2.gain.exponentialRampToValueAtTime(0.001, t + 0.07);
  const bp = ctx.createBiquadFilter(); bp.type = 'bandpass'; bp.frequency.value = 2600; bp.Q.value = 1.2;
  srcN.connect(bp); bp.connect(g2); g2.connect(sound.master || ctx.destination); srcN.start(t); srcN.stop(t + 0.09);
}

function calcScore() {
  const dist = Math.min(game.distance / 400, 1) * 30;
  const happy = game.happiness * 0.5;
  const manner = game.pooped === 0 ? 20 : 20 * (game.cleaned / game.pooped);
  return Math.round(clamp(dist + happy + manner, 0, 100));
}

function endWalk() {
  if (!game.running) return;
  game.running = false;
  if (cafe.inside) cafeClear();
  presenceSend(true); clearGhosts();
  actMenu(false);
  soundStop();
  show('hud', false);
  const score = calcScore();
  $('resTitle').textContent = game.name + ' 산책 완료';
  $('resScore').textContent = score;
  $('resDist').textContent = fmtDist(game.distance);
  $('resTime').textContent = fmtTime(game.time);
  $('resTreats').textContent = game.treats + '개';
  $('resFetch').textContent = game.fetches + '회';
  $('resClean').textContent = game.pooped ? game.cleaned + ' / ' + game.pooped : '해당 없음';
  $('resHappy').textContent = Math.round(game.happiness) + '%';
  let comment = '조금 더 걸어 볼까요? 냄새도 충분히 맡게 해 주세요.';
  if (game.pooped > game.cleaned) comment = '배변을 치우지 않고 돌아왔어요. 다음에는 꼭 치워 주세요.';
  else if (score >= 85) comment = '최고의 산책이었어요. 강아지가 아주 만족했습니다.';
  else if (score >= 65) comment = '즐거운 산책이었어요. 꼬리가 멈추질 않네요.';
  $('resComment').textContent = comment;
  $('resSave').textContent = '기록을 저장하는 중입니다.';
  show('resultLayer', true);
  resultCountdown();

  fetch(CFG.api + '?action=save', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      name: game.name, time: game.timeOfDay, distance: Math.round(game.distance * 10) / 10, duration: Math.floor(game.time),
      treats: game.treats, fetches: game.fetches, pooped: game.pooped, cleaned: game.cleaned,
      happiness: Math.round(game.happiness), score,
    }),
  }).then((r) => r.json()).then((j) => {
    $('resSave').textContent = j && j.ok ? (j.msg || '산책 기록이 저장되었습니다.') : '기록 저장에 실패했습니다. ' + ((j && j.msg) || '');
    if (j && j.ok && typeof j.balance === 'number') ptsSet(j.balance);
  }).catch(() => {
    $('resSave').textContent = '기록 저장에 실패했습니다. 잠시 뒤 다시 시도해 주세요.';
  });
}

/* 산책 중에 창을 닫거나 다른 사이트로 가면 그때까지 걸은 기록을 남긴다 ([산책 끝내기] 를 누르지 않고 나가는 사람이 많아 기록이 비어 있었다) */
window.addEventListener('pagehide', () => {
  if (!game.running || game.time < 30) return;
  const body = JSON.stringify({
    name: game.name, time: game.timeOfDay, distance: Math.round(game.distance * 10) / 10, duration: Math.floor(game.time),
    treats: game.treats, fetches: game.fetches, pooped: game.pooped, cleaned: game.cleaned,
    happiness: Math.round(game.happiness), score: calcScore(),
  });
  try { if (navigator.sendBeacon(CFG.api + '?action=save', new Blob([body], { type: 'application/json' }))) game.running = false; } catch (e) { /* 못 보내도 그냥 닫힌다 */ }
});

function loadStats() {
  fetch(CFG.api + '?action=list').then((r) => r.json()).then((j) => {
    if (!j || !j.ok) return;
    $('statWalks').textContent = j.count.toLocaleString('ko-KR') + '회';
    $('statDist').textContent = fmtDist(j.total_distance);
  }).catch(() => { /* 기록을 못 읽어도 시작 화면은 그대로 */ });
}

function openHistory() {
  const body = $('histBody');
  body.textContent = '';
  $('histSummary').textContent = '불러오는 중입니다.';
  show('historyLayer', true);
  const emptyRow = (msg) => {
    const tr = document.createElement('tr'), td = document.createElement('td');
    td.colSpan = 6; td.className = 'empty'; td.textContent = msg;
    tr.appendChild(td); body.appendChild(tr);
  };
  fetch(CFG.api + '?action=list').then((r) => r.json()).then((j) => {
    if (!j || !j.ok) throw new Error('fail');
    $('histSummary').textContent = '총 ' + j.count + '회, 누적 ' + fmtDist(j.total_distance) + ' 를 걸었습니다.';
    if (!j.walks.length) { emptyRow('아직 산책 기록이 없습니다.'); return; }
    j.walks.forEach((w) => {
      const tr = document.createElement('tr');
      [w.date, w.name, fmtDist(w.distance), fmtTime(w.duration), w.treats + '개', w.score + '점'].forEach((v) => {
        const td = document.createElement('td'); td.textContent = v; tr.appendChild(td);
      });
      body.appendChild(tr);
    });
  }).catch(() => {
    $('histSummary').textContent = '';
    emptyRow('기록을 불러오지 못했습니다.');
  });
}

/* ------------------------------------------------------------------ */
/* 입력                                                                 */
/* ------------------------------------------------------------------ */
const KEYMAP = {
  KeyW: 'up', ArrowUp: 'up', KeyS: 'down', ArrowDown: 'down',
  KeyA: 'left', ArrowLeft: 'left', KeyD: 'right', ArrowRight: 'right',
  ShiftLeft: 'shift', ShiftRight: 'shift',
};
window.addEventListener('keydown', (e) => {
  const tag = e.target && e.target.tagName;
  if (game.running && (tag === 'INPUT' || tag === 'TEXTAREA')) return;       // 대화를 적는 중
  if (!game.running) {
    if ($('startLayer').classList.contains('hidden')) return;
    if (e.code === 'Enter') startWalk();
    else if (e.code === 'KeyN' && tag !== 'INPUT' && tag !== 'TEXTAREA') setTime(TIME_ORDER[(TIME_ORDER.indexOf(game.timeOfDay) + 1) % TIME_ORDER.length]);
    else if (e.code === 'KeyP' && tag !== 'INPUT' && tag !== 'TEXTAREA') takePhoto();          // 산책 사진
    return;
  }
  if (KEYMAP[e.code]) { keys[KEYMAP[e.code]] = true; e.preventDefault(); }
  else if (e.code === 'Space') { e.preventDefault(); if (!e.repeat) throwBall(); }
  else if (e.code === 'KeyE') { if (!e.repeat) doAction(); }
  else if (e.code === 'Escape') actMenu(false);
  else if (e.code === 'KeyQ') { if (!e.repeat) setAuto(!game.auto); }
  else if (/^Digit[1-4]$/.test(e.code)) { if (!e.repeat) doTrick(['sit', 'paw', 'jump', 'spin'][+e.code.slice(5) - 1]); }
  else if (e.code === 'Digit5') { if (!e.repeat) giveWater(); }
  else if (e.code === 'Enter' && cafe.inside && CFG.cafe.chat) { e.preventDefault(); chatOpen(true); $('chatInput').focus(); }
});
window.addEventListener('keyup', (e) => { if (KEYMAP[e.code]) keys[KEYMAP[e.code]] = false; });
window.addEventListener('blur', () => { keys.up = keys.down = keys.left = keys.right = keys.shift = false; });

let dragId = null, dragX = 0, dragY = 0, dragLen = 0;
canvas.addEventListener('pointerdown', (e) => {
  if (dragId !== null) return;
  dragId = e.pointerId; dragX = e.clientX; dragY = e.clientY; dragLen = 0;
  try { canvas.setPointerCapture(e.pointerId); } catch (err) { /* 무시 */ }
});
canvas.addEventListener('pointermove', (e) => {
  if (e.pointerId !== dragId) return;
  dragLen += Math.abs(e.clientX - dragX) + Math.abs(e.clientY - dragY);
  cam.yaw -= (e.clientX - dragX) * 0.006;
  cam.pitch = clamp(cam.pitch + (e.clientY - dragY) * 0.004, 0.08, 1.25);
  dragX = e.clientX; dragY = e.clientY;
});
/* 화면을 끌지 않고 톡 눌렀으면, 벤치 위 [쉬기] 표시나 광고판을 눌렀는지 살핀다 */
const _ray = new THREE.Raycaster(), _pt = new THREE.Vector2();
/* 광고판을 눌렀으면 링크를 새 창으로 연다 (가까이 있고, 글이 보이는 앞쪽에서 눌렀을 때만) */
function adTap() {
  const near = [];
  for (let i = 0; i < billboards.length; i++) {
    const b = billboards[i];
    if (!b.url || Math.hypot(b.x - owner.pos.x, b.z - owner.pos.z) > 70) continue;
    if ((owner.pos.x - b.x) * b.nx + (owner.pos.z - b.z) * b.nz < 0.5) continue;            // 판 뒤쪽에서는 눌리지 않는다
    near.push(b.hit);
  }
  if (!near.length) return false;
  const hit = _ray.intersectObjects(near, false)[0];
  if (!hit) return false;
  for (let i = 0; i < billboards.length; i++) {
    if (billboards[i].hit === hit.object) { window.open(billboards[i].url, '_blank', 'noopener'); return true; }
  }
  return false;
}
function signTap(e) {
  if (cafe.inside) return;
  const rc = canvas.getBoundingClientRect();
  _pt.set((e.clientX - rc.left) / rc.width * 2 - 1, -((e.clientY - rc.top) / rc.height) * 2 + 1);
  _ray.setFromCamera(_pt, camera);
  if (billboards.length && adTap()) return;
  if (!game.running || owner.sitting) return;
  const list = [];
  for (let i = 0; i < benches.length; i++) { const b = benches[i]; if (b.sign && b.sign.visible) list.push(b.sign); }
  if (!list.length) return;
  const hit = _ray.intersectObjects(list, false)[0];
  if (!hit) return;
  for (let i = 0; i < benches.length; i++) { if (benches[i].sign === hit.object) { sitOn(benches[i]); return; } }
}
const dragEnd = (e) => { if (e.pointerId !== dragId) return; dragId = null; if (dragLen < 8 && e.type === 'pointerup') signTap(e); };
canvas.addEventListener('pointerup', dragEnd);
canvas.addEventListener('pointercancel', dragEnd);
canvas.addEventListener('wheel', (e) => {
  e.preventDefault();
  cam.dist = clamp(cam.dist + (e.deltaY > 0 ? 0.7 : -0.7), 3, 16);
}, { passive: false });
canvas.addEventListener('contextmenu', (e) => e.preventDefault());

const joyEl = $('joy'), knob = $('joyKnob');
let joyId = null;
function joyMove(e) {
  const r = joyEl.getBoundingClientRect(), R = r.width / 2;
  let dx = e.clientX - (r.left + R), dy = e.clientY - (r.top + R);
  const d = Math.hypot(dx, dy), max = R - 14;
  if (d > max) { dx = dx / d * max; dy = dy / d * max; }
  knob.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
  joy.x = dx / max; joy.y = -dy / max;
}
joyEl.addEventListener('pointerdown', (e) => {
  if (e.pointerType === 'mouse' && e.button !== 0) return;
  joyId = e.pointerId; joyEl.classList.add('drag');
  try { joyEl.setPointerCapture(e.pointerId); } catch (err) { /* 무시 */ }
  joyMove(e); e.preventDefault();
});
joyEl.addEventListener('pointermove', (e) => { if (e.pointerId === joyId) joyMove(e); });
const joyEnd = (e) => {
  if (e.pointerId !== joyId) return;
  joyId = null; joy.x = joy.y = 0; knob.style.transform = ''; joyEl.classList.remove('drag');
};
joyEl.addEventListener('pointerup', joyEnd);
joyEl.addEventListener('pointercancel', joyEnd);

$('btnRun').addEventListener('click', () => { runToggle = !runToggle; $('btnRun').classList.toggle('on', runToggle); });
$('btnBall').addEventListener('click', throwBall);
$('btnAuto').addEventListener('click', () => setAuto(!game.auto));
$('btnAutoPad').addEventListener('click', () => setAuto(!game.auto));
/* 행동 메뉴: 평소에는 숨겨 두고 [행동] 버튼을 누르면 지금 할 수 있는 행동과 개인기가 나온다 */
let menuTimer = 0;
function actMenu(open) {
  $('hud').classList.toggle('menu-open', open);
  $('btnAct').classList.toggle('on', open);
  clearTimeout(menuTimer);
  if (open) menuTimer = setTimeout(() => actMenu(false), 8000);      // 고르지 않으면 잠시 뒤 닫힌다
}
$('btnAct').addEventListener('click', () => actMenu(!$('hud').classList.contains('menu-open')));
$('hint').addEventListener('click', () => { doAction(); actMenu(false); });
$('btnCafeGo').addEventListener('click', () => { doAction(); actMenu(false); });
$('tricks').addEventListener('click', (e) => { const b = e.target.closest('button'); if (b && b.id !== 'hint') { if (b.getAttribute('data-act') === 'water') giveWater(); else doTrick(b.getAttribute('data-trick')); actMenu(false); } });
$('btnStart').addEventListener('click', startWalk);
if ($('btnStartNav')) $('btnStartNav').addEventListener('click', startWalk);   // 위쪽 메뉴의 [산책 시작]은 뺐다 (가운데 [산책 시작]만 쓴다)
const btnSat = $('btnStartSat'); if (btnSat) btnSat.addEventListener('click', startWalk);     // 동그란 시작 버튼 (비회원 표지에만 있다)
$('btnShot').addEventListener('click', takePhoto);
if (shop.on && $('shopLayer')) {                            // 애견상점 화면
  $('shopClose').addEventListener('click', shopClose);
  $('shopLayer').addEventListener('click', (e) => { if (e.target === $('shopLayer')) shopClose(); });
  $('shopTabs').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-tab]');
    if (!b) return;
    shop.tab = b.getAttribute('data-tab'); shop.focus = 0; shop.msg = '';
    shopRender();
  });
  $('shopGrid').addEventListener('click', (e) => {
    const b = e.target.closest('button[data-buy], button[data-wear], button[data-off]');
    if (!b) return;
    if (b.hasAttribute('data-buy')) shopBuy(+b.getAttribute('data-buy'));
    else if (b.hasAttribute('data-wear')) shopWear(+b.getAttribute('data-wear'), '');
    else shopWear(0, b.getAttribute('data-off'));
  });
}
$('shotClose').addEventListener('click', () => show('shotLayer', false));
$('shotLayer').addEventListener('click', (e) => { if (e.target === $('shotLayer')) show('shotLayer', false); });
$('btnHelp0').addEventListener('click', () => show('helpLayer', true));
/* 산책 결과는 잠깐 보여 주고 첫 화면으로 돌아간다 ([산책 기록] 을 누르면 기다린다) */
const RESULT_SEC = 6;
let resultTimer = 0;
function resultStop() { clearInterval(resultTimer); resultTimer = 0; $('btnAgain').textContent = '다시 산책하기'; }
function resultCountdown() {
  resultStop();
  let n = RESULT_SEC;
  const b = $('btnAgain'), tick = () => { b.textContent = '다시 산책하기 · ' + n; };
  tick();
  resultTimer = setInterval(() => { n--; if (n <= 0) { resultStop(); b.click(); } else tick(); }, 1000);
}
$('btnAgain').addEventListener('click', () => { resultStop(); show('resultLayer', false); show('startLayer', true); loadStats(); });
$('btnHistory1').addEventListener('click', resultStop);
/* 휴대폰: 산책 화면의 칸을 글자로만 줄였으므로, 지도는 [지도] 를 눌러야 보인다 (고른 상태는 기억한다).
   [산책 끝내기] 도 글자 단추라 잘못 누르기 쉬우니, 휴대폰에서는 한 번 더 눌러야 끝난다 */
const COMPACT = window.matchMedia('(max-width: 767px), (max-height: 480px)');
let mapOn = false, endTimer = 0;
try { mapOn = localStorage.getItem('dw_map') === '1'; } catch (e) { /* 저장소를 못 쓰면 지도는 꺼 둔다 */ }
function mapShow() {
  $('hud').classList.toggle('map-on', mapOn);
  $('btnMap').classList.toggle('on', mapOn); $('btnMap').setAttribute('aria-pressed', mapOn ? 'true' : 'false');
}
$('btnMap').addEventListener('click', () => {
  mapOn = !mapOn;
  try { localStorage.setItem('dw_map', mapOn ? '1' : '0'); } catch (e) { /* 저장 못 해도 이번 산책에는 적용된다 */ }
  mapShow();
});
mapShow();
/* [산책 끝내기]: 실수로 누르지 않게 한 번 더 물어본다 */
function endAsk(on) {
  const L = $('endAsk'); if (!L) { if (on) endWalk(); return; }
  if (on) {
    if (!game.running) return;
    $('endAskSum').textContent = '지금까지 ' + fmtTime(game.time) + ' 동안 ' + fmtDist(game.distance) + '를 걸었어요.';
    L.classList.remove('hidden');
    setTimeout(() => $('endAskNo').focus(), 30);
  } else L.classList.add('hidden');
}
$('btnEnd').addEventListener('click', () => { $('btnEnd').blur(); endAsk(true); });
$('endAskNo') && $('endAskNo').addEventListener('click', () => endAsk(false));
$('endAskYes') && $('endAskYes').addEventListener('click', () => { endAsk(false); endWalk(); });
$('endAsk') && $('endAsk').addEventListener('click', (e) => { if (e.target === $('endAsk')) endAsk(false); });
window.addEventListener('keydown', (e) => {
  const L = $('endAsk'); if (!L || L.classList.contains('hidden')) return;
  if (e.key === 'Escape') { e.preventDefault(); endAsk(false); }
  e.stopPropagation();                                            // 물어보는 동안에는 걷기 키가 먹지 않게
}, true);
$('btnHelp').addEventListener('click', () => show('helpLayer', true));
$('btnHelpClose').addEventListener('click', () => show('helpLayer', false));
$('btnHistory0').addEventListener('click', openHistory);
$('btnHistory1').addEventListener('click', openHistory);
$('btnHistClose').addEventListener('click', () => show('historyLayer', false));

$('coatChoices').addEventListener('click', (e) => {
  const b = e.target.closest('button'); if (!b) return;
  game.coat = b.getAttribute('data-coat');
  pick('coatChoices', 'data-coat', game.coat);
  setCoat(game.coat);
  savePref({ dog_color: game.coat });
});

/* 회원의 선택(강아지, 보호자, 코스, 털 색)을 계정에 저장. 모델과 코스는 다시 불러와야 하므로 새로 고친다 */
function savePref(data, reload) {
  if (!CFG.login) return;
  fetch(CFG.api + '?action=prefs', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf }, body: JSON.stringify(data) })
    .then((r) => r.json()).then((j) => {
      if (j && j.ok) { if (reload) hardReload(); return; }
      else { if (reload) prepBack(); toast((j && j.msg) || '저장하지 못했습니다.'); document.querySelectorAll('#pickField select').forEach((el) => { el.value = el.getAttribute('data-cur'); });
        if ($('dogPick')) $('dogPick').querySelectorAll('.dogcard').forEach((c) => c.classList.toggle('on', c.getAttribute('data-id') === $('dogPick').getAttribute('data-cur'))); }
    }).catch(() => { if (reload) { prepBack(); toast('저장하지 못했습니다.'); } });
}
document.querySelectorAll('#pickField select').forEach((el) => {
  if (el.id === 'timeSelect') return;                       // 시간은 저장 없이 바로 바뀐다
  el.addEventListener('change', () => {
    const d = {}; d[el.name] = el.value;
    const opt = el.options[el.selectedIndex];
    if (el.name === 'owner_model' && opt && opt.dataset.url) {   // 보호자는 그 자리에서 갈아입힌다
      savePref(d, false); el.setAttribute('data-cur', el.value); swapModel('owner', opt.dataset);
    } else {
      prepShow('배경을 바꾸고 있습니다', (opt ? opt.textContent.trim() + ' 코스를 ' : '') + '새로 짓는 중이에요');
      savePref(d, true);                                         // 배경 코스는 세상을 다시 지어야 한다
    }
  });
});
// 강아지를 사진으로 고른다 (화면을 새로 고치지 않고 모델만 바꿔 끼운다)
if ($('dogPick')) $('dogPick').addEventListener('click', (e) => {
  const b = e.target.closest('.dogcard');
  if (!b || b.disabled || b.classList.contains('on')) return;
  $('dogPick').querySelectorAll('.dogcard').forEach((c) => { c.classList.toggle('on', c === b); c.setAttribute('aria-pressed', c === b ? 'true' : 'false'); });
  $('dogPick').setAttribute('data-cur', b.getAttribute('data-id'));
  savePref({ dog_model: b.getAttribute('data-id') }, false);
  CFG.dogModelId = parseInt(b.getAttribute('data-id'), 10) || 0;
  if (b.dataset.url) swapModel('dog', b.dataset); else { prepShow('강아지를 바꾸고 있습니다'); hardReload(); }
});
const TIME_ORDER = ['day', 'sunset', 'night'];
function setTime(key) {
  if (!TIMES[key]) return;
  game.timeOfDay = key; store('dogwalk_time', key);
  pick('timeChoices', 'data-time', key);
  if ($('timeSelect')) $('timeSelect').value = key;
  applyTime(key);
}
$('timeChoices').addEventListener('click', (e) => {
  const b = e.target.closest('button'); if (!b) return;
  setTime(b.getAttribute('data-time'));
  if (b.hasAttribute('data-start')) startWalk();
});

function resize() {
  const w = window.innerWidth, h = window.innerHeight;
  renderer.setSize(w, h, false);
  camera.aspect = w / h;
  camera.updateProjectionMatrix();
}
window.addEventListener('resize', resize);

/* ------------------------------------------------------------------ */
/* 시작                                                                 */
/* ------------------------------------------------------------------ */
const savedCoat = CFG.login ? CFG.dogColor : 'none', savedTime = store('dogwalk_time'), savedName = store('dogwalk_name');
game.coat = savedCoat && COATS[savedCoat] !== undefined ? savedCoat : 'none';
if (savedTime && TIMES[savedTime]) game.timeOfDay = savedTime;
else if (CFG.defaultTime && TIMES[CFG.defaultTime]) game.timeOfDay = CFG.defaultTime;
if (CFG.dogName) $('dogName').value = CFG.dogName;
else if (savedName) $('dogName').value = savedName;
setCoat(game.coat);
applyTime(game.timeOfDay);
pick('coatChoices', 'data-coat', game.coat);
pick('timeChoices', 'data-time', game.timeOfDay);
if ($('timeSelect')) {
  $('timeSelect').value = game.timeOfDay;
  $('timeSelect').addEventListener('change', () => setTime($('timeSelect').value));
}
resize();
updateCamera(0, true);
loadStats();

/* 시작 화면: 장면이 표지의 배경이 된다. 글이 가운데를 덮으므로 강아지를 옆이나 아래로 비켜 놓는다 */
const HERO_SHIFT = document.querySelector('.stage.member') ? 0.27 : 0.17;      // 고르는 칸이 넓은 회원 화면에서는 더 옆으로 비킨다
function heroView() {
  const W = window.innerWidth, H = window.innerHeight;
  if ($('startLayer').classList.contains('hidden')) { camera.clearViewOffset(); return; }
  cam.dist += (5.8 - cam.dist) * 0.05; cam.pitch += (0.15 - cam.pitch) * 0.05;
  const wide = W >= 1024;
  camera.setViewOffset(W, H, wide ? -W * HERO_SHIFT : 0, -H * (wide ? 0.05 : 0.2), W, H);
}


/* ------------------------------------------------------------------ */
/* 같은 공간을 걷는 다른 회원: 반투명 실루엣                            */
/* ------------------------------------------------------------------ */
const ghosts = new Map();
const ghostDepth = new THREE.MeshBasicMaterial({ colorWrite: false });                       // 깊이만 먼저 그려 겹친 부분이 진해지지 않게 한다
const ghostFill = new THREE.MeshBasicMaterial({ color: 0x4a5566, transparent: true, opacity: 0.25, depthWrite: false, depthFunc: THREE.LessEqualDepth });   // 옅은 회청색 반투명
function ghostPart(parent, geo, x, y, z) {
  const g = new THREE.Group(); g.position.set(x, y, z);
  const a = new THREE.Mesh(geo, ghostDepth), b = new THREE.Mesh(geo, ghostFill);
  a.renderOrder = 20; b.renderOrder = 21; a.frustumCulled = b.frustumCulled = false;
  g.add(a, b); parent.add(g);
  return g;
}
const GEO = {
  head: new THREE.SphereGeometry(0.115, 14, 10), torso: new THREE.CapsuleGeometry(0.15, 0.4, 4, 12),
  leg: new THREE.CapsuleGeometry(0.068, 0.7, 3, 8).translate(0, -0.42, 0), arm: new THREE.CapsuleGeometry(0.048, 0.5, 3, 8).translate(0, -0.3, 0),
  dBody: new THREE.CapsuleGeometry(0.2, 0.55, 4, 10).rotateX(Math.PI / 2), dHead: new THREE.SphereGeometry(0.19, 12, 9),
  dLeg: new THREE.CapsuleGeometry(0.055, 0.34, 3, 6).translate(0, -0.22, 0), dTail: new THREE.CapsuleGeometry(0.04, 0.3, 3, 6).translate(0, 0.17, 0),
};
function ghostLabel(name) {
  const c = document.createElement('canvas'); c.width = 256; c.height = 64;
  const g = c.getContext('2d');
  g.font = '600 30px Pretendard, Outfit, -apple-system, sans-serif'; g.textAlign = 'center'; g.textBaseline = 'middle';
  g.fillStyle = 'rgba(28,32,44,0.9)'; const w = Math.min(244, g.measureText(name).width + 36);
  g.beginPath(); g.roundRect ? g.roundRect(128 - w / 2, 10, w, 44, 22) : g.rect(128 - w / 2, 10, w, 44); g.fill();
  g.fillStyle = 'rgba(255,255,255,0.92)'; g.fillText(name, 128, 33, 230);
  const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace;
  // 이름표: 항상 카메라를 바라보는 판
  const s = new THREE.Mesh(new THREE.PlaneGeometry(1.3, 0.325), new THREE.MeshBasicMaterial({ map: tex, alphaTest: 0.05, fog: false, side: THREE.DoubleSide }));
  s.renderOrder = 22; s.frustumCulled = false; s.userData.label = true;
  return s;
}
/* 강아지 이름표를 단다 (이름이 바뀌면 새로) */
function ghostName(gh, name) {
  if (gh.label) { gh.pet.remove(gh.label); gh.label.material.map.dispose(); gh.label.material.dispose(); gh.label.geometry.dispose(); }
  const k = gh.pet.scale.x || 1;
  gh.dogName = name; gh.label = ghostLabel(name || '강아지');
  gh.label.scale.setScalar(1 / k); gh.label.position.y = 1 + 0.34 / k; gh.pet.add(gh.label);          // 강아지 크기와 상관없이 같은 크기로, 머리 위에
}
/* 스킨 메시가 든 모델을 뼈대째 복제한다 */
function cloneSkinned(source) {
  const fromClone = new Map(), toClone = new Map(), clone = source.clone();
  (function walk(a, b) { fromClone.set(b, a); toClone.set(a, b); for (let i = 0; i < a.children.length; i++) walk(a.children[i], b.children[i]); }(source, clone));
  clone.traverse((n) => {
    if (!n.isSkinnedMesh) return;
    const src = fromClone.get(n);
    n.skeleton = src.skeleton.clone(); n.bindMatrix.copy(src.bindMatrix);
    n.skeleton.bones = src.skeleton.bones.map((b) => toClone.get(b));
    n.bind(n.skeleton, n.bindMatrix);
  });
  return { clone, toClone };
}
/* 다른 회원의 보호자: 내 보호자 모델을 복제해 한 가지 색의 반투명 사람 모양으로 (걷는 동작도 함께). 모델이 없으면 null */
function ghostMan() {
  if (!owner.model || !owner.proto) return null;
  return ghostManFrom(owner.model, owner.proto.model, owner.proto.clips, CFG.ownerWalkRef, CFG.ownerRunRef);
}
/* 실루엣 사람 모양을 주어진 모델에서 만든다 (가상 보호자는 남자·여자 보호자 모델을 따로 쓴다) */
function ghostManFrom(src, srcModel, clips, walkRef, runRef) {
  const c = cloneSkinned(src), drop = [], list = [];
  c.clone.traverse((n) => { if (n.userData.outline) drop.push(n); else if (n.isMesh) list.push(n); });
  drop.forEach((n) => { if (n.parent) n.parent.remove(n); });                      // 외곽선은 뺀다
  list.forEach((n) => {
    n.material = ghostDepth; n.renderOrder = 20; n.castShadow = n.receiveShadow = false; n.frustumCulled = false;
    const f = n.isSkinnedMesh ? new THREE.SkinnedMesh(n.geometry, ghostFill) : new THREE.Mesh(n.geometry, ghostFill);
    if (n.isSkinnedMesh) { f.bind(n.skeleton, n.bindMatrix); f.bindMode = n.bindMode; }
    f.renderOrder = 21; f.frustumCulled = false; f.userData.outline = true; n.add(f);
  });
  return { root: c.clone, anim: makeAnimator(c.toClone.get(srcModel), clips, walkRef, runRef) };
}
function makeGhost(o) {
  const man = new THREE.Group(), pet = new THREE.Group(), gm = o.proto ? ghostManFrom(o.proto.wrap, o.proto.model, o.proto.clips, o.proto.walk, o.proto.run) : ghostMan();
  let legs = null, arms = null;
  if (gm) man.add(gm.root);
  else {                                                       // 보호자 모델을 아직 못 읽었을 때: 단순한 사람 모양
    ghostPart(man, GEO.head, 0, 1.53, 0); ghostPart(man, GEO.torso, 0, 1.12, 0);
    legs = [ghostPart(man, GEO.leg, 0.09, 0.84, 0), ghostPart(man, GEO.leg, -0.09, 0.84, 0)];
    arms = [ghostPart(man, GEO.arm, 0.21, 1.38, 0), ghostPart(man, GEO.arm, -0.21, 1.38, 0)];
  }
  // 강아지는 키 1 기준으로 만들고 그 회원이 고른 강아지 키만큼 줄인다
  ghostPart(pet, GEO.dBody, 0, 0.56, 0); ghostPart(pet, GEO.dHead, 0, 0.8, 0.5);
  const dlegs = [[0.11, 0.3], [-0.11, 0.3], [0.11, -0.3], [-0.11, -0.3]].map((p) => ghostPart(pet, GEO.dLeg, p[0], 0.44, p[1]));
  const tail = ghostPart(pet, GEO.dTail, 0, 0.66, -0.46); tail.rotation.x = -0.9;
  pet.scale.setScalar(clamp(o.dogH || 0.4, 0.2, 1.2));
  scene.add(man, pet);
  const gh = { man, pet, legs, arms, dlegs, tail, label: null, dogName: '', anim: gm ? gm.anim : null, skinned: gm ? gm.root : null, ph: 0, dph: 0, sp: 0, dsp: 0, to: o };
  ghostName(gh, o.dog || '');                                  // 이름표는 강아지 이름
  man.position.set(o.x, 0, o.z); man.rotation.y = o.h; pet.position.set(o.dx, 0, o.dz); pet.rotation.y = o.dh;
  return gh;
}
function dropGhost(id) {
  const gh = ghosts.get(id); if (!gh) return;
  gh.label.material.map.dispose(); gh.label.material.dispose(); gh.label.geometry.dispose();
  if (gh.skinned) gh.skinned.traverse((n) => { if (n.isSkinnedMesh && !n.userData.outline) n.skeleton.dispose(); });
  scene.remove(gh.man, gh.pet); ghosts.delete(id);
}
function clearGhosts() { Array.from(ghosts.keys()).forEach(dropGhost); }
let presenceBusy = 0;
function presenceSend(leave) {
  // 앞선 요청이 5초 넘게 답이 없으면 기다리지 않고 다시 보낸다 (한 번 막히면 실루엣이 끊기므로)
  const inCafe = cafe.inside, zo = inCafe ? CAFE_Z : 0, sentSeat = cafe.seat;       // 카페 안의 자리는 뒤뜰 기준으로 보낸다
  if (!CFG.login || !(CFG.presence || cafe.on) || (!leave && !CFG.presence && !inCafe) || (!leave && presenceBusy && performance.now() - presenceBusy < 5000)) return;
  presenceBusy = performance.now();
  const body = leave ? { leave: 1 } : { x: +owner.pos.x.toFixed(2), z: +(owner.pos.z - zo).toFixed(2), h: +(((owner.heading % TAU) + TAU) % TAU).toFixed(2),
    dx: +dog.pos.x.toFixed(2), dz: +(dog.pos.z - zo).toFixed(2), dh: +(((dog.heading % TAU) + TAU) % TAU).toFixed(2), sit: owner.sitting ? 1 : 0, nm: (game.name || '').slice(0, 12) };
  if (inCafe && !leave) {
    const F = dog.free, ps = F && dog.state === 'free' ? F.pose : dog.state === 'pet' ? 'rest' : null;
    body.cafe = 1; body.since = cafe.last; body.pose = dog.drinking ? 3 : ps === 'sniff' ? 2 : ps ? 1 : 0;
    body.seat = cafe.seat;                                    // 앉은 파라솔 의자 (0 = 서 있음)
  }
  fetch(CFG.api + '?action=presence', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body), keepalive: !!leave })
    .then((r) => r.json()).then((j) => {
      presenceBusy = 0;
      if (leave || !j || !j.ok || !game.running) return;
      if ((j.cafe ? 1 : 0) !== (cafe.inside ? 1 : 0) || inCafe !== cafe.inside) return;   // 그사이 카페를 드나들었으면 버린다
      if (cafe.inside) { cafeSync(j, sentSeat); return; }
      const seen = {};
      (j.others || []).forEach((o) => {
        seen[o.id] = 1;
        let gh = ghosts.get(o.id);
        if (gh && !gh.skinned && owner.proto) { dropGhost(o.id); gh = null; }      // 보호자 모델을 읽기 전에 만든 단순한 모양은 사람 모양으로 바꾼다
        if (gh) { gh.to = o; if ((o.dog || '') !== gh.dogName) ghostName(gh, o.dog || ''); } else ghosts.set(o.id, makeGhost(o));
      });
      Array.from(ghosts.keys()).forEach((id) => { if (!seen[id]) dropGhost(id); });
    }).catch(() => { presenceBusy = 0; });
}
function updateGhosts(dt) {
  if (!CFG.presence) return;
  const k = 1 - Math.exp(-3 * dt);
  ghosts.forEach((gh) => ghostStep(gh, dt, k));
}
/* 실루엣 하나: 받은 자리(gh.to)로 따라가며 팔다리를 흔든다 (다른 보호자, 산책길의 가상 보호자) */
function ghostStep(gh, dt, k) {
  {
    const o = gh.to, m = gh.man.position, d = gh.pet.position;
    // 받은 위치로 부드럽게 따라가고, 움직인 만큼 팔다리를 흔든다
    const mx = (o.x - m.x) * k, mz = (o.z - m.z) * k, px = (o.dx - d.x) * k, pz = (o.dz - d.z) * k;
    if (Math.hypot(o.x - m.x, o.z - m.z) > 25) { m.set(o.x, 0, o.z); d.set(o.dx, 0, o.dz); }
    else { m.x += mx; m.z += mz; d.x += px; d.z += pz; }
    gh.man.rotation.y = lerpAngle(gh.man.rotation.y, o.h, k); gh.pet.rotation.y = lerpAngle(gh.pet.rotation.y, o.dh, k);
    gh.sp += (Math.hypot(mx, mz) / Math.max(dt, 0.001) - gh.sp) * k; gh.dsp += (Math.hypot(px, pz) / Math.max(dt, 0.001) - gh.dsp) * k;
    gh.ph += dt * (3 + gh.sp * 3.2); gh.dph += dt * (5 + gh.dsp * 5);
    const a = clamp(gh.sp * 0.4, 0, 0.75) * Math.sin(gh.ph), sit = o.sit ? 1 : 0;
    if (gh.anim) gh.anim.update(dt, gh.sp, !!sit);             // 사람 모양: 걷는 동작
    else if (gh.legs) {
      gh.legs[0].rotation.x = a - sit * 1.45; gh.legs[1].rotation.x = -a - sit * 1.45;
      gh.arms[0].rotation.x = -a * 0.8; gh.arms[1].rotation.x = a * 0.8;
    }
    gh.man.position.y += ((sit && !(gh.anim && gh.anim.hasSit) ? -0.38 : 0) - gh.man.position.y) * k;
    const b = clamp(gh.dsp * 0.35, 0, 0.7) * Math.sin(gh.dph);
    gh.dlegs[0].rotation.x = b; gh.dlegs[3].rotation.x = b; gh.dlegs[1].rotation.x = -b; gh.dlegs[2].rotation.x = -b;
    gh.tail.rotation.z = Math.sin(gh.dph * 1.3) * 0.35;
    gh.label.rotation.y = Math.atan2(camera.position.x - d.x, camera.position.z - d.z - bendZ(d.x, d.z)) - gh.pet.rotation.y;   // 화면에 보이는 자리 기준으로 카메라를 본다
  }
}
// 위치는 화면 그리기와 따로 1초마다 주고받는다. 창이 가려져 화면이 멈춰도 계속 보내므로 다른 회원 화면에서 사라지지 않는다
if (CFG.login && (CFG.presence || cafe.on)) setInterval(() => { if (game.running) presenceSend(false); }, 1000);
window.addEventListener('pagehide', () => { if (game.running) presenceSend(true); });


/* 만화 스타일: 재질의 반짝임과 잔 요철을 없애고(밝고 고른 색면), 캐릭터에는 외곽선을 두른다.
   모델이 나중에 불러와지기도 하므로 처음 얼마 동안 주기적으로 훑는다. */
const toonDone = new WeakSet();
function toonSweep() {
  scene.traverse((o) => {
    if (!o.isMesh || !o.material) return;
    (Array.isArray(o.material) ? o.material : [o.material]).forEach((m) => {
      if (toonDone.has(m) || !m.isMeshStandardMaterial) return;
      toonDone.add(m);
      m.roughness = 1; m.metalness = 0; m.metalnessMap = null; m.roughnessMap = null; m.normalMap = null; m.bumpMap = null; m.envMapIntensity = 0;
      if (m.color && !m.map) m.color.offsetHSL(0, 0.06, 0.03);
      m.needsUpdate = true;
    });
  });
}
// 외곽선: 뒤집은 겉면을 바깥으로 살짝 밀어 그린다. 굵기는 화면 픽셀 기준이라 가까이서나 멀리서나 같은 굵기로 보이고,
// 아주 멀어지면 캐릭터보다 선이 두꺼워지지 않도록 실제 길이(3cm)로 한도를 둔다
/* 가장자리 선용 꼭짓점 법선: 자리가 같은 꼭짓점끼리 평균낸다 (이음매에서 선이 갈라져 지저분해지는 것을 막는다) */
function outlineGeo(src) {
  if (src.userData.outGeo) return src.userData.outGeo;
  const pos = src.attributes.position, nor = src.attributes.normal;
  if (!pos || !nor) return src;
  const g = new THREE.BufferGeometry();
  for (const k in src.attributes) { if (k !== 'normal') g.setAttribute(k, src.attributes[k]); }
  if (src.index) g.setIndex(src.index);
  const map = new Map(), out = new Float32Array(nor.count * 3);
  for (let i = 0; i < pos.count; i++) {
    const k = Math.round(pos.getX(i) * 8192) + ',' + Math.round(pos.getY(i) * 8192) + ',' + Math.round(pos.getZ(i) * 8192);
    let a = map.get(k);
    if (!a) { a = { x: 0, y: 0, z: 0, i: [] }; map.set(k, a); }
    a.x += nor.getX(i); a.y += nor.getY(i); a.z += nor.getZ(i); a.i.push(i);
  }
  map.forEach((a) => {
    const l = Math.hypot(a.x, a.y, a.z) || 1;
    for (let j = 0; j < a.i.length; j++) { const i = a.i[j]; out[i * 3] = a.x / l; out[i * 3 + 1] = a.y / l; out[i * 3 + 2] = a.z / l; }
  });
  g.setAttribute('normal', new THREE.BufferAttribute(out, 3));
  g.boundingSphere = src.boundingSphere; g.boundingBox = src.boundingBox;
  src.userData.outGeo = g;
  return g;
}
function toonOutline(root, px, color, maxT) {
  if (px <= 0) return;
  const cap = (maxT || 0.03).toFixed(4);    // 선이 몸 크기에 비해 두꺼우면 주름 사이로 삐져나와 지저분해진다
  const skinned = [];
  root.traverse((o) => { if (o.isSkinnedMesh && !o.userData.outline && !o.userData.outlined) skinned.push(o); });
  skinned.forEach((o) => {
    o.userData.outlined = true;                                   // 한 번만 두른다
    const mat = new THREE.MeshBasicMaterial({ color: color || 0x4a372c, side: THREE.BackSide, fog: true });
    mat.onBeforeCompile = (sh) => {
      sh.uniforms.uOutK = outlineK;
      // 뒷면 재질에서는 transformedNormal 이 뒤집혀 있으므로 objectNormal 로 바깥 방향을 다시 구한다
      sh.vertexShader = 'uniform float uOutK;\n' + sh.vertexShader.replace('#include <project_vertex>',
        '#include <project_vertex>\n  #ifdef USE_SKINNING\n  float oT = min(' + px.toFixed(2) + ' * uOutK * max(-mvPosition.z, 0.0), ' + cap + ');\n' +
        '  mvPosition.xyz += normalize(normalMatrix * objectNormal) * oT;\n  gl_Position = projectionMatrix * mvPosition;\n  #endif');
    };
    const line = new THREE.SkinnedMesh(outlineGeo(o.geometry), mat);
    line.bind(o.skeleton, o.bindMatrix); line.bindMode = o.bindMode;
    line.userData.outline = true; line.frustumCulled = false; line.castShadow = false; line.renderOrder = o.renderOrder;
    o.add(line);
  });
}
// 굵기(관리자 설정, 화면 픽셀): 0 없음, 1 가늘게, 2 보통, 3 굵게
const OUTLINE = [0, 1.6, 2.6, 4][clamp(CFG.outline | 0, 0, 3)];
const dogCap = () => Math.max(0.005, (CFG.dogHeight || 0.4) * 0.018);
if (TOON) { let n = 0; const iv = setInterval(() => { toonSweep(); if (dog.model) toonOutline(dog.model, OUTLINE * 0.85, 0, dogCap()); if (owner.model) toonOutline(owner.model, OUTLINE); if (++n > 40) clearInterval(iv); }, 700); }

/* ------------------------------------------------------------------ */
/* 애견카페                                                             */
/* ------------------------------------------------------------------ */
/* 코스마다 길 중간에 카페 건물이 있다. 문 앞에서 [행동]을 누르면 화면이 바뀌어 카페 뒤뜰(놀이터)로 들어간다.
   뒤뜰에서는 목줄을 풀어 강아지가 마음대로 뛰어놀고(다른 강아지 쫓기, 냄새 맡기, 급수대에서 물 마시기, 쉬기),
   같은 카페에 있는 다른 회원과 강아지가 제 모습으로 보이며 보호자끼리 대화할 수 있다.
   뒤뜰 좌표: 동서 u = x (-13 ~ 13), 남북 v = z - CAFE_Z (-9 카페 쪽 ~ 9). 모델은 tools/cafe_assets.py 와 같은 배치를 쓴다. */
const YARD = { u: 12.55, v0: -8.6, v1: 8.55, gate: 1.0, door: -10.9 };
const CAFE_WATER = [{ u: 11.88, v: -1.12 }, { u: 11.88, v: -1.88 }];       // 급수대 물그릇 (강아지는 서쪽에서 다가와 동쪽을 보고 마신다)
const CAFE_HURDLES = [-4, 0, 4], CAFE_HURDLE_V = 0.6;
const CAFE_SNIFF = [[-2.4, -7.2], [-10.6, 7.0], [0.9, 6.3], [-9.6, 7.6], [9.4, 7.6], [-11.6, -6.2], [11.6, -6.4], [-11.4, 0.3], [10.7, 4.5], [-7.0, 4.6], [6.2, -2.5]];
const CAFE_NAMES = ['보리', '콩이', '두부', '초코', '호두', '모찌', '감자', '밤이'];
/* 막힌 자리 (u, v, 반지름). own: 보호자만 막는다 (강아지는 지나가거나 뛰어넘는다) */
const CAFE_COLS = [
  [-9.2, -6.0, 1.15], [-5.4, -6.5, 1.15], [5.6, -6.5, 1.15], [9.4, -6.0, 1.15],                 // 파라솔 탁자
  [-12.25, -2.0, 0.9], [-12.25, 2.6, 0.9],                                                    // 긴 의자
  [12.05, -1.5, 0.6, 1], [11.5, 3.2, 0.85], [11.5, 5.9, 0.85],                                // 급수대, 개집
  [-8.6, 5.6, 1.56, 1],                                                                       // 풀장
  [2.4, 5.9, 0.62], [3.6, 5.9, 0.62], [4.8, 5.9, 0.62], [-4.5, 5.8, 0.62], [-3.6, 5.8, 0.62], [-2.7, 5.8, 0.62],   // 터널, A자 오르막
  [-2.4, -7.9, 0.5], [-11.3, 7.3, 0.6], [-0.6, 8.35, 0.2], [0.6, 8.35, 0.2],                    // 장난감 상자, 화분 나무, 뼈다귀 간판 기둥
].map((c) => ({ x: c[0], z: CAFE_Z + c[1], r: c[2], own: !!c[3] }));
CAFE_HURDLES.forEach((u) => [-0.62, 0.62].forEach((d) => CAFE_COLS.push({ x: u, z: CAFE_Z + CAFE_HURDLE_V + d, r: 0.12, own: true })));
for (let i = 0; i < 6; i++) CAFE_COLS.push({ x: 7.3 - 1.8 + i * 0.72, z: CAFE_Z - 3.3, r: 0.1, own: false });   // 지그재그 막대
/* 파라솔 탁자 넷과 둥근 의자 열둘 (탁자마다 셋, 마당 모델 yard.glb 에 놓인 자리). 의자 번호 1~12, 탁자 번호 1~4.
   보호자가 의자에 앉으면 같은 탁자에 앉은 보호자끼리만 대화한다 (서 있으면 대화하지 못한다). heading: 탁자를 바라보는 방향 */
const CAFE_TABLES = [[-9.2, -6.0], [-5.4, -6.5], [5.6, -6.5], [9.4, -6.0]];
const CAFE_SEATS = [[-10.17, -6.30], [-8.97, -5.01], [-8.45, -6.69], [-5.25, -7.51], [-6.35, -6.13], [-4.60, -5.87], [5.55, -7.52], [4.74, -5.95], [6.51, -6.03], [8.40, -6.22], [9.71, -5.03], [10.09, -6.75]]
  .map((s, i) => { const t = CAFE_TABLES[i / 3 | 0]; return { id: i + 1, table: (i / 3 | 0) + 1, x: s[0], z: CAFE_Z + s[1], heading: Math.atan2(t[0] - s[0], t[1] - s[1]), stool: true }; });
const SEAT_NEAR = 1.6;                                        // 탁자 둘레에 막혀 의자까지 0.5m 쯤 남으므로 넉넉히 잡는다
function cafeSeatTaken(id) { let hit = false; cafe.others.forEach((O) => { if (O.to && O.to.seat === id) hit = true; }); return hit; }
function cafeSeatNear() {                                     // 앉을 수 있는 가장 가까운 빈 의자
  let best = null, bd = SEAT_NEAR;
  for (let i = 0; i < CAFE_SEATS.length; i++) {
    const s = CAFE_SEATS[i], d = Math.hypot(s.x - owner.pos.x, s.z - owner.pos.z);
    if (d < bd && !cafeSeatTaken(s.id)) { bd = d; best = s; }
  }
  return best;
}
function cafeTableMates(table) { const l = []; cafe.others.forEach((O) => { if (O.to && O.to.seat && Math.ceil(O.to.seat / 3) === table) l.push(O.name + '님'); }); return l; }
/* 대화 칸: 의자에 앉아 있을 때만 쓸 수 있다 */
function cafeChatMode() {
  const can = !!CFG.cafe.chat, on = can && cafe.seat > 0;
  show('btnOrder', cafe.seat > 0); if (!cafe.seat) cafeMenuOpen(false);
  show('chatForm', on); show('chatNote', !on); $('chatBox').classList.toggle('guest', !on);
  $('chatNote').textContent = !CFG.login ? '화면을 새로 고치면 다른 보호자와 대화할 수 있어요.' : !can ? '지금은 대화를 쓸 수 없습니다.' : '파라솔 의자에 앉으면 같은 탁자의 보호자와 대화할 수 있어요.';
  if (!on && document.activeElement === $('chatInput')) $('chatInput').blur();
}
function cafeSit(s) {
  if (!cafe.inside || cafe.busy || owner.sitting || !s) return;
  if (cafeSeatTaken(s.id)) { toast('다른 보호자가 앉아 있는 자리예요.'); return; }
  owner.sitting = true; owner.bench = s; cafe.seat = s.id;
  owner.pos.set(s.x - Math.sin(s.heading) * 0.05, 0, s.z - Math.cos(s.heading) * 0.05); owner.heading = s.heading; owner.speed = 0;   // 엉덩이가 둥근 의자 한가운데에 오는 자리 (탁자를 보고 앉는다)
  cafe.last = -1;                                             // 앉기 전에 오간 이야기는 받지 않는다
  cafeChatMode(); actMenu(false);
  const mates = cafeTableMates(s.table);
  chatLine({ sys: 1, msg: s.table + '번 탁자에 앉았어요. ' + (CFG.cafe.chat ? (mates.length ? mates.join(', ') + '과 이야기할 수 있어요.' : '같은 탁자에 앉는 보호자와 이야기할 수 있어요.') : '') });
  presenceSend(false);
}
/* 의자에서 일어난다 (standUp 에서 부른다). lost: 같은 자리에 다른 보호자가 먼저 앉았을 때 */
function cafeUnsit(b, lost) {
  owner.pos.set(b.x - Math.sin(b.heading) * 0.75, 0, b.z - Math.cos(b.heading) * 0.75);     // 탁자 반대쪽으로 일어선다
  cafeCollide(owner.pos, 0.35, false);
  cafe.seat = 0; cafe.last = -1; foodClearMine();
  if (!cafe.inside) return;
  cafeChatMode();
  chatLine({ sys: 1, msg: lost ? '다른 보호자가 먼저 앉은 자리예요. 다른 의자에 앉아 주세요.' : '자리에서 일어났어요.' });
  presenceSend(false);
}

/* ---------- 카페 주문: 의자에 앉아 음료·빵을 시키면 잠시 뒤 내 앞 탁자에 놓인다 (무료, 한 자리에 3개까지, 넘치면 먼저 시킨 것부터 치운다).
   모델은 Blender 로 실제 크기(컵 지름 8cm 안팎)로 만들었고, 게임 속 사람·탁자에 맞게 FOOD_SCALE 배로 키워 놓는다.
   같은 카페의 다른 보호자에게도 presence(food) 로 보여 준다 ---------- */
/* ---------- 내 포인트: 왼쪽 위에 보이고, 상점·동물병원·선물 상자·카페 주문·산책 저장 뒤에 같이 바뀐다 ---------- */
const pts = { n: CFG.points | 0 };
function ptsSet(n) {
  pts.n = Math.max(0, n | 0);
  const e = $('hudPts'); if (e) e.textContent = pts.n.toLocaleString();
  if (VET) VET.points = pts.n;
  if (SHOP) { SHOP.points = pts.n; shop.points = pts.n; }
  if (VET && typeof vetPts === 'function') vetPts();
  if (cafe.inside) cafeMenuPts();
}
const CAFE_MENU = (CFG.cafe && CFG.cafe.menu) || [];          // [{id, name, price}] 값은 관리자 > 애견카페에서 정한다 (0 = 무료)
const FOOD_DIR = 'assets/models/cafe/food/', FOOD_MAX = 3, FOOD_SCALE = 1.5, FOOD_TOP = 0.768, FOOD_WAIT = 2600;
const foodProto = {};
cafe.food = new Map(); cafe.myFood = []; cafe.orders = 0;
function foodModel(code) {
  if (!foodProto[code]) foodProto[code] = glbScene(FOOD_DIR + code + '.glb');
  return foodProto[code];
}
/* key 의 자리(seatId) 앞 탁자 위에 list(쉼표로 이은 메뉴 코드)를 놓는다. 바뀐 게 없으면 그대로 둔다 */
function foodShow(key, seatId, list) {
  const sig = seatId + ':' + (list || ''); let F = cafe.food.get(key);
  if (F && F.sig === sig) return;
  const old = F ? F.items : {};
  if (F && cafe.group) cafe.group.remove(F.group);
  cafe.food.delete(key);
  const S = seatId ? CAFE_SEATS[seatId - 1] : null;
  if (!S || !list || !cafe.group) return;
  const T = CAFE_TABLES[S.table - 1], sx = S.x, sz = S.z - CAFE_Z, L = Math.hypot(sx - T[0], sz - T[1]) || 1;
  const ux = (sx - T[0]) / L, uz = (sz - T[1]) / L, codes = list.split(',').filter((c) => CAFE_MENU.some((m) => m.id === c)).slice(0, FOOD_MAX);
  const g = new THREE.Group(); F = { sig, group: g, items: {} }; cafe.food.set(key, F); cafe.group.add(g);
  const gap = 0.2, mid = (codes.length - 1) / 2;
  codes.forEach((c, i) => {
    const k = c + '#' + codes.slice(0, i).filter((x) => x === c).length;   // 같은 메뉴를 두 번 시켜도 따로 센다
    const off = (i - mid) * gap, r = 0.47;                        // 의자에 앉은 사람 손이 닿는 탁자 가장자리 쪽
    const px = T[0] + ux * r - uz * off, pz = T[1] + uz * r + ux * off;
    F.items[k] = 1;
    foodModel(c).then((proto) => {
      if (!proto || cafe.food.get(key) !== F) return;
      const m = proto.clone(true);
      m.position.set(px, FOOD_TOP, pz); m.rotation.y = Math.atan2(ux, uz) + (c === 'croissant' || c === 'dogcookie' ? 0.5 : 0);
      const plate = (c === 'coffee' || c === 'latte') && m.getObjectByName('plate');   // 컵 받침은 탁자에 두고 컵만 든다
      if (plate) {
        const hold = new THREE.Group(); hold.position.copy(m.position); hold.rotation.copy(m.rotation);
        hold.userData.pop = old[k] ? 1 : 0; hold.scale.setScalar(FOOD_SCALE * (old[k] ? 1 : 0.01));
        hold.add(plate); g.add(hold);
      }
      const bb = new THREE.Box3().setFromObject(m);                 // 쥘 높이: 모델 높이의 45% (키운 뒤 기준)
      m.userData.code = c; m.userData.home = m.position.clone(); m.userData.ry = m.rotation.y; m.userData.gh = Math.max(0.02, (bb.max.y - bb.min.y) * FOOD_SCALE * 0.45);
      m.userData.pop = old[k] ? 1 : 0; m.scale.setScalar(FOOD_SCALE * (old[k] ? 1 : 0.01));
      g.add(m);
    });
  });
}
function foodTick(dt) {                                        // 새로 놓인 것은 살짝 튀어 오르며 나타난다
  cafe.food.forEach((F) => F.group.children.forEach((m) => {
    if (m.userData.pop >= 1) return;
    const t = m.userData.pop = Math.min(1, m.userData.pop + dt * 2.6);
    m.scale.setScalar(FOOD_SCALE * Math.max(0.01, t + Math.sin(t * Math.PI) * 0.18));
  }));
}
/* ---------- 앉아서 먹고 마시기: 탁자에 놓인 음료·빵을 오른손으로 집어 입으로 가져갔다가 내려놓는다 ----------
   팔은 CCD IK(어깨·팔꿈치를 차례로 돌려 손목을 목표에 맞춘다)로 움직이고, 앉은 자세 위에 가중치로 섞는다.
   빵·케이크는 한 입 먹을 때마다 조금씩 작아진다. 강아지 간식은 사람이 먹지 않는다. 다른 회원도 이 화면에서 같은 동작을 한다 */
const EAT_T = 4.8, DRINKS = { coffee: 1, latte: 1, juice: 1, smoothie: 1 };
const _eP = new THREE.Vector3(), _eE = new THREE.Vector3(), _eA = new THREE.Vector3(), _eB = new THREE.Vector3(), _eT = new THREE.Vector3();
const _eL = new THREE.Vector3(), _eFd = new THREE.Vector3(), _eSd = new THREE.Vector3(), _eC = new THREE.Vector3(), _eT2 = new THREE.Vector3(), _eS2 = new THREE.Vector3();
const _eM4a = new THREE.Matrix4(), _eM4b = new THREE.Matrix4();
const _eW2 = new THREE.Vector3(), _eH = new THREE.Vector3(), _eM = new THREE.Vector3(), _eG = new THREE.Vector3(), _eF = new THREE.Vector3(), _eUp = new THREE.Vector3(0, 1, 0);
const _eQ = new THREE.Quaternion(), _eW = new THREE.Quaternion(), _ePW = new THREE.Quaternion(), _eS = new THREE.Quaternion();
function eatRig(root) {
  if (root.userData.eat !== undefined) return root.userData.eat;
  let a = null, f = null, h = null, hd = null, sp = null, mid = null, idx = null, pky = null;
  root.traverse((o) => {
    if (!o.isBone) return;
    if (!a && /rightarm$/i.test(o.name)) a = o; else if (!f && /rightforearm$/i.test(o.name)) f = o;
    else if (!h && /righthand$/i.test(o.name)) h = o; else if (!hd && /head$/i.test(o.name)) hd = o; else if (!sp && /spine1$/i.test(o.name)) sp = o;
    else if (!mid && /righthandmiddle1$/i.test(o.name)) mid = o; else if (!idx && /righthandindex1$/i.test(o.name)) idx = o; else if (!pky && /righthandpinky1$/i.test(o.name)) pky = o;
  });
  return (root.userData.eat = a && f && h && hd ? { a, f, h, hd, sp, mid, idx, pky, qa: new THREE.Quaternion(), qf: new THREE.Quaternion() } : null);
}
function ikArm(R, target, w) {                               // 손목(R.h)을 target 으로. w 만큼만 섞는다
  if (w <= 0.001) return;
  R.qa.copy(R.a.quaternion); R.qf.copy(R.f.quaternion);
  R.a.updateMatrixWorld(true);
  for (let it = 0; it < 8; it++) {
    for (const b of [R.f, R.a]) {
      b.getWorldPosition(_eP); R.h.getWorldPosition(_eE);
      _eA.subVectors(_eE, _eP).normalize(); _eB.subVectors(target, _eP).normalize();
      _eQ.setFromUnitVectors(_eA, _eB);
      b.getWorldQuaternion(_eW); b.parent.getWorldQuaternion(_ePW);
      b.quaternion.copy(_ePW.invert().multiply(_eQ).multiply(_eW));
      b.updateMatrixWorld(true);                                   // 다음 뼈가 바뀐 자리를 보도록 바로 고친다
    }
  }
  _eS.copy(R.a.quaternion); R.a.quaternion.slerpQuaternions(R.qa, _eS, w);
  _eS.copy(R.f.quaternion); R.f.quaternion.slerpQuaternions(R.qf, _eS, w);
  R.a.updateMatrixWorld(true);
}
const ease = (x) => x <= 0 ? 0 : x >= 1 ? 1 : x * x * (3 - 2 * x);
/* st: 이 사람의 먹기 상태 {item, t, next}, root: 사람 모델, key: 탁자 음식 묶음(cafe.food 의 키), yaw: 사람이 보는 방향 */
function eatTick(st, root, key, dt, yaw) {
  const F = cafe.food.get(key);
  if (!st.item) {
    st.next -= dt;
    if (st.next > 0 || !F) return;
    const items = F.group.children.filter((m) => m.userData.code && m.userData.code !== 'dogcookie' && m.userData.pop >= 1);
    if (!items.length) { st.next = 2; return; }
    st.item = items[(Math.random() * items.length) | 0]; st.t = 0;
  }
  const m = st.item;
  if (!m.parent || !F || m.parent !== F.group) { st.item = null; st.next = 2; return; }     // 그사이 치웠다
  const R = eatRig(root);
  if (!R) { st.item = null; st.next = 60; return; }
  st.t += dt;
  const t = st.t, drink = !!DRINKS[m.userData.code], gh = m.userData.gh * (m.userData.left || 1);
  if (t >= EAT_T) {                                             // 다 내려놓았다
    m.position.copy(m.userData.home); m.rotation.set(0, m.userData.ry, 0);
    st.item = null; st.next = 6 + Math.random() * 9; return;
  }
  root.updateMatrixWorld(true);
  _eH.copy(m.userData.home); cafe.group.localToWorld(_eH);                  // 탁자 위 제자리 (바닥 기준)
  R.hd.getWorldPosition(_eM);
  _eF.set(Math.sin(yaw), 0, Math.cos(yaw));                                 // 사람이 보는 쪽
  const table = _eT.copy(_eH).addScaledVector(_eUp, gh);                    // 탁자에서 쥘 자리
  const mouth = _eM.addScaledVector(_eF, drink ? 0.16 : 0.14).addScaledVector(_eUp, drink ? 0.01 - gh * 0.6 : -0.05);   // 입 앞에서 쥘 자리 (머리 뼈는 턱 높이쯤)
  let w, k, hold = t > 1.0 && t < 3.9;
  if (t < 1.0) { w = ease(t / 1.0); k = 0; }
  else if (t < 1.8) { w = 1; k = ease((t - 1.0) / 0.8); }
  else if (t < 3.1) { w = 1; k = 1; }
  else if (t < 3.9) { w = 1; k = 1 - ease((t - 3.1) / 0.8); }
  else { w = 1 - ease((t - 3.9) / 0.9); k = 0; }
  _eG.lerpVectors(table, mouth, k);
  if (!drink && t > 1.8 && t < 3.1) _eG.addScaledVector(_eF, Math.max(0, Math.sin((t - 1.8) * 9.5)) * 0.025);   // 한 입씩 베어 문다
  if (R.sp) {                                                   // 탁자로 손을 뻗을 때는 상체를 조금 숙인다
    const lean = 0.32 * w * (1 - k);
    if (lean > 0.001) {
      _eQ.setFromAxisAngle(_eB.set(_eF.z, 0, -_eF.x), lean);
      R.sp.getWorldQuaternion(_eW); R.sp.parent.getWorldQuaternion(_ePW);
      R.sp.quaternion.copy(_ePW.invert().multiply(_eQ).multiply(_eW)); R.sp.updateMatrixWorld(true);
    }
  }
  // 손 모양: 음료는 컵 옆을 감싸 쥐고(손가락 앞, 엄지·검지 위, 손바닥은 컵 쪽 = 왼쪽), 빵·케이크는 손바닥을 위로 받쳐 든다
  const tilt = drink ? Math.min(1, k * 1.3) * (t > 1.8 && t < 3.1 ? 0.75 : 0.3) : 0;
  _eL.set(_eF.z, 0, -_eF.x);                                    // 사람의 왼쪽
  _eFd.copy(_eF); _eSd.copy(drink ? _eUp : _eB.copy(_eL).negate());
  if (tilt) { _eQ.setFromAxisAngle(_eL, -tilt); _eFd.applyQuaternion(_eQ); _eSd.applyQuaternion(_eQ); }   // 마실 때는 손도 컵과 함께 기운다
  // 손목 목표: 쥘 자리에서 손바닥 가운데(손목에서 손가락 쪽으로 7cm)와 컵 반지름만큼 물러난 곳
  _eW2.copy(_eG).addScaledVector(_eFd, -0.075);
  if (drink) _eW2.addScaledVector(_eL, -0.045); else _eW2.addScaledVector(_eUp, -0.02);
  ikArm(R, _eW2, w);
  handAim(R, _eFd, _eSd, w);
  if (hold) {                                                   // 손에 들려 따라온다
    R.h.getWorldPosition(_eE);
    _eE.addScaledVector(_eFd, 0.075);                           // 손바닥 가운데
    if (drink) _eE.addScaledVector(_eL, 0.045).addScaledVector(_eUp, -gh * Math.cos(tilt));
    else _eE.addScaledVector(_eUp, 0.012);
    cafe.group.worldToLocal(_eE); m.position.copy(_eE);
    m.rotation.set(0, m.userData.ry, 0); if (tilt) m.rotateOnWorldAxis(_eL, -tilt);
    if (!drink && !st.bit && t > 2.6) {                         // 먹은 만큼 작아진다 (절반까지)
      st.bit = true; m.userData.left = Math.max(0.5, (m.userData.left || 1) - 0.12); m.scale.setScalar(FOOD_SCALE * m.userData.left);
    }
  } else if (t <= 1.0 || t >= 3.9) { m.position.copy(m.userData.home); m.rotation.set(0, m.userData.ry, 0); st.bit = false; }
}
/* 손을 원하는 방향으로: fd = 손가락이 향할 쪽, sd = 새끼손가락에서 검지 쪽. 지금 손의 두 방향을 손가락 뼈 위치로 재서 맞춘다 */
function handAim(R, fd, sd, w) {
  if (w <= 0.001 || !R.mid || !R.idx || !R.pky) return;
  R.h.updateMatrixWorld(true);
  R.h.getWorldPosition(_eP); R.mid.getWorldPosition(_eE); R.idx.getWorldPosition(_eA); R.pky.getWorldPosition(_eB);
  const f = _eE.sub(_eP).normalize(), sv = _eA.sub(_eB);
  sv.addScaledVector(f, -sv.dot(f)).normalize();
  _eM4a.makeBasis(f, sv, _eC.crossVectors(f, sv));
  const f2 = _eT2.copy(fd).normalize(), s2 = _eS2.copy(sd); s2.addScaledVector(f2, -s2.dot(f2)).normalize();
  _eM4b.makeBasis(f2, s2, _eC.crossVectors(f2, s2));
  _eM4b.multiply(_eM4a.transpose());
  _eQ.setFromRotationMatrix(_eM4b); _eS.identity().slerp(_eQ, w);
  R.h.getWorldQuaternion(_eW); R.h.parent.getWorldQuaternion(_ePW);
  R.h.quaternion.copy(_ePW.invert().multiply(_eS).multiply(_eW));
  R.h.updateMatrixWorld(true);
}
function foodClearMine() { cafe.myFood = []; cafe.orders++; foodShow('me', 0, ''); }
function withIga(name) {                                       // 받침에 맞는 '이/가'
  const c = String(name).charCodeAt(String(name).length - 1);
  return name + (c >= 0xac00 && c <= 0xd7a3 && (c - 0xac00) % 28 ? '이' : '가');
}
function cafeMenuOpen(on) {
  const P = $('cafeMenu'); if (!P) return;
  if (on && !P.children.length) {
    const h = document.createElement('div'); h.className = 'cm-head'; h.innerHTML = '<b>카페 메뉴</b><span id="cmPts"></span>'; P.appendChild(h);
    const grid = document.createElement('div'); grid.className = 'cm-grid'; P.appendChild(grid);
    CAFE_MENU.forEach((m) => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'cm-item';
      const im = document.createElement('img'); im.src = FOOD_DIR + m.id + '.png'; im.alt = ''; im.width = 48; im.height = 48;
      const s = document.createElement('span'); s.textContent = m.name;
      const pr = document.createElement('em'); pr.textContent = m.price > 0 ? m.price + 'P' : '무료';
      b.dataset.price = m.price; b.append(im, s, pr); b.addEventListener('click', () => cafeOrder(m)); grid.appendChild(b);
    });
    const c = document.createElement('button'); c.type = 'button'; c.className = 'cm-item cm-clear'; c.innerHTML = '<i>✕</i><span>탁자 치우기</span>';
    c.addEventListener('click', () => { cafeMenuOpen(false); if (!cafe.myFood.length) return; foodClearMine(); chatLine({ sys: 1, msg: '탁자를 치웠어요.' }); cafeApi({ clear: 1, seat: cafe.seat }); });
    grid.appendChild(c);
  }
  if (on) cafeMenuPts();
  show('cafeMenu', !!on); $('btnOrder').setAttribute('aria-expanded', on ? 'true' : 'false');
}
function cafeMenuPts() {                                       // 메뉴 머리의 내 포인트, 모자라는 메뉴는 흐리게
  const e = $('cmPts'); if (e) e.textContent = '내 포인트 ' + pts.n.toLocaleString() + 'P';
  document.querySelectorAll('#cafeMenu .cm-item[data-price]').forEach((b) => b.classList.toggle('short', +b.dataset.price > pts.n));
}
function cafeApi(body) {
  return fetch(CFG.api + '?action=cafe_order', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify(body) })
    .then((r) => r.json().catch(() => ({ ok: false }))).catch(() => ({ ok: false, msg: '연결이 끊어졌어요. 잠시 뒤 다시 시도해 주세요.' }));
}
/* 메뉴를 포인트로 시킨다. 포인트는 서버가 빼고, 탁자에 놓을 목록(food)도 서버가 정해 돌려준다 */
function cafeOrder(m, again) {
  if (!cafe.inside || !cafe.seat || cafe.ordering) return;
  cafeMenuOpen(false);
  if (m.price > pts.n) { chatLine({ sys: 1, msg: '포인트가 모자라요. ' + m.name + '은(는) ' + m.price + 'P 예요. (내 포인트 ' + pts.n.toLocaleString() + 'P)' }); return; }
  const seat = cafe.seat, n = cafe.orders; cafe.ordering = true;
  cafeApi({ id: m.id, seat }).then((j) => {
    cafe.ordering = false;
    if (typeof j.points === 'number') ptsSet(j.points);
    if (!j.ok) {
      if (!again && /의자에 앉은 뒤/.test(j.msg || '') && cafe.seat === seat) { presenceSend(false); setTimeout(() => cafeOrder(m, true), 1300); return; }   // 앉은 자리가 서버에 아직 안 갔다
      chatLine({ sys: 1, msg: j.msg || '주문하지 못했어요.' }); return;
    }
    chatLine({ sys: 1, msg: m.name + ' 주문했어요' + (j.price > 0 ? ' (' + j.price + 'P)' : '') + '. 잠시만 기다려 주세요.' });
    setTimeout(() => {
      if (!cafe.inside || cafe.seat !== seat || cafe.orders !== n) return;   // 그사이 일어났거나 나갔다
      cafe.myFood = String(j.food || '').split(',').filter(Boolean);
      foodShow('me', seat, cafe.myFood.join(','));
      chatLine({ sys: 1, msg: m.name + ' 나왔어요. 맛있게 드세요!' });
      if (m.id === 'dogcookie') chatLine({ sys: 1, msg: withIga(game.name || '강아지') + ' 꼬리를 흔들어요.' });
    }, FOOD_WAIT);
  });
}

function cafeCollide(pos, radius, dogLike) {
  for (let i = 0; i < CAFE_COLS.length; i++) {
    const c = CAFE_COLS[i];
    if (c.own && dogLike) continue;
    const dx = pos.x - c.x, dz = pos.z - c.z, min = c.r + radius, d2 = dx * dx + dz * dz;
    if (d2 < min * min) { const d = Math.sqrt(d2) || 0.0001; pos.x = c.x + dx / d * min; pos.z = c.z + dz / d * min; }
  }
  let u = pos.x, v = pos.z - CAFE_Z;
  if (v < YARD.v0 && Math.abs(u) < YARD.gate + 0.15 && !dogLike) { u = clamp(u, -YARD.gate, YARD.gate); v = Math.max(v, YARD.door); }   // 카페 문 앞 통로 (보호자만)
  else { u = clamp(u, -YARD.u, YARD.u); v = clamp(v, YARD.v0, YARD.v1); }
  pos.x = u; pos.z = CAFE_Z + v;
}

/* 카페 건물이 차지한 자리인지 (건물과 앞마당, 길까지 이어지는 앞쪽). 산책 코스의 소품을 이 자리에서 치운다 */
function cafeReserved(x, z, pad) {
  const s = cafe.site; if (!s) return false;
  const dx = x - s.x, dz = z - s.z, c = Math.cos(s.ry), sn = Math.sin(s.ry), lx = dx * c - dz * sn, lz = dx * sn + dz * c;   // 건물 기준 (lz: 문 쪽이 +)
  return Math.abs(lx) < 5.3 + pad && lz > -3.5 - pad && lz < 6.1 + pad;
}
/* 상점 터와 문 앞: 건물 옆으로 폭 2.6m, 뒤로 1.9m, 앞으로 길가(4.6m)까지. 코스 소품(돌담, 야자수 따위)은 이 자리를 비켜 간다 */
function shopReserved(x, z, pad) {
  const s = shop.site; if (!s) return false;
  const dx = x - s.x, dz = z - s.z, fx = Math.sin(s.ry), fz = Math.cos(s.ry), lz = dx * fx + dz * fz, lx = dx * fz - dz * fx;   // 가게 기준 (lz: 문 쪽이 +)
  return Math.abs(lx) < 2.6 + pad && lz > -1.9 - pad && lz < 4.6 + pad;
}
/* 동물병원 터와 문 앞 (가게 기준: 옆 3.2m, 뒤 2.6m, 앞 5.6m) */
function vetReserved(x, z, pad) {
  const s = vet.site; if (!s) return false;
  const dx = x - s.x, dz = z - s.z, fx = Math.sin(s.ry), fz = Math.cos(s.ry), lz = dx * fx + dz * fz, lx = dx * fz - dz * fx;
  return Math.abs(lx) < 3.2 + pad && lz > -2.6 - pad && lz < 5.6 + pad;
}
function siteReserved(x, z, pad) { return cafeReserved(x, z, pad) || shopReserved(x, z, pad) || vetReserved(x, z, pad); }          // (함수 선언이어야 세상을 짓는 동안에도 쓸 수 있다)
/* 상점 터에 겹친 막는 자리와 볼거리를 치운다 (상점이 스스로 놓은 막는 자리는 그대로 둔다) */
function shopClear() {
  if (!shop.site && !vet.site) return;
  const own = shop.cols || [];
  if (shop.site) {
  for (let i = colliders.length - 1; i >= 0; i--) { const o = colliders[i]; if (own.indexOf(o) < 0 && shopReserved(o.x, o.z, o.r * 0.4)) colliders.splice(i, 1); }
  for (let i = interests.length - 1; i >= 0; i--) if (shopReserved(interests[i].x, interests[i].z, 0.3)) interests.splice(i, 1);
  }
  if (vet.site) {
    for (let i = colliders.length - 1; i >= 0; i--) { const o = colliders[i]; if (vet.cols.indexOf(o) < 0 && vetReserved(o.x, o.z, o.r * 0.4)) colliders.splice(i, 1); }
    for (let i = interests.length - 1; i >= 0; i--) if (vetReserved(interests[i].x, interests[i].z, 0.3)) interests.splice(i, 1);
  }
}
/* 카페 앞에 놓일 것(가로등, 벤치)을 건물 옆으로 비켜 놓는다 */
function cafeAside(o, pad) {
  if (!cafeReserved(o.x, o.z, pad)) return o;
  const s = cafe.site, c = Math.cos(s.ry), sn = Math.sin(s.ry), dx = o.x - s.x, dz = o.z - s.z, lx = dx * c - dz * sn, lz = dx * sn + dz * c, nx = (lx < 0 ? -1 : 1) * (5.7 + pad);
  o.x = s.x + c * nx + sn * lz; o.z = s.z - sn * nx + c * lz;
  return o;
}
/* 직접 만든 배경: 길 중간쯤의 길가에서 빈 자리를 찾는다 (둘레길은 출발 지점의 맞은편, 동서로 난 길은 가운데) */
function cafePlan(P, free, keep) {
  const a = P.pa, b = P.pb, W = P.w, D = P.d, sea = P.seaDir || 0, cands = [], off = P.path === 'trail' ? 9.7 : 8.95;
  const frame = (px, pz, tx, tz, sg) => {                      // 길 위의 점과 길의 방향, 어느 쪽 길가인지 -> 건물 가운데와 문이 길을 보는 방향
    const tl = Math.hypot(tx, tz) || 1, nx = -tz / tl * sg, nz = tx / tl * sg;
    return { x: px + nx * off, z: pz + nz * off, ry: Math.atan2(-nx, -nz) };
  };
  if (P.loop) {
    const k0 = Math.atan2(START.z / b, START.x / a) + Math.PI;
    [0, 0.2, -0.2, 0.42, -0.42, 0.66, -0.66, 0.95, -0.95, 1.3, -1.3].forEach((dk) => [-1, 1].forEach((sg) => {
      const p = P.loopPt(k0 + dk), p2 = P.loopPt(k0 + dk + 0.02); cands.push(frame(p[0], p[1], p2[0] - p[0], p2[1] - p[1], sg));
    }));
  } else if (P.curve || P.path === 'straight') {
    [0, 16, -16, 32, -32, 50, -50, 72, -72].forEach((x) => (sea ? [-sea] : [1, -1]).forEach((sg) => { if (Math.abs(x) < W / 2 - 12) cands.push(frame(x, P.pathZ(x), 1, P.pathS(x), sg)); }));
  } else {                                                    // 길이 없는 배경: 출발 지점의 맞은편
    [0, 0.5, -0.5, 1, -1].forEach((dk) => { const k = Math.atan2(START.z, START.x || 1) + Math.PI + dk, r = Math.min(W, D) * 0.3; cands.push({ x: Math.cos(k) * r, z: Math.sin(k) * r, ry: Math.atan2(-Math.cos(k), -Math.sin(k)) }); });
  }
  const PTS = [[0, 0], [-4.7, -3], [4.7, -3], [-4.7, 3], [4.7, 3], [0, -3], [-4.8, 5.3], [4.8, 5.3], [0, 5.3], [-2.5, 0], [2.5, 0], [-2.5, 4], [2.5, 4]];
  const ok = (c, pad) => {
    const fx = Math.sin(c.ry), fz = Math.cos(c.ry), sx = Math.cos(c.ry), sz = -Math.sin(c.ry);
    if (Math.hypot(c.x - START.x, c.z - START.z) < 14) return false;
    return PTS.every((q) => { const x = c.x + sx * q[0] + fx * q[1], z = c.z + sz * q[0] + fz * q[1]; return Math.abs(x) < W / 2 - 1.5 && Math.abs(z) < D / 2 - 1.5 && (pad < 0 || free(x, z, pad)); });
  };
  const c = cands.find((q) => ok(q, 0.6)) || cands.find((q) => ok(q, 0)) || cands.find((q) => ok(q, -1)) || null;
  if (!c) return;
  cafe.site = c;
  const cx = c.x + Math.sin(c.ry) * 1.2, cz = c.z + Math.cos(c.ry) * 1.2;      // 건물과 앞마당을 아우르는 가운데
  keep.push({ x: cx, z: cz, r: 7.4 });
  for (let t = 4.5; t <= 10.5; t += 2.0) {                                     // 문 앞에서 길까지 트인 길목
    const ox = c.x + Math.sin(c.ry) * t, oz = c.z + Math.cos(c.ry) * t;
    openZones.push({ x: ox, z: oz, r: 3.2 });
    keep.push({ x: ox, z: oz, r: 2.6 });
  }
  openZones.push({ x: cx, z: cz, r: 6.4 });
  warpZone({ x: cx, z: cz, r: 7.3, e0: 0, e1: 5 });
}

/* ------------------------------------------------------------------ */
/* 애견상점: 길가의 작은 가게. 문 앞 초록 표시에 서서 [들어가기] 를 누르면 상점 화면이 열린다 (카페와 같은 방식) */
/* ------------------------------------------------------------------ */
/* 만든 배경: 길가에서 가게가 들어갈 자리를 고른다 (카페와 겹치지 않게). 가게가 작아 자리를 적게 쓰고 길과 가깝게 선다 */
function shopPlan(P, free, keep) {
  if (!shop.on) return;
  const a = P.pa, b = P.pb, W = P.w, D = P.d, sea = P.seaDir || 0, cands = [], off = 6.8;
  const frame = (px, pz, tx, tz, sg) => {
    const tl = Math.hypot(tx, tz) || 1, nx = -tz / tl * sg, nz = tx / tl * sg;
    return { x: px + nx * off, z: pz + nz * off, ry: Math.atan2(-nx, -nz) };
  };
  if (P.loop) {
    const k0 = Math.atan2(START.z / b, START.x / a) + Math.PI;
    [1.9, 2.4, 1.4, 2.9, 0.95, 3.4, 0.5, 4.0].forEach((dk) => [-1, 1].forEach((sg) => {
      const p = P.loopPt(k0 + dk), p2 = P.loopPt(k0 + dk + 0.02); cands.push(frame(p[0], p[1], p2[0] - p[0], p2[1] - p[1], sg));
    }));
  } else if (P.curve || P.path === 'straight') {
    [-40, 40, -58, 58, -24, 24, -76, 76, -92, 92].forEach((x) => (sea ? [-sea] : [1, -1]).forEach((sg) => { if (Math.abs(x) < W / 2 - 12) cands.push(frame(x, P.pathZ(x), 1, P.pathS(x), sg)); }));
  } else {
    [1.2, 2.2, 0.4, 3.2].forEach((dk) => { const k = Math.atan2(START.z, START.x || 1) + Math.PI + dk, r = Math.min(W, D) * 0.3; cands.push({ x: Math.cos(k) * r, z: Math.sin(k) * r, ry: Math.atan2(-Math.cos(k), -Math.sin(k)) }); });
  }
  const PTS = [[0, 0], [-2.1, -1.5], [2.1, -1.5], [-2.1, 1.6], [2.1, 1.6], [0, -1.5], [0, 3.2], [-1.5, 3.2], [1.5, 3.2], [-1.2, 0], [1.2, 0]];
  const ok = (c, pad) => {
    const fx = Math.sin(c.ry), fz = Math.cos(c.ry), sx = Math.cos(c.ry), sz = -Math.sin(c.ry);
    if (Math.hypot(c.x - START.x, c.z - START.z) < 11) return false;
    if (cafe.site && Math.hypot(c.x - cafe.site.x, c.z - cafe.site.z) < 24) return false;
    return PTS.every((q) => { const x = c.x + sx * q[0] + fx * q[1], z = c.z + sz * q[0] + fz * q[1]; return Math.abs(x) < W / 2 - 1.5 && Math.abs(z) < D / 2 - 1.5 && (pad < 0 || free(x, z, pad)); });
  };
  const c = cands.find((q) => ok(q, 0.6)) || cands.find((q) => ok(q, 0)) || cands.find((q) => ok(q, -1));
  if (!c) return;
  shop.site = c;
  const cx = c.x + Math.sin(c.ry) * 1.4, cz = c.z + Math.cos(c.ry) * 1.4;
  keep.push({ x: cx, z: cz, r: 4.6 });
  warpZone({ x: cx, z: cz, r: 4.2, e0: 0, e1: 3.6 });
  for (let t = 2.8; t <= 7.2; t += 1.8) {                                     // 문 앞에서 길까지 트인 길목 (울타리·화단을 놓지 않는다)
    const ox = c.x + Math.sin(c.ry) * t, oz = c.z + Math.cos(c.ry) * t;
    openZones.push({ x: ox, z: oz, r: 2.6 });
    keep.push({ x: ox, z: oz, r: 2.1 });
  }
  openZones.push({ x: cx, z: cz, r: 4.4 });
}
/* 동물병원 자리: 상점과 같은 방식으로 길가에서 고르되, 건물이 조금 더 크고 상점·카페와 떨어진 곳 */
function vetPlan(P, free, keep) {
  if (!vet.on) return;
  const a = P.pa, b = P.pb, W = P.w, D = P.d, sea = P.seaDir || 0, cands = [], off = 8.2;
  const frame = (px, pz, tx, tz, sg) => {
    const tl = Math.hypot(tx, tz) || 1, nx = -tz / tl * sg, nz = tx / tl * sg;
    return { x: px + nx * off, z: pz + nz * off, ry: Math.atan2(-nx, -nz) };
  };
  if (P.loop) {
    const k0 = Math.atan2(START.z / b, START.x / a) + Math.PI;
    [3.6, 4.4, 3.1, 5.0, 2.6, 5.5, 2.1, 1.6].forEach((dk) => [-1, 1].forEach((sg) => {
      const p = P.loopPt(k0 + dk), p2 = P.loopPt(k0 + dk + 0.02); cands.push(frame(p[0], p[1], p2[0] - p[0], p2[1] - p[1], sg));
    }));
  } else if (P.curve || P.path === 'straight') {
    [66, -66, 84, -84, 50, -50, 100, -100, 30, -30, 118, -118].forEach((x) => (sea ? [-sea] : [1, -1]).forEach((sg) => { if (Math.abs(x) < W / 2 - 12) cands.push(frame(x, P.pathZ(x), 1, P.pathS(x), sg)); }));
  } else {
    [2.9, 3.9, 4.8, 0.8].forEach((dk) => { const k = Math.atan2(START.z, START.x || 1) + Math.PI + dk, r = Math.min(W, D) * 0.3; cands.push({ x: Math.cos(k) * r, z: Math.sin(k) * r, ry: Math.atan2(-Math.cos(k), -Math.sin(k)) }); });
  }
  const PTS = [[0, 0], [-2.6, -2.1], [2.6, -2.1], [-2.6, 2.1], [2.6, 2.1], [0, -2.1], [0, 4.2], [-1.6, 4.2], [1.6, 4.2], [-1.6, 0], [1.6, 0]];
  const ok = (c, pad) => {
    const fx = Math.sin(c.ry), fz = Math.cos(c.ry), sx = Math.cos(c.ry), sz = -Math.sin(c.ry);
    if (Math.hypot(c.x - START.x, c.z - START.z) < 11) return false;
    if (cafe.site && Math.hypot(c.x - cafe.site.x, c.z - cafe.site.z) < 24) return false;
    if (shop.site && Math.hypot(c.x - shop.site.x, c.z - shop.site.z) < 24) return false;
    return PTS.every((q) => { const x = c.x + sx * q[0] + fx * q[1], z = c.z + sz * q[0] + fz * q[1]; return Math.abs(x) < W / 2 - 1.5 && Math.abs(z) < D / 2 - 1.5 && (pad < 0 || free(x, z, pad)); });
  };
  const c = cands.find((q) => ok(q, 0.6)) || cands.find((q) => ok(q, 0)) || cands.find((q) => ok(q, -1));
  if (!c) return;
  vet.site = c;
  const cx = c.x + Math.sin(c.ry) * 1.6, cz = c.z + Math.cos(c.ry) * 1.6;
  keep.push({ x: cx, z: cz, r: 5.6 });
  warpZone({ x: cx, z: cz, r: 5.0, e0: 0, e1: 3.6 });
  for (let t = 3.4; t <= 8.6; t += 1.7) {                                     // 문 앞에서 길까지 트인 길목 (울타리·화단을 놓지 않는다)
    const ox = c.x + Math.sin(c.ry) * t, oz = c.z + Math.cos(c.ry) * t;
    openZones.push({ x: ox, z: oz, r: 2.6 });
    keep.push({ x: ox, z: oz, r: 2.1 });
  }
  openZones.push({ x: cx, z: cz, r: 5.4 });
}
/* 가게 간판: 가게 이름을 굵고 크게 (멀리서도 읽히게). 이름이 길면 글자를 줄여 맞춘다 */
function shopSignTex(name) {
  const c = document.createElement('canvas'); c.width = 960; c.height = 176;
  const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace; tex.anisotropy = MAX_ANISO;
  const draw = () => {
    const g = c.getContext('2d'), nm = String(name || '애견상점').slice(0, 14), INK = '#1b4a2a';
    g.clearRect(0, 0, 960, 176);
    g.fillStyle = '#fff8e6'; g.fillRect(0, 0, 960, 176);
    g.fillStyle = INK; g.fillRect(0, 0, 960, 14); g.fillRect(0, 162, 960, 14);           // 위아래 짙은 초록 띠
    let fs = 110; g.font = '800 ' + fs + 'px Pretendard, Outfit, -apple-system, sans-serif';
    while (fs > 48 && g.measureText(nm).width > 700) { fs -= 6; g.font = '800 ' + fs + 'px Pretendard, Outfit, -apple-system, sans-serif'; }
    g.textAlign = 'center'; g.textBaseline = 'middle';
    const w = g.measureText(nm).width, cx = 480 + 58;
    g.fillStyle = INK; g.fillText(nm, cx, 92);
    const px = cx - w / 2 - 78, py = 94;                                                 // 글자 앞의 발바닥 무늬
    g.beginPath(); g.ellipse(px, py + 14, 30, 25, 0, 0, TAU); g.fill();
    [[-36, -20], [-13, -40], [13, -40], [36, -20]].forEach((d) => { g.beginPath(); g.ellipse(px + d[0], py + d[1], 11.5, 14.5, 0, 0, TAU); g.fill(); });
    tex.needsUpdate = true;
  };
  draw(); if (document.fonts && document.fonts.ready) document.fonts.ready.then(draw);
  return tex;
}
/* 줄무늬 차양 (빨강·크림) */
function shopAwningTex() {
  const c = document.createElement('canvas'); c.width = 512; c.height = 64;
  const g = c.getContext('2d');
  for (let i = 0; i < 10; i++) { g.fillStyle = i % 2 ? '#fff6e6' : '#d2452f'; g.fillRect(i * 51.2, 0, 52, 64); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = MAX_ANISO;
  return t;
}
/* 가게 짓기: 벽·지붕·문·창·화분을 코드로 만들어 한 덩어리로 놓는다 (모델 파일을 읽지 않으므로 바로 나타난다).
   모든 조각의 원점이 가게와 같도록 꼭짓점에 자리를 구워 넣는다 (셰이더가 가게를 통째로 옮기게) */
function shopParts() {
  if (_shopGeo) return;
  const W = SHOP_W, D = SHOP_D, H = 2.8, hd = D / 2;
  const flat = (g) => { const n = g.index ? g.toNonIndexed() : g; n.computeVertexNormals(); return n; };   // 이미 낱낱인 모양은 그대로 쓴다 (콘솔 경고가 나지 않게)
  const box = (w, h, d, x, y, z) => flat(new THREE.BoxGeometry(w, h, d).translate(x, y, z));
  const wall = [box(W, H + 0.45, D, 0, (H - 0.45) / 2, 0)];                                              // 땅속 45cm 까지 묻어 언덕에서도 뜨지 않는다
  const stone = [box(W + 0.12, 0.44, D + 0.12, 0, 0.0, 0)];                                               // 아랫단
  const roofG = flat(new THREE.ConeGeometry(1, 1, 4, 1).rotateY(Math.PI / 4));
  roofG.scale((W + 0.72) / 1.4142, 0.82, (D + 0.72) / 1.4142); roofG.translate(0, H + 0.41, 0);
  const roof = [roofG];
  const trim = [box(1.16, 1.98, 0.06, 0, 1.2, hd + 0.03), box(2.6, 0.5, 0.04, 0, 2.5, hd + 0.02)];       // 문틀, 간판 테두리
  const door = [box(0.94, 1.82, 0.08, 0, 1.07, hd + 0.075)];
  const glass = [box(0.46, 0.46, 0.03, 0, 1.52, hd + 0.125)];
  const wood = [box(0.06, 0.3, 0.05, 0.34, 1.02, hd + 0.14)];                                             // 손잡이
  const pot = [], bush = [];
  [-1, 1].forEach((sg) => {
    const x = sg * 1.14;
    trim.push(box(0.94, 0.94, 0.06, x, 1.5, hd + 0.03));                                                  // 창틀
    glass.push(box(0.78, 0.78, 0.04, x, 1.5, hd + 0.06));
    trim.push(box(0.05, 0.78, 0.05, x, 1.5, hd + 0.095), box(0.78, 0.05, 0.05, x, 1.5, hd + 0.095));      // 창살
    wood.push(box(1.0, 0.1, 0.22, x, 0.98, hd + 0.11));                                                    // 창 아래 화분 받침
    pot.push(flat(new THREE.CylinderGeometry(0.25, 0.18, 0.4, 8).translate(x, 0.2, hd + 0.5)));            // 화분
    bush.push(flat(new THREE.IcosahedronGeometry(0.31, 0).translate(x, 0.6, hd + 0.5)));                   // 덤불
    bush.push(flat(new THREE.IcosahedronGeometry(0.19, 0).translate(x + sg * 0.17, 0.5, hd + 0.62)));
  });
  const mg = (l) => mergeGeometries(l);
  _shopGeo = mergeGeometries([mg(wall), mg(roof), mg(trim), mg(door), mg(glass), mg(stone), mg(pot), mg(bush), mg(wood)], true);
  _shopMats = [mat(0xf3e3c3), mat(0xb9503a), mat(0xfffaf0), mat(0x2f7d3a), mat(0x9bd3e8, { emissive: 0x2a4a58, roughness: 0.4 }), mat(0x9a948a), mat(0xc76b3c), mat(0x4aa05a), mat(0x8a5a36)];
}
function shopBuild() {
  const c = shop.site;
  if (!c) return;
  const ry = warpYaw(c.ry, c.x, c.z), fx = Math.sin(c.ry), fz = Math.cos(c.ry), sx = Math.cos(c.ry), sz = -Math.sin(c.ry), hd = SHOP_D / 2;
  const at = (lx, lz) => ({ x: c.x + sx * lx + fx * lz, z: c.z + sz * lx + fz * lz });     // 가게 기준 좌표 -> 세상 좌표
  const door = at(0, hd + 2.0);                                                          // 문 앞 표시 자리 (여기에 서면 들어갈 수 있다)
  c.doorX = door.x; c.doorZ = door.z;
  const g = new THREE.Group();
  g.position.set(c.x, 0, c.z); g.rotation.y = ry; scene.add(g);
  shop.group = g;
  shopParts();
  const body = new THREE.Mesh(_shopGeo, _shopMats);
  body.castShadow = true; body.receiveShadow = true; body.frustumCulled = false; g.add(body);
  // 줄무늬 차양: 문과 창 위로 비스듬히 내민다
  const aw = new THREE.BufferGeometry(), x0 = -1.95, x1 = 1.95, yb = 2.2, zb = hd + 0.02, yf = 1.86, zf = hd + 0.8, nl = Math.hypot(yb - yf, zf - zb), ny = (zf - zb) / nl, nz = (yb - yf) / nl;
  aw.setAttribute('position', new THREE.Float32BufferAttribute([x0, yb, zb, x1, yb, zb, x1, yf, zf, x0, yf, zf], 3));
  aw.setAttribute('normal', new THREE.Float32BufferAttribute([0, ny, nz, 0, ny, nz, 0, ny, nz, 0, ny, nz], 3));
  aw.setAttribute('uv', new THREE.Float32BufferAttribute([0, 1, 1, 1, 1, 0, 0, 0], 2));
  aw.setIndex([0, 3, 2, 0, 2, 1]);
  const awn = new THREE.Mesh(aw, new THREE.MeshStandardMaterial({ map: shopAwningTex(), roughness: 1, side: THREE.DoubleSide }));
  awn.castShadow = true; awn.frustumCulled = false; g.add(awn);
  // 간판: 가게 이름
  const signTex = shopSignTex(SHOP.name || '애견상점');
  const sign = new THREE.Mesh(new THREE.PlaneGeometry(2.5, 0.458).translate(0, 2.5, hd + 0.045), new THREE.MeshBasicMaterial({ map: signTex, toneMapped: false }));
  sign.frustumCulled = false; g.add(sign);
  // Tripo 가게 모델(작은 빨간 가게, 폭 3.2m)이 오면 코드로 만든 가게를 감추고 바꿔 끼운다. 모델의 영어 간판은 가게 이름 큰 간판(3.8m)으로 덮는다
  glbScene('assets/models/shop/store.glb').then((m) => {
    if (!m || shop.group !== g) return;
    body.visible = false; awn.visible = false; sign.visible = false;
    g.add(m);
    const big = new THREE.Mesh(new THREE.PlaneGeometry(3.8, 0.7).translate(0, 2.24, 0.84), new THREE.MeshBasicMaterial({ map: signTex, toneMapped: false }));
    big.frustumCulled = false; g.add(big);
    if (TOON) toonSweep();
  });
  // 막는 자리 (건물과 화분)
  shop.cols = [];
  const block = (p, r) => { const o = { x: p.x, z: p.z, r }; colliders.push(o); shop.cols.push(o); };
  [-1.15, 0, 1.15].forEach((lx) => block(at(lx, 0), 1.0));
  [-0.75, 0.75].forEach((lx) => block(at(lx, hd + 0.35), 0.4));                                  // 앞 계단·화분
  // 문 앞 표시: 카페처럼 초록 원과 빛기둥, 위에서 까딱이는 화살표와 글자
  shop.markIn = cafeMark(c.doorX, c.doorZ, '상점 들어가기', -1.25);
}
/* 문 앞 [들어가기]: 카페처럼 화면이 잠깐 어두워졌다가 상점 화면이 열린다 */
function shopEnter() {
  if (!shop.on || shop.open || shop.enter || cafe.inside || !game.running) return;
  shop.enter = true; actMenu(false);
  const lab = document.querySelector('#fade span'), old = lab ? lab.textContent : '';
  if (lab) lab.textContent = SHOP.name || '애견상점';
  fade(true).then(() => {
    shop.enter = false;
    if (game.running) shopOpen(0, 'point');
    if (lab) lab.textContent = old;
    fade(false);
  });
}
/* ------------------------------------------------------------------ */
/* AI 동물병원: 길가의 병원 건물. 문 앞 초록 표시에서 들어가면 왼쪽에 의사 선생님(3D), 오른쪽에 AI 상담 창이 열린다 */
/* ------------------------------------------------------------------ */
function vetBuild() {
  const c = vet.site;
  if (!c) return;
  const ry = warpYaw(c.ry, c.x, c.z), fx = Math.sin(c.ry), fz = Math.cos(c.ry), sx = Math.cos(c.ry), sz = -Math.sin(c.ry);
  const at = (lx, lz) => ({ x: c.x + sx * lx + fx * lz, z: c.z + sz * lx + fz * lz });
  const door = at(0, 4.3);                                                               // 문 앞 표시 자리
  c.doorX = door.x; c.doorZ = door.z;
  const g = new THREE.Group(); g.position.set(c.x, 0, c.z); g.rotation.y = ry; scene.add(g);
  vet.group = g;
  vet.cols = [];
  [[-1.55, -0.9], [0, -0.9], [1.55, -0.9], [-1.55, 0.9], [0, 0.9], [1.55, 0.9]].forEach((q) => { const p = at(q[0], q[1]), o = { x: p.x, z: p.z, r: 1.15 }; colliders.push(o); vet.cols.push(o); });
  // 큰 간판: 병원 이름 (상점·카페 간판과 같은 모양). 건물 입구 위 처마에 건다
  const sign = new THREE.Mesh(new THREE.PlaneGeometry(4.6, 0.84).translate(0, 1.78, 1.62), new THREE.MeshBasicMaterial({ map: shopSignTex(VET.name || '동물병원'), toneMapped: false }));
  sign.frustumCulled = false; g.add(sign);
  glbScene(VET.model).then((m) => { if (m && vet.group === g) { g.add(m); if (TOON) toonSweep(); } });
  vet.markIn = cafeMark(c.doorX, c.doorZ, '병원 들어가기', -1.65);
}
function vetEnter() {
  if (!vet.on || vet.open || vet.enter || cafe.inside || !game.running) return;
  vet.enter = true; actMenu(false);
  const lab = document.querySelector('#fade span'), old = lab ? lab.textContent : '';
  if (lab) lab.textContent = VET.name || '동물병원';
  fade(true).then(() => {
    vet.enter = false;
    if (game.running) vetOpen();
    if (lab) lab.textContent = old;
    fade(false);
  });
}
function vetOpen() {
  if (!VET) return;
  vet.open = true; soundQuiet('vet', true);
  if (game.auto) { game.auto = false; $('btnAuto').classList.remove('on'); $('btnAutoPad').classList.remove('on'); $('btnAuto').textContent = '자동 걷기'; }
  if (!vet.sid) vet.sid = Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-6);
  show('vetLayer', true);
  vetPts(); ttsPaint(); ttsUnlock();
  const log = $('vetLog');
  if (log && !log.children.length) vetSay('doc', '안녕하세요, ' + (VET.name || '동물병원') + ' 수의사예요. ' + (game.name ? game.name + '는 ' : '강아지는 ') + '오늘 어떤가요? 걱정되는 점을 편하게 물어봐 주세요.', true);
  docStart();
}
function vetClose() {
  vet.open = false; show('vetLayer', false); docStop(); ttsStop(); soundQuiet('vet', false);
  const s = vet.site;                                         // 어디서 들어왔든 나오면 병원 문 앞
  if (s && Math.hypot(owner.pos.x - s.doorX, owner.pos.z - s.doorZ) > 4) {
    const fx = Math.sin(s.ry), fz = Math.cos(s.ry);
    if (owner.sitting) standUp();
    owner.pos.set(s.doorX + fx * 1.2, 0, s.doorZ + fz * 1.2); owner.heading = s.ry; owner.speed = 0;
    dog.pos.set(owner.pos.x + fz * 1.1, 0, owner.pos.z - fx * 1.1); dog.heading = s.ry; dog.tension = 0;
    if (ball.active) { ball.active = false; ball.held = false; ball.mesh.visible = false; }
    cam.yaw = s.ry; updateCamera(0, true);
  }
}
function vetPts() {
  const el = $('vetPts'); if (!el) return;
  el.textContent = VET.login ? '내 포인트 ' + (VET.points | 0).toLocaleString() + 'P' : '';
  const n = $('vetNote');
  if (n) n.textContent = !VET.login ? '화면을 새로 고치면 상담할 수 있어요.' : (VET.cost > 0 ? '질문 하나에 ' + VET.cost + 'P 를 써요. 답을 받지 못하면 돌려드려요.' : '상담은 무료예요.') + ' 응급 상황이면 바로 가까운 동물병원에 가세요.';
}
/* ---------- 상담 읽어 주기 ----------
   관리자 > AI 동물병원 의 설정을 따른다. 서버 음성(Google Cloud TTS · 네이버 CLOVA Voice)을 켜 두면 사람에 가까운 목소리로 읽고,
   아니면(또는 서버 음성이 안 될 때) 이 기기에 들어 있는 한국어 음성으로 읽는다.
   [음성] 을 켜 두면 새 답이 올 때마다 읽고, 말풍선의 [듣기] 로 하나씩, [전체 듣기] 로 지금까지의 상담을 처음부터 읽는다.
   자연스럽게 들리도록 문장을 잘게 끊지 않고 몇 문장씩 묶어 읽고, 다음 묶음은 미리 받아 둔다 */
const TTS = (VET && VET.tts) || { on: false };
const TTS_SILENT = 'data:audio/mpeg;base64,SUQzBAAAAAAAI1RTU0UAAAAPAAADTGF2ZjYwLjE2LjEwMAAAAAAAAAAAAAAA//NwwAAAAAAAAAAAAEluZm8AAAAPAAAABgAAAykAWlpaWlpaWlpaWlpaWlpaWnt7e3t7e3t7e3t7e3t7e3t7nJycnJycnJycnJycnJycnL29vb29vb29vb29vb29vb293t7e3t7e3t7e3t7e3t7e3t7/////////////////////AAAAAExhdmM2MC4zMQAAAAAAAAAAAAAAACQEUQAAAAAAAAMpso/G6AAAAAAAAAAAAAAAAAD/80DEAAAAA0gAAAAATEFNRTMuMTAwVVVVVVVVVVVVVUxBTUUzLjEwMFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVf/zQsRbAAADSAAAAABVVVVVVVVVVVVVVVVVVVVVVVVVVUxBTUUzLjEwMFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVf/zQMSkAAADSAAAAABVVVVVVVVVVVVVVVVVVVVVVVVVTEFNRTMuMTAwVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV//NCxKMAAANIAAAAAFVVVVVVVVVVVVVVVVVVVVVVVVVVTEFNRTMuMTAwVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVV//NAxKQAAANIAAAAAFVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVX/80LEowAAA0gAAAAAVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVVU=';
const tts = {
  web: typeof window !== 'undefined' && 'speechSynthesis' in window && typeof SpeechSynthesisUtterance !== 'undefined',
  server: !!TTS.server, on: true, voice: null, el: null, q: [], all: false, audio: null, url: null, gen: 0, ok: false,
};
tts.ok = !!TTS.on && (tts.server || tts.web);
try { const v = localStorage.getItem('dw_vet_voice'); tts.on = v === null ? TTS.auto !== false : v !== '0'; } catch (e) { tts.on = TTS.auto !== false; }
function ttsVoice() {
  if (!tts.web) return null;
  const vs = speechSynthesis.getVoices().filter((v) => /^ko/i.test(v.lang));
  if (!vs.length) return null;
  const want = String(TTS.voice || '').trim().toLowerCase();
  if (want) { const v = vs.find((x) => x.name.toLowerCase().indexOf(want) >= 0); if (v) return v; }   // 관리자가 고른 목소리
  const pref = [/google/i, /yuna|sunhi|heami|injoon|hyunsu|seoyeon/i, /natural|online/i];            // 더 자연스러운 목소리부터
  for (const re of pref) { const v = vs.find((x) => re.test(x.name)); if (v) return v; }
  return vs.find((v) => v.localService) || vs[0];
}
if (tts.web) { tts.voice = ttsVoice(); if (speechSynthesis.addEventListener) speechSynthesis.addEventListener('voiceschanged', () => { tts.voice = ttsVoice(); }); }
/* 읽기 좋게: 마크다운 기호·이모지·주소를 빼고, 문장을 max 글자 안쪽으로 묶는다 */
function ttsChunks(text, max) {
  const t = String(text || '')
    .replace(/https?:\/\/\S+/g, '').replace(/[*_`~]+/g, '').replace(/[#>|]+/g, ' ').replace(/^\s*[-•·]\s*/gm, '')
    .replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{FE0F}]/gu, '').replace(/\(\s*\)/g, '').replace(/[ \t]+/g, ' ').trim();
  const sents = [];
  t.split(/(?<=[.!?。…])\s+|\n+/).forEach((s) => {
    s = s.trim(); if (!s) return;
    while (s.length > max) { let k = s.lastIndexOf(',', max); if (k < max * 0.4) k = s.lastIndexOf(' ', max); if (k < max * 0.4) k = max; sents.push(s.slice(0, k + 1).trim()); s = s.slice(k + 1).trim(); }
    if (s) sents.push(/[.!?…]$/.test(s) ? s : s + '.');           // 줄 끝에 마침표가 없으면 붙여 쉬어 읽게
  });
  const out = []; let cur = '';
  sents.forEach((s) => { if (cur && cur.length + s.length + 1 > max) { out.push(cur); cur = s; } else cur = cur ? cur + ' ' + s : s; });
  if (cur) out.push(cur);
  return out;
}
function ttsUnlock() {                                           // 휴대폰(특히 아이폰)은 손가락으로 누른 순간에 한 번 소리를 내 두어야 뒤에 오는 음성을 틀 수 있다
  if (!tts.server) return;
  if (!tts.audio) tts.audio = new Audio();
  if (tts.audio.src) return;
  try { tts.audio.src = TTS_SILENT; const p = tts.audio.play(); if (p && p.catch) p.catch(() => { }); } catch (e) { }
}
function ttsStop() {
  tts.gen++; tts.q = []; tts.all = false;
  if (tts.web) { try { speechSynthesis.cancel(); } catch (e) { } }
  if (tts.audio) { try { tts.audio.pause(); } catch (e) { } }
  ttsMark(null); vet.talkUntil = 0;
}
function ttsMark(el) {                                           // 읽고 있는 말풍선의 [듣기] 를 [멈춤] 으로
  if (tts.el && tts.el !== el) { const b = tts.el.querySelector('.vsay'); if (b) { b.textContent = '듣기'; b.classList.remove('on'); } }
  tts.el = el;
  if (el) { const b = el.querySelector('.vsay'); if (b) { b.textContent = '멈춤'; b.classList.add('on'); } }
  const all = $('vetAll'); if (all) { all.textContent = tts.all ? '멈춤' : '전체 듣기'; all.classList.toggle('on', tts.all); }
}
/* items: [{el, text, lead}] 차례로 읽는다 */
function ttsPlay(items, all) {
  if (!tts.ok) return;
  ttsStop(); tts.all = !!all;
  const max = tts.server ? 280 : 150;
  items.forEach((it) => { if (it.lead) tts.q.push({ el: it.el, s: it.lead, lead: 1 }); ttsChunks(it.text, max).forEach((s) => tts.q.push({ el: it.el, s })); });
  ttsNext();
}
function ttsFetch(it) {                                          // 서버 음성 받기 (한 번만)
  if (!it.p) {
    it.p = fetch(CFG.api + '?action=vet_tts', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ text: it.s }) })
      .then((r) => {                                           // 한 번 막히면(키·요금·하루 한도) 이번에는 이 기기 음성으로
        if (r.ok && /audio/.test(r.headers.get('content-type') || '')) return r.blob();
        return r.json().catch(() => ({})).then((j) => { if (r.status !== 403) tts.server = false; if (j && j.why) console.warn('[vet_tts]', j.why); throw new Error(j && j.msg || 'tts'); });
      });
    it.p.catch((e) => { if (e instanceof TypeError) tts.server = false; });   // 연결이 끊겨도 이 기기 음성으로
  }
  return it.p;
}
function ttsNext() {
  const it = tts.q.shift(), gen = tts.gen;
  if (!it) { tts.all = false; ttsMark(null); vet.talkUntil = 0; return; }
  const done = () => { if (gen !== tts.gen) return; vet.talkUntil = performance.now() + 150; ttsNext(); };
  const start = () => { ttsMark(it.el); vet.talkUntil = Infinity; };
  if (tts.server && !it.web) {
    if (tts.q[0]) ttsFetch(tts.q[0]);                           // 다음 묶음을 미리 받아 두면 사이가 끊기지 않는다
    ttsFetch(it).then((blob) => {
      if (gen !== tts.gen) return;
      if (!tts.audio) tts.audio = new Audio();
      if (tts.url) URL.revokeObjectURL(tts.url);
      tts.url = URL.createObjectURL(blob);
      const a = tts.audio; a.onended = done; a.onerror = () => { it.web = 1; tts.q.unshift(it); done(); };
      a.src = tts.url; start();
      const p = a.play(); if (p && p.catch) p.catch(() => { it.web = 1; tts.q.unshift(it); done(); });
    }).catch(() => { if (gen !== tts.gen) return; it.web = 1; tts.q.unshift(it); ttsNext(); });   // 서버 음성이 안 되면 이 기기 음성으로
    return;
  }
  if (!tts.web) { done(); return; }
  const u = new SpeechSynthesisUtterance(it.s);
  u.lang = 'ko-KR'; if (tts.voice) u.voice = tts.voice;
  u.rate = (TTS.rate || 100) / 100 * (it.lead ? 1.05 : 1); u.pitch = Math.max(0.5, Math.min(1.5, 1 + (TTS.pitch || 0) * 0.08)); u.volume = 1;
  u.onstart = start; u.onend = u.onerror = done;
  speechSynthesis.speak(u);
}
function ttsSayEl(el) {                                          // 말풍선 하나 읽기 / 읽는 중이면 멈춤
  ttsUnlock();
  if (tts.el === el && !tts.all) { ttsStop(); return; }
  ttsPlay([{ el, text: el.dataset.say }]);
}
function ttsAll() {                                              // 지금까지의 상담을 처음부터
  ttsUnlock();
  if (tts.all) { ttsStop(); return; }
  const items = [];
  document.querySelectorAll('#vetLog .vmsg').forEach((el) => {
    if (el.classList.contains('doc')) items.push({ el, text: el.dataset.say, lead: '선생님.' });
    else if (el.classList.contains('me')) items.push({ el, text: el.dataset.say, lead: '보호자 질문.' });
  });
  if (!items.length) return;
  ttsPlay(items, true);
}
function ttsToggle() {
  tts.on = !tts.on; ttsUnlock();
  try { localStorage.setItem('dw_vet_voice', tts.on ? '1' : '0'); } catch (e) { }
  if (!tts.on) ttsStop();
  ttsPaint();
}
function ttsPaint() {
  const b = $('vetVoice'); if (!b) return;
  if (!tts.ok) { b.hidden = true; const a = $('vetAll'); if (a) a.hidden = true; return; }
  b.textContent = tts.on ? '음성 켜짐' : '음성 꺼짐'; b.classList.toggle('on', tts.on); b.setAttribute('aria-pressed', tts.on ? 'true' : 'false');
}
/* 말풍선 한 줄. who: 'doc' | 'me' | 'sys'. typing 이면 글자가 차례로 나오고, 그동안 의사 선생님이 손짓하며 말한다 */
function vetSay(who, text, typing) {
  const log = $('vetLog'); if (!log) return null;
  const el = document.createElement('div'); el.className = 'vmsg ' + who;
  const b = document.createElement('div'); b.className = 'vb'; el.appendChild(b);
  if ((who === 'doc' || who === 'me') && tts.ok) {                // 말풍선마다 [듣기]
    el.dataset.say = text;
    if (who === 'doc') {
      const s = document.createElement('button'); s.type = 'button'; s.className = 'vsay'; s.textContent = '듣기'; s.setAttribute('aria-label', '이 답변 듣기');
      s.addEventListener('click', () => ttsSayEl(el)); el.appendChild(s);
    }
  }
  log.appendChild(el);
  if (who === 'doc' && tts.ok && tts.on && typing) ttsPlay([{ el, text }]);   // 음성을 켜 두면 새 답을 바로 읽는다
  if (!typing) { b.textContent = text; log.scrollTop = log.scrollHeight; return el; }
  const chars = Array.from(text), rate = 26;                   // 1초에 26글자 (말하는 속도)
  if (!(who === 'doc' && tts.ok && tts.on)) vet.talkUntil = performance.now() + chars.length / rate * 1000 + 300;   // 소리 내어 읽을 때는 읽는 동안 말한다
  let i = 0; b.classList.add('typing');
  const step = () => {
    if (!el.isConnected) return;
    i = Math.min(chars.length, i + 2);
    b.textContent = chars.slice(0, i).join('');
    log.scrollTop = log.scrollHeight;
    if (i < chars.length) setTimeout(step, 2000 / rate); else b.classList.remove('typing');
  };
  step();
  return el;
}
function vetAsk(q) {
  q = String(q || '').trim();
  if (!q || vet.busy) return;
  if (!VET.login) { vetSay('sys', '화면을 새로 고치면 상담할 수 있어요.'); return; }
  vet.busy = true; vet.think = true;
  ttsUnlock(); if (tts.el) ttsStop();                          // 보내기를 누른 순간: 읽던 것은 멈추고, 답을 소리로 틀 준비
  vetSay('me', q);
  const wait = vetSay('sys', '선생님이 생각하고 있어요…');
  const inp = $('vetQ'); if (inp) inp.value = '';
  vetBusy(true);
  fetch(CFG.api + '?action=vet_ask', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf }, body: JSON.stringify({ q, sid: vet.sid, dog: game.name || '' }) })
    .then((r) => r.json().catch(() => ({ ok: false, msg: '연결이 끊어졌어요.' })))
    .catch(() => ({ ok: false, msg: '연결이 끊어졌어요. 잠시 뒤 다시 물어봐 주세요.' }))
    .then((j) => {
      if (wait) wait.remove();
      vet.busy = false; vet.think = false; vetBusy(false);
      if (typeof j.points === 'number') ptsSet(j.points);
      if (j.ok) vetSay('doc', j.answer, true); else vetSay('sys', j.msg || '답을 받지 못했어요.');
    });
}
function vetBusy(on) { const b = $('vetSend'); if (b) b.disabled = on; const t = $('vetQ'); if (t) t.disabled = on; }
(() => {
  const f = $('vetForm');
  if (!f) return;
  f.addEventListener('submit', (e) => { e.preventDefault(); vetAsk($('vetQ').value); });
  $('vetQ').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); vetAsk($('vetQ').value); } });
  $('vetClose').addEventListener('click', vetClose);
  if ($('vetVoice')) { $('vetVoice').addEventListener('click', ttsToggle); $('vetAll').addEventListener('click', ttsAll); ttsPaint(); }
  document.querySelectorAll('#vetChips button').forEach((b) => b.addEventListener('click', () => vetAsk(b.textContent)));
})();

/* 의사 선생님 (왼쪽 3D): 따로 작은 화면에 그린다. 숨 쉬고, 말할 때는 고개를 끄덕이며 손짓을 한다 */
function docStart() {
  const cv = $('vetCanvas'); if (!cv) return;
  if (!vet.doc) {
    const r = new THREE.WebGLRenderer({ canvas: cv, antialias: true, alpha: true });
    r.setPixelRatio(Math.min(2, window.devicePixelRatio || 1)); r.outputColorSpace = THREE.SRGBColorSpace; r.toneMapping = THREE.ACESFilmicToneMapping; r.toneMappingExposure = 1.05;
    const sc = new THREE.Scene();
    sc.add(new THREE.HemisphereLight(0xffffff, 0xb8c4d0, 1.5));
    const key = new THREE.DirectionalLight(0xffffff, 2.2); key.position.set(1.2, 2.2, 2.5); sc.add(key);
    const rim = new THREE.DirectionalLight(0xdfeaff, 1.0); rim.position.set(-2, 1.5, -1.5); sc.add(rim);
    const cam = new THREE.PerspectiveCamera(26, 1, 0.05, 50);
    vet.doc = { r, sc, cam, model: null, bones: {}, rest: {}, mouth: null, raf: 0, t0: performance.now(), mo: 0, blink: 0 };
    gltfLoader().load(VET.doctor, (gl) => {
      const m = gl.scene; vet.doc.model = m; sc.add(m);
      m.traverse((n) => { if (n.isMesh) { n.material.defines = Object.assign(n.material.defines || {}, { DW_NOWARP: '' }); n.material.needsUpdate = true; } });
      m.traverse((n) => { if (n.isMesh) { n.frustumCulled = false; } if (n.isBone) { vet.doc.bones[n.name.replace(/^mixamorig[:_]?/i, '')] = n; vet.doc.rest[n.name.replace(/^mixamorig[:_]?/i, '')] = n.quaternion.clone(); } });
      const box = new THREE.Box3().setFromObject(m), h = box.max.y - box.min.y, cy = box.min.y + h * 0.56;
      m.position.y -= box.min.y; vet.doc.h = h;
      cam.position.set(0, h * 0.58, h * 2.35); cam.lookAt(0, h * 0.5, 0);
      docResize();
    }, undefined, () => console.warn('의사 선생님 모델을 읽지 못했습니다'));
    window.addEventListener('resize', docResize);
  }
  docResize();
  cancelAnimationFrame(vet.doc.raf);
  const loop = () => { vet.doc.raf = requestAnimationFrame(loop); docTick(); };
  loop();
}
function docStop() { if (vet.doc) cancelAnimationFrame(vet.doc.raf); }
function docResize() {
  const D = vet.doc; if (!D) return;
  const cv = D.r.domElement, w = cv.clientWidth || 300, h = cv.clientHeight || 400;
  D.r.setSize(w, h, false); D.cam.aspect = w / h;
  if (D.h) {                                                    // 화면이 납작하면(휴대폰) 윗몸만, 길면 온몸이 보이게
    const tall = h / w > 1.15, H = D.h;
    D.cam.fov = tall ? 26 : 22;
    D.cam.position.set(0, H * (tall ? 0.56 : 0.7), H * (tall ? 2.95 : 2.2)); D.cam.lookAt(0, H * (tall ? 0.5 : 0.62), 0);
  }
  D.cam.updateProjectionMatrix();
}
const _dq = new THREE.Quaternion(), _de = new THREE.Euler();
function docBone(name, x, y, z) {
  const D = vet.doc, b = D.bones[name], r = D.rest[name]; if (!b) return;
  _dq.setFromEuler(_de.set(x, y, z)); b.quaternion.copy(r).multiply(_dq);
}
function docTick() {
  const D = vet.doc; if (!D) return;
  const now = performance.now(), t = (now - D.t0) / 1000, talking = now < vet.talkUntil, think = vet.think;
  if (D.model && !D.manual) {
    const br = Math.sin(t * 1.6);                                // 숨쉬기
    docBone('Spine', br * 0.012 + (think ? 0.04 : 0), Math.sin(t * 0.5) * 0.04, 0);
    docBone('Spine1', br * 0.01, 0, Math.sin(t * 0.7) * 0.015);
    const nod = talking ? Math.sin(t * 5.2) * 0.05 + Math.sin(t * 2.1) * 0.03 : Math.sin(t * 0.9) * 0.02;
    docBone('Neck', nod * 0.5, Math.sin(t * 0.6) * 0.06, 0);
    docBone('Head', nod + (think ? -0.08 : 0), Math.sin(t * 0.45 + 1) * 0.12 + (think ? 0.15 : 0), think ? 0.12 : Math.sin(t * 0.8) * 0.03);
    // 팔: 가만히 있을 때는 살짝 흔들리고, 말할 때는 오른손으로 손짓, 생각할 때는 턱에 손
    const g = talking ? 1 : 0;
    D.gest = (D.gest || 0) + ((talking ? 1 : 0) - (D.gest || 0)) * 0.08;
    D.thk = (D.thk || 0) + ((think ? 1 : 0) - (D.thk || 0)) * 0.06;
    const ge = D.gest, th = D.thk, sw = Math.sin(t * 1.3);
    docBone('LeftArm', 0.03 * sw, 0, 0.04 * Math.sin(t * 0.9));                        // 왼팔: 가만히 내리고 숨에 맞춰 살짝
    docBone('LeftForeArm', 0, -0.08 - 0.04 * sw, 0);
    docBone('RightArm', -0.06 * ge + 0.02 * sw, 0, -0.32 * ge - 0.55 * th);            // 오른팔: 말할 때 앞으로, 생각할 때 가슴께로
    docBone('RightForeArm', 0, -0.55 * ge * (0.7 + 0.3 * Math.sin(t * 3.7)), -0.85 * ge - 1.55 * th + 0.18 * ge * Math.sin(t * 2.9));
    docBone('RightHand', 0.3 * ge * Math.sin(t * 4.6), 0, 0.15 * ge);
    docBone('LeftUpLeg', 0, 0, 0); docBone('RightUpLeg', 0, 0, 0);
    const sway = Math.sin(t * 0.8) * 0.02;                       // 몸무게를 좌우로 옮긴다
    docBone('Hips', 0, sway * 2, sway);
  }
  D.r.render(D.sc, D.cam);
}

/* 상점 화면 (HTML) */
/* 화면 위쪽 [상점] [쇼핑몰] 단추: 어디서든 연다 (가게까지 걸어가지 않아도 된다).
   [상점] = 가상 옷·모자·악세서리·간식을 포인트로 사서 입힌다 / [쇼핑몰] = 실제 쇼핑몰 상품 (입혀 보기·포인트 결제 없이 [사러 가기] 로 쇼핑몰 주소가 열린다) */
(() => {
  [['btnShopGo', 'point'], ['btnMallGo', 'mall']].forEach((p) => {
    const b = document.getElementById(p[0]);
    if (b) b.addEventListener('click', () => { if (!shop.open) shopOpen(0, p[1]); });
  });
})();
/* 화면 위쪽 [애견카페] [동물병원] 단추: 걸어가지 않아도 바로 들어간다 (나오면 그 건물 문 앞에 선다) */
(() => {
  const c = document.getElementById('btnCafeIn'), v = document.getElementById('btnVetIn');
  if (c) c.addEventListener('click', () => { if (game.running && !cafe.inside && !shop.open && !vet.open) cafeEnter(); });
  if (v) v.addEventListener('click', () => { if (game.running && !cafe.inside && !shop.open && !vet.open) vetEnter(); });
})();
const SHOP_TABS = {
  point: [['all', '모두'], ['body', '옷'], ['head', '모자'], ['acc', '악세서리'], ['treat', '간식']],
  mall: [],                                                     // 쇼핑몰은 상품 카드만 나란히 (칸 나누기 없음)
};
const shopTabOf = (it) => (it.kind === 'treat' ? 'treat' : it.slot === 'face' || it.slot === 'neck' ? 'acc' : it.slot);
const escH = (t) => String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
function shopOpen(focus, sec) {
  if (!shop.on || !SHOP) return;
  shop.open = true;
  shop.focus = focus || 0;
  shop.sec = sec === 'mall' ? 'mall' : 'point';                 // [상점] 은 포인트 상점, [쇼핑몰] 은 실제 쇼핑몰
  shop.tab = 'all'; shop.msg = '';
  const f = focus ? shop.items.find((x) => x.id === focus) : null;
  if (f) shop.sec = f.sec;
  if (game.auto) {                                              // 둘러보는 동안 자동 걷기는 멈춘다
    game.auto = false; $('btnAuto').classList.remove('on'); $('btnAutoPad').classList.remove('on'); $('btnAuto').textContent = '자동 걷기';
  }
  actMenu(false);
  shopRender();
  show('shopLayer', true);
  const gr = $('shopGrid'); if (gr) gr.scrollTop = 0;
}
function shopClose() { shop.open = false; show('shopLayer', false); }
function shopSlotName(it) { return it.kind === 'treat' ? '간식' : it.kind === 'link' ? '상품' : { body: '옷', head: '모자', face: '악세서리', neck: '악세서리' }[it.slot] || '물건'; }
function shopRender() {
  const grid = $('shopGrid');
  if (!grid) return;
  const sec = shop.sec === 'mall' ? 'mall' : 'point';
  shop.sec = sec;
  const M = SHOP.mall || {};
  const ttl = $('shopTitle');
  if (ttl) ttl.textContent = sec === 'mall' ? (M.name || '쇼핑몰') : (SHOP.name || '애견상점');
  $('shopLayer').setAttribute('data-sec', sec);
  const all = shop.items.filter((it) => it.sec === sec);
  const bar = $('shopMallBar');
  if (bar) {                                                    // 쇼핑몰 안내 띠 (설명 + 쇼핑몰 바로가기). 상품도 주소도 없으면 띄우지 않는다
    const on = false;                                           // 안내 띠는 쓰지 않는다 (상품 카드의 [사러 가기] 로 충분하다)
    bar.classList.toggle('hidden', !on);
    if (on) {
      bar.innerHTML = '<span>' + escH(M.note || (all.length ? '실제 쇼핑몰 상품이에요. 마음에 드는 상품은 [사러 가기] 를 눌러 쇼핑몰에서 구매하세요.' : '실제 쇼핑몰이에요. [바로가기] 를 누르면 쇼핑몰이 새 창으로 열려요.')) + '</span>'
        + (M.url ? '<a href="' + escH(M.url) + '" target="_blank" rel="noopener">' + escH(M.name || '쇼핑몰') + ' 바로가기</a>' : '');
    }
  }
  const tabs = SHOP_TABS[sec].filter((t) => t[0] === 'all' || all.some((it) => shopTabOf(it) === t[0]));      // 물건이 있는 칸만
  if (!tabs.some((t) => t[0] === shop.tab)) shop.tab = 'all';
  const tb = $('shopTabs');
  if (tb) {
    tb.innerHTML = tabs.map((t) => '<button type="button" data-tab="' + t[0] + '"' + (t[0] === shop.tab ? ' class="on"' : '') + '>' + t[1] + '</button>').join('');
    tb.classList.toggle('hidden', tabs.length < 3);
  }
  let list = all.filter((it) => shop.tab === 'all' || shopTabOf(it) === shop.tab);
  if (shop.focus) list = list.slice().sort((a, b) => (b.id === shop.focus ? 1 : 0) - (a.id === shop.focus ? 1 : 0));
  grid.innerHTML = '';
  if (!list.length) grid.innerHTML = '<p class="shop-empty">' + (sec === 'mall' ? (M.url ? '아직 올라온 상품이 없어요. 위의 [바로가기] 로 쇼핑몰에 가 보세요.' : '쇼핑몰을 준비하고 있어요. 곧 만나요!') : '아직 파는 물건이 없어요.') + '</p>';
  list.forEach((it) => {
    const mall = it.sec === 'mall';
    const card = document.createElement('div');
    card.className = 'shop-card' + (it.id === shop.focus ? ' pick' : '') + (it.on ? ' on' : '') + (mall ? ' mall' : '');
    const img = it.thumb ? '<img src="' + escH(it.thumb) + '" alt="" loading="lazy">' : '<i class="shop-blank"></i>';
    const price = it.price > 0 ? it.price.toLocaleString() + 'P' : '무료';
    let btns = '', sub;
    if (mall) {                                                 // 쇼핑몰 상품: 링크만. 입혀 보기도 포인트 결제도 없고, [사러 가기] 로 쇼핑몰 상품 주소가 새 창으로 열린다
      sub = it.mallPrice || '쇼핑몰 상품';
      if (it.url) btns = '<a class="b pri buy" href="' + escH(it.url) + '" target="_blank" rel="noopener">사러 가기</a>';
    } else {
      sub = shopSlotName(it) + ' · ' + (SHOP.login && it.own && it.kind !== 'treat' ? '가지고 있음' : price);
      if (!SHOP.login) btns = '';
      else if (it.kind === 'treat') btns = '<button type="button" class="b pri" data-buy="' + it.id + '">' + price + ' 사기</button>';
      else if (!it.own) btns = '<button type="button" class="b pri" data-buy="' + it.id + '">' + price + ' 사기</button>';
      else if (it.on) btns = '<button type="button" class="b" data-off="' + it.slot + '">벗기</button>';
      else btns = '<button type="button" class="b pri" data-wear="' + it.id + '">입히기</button>';
    }
    card.innerHTML = (mall && it.url ? '<a class="shop-pic" href="' + escH(it.url) + '" target="_blank" rel="noopener">' + img + '</a>' : '<div class="shop-pic">' + img + (it.on ? '<em class="shop-on">입는 중</em>' : '') + '</div>')
      + '<b>' + (mall && it.url ? '<a class="shop-name" href="' + escH(it.url) + '" target="_blank" rel="noopener">' + escH(it.name) + '</a>' : escH(it.name)) + '</b><span class="shop-kind">' + escH(sub) + '</span>'
      + (it.desc ? '<span class="shop-desc">' + escH(it.desc) + '</span>' : '') + '<div class="shop-btns">' + btns + '</div>';
    grid.appendChild(card);
  });
  const pt = $('shopPts');
  if (pt) pt.textContent = SHOP.login && sec === 'point' ? '내 포인트 ' + shop.points.toLocaleString() + 'P' : '';
  shopMsg(shop.msg || (sec === 'mall' ? (all.length ? '[사러 가기] 를 누르면 쇼핑몰의 상품 페이지가 새 창으로 열려요.' : '') : SHOP.login ? '산 물건은 [입히기] 를 누르면 모든 강아지가 바로 입습니다.' : '포인트로 사서 입힐 수 있어요.'), shop.msgWarn);
}
function shopMsg(t, warn) {
  const el = $('shopNote');
  if (!el) return;
  el.textContent = t || '';
  el.className = 'shop-note' + (warn ? ' warn' : '');
}
/* 알림을 남긴다 (구역·탭을 바꾸면 그 구역 기본 안내로 돌아간다) */
function shopSay(t, warn) { shop.msg = t || ''; shop.msgWarn = !!warn; shopMsg(t, warn); }
function shopApi(action, body) {
  return fetch(CFG.api + '?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf }, body: JSON.stringify(body) })
    .then((r) => r.json().then((j) => ({ ok: r.ok && j.ok, j: j })))
    .catch(() => ({ ok: false, j: { msg: '연결이 끊어졌습니다.' } }));
}
function shopBuy(id) {
  const it = shop.items.find((x) => x.id === id);
  if (!it) return;
  shopSay('사는 중...');
  shopApi('shop_buy', { id: id }).then((r) => {
    if (!r.ok) { shopSay(r.j.msg || '사지 못했습니다.', true); return; }
    it.own = true;
    ptsSet(r.j.points | 0);
    if (it.kind === 'treat') { shopSay(it.name + '을(를) 샀습니다. 다음 산책부터 간식이 늘어납니다.'); }
    else { shopSay(it.name + '을(를) 샀습니다. [입히기] 를 눌러 보세요.'); }
    shopRender();
  });
}
/* 입히기 / 벗기기. 옷(body)은 강아지 몸에 붙는 조끼, 나머지는 뼈를 따라가는 물건 */
function shopWearApply(sl, id) {
  shop.items.forEach((x) => { if (x.slot === sl && x.kind === 'wear') x.on = x.id === id; });
  const it = id ? shop.items.find((x) => x.id === id) : null;
  if (sl === 'body') {
    wearClear('body'); vestDetach();
    if (it && it.dress) vestApply(it);
    else if (it && it.model) wearSet('body', Object.assign({ url: it.model }, it.fit));
  } else if (it) wearSet(sl, Object.assign({ url: it.model }, it.fit));
  else wearClear(sl);
  shopSay(it ? it.name + '을(를) 입혔습니다.' : '벗었습니다.');
  shopRender();
}
function shopWear(id, slot) {
  const it0 = id ? shop.items.find((x) => x.id === id) : null;
  if (it0 && it0.dress && !(CFG.vests && CFG.vests[CFG.dogModelId])) { shopSay('이 강아지는 아직 옷 모양이 없어서 입힐 수 없어요.', true); return; }
  if (!SHOP.login) { shopSay('화면을 새로 고친 뒤 다시 시도해 주세요.', true); return; }
  shopSay(id ? '입히는 중...' : '벗는 중...');
  shopApi('shop_wear', { id: id, slot: slot }).then((r) => {
    if (!r.ok) { shopSay(r.j.msg || '입히지 못했습니다.', true); return; }
    shopWearApply(r.j.slot, id);
  });
}
/* 처음 입고 있는 것 (관리자·내 정보에서 고른 것). 강아지 모델을 새로 읽을 때마다 다시 입힌다 */
function wearInit() {
  if (!SHOP) return;
  shop.items.forEach((it) => {
    if (!it.on) return;
    if (it.dress) vestApply(it, true);
    else if (it.model) wearSet(it.slot, Object.assign({ url: it.model }, it.fit));
  });
}

/* 카페 모델(건물)과 간판 글자. 건물은 산책 코스와 뒤뜰 두 곳에 놓인다 */
function glbScene(url) {
  return new Promise((res) => gltfLoader().load(url, (g) => { g.scene.traverse((n) => { if (n.isMesh) { n.castShadow = true; n.receiveShadow = true; } }); res(g.scene); }, undefined, () => { console.warn('모델을 읽지 못했습니다: ' + url); res(null); }));
}
function cafeModel() { return cafe.modelP || (cafe.modelP = glbScene(CFG.cafe.model)); }
function cafeSign() {                                           // (산책 코스를 만들 때 먼저 불리므로 상태는 앞에서 만든 cafe 에 둔다)
  if (!cafe.signMat) {
    cafe.signMat = new THREE.MeshBasicMaterial({ map: shopSignTex(CFG.cafe.name || '애견카페'), toneMapped: false });   // 간판 띠 위에 크게 거는 크림색 간판 (상점 간판과 같은 모양)
  }
  const m = new THREE.Mesh(new THREE.PlaneGeometry(5.8, 1.06).translate(0, 3.17, 1.3), cafe.signMat);   // 원점을 건물과 같게 두어 함께 움직인다
  m.frustumCulled = false;
  return m;
}
/* 드나들 수 있는 곳의 표시: 바닥에서 숨 쉬듯 빛나는 초록 원과 빛기둥, 위에서 까딱이는 화살표와 글자 */
function cafeMark(x, z, text, dy) {
  const g = new THREE.Group(); g.position.set(x, 0, z); scene.add(g);
  const flat = (geo, color, op, add) => { const m = new THREE.Mesh(geo, new THREE.MeshBasicMaterial({ color, transparent: true, opacity: op, depthWrite: false, fog: false, side: THREE.DoubleSide, blending: add ? THREE.AdditiveBlending : THREE.NormalBlending })); m.renderOrder = 6; m.frustumCulled = false; g.add(m); return m; };
  const ring = flat(new THREE.RingGeometry(0.64, 0.88, 44).rotateX(-Math.PI / 2).translate(0, 0.085, 0), 0x4fe06c, 0.9);
  flat(new THREE.CircleGeometry(0.64, 36).rotateX(-Math.PI / 2).translate(0, 0.08, 0), 0x9dffb0, 0.26);
  const beam = flat(new THREE.CylinderGeometry(0.6, 0.86, 3.0, 30, 1, true).translate(0, 1.58, 0), 0x8dffa6, 0.17, true);
  const arrow = new THREE.Mesh(mergeGeometries([new THREE.ConeGeometry(0.26, 0.4, 4).rotateX(Math.PI), new THREE.CylinderGeometry(0.09, 0.09, 0.3, 4).translate(0, 0.33, 0)]), new THREE.MeshBasicMaterial({ color: 0xffc928, fog: false }));
  arrow.frustumCulled = false; g.add(arrow);
  const label = tagSprite(text, 'man'); label.scale.multiplyScalar(1.45); label.renderOrder = 31; scene.add(label);
  const m = { g, x, z, ring, beam, arrow, label, lw: label.scale.x, lh: label.scale.y, dy: dy || 0 };       // dy: 화살표와 글자의 높이 조정 (간판이 있는 가게는 낮춘다)
  cafeMarkAnim(m, 0);
  return m;
}
function cafeMarkAnim(m, t) {
  const k = 0.5 + 0.5 * Math.sin(t * 3.4), bob = 0.13 * Math.sin(t * 4.2);
  m.ring.material.opacity = 0.55 + 0.4 * k; m.beam.material.opacity = 0.1 + 0.12 * k;
  // 멀리서도 알아볼 수 있게, 멀어질수록 화살표와 글자를 키운다
  const far = clamp(Math.hypot(camera.position.x - m.x, camera.position.z - m.z - bendZ(m.x, m.z)) / 10, 1, 2.6);
  m.arrow.position.y = 2.2 + m.dy + bob + (far - 1) * 0.35; m.arrow.rotation.y = t * 1.9; m.arrow.scale.setScalar(far);
  m.label.scale.set(m.lw * far, m.lh * far, 1);
  m.label.position.set(m.x, 2.78 + m.dy + bob + (far - 1) * 0.95 + groundY(m.x, m.z), m.z + bendZ(m.x, m.z));       // 글자 그림은 셰이더가 옮기지 않으므로 땅 높이와 굽이를 직접 더한다
}
function cafeMarkShow(m, on) { if (m) { m.g.visible = on; m.label.visible = on; } }
/* 산책 코스의 카페 건물: 놓고, 겹친 것을 치우고, 벽을 막는다 */
function cafeExterior() {
  const s = cafe.site; if (!s) return;
  const fx = Math.sin(s.ry), fz = Math.cos(s.ry), sx = Math.cos(s.ry), sz = -Math.sin(s.ry);
  s.doorX = s.x + fx * 3.1; s.doorZ = s.z + fz * 3.1;                      // 문 앞
  for (let i = colliders.length - 1; i >= 0; i--) if (cafeReserved(colliders[i].x, colliders[i].z, colliders[i].r * 0.4)) colliders.splice(i, 1);
  for (let i = interests.length - 1; i >= 0; i--) if (cafeReserved(interests[i].x, interests[i].z, 0.3)) interests.splice(i, 1);
  const walls = [];                                                                                          // 건물 (Tripo 카페: 폭 4.4m, 깊이 3.9m)
  [-1.6, -0.55, 0.55, 1.6].forEach((d) => walls.push([d, -0.95, 1.05], [d, 0.95, 1.05]));
  walls.forEach((c) => colliders.push({ x: s.x + sx * c[0] + fx * c[1], z: s.z + sz * c[0] + fz * c[1], r: c[2] }));
  const g = new THREE.Group(); g.position.set(s.x, 0, s.z); g.rotation.y = warpYaw(s.ry, s.x, s.z);
  scene.add(g); g.add(cafeSign()); cafe.ext = g;
  cafe.markIn = cafeMark(s.x + fx * 3.3, s.z + fz * 3.3, '들어가기', -1.0);     // 간판을 가리지 않게 낮춘다      // 문 앞: 여기로 오면 들어갈 수 있다
  cafeModel().then((m) => { if (m) { g.add(m.clone()); if (TOON) toonSweep(); } });
}

/* 이름표와 말풍선: 늘 화면을 보는 그림 */
function tagSprite(text, kind) {
  const c = document.createElement('canvas'), g = c.getContext('2d'), FONT = '700 30px Pretendard, Outfit, -apple-system, sans-serif', say = kind === 'say';
  g.font = FONT;
  let lines = [String(text)];
  if (say) {                                                   // 말풍선: 폭에 맞춰 줄을 나눈다 (세 줄까지)
    lines = []; let cur = '';
    Array.from(String(text)).forEach((ch) => { if (g.measureText(cur + ch).width > 360 && cur) { lines.push(cur); cur = ch.trim() ? ch : ''; } else cur += ch; });
    if (cur) lines.push(cur);
    if (lines.length > 3) { lines.length = 3; lines[2] = lines[2].slice(0, -1) + '…'; }
  }
  const padX = 22, padY = 12, lh = 38, tail = say ? 16 : 0;
  const tw = Math.ceil(Math.max.apply(null, lines.map((l) => g.measureText(l).width))), w = tw + padX * 2, h = lines.length * lh + padY * 2;
  c.width = w + 8; c.height = h + 8 + tail;
  g.font = FONT; g.textAlign = 'center'; g.textBaseline = 'middle'; g.lineWidth = 4; g.lineJoin = 'round';
  const bg = kind === 'man' ? '#1b4a2a' : say ? '#ffffff' : '#fff8e6', fg = kind === 'man' ? '#fff8e6' : '#1b4a2a', r = say ? 20 : Math.min(26, h / 2);
  g.beginPath();
  if (g.roundRect) g.roundRect(4, 4, w, h, r); else g.rect(4, 4, w, h);
  if (say) { g.moveTo(c.width / 2 - 12, h + 2); g.lineTo(c.width / 2, h + 4 + tail); g.lineTo(c.width / 2 + 12, h + 2); }
  g.fillStyle = bg; g.fill(); g.strokeStyle = '#1b4a2a'; g.stroke();
  if (say) { g.fillStyle = bg; g.fillRect(c.width / 2 - 10, h - 1, 20, 6); }        // 꼬리와 풍선 사이의 선을 지운다
  g.fillStyle = fg; lines.forEach((l, i) => g.fillText(l, c.width / 2, 4 + padY + lh * (i + 0.5) + 1));
  const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace;
  const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false, fog: false }));
  const k = say ? 0.0042 : 0.0036;
  sp.scale.set(c.width * k, c.height * k, 1); sp.center.set(0.5, 0); sp.renderOrder = say ? 32 : 30;
  return sp;
}
function tagDrop(sp) { if (!sp) return; if (sp.parent) sp.parent.remove(sp); sp.material.map.dispose(); sp.material.dispose(); }

/* 뒤뜰을 만든다 (처음 들어갈 때 한 번, 카페가 가까워지면 미리) */
function cafeBuild() {
  if (cafe.ready) return cafe.ready;
  const g = new THREE.Group(); g.position.set(0, 0, CAFE_Z); scene.add(g); cafe.group = g;
  const outer = new THREE.Mesh(new THREE.PlaneGeometry(440, 440), new THREE.MeshStandardMaterial({ map: TEX.grass(440 / 9, 440 / 9), color: 0xdbe8c6, roughness: 0.95 }));
  outer.rotation.x = -Math.PI / 2; outer.position.set(0, -0.02, -4); outer.receiveShadow = true; g.add(outer);
  // 놀이터 바닥: 깎은 자국이 줄무늬로 난 인조 잔디
  const tc = document.createElement('canvas'); tc.width = 256; tc.height = 256;
  const tg = tc.getContext('2d');
  for (let i = 0; i < 8; i++) { tg.fillStyle = i % 2 ? '#7fbf5a' : '#8ccb64'; tg.fillRect(i * 32, 0, 32, 256); }
  for (let i = 0; i < 2600; i++) { tg.fillStyle = Math.random() < 0.5 ? 'rgba(255,255,255,0.05)' : 'rgba(30,70,20,0.07)'; tg.fillRect(Math.random() * 256, Math.random() * 256, 2, 3); }
  const turfT = new THREE.CanvasTexture(tc); turfT.wrapS = turfT.wrapT = THREE.RepeatWrapping; turfT.repeat.set(3.25, 4.5); turfT.colorSpace = THREE.SRGBColorSpace; turfT.anisotropy = MAX_ANISO;
  const turf = new THREE.Mesh(new THREE.PlaneGeometry(26, 18), new THREE.MeshStandardMaterial({ map: turfT, roughness: 0.95 }));
  turf.rotation.x = -Math.PI / 2; turf.position.y = 0.012; turf.receiveShadow = true; g.add(turf);
  cafe.markOut = cafeMark(0, CAFE_Z - 10.0, '나가기', -1.0); cafeMarkShow(cafe.markOut, cafe.inside);
  // 줄조명: 기둥 사이에 늘어진 줄과 전구 (밤에 켜진다)
  const posts = [[-4.7, 3.3, -10.3], [-12.6, 3.6, -8.6], [-12.6, 3.6, 8.6], [0, 3.6, 8.75], [12.6, 3.6, 8.6], [12.6, 3.6, -8.6], [4.7, 3.3, -10.3]], bulbs = [], wire = [];
  for (let i = 0; i < posts.length - 1; i++) {
    const A = posts[i], B = posts[i + 1], len = Math.hypot(B[0] - A[0], B[2] - A[2]), n = Math.max(2, Math.round(len / 0.95));
    for (let j = 0; j <= n; j++) {
      const t = j / n, x = A[0] + (B[0] - A[0]) * t, z = A[2] + (B[2] - A[2]) * t, y = A[1] + (B[1] - A[1]) * t - 0.55 * 4 * t * (1 - t);
      if (j > 0 && j < n) bulbs.push([x, y - 0.07, z]);
      wire.push(x, y, z); if (j > 0 && j < n) wire.push(x, y, z);
    }
  }
  const wg = new THREE.BufferGeometry(); wg.setAttribute('position', new THREE.Float32BufferAttribute(wire, 3));
  const wires = new THREE.LineSegments(wg, new THREE.LineBasicMaterial({ color: 0x24352b })); wires.frustumCulled = false; g.add(wires);
  const bm = new THREE.InstancedMesh(new THREE.SphereGeometry(0.075, 8, 6), lampBulbMat, bulbs.length), m4 = new THREE.Matrix4();
  bulbs.forEach((b, i) => bm.setMatrixAt(i, m4.makeTranslation(b[0], b[1], b[2]))); bm.frustumCulled = false; g.add(bm);
  cafe.ready = Promise.all([glbScene(CFG.cafe.yard), cafeModel()]).then((r) => {
    if (r[0]) g.add(r[0]);
    if (r[1]) { const h = r[1].clone(); h.position.set(0, 0, -14.45); g.add(h); const sg = cafeSign(); sg.position.set(0, 0, -14.45); g.add(sg); }
    if (TOON) toonSweep();
  });
  return cafe.ready;
}
/* 카페에 사는 강아지들: 모델이 크므로 카페에 처음 들어갈 때 불러온다 */
function cafeNpcs() {
  if (cafe.npcsMade) return;
  cafe.npcsMade = true;
  (CFG.cafe.dogs || []).forEach((m, i) => {
    const D = dogNew(m.h); D.npc = true; D.name = CAFE_NAMES[(Math.random() * CAFE_NAMES.length + i * 3 | 0) % CAFE_NAMES.length];
    if (cafe.npcs.some((o) => o.name === D.name)) D.name = CAFE_NAMES[(CAFE_NAMES.indexOf(D.name) + 1 + i) % CAFE_NAMES.length];
    D.mood = { energy: 80, happiness: 85 };
    dogLoad(D, m, 'none'); D.tag = tagSprite(D.name, 'dog'); scene.add(D.tag); D.tag.visible = false; D.group.visible = false;
    cafe.npcs.push(D);
  });
}

/* 내 강아지 말고도 화면에 나오는 강아지(카페 강아지, 다른 회원의 강아지)를 만든다. 내 강아지와 같은 뼈대·동작 코드를 쓴다 */
function dogNew(H) {
  const D = { group: new THREE.Group(), parts: null, model: null, anim: null, gait: null, bones: null, restBones: null, headX: 0, pos: new THREE.Vector3(0, 0, CAFE_Z), heading: 0, speed: 0, phase: 0,
    state: 'free', timer: 0, trick: '', trickOn: false, jumpY: 0, sit: 0, drinking: false, H: clamp(+H || 0.4, 0.15, 1.4), free: null, mood: null, name: '', tag: null };
  scene.add(D.group);
  return D;
}
function dogLoad(D, m, coat) {
  if (!m || !m.src) {                                          // 모델이 없으면 단순한 모양으로
    D.parts = buildDogRig(COATS[coat] !== undefined ? COATS[coat] : COATS.none); D.parts.rig.scale.setScalar(D.H / 0.62); D.group.add(D.parts.rig);
    return;
  }
  loadGlb(m.src, D.H, m.rot, D.group, (wrap, model, clips, bones) => {
    D.model = wrap; D.anim = makeAnimator(model, clips, m.walk || 0.5, m.run || 2.2);
    const tails = Object.keys(bones).filter((n) => /tail/i.test(n) || /^bone_\d+$/i.test(n)).sort();
    const head = findBone(bones, /head_?0|^head$|neck/i) || findBone(bones, /head/i);
    D.bones = { head, neck: head, tail: tails.map((n) => bones[n]) };
    D.restBones = [head].concat(D.bones.tail).filter(Boolean).map((bn) => ({ bone: bn, q: bn.quaternion.clone() }));
    setupDogGait(wrap, bones, D);
    applyDogTint(coat, D.model);
    if (TOON) { toonSweep(); toonOutline(D.model, OUTLINE * 0.85, 0, Math.max(0.005, (D.H || 0.4) * 0.018)); }
  });
}
function dogDrop(D) {
  scene.remove(D.group); tagDrop(D.tag); D.tag = null;
  D.group.traverse((n) => { if (n.isSkinnedMesh && n.skeleton && !n.userData.outline) n.skeleton.dispose(); if (n.isMesh && n.geometry) n.geometry.dispose(); });
}
/* 카페 안에서 뛰노는 강아지 모두 (내 강아지, 카페 강아지, 다른 회원의 강아지) */
function cafeDogs() { const l = [dog].concat(cafe.npcs); cafe.others.forEach((O) => l.push(O.dog)); return l; }

/* ---------- 자유 놀이 ---------- */
function yardPoint(far, from) {
  let u = 0, v = 0;
  for (let i = 0; i < 16; i++) {
    u = (Math.random() * 2 - 1) * (YARD.u - 0.9); v = YARD.v0 + 0.8 + Math.random() * (YARD.v1 - YARD.v0 - 1.6);
    if (CAFE_COLS.some((c) => !c.own && Math.hypot(c.x - u, c.z - CAFE_Z - v) < c.r + 0.5)) continue;
    if (far && from && Math.hypot(from.x - u, from.z - CAFE_Z - v) < far) continue;
    break;
  }
  return [u, CAFE_Z + v];
}
function freeNew(D, mine) {
  D.state = 'free'; D.jumpY = 0; D.drinking = false;
  D.free = { mine: !!mine, mode: 'roam', sub: '', pose: null, t: 0, tx: D.pos.x, tz: D.pos.z, spd: 1.6, v: 0, buddy: null, n: 0, hop: 0, hopDur: 0.4, stuck: 0, rest: 0, wait: 0, safe: 0, tagN: 0 };
  freeNext(D);
}
function freeNext(D, force) {
  const F = D.free, mine = F.mine, k = clamp(D.H / 0.5, 0.78, 1.3), r = Math.random();
  F.pose = null; F.buddy = null; F.sub = ''; F.stuck = 0; F.reach = 0; F.wait = 0; D.drinking = false;
  if (!force) F.tagN = 0;
  let mode = force;
  if (!mode) {
    if (mine && game.energy < 16) mode = 'rest';
    else if (mine && game.water < 38 && r < 0.8) mode = 'drink';
    else if (r < 0.24) mode = 'roam';
    else if (r < 0.44) mode = 'zoom';
    else if (r < 0.72) mode = 'chase';
    else if (r < 0.82) mode = 'sniff';
    else if (r < 0.9) mode = 'rest';
    else if (r < 0.96) mode = 'visit';
    else mode = 'drink';
  }
  if (mode === 'chase') {
    const list = cafeDogs().filter((o) => o !== D && o.group.visible && (o.model || o.parts));
    if (list.length) F.buddy = list[Math.random() * list.length | 0]; else mode = 'zoom';
  }
  F.mode = mode;
  let p;
  switch (mode) {
    case 'roam': p = yardPoint(); F.tx = p[0]; F.tz = p[1]; F.spd = (1.2 + Math.random() * 1.2) * k; F.t = 7; break;
    case 'zoom': p = yardPoint(8, D.pos); F.tx = p[0]; F.tz = p[1]; F.spd = (4.0 + Math.random() * 1.5) * k; F.n = 2 + (Math.random() * 4 | 0); F.t = 12; break;
    case 'chase': F.spd = (3.4 + Math.random() * 1.2) * k; F.t = 5 + Math.random() * 4; break;
    case 'sniff': p = CAFE_SNIFF[Math.random() * CAFE_SNIFF.length | 0]; F.tx = p[0] + (Math.random() - 0.5) * 0.8; F.tz = CAFE_Z + p[1] + (Math.random() - 0.5) * 0.8; F.spd = 1.5 * k; F.sub = 'go'; F.t = 9; break;
    case 'rest': F.pose = 'rest'; F.t = 3 + Math.random() * 5; break;
    case 'visit': F.spd = 2.3 * k; F.sub = 'go'; F.t = 10; break;
    case 'drink': {                                            // 비어 있는 물그릇으로 간다 (둘 다 쓰는 중이면 조금 더 논다)
      const used = cafeDogs().filter((o) => o !== D && o.free && o.free.mode === 'drink' && !o.free.remote).map((o) => o.free.n);
      const open = [0, 1].filter((i) => used.indexOf(i) < 0);
      if (!open.length) { freeNext(D, 'roam'); return; }
      F.n = open[Math.random() * open.length | 0]; F.spd = 2.2 * k; F.sub = 'go'; F.t = 14; break;
    }
    case 'come': F.spd = 3.4 * k; F.sub = 'go'; F.t = 14; break;
    case 'stay': F.t = 7; break;
  }
}
function freeMove(D, tx, tz, sp, dt) {
  const F = D.free, dx = tx - D.pos.x, dz = tz - D.pos.z, d = Math.hypot(dx, dz);
  if (d < 0.05) { D.speed = 0; F.v = 0; return 0; }
  F.v += (Math.min(sp, 0.6 + d * 3) - F.v) * (1 - Math.exp(-5 * dt));           // 서서히 빨라지고, 다 와 가면 늦춘다
  const step = Math.min(d, F.v * dt), ox = D.pos.x, oz = D.pos.z;
  D.pos.x += dx / d * step; D.pos.z += dz / d * step;
  cafeCollide(D.pos, 0.2 + D.H * 0.12, true);
  const mx = D.pos.x - ox, mz = D.pos.z - oz, moved = Math.hypot(mx, mz);
  if (moved > 1e-4) D.heading = lerpAngle(D.heading, Math.atan2(mx, mz), 1 - Math.exp(-(F.v > 3 ? 8 : 11) * dt));
  D.speed = moved / dt; D.phase += moved * 9;
  F.stuck = moved < step * 0.35 ? F.stuck + dt : 0;                                // 무언가에 막혀 제자리걸음인지
  return d - step;
}
function freeFace(D, x, z, dt) { D.heading = lerpAngle(D.heading, Math.atan2(x - D.pos.x, z - D.pos.z), 1 - Math.exp(-7 * dt)); }
function freeUpdate(D, dt) {
  const F = D.free; F.t -= dt; D.speed = 0;
  if (F.safe > 0) F.safe -= dt;
  if (F.hop > 0) {                                             // 허들을 넘는 중
    F.hop += dt; D.jumpY = Math.sin(Math.PI * Math.min(1, F.hop / F.hopDur)) * (0.4 + D.H * 0.2);
    if (F.hop >= F.hopDur) { F.hop = 0; D.jumpY = 0; }
  }
  switch (F.mode) {
    case 'roam': {
      if (freeMove(D, F.tx, F.tz, F.spd, dt) < 0.25 || F.t <= 0 || F.stuck > 0.7) freeNext(D);
      break;
    }
    case 'zoom': {
      if (freeMove(D, F.tx, F.tz, F.spd, dt) < 0.6 || F.stuck > 0.5) {
        if (--F.n <= 0 || F.t <= 0) freeNext(D);
        else { const p = yardPoint(7, D.pos); F.tx = p[0]; F.tz = p[1]; F.stuck = 0; }
      }
      break;
    }
    case 'chase': {
      const b = F.buddy;
      if (!b || !b.group.visible) { freeNext(D); break; }
      if (F.wait > 0) { F.wait -= dt; F.t += dt; freeFace(D, b.pos.x, b.pos.z, dt); break; }      // 잡힌 직후에는 잠깐 서서 바라보다가 쫓기 시작한다
      if (F.t <= 0) { freeNext(D); break; }
      const d = Math.hypot(b.pos.x - D.pos.x, b.pos.z - D.pos.z), near = 0.5 + (D.H + b.H) * 0.5, safe = b.free && b.free.safe > 0;
      if (d > near) freeMove(D, b.pos.x, b.pos.z, Math.max(F.spd, b.speed + 0.8), dt);
      else if (safe) {                                         // 방금 나를 잡고 달아나는 친구는 바로 되잡지 않고 뒤를 따라 뛴다
        if (d > near * 0.55 && b.speed > 0.5) freeMove(D, b.pos.x, b.pos.z, b.speed, dt); else freeFace(D, b.pos.x, b.pos.z, dt);
      }
      else {                                                   // 따라잡았다: 한 번 폴짝 뛰고 멀리 달아난다. 잡힌 친구가 조금 뒤 쫓아온다
        F.hop = 0.001; F.hopDur = 0.42;
        const bf = b.free, n = (F.tagN || 0) + 1;
        if (n <= 3 && bf && !bf.remote && b.state === 'free' && ['roam', 'zoom', 'rest', 'sniff', 'chase'].indexOf(bf.mode) >= 0 && !(bf.mine && game.energy < 20)) {
          bf.mode = 'chase'; bf.buddy = D; bf.pose = null; bf.sub = ''; bf.stuck = 0; bf.spd = (3.4 + Math.random() * 1.2) * clamp(b.H / 0.5, 0.78, 1.3);
          bf.t = 4 + Math.random() * 3; bf.wait = 0.8 + Math.random() * 0.5; bf.tagN = n;      // 서너 번 주고받으면 그만둔다
        }
        freeNext(D, 'zoom');
        F.safe = 3.2; F.n = 2; F.v = Math.max(F.v, 2.5);
        const away = Math.atan2(D.pos.x - b.pos.x, D.pos.z - b.pos.z) + (Math.random() - 0.5) * 1.2;            // 친구의 반대쪽으로 달아난다
        F.tx = clamp(D.pos.x + Math.sin(away) * 10, -YARD.u + 1, YARD.u - 1); F.tz = CAFE_Z + clamp(D.pos.z - CAFE_Z + Math.cos(away) * 10, YARD.v0 + 1, YARD.v1 - 1);
      }
      break;
    }
    case 'sniff': {
      if (F.sub === 'go') {
        if (freeMove(D, F.tx, F.tz, F.spd, dt) < 0.2 || F.stuck > 0.5) { F.sub = 'do'; F.pose = 'sniff'; F.t = 2 + Math.random() * 2.2; }
        else if (F.t <= 0) freeNext(D);
      } else if (F.t <= 0) freeNext(D);
      break;
    }
    case 'rest': {
      if (F.mine ? (F.t <= 0 && game.energy > 45) : F.t <= 0) freeNext(D);
      break;
    }
    case 'visit': case 'come': {                               // 보호자에게 간다 (카페 강아지는 인사하러, 내 강아지는 부르면)
      const d = Math.hypot(owner.pos.x - D.pos.x, owner.pos.z - D.pos.z), stop = 0.75 + D.H * 0.4;
      if (F.sub === 'go') {
        if (d > stop) { freeMove(D, owner.pos.x, owner.pos.z, F.spd, dt); if (F.t <= 0) freeNext(D); }
        else if (F.mode === 'come') { freeNext(D, 'stay'); }
        else { F.sub = 'do'; F.pose = 'pet'; F.t = 2.2 + Math.random() * 1.6; }
      } else { freeFace(D, owner.pos.x, owner.pos.z, dt); if (F.t <= 0 || d > stop + 2.5) freeNext(D); }
      break;
    }
    case 'stay': {                                             // 부름을 받고 와서 보호자 곁에 머문다
      const d = Math.hypot(owner.pos.x - D.pos.x, owner.pos.z - D.pos.z);
      if (d > 1.9) freeMove(D, owner.pos.x, owner.pos.z, Math.max(1.6, owner.speed + 0.6), dt); else freeFace(D, owner.pos.x, owner.pos.z, dt);
      if (F.t <= 0) freeNext(D);
      break;
    }
    case 'drink': {
      const W = CAFE_WATER[F.n], reach = F.reach || (F.reach = dogReach(D)), tx = W.u - reach, tz = CAFE_Z + W.v;
      if (F.sub === 'go') {
        if (freeMove(D, tx, tz, F.spd, dt) < 0.07 || (F.stuck > 0.6 && Math.hypot(tx - D.pos.x, tz - D.pos.z) < 0.5)) { F.sub = 'do'; F.t = 3.6; F.lap = 0; }
        else if (F.t <= 0) freeNext(D);
      } else {
        D.heading = lerpAngle(D.heading, Math.PI / 2, 1 - Math.exp(-9 * dt));
        D.drinking = F.t < 3.2 && F.t > 0.35;
        if (D.drinking && F.mine) { F.lap -= dt; if (F.lap <= 0) { F.lap = 0.23 + Math.random() * 0.08; lapSound(); } }
        if (F.t <= 0) { D.drinking = false; freeNext(D, F.mine ? 'roam' : undefined); }
      }
      break;
    }
  }
  // 허들: 달리다가 가로대 앞에 오면 뛰어넘는다
  if (!F.hop && D.speed > 1.3 && Math.abs(D.pos.z - CAFE_Z - CAFE_HURDLE_V) < 0.58) {
    const dir = Math.sin(D.heading);
    for (let i = 0; i < CAFE_HURDLES.length; i++) {
      const dx = CAFE_HURDLES[i] - D.pos.x;
      if (dx * dir > 0 && Math.abs(dx) < Math.max(0.3, D.speed * 0.17)) { F.hop = 0.001; F.hopDur = clamp(Math.abs(dx) * 2.1 / D.speed, 0.26, 0.55); break; }
    }
  }
}
/* 내 강아지의 카페 안 움직임 */
function cafeMyDog(dt) {
  dog.petCool -= dt;
  if (dog.state === 'pet') {                                   // 쓰다듬는 동안
    dog.speed = 0; dog.timer -= dt;
    if (Math.hypot(dog.pos.x - owner.pos.x, dog.pos.z - owner.pos.z) > 0.62) dogMove(owner.pos.x, owner.pos.z, 1.6, dt); else faceOwner(dt);
    if (dog.timer <= 0) { dog.state = 'free'; freeNext(dog, 'stay'); }
    return;
  }
  if (dog.state !== 'free' || !dog.free) freeNew(dog, true);
  freeUpdate(dog, dt);
  const F = dog.free;
  // 놀수록 기분이 좋아지고, 뛴 만큼 지치고 목이 마르다. 쉬면 체력이 돌아오고 급수대에서 물을 마신다
  game.happiness = clamp(game.happiness + (F.mode === 'rest' ? 0.2 : 0.6) * dt, 0, 100);
  if (F.mode === 'rest') game.energy = clamp(game.energy + 3.4 * dt, 0, 100); else game.energy = clamp(game.energy - dog.speed * dt * 0.075, 0, 100);
  game.water = clamp(game.water + (dog.drinking ? 27 : -(0.05 + dog.speed * 0.085)) * dt, 0, 100);
}
/* 이름 뒤에 받침에 맞는 '와/과'를 붙인다 */
function withWa(name) {
  const c = String(name).charCodeAt(String(name).length - 1);
  return name + (c >= 0xac00 && c <= 0xd7a3 ? ((c - 0xac00) % 28 ? '과' : '와') : '와');
}
function cafeStatus() {
  const F = dog.free; if (!F) return '';
  switch (F.mode) {
    case 'zoom': return '신나게 뛰는 중';
    case 'chase': return (F.buddy && F.buddy.name ? withWa(F.buddy.name) + ' ' : '친구와 ') + '뛰어노는 중';
    case 'sniff': return '냄새 맡는 중';
    case 'rest': return game.energy < 45 ? '지쳐서 쉬는 중' : '쉬는 중';
    case 'drink': return dog.drinking ? '물 마시는 중' : '물 마시러 가는 중';
    case 'visit': return F.sub === 'go' ? '보호자에게 가는 중' : '보호자 곁에 온 중';
    case 'come': return '보호자에게 오는 중';
    case 'stay': return '보호자 곁에 있는 중';
    default: return '자유롭게 노는 중';
  }
}

/* ---------- 같은 카페에 있는 다른 회원 ---------- */
function otherNew(o) {
  const man = new THREE.Group(), D = dogNew(o.dogH || (o.dm && o.dm.h) || 0.4);
  const O = { id: o.id, name: o.name || '보호자', man, dog: D, anim: null, legs: null, arms: null, sp: 0, ph: 0, mv: [0, 0], dv: [0, 0], ml: 0, dl: 0, h: o.h, dh: o.dh, tag: null, say: null, sayT: 0, to: o, H: (o.om && o.om.h) || 1.65 };
  D.free = { remote: true, pose: null, mode: 'roam' }; D.mood = { energy: 80, happiness: 85 }; D.name = o.dog || '강아지';
  if (o.om && o.om.src) {
    loadGlb(o.om.src, o.om.h, o.om.rot, man, (wrap, model, clips) => { O.model = wrap; O.anim = makeAnimator(model, clips, o.om.walk || 1, o.om.run || 3); if (TOON) { toonSweep(); toonOutline(wrap, OUTLINE); } });
  } else {                                                     // 보호자 모델이 없으면 단순한 사람 모양
    const skin = mat(0xf1c9a5), shirt = mat(0x5b8fd6), pants = mat(0x34495e);
    const part = (geo, m, x, y) => { const p = new THREE.Mesh(geo, m); p.position.set(x, y, 0); p.castShadow = true; man.add(p); return p; };
    part(GEO.head, skin, 0, 1.53); part(GEO.torso, shirt, 0, 1.12);
    O.legs = [part(GEO.leg, pants, 0.09, 0.84), part(GEO.leg, pants, -0.09, 0.84)]; O.arms = [part(GEO.arm, shirt, 0.21, 1.38), part(GEO.arm, shirt, -0.21, 1.38)];
  }
  dogLoad(D, o.dm, o.col || 'none');
  man.position.set(o.x, 0, CAFE_Z + o.z); man.rotation.y = o.h; D.pos.set(o.dx, 0, CAFE_Z + o.dz); D.heading = o.dh;
  scene.add(man);
  O.tag = tagSprite(O.name, 'man'); scene.add(O.tag);
  D.tag = tagSprite(D.name, 'dog'); scene.add(D.tag);
  return O;
}
function otherTake(O, o) {                                     // 새로 받은 위치까지 1초 남짓에 걸쳐 고르게 움직인다
  const m = O.man.position, d = O.dog.pos, T = 1.08;
  O.to = o;
  if (Math.hypot(o.x - m.x, CAFE_Z + o.z - m.z) > 14) m.set(o.x, 0, CAFE_Z + o.z);
  if (Math.hypot(o.dx - d.x, CAFE_Z + o.dz - d.z) > 16) d.set(o.dx, 0, CAFE_Z + o.dz);
  O.mv = [(o.x - m.x) / T, (CAFE_Z + o.z - m.z) / T]; O.ml = T;
  O.dv = [(o.dx - d.x) / T, (CAFE_Z + o.dz - d.z) / T]; O.dl = T;
  if ((o.dog || '강아지') !== O.dog.name) { O.dog.name = o.dog || '강아지'; tagDrop(O.dog.tag); O.dog.tag = tagSprite(O.dog.name, 'dog'); scene.add(O.dog.tag); }
}
function otherDrop(id) {
  const O = cafe.others.get(id); if (!O) return;
  scene.remove(O.man); tagDrop(O.tag); tagDrop(O.say);
  O.man.traverse((n) => { if (n.isSkinnedMesh && n.skeleton && !n.userData.outline) n.skeleton.dispose(); });
  dogDrop(O.dog); cafe.others.delete(id); foodShow('o' + id, 0, '');
}
function cafeOthers(dt) {
  foodTick(dt);
  cafe.others.forEach((O) => {
    const o = O.to, m = O.man.position, D = O.dog;
    let sp = 0, dsp = 0;
    if (O.ml > 0) { const s = Math.min(dt, O.ml); m.x += O.mv[0] * s; m.z += O.mv[1] * s; O.ml -= s; sp = Math.hypot(O.mv[0], O.mv[1]); }
    if (O.dl > 0) { const s = Math.min(dt, O.dl); D.pos.x += O.dv[0] * s; D.pos.z += O.dv[1] * s; O.dl -= s; dsp = Math.hypot(O.dv[0], O.dv[1]); }
    const k = 1 - Math.exp(-6 * dt);
    O.sp += (sp - O.sp) * k;
    O.man.rotation.y = lerpAngle(O.man.rotation.y, sp > 0.3 ? Math.atan2(O.mv[0], O.mv[1]) : o.h, k);
    D.heading = lerpAngle(D.heading, dsp > 0.4 ? Math.atan2(O.dv[0], O.dv[1]) : o.dh, 1 - Math.exp(-9 * dt));
    D.speed += (dsp - D.speed) * (1 - Math.exp(-8 * dt)); D.phase += D.speed * dt * 9;
    D.free.pose = D.speed > 0.4 ? null : o.pose === 1 ? 'rest' : o.pose === 2 ? 'sniff' : null; D.drinking = o.pose === 3 && D.speed < 0.4;
    const seated = !!o.seat && O.ml <= 0;                      // 파라솔 의자에 앉은 보호자
    if (O.anim) O.anim.update(dt, O.sp, seated);
    if (O.anim && seated && O.model) eatTick(O.eat || (O.eat = { item: null, t: 0, next: 2 + Math.random() * 6 }), O.model, 'o' + O.id, dt, O.man.rotation.y);
    else if (O.legs && seated) { O.legs[0].rotation.x = O.legs[1].rotation.x = -Math.PI / 2; O.arms[0].rotation.x = O.arms[1].rotation.x = 0; O.man.position.y = -0.36; }
    else if (O.legs) { O.man.position.y = 0; O.ph += dt * (3 + O.sp * 3.2); const a = clamp(O.sp * 0.4, 0, 0.75) * Math.sin(O.ph); O.legs[0].rotation.x = a; O.legs[1].rotation.x = -a; O.arms[0].rotation.x = -a * 0.8; O.arms[1].rotation.x = a * 0.8; }
  });
}
/* 서버에서 받은 카페 소식: 다른 회원의 위치와 새 대화 */
function cafeSync(j, sentSeat) {
  const seen = {}, myTable = cafe.seat ? Math.ceil(cafe.seat / 3) : 0;
  // 내가 보낸 자리를 서버가 받아 주지 않았다 = 같은 의자에 다른 보호자가 먼저 앉았다
  if (sentSeat > 0 && sentSeat === cafe.seat && j.seat === 0 && owner.sitting) standUp(true);
  (j.others || []).forEach((o) => {
    seen[o.id] = 1;
    let O = cafe.others.get(o.id);
    const was = O && O.to && O.to.seat ? Math.ceil(O.to.seat / 3) : 0, now = o.seat ? Math.ceil(o.seat / 3) : 0;
    if (!O) { O = otherNew(o); cafe.others.set(o.id, O); if (cafe.synced) chatLine({ sys: 1, msg: O.name + '님이 ' + withWa(o.dog || '강아지') + ' 들어왔어요.' }); }
    else if (myTable && cafe.seat && was !== now) {           // 같은 탁자에 누가 앉거나 일어났다
      if (now === myTable) chatLine({ sys: 1, msg: O.name + '님이 같은 탁자에 앉았어요.' });
      else if (was === myTable) chatLine({ sys: 1, msg: O.name + '님이 자리에서 일어났어요.' });
    }
    otherTake(O, o);
    foodShow('o' + o.id, o.seat || 0, o.seat ? (o.food || '') : '');
  });
  Array.from(cafe.others.keys()).forEach((id) => { if (!seen[id]) { chatLine({ sys: 1, msg: cafe.others.get(id).name + '님이 나갔어요.' }); otherDrop(id); } });
  cafe.synced = true;
  (j.chat || []).forEach(chatLine);
  if (typeof j.last === 'number') cafe.last = Math.max(cafe.last, j.last, 0);
  $('cafeCount').textContent = cafe.others.size ? '보호자 ' + (cafe.others.size + 1) + '명' : '지금은 나 혼자';
}

/* ---------- 대화 ---------- */
const chat = { open: true, unread: 0 };
function chatOpen(on) {
  chat.open = on; $('cafeBox').classList.toggle('closed', !on); $('chatToggle').setAttribute('aria-expanded', on ? 'true' : 'false');
  if (on) { chat.unread = 0; show('chatBadge', false); const l = $('chatLog'); l.scrollTop = l.scrollHeight; }
}
function chatLine(m) {
  if (m.id) { if (cafe.seen[m.id]) return; cafe.seen[m.id] = 1; }
  const log = $('chatLog'), row = document.createElement('div');
  row.className = 'cl' + (m.me ? ' me' : '') + (m.sys ? ' sys' : '');
  if (!m.sys) { const b = document.createElement('b'); b.textContent = m.me ? '나' : m.name; row.appendChild(b); }
  row.appendChild(document.createTextNode(m.msg));
  log.appendChild(row);
  while (log.children.length > 60) log.removeChild(log.firstChild);
  log.scrollTop = log.scrollHeight;
  if (m.sys || m.old) return;
  if (!chat.open && !m.me) { chat.unread++; $('chatBadge').textContent = chat.unread > 9 ? '9+' : chat.unread; show('chatBadge', true); }
  cafeSay(m.me ? null : cafe.others.get(m.uid), m.msg);
}
/* 말한 사람 머리 위에 말풍선을 띄운다 (who 가 없으면 나) */
function cafeSay(who, text) {
  const key = who || cafe;
  if (who === undefined) return;
  tagDrop(key.say); key.say = tagSprite(text, 'say'); key.sayT = 6; scene.add(key.say);
}
function chatSend() {
  const el = $('chatInput'), text = el.value.trim().slice(0, 80);
  if (!text || !cafe.inside || !CFG.cafe.chat || !cafe.seat || chat.busy) return;
  chat.busy = true; el.value = '';
  fetch(CFG.api + '?action=cafe_say', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CFG.csrf, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ msg: text }) })
    .then((r) => r.json()).then((j) => {
      chat.busy = false;
      if (j && j.ok) chatLine({ id: j.id, me: 1, name: j.name, msg: j.msg }); else chatLine({ sys: 1, msg: (j && j.msg) || '보내지 못했습니다.' });
    }).catch(() => { chat.busy = false; chatLine({ sys: 1, msg: '보내지 못했습니다. 잠시 뒤 다시 보내 주세요.' }); });
}
if (cafe.on) {
  $('chatForm').addEventListener('submit', (e) => { e.preventDefault(); chatSend(); });
  $('chatToggle').addEventListener('click', () => chatOpen(!chat.open));
  $('btnOrder').addEventListener('click', () => cafeMenuOpen($('cafeMenu').classList.contains('hidden')));
  $('btnCafeOut').addEventListener('click', () => cafeLeave());
  $('chatInput').addEventListener('keydown', (e) => { if (e.key === 'Escape') e.target.blur(); e.stopPropagation(); });
  $('chatInput').addEventListener('keyup', (e) => e.stopPropagation());
}

/* ---------- 들어가기, 나가기 ---------- */
function fade(on) { $('fade').classList.toggle('on', on); return new Promise((res) => setTimeout(res, on ? 360 : 40)); }
function cafeEnter() {
  if (!cafe.on || cafe.busy || cafe.inside || !game.running) return;
  cafe.busy = true; actMenu(false);
  fade(true).then(() => Promise.race([cafeBuild(), new Promise((res) => setTimeout(res, 9000))])).then(() => {
    cafe.busy = false;
    if (!game.running) { fade(false); return; }
    cafe.back = { x: owner.pos.x, z: owner.pos.z, h: owner.heading, yaw: cam.yaw, pitch: cam.pitch, dist: cam.dist,   // 나오면 들어간 그 자리로
      dx: dog.pos.x, dz: dog.pos.z, dh: dog.heading };
    if (owner.sitting) standUp();
    if (game.auto) { game.auto = false; $('btnAuto').classList.remove('on'); $('btnAutoPad').classList.remove('on'); $('btnAuto').textContent = '자동 걷기'; }
    if (ball.active) { ball.active = false; ball.held = false; ball.mesh.visible = false; }
    clearGhosts();
    cafe.inside = true; cafe.synced = false; cafe.last = -1; cafe.seen = {}; cafe.seat = 0; soundQuiet('cafe', true);
    cafeMarkShow(cafe.markIn, false); cafeMarkShow(cafe.markOut, true);
    owner.pos.set(0, 0, CAFE_Z - 2.6); owner.heading = 0; owner.speed = 0; owner.crouch = 0; owner.crouchWant = false;
    dog.pos.set(1.0, 0, CAFE_Z - 1.6); dog.heading = 0; dog.tension = 0; dog.leashLen = CFG.leash; dog.treat = null; dog.drinking = false; dog.jumpY = 0;
    freeNew(dog, true); freeNext(dog, 'zoom');
    cafeNpcs();
    cafe.npcs.forEach((D) => { const p = yardPoint(); D.pos.set(p[0], 0, p[1]); D.heading = Math.random() * TAU; D.group.visible = true; freeNew(D, false); });
    cam.yaw = Math.PI - 0.3; cam.pitch = 0.36; cam.dist = Math.min(cam.dist, 6.2);
    sun.shadow.bias = -0.0016; sun.shadow.normalBias = 0.02;      // 먼 자리라 그림자 계산에 여유를 준다
    $('hud').classList.add('cafe'); show('cafeBox', true);
    $('cafeTitle').textContent = CFG.cafe.name; $('cafeCount').textContent = '지금은 나 혼자'; $('chatLog').textContent = '';
    cafeChatMode();
    chatOpen(window.innerWidth >= 900 && window.innerHeight >= 560);
    chatLine({ sys: 1, msg: CFG.cafe.name + '에 들어왔어요. 목줄을 풀어 주었습니다.' });
    if (CFG.cafe.chat) chatLine({ sys: 1, msg: '파라솔 의자 곁에서 [행동]을 누르면 앉아서 같은 탁자의 보호자와 이야기할 수 있어요.' });
    lastHint = '-';
    updateCamera(0, true); presenceSend(false);
    toast(game.name + '의 목줄을 풀어 주었어요. 마음껏 뛰어놀아요!');
    fade(false);
  });
}
/* 카페 안의 것을 정리한다 (나갈 때, 산책을 끝낼 때) */
function cafeClear() {
  cafe.inside = false; cafe.synced = false; cafe.seat = 0; foodClearMine(); cafeMenuOpen(false); soundQuiet('cafe', false);
  if (owner.sitting && owner.bench && owner.bench.stool) { owner.sitting = false; owner.bench = null; }   // 파라솔 의자에 앉은 채 나갈 때
  cafeMarkShow(cafe.markIn, true); cafeMarkShow(cafe.markOut, false);
  Array.from(cafe.others.keys()).forEach(otherDrop);
  cafe.npcs.forEach((D) => { D.group.visible = false; D.tag.visible = false; });
  tagDrop(cafe.say); cafe.say = null;
  dog.free = null; dog.state = 'follow'; dog.jumpY = 0; dog.drinking = false; dog.speed = 0;
  sun.shadow.bias = -0.0006; sun.shadow.normalBias = 0;
  $('hud').classList.remove('cafe'); show('cafeBox', false);
  if (document.activeElement === $('chatInput')) $('chatInput').blur();
  lastHint = '-';
}
function cafeLeave() {
  if (cafe.busy || !cafe.inside) return;
  cafe.busy = true; actMenu(false);
  fade(true).then(() => {
    cafe.busy = false;
    if (!cafe.inside) { fade(false); return; }
    const b = cafe.back || { x: START.x, z: START.z, h: START.heading };
    cafeClear();
    // 들어가기 전에 서 있던 그 자리, 그 방향으로 돌아온다 (강아지도 옆자리, 카메라도 그대로)
    const fx = Math.sin(b.h), fz = Math.cos(b.h);
    owner.pos.set(b.x, 0, b.z); owner.heading = b.h; owner.speed = 0; owner.crouch = 0; owner.crouchWant = false;
    if (b.dx !== undefined && Math.hypot(b.dx - b.x, b.dz - b.z) < CFG.leash + 0.5) { dog.pos.set(b.dx, 0, b.dz); dog.heading = b.dh; }
    else { dog.pos.set(owner.pos.x + fz * 1.1, 0, owner.pos.z - fx * 1.1); dog.heading = b.h; }
    dog.sniffCool = 6; dog.tension = 0; dog.leashLen = CFG.leash;
    collide(owner.pos, 0.35); collide(dog.pos, 0.22);
    if (b.yaw !== undefined) { cam.yaw = b.yaw; cam.pitch = b.pitch; cam.dist = b.dist; } else { cam.yaw = b.h; cam.pitch = 0.25; }
    updateCamera(0, true);
    if (game.running) { if (CFG.presence) presenceSend(false); else presenceSend(true); }
    toast('다시 목줄을 하고 산책을 이어 갑니다.');
    fade(false);
  });
}
/* 매 프레임: 카페 밖에서는 가까워지면 뒤뜰을 미리 준비하고, 안에서는 강아지들과 다른 회원을 움직인다 */
function cafeTick(dt) {
  if (!cafe.inside) {
    if (!cafe.site) return;
    const d = Math.hypot(owner.pos.x - cafe.site.doorX, owner.pos.z - cafe.site.doorZ);
    if (!cafe.ready && d < 45) cafeBuild();
    if (cafe.markIn && d < 140) cafeMarkAnim(cafe.markIn, elapsed);
    if (!cafe.told && d < 17) { cafe.told = true; toast(CFG.cafe.name + '가 보여요. 문 앞 초록 표시에 서면 들어갈 수 있어요.'); }
    return;
  }
  if (cafe.markOut) cafeMarkAnim(cafe.markOut, elapsed);
  waterBowl.visible = false;
  if (!DBG.dog) cafeMyDog(dt);
  cafe.npcs.forEach((D) => freeUpdate(D, dt));
  cafeOthers(dt);
  // 강아지끼리 겹치지 않게 살짝 밀어낸다 (내 컴퓨터에서 움직이는 강아지만)
  const all = cafeDogs();
  for (let i = 0; i < all.length; i++) for (let k = i + 1; k < all.length; k++) {
    const A = all[i], B = all[k], dx = B.pos.x - A.pos.x, dz = B.pos.z - A.pos.z, d = Math.hypot(dx, dz) || 0.001, min = (A.H + B.H) * 0.42;
    if (d >= min) continue;
    const push = (min - d) * 0.5, ux = dx / d, uz = dz / d;
    if (!(A.free && A.free.remote) && !(A.drinking)) { A.pos.x -= ux * push; A.pos.z -= uz * push; }
    if (!(B.free && B.free.remote) && !(B.drinking)) { B.pos.x += ux * push; B.pos.z += uz * push; }
  }
}
/* 화면에 그리기 직전: 다른 강아지들의 동작, 이름표와 말풍선의 자리, 밤 조명 */
const CAFE_LIGHTS = [[-6.5, 6.4, -3.5], [6.5, 6.4, 4.5], [-6.5, 6.4, 4.5], [6.5, 6.4, -3.5], [0, 5.5, -9.5]];
function cafeDraw(dt, t) {
  if (!cafe.inside) return;
  cafe.npcs.forEach((D) => { animateDog(dt, t, D); D.tag.visible = !!(D.model || D.parts); D.tag.position.set(D.pos.x, D.H + 0.16 + (D.jumpY || 0), D.pos.z); });
  cafe.others.forEach((O) => {
    const D = O.dog, m = O.man.position;
    animateDog(dt, t, D); D.tag.visible = !!(D.model || D.parts); D.tag.position.set(D.pos.x, D.H + 0.16, D.pos.z);
    O.tag.position.set(m.x, O.H + 0.14 - (O.to && O.to.seat ? 0.36 : 0), m.z);
    if (O.say) { O.sayT -= dt; O.say.position.set(m.x, O.H + 0.5, m.z); O.say.material.opacity = clamp(O.sayT * 2, 0, 1); if (O.sayT <= 0) { tagDrop(O.say); O.say = null; } }
  });
  if (cafe.say) { cafe.sayT -= dt; cafe.say.position.set(owner.pos.x, CFG.ownerHeight + 0.22 - owner.crouch * 0.5 - (owner.sitting ? 0.36 : 0), owner.pos.z); cafe.say.material.opacity = clamp(cafe.sayT * 2, 0, 1); if (cafe.sayT <= 0) { tagDrop(cafe.say); cafe.say = null; } }
  if (lampLights.length && lampLights[0].intensity > 0) for (let i = 0; i < lampLights.length; i++) { const p = CAFE_LIGHTS[i % CAFE_LIGHTS.length]; lampLights[i].position.set(p[0], p[1], CAFE_Z + p[2]); }
}

/* 산책 인원: 화면이 열려 있는 동안 30초마다 서버에 알리고 지금 접속한 기기 수에 가상 보호자 수를 더해 위쪽에 '산책 중 N명' 으로 보인다 */
let onlineReal = 0;
function onlineShow(n) { onlineReal = n; onlineRender(); }
function onlineRender() {                                     // 산책길에 나와 있는 가상 보호자 수를 더한다 (나왔다 들어갔다 하므로 숫자도 자연스럽게 오르내린다)
  const n = onlineReal + (typeof npcActive === 'function' ? npcActive() : 0);
  const t = n > 0 ? '산책 중 ' + n + '명' : '';
  const b = $('hudNext'); if (b) b.dataset.online = t;
  const nv = $('navOnline'); if (nv) { nv.textContent = t; nv.classList.toggle('hidden', !t); }
}
function onlinePing() {
  if (document.hidden) return;
  fetch(CFG.api + '?action=online', { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
    .then((r) => r.json()).then((j) => { if (j && j.ok) onlineShow(j.n | 0); }).catch(() => {});
}
onlinePing(); setInterval(onlinePing, 30000); setInterval(onlineRender, 2000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) onlinePing(); });

/* ------------------------------------------------------------------ */
/* 산책길의 가상 보호자: 코스마다 강아지와 함께 걷는 사람들 (CFG.npc)         */
/* 같은 시간의 다른 보호자처럼 반투명 실루엣으로만 보인다. 관리자가 정한 수     */
/* (기본 20명)만큼 코스 곳곳에 흩어진다. 절반쯤은 길을 따라 오가고, 나머지는     */
/* 잔디밭·공원을 이리저리 거닐다 멈춰 쉰다. 멀리 있으면 그리지 않는다          */
/* ------------------------------------------------------------------ */
const NPC_CFG = CFG.npc && (CFG.npc.count | 0) > 0 ? CFG.npc : null;
const NPC_NAMES = ['콩이', '보리', '초코', '두부', '감자', '몽이', '코코', '루이', '별이', '쿠키', '밤이', '모카', '호두', '우유', '해피', '사랑이', '토리', '라떼', '구름이', '망고', '단비', '꼬미', '뭉치', '하루', '봄이', '눈송이', '찹쌀이', '까미'];
const NPC_SEE = 95;                                            // 그리는 거리 (m)
const npcs = [], NPC_WHO = [];
const _vp1 = new THREE.Vector3();
/* 가상 보호자의 사람 모양: 남자·여자 보호자 모델을 한 번씩만 읽어 두고 실루엣마다 복제한다 */
const NPC_MEN = NPC_CFG ? (NPC_CFG.owners || []).filter((m) => m.male) : [], NPC_WOMEN = NPC_CFG ? (NPC_CFG.owners || []).filter((m) => !m.male) : [];
const npcProtos = new Map();
function npcProto(m) {
  if (!npcProtos.has(m.src)) {
    const P = { ready: false, wrap: null, model: null, clips: [], walk: m.walk || 1, run: m.run || 3 };
    npcProtos.set(m.src, P);
    loadGlb(m.src, m.h || 1.65, m.rot || 0, new THREE.Group(), (wrap, model, clips) => { P.wrap = wrap; P.model = model; P.clips = clips; P.ready = true; }, () => { P.failed = true; });
  }
  return npcProtos.get(m.src);
}
/* 길: 한강·곧은 길·굽은 길은 x 를 따라, 둘레길은 각도 t 를 따라 간다 */
const NPC_LOOP = !!(WORLD && WORLD.loop);
const NPC_X0 = COURSE.x0 + 10, NPC_X1 = COURSE.x1 - 10;
function npcBaseZ(x) { return !WORLD ? AUTO_LANE_Z : WORLD.curve ? WORLD.pathZ(x) : 0; }
function npcSlope(x) { return WORLD && WORLD.curve ? WORLD.pathS(x) : 0; }
function npcAt(N, out) {                                       // 지금 자리(곧은 좌표)와 가는 방향
  if (NPC_LOOP) {
    const p = WORLD.loopPt(N.s), q = WORLD.loopPt(N.s + 0.002);
    let tx = (q[0] - p[0]) * N.dir, tz = (q[1] - p[1]) * N.dir; const tl = Math.hypot(tx, tz) || 1; tx /= tl; tz /= tl;
    out.set(p[0] - tz * N.off, 0, p[1] + tx * N.off);         // 가는 방향의 한쪽으로 비켜 걷는다
    return Math.atan2(tx, tz);
  }
  out.set(N.s, 0, npcBaseZ(N.s) + N.off * N.dir);
  return Math.atan2(N.dir, N.dir * npcSlope(N.s));
}
/* 공원 쪽 자리: 한강은 길 건너 잔디밭, 만든 배경은 길 옆(바다 반대쪽), 둘레길은 고리 안쪽. 나무·건물 자리는 피한다 */
function npcParkPick(N, nearX, nearS, rnd) {
  for (let tries = 0; tries < 10; tries++) {
    let x, z;
    if (NPC_LOOP) {
      const t = nearS + (rnd() - 0.5) * 0.5, k = 0.5 + rnd() * 0.38, p = WORLD.loopPt(t);
      x = p[0] * k; z = p[1] * k;
    } else {
      x = clamp(nearX + (rnd() - 0.5) * 40, NPC_X0, NPC_X1);
      if (!WORLD) z = 6.5 + rnd() * 10.5;                        // 한강: 자전거길 너머 잔디밭
      else z = npcBaseZ(x) + N.pside * (4 + rnd() * 8);
    }
    let ok = true;
    for (let i = 0; i < colliders.length && ok; i++) { const c = colliders[i]; if (Math.hypot(c.x - x, c.z - z) < c.r + 1) ok = false; }
    if (ok && !WORLD && Math.hypot(HAN_CAFE.x - x, HAN_CAFE.z - z) < 8) ok = false;
    [shop.site, vet.site].forEach((st) => { if (ok && st && Math.hypot(st.x - x, st.z - z) < 7) ok = false; });
    if (ok) { N.tx = x; N.tz = z; return; }
  }
  N.tx = N.pos.x; N.tz = N.pos.z;                                // 마땅한 자리가 없으면 그 자리에 머문다
}
function npcMake(i, rnd) {
  const dogs = NPC_CFG.dogs && NPC_CFG.dogs.length ? NPC_CFG.dogs : [{ h: 0.3 }, { h: 0.4 }, { h: 0.45 }, { h: 0.55 }, { h: 0.62 }];
  const N = {
    name: NPC_NAMES[(i + ((rnd() * 7) | 0)) % NPC_NAMES.length], dogH: dogs[(rnd() * dogs.length) | 0].h || 0.4,
    s: 0, dir: rnd() < 0.5 ? 1 : -1, off: 0.6 + rnd() * 0.35, sp0: 0.95 + rnd() * 0.4, sp: 0, wait: 0, next: 8 + rnd() * 25,
    lead: 0.7 + rnd() * 0.5, side: 0.4 + rnd() * 0.2, pos: new THREE.Vector3(), h: 0, dpos: new THREE.Vector3(), dh: 0,
    on: rnd() < 0.8, flip: 2 + rnd() * 15, avoid: 0, om: null, gh: null, o: null, park: rnd() < 0.45, pside: WORLD && WORLD.seaDir ? -WORLD.seaDir : (rnd() < 0.5 ? 1 : -1), tx: 0, tz: 0, ang: rnd() * TAU,
  };
  const pool = i % 2 ? (NPC_MEN.length ? NPC_MEN : NPC_WOMEN) : (NPC_WOMEN.length ? NPC_WOMEN : NPC_MEN);   // 남녀를 번갈아
  if (pool.length) N.om = pool[(rnd() * pool.length) | 0];
  N.s = NPC_LOOP ? (i + rnd() * 0.6) / NPC_CFG.count * TAU : NPC_X0 + (i + rnd() * 0.6) / NPC_CFG.count * (NPC_X1 - NPC_X0);
  N.h = npcAt(N, N.pos);
  if (N.park) { npcParkPick(N, N.pos.x, N.s, rnd); N.pos.set(N.tx, 0, N.tz); N.wait = rnd() * 6; npcParkPick(N, N.pos.x, N.s, rnd); }
  else if (Math.hypot(N.pos.x - START.x, N.pos.z - START.z) < 9) { if (NPC_LOOP) N.s += 0.25; else N.s += N.s + 12 < NPC_X1 ? 12 : -12; N.h = npcAt(N, N.pos); }   // 출발 자리와 겹치지 않게
  N.dpos.copy(N.pos); N.dh = N.h;
  N.o = { x: N.pos.x, z: N.pos.z, h: N.h, dx: N.dpos.x, dz: N.dpos.z, dh: N.dh, sit: 0, dogH: N.dogH, dog: N.name };
  return N;
}
/* 지금 산책길에 나와 있는 가상 보호자 수 (아직 만들기 전이면 정한 수의 80% 쯤) */
function npcActive() {
  if (!NPC_CFG) return 0;
  if (!npcs.length) return Math.round((NPC_CFG.count | 0) * 0.8);
  let n = 0; for (let i = 0; i < npcs.length; i++) if (npcs[i].on) n++;
  return n;
}
/* 산책을 마치고 들어간 사람이 다시 나올 때: 내게서 멀리 떨어진 곳에서 나타난다 (눈앞에서 갑자기 생기지 않게) */
function npcRespawn(N) {
  for (let k = 0; k < 8; k++) {
    if (NPC_LOOP) N.s = Math.random() * TAU; else N.s = NPC_X0 + Math.random() * (NPC_X1 - NPC_X0);
    N.dir = Math.random() < 0.5 ? 1 : -1;
    N.h = npcAt(N, N.pos);
    if (N.park) { npcParkPick(N, N.pos.x, N.s, Math.random); N.pos.set(N.tx, 0, N.tz); npcParkPick(N, N.pos.x, N.s, Math.random); }
    if (Math.hypot(N.pos.x - owner.pos.x, N.pos.z - owner.pos.z) > NPC_SEE + 10) break;
  }
  N.dpos.copy(N.pos); N.avoid = 0; N.wait = 0;
  if (N.gh) { N.gh.man.position.set(N.pos.x, 0, N.pos.z); N.gh.pet.position.set(N.pos.x, 0, N.pos.z); }
}
function npcGhostDrop(N) {
  const gh = N.gh; if (!gh) return;
  gh.label.material.map.dispose(); gh.label.material.dispose(); gh.label.geometry.dispose();
  if (gh.skinned) gh.skinned.traverse((n) => { if (n.isSkinnedMesh && !n.userData.outline) n.skeleton.dispose(); });
  scene.remove(gh.man, gh.pet); N.gh = null;
}
function npcTick(dt, t) {
  if (!NPC_CFG) return;
  if (!npcs.length) { const rnd = seeded(7700 + (NPC_CFG.seed | 0)); for (let i = 0; i < Math.min(60, NPC_CFG.count | 0); i++) npcs.push(npcMake(i, rnd)); }
  const k3 = 1 - Math.exp(-3 * dt);
  // 서로 비켜 갈 상대: 가상 보호자, 나와 내 강아지, 같은 코스의 다른 보호자 (카페 밖에서만)
  const who = NPC_WHO; who.length = 0;
  if (!cafe.inside) {
    for (let i = 0; i < npcs.length; i++) if (npcs[i].on) who.push(npcs[i].pos);
    who.push(owner.pos, dog.pos);
    ghosts.forEach((gh) => who.push(gh.man.position));
  }
  for (let i = 0; i < npcs.length; i++) {
    const N = npcs[i];
    // 나왔다 들어갔다: 산책길에 나와 있을 사람의 비율이 몇십 초~몇 분 단위로 바뀌고(약 50~95%), 그에 맞춰 멀리 있는 사람만 들어가거나 새로 나온다
    N.flip -= dt;
    if (N.flip <= 0) {
      N.flip = 5 + Math.random() * 15;
      const sd = NPC_CFG.seed | 0, want = 0.6 + 0.26 * (0.5 + 0.5 * Math.sin(t / 150 + sd)) + 0.07 * Math.sin(t / 23 + sd * 2) + 0.04 * Math.sin(t / 9.7 + sd), frac = npcActive() / npcs.length;   // 천천히 + 몇십 초 단위로 오르내린다
      const far = Math.hypot(N.pos.x - owner.pos.x, N.pos.z - owner.pos.z) > NPC_SEE + 10;
      if (far && N.on && frac > want + 0.015) N.on = false;
      else if (far && !N.on && frac < want - 0.015) { N.on = true; npcRespawn(N); }
    }
    if (!N.on) { if (N.gh) N.gh.man.visible = N.gh.pet.visible = false; continue; }
    // 걷기: 가끔 멈춰 강아지가 냄새를 맡게 기다리고, 길 끝에서는 돌아선다
    if (N.wait > 0) { N.wait -= dt; N.sp += (0 - N.sp) * (1 - Math.exp(-6 * dt)); }
    else {
      N.sp += (N.sp0 - N.sp) * (1 - Math.exp(-3 * dt));
      N.next -= dt; if (N.next <= 0) { N.wait = 2 + Math.random() * 4; N.next = 12 + Math.random() * 30; }
    }
    let h;
    if (N.park) {                                              // 공원: 정한 자리까지 걸어가 한참 쉬고, 가까운 다른 자리로 옮긴다
      const gx = N.tx - N.pos.x, gz = N.tz - N.pos.z, gd = Math.hypot(gx, gz);
      if (gd < 0.4) {
        if (N.wait <= 0) { N.wait = 4 + Math.random() * 10; N.next = 99; }
        if (N.wait < 0.3) npcParkPick(N, N.pos.x, NPC_LOOP ? Math.atan2(N.pos.z / WORLD.pb, N.pos.x / WORLD.pa) : 0, Math.random);
        _vp1.copy(N.pos); h = N.h;
      } else {
        const st = Math.min(gd, N.sp * 0.8 * dt);
        _vp1.set(N.pos.x + gx / gd * st, 0, N.pos.z + gz / gd * st); h = Math.atan2(gx, gz);
      }
    } else {
      if (NPC_LOOP) { const p = WORLD.loopPt(N.s), q = WORLD.loopPt(N.s + 0.01), L = Math.hypot(q[0] - p[0], q[1] - p[1]) / 0.01 || 1; N.s += N.dir * N.sp * dt / L; }
      else {
        N.s += N.dir * N.sp * dt * Math.cos(Math.atan(npcSlope(N.s)));
        if (N.s > NPC_X1) { N.s = NPC_X1; N.dir = -1; } else if (N.s < NPC_X0) { N.s = NPC_X0; N.dir = 1; }
      }
      h = npcAt(N, _vp1);
    }
    // 자연스럽게 비켜 가기: 앞쪽 몇 걸음 안에 사람이 있으면 미리 옆으로 한두 걸음 비켜서 지나가고, 지나가면 제 자리로 돌아온다.
    // 바짝 붙었을 때만 살짝 밀어낸다 (부딪혀 겹치지 않게)
    const hx = Math.sin(N.h), hz = Math.cos(N.h), Sx = -hz, Sz = hx;      // S: 원래 비켜 걷는 쪽
    let want = 0;
    for (let j = 0; j < who.length; j++) {
      const A = who[j]; if (A === N.pos) continue;
      const dx = A.x - N.pos.x, dz = A.z - N.pos.z, d = Math.hypot(dx, dz);
      if (d > 7 || d < 1e-3) continue;
      const ahead = dx * hx + dz * hz, lat = dx * Sx + dz * Sz;
      if (ahead > -0.6 && Math.abs(lat) < 1.3) want += (Math.abs(lat) < 0.35 ? 1 : lat > 0 ? -1 : 1) * (1.3 - Math.abs(lat)) * (1 - d / 7) * 2.4;   // 정면이면 서로 자기 쪽(오른쪽)으로, 아니면 상대 반대쪽으로
      if (d < 0.9) { const p = (0.9 - d) * 0.5; _vp1.x -= dx / d * p; _vp1.z -= dz / d * p; }
    }
    want = clamp(want, -1.2, 0.8);                                  // 길 바깥쪽(S)으로는 조금만, 안쪽으로는 더 비켜 설 수 있다
    const av0 = N.avoid; N.avoid += (want - N.avoid) * (1 - Math.exp(-3 * dt));
    _vp1.x += Sx * N.avoid; _vp1.z += Sz * N.avoid;
    if (N.sp > 0.2) h -= clamp(Math.atan2((N.avoid - av0) / Math.max(dt, 1e-3), N.sp), -0.5, 0.5);   // 비켜 가는 쪽으로 몸을 살짝 돌린다
    const k = 1 - Math.exp(-8 * dt);
    if (N.park) N.pos.copy(_vp1); else N.pos.lerp(_vp1, k);
    N.h = lerpAngle(N.h, h, k);
    // 강아지: 보호자 조금 앞, 비켜 걷는 쪽에서 걷는다
    const fx = Math.sin(N.h), fz = Math.cos(N.h), sd = N.side + Math.sin(t * 0.7 + i) * 0.15;
    const ox = N.dpos.x, oz = N.dpos.z;
    let gx2 = N.pos.x + fx * N.lead - fz * sd, gz2 = N.pos.z + fz * N.lead + fx * sd;
    if (N.park && N.wait > 0) { N.ang += dt * (0.35 + 0.3 * Math.sin(t * 0.3 + i)); const rr = 1.2 + 0.5 * Math.sin(t * 0.5 + i * 2); gx2 = N.pos.x + Math.cos(N.ang) * rr; gz2 = N.pos.z + Math.sin(N.ang) * rr; }   // 쉬는 동안 강아지는 둘레를 맴돈다
    N.dpos.x += (gx2 - N.dpos.x) * (1 - Math.exp(-4 * dt));
    N.dpos.z += (gz2 - N.dpos.z) * (1 - Math.exp(-4 * dt));
    if (Math.hypot(N.dpos.x - ox, N.dpos.z - oz) / Math.max(dt, 1e-3) > 0.2) N.dh = lerpAngle(N.dh, Math.atan2(N.dpos.x - ox, N.dpos.z - oz), 1 - Math.exp(-8 * dt));
    const o = N.o; o.x = N.pos.x; o.z = N.pos.z; o.h = N.h; o.dx = N.dpos.x; o.dz = N.dpos.z; o.dh = N.dh;
    // 실루엣: 가까이 있을 때만 만들고 그린다 (다른 보호자 실루엣과 같은 모양·동작)
    const near = Math.min(Math.hypot(N.pos.x - camera.position.x, N.pos.z - camera.position.z), Math.hypot(N.pos.x - owner.pos.x, N.pos.z - owner.pos.z));
    const vis = !cafe.inside && near < NPC_SEE;
    let P = null;
    if (N.om && vis) { P = npcProto(N.om); if (P.failed) { N.om = null; P = null; } }
    if (N.om && (!P || !P.ready)) { if (N.gh) N.gh.man.visible = N.gh.pet.visible = false; continue; }   // 남녀 모델을 읽는 중
    o.proto = P;
    if (N.gh && !N.gh.skinned && (P || owner.proto)) npcGhostDrop(N);  // 모델을 읽기 전에 만든 단순한 모양은 사람 모양으로 바꾼다
    if (!N.gh && vis) N.gh = makeGhost(o);
    if (!N.gh) continue;
    N.gh.man.visible = N.gh.pet.visible = vis;
    if (vis) ghostStep(N.gh, dt, k3);
  }
}

const clock = new THREE.Clock();
let elapsed = 0;
/* 벤치 표시: 가까운 벤치에만 띄우고 살짝 오르내리게 한다 */
function updateRestSigns(t) {
  const go = game.running && !cafe.inside;          // 첫 화면(대기 중)과 카페 안에서는 표시를 숨긴다
  if (shop.markIn) {                                 // 애견상점 문 앞 초록 표시 (카페와 같다): 가까워지면 알려 준다
    const d = Math.hypot(shop.site.doorX - owner.pos.x, shop.site.doorZ - owner.pos.z);
    cafeMarkShow(shop.markIn, !cafe.inside);
    if (!cafe.inside && d < 140) cafeMarkAnim(shop.markIn, t);
    if (go && !shop.told && d < 17) { shop.told = true; toast((SHOP.name || '애견상점') + '이 보여요. 문 앞 초록 표시에 서면 들어갈 수 있어요.'); }
  }
  if (vet.markIn) {                                  // 동물병원 문 앞 초록 표시
    const d = Math.hypot(vet.site.doorX - owner.pos.x, vet.site.doorZ - owner.pos.z);
    cafeMarkShow(vet.markIn, !cafe.inside);
    if (!cafe.inside && d < 140) cafeMarkAnim(vet.markIn, t);
    if (go && !vet.told && d < 18) { vet.told = true; toast((VET.name || '동물병원') + '이 보여요. 들어가면 AI 수의사 선생님과 상담할 수 있어요.'); }
  }
  for (let i = 0; i < benches.length; i++) {
    const b = benches[i];
    if (!b.sign) continue;
    const d = Math.hypot(b.x - owner.pos.x, b.z - owner.pos.z), near = go && d < 16;
    b.sign.visible = near && !(owner.sitting && owner.bench === b);
    if (near) {
      b.sign.position.y = b.signY + Math.sin(t * 1.8 + i) * 0.045;
      b.sign.material.opacity = d > 13 ? (16 - d) / 3 * 0.6 : (d <= SIT_NEAR ? 0.98 : 0.6);   // 앉을 수 있는 거리에 들어오면 또렷해진다
    }
  }
}
let halted = false;                                                // 배경 코스를 바꿀 때 그림을 멈추는 깃발
/* 배경을 바꾸는 중이라고 덮개를 다시 덮는다 (바로 보이지 않으면 바뀌지 않은 것처럼 보인다) */
function prepShow(title, sub) {
  halted = true;                                                  // 먼저 그림을 멈춘다 (저장 응답과 새 화면이 늦지 않게)
  if (!prepEl) return;
  const t = prepEl.querySelector('.prep-t'), b = prepEl.querySelector('.prep-s');
  if (t) t.textContent = title || '화면 준비 중';
  if (b) b.textContent = sub || '잠시만 기다려 주세요';
  prepState.gone = true;                                          // updatePrep 이 다시 열지 않게 한다
  prepEl.style.display = '';
  prepEl.classList.remove('off');
  if (prepBarEl) {
    prepBarEl.style.transition = 'none'; prepBarEl.style.width = '0%';
    requestAnimationFrame(() => { prepBarEl.style.transition = 'width 2.6s ease-out'; prepBarEl.style.width = '82%'; });
  }
}
function prepBack() {
  if (halted) { halted = false; requestAnimationFrame(frame); }    // 저장이 안 됐으면 그림을 다시 돌린다
  if (prepEl) { prepEl.classList.add('off'); setTimeout(() => { prepEl.style.display = 'none'; }, 460); }
}
/* 세상을 새로 지어야 할 때: 그림을 멈추고(= 주 작업줄을 비우고) 화면을 다시 연다 */
function hardReload() { halted = true; setTimeout(() => { location.reload(); }, 30); }

/* 화면 준비 중: 모델을 다 읽고 첫 장면을 그릴 때까지 덮어 두고 상태바를 채운다 */
function updatePrep(dt) {
  if (prepState.gone) return;
  prepState.t += dt; prepState.frames++;
  const wall = (performance.now() - prepState.t0) / 1000;
  if (!prepState.anim) {                                         // 막대는 CSS 로 스스로 움직인다
    prepState.anim = true;                                       // (자바스크립트가 바빠도 멈춰 보이지 않게)
    prepBarEl.style.transition = 'width 16s cubic-bezier(.05,.72,.3,1)';
    requestAnimationFrame(() => { prepBarEl.style.width = '93%'; });
  }
  // 강아지와 보호자가 들어오면 연다 (나무·건물 같은 꾸밈은 뒤에서 들어온다). 너무 오래 걸리면 그냥 연다
  const ess = prepState.need === 0 ? (prepState.done || (!prepState.total && wall > 1.6)) : prepState.got >= prepState.need;
  const ready = (ess && prepState.frames > 2 && wall > 0.8) || wall > 20;
  if (!ready) return;
  prepState.gone = true;
  prepBarEl.style.transition = 'width .3s ease-out';
  prepBarEl.style.width = '100%';
  setTimeout(() => {
    prepEl.classList.add('off');
    setTimeout(() => { prepEl.style.display = 'none'; }, 460);
  }, 200);
}

function frame() {
  if (halted) return;                                            // 배경을 바꾸는 중이면 그림을 멈춘다
  requestAnimationFrame(frame);
  const dt = Math.min(clock.getDelta(), 0.05);
  elapsed += dt;
  if (game.running) {
    game.time += dt;
    game.happiness = clamp(game.happiness - 0.04 * dt, 0, 100);
    updateOwner(dt);
    if (cafe.inside) cafeTick(dt);                              // 애견카페 안: 목줄 없이 자유 놀이
    else { if (!DBG.dog) updateDog(dt); updateBall(dt); if (cafe.on) cafeTick(dt); }
    updateHud(dt);
  } else {
    owner.speed = 0; dog.speed = 0;
    if (dragId === null) cam.yaw += dt * 0.09;   // 대기 화면에서는 천천히 회전
    heroView();
  }
  animateOwner(dt, elapsed);
  animateDog(dt, elapsed);
  updateLeash();
  updateGhosts(dt);
  npcTick(dt, elapsed);                                          // 산책길의 가상 보호자
  for (let i = 0; i < treats.length; i++) {
    const t = treats[i];
    t.mesh.rotation.y = elapsed * 1.6 + t.spin;
    t.mesh.position.y = 0.35 + Math.sin(elapsed * 2.2 + t.spin) * 0.07;
    const td = Math.hypot(t.x - owner.pos.x, t.z - owner.pos.z), tnear = game.running && !cafe.inside && td < 13;
    t.sign.visible = tnear;
    if (tnear) {
      t.sign.position.y = t.signY + Math.sin(elapsed * 2.2 + t.spin) * 0.07;
      t.sign.material.opacity = td > 10 ? (13 - td) / 3 : 0.95;
    }
  }
  giftsTick(dt);
  updateAmbient(dt);
  updatePrep(dt);
  updateRestSigns(elapsed);
  cafeDraw(dt, elapsed);
  waterUniforms.uTime.value = elapsed;
  updateSea(elapsed);
  ambientVolume();
  birdsTick(dt);
  updateCamera(dt, false);
  natureTick();                                                  // 카메라 둘레의 나무·풀만 알맞은 모양으로 고른다
  renderer.render(scene, camera);
}
frame();

/* 머리글 [강아지와 함께하기] 의 [애견상점] [쇼핑몰] [애견카페] [동물병원]: 산책을 시작하고 바로 연다 (index.php?open=...) */
function openFeature(k) {
  const go = () => {
    if (!game.running || cafe.inside || shop.open || vet.open) return;
    if (k === 'shop') shopOpen(0, 'point'); else if (k === 'mall') shopOpen(0, 'mall'); else if (k === 'cafe') cafeEnter(); else if (k === 'vet') vetEnter();
    else if (k === 'music' && window.dwWalkMusic) window.dwWalkMusic.resume();     // 음악방에서 [산책하면서 듣기] 로 왔을 때
  };
  if (game.running) { go(); return; }
  const b = $('btnStart');
  if (!b || b.disabled) { setTimeout(() => openFeature(k), 400); return; }
  b.click(); setTimeout(go, 900);
}
/* 산책 중에 배경 코스 바꾸기: 위쪽 배너를 누르면 코스 목록이 뜬다. 고르면 세상을 새로 짓고 바로 이어서 걷는다 */
(() => {
  const sel = document.querySelector('#pickField select[name=course]'), ban = $('hudNext'), L = $('courseAsk');
  if (!sel || !ban || !L || sel.options.length < 2) return;
  ban.classList.add('can-pick'); ban.setAttribute('role', 'button'); ban.setAttribute('tabindex', '0'); ban.title = '산책길 바꾸기';
  const list = $('courseAskList');
  const close = () => L.classList.add('hidden');
  const open = () => {
    if (!game.running || cafe.inside || shop.open || vet.open) return;
    const cur = sel.getAttribute('data-cur');
    list.innerHTML = '';
    [...sel.options].forEach((o) => {
      const b = document.createElement('button'); b.type = 'button'; b.textContent = o.textContent.trim();
      if (o.value === cur) { b.className = 'on'; b.setAttribute('aria-current', 'true'); }
      b.addEventListener('click', () => {
        if (o.value === cur) { close(); return; }
        close();
        try { sessionStorage.setItem('dw_resume', '1'); } catch (e) { /* 못 남겨도 코스는 바뀐다 (첫 화면에서 다시 시작) */ }
        sel.value = o.value;
        prepShow('산책길을 바꾸고 있습니다', o.textContent.trim() + ' 코스를 새로 짓는 중이에요');
        savePref({ course: o.value }, true);
      });
      list.appendChild(b);
    });
    L.classList.remove('hidden');
    const on = list.querySelector('.on'); if (on) on.focus();
  };
  ban.addEventListener('click', open);
  ban.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
  $('courseAskClose').addEventListener('click', close);
  L.addEventListener('click', (e) => { if (e.target === L) close(); });
  window.addEventListener('keydown', (e) => {
    if (L.classList.contains('hidden')) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); }
    e.stopPropagation();                                          // 고르는 동안에는 걷기 키가 먹지 않게
  }, true);
})();
(() => {
  let resume = false;
  try { resume = sessionStorage.getItem('dw_resume') === '1'; sessionStorage.removeItem('dw_resume'); } catch (e) { /* 없으면 첫 화면 */ }
  if (resume) openFeature('walk');                               // 산책 중에 코스를 바꿨으면 새 코스에서 바로 이어 걷는다
  const k = new URLSearchParams(location.search).get('open');
  if (k && /^(shop|mall|cafe|vet|music)$/.test(k)) { try { history.replaceState(null, '', location.pathname); } catch (e) { /* 주소를 못 바꿔도 연다 */ } openFeature(k); }
  document.addEventListener('click', (e) => {                    // 이 화면에서 누르면 새로 고치지 않고 바로 연다
    const a = e.target.closest('a[data-open]'); if (!a) return;
    e.preventDefault();
    const m = document.getElementById('fmenu'); if (m) m.classList.remove('open');
    openFeature(a.getAttribute('data-open'));
  });
})();

// 자동 점검/디버깅용
window.__dogwalk = { bakeAllTextures, soundQuiet, npcs, vet, vetOpen, vetClose, vetSay, vetAsk, scene, camera, game, owner, dog, keys, cam, camTarget, ball, throwBall, doAction, endWalk, setAuto, sound, bark, doTrick, dbg: DBG, ghosts, benches, treats, billboards, wearSet, wearClear, wearDebug, WORN, shop, shopOpen, shopClose, swapModel, CFG, world: WORLD, amb: AMB, giveWater, cafe, cafeEnter, cafeLeave, currentAction, chatLine, freeNext, CAFE_Z };
