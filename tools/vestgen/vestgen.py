"""강아지 몸에 맞춘 조끼(탱크톱 모양) 만들기 — 도그워크 dogvest.js 용 GLB 생성기
   정규 좌표계: s = 앞쪽(머리 방향), h = 위쪽, w = 왼쪽.
   조끼는 몸통 둘레(θ, 등=0, 배=±π) × 몸 길이(s) 격자 위의 매끈한 곡면이고, 목선·뒷단·팔구멍은 격자 위의 암시적 함수로 오려 낸다."""
import re, numpy as np, math, json, struct
from scipy.ndimage import gaussian_filter, maximum_filter
from scipy.spatial import cKDTree
from dogframe import *

TAU = 2 * math.pi

def smax(a, b, k):
    """부드러운 max (모서리를 둥글게)"""
    h = np.clip(0.5 + 0.5 * (a - b) / k, 0, 1)
    return a * h + b * (1 - h) + k * h * (1 - h)

def upper_hull_cols(arr):
    """각 열(θ)마다 s 방향 위쪽 볼록 껍질(천막처럼 팽팽하게 이은 선)"""
    NS, NT = arr.shape
    out = np.empty_like(arr)
    x = np.arange(NS, dtype=float)
    for j in range(NT):
        y = arr[:, j]; hull = []
        for i in range(NS):
            while len(hull) >= 2:
                (x1, y1), (x2, y2) = hull[-2], hull[-1]
                if (y2 - y1) * (x[i] - x1) <= (y[i] - y1) * (x2 - x1): hull.pop()
                else: break
            hull.append((x[i], y[i]))
        hx = [h[0] for h in hull]; hy = [h[1] for h in hull]
        out[:, j] = np.interp(x, hx, hy)
    return out

def smooth_periodic(arr, sig_s, sig_t):
    """arr[NS, NT] : s 방향은 가장자리 반사, θ 방향은 이어 붙여서 부드럽게"""
    return gaussian_filter(arr, sigma=(sig_s, sig_t), mode=('nearest', 'wrap'))

def fill_nan(arr):
    """빈 칸을 이웃으로 채운다 (θ 방향 주기, s 방향 선형)"""
    out = arr.copy()
    NS, NT = out.shape
    # θ 방향
    for i in range(NS):
        row = out[i]; ok = np.isfinite(row)
        if ok.sum() == 0: continue
        if ok.sum() < NT:
            x = np.arange(NT); xx = np.concatenate([x[ok] - NT, x[ok], x[ok] + NT]); yy = np.tile(row[ok], 3)
            out[i] = np.interp(x, xx, yy)
    # 아직 비어 있는 줄은 s 방향으로
    bad = ~np.isfinite(out).all(1)
    if bad.any():
        good = np.where(~bad)[0]
        for j in range(NT):
            out[bad, j] = np.interp(np.where(bad)[0], good, out[good, j])
    return out

class Dog:
    def __init__(self, nm):
        self.nm = nm
        d = load_dog(nm); self.d = d
        self.f, self.u, self.l = frame(d)
        self.C = to_canon(d['body']['pos'], self.f, self.u, self.l)
        self.joints = d['body']['joints']; self.weights = d['body']['weights']
        self.jnames = d['jnames']

def ring_model(dog, s_lo, s_hi, mid_lo, mid_hi, band=0.01):
    """몸통 한가운데(다리 없는 구간) 단면에서 중심선과 반지름 추세를 구한다"""
    C = dog.C
    rows = []
    for s in np.linspace(mid_lo, mid_hi, 11):
        m = np.abs(C[:, 0] - s) < band
        h = C[m, 1]; w = C[m, 2]
        rows.append([s, (np.percentile(h, 3) + np.percentile(h, 97)) / 2, (np.percentile(h, 97) - np.percentile(h, 3)) / 2,
                     (np.percentile(w, 3) + np.percentile(w, 97)) / 2, (np.percentile(w, 97) - np.percentile(w, 3)) / 2])
    R = np.array(rows)
    s_ref = R[:, 0].mean()
    fit = lambda y: np.polyfit(R[:, 0] - s_ref, y, 1)
    pc, pw, pa, pb = fit(R[:, 1]), fit(R[:, 3]), fit(R[:, 2]), fit(R[:, 4])
    def cen(s): return np.polyval(pc, s - s_ref), np.polyval(pw, s - s_ref)
    def rad(s):
        a = np.polyval(pa, s - s_ref); b = np.polyval(pb, s - s_ref)
        return np.clip(a, 0.9 * R[:, 2].min(), 1.12 * R[:, 2].max()), np.clip(b, 0.9 * R[:, 4].min(), 1.12 * R[:, 4].max())
    return cen, rad, R

