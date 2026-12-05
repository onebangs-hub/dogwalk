/* 강아지 옷(조끼): 강아지마다 몸에 맞춘 조끼 모양(assets/models/vest/<강아지>.glb)을 강아지 뼈대에 그대로 붙이고,
   무늬(이미지)·색만 바꿔 끼운다. 옷 한 벌을 올리면 모든 강아지가 같은 무늬로 입는다.
   게임(game.js)과 관리자 미리보기(admin/shop.php)가 같이 쓴다. */
import * as THREE from 'three';
import { gltfLoader } from './gltf.js';                     // GLB 읽기 (Draco 압축 모델 포함)

const shapes = new Map();                                   // 조끼 모양 파일 주소 -> Promise
let ANISO = 4;
export function setAnisotropy(n) { ANISO = Math.max(1, n | 0); }

/* 조끼 모양 파일(조끼 + 뼈대)을 읽는다. 같은 파일은 한 번만 읽는다 */
export function loadShape(url) {
  if (shapes.has(url)) return shapes.get(url);
  const p = new Promise((res, rej) => {
    gltfLoader().load(url, (g) => {
      let sm = null;
      g.scene.traverse((o) => { if (o.isSkinnedMesh && !sm) sm = o; });
      if (!sm) { rej(new Error('조끼 모양에 몸통이 없습니다')); return; }
      const uv = sm.geometry.attributes.uv;
      let vmin = 1e9, vmax = -1e9;
      for (let i = 0; i < uv.count; i++) { const v = uv.getY(i); if (v < vmin) vmin = v; if (v > vmax) vmax = v; }
      res({ geo: sm.geometry, names: sm.skeleton.bones.map((b) => b.name), vmin: vmin, vmax: vmax });
    }, undefined, rej);
  });
  p.catch(() => shapes.delete(url));
  shapes.set(url, p);
  return p;
}

/* 옷 설정: { mode: 'tile' | 'print' | 'solid', tex: 이미지 주소, color: '#rrggbb', rep: 타일 수, size: 프린트 크기(%), pos: 프린트 위치(%) } */
export function cleanGarment(g) {
  g = g || {};
  const mode = g.mode === 'print' || g.mode === 'solid' ? g.mode : 'tile';
  const col = /^#[0-9a-f]{6}$/i.test(g.color || '') ? g.color : '#f3ede4';
  return { mode: mode, tex: g.tex || '', color: col, rep: Math.min(24, Math.max(1, +g.rep || 5)), size: Math.min(90, Math.max(8, +g.size || 34)), pos: Math.min(100, Math.max(0, g.pos === undefined || g.pos === '' ? 40 : +g.pos)) };
}

function loadImage(url) {
  return new Promise((res) => {
    const im = new Image();
    im.crossOrigin = 'anonymous';
    im.onload = () => res(im);
    im.onerror = () => res(null);
    im.src = url;
  });
}

/* 그림의 평균 색 (테두리 천 색을 정할 때 쓴다) */
function averageColor(im) {
  try {
    const c = document.createElement('canvas'); c.width = c.height = 8;
    const x = c.getContext('2d'); x.drawImage(im, 0, 0, 8, 8);
    const d = x.getImageData(0, 0, 8, 8).data;
    let r = 0, g = 0, b = 0, n = 0;
    for (let i = 0; i < d.length; i += 4) { if (d[i + 3] < 128) continue; r += d[i]; g += d[i + 1]; b += d[i + 2]; n++; }
    if (!n) return null;
    return new THREE.Color().setRGB(r / n / 255, g / n / 255, b / n / 255, THREE.SRGBColorSpace);
  } catch (e) { return null; }
}

/* 몸에 두를 무늬 그림. u = 둘레(등줄기가 0.5, 이음매는 배 아래), v = 길이/둘레 (그래서 타일이 정사각으로 보인다)
   res: 그림 한 장(프린트)을 굽는 정사각 크기. 게임은 2048, 한꺼번에 여러 마리를 그리는 관리자 목록은 1024 */
