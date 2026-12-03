■ 조끼 모양 만들기 도구  (개발용 — 서버에 올리지 않아도 됩니다. 올려도 tools/.htaccess 가 바깥에서 못 열게 막습니다)

강아지 GLB 하나에 맞는 조끼 GLB 를 자동으로 만듭니다. 새 강아지를 올렸는데 그 강아지의 조끼 파일이 없을 때 씁니다.

[만드는 법]
1) Python 3.8 이상과 numpy, scipy 를 설치합니다:   pip install numpy scipy
2) 이 폴더(tools/vestgen)에서 실행합니다:           python make_vest.py 강아지파일이름
   예)  python make_vest.py poodle      → assets/models/poodle.glb 에 맞춘 조끼가 assets/models/vest/poodle.glb 로 만들어집니다.
        python make_vest.py poodle bichon --out C:\temp      (다른 폴더에 만들어 보기)
3) 관리자 > 옷 올리기 의 [모든 강아지가 입은 모습] 에서 모양을 확인합니다.

[모양이 어색할 때]  configs.py 의 OVERRIDE 에 강아지 이름으로 값을 적고 다시 만듭니다 (s 는 몸 앞쪽이 +, 단위 m).
  neck     목선이 지나는 위치 (등, 옆구리, 배). 클수록 조끼가 앞(목 쪽)까지 덮습니다.
  rear     뒷단이 지나는 위치 (등, 옆구리, 배). 작을수록 조끼가 뒤(엉덩이 쪽)까지 덮습니다.
  arms     팔구멍 (가운데 위치, 가운데 각도, 길이 반폭, 각도 반폭). 다리가 구멍 앞쪽에 오게 맞춥니다.
  cap, clip_hi   털이 풍성해서 조끼가 털 속에 묻히면 키웁니다 (예: 1.36, 1.3).
  wrinkle  천 주름 세기      pipe_r  가장자리 테두리 굵기      margin  천과 털 사이 여유
앞다리·뒷다리 뿌리 위치는 뼈 이름(0_Left_Limb_0 = 앞다리, 1_Left_Limb_0 = 뒷다리)에서 자동으로 구합니다.
다른 이름의 뼈대는 configs.py 의 LAND 표에 (앞다리 뿌리 s, 뒷다리 뿌리 s) 를 직접 적어 주세요.

[만들어지는 것]  천 한 장(목선·팔구멍·비스듬한 뒷단으로 오려 낸 매끈한 곡면) + 가장자리 테두리(파이핑 — 정점 속성 _PIPE=1, dogvest.js 가
  천보다 밝은 색으로 칠합니다). 강아지 뼈대 이름과 뼈 가중치를 그대로 써서, 게임에서 강아지가 걷고 달릴 때 몸통을 따라 움직입니다
  (다리·꼬리 뼈의 영향은 줄여서, 다리는 팔구멍 안에서 움직이고 조끼는 몸통에 붙어 있습니다).