def envelope(dog, ss, th, cen, rad, n_exp=2.3, cap=1.35, dth=0.07, ds=None):
    """각 (s,θ) 에서 털 겉면의 바깥 반지름(최대값)을 모은다. 다리·머리처럼 멀리 있는 점은 cap 배수로 걸러 낸다"""
    C = dog.C
    NS, NT = len(ss), len(th)
    ds = ds or (ss[1] - ss[0])
    ctr_h, ctr_w = cen(C[:, 0]); 
    dh = C[:, 1] - ctr_h; dw = C[:, 2] - ctr_w
    rho = np.hypot(dh, dw); phi = np.arctan2(dw, dh)             # φ=0 이 위쪽, + 는 왼쪽
    # 이 점이 속한 슬라이스에서의 기준(모델) 반지름
    a, b = rad(C[:, 0])
    ref = 1.0 / np.sqrt((np.cos(phi) / a) ** 2 + (np.sin(phi) / b) ** 2)   # 타원 반지름
    keep = (rho < cap * ref) & (rho > 0.45 * ref) & (C[:, 0] >= ss[0] - ds) & (C[:, 0] <= ss[-1] + ds)
    si = np.clip(np.round((C[:, 0] - ss[0]) / (ss[1] - ss[0])).astype(int), 0, NS - 1)
    tj = np.round((phi + math.pi) / (TAU / NT)).astype(int) % NT
    env = np.full((NS, NT), -1.0)
    np.maximum.at(env, (si[keep], tj[keep]), rho[keep])
    env[env < 0] = np.nan
    return env


def fourier3(T, L, B):
    a2 = (T + B - 2 * L) / 4.0; a0 = L + a2; a1 = (T - B) / 2.0
    return lambda phi: a0 + a1 * np.cos(phi) + a2 * np.cos(2 * phi)

class Surface:
    """(s, φ) -> 3D (정규 좌표 s,h,w). r 은 격자값을 3차 보간한다"""
    def __init__(self, ss, th, r, cen):
        from scipy.ndimage import map_coordinates
        self.mc = map_coordinates
        self.ss, self.th, self.cen = ss, th, cen
        self.NS, self.NT = len(ss), len(th)
        self.ds = ss[1] - ss[0]; self.dt = th[1] - th[0]
        self.pad = 4
        self.rp = np.concatenate([r[:, -self.pad:], r, r[:, :self.pad]], 1)

    def rad(self, s, phi):
        x = (np.asarray(s) - self.ss[0]) / self.ds
        y = (((np.asarray(phi) - self.th[0]) / self.dt) % self.NT) + self.pad
        x = np.clip(x, 0, self.NS - 1)
        return self.mc(self.rp, [np.atleast_1d(x), np.atleast_1d(y)], order=3, mode='nearest')

    def pos(self, s, phi):
        s = np.atleast_1d(np.asarray(s, float)); phi = np.atleast_1d(np.asarray(phi, float))
        r = self.rad(s, phi)
        hc, wc = self.cen(s)
        return np.stack([s, hc + r * np.cos(phi), wc + r * np.sin(phi)], 1)

    def normal(self, s, phi):
        s = np.atleast_1d(np.asarray(s, float)); phi = np.atleast_1d(np.asarray(phi, float))
        e1, e2 = self.ds * 0.5, self.dt * 0.5
        ps = self.pos(s + e1, phi) - self.pos(s - e1, phi)
        pp = self.pos(s, phi + e2) - self.pos(s, phi - e2)
        n = np.cross(pp, ps)                # φ 방향 × s 방향 = 바깥쪽 ((f,u,l) 오른손계, 등에서 l × f = u)
        n /= np.linalg.norm(n, axis=1, keepdims=True) + 1e-12
        return n

def march(phi_vals, NS, NT1):
    """phi_vals[NS, NT1] (<0 이 조끼 안). 격자 위 삼각형을 암시적 함수의 0선에서 잘라 낸다.
       반환: 정점 파라미터 목록 (i, j 또는 컷 정점), 삼각형 목록. 정점 키는 ('g', i, j) 또는 ('e', 키a, 키b)"""
    verts = {}; plist = []
    def vid(key, par):
        k = verts.get(key)
        if k is None:
            k = len(plist); verts[key] = k; plist.append(par)
        return k
    def gv(i, j): return vid(('g', i, j), (float(i), float(j)))
    def cut(a, b, pa, pb, fa, fb):                       # a: 안쪽(<0), b: 바깥쪽
        t = fa / (fa - fb)
        key = ('e',) + tuple(sorted([a, b]))
        return vid(key, (pa[0] + (pb[0] - pa[0]) * t, pa[1] + (pb[1] - pa[1]) * t))
    tris = []
    for i in range(NS - 1):
        for j in range(NT1 - 1):
            c = [(i, j), (i + 1, j), (i + 1, j + 1), (i, j + 1)]
            f = [phi_vals[a, b] for a, b in c]
            for tri in ((0, 1, 2), (0, 2, 3)):
                idx = list(tri); fv = [f[k] for k in idx]; cs = [c[k] for k in idx]
                ins = [fv[k] < 0 for k in range(3)]
                n = sum(ins)
                if n == 0: continue
                if n == 3:
                    tris.append([gv(*cs[0]), gv(*cs[1]), gv(*cs[2])]); continue
                # 순환 순서를 유지하면서 처리
                if n == 1:
                    k = ins.index(True)
                    P, X, Y = cs[k], cs[(k + 1) % 3], cs[(k + 2) % 3]
                    fP, fX, fY = fv[k], fv[(k + 1) % 3], fv[(k + 2) % 3]
                    a = gv(*P)
                    bX = cut(('g',) + P, ('g',) + X, P, X, fP, fX)
                    bY = cut(('g',) + P, ('g',) + Y, P, Y, fP, fY)
                    tris.append([a, bX, bY])
                else:
                    k = ins.index(False)                  # 바깥에 있는 하나
                    X, P, Q = cs[k], cs[(k + 1) % 3], cs[(k + 2) % 3]
                    fX, fP, fQ = fv[k], fv[(k + 1) % 3], fv[(k + 2) % 3]
                    p = gv(*P); q = gv(*Q)
                    cP = cut(('g',) + P, ('g',) + X, P, X, fP, fX)
                    cQ = cut(('g',) + Q, ('g',) + X, Q, X, fQ, fX)
                    tris.append([p, q, cQ]); tris.append([p, cQ, cP])
    return verts, np.array(plist), np.array(tris, dtype=np.int64)


