import os, numpy as np, re
from glbio import *

MODELS = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'assets', 'models') + os.sep

def load_dog(nm, base=MODELS):
    js, b = read_glb(base + nm + '.glb')
    W, par = node_world(js)
    prims = skinned_prims(js, b)
    body = max(prims, key=lambda d: len(d['pos']))
    sk = js['skins'][0]
    jn = [js['nodes'][j].get('name') for j in sk['joints']]
    jpos = {js['nodes'][j].get('name'): W[j][:3, 3].copy() for j in sk['joints']}
    if 'inverseBindMatrices' in sk:                 # 뼈대의 쉬는 자세가 바인드 자세와 다른 모델(예: 핏불테리어)은 바인드 자세의 뼈 위치를 쓴다
        ibm = np.asarray(accessor(js, b, sk['inverseBindMatrices']), float).reshape(-1, 4, 4)
        for k, j in enumerate(sk['joints']):
            M = np.linalg.inv(ibm[k].T)              # glTF 행렬은 열 우선
            jpos[js['nodes'][j].get('name')] = M[:3, 3].copy()
    return dict(js=js, bin=b, W=W, prims=prims, body=body, jnames=jn, jpos=jpos, name=nm)

def find_bone(jpos, pats):
    for p in pats:
        for k in jpos:
            if re.fullmatch(p, k): return k
    return None

def frame(d):
    jp = d['jpos']
    head = find_bone(jp, [r'Head', r'tripo::Head_0', r'Head_0'])
    pelv = find_bone(jp, [r'Pelvis', r'tripo::Spine_0'])
    hv = jp[head] - jp[pelv]
    f = np.array([hv[0], 0, hv[2]]); f /= np.linalg.norm(f)
    u = np.array([0, 1.0, 0])
    l = np.cross(f, u)          # (f, u, l) 이 오른손 좌표계가 되게 (f × u = l)
    return f, u, l

def to_canon(P, f, u, l, o=np.zeros(3)):
    Q = P - o
    return np.stack([Q @ f, Q @ u, Q @ l], 1)       # (s, h, w)

def from_canon(C, f, u, l, o=np.zeros(3)):
    return C[:, 0:1] * f + C[:, 1:2] * u + C[:, 2:3] * l + o
