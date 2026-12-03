"""강아지 몸에 맞춘 조끼 모양(GLB) 만들기.
   사용법 (이 폴더에서):   python make_vest.py poodle bichon          ← assets/models/poodle.glb 에 맞춘 조끼가 assets/models/vest/poodle.glb 로 만들어집니다
                          python make_vest.py poodle --out C:/temp  ← 다른 폴더에 만들기
   필요한 것: Python 3.8+ , numpy , scipy   (pip install numpy scipy)"""
import os, sys
HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from vestgen import make_vest
from configs import config_for


def main(argv):
    out_dir = os.path.join(HERE, '..', '..', 'assets', 'models', 'vest')
    names = []
    i = 0
    while i < len(argv):
        if argv[i] == '--out' and i + 1 < len(argv):
            out_dir = argv[i + 1]; i += 2
        else:
            names.append(argv[i]); i += 1
    if not names:
        print(__doc__); return 1
    os.makedirs(out_dir, exist_ok=True)
    for nm in names:
        out = os.path.join(out_dir, nm + '.glb')
        make_vest(nm, config_for(nm), out, verbose=False)
        print('만들었습니다:', os.path.normpath(out), os.path.getsize(out), 'bytes')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