def fold_field(ss, th, cfg, neck, rear, r, amp):
    """천이 접힌 듯한 부드러운 능선들을 (s, 둘레) 평면에 그려서 반지름에 더한다 (위로만 솟음)"""
    NS, NT = len(ss), len(th)
    Rm = float(np.mean(r))
    Lt = cfg.get('Lt', 0.5)
    S = np.broadcast_to(ss[:, None], (NS, NT))
    PH = np.broadcast_to(th[None, :], (NS, NT))
    AB = np.abs(PH) * Rm                                           # 등에서 잰 둘레 길이
    out = np.zeros((NS, NT))
    seed = cfg.get('seed', 3)
    sa, pa, ra, dp = (cfg['arms'][0] if cfg.get('arms') else (0, 120, 0.1, 30))
    arc_a = math.radians(pa) * Rm; rb = math.radians(dp) * Rm
    for side in (+1, -1):
        rng = np.random.RandomState(seed * 7 + (0 if side > 0 else 5))
        folds = []                                                  # (s0, a0, dir_s, dir_a, length, width, height)
        # (1) 목선에서 등 쪽으로 (어깨 주름)
        for ph0 in rng.uniform(0.15, 1.35, 4):
            beta = math.radians(rng.uniform(-8, 38))
            folds.append((float(neck(ph0)) - 0.012, ph0 * Rm, -math.cos(beta), math.sin(beta), rng.uniform(0.25, 0.45) * Lt, rng.uniform(0.032, 0.046) * Lt, rng.uniform(0.7, 1.0)))
        # (2) 팔구멍 둘레에서 바깥으로 퍼지는 주름
        for psi in np.radians(rng.uniform(95, 265, 4)):
            dsx, dax = math.cos(psi), math.sin(psi)
            folds.append((sa + ra * 1.02 * dsx, arc_a + rb * 1.02 * dax, dsx, dax * 0.8, rng.uniform(0.14, 0.26) * Lt, rng.uniform(0.028, 0.040) * Lt, rng.uniform(0.6, 1.0)))
        # (3) 뒷단 쪽 짧은 주름
        for ph0 in rng.uniform(0.3, 1.5, 3):
            beta = math.radians(rng.uniform(-30, 30))
            folds.append((float(rear(ph0)) + 0.01, ph0 * Rm, math.cos(beta), math.sin(beta), rng.uniform(0.10, 0.20) * Lt, rng.uniform(0.028, 0.040) * Lt, rng.uniform(0.5, 0.85)))
        F = np.zeros((NS, NT))
        for (s0, a0, ds_, da_, ln, wd, h) in folds:
            nrm = math.hypot(ds_, da_); ds_ /= nrm; da_ /= nrm
            x = S - s0; y = AB - a0
            along = x * ds_ + y * da_
            perp = -x * da_ + y * ds_
            t = np.clip(along / ln, 0, 1)
            prof = np.where((along > 0) & (along < ln), np.sin(math.pi * t) ** 0.8, 0.0)
            sig = wd * (0.7 + 0.8 * t)
            F = np.maximum(F, h * prof * np.exp(-(perp / sig) ** 2))
        msk = (np.sign(PH) == side) if side > 0 else (np.sign(PH) <= 0)
        out = out + np.where(msk, F, 0.0)
    fade = np.clip(np.abs(PH) / 0.35, 0, 1); fade = fade * fade * (3 - 2 * fade)       # 등 한가운데는 좌우가 갈라지지 않게
    out = out * fade
    # 작은 무작위 물결
    rng = np.random.RandomState(seed)
    ds_g = ss[1] - ss[0]; dt_g = TAU / NT
    f = gaussian_filter(rng.randn(NS, NT), sigma=(0.06 / ds_g, 0.5 / dt_g), mode=('nearest', 'wrap')); f /= f.std() + 1e-9
    out = out + 0.22 * (0.5 + 0.5 * np.tanh(f * 0.9))
    return amp * out