export async function garmentTexture(g, shape, res) {
  g = cleanGarment(g);
  if (g.mode === 'solid' || !g.tex) return null;
  const im = await loadImage(g.tex);
  if (!im) return null;
  let tex;
  if (g.mode === 'tile') {
    tex = new THREE.Texture(im);
    tex.repeat.set(g.rep, g.rep);
    tex.userData.avg = averageColor(im);
  } else {                                                    // 프린트: 바탕색 위에 그림 한 장을 등 가운데에 놓는다
    const S = res || 2048, c = document.createElement('canvas');
    c.width = c.height = S;
    const x = c.getContext('2d');
    x.fillStyle = g.color; x.fillRect(0, 0, S, S);
    const vmin = shape ? shape.vmin : 0.3, vmax = shape ? shape.vmax : 1;            // 조끼가 쓰는 세로 범위 (머리쪽이 작은 값)
    const dw = S * g.size / 100, dh = dw * (im.naturalHeight || im.height) / (im.naturalWidth || im.width);
    const cy = (vmin + (vmax - vmin) * g.pos / 100) * S;
    x.imageSmoothingQuality = 'high';
    x.drawImage(im, S * 0.5 - dw / 2, cy - dh / 2, dw, dh);
    tex = new THREE.CanvasTexture(c);
  }
  tex.colorSpace = THREE.SRGBColorSpace; tex.flipY = false; tex.anisotropy = ANISO;
  tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
  tex.needsUpdate = true;
  return tex;
}

/* 천의 결: 아주 가는 평직 무늬의 요철 지도 (한 번만 만들어 모든 조끼가 나눠 쓴다) */
let WEAVE = null;
function weaveNormal() {
  if (WEAVE) return WEAVE;
  const N = 128, cell = 8, h = new Float32Array(N * N);
  let seed = 7; const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
  for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) {
    const cx = (x / cell) | 0, cy = (y / cell) | 0, fx = (x % cell) / cell, fy = (y % cell) / cell;
    h[y * N + x] = ((cx + cy) & 1 ? Math.sin(Math.PI * fx) : Math.sin(Math.PI * fy)) * 0.5 + rnd() * 0.12;
  }
  const c = document.createElement('canvas'); c.width = c.height = N;
  const x2 = c.getContext('2d'), img = x2.createImageData(N, N), K = 1.6;
  const H = (x, y) => h[((y + N) % N) * N + ((x + N) % N)];
  for (let y = 0; y < N; y++) for (let x = 0; x < N; x++) {
    const dx = (H(x + 1, y) - H(x - 1, y)) * K, dy = (H(x, y + 1) - H(x, y - 1)) * K, l = Math.hypot(dx, dy, 1), i = (y * N + x) * 4;
    img.data[i] = (-dx / l * 0.5 + 0.5) * 255; img.data[i + 1] = (-dy / l * 0.5 + 0.5) * 255; img.data[i + 2] = (1 / l * 0.5 + 0.5) * 255; img.data[i + 3] = 255;
  }
  x2.putImageData(img, 0, 0);
  WEAVE = new THREE.CanvasTexture(c);
  WEAVE.wrapS = WEAVE.wrapT = THREE.RepeatWrapping; WEAVE.repeat.set(70, 70); WEAVE.anisotropy = ANISO;
  return WEAVE;
}

/* 테두리(파이핑) 천 색: 바탕보다 살짝 밝게 (아주 밝은 천은 살짝 어둡게) */
function pipeColor(base) {
  const hsl = {}; base.getHSL(hsl);
  const c = base.clone();
  if (hsl.l > 0.8) c.offsetHSL(0, 0, -0.1); else c.lerp(new THREE.Color(1, 1, 1), 0.24);
  return c;
}

