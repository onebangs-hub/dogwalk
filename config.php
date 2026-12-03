<?php
/**
 * 도그워크(DogWalk) - 설정 파일 (PHP 7.2 이상)
 *
 * DB 접속 정보만 이 파일에서 정하고, 나머지 설정은 모두 관리자 화면(/admin)에서 바꿉니다.
 * Tripo 등에서 만든 GLB 모델을 쓰려면 아래 경로에 파일을 올리면 됩니다.
 * 파일이 없으면 기본(코드로 만든) 강아지/사람 모델이 사용됩니다.
 * GLB 안의 애니메이션은 이름에 idle / walk / run 이 들어간 것을 찾아
 * 이동 속도에 따라 자동으로 섞어 재생합니다. (walk 만 있어도 됩니다)
 */
return array(
    // MySQL 접속 정보 (MySQL 5.7+ / MariaDB 10.2+). 여기만 고치고 install.php 를 실행하세요.
    'db' => array(
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'dogwalk',
        'user'    => 'root',
        'pass'    => 'bong6655',
        'charset' => 'utf8mb4',
    ),

    // ↓ 아래 값들은 처음 설치할 때의 기본값입니다. 설치 뒤에는 관리자 화면에서 바꿉니다(DB에 저장).
    'site_title'      => '도그워크 (DogWalk)',

    // 리드줄 길이(m), 강변에 놓이는 간식 개수
    'leash'           => 4.0,
    'treat_count'     => 30,

    // 강아지 GLB 모델 (없으면 기본 모델)
    'dog_model'       => 'assets/models/dog.glb',
    'dog_height'      => 0.4,    // 화면에서의 강아지 키(m)
    'dog_model_rot'   => 0,      // 모델이 엉뚱한 방향을 보면 각도(도)로 조정. 90, 180, -90 등
    'dog_walk_ref'    => 0.5,    // 걷기 애니메이션 1배속이 자연스러운 이동 속도(m/s). 발이 미끄러지면 조정
    'dog_run_ref'     => 2.2,    // 달리기 애니메이션이 있을 때의 기준 속도(m/s)

    // 보호자 GLB 모델 (없으면 기본 모델)
    'owner_model'     => 'assets/models/owner.glb',
    'owner_height'    => 1.65,
    'owner_model_rot' => 0,
    'owner_walk_ref'  => 1.0,    // 걷기 애니메이션 기준 속도(m/s)
    'owner_run_ref'   => 3.0,    // 달리기 애니메이션 기준 속도(m/s)

    // 보호자 이동 속도(m/s)
    'walk_speed'      => 1.4,
    'run_speed'       => 3.6,

    // 한강 배경 모델 (assets/models/hangang/ 에 파일이 있으면 사용, 없으면 코드로 만든 기본 모양)
    'scene_models'    => array(
        'seongsu'   => 'assets/models/hangang/seongsu.glb',     // 성수대교 구간 (이어 붙여 강을 건넌다)
        'yeongdong' => 'assets/models/hangang/yeongdong.glb',   // 영동대교 구간
        'hannam'    => 'assets/models/hangang/hannam.glb',      // 한남대교 구간
        'apartment' => 'assets/models/hangang/apartment.glb',   // 압구정 아파트 한 동
        'namsan'    => 'assets/models/hangang/namsan.glb',      // 남산과 타워
    ),

);