def build_fabric(dog, cfg, NS=96, NT=144, verbose=True):
    """조끼 천(겉감) 곡면과 오려 낸 삼각형 그물을 만든다"""
    neck = fourier3(*cfg['neck']); rear = fourier3(*cfg['rear'])
    s_lo = min(cfg['rear']) - cfg.get('pad', 0.03); s_hi = max(cfg['neck']) + cfg.get('pad', 0.03)
    ss = np.linspace(s_lo, s_hi, NS)
    th = -math.pi + np.arange(NT) * (TAU / NT)
    cen, rad, R = ring_model(dog, s_lo, s_hi, cfg['mid'][0], cfg['mid'][1])
    # 털 겉면 바깥 반지름
    env = envelope(dog, ss, th, cen, rad, n_exp=cfg.get('n_exp', 2.3), cap=cfg.get('cap', 1.35))
    # 타원 모델 반지름
    a, b = rad(ss)
    ell = 1.0 / np.sqrt((np.cos(th)[None, :] / a[:, None]) ** 2 + (np.sin(th)[None, :] / b[:, None]) ** 2)
    # 빈 칸 메우고 3x3 최대값으로 부풀린 뒤 부드럽게
    env_raw = np.where(np.isfinite(env), env, 0.0)                       # 털 정점이 실제로 닿은 곳의 값 (빈 칸은 0)
    env_raw = maximum_filter(env_raw, size=(3, 3), mode=('nearest', 'wrap'))
    env = fill_nan(env)
    env = maximum_filter(env, size=tuple(cfg.get('dil', (3, 5))), mode=('nearest', 'wrap'))
    env = smooth_periodic(env, cfg.get('sig_s', 2.2), cfg.get('sig_t', 3.0))
    lo = cfg.get('clip_lo', 0.97); hi = cfg.get('clip_hi', 1.30)
    r = np.clip(env, lo * ell, hi * ell)
    if cfg.get('close', 11) > 0:
        from scipy.ndimage import grey_closing
        rc = grey_closing(r, size=(int(cfg.get('close', 11)), 1), mode='nearest')
        cu = cfg.get('close_until', None)
        if cu is not None:                                     # 앞쪽(어깨·가슴)은 천막처럼 잇지 않고 몸을 그대로 따라간다
            t = np.clip((cu - ss) / 0.04, 0, 1); t = t * t * (3 - 2 * t)
            r = r + t[:, None] * (rc - r)
        else:
            r = rc
    r = smooth_periodic(r, 1.5, 2.0)
    r = r + cfg.get('margin', 0.010)
    # 털 끝이 천 밖으로 삐져나오지 않게: 털이 닿은 곳에서는 최소한의 여유(clear)만큼 위로 올린다 (살짝 부드럽게 두 번)
    clear = cfg.get('clear', 0.5) * cfg.get('margin', 0.010)
    ceil_ = np.where(env_raw > 0, np.minimum(env_raw, cfg.get('cap', 1.18) * ell) + clear, 0.0)
    r = np.maximum(r, ceil_)
    r = smooth_periodic(r, 1.0, 1.2)
    r = np.maximum(r, ceil_ * 0.995)
    # 뾰족하게 솟은 털 끝(cap 밖)이 천을 뚫지 않게: 조금 더 넉넉한 cap 으로 한 번 더 천장을 만든다 (팔구멍·목선 주변은 제외)
    cap2 = cfg.get('cap2', 1.0 + 1.25 * (cfg.get('cap', 1.18) - 1.0))
    env2 = envelope(dog, ss, th, cen, rad, n_exp=cfg.get('n_exp', 2.3), cap=cap2)
    e2 = np.where(np.isfinite(env2), env2, 0.0)
    e2 = maximum_filter(e2, size=(3, 3), mode=('nearest', 'wrap'))
    th1b = np.broadcast_to(th[None, :], e2.shape); Sb = np.broadcast_to(ss[:, None], e2.shape)
    okm = np.ones_like(e2, bool)
    for (sa_, pa_, ra_, dp_) in cfg.get('arms', []):
        ang_ = np.abs(th1b); arc_ = (ang_ - math.radians(pa_)) * float(np.mean(r))
        rb_ = math.radians(dp_) * float(np.mean(r))
        okm &= ~((((Sb - sa_) / (ra_ * 1.4)) ** 2 + (arc_ / (rb_ * 1.4)) ** 2) < 1)
    okm &= (Sb < neck(th1b) - 0.03) & (Sb > rear(th1b) + 0.012)
    ceil2 = np.where((e2 > 0) & okm, e2 + clear, 0.0)
    r = np.maximum(r, ceil2)
    r = smooth_periodic(r, 0.8, 1.0)
    r = np.maximum(r, ceil2 * 0.995)
    # 천 주름: (1) 목선→등, 팔구멍→뒤쪽으로 퍼지는 능선, 뒷단 쪽 짧은 능선 (2) 아주 낮은 무작위 물결
    amp = cfg.get('wrinkle', 0.0)
    if amp > 0:
        r = r + fold_field(ss, th, cfg, neck, rear, r, amp)
    surf = Surface(ss, th, r, cen)
    # 암시적 함수 (격자 정점마다): 조끼 안이 < 0
    th1 = np.concatenate([th, [th[0] + TAU]])
    r1 = np.concatenate([r, r[:, :1]], 1)
    S = np.broadcast_to(ss[:, None], r1.shape)
    PH = np.broadcast_to(th1[None, :], r1.shape)
    hc, wc = cen(ss)
    H = hc[:, None] + r1 * np.cos(PH)
    k = cfg.get('round', 0.012)
    f_neck = S - neck(PH)                 # >0 : 목선 앞쪽(바깥)
    f_rear = rear(PH) - S                 # >0 : 뒷단 뒤쪽(바깥)
    phi = smax(f_neck, f_rear, k)
    for (sa, pa, ra, dp) in cfg.get('arms', []):
        # 팔구멍: (s, |φ|) 타원. pa=구멍 가운데 각도(도), dp=각도 반폭(도), ra=s 반폭
        ang = np.abs(PH); ang = np.where(ang > math.pi, TAU - ang, ang)
        rr = r1 if False else r1
        arc = (ang - math.radians(pa)) * rr             # 둘레 방향 길이
        rb = math.radians(dp) * float(np.mean(r1))
        E = ((S - sa) / ra) ** 2 + (arc / rb) ** 2 - 1.0
        f_arm = -E * 0.5 * (ra + rb) * 0.5
        phi = smax(phi, f_arm, k)
    verts, par, tris = march(phi, NS, NT + 1)
    # 파라미터 -> (s, φ)
    sv = ss[0] + par[:, 0] * (ss[1] - ss[0])
    pv = th[0] + par[:, 1] * (TAU / NT)
    if verbose: print('  fabric verts', len(sv), 'tris', len(tris))
    return dict(surf=surf, sv=sv, pv=pv, tris=tris, verts=verts, par=par, cen=cen, rad=rad, ss=ss, th=th, r=r, ell=ell, R=R, neck=neck, rear=rear)