export function garmentMaterial(g, tex) {
  g = cleanGarment(g);
  const base = tex && tex.userData && tex.userData.avg ? tex.userData.avg.clone() : new THREE.Color(g.color);
  const pipe = pipeColor(base);
  const m = new THREE.MeshPhysicalMaterial({
    map: tex || null, color: tex ? 0xffffff : new THREE.Color(g.color), roughness: 0.92, metalness: 0,
    sheen: 0.6, sheenRoughness: 0.75, sheenColor: new THREE.Color(0xffffff).lerp(base, 0.35),
    normalMap: weaveNormal(), normalScale: new THREE.Vector2(0.45, 0.45)
  });
  m.name = 'vest';
  m.userData.dark = true;                                      // 털 색 물들이기(applyDogTint)가 건드리지 않게 한다
  m.userData.baseColor = m.color.clone(); m.userData.avg = new THREE.Color(1, 1, 1);
  m.userData.pipe = pipe;
  /* 테두리 정점(_pipe=1)은 무늬 대신 테두리 천 색으로 칠한다 */
  m.onBeforeCompile = (sh) => {
    sh.uniforms.uPipe = { value: pipe };
    sh.vertexShader = sh.vertexShader.replace('#include <common>', '#include <common>\nattribute float _pipe;\nvarying float vPipe;')
      .replace('#include <begin_vertex>', '#include <begin_vertex>\nvPipe = _pipe;');
    sh.fragmentShader = sh.fragmentShader.replace('#include <common>', '#include <common>\nvarying float vPipe;\nuniform vec3 uPipe;')
      .replace('#include <map_fragment>', '#include <map_fragment>\ndiffuseColor.rgb = mix(diffuseColor.rgb, uPipe, vPipe);');
  };
  m.customProgramCacheKey = () => 'dogvest-pipe';
  return m;
}

/* 강아지 뼈대에 붙인 조끼를 만든다. root: 강아지 모델(아무 상위 그룹) */
export function dogBody(root) {
  let dm = null, best = 0;
  root.traverse((o) => {
    if (!o.isSkinnedMesh || o.userData.outline || o.userData.vest) return;
    const n = o.geometry.attributes.position.count;
    if (n > best) { best = n; dm = o; }
  });
  return dm;
}

export function attach(root, shape, material) {
  const dm = dogBody(root);
  if (!dm || !dm.skeleton) return null;
  const idx = new Map();
  dm.skeleton.bones.forEach((b, i) => idx.set(b.name, i));
  const geo = shape.geo.clone();
  const src = geo.attributes.skinIndex, sw = geo.attributes.skinWeight;
  const ji = new Uint16Array(src.array.length), wt = new Float32Array(sw.array.length);
  let lost = 0;
  for (let i = 0; i < ji.length; i++) {
    const k = idx.get(shape.names[src.array[i]]);
    if (k === undefined) { ji[i] = 0; wt[i] = 0; lost++; } else { ji[i] = k; wt[i] = sw.array[i]; }
  }
  if (lost) {                                                  // 이 강아지 뼈대에 없는 뼈에 걸린 가중치는 버리고 나머지를 다시 맞춘다
    for (let v = 0; v < wt.length; v += 4) {
      const s = wt[v] + wt[v + 1] + wt[v + 2] + wt[v + 3];
      if (s > 0) { for (let j = 0; j < 4; j++) wt[v + j] /= s; } else { wt[v] = 1; }
    }
    console.warn('조끼: 이 강아지에 없는 뼈 ' + lost + '곳');
  }
  geo.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(ji, 4));
  geo.setAttribute('skinWeight', new THREE.Float32BufferAttribute(wt, 4));
  const sm = new THREE.SkinnedMesh(geo, material);
  sm.name = 'dogvest'; sm.frustumCulled = false; sm.castShadow = true;
  sm.position.copy(dm.position); sm.quaternion.copy(dm.quaternion); sm.scale.copy(dm.scale);
  dm.parent.add(sm);
  sm.updateMatrixWorld(true);
  sm.bind(dm.skeleton, dm.bindMatrix);
  sm.bindMode = dm.bindMode;
  sm.userData.vest = true; sm.userData.dogBody = dm;
  return sm;
}

/* 붙인 조끼의 무늬만 바꾼다 (관리자 미리보기) */
export async function restyle(sm, shape, g) {
  const old = sm.material, tex = await garmentTexture(g, shape);
  sm.material = garmentMaterial(g, tex);
  if (old) { if (old.map) old.map.dispose(); old.dispose(); }
}

export function remove(sm) {
  if (!sm) return;
  sm.removeFromParent();
  sm.traverse((o) => {
    if (o.geometry) o.geometry.dispose();
    [].concat(o.material || []).forEach((m) => { if (m.map) m.map.dispose(); m.dispose(); });
  });
}
