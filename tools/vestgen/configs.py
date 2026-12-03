"""강아지별 조끼 설정.
   s = 몸 앞쪽이 + 인 위치(m, 강아지 GLB 원래 크기 기준).  LAND = (앞다리 뿌리 s, 뒷다리 뿌리 s)
   이 표에 없는 강아지는 뼈 이름(0_Left_Limb_0 = 앞다리, 1_Left_Limb_0 = 뒷다리)에서 자동으로 구합니다."""
import re
import numpy as np
from vestgen import Dog
from dogframe import to_canon

LAND = {
    'dog': (0.219, -0.188), 'golden': (0.263, -0.119), 'shiba': (0.218, -0.326),
    'poodle': (0.215, -0.150), 'bichon': (0.215, -0.270), 'pomeranian': (0.215, -0.300),
}


def land_of(nm):
    if nm in LAND:
        return LAND[nm]
    d = Dog(nm)
    jp = d.d['jpos']
    fr, hd = [], []
    for k, p in jp.items():
        s = float(to_canon(np.asarray(p)[None, :], d.f, d.u, d.l)[0, 0])
        if re.search(r'(^|::)0_(Left|Right)_Limb_0$', k): fr.append(s)
        elif re.search(r'(^|::)1_(Left|Right)_Limb_0$', k): hd.append(s)
    if not fr or not hd:
        raise SystemExit('%s: 다리 뼈를 찾지 못했습니다. configs.py 의 LAND 표에 (앞다리 뿌리 s, 뒷다리 뿌리 s) 를 직접 적어 주세요.' % nm)
    return (float(np.mean(fr)), float(np.mean(hd)))


def auto(nm, **over):
    fl, hl = land_of(nm)
    Lt = fl - hl
    c = dict(Lt=Lt, mid=(hl + 0.3 * Lt, fl - 0.3 * Lt),                # mid: 다리가 없는 몸통 가운데 구간 (둘레 모양을 재는 곳)
             neck=(fl - 0.15 * Lt, fl + 0.10 * Lt, fl + 0.145 * Lt),    # 목선이 지나는 s: (등, 옆구리, 배)
             rear=(hl, hl + 0.164 * Lt, hl + 0.38 * Lt),                # 뒷단이 지나는 s: (등, 옆구리, 배) — 뒤가 비스듬히 올라간다
             arms=[(fl - 0.18 * Lt, 122, 0.17 * Lt, 36)],               # 팔구멍: (가운데 s, 가운데 각도(도), s 반폭, 각도 반폭(도))
             margin=0.017 * Lt, close_until=fl - 0.2 * Lt, cap=1.18, clip_lo=0.78, clip_hi=1.12, dil=(3, 3),
             pipe_r=0.021 * Lt, pipe_flat=0.55, pipe_m=8, pipe_sp=0.006,   # 가장자리 테두리(파이핑) 굵기
             wrinkle=0.028 * Lt)                                         # 천 주름 세기
    c.update(over)
    return c


# 포메라니안: 실제 앞다리가 뼈 기준점보다 훨씬 앞쪽에 있어서 목선·팔구멍을 앞으로 민다
_Lp = 0.215 + 0.300
OVERRIDE = {
    'pomeranian': dict(neck=(0.205, 0.330, 0.385), arms=[(0.245, 122, 0.17 * _Lp, 36)], close_until=0.06, cap=1.36, clip_hi=1.3, wrinkle=0.018 * _Lp),
}


def config_for(nm):
    return auto(nm, **OVERRIDE.get(nm, {}))