def canon_key(k, NT):
    if k[0] == 'g': return ('g', k[1], k[2] % NT)
    a, b = canon_key(k[1], NT), canon_key(k[2], NT)
    return ('e',) + tuple(sorted([a, b]))

def boundary_loops(fb, NT):
    """조끼 그물의 가장자리를 닫힌 고리들로 묶는다 (이음매 중복 정점은 같은 정점으로 본다).
       각 고리: [(s, φ(풀어 놓은 값))...], 감긴 횟수"""
    verts, par, tris = fb['verts'], fb['par'], fb['tris']
    inv = {v: k for k, v in verts.items()}
    cid = {}
    ids = {}
    cids = np.zeros(len(par), dtype=np.int64)
    for v in range(len(par)):
        ck = canon_key(inv[v], NT)
        if ck not in ids: ids[ck] = len(ids)
        cids[v] = ids[ck]
    from collections import defaultdict
    cnt = defaultdict(int); dirs = {}
    for t in tris:
        for a, b in ((0, 1), (1, 2), (2, 0)):
            ca, cb = int(cids[t[a]]), int(cids[t[b]])
            key = (min(ca, cb), max(ca, cb))
            cnt[key] += 1; dirs[(ca, cb)] = (t[a], t[b])
    bedges = {}
    for (ca, cb), (va, vb) in dirs.items():
        if cnt[(min(ca, cb), max(ca, cb))] == 1:
            bedges.setdefault(ca, []).append((cb, va, vb))
    loops = []; used = set()
    first_vertex = {}
    for ca, lst in bedges.items():
        for (cb, va, vb) in lst: first_vertex.setdefault(ca, va)
    for start in list(bedges.keys()):
        if start in used: continue
        seq = [start]; used.add(start)
        cur = start
        while True:
            nxt = bedges[cur][0][0]
            if nxt == start: break
            if nxt in used: break
            seq.append(nxt); used.add(nxt); cur = nxt
        loops.append(seq)
    out = []
    sv, pv = fb['sv'], fb['pv']
    for seq in loops:
        pts = []
        for c in seq:
            v = first_vertex[c]
            pts.append((sv[v], pv[v]))
        pts = np.array(pts)
        # φ 풀기
        ph = pts[:, 1].copy()
        for i in range(1, len(ph)):
            while ph[i] - ph[i - 1] > math.pi: ph[i] -= TAU
            while ph[i] - ph[i - 1] < -math.pi: ph[i] += TAU
        close = pts[0, 1] - ph[-1]
        close = (close + math.pi) % TAU - math.pi
        wind = int(round((ph[-1] + close - ph[0]) / TAU))
        out.append((np.stack([pts[:, 0], ph], 1), wind))
    return out

def resample_loop(surf, pts, wind, spacing, smooth=2.0):
    """고리를 같은 간격(3D 길이)으로 다시 찍고 매끈하게 한다 -> (s_k, φ_k)"""
    s, ph = pts[:, 0], pts[:, 1]
    s_e = np.append(s, s[0]); ph_e = np.append(ph, ph[0] + TAU * wind)
    P = surf.pos(s_e, ph_e)
    seg = np.linalg.norm(np.diff(P, axis=0), axis=1)
    cum = np.concatenate([[0], np.cumsum(seg)]); L = cum[-1]
    K = max(32, int(round(L / spacing)))
    t = np.linspace(0, L, K, endpoint=False)
    s_k = np.interp(t, cum, s_e); ph_k = np.interp(t, cum, ph_e)
    # 감긴 성분 빼고 원형으로 부드럽게
    trend = TAU * wind * (t / L)
    d = ph_k - trend
    from scipy.ndimage import gaussian_filter1d
    s_k = gaussian_filter1d(s_k, smooth, mode='wrap'); d = gaussian_filter1d(d, smooth, mode='wrap')
    return s_k, d + trend, L

def make_tube(surf, s_k, ph_k, rho, M=10, off_n=0.3, off_in=0.0, uv_fn=None, flat=0.45):
    K = len(s_k)
    X = surf.pos(s_k, ph_k); N = surf.normal(s_k, ph_k)
    Tn = np.roll(X, -1, 0) - np.roll(X, 1, 0); Tn /= np.linalg.norm(Tn, axis=1, keepdims=True) + 1e-12
    inward = np.cross(N, Tn); inward /= np.linalg.norm(inward, axis=1, keepdims=True) + 1e-12
    Nn = np.cross(Tn, inward); Nn /= np.linalg.norm(Nn, axis=1, keepdims=True) + 1e-12   # 직교화된 바깥 방향
    rn = rho * flat                                     # 천 바깥쪽(두께) 반지름은 납작하게
    ctr = X + (off_n * rn) * Nn + (off_in * rho) * inward
    al = np.arange(M) * (TAU / M)
    pos = np.zeros((K, M, 3)); nrm = np.zeros((K, M, 3))
    for m, a in enumerate(al):
        pos[:, m] = ctr + rn * math.cos(a) * Nn + rho * math.sin(a) * inward
        d = (math.cos(a) / rn) * Nn + (math.sin(a) / rho) * inward
        nrm[:, m] = d / np.linalg.norm(d, axis=1, keepdims=True)
    idx = np.arange(K * M).reshape(K, M)
    tris = []
    k1 = (np.arange(K) + 1) % K
    for m in range(M):
        m1 = (m + 1) % M
        a = idx[:, m]; b = idx[k1, m]; c = idx[k1, m1]; d_ = idx[:, m1]
        tris.append(np.stack([a, b, c], 1)); tris.append(np.stack([a, c, d_], 1))
    tris = np.concatenate(tris)
    return pos.reshape(-1, 3), nrm.reshape(-1, 3), tris, np.repeat(s_k, M), np.repeat(ph_k, M), inward, X


def vertex_adjacency(n, tris):
    import scipy.sparse as sp
    i = np.concatenate([tris[:, 0], tris[:, 1], tris[:, 2], tris[:, 1], tris[:, 2], tris[:, 0]])
    j = np.concatenate([tris[:, 1], tris[:, 2], tris[:, 0], tris[:, 0], tris[:, 1], tris[:, 2]])
    A = sp.coo_matrix((np.ones(len(i)), (i, j)), shape=(n, n)).tocsr()
    A.data[:] = 1.0
    return A

LIMB_RE = re.compile(r'Limb|Thigh|Calf|Foot|Toe|Knee|Clavicle|Upperarm|Forearm|Elbow|Hand|Pinky|Ring\d|Mid\d|Index|Thumb|Tail')

def limb_flags(dog):
    """다리·꼬리 뼈(와 그 자손 뼈)인지 표시한다. 천은 몸통을 따라가야 하고 다리는 팔구멍 속에서 움직여야 하므로 이 뼈들의 영향은 줄인다"""
    js = dog.d['js']; jn = js['skins'][0]['joints']
    parent = {}
    for i, nd in enumerate(js['nodes']):
        for c in nd.get('children', []): parent[c] = i
    flags = np.zeros(len(jn), bool)
    for k, j in enumerate(jn):
        cur = j
        while cur is not None:
            if LIMB_RE.search(js['nodes'][cur].get('name') or ''): flags[k] = True; break
            cur = parent.get(cur)
    return flags

def transfer_weights(dog, P_raw, tris, k=12, iters=3, nj=4, limb_keep=0.25, torso_thr=0.35):
    """강아지 몸의 뼈 가중치를 가장 가까운 정점들에서 옮겨 온다.
       다리·꼬리 쪽 정점은 건너뛰고(몸통 정점만 본다), 남은 다리 가중치도 limb_keep 배로 줄인다"""
    body = dog.d['body']
    Pd = body['pos']; J = body['joints']; Wt = body['weights']
    nJ = len(dog.jnames)
    Wd = np.zeros((len(Pd), nJ))
    for c in range(4):
        np.add.at(Wd, (np.arange(len(Pd)), J[:, c]), Wt[:, c])
    limb = limb_flags(dog)
    lf = Wd[:, limb].sum(1)
    tm = lf < torso_thr
    Pt = Pd[tm]; Wtt = Wd[tm].copy()
    Wtt[:, limb] *= limb_keep
    Wtt /= np.maximum(Wtt.sum(1, keepdims=True), 1e-9)
    tree = cKDTree(Pt)
    dist, nb = tree.query(P_raw, k=k)
    w = 1.0 / (dist ** 2 + 1e-6)
    w /= w.sum(1, keepdims=True)
    Wv = np.einsum('vk,vkj->vj', w, Wtt[nb])
    A = vertex_adjacency(len(P_raw), tris)
    deg = np.asarray(A.sum(1)).ravel()
    for _ in range(iters):
        Wv = 0.5 * Wv + 0.5 * (A @ Wv) / np.maximum(deg[:, None], 1)
    top = np.argsort(-Wv, 1)[:, :nj]
    jj = top.astype(np.int64); ww = np.take_along_axis(Wv, top, 1)
    ww /= np.maximum(ww.sum(1, keepdims=True), 1e-9)
    return jj, ww

def assemble(dog, cfg, fb, verbose=True):
    surf = fb['surf']; NT = len(fb['th'])
    rho = cfg.get('pipe_r', 0.011); spacing = cfg.get('pipe_sp', 0.0045)
    sv, pv = fb['sv'], fb['pv']
    Pf = surf.pos(sv, pv); Nf = surf.normal(sv, pv)
    tris_f = fb['tris']
    # UV
    s_hi = fb['ss'][-1]
    a, b = fb['rad'](fb['ss'])
    Cm = float(np.mean(TAU * np.sqrt((a ** 2 + b ** 2) / 2)))
    v0 = cfg.get('v0', 0.3)
    def uv_of(s, ph): return np.stack([(ph + math.pi) / TAU, v0 + (s_hi - s) / Cm], 1)
    P_list = [Pf]; N_list = [Nf]; UV_list = [uv_of(sv, pv)]; PIPE = [np.zeros(len(Pf))]
    T_list = [tris_f]; off = len(Pf)
    loops = boundary_loops(fb, NT)
    info = []
    for pts, wind in loops:
        s_k, ph_k, L = resample_loop(surf, pts, wind, spacing)
        pos, nrm, tri, ss_, pp_, inward, X = make_tube(surf, s_k, ph_k, rho, M=cfg.get('pipe_m', 12), flat=cfg.get('pipe_flat', 0.45))
        P_list.append(pos); N_list.append(nrm); UV_list.append(uv_of(ss_, pp_)); PIPE.append(np.ones(len(pos)))
        T_list.append(tri + off); off += len(pos)
        info.append((len(s_k), round(float(L), 3), wind, X.mean(0).round(3)))
    if verbose: print('  loops', info)
    P = np.concatenate(P_list); N = np.concatenate(N_list); UV = np.concatenate(UV_list); PIPE = np.concatenate(PIPE)
    T = np.concatenate(T_list)
    nf = len(tris_f)
    def fix_winding(T, lo, hi):
        t = T[lo:hi]
        fn = np.cross(P[t[:, 1]] - P[t[:, 0]], P[t[:, 2]] - P[t[:, 0]])
        vn = N[t[:, 0]] + N[t[:, 1]] + N[t[:, 2]]
        sgn = np.sign(np.einsum('ij,ij->i', fn, vn))
        if (sgn < 0).sum() > (sgn > 0).sum(): T[lo:hi] = t[:, ::-1]
        return float((sgn > 0).mean())
    fr_f = fix_winding(T, 0, nf); fr_t = fix_winding(T, nf, len(T)) if len(T) > nf else 1.0
    if verbose: print('  winding agree (fabric, tube):', round(fr_f, 3), round(fr_t, 3))
    # 정규 -> 원래 좌표
    Praw = from_canon(P, dog.f, dog.u, dog.l); Nraw = from_canon(N, dog.f, dog.u, dog.l)
    Nraw /= np.linalg.norm(Nraw, axis=1, keepdims=True) + 1e-12
    jj, ww = transfer_weights(dog, Praw, T)
    if verbose: print('  total verts', len(P), 'tris', len(T))
    return dict(pos=Praw, nrm=Nraw, uv=UV, pipe=PIPE, idx=T, joints=jj, weights=ww)

def write_glb(dog, mesh, out_path):
    d = dog.d; js0 = d['js']; b0 = d['bin']
    import copy
    nodes = copy.deepcopy(js0['nodes'])
    drop = []
    for i, nd in enumerate(nodes):
        if 'mesh' in nd: drop.append(i)
        nd.pop('mesh', None); nd.pop('skin', None)
    skin = copy.deepcopy(js0['skins'][0])
    # 역바인드 행렬
    ibm = accessor(js0, b0, skin['inverseBindMatrices']).astype(np.float32)
    n = len(mesh['pos'])
    chunks = []; views = []; accs = []
    def add(arr, ctype, typ, target=34962, minmax=False):
        data = np.ascontiguousarray(arr).tobytes()
        pad = (-len(data)) % 4; data += b'\0' * pad
        off = sum(len(c) for c in chunks)
        chunks.append(data)
        views.append(dict(buffer=0, byteOffset=off, byteLength=len(data) - pad, **({'target': target} if target else {})))
        a = dict(bufferView=len(views) - 1, componentType=ctype, count=int(len(arr)), type=typ)
        if minmax: a['min'] = np.asarray(arr).min(0).tolist(); a['max'] = np.asarray(arr).max(0).tolist()
        accs.append(a); return len(accs) - 1
    ip = add(mesh['pos'].astype(np.float32), 5126, 'VEC3', minmax=True)
    inn = add(mesh['nrm'].astype(np.float32), 5126, 'VEC3')
    iuv = add(mesh['uv'].astype(np.float32), 5126, 'VEC2')
    nJ = len(dog.jnames)
    jt = np.uint8 if nJ < 256 else np.uint16
    ij = add(mesh['joints'].astype(jt), 5121 if jt == np.uint8 else 5123, 'VEC4')
    iw = add(mesh['weights'].astype(np.float32), 5126, 'VEC4')
    ipipe = add(mesh['pipe'].astype(np.float32), 5126, 'SCALAR')
    idx = mesh['idx'].reshape(-1)
    it = np.uint16 if n < 65536 else np.uint32
    ii = add(idx.astype(it), 5123 if it == np.uint16 else 5125, 'SCALAR', target=34963)
    ib = add(ibm, 5126, 'MAT4', target=None)
    skin['inverseBindMatrices'] = ib
    mesh_node = len(nodes)
    nodes.append(dict(name='vest', mesh=0, skin=0))
    scene_nodes = [i for i in js0['scenes'][js0.get('scene', 0)]['nodes'] if i not in drop] + [mesh_node]
    js = dict(asset=dict(version='2.0', generator='dogwalk vestgen'), scene=0, scenes=[dict(name='Scene', nodes=scene_nodes)],
              nodes=nodes, materials=[dict(name='vest', doubleSided=False, pbrMetallicRoughness=dict(metallicFactor=0, roughnessFactor=0.85))],
              meshes=[dict(name='vest', primitives=[dict(attributes=dict(POSITION=ip, NORMAL=inn, TEXCOORD_0=iuv, JOINTS_0=ij, WEIGHTS_0=iw, _PIPE=ipipe), indices=ii, material=0)])],
              skins=[skin], accessors=accs, bufferViews=views, buffers=[dict(byteLength=sum(len(c) for c in chunks))])
    jb = json.dumps(js, separators=(',', ':')).encode('utf8'); jb += b' ' * ((-len(jb)) % 4)
    bb = b''.join(chunks)
    with open(out_path, 'wb') as f:
        f.write(struct.pack('<III', 0x46546C67, 2, 12 + 8 + len(jb) + 8 + len(bb)))
        f.write(struct.pack('<II', len(jb), 0x4E4F534A)); f.write(jb)
        f.write(struct.pack('<II', len(bb), 0x004E4942)); f.write(bb)
    return out_path

def make_vest(nm, cfg, out_path, verbose=True):
    dog = Dog(nm)
    fb = build_fabric(dog, cfg, verbose=verbose)
    mesh = assemble(dog, cfg, fb, verbose=verbose)
    write_glb(dog, mesh, out_path)
    return dog, fb, mesh


def poke_stats(dog, fb, cfg):
    """털 정점이 조끼 겉으로 얼마나 삐져나오는지 (조끼가 덮는 구역만)"""
    surf = fb['surf']; C = dog.C; cen = fb['cen']
    hc, wc = cen(C[:, 0])
    dh = C[:, 1] - hc; dw = C[:, 2] - wc
    rho = np.hypot(dh, dw); phi = np.arctan2(dw, dh)
    inside = (C[:, 0] < fb['neck'](phi) - 0.012) & (C[:, 0] > fb['rear'](phi) + 0.012) & (C[:, 0] >= fb['ss'][0]) & (C[:, 0] <= fb['ss'][-1])
    ang = np.abs(phi)
    for (sa, pa, ra, dp) in cfg.get('arms', []):
        arc = (ang - math.radians(pa)) * rho; rb = math.radians(dp) * float(np.mean(fb['r']))
        inside &= ~((((C[:, 0] - sa) / (ra * 1.15)) ** 2 + (arc / (rb * 1.15)) ** 2) < 1)
    r = surf.rad(C[:, 0], phi)
    ex = (rho - r)[inside & (rho < 1.5 * r)]
    return dict(n=int(len(ex)), p50=float(np.percentile(ex, 50)), p90=float(np.percentile(ex, 90)), p99=float(np.percentile(ex, 99)), frac_out=float((ex > 0).mean()), gap_med=float(-np.median(ex)))


def poke_stats2(dog, fb, near=0.035):
    """조끼 천 정점(법선 포함)을 기준으로, 가까운 털 정점이 천 바깥으로 얼마나 나오는지"""
    surf = fb['surf']; NT = len(fb['th'])
    sv, pv = fb['sv'], fb['pv']
    P = surf.pos(sv, pv); N = surf.normal(sv, pv)
    tree = cKDTree(P)
    C = dog.C
    d, i = tree.query(C, k=1)
    m = d < near
    sd = np.einsum('ij,ij->i', C[m] - P[i[m]], N[i[m]])
    return dict(n=int(m.sum()), frac_out=float((sd > 0).mean()), p90=float(np.percentile(sd, 90)), p99=float(np.percentile(sd, 99)), pmax=float(sd.max()), med=float(np.median(sd)))
