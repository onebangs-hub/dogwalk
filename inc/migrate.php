<?php
/**
 * 도그워크(DogWalk) - DB 구조 올리기. 파일을 덮어쓴 뒤 첫 접속 때 한 번 자동으로 실행된다.
 *  51: 지금 접속한 사람 수 (dw_online: 기기마다 마지막으로 화면을 연 시각)
 *  57: 게임장 - 게임 기록(dw_game_scores)
 *  56: 동물병원 상담 읽어 주기 - 회원별 하루 서버 음성 글자 수(dw_tts_use)
 *  55: 실제 산책을 더 자세히 - 움직인 시간, 강아지 칼로리, 산책 중 표시(소변·대변·물·쉼), 강아지 몸무게(dw_users.dog_weight)
 *  54: 애견카페 주문 - 탁자에 놓인 음료·빵(dw_presence.food, 쉼표로 이은 메뉴 코드 최대 3개)
 *  53: 맞춤 굿즈 - 강아지 사진으로 옷·가방 만들기 요청 (dw_goods_products 상품, dw_goods_styles 디자인 스타일, dw_goods_orders 요청,
 *      dw_goods_msgs 대화, dw_goods_files 올린 사진·시안). 사진은 data/goods/ 에 두고 goods_file.php 로만 보여 준다
 *  52: 산책이야기 예시 쪽지 (dw_stories.sample = 1, 작성자는 '도그워크 예시'로 보인다. 관리자 > 산책이야기에서 한 번에 내릴 수 있다)
 *  50: 로그인 없이 기기마다 계정 - dw_users.device(기기 계정 표시), reg_ip(같은 IP 에서 너무 많이 만들지 않게)
 *  49: 산책길 선물 상자를 연 기록 (dw_gifts)
 *  48: 애견카페 파라솔 의자 - 앉은 자리(dw_presence.seat / seat_at), 대화는 같은 탁자끼리(dw_cafe_chat.tbl)
 *  47: 산책이야기 - 칠판에 붙이는 쪽지(dw_stories)와 AI 심사 기록(dw_story_log)
 *  46: 아이디·비밀번호 찾기 요청 기록과 재설정 링크 (dw_find)
 *  45: 포인트 상점에 루돌프 머리띠 (assets/models/shop/rudolph_band.glb, 모든 강아지가 쓴다)
 *  44: 핏불테리어 모델 등록 (assets/models/pitbull.glb, Tripo 리깅)
 *  43: 포인트 상점에 하트 선글라스 (assets/models/shop/heart_glasses.glb, 모든 강아지가 쓴다)
 *  42: AI 동물병원 상담 기록 (dw_vet_chat)
 *  41: 상점 구역은 물건 종류가 정한다 (입는 물건·간식 = 포인트 상점, 쇼핑몰 상품 = 링크). 쇼핑몰에 올렸던 옷·모자는 포인트 상점으로, 포인트 상점 물건의 '사러 가기' 주소는 쇼핑몰 링크 상품으로 옮김
 *  40: 상점 두 구역(포인트 상점 / 쇼핑몰), 옷은 무늬 한 장으로 모든 강아지에게 입힘 (dw_items.section · mall_price · dress_cfg). 기존에 올린 옷은 모두 삭제
 *   2: 코스(dw_courses), 회원의 코스·털 색 선택
 *  21: 푸들 모델 등록 (assets/models/poodle.glb)
 *  20: 애견카페 (dw_presence.cafe / pose, 보호자 대화 dw_cafe_chat)
 *  19: 해운대를 구불구불한 길과 언덕, 해운대 꾸미기 묶음으로 (해송과 파라솔도 굽은 길을 따라 옮김)
 *  34: 애견상점에 꽃무늬 조끼 (assets/models/shop/vest_flower.glb)
 *  33: 애견상점 (dw_items, dw_user_items, dw_users.wear_*, assets/models/shop/)
 *  32: 배경마다 세우는 광고판 (dw_courses.ad_count, dw_ads)
 *  31: 보호자 남자 모델 (assets/models/owner_man.glb)
 *  30: 실제 산책의 걸은 길을 지도에 그리려고 좌표도 저장 (dw_real_walks.path)
 *  29: 휴대폰으로 재는 실제 산책 기록 (dw_real_walks)
 *  28: 산책 사진첩 (dw_photos, uploads/photos/)
 *  27: 아파트 단지 코스 (꾸미기 묶음 apt, assets/models/apt/)
 *  26: 동물원의 나무·덤불·낙엽을 늘림
 *  25: 코스마다 계절(여름/가을). 동물원은 가을
 *  24: 동물원 코스 (꾸미기 묶음 zoo, assets/models/zoo/)
 *  18: 같은 코스를 걷는 회원의 강아지 이름(dw_presence.dog_name)
 *  17: 배경 소리를 바로잡음. 한강 = 강물 소리(hangang_ambience.mp3), 서울숲 = 숲 소리(forest_ambience.mp3)
 *  16: 서울숲공원에 숲 소리. 한강 배경 소리는 설정 hangang_ambient
 *  15: 서울숲공원을 구불구불한 둘레길과 언덕, 서울숲 꾸미기 묶음(assets/models/seoulforest/)으로
 *  14: 코스 배경 소리. 해운대와 제주 해안길에 파도 소리(assets/sounds/ocean_waves.mp3)
 *  13: 제주 해안길을 구불구불한 흙길로 (모델: assets/models/jeju/)
 *  12: 화면 스타일을 카툰으로 (관리자 > 산책 설정에서 실사로 되돌릴 수 있다)
 *  11: 제주 해안길 코스 (검은 모래, 제주 꾸미기 묶음)
 *  10: 해운대 코스 (바다와 모래사장, assets/models/haeundae/ 의 Tripo 모델)
 *   9: 시바견 모델 등록 (assets/models/shiba.glb)
 *   8: 모델 고르기에 쓰는 사진(thumb_path)
 *   7: 같은 코스를 걷는 회원 위치(dw_presence)
 *   6: 골든리트리버 모델 등록 (assets/models/golden.glb)
 *   5: 강아지 모델마다 짖는 소리(bark_path)
 *   4: 서울숲공원에 거울연못, 메타세쿼이아·은행나무길, 유리 온실 배치
 *   3: 코스별 배경 종류(한강 / 직접 만든 배경), 배경에 놓는 3D 모델(dw_course_objects)
 */
function dw_has_column($table, $col)
{
    return (bool)val('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', array($table, $col));
}
function dw_migrate($from)
{
    if ($from < 2) {
        db()->exec("CREATE TABLE IF NOT EXISTS dw_courses (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL,
            description VARCHAR(200) NULL,
            start_x DECIMAL(6,1) NOT NULL DEFAULT 250,
            start_z DECIMAL(5,1) NOT NULL DEFAULT -4.2,
            heading SMALLINT NOT NULL DEFAULT -90,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!dw_has_column('dw_users', 'course_id')) { db()->exec('ALTER TABLE dw_users ADD COLUMN course_id INT UNSIGNED NULL AFTER owner_model_id'); }
        if (!dw_has_column('dw_users', 'dog_color')) { db()->exec("ALTER TABLE dw_users ADD COLUMN dog_color VARCHAR(10) NULL AFTER course_id"); }
        if (!val('SELECT COUNT(*) FROM dw_courses')) {
            $ins = db()->prepare('INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort) VALUES (?, ?, ?, -4.2, ?, 1, ?)');
            $ins->execute(array('영동대교 → 한남대교', '영동대교 아래에서 출발해 성수대교를 지나 서쪽으로', 250, -90, 10));
            $ins->execute(array('한남대교 → 영동대교', '한남대교 아래에서 출발해 동쪽으로 거슬러 걷기', -250, 90, 20));
            $ins->execute(array('성수대교 → 한남대교', '붉은 성수대교 옆에서 출발하는 짧은 코스', 110, -90, 30));
            $ins->execute(array('성수대교 → 영동대교', '성수대교 옆에서 동쪽으로', 50, 90, 40));
        }
    }
    if ($from < 3) {
        if (!dw_has_column('dw_courses', 'bg_type')) { db()->exec("ALTER TABLE dw_courses ADD COLUMN bg_type VARCHAR(10) NOT NULL DEFAULT 'hangang', ADD COLUMN bg_config TEXT NULL"); }
        db()->exec("CREATE TABLE IF NOT EXISTS dw_course_objects (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            name VARCHAR(60) NOT NULL,
            file_path VARCHAR(200) NOT NULL,
            x DECIMAL(6,1) NOT NULL DEFAULT 0,
            z DECIMAL(6,1) NOT NULL DEFAULT 0,
            y DECIMAL(5,1) NOT NULL DEFAULT 0,
            height DECIMAL(6,2) NOT NULL DEFAULT 3,
            rot SMALLINT NOT NULL DEFAULT 0,
            radius DECIMAL(5,1) NOT NULL DEFAULT 1,
            KEY ix_course (course_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!val("SELECT COUNT(*) FROM dw_courses WHERE bg_type = 'custom'")) {
            q("INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort, bg_type, bg_config) VALUES (?, ?, 61, 0, 0, 1, 60, 'custom', ?)",
                array('서울숲공원', '나무가 우거진 숲길과 연못을 한 바퀴 도는 공원 산책', json_encode(bg_defaults())));
        }
    }
    if ($from < 4) {
        // 서울숲공원: 거울연못과 메타세쿼이아길, 은행나무길, 유리 온실 (assets/models/seoulsup/ 의 Tripo 모델)
        $sf = row("SELECT * FROM dw_courses WHERE bg_type = 'custom' AND name = '서울숲공원' ORDER BY id LIMIT 1");
        if ($sf && !val('SELECT COUNT(*) FROM dw_course_objects WHERE course_id = ?', array($sf['id']))) {
            $cfg = json_decode((string)$sf['bg_config'], true);
            $cfg = array_merge(bg_defaults(), is_array($cfg) ? $cfg : array());
            $cfg['pondShape'] = 'mirror'; $cfg['pond'] = 15; $cfg['trees'] = 110; $cfg['benches'] = 10;
            q('UPDATE dw_courses SET bg_config = ?, description = ? WHERE id = ?', array(json_encode($cfg), '거울연못 옆 메타세쿼이아길과 노란 은행나무길, 유리 온실을 지나는 숲 산책', $sf['id']));
            $dir = 'assets/models/seoulsup/';
            $ins = db()->prepare('INSERT INTO dw_course_objects (course_id, name, file_path, x, z, y, height, rot, radius) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)');
            // 메타세쿼이아: 거울연못 긴 변을 따라 두 줄
            $n = 0;
            for ($x = -24; $x <= 24; $x += 8) {
                foreach (array(-11.5, 11.5) as $z) { $n++; $ins->execute(array($sf['id'], '메타세쿼이아 ' . $n, $dir . 'metasequoia.glb', $x, $z, 19 + ($n * 7 % 5), ($n * 67) % 360, 0.6)); }
            }
            // 은행나무: 출발 지점 앞뒤 둘레길 양옆
            $pa = $cfg['w'] * 0.36; $pb = $cfg['d'] * 0.34; $n = 0;
            for ($t = -0.95; $t <= 0.96; $t += 0.27) {
                $nx = $pb * cos($t); $nz = $pa * sin($t); $nl = sqrt($nx * $nx + $nz * $nz); $nx /= $nl; $nz /= $nl;
                foreach (array(5.2, -5.2) as $off) {
                    $n++;
                    $ins->execute(array($sf['id'], '은행나무 ' . $n, $dir . 'ginkgo.glb', round($pa * cos($t) + $nx * $off, 1), round($pb * sin($t) + $nz * $off, 1), 10 + ($n * 5 % 4), ($n * 53) % 360, 0.5));
                }
            }
            // 유리 온실: 북쪽 둘레길 바깥
            $ins->execute(array($sf['id'], '유리 온실', $dir . 'greenhouse.glb', 0, -56, 9, 0, 9));
        }
    }
    if ($from < 5) {
        if (!dw_has_column('dw_models', 'bark_path')) { db()->exec('ALTER TABLE dw_models ADD COLUMN bark_path VARCHAR(200) NULL AFTER file_path'); }
    }
    if ($from < 6) {
        // 골든리트리버 (Tripo 모델). 파일이 있고 아직 등록되지 않았을 때만 넣는다
        $gp = 'assets/models/golden.glb';
        if (is_file(DW_ROOT . '/' . $gp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($gp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 20, ?)',
                array('dog', '골든리트리버', '황금빛 긴 털의 듬직한 골든리트리버', $gp, 0.80, 0, 0.9, 3.2, now()));
        }
    }
    if ($from < 7) {
        // 같은 코스를 걷고 있는 회원의 위치 (산책 화면에 반투명 실루엣으로 보인다)
        db()->exec("CREATE TABLE IF NOT EXISTS dw_presence (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            x DECIMAL(7,2) NOT NULL, z DECIMAL(7,2) NOT NULL, h DECIMAL(5,2) NOT NULL DEFAULT 0,
            dx DECIMAL(7,2) NOT NULL, dz DECIMAL(7,2) NOT NULL, dh DECIMAL(5,2) NOT NULL DEFAULT 0,
            sit TINYINT(1) NOT NULL DEFAULT 0,
            updated_at INT UNSIGNED NOT NULL,
            KEY ix_course (course_id, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 8) {
        // 산책 시작 화면에서 강아지를 사진으로 고른다
        if (!dw_has_column('dw_models', 'thumb_path')) { db()->exec('ALTER TABLE dw_models ADD COLUMN thumb_path VARCHAR(200) NULL AFTER file_path'); }
        foreach (array('assets/models/dog.glb' => 'assets/img/dog_maltipoo.jpg', 'assets/models/golden.glb' => 'assets/img/dog_golden.jpg') as $glb => $img) {
            if (is_file(DW_ROOT . '/' . $img)) { q('UPDATE dw_models SET thumb_path = ? WHERE file_path = ? AND thumb_path IS NULL', array($img, $glb)); }
        }
    }
    if ($from < 9) {
        $sp = 'assets/models/shiba.glb';
        if (is_file(DW_ROOT . '/' . $sp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($sp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 30, ?)',
                array('dog', '시바견', '붉은 털에 꼬리가 말린 야무진 시바견', $sp, is_file(DW_ROOT . '/assets/img/dog_shiba.jpg') ? 'assets/img/dog_shiba.jpg' : null, 0.50, 0, 0.7, 2.8, now()));
        }
    }
    if ($from < 10) {
        // 해운대: 동서로 긴 해변 산책로. 남쪽은 모래사장과 바다, 북쪽은 해송 숲과 호텔, 동쪽 끝에 초고층 3개 동
        if (!val("SELECT COUNT(*) FROM dw_courses WHERE name = '해운대'")) {
            $cfg = array_merge(bg_defaults(), array('w' => 460, 'd' => 160, 'ground' => 'paving', 'path' => 'straight', 'pathSurface' => 'paving', 'trees' => 0, 'bushes' => 24,
                'benches' => 14, 'lamps' => 20, 'flowers' => 0, 'pond' => 0, 'sea' => 'south', 'beach' => 36));
            q("INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort, bg_type, bg_config) VALUES (?, ?, -170, 0, 90, 1, 70, 'custom', ?)",
                array('해운대', '파도 소리를 따라 걷는 해변 산책로와 초고층 빌딩', json_encode($cfg)));
            $cid = (int)db()->lastInsertId(); $dir = 'assets/models/haeundae/';
            $ins = db()->prepare('INSERT INTO dw_course_objects (course_id, name, file_path, x, z, y, height, rot, radius) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?)');
            $has = function ($f) use ($dir) { return is_file(DW_ROOT . '/' . $dir . $f); };
            if ($has('towers.glb')) { $ins->execute(array($cid, '초고층 3개 동', $dir . 'towers.glb', 178, -66, 150, 0, 30)); }
            if ($has('hotel.glb')) { foreach (array(-196, -132, -70, -8, 54) as $i => $x) { $ins->execute(array($cid, '해변 호텔', $dir . 'hotel.glb', $x, -50 - ($i % 2) * 6, 44 + ($i * 7) % 15, 0, 20)); } }
            if ($has('pine.glb')) { for ($x = -224, $i = 0; $x <= 224; $x += 13, $i++) { $ins->execute(array($cid, '해송', $dir . 'pine.glb', $x, $i % 2 ? -11 : -7.5, 8 + ($i * 3) % 4 * 0.7, ($i * 67) % 360, 0.5)); } }
            if ($has('parasol.glb')) { foreach (array(15, 25) as $r => $z) { for ($x = -216 + $r * 8, $i = 0; $x <= 216; $x += 16, $i++) { $ins->execute(array($cid, '파라솔', $dir . 'parasol.glb', $x, $z, 2.5, ($i * 23) % 40 - 20, 1.5)); } } }
        }
    }
    if ($from < 11) {
        if (!val("SELECT COUNT(*) FROM dw_courses WHERE name = '제주 해안길'")) {
            $cfg = array_merge(bg_defaults(), array('w' => 420, 'd' => 150, 'ground' => 'grass', 'path' => 'straight', 'pathSurface' => 'paving', 'trees' => 0, 'bushes' => 0,
                'benches' => 10, 'lamps' => 12, 'flowers' => 0, 'pond' => 0, 'sea' => 'south', 'beach' => 16, 'sand' => 'dark', 'theme' => 'jeju'));
            q("INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort, bg_type, bg_config) VALUES (?, ?, -160, 0, 90, 1, 80, 'custom', ?)",
                array('제주 해안길', '현무암 돌담과 유채밭, 검은 갯바위를 따라 걷는 바닷길', json_encode($cfg)));
        }
    }
    if ($from < 12) { set_setting('look', 'cartoon'); }
    if ($from < 13) {                                  // 제주 해안길: 곧은 길을 구불구불한 길로
        $c = row("SELECT id, bg_config FROM dw_courses WHERE name = '제주 해안길' AND bg_type = 'custom' ORDER BY id LIMIT 1");
        $cfg = $c ? json_decode((string)$c['bg_config'], true) : null;
        if (is_array($cfg) && isset($cfg['theme'], $cfg['path']) && $cfg['theme'] === 'jeju' && $cfg['path'] === 'straight') {
            $cfg['path'] = 'curve';
            if (isset($cfg['pathSurface']) && $cfg['pathSurface'] === 'paving') { $cfg['pathSurface'] = 'soil'; }   // 보도블록 대신 흙길
            q('UPDATE dw_courses SET bg_config = ?, start_z = 0 WHERE id = ?', array(json_encode($cfg), $c['id']));
        }
    }
    if ($from < 14) {                                  // 바닷가 코스에 파도 소리
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name IN ('해운대', '제주 해안길')") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (is_array($cfg) && empty($cfg['ambient'])) { $cfg['ambient'] = 'assets/sounds/ocean_waves.mp3'; q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id'])); }
        }
    }
    if ($from < 15) {                                  // 서울숲공원: 둥근 둘레길 → 구불구불한 둘레길, 언덕, 꾸미기 묶음
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name = '서울숲공원'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (!is_array($cfg)) { continue; }
            if (isset($cfg['path']) && $cfg['path'] === 'loop') { $cfg['path'] = 'trail'; }
            if (empty($cfg['hills']) || $cfg['hills'] === 'none') { $cfg['hills'] = 'mid'; }
            if (empty($cfg['theme'])) { $cfg['theme'] = 'seoulforest'; }
            q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id']));
        }
    }
    if ($from < 16) {                                  // 서울숲공원에 숲 소리
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name = '서울숲공원'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (is_array($cfg) && empty($cfg['ambient'])) { $cfg['ambient'] = 'assets/sounds/forest_ambience.mp3'; q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id'])); }
        }
    }
    if ($from < 17) {                                  // 한강과 서울숲의 소리가 서로 바뀌어 들어갔던 것을 바로잡는다 (한강 파일은 같은 이름으로 내용만 바뀜)
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (is_array($cfg) && isset($cfg['ambient']) && $cfg['ambient'] === 'assets/sounds/forest_river.mp3') { $cfg['ambient'] = 'assets/sounds/forest_ambience.mp3'; q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id'])); }
        }
    }
    if ($from < 18 && !dw_has_column('dw_presence', 'dog_name')) { db()->exec("ALTER TABLE dw_presence ADD dog_name VARCHAR(40) NOT NULL DEFAULT '' AFTER sit"); }
    if ($from < 19) {                                  // 해운대: 곧은 길 → 구불구불한 길, 잔디 바닥, 언덕, 꾸미기 묶음
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name = '해운대'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (!is_array($cfg) || !isset($cfg['path'], $cfg['sea']) || $cfg['path'] !== 'straight' || $cfg['sea'] !== 'south') { continue; }
            $shore = 3 + max(8, min(120, isset($cfg['beach']) ? (float)$cfg['beach'] : 28));
            // 길가의 해송과 모래사장의 파라솔을 굽은 길과 물가에 맞춰 옮긴다 (game.js 의 pathZ, shoreAt 과 같은 식)
            foreach (rows('SELECT id, x, z, file_path FROM dw_course_objects WHERE course_id = ?', array($c['id'])) as $o) {
                $x = (float)$o['x']; $z = (float)$o['z'];
                $pz = 7.5 * sin($x / 26) + 4.5 * sin($x / 11.5 + 1.3) + 3 * sin($x / 61 + 0.6);
                $sh = max($pz + 6, $pz * 0.55 + $shore + 5 * sin($x / 37 + 2) + 2.5 * sin($x / 13.7));
                if (strpos($o['file_path'], 'haeundae/pine.glb') !== false && abs($z) < 20) { q('UPDATE dw_course_objects SET z = ? WHERE id = ?', array(round($z + $pz, 1), $o['id'])); }
                elseif (strpos($o['file_path'], 'haeundae/parasol.glb') !== false) {
                    if (abs($x + 80) < 13 || abs($x - 110) < 13) { q('DELETE FROM dw_course_objects WHERE id = ?', array($o['id'])); }      // 비치발리볼장 자리는 비운다
                    else { q('UPDATE dw_course_objects SET z = ? WHERE id = ?', array(round($pz + 4.5 + ($z < 20 ? 0.32 : 0.62) * ($sh - $pz - 4.5), 1), $o['id'])); }
                }
            }
            $cfg['path'] = 'curve'; $cfg['ground'] = 'grass'; $cfg['hills'] = 'mid'; $cfg['theme'] = 'haeundae';
            q('UPDATE dw_courses SET bg_config = ?, start_z = 0 WHERE id = ?', array(json_encode($cfg), $c['id']));
        }
    }
    if ($from < 20) {                                  // 애견카페: 카페 안에 있는지와 강아지 자세, 보호자 대화
        if (!dw_has_column('dw_presence', 'cafe')) { db()->exec('ALTER TABLE dw_presence ADD cafe TINYINT(1) NOT NULL DEFAULT 0 AFTER sit'); }
        if (!dw_has_column('dw_presence', 'pose')) { db()->exec('ALTER TABLE dw_presence ADD pose TINYINT NOT NULL DEFAULT 0 AFTER cafe'); }
        db()->exec("CREATE TABLE IF NOT EXISTS dw_cafe_chat (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            room INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            nickname VARCHAR(30) NOT NULL,
            msg VARCHAR(200) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            KEY ix_room (room, id),
            KEY ix_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 21) {                                  // 푸들 모델 등록 (assets/models/poodle.glb, Blender 로 만든 모델)
        $pp = 'assets/models/poodle.glb';
        if (is_file(DW_ROOT . '/' . $pp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($pp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 40, ?)',
                array('dog', '푸들', '곱슬곱슬한 살구빛 털에 방울 꼬리를 단 푸들', $pp, is_file(DW_ROOT . '/assets/img/dog_poodle.jpg') ? 'assets/img/dog_poodle.jpg' : null, 0.42, 0, 0.6, 2.6, now()));
        }
    }
    if ($from < 22) {                                  // 비숑 모델 등록 (assets/models/bichon.glb, Tripo 로 만든 모델)
        $bp = 'assets/models/bichon.glb';
        if (is_file(DW_ROOT . '/' . $bp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($bp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 50, ?)',
                array('dog', '비숑', '솜사탕처럼 둥글고 폭신한 하얀 털의 비숑 프리제', $bp, is_file(DW_ROOT . '/assets/img/dog_bichon.jpg') ? 'assets/img/dog_bichon.jpg' : null, 0.36, 0, 0.55, 2.4, now()));
        }
    }
    if ($from < 23) {                                  // 포메라니안 모델 등록 (assets/models/pomeranian.glb, Tripo 로 만든 모델)
        $mp = 'assets/models/pomeranian.glb';
        if (is_file(DW_ROOT . '/' . $mp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($mp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 60, ?)',
                array('dog', '포메라니안', '풍성한 갈기와 등 위로 말아 올린 꼬리, 여우 같은 얼굴의 포메라니안', $mp, is_file(DW_ROOT . '/assets/img/dog_pomeranian.jpg') ? 'assets/img/dog_pomeranian.jpg' : null, 0.30, 0, 0.5, 2.2, now()));
        }
    }
    if ($from < 24) {                                  // 동물원 코스 (전시장과 동물은 꾸미기 묶음 'zoo' 가 만든다)
        if (!val("SELECT COUNT(*) FROM dw_courses WHERE name = '동물원'")) {
            $cfg = array_merge(bg_defaults(), array('w' => 300, 'd' => 150, 'ground' => 'grass', 'path' => 'curve', 'pathSurface' => 'paving',
                'trees' => 320, 'bushes' => 420, 'benches' => 10, 'lamps' => 0, 'flowers' => 1800, 'pond' => 0, 'sea' => 'none',
                'hills' => 'low', 'theme' => 'zoo', 'season' => 'autumn', 'ambient' => 'assets/sounds/forest_ambience.mp3'));
            q("INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort, bg_type, bg_config) VALUES (?, ?, -120, 0, 90, 1, 90, 'custom', ?)",
                array('동물원', '기린과 얼룩말, 홍학을 지나 걷는 동물원 산책로', json_encode($cfg)));
        }
    }
    if ($from < 25) {                                  // 코스마다 계절. 동물원은 가을로
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name = '동물원'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (is_array($cfg) && empty($cfg['season'])) { $cfg['season'] = 'autumn'; q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id'])); }
        }
    }
    if ($from < 26) {                                  // 동물원: 둘레가 허전하지 않도록 나무와 덤불을 늘린다
        foreach (rows("SELECT id, bg_config FROM dw_courses WHERE bg_type = 'custom' AND name = '동물원'") as $c) {
            $cfg = json_decode((string)$c['bg_config'], true);
            if (!is_array($cfg) || (int)$cfg['trees'] > 200) { continue; }
            $cfg['trees'] = 320; $cfg['bushes'] = 420; $cfg['flowers'] = 1800;
            q('UPDATE dw_courses SET bg_config = ? WHERE id = ?', array(json_encode($cfg), $c['id']));
        }
    }
    if ($from < 27) {                                  // 아파트 단지 코스 (꾸미기 묶음 'apt')
        if (!val("SELECT COUNT(*) FROM dw_courses WHERE name = '아파트 단지'")) {
            $cfg = array_merge(bg_defaults(), array('w' => 260, 'd' => 130, 'ground' => 'grass', 'path' => 'curve', 'pathSurface' => 'paving',
                'trees' => 120, 'bushes' => 220, 'benches' => 14, 'lamps' => 20, 'flowers' => 700, 'pond' => 0, 'sea' => 'none',
                'hills' => 'none', 'theme' => 'apt', 'season' => 'summer'));
            q("INSERT INTO dw_courses (name, description, start_x, start_z, heading, is_active, sort, bg_type, bg_config) VALUES (?, ?, -100, 0, 90, 1, 100, 'custom', ?)",
                array('아파트 단지', '아파트 사이로 난 단지 안 산책로. 놀이터와 작은 공원, 연못을 지납니다', json_encode($cfg)));
        }
    }
    if ($from < 28) {                                  // 산책 사진첩
        db()->exec("CREATE TABLE IF NOT EXISTS dw_photos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            dog_name VARCHAR(40) NOT NULL DEFAULT '',
            course_name VARCHAR(60) NOT NULL DEFAULT '',
            distance DECIMAL(8,1) NOT NULL DEFAULT 0,
            file_path VARCHAR(190) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY k_user (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 29) {                                  // 휴대폰 위치로 재는 실제 산책 기록
        db()->exec("CREATE TABLE IF NOT EXISTS dw_real_walks (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            guest_id VARCHAR(40) NOT NULL DEFAULT '',
            dog_name VARCHAR(40) NOT NULL DEFAULT '',
            distance DECIMAL(9,1) NOT NULL DEFAULT 0,
            duration INT UNSIGNED NOT NULL DEFAULT 0,
            points INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY k_user (user_id, id),
            KEY k_guest (guest_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 30) {                                  // 실제 산책의 걸은 길(좌표)
        if (!dw_has_column('dw_real_walks', 'path')) { db()->exec('ALTER TABLE dw_real_walks ADD path MEDIUMTEXT NULL AFTER duration'); }
    }
    if ($from < 31) {                                  // 보호자 남자 모델 (Tripo 로 만들고 Mixamo 뼈대로 리깅)
        $mp = 'assets/models/owner_man.glb';
        if (is_file(DW_ROOT . '/' . $mp) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($mp))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, 0, 1, 20, ?)',
                array('owner', '보호자-남자', '편한 차림의 남자 보호자 (키 175cm)', $mp, 1.75, 0, 1.0, 3.0, now()));
        }
        q("UPDATE dw_models SET name = '보호자-여자' WHERE kind = 'owner' AND name = '보호자'");
    }
    if ($from < 32) {                                  // 배경(코스)마다 세우는 광고판
        if (!dw_has_column('dw_courses', 'ad_count')) { db()->exec('ALTER TABLE dw_courses ADD ad_count TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER sort'); }
        db()->exec("CREATE TABLE IF NOT EXISTS dw_ads (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            course_id INT UNSIGNED NOT NULL,
            slot TINYINT UNSIGNED NOT NULL DEFAULT 1,
            title VARCHAR(60) NOT NULL DEFAULT '',
            image_path VARCHAR(190) NOT NULL DEFAULT '',
            link_url VARCHAR(300) NOT NULL DEFAULT '',
            is_active TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            UNIQUE KEY u_slot (course_id, slot)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        q('UPDATE dw_courses SET ad_count = 2 WHERE ad_count = 0');     // 배경마다 광고판 두 개로 시작 (관리자 > 광고판에서 바꾼다)
    }
    if ($from < 33) {                                  // 애견상점: 강아지가 입는 물건과 간식
        db()->exec("CREATE TABLE IF NOT EXISTS dw_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(10) NOT NULL DEFAULT 'wear',
            slot VARCHAR(10) NOT NULL DEFAULT 'body',
            name VARCHAR(60) NOT NULL,
            description VARCHAR(200) NOT NULL DEFAULT '',
            model_path VARCHAR(190) NOT NULL DEFAULT '',
            thumb_path VARCHAR(190) NOT NULL DEFAULT '',
            price INT NOT NULL DEFAULT 0,
            amount INT NOT NULL DEFAULT 0,
            buy_url VARCHAR(300) NOT NULL DEFAULT '',
            fit_scale DECIMAL(5,2) NOT NULL DEFAULT 1.00,
            off_x DECIMAL(5,2) NOT NULL DEFAULT 0,
            off_y DECIMAL(5,2) NOT NULL DEFAULT 0,
            off_z DECIMAL(5,2) NOT NULL DEFAULT 0,
            rot SMALLINT NOT NULL DEFAULT 0,
            is_active TINYINT NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 50,
            created_at DATETIME NOT NULL,
            KEY k_kind (kind, slot, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_user_items (
            user_id INT UNSIGNED NOT NULL,
            item_id INT UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, item_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        foreach (array('wear_body', 'wear_head', 'wear_face', 'wear_neck') as $c) {
            if (!dw_has_column('dw_users', $c)) { db()->exec('ALTER TABLE dw_users ADD ' . $c . ' INT UNSIGNED NULL'); }
        }
        if (!dw_has_column('dw_users', 'treat_bonus')) { db()->exec('ALTER TABLE dw_users ADD treat_bonus INT NOT NULL DEFAULT 0'); }
        // 처음 들어가는 물건 (Blender 로 만든 기본 물건). 사진은 assets/img/item/
        $seed = array(
            // 종류, 자리, 이름, 설명, 파일, 값, 크기, 위아래, 앞뒤, 개수
            array('wear', 'body', '빨간 티셔츠', '가볍게 걸치는 줄무늬 티셔츠', 'tee', 300, 1.15, 0, 0, 0),
            array('wear', 'body', '패딩 조끼', '쌀쌀한 날 입는 누빔 패딩', 'padding', 800, 1.15, 0, 0, 0),
            array('wear', 'body', '노란 우비', '비 오는 날 모자까지 달린 우비', 'raincoat', 900, 1.15, 0, 0, 0),
            array('wear', 'head', '야구모자', '챙이 있는 남색 모자', 'cap', 400, 0.85, -0.3, 0, 0),
            array('wear', 'head', '산타모자', '겨울에 어울리는 빨간 모자', 'santa', 500, 0.95, -0.25, 0, 0),
            array('wear', 'head', '토끼 귀 머리띠', '쫑긋한 분홍 토끼 귀', 'earband', 600, 0.95, -0.2, 0, 0),
            array('wear', 'face', '선글라스', '햇살 좋은 날 쓰는 선글라스', 'sunglass', 700, 0.8, 0, 0, 0),
            array('wear', 'neck', '반다나', '목에 두르는 빨간 반다나', 'bandana', 200, 1.1, 0, 0, 0),
            array('wear', 'neck', '목도리', '포근한 초록 목도리', 'scarf', 500, 1.1, 0, 0, 0),
            array('treat', '', '간식 한 봉지', '사 두면 산책할 때 간식이 10개 늘어납니다', 'treatjar', 150, 1, 0, 0, 10),
        );
        foreach ($seed as $i => $m) {
            $mp = 'assets/models/shop/' . $m[4] . '.glb';
            $tp = 'assets/img/item/' . $m[4] . '.png';
            if (val('SELECT COUNT(*) FROM dw_items WHERE name = ?', array($m[2]))) { continue; }
            q('INSERT INTO dw_items (kind, slot, name, description, model_path, thumb_path, price, amount, buy_url, fit_scale, off_x, off_y, off_z, rot, is_active, sort, created_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'\', ?, 0, ?, ?, 0, 1, ?, ?)',
                array($m[0], $m[1], $m[2], $m[3], is_file(DW_ROOT . '/' . $mp) ? $mp : '', is_file(DW_ROOT . '/' . $tp) ? $tp : '',
                    $m[5], $m[9], $m[6], $m[7], $m[8], ($i + 1) * 10, now()));
        }
    }
    if ($from < 34) {                                  // 꽃무늬 조끼 (분홍 꽃무늬 천에 흰 테두리)
        $mp = 'assets/models/shop/vest_flower.glb';
        $tp = 'assets/img/item/vest_flower.png';
        if (is_file(DW_ROOT . '/' . $mp) && !val('SELECT COUNT(*) FROM dw_items WHERE model_path = ?', array($mp))) {
            q('INSERT INTO dw_items (kind, slot, name, description, model_path, thumb_path, price, amount, buy_url, fit_scale, off_x, off_y, off_z, rot, is_active, sort, created_at)
               VALUES (?, ?, ?, ?, ?, ?, ?, 0, \'\', ?, 0, 0.40, 0.40, 0, 1, ?, ?)',
                array('wear', 'body', '꽃무늬 조끼', '분홍 꽃무늬 천에 파이핑과 똑딱단추를 단 민소매 조끼', $mp, is_file(DW_ROOT . '/' . $tp) ? $tp : '', 700, 1.30, 35, now()));
        }
    }
    if ($from < 35) {                                  // 꽃무늬 조끼가 몸에 제대로 얹히도록 자리 보정
        q("UPDATE dw_items SET fit_scale = 1.30, off_y = 0.40, off_z = 0.40 WHERE model_path = 'assets/models/shop/vest_flower.glb'");
    }
    if ($from < 36) {                                  // 옷 입은 강아지 모델 (모델에 옷이 붙어 있고 무늬 텍스처만 갈아 끼운다)
        foreach (array("dress_model VARCHAR(190) NOT NULL DEFAULT ''", "dress_tex VARCHAR(190) NOT NULL DEFAULT ''", "dress_dog_id INT UNSIGNED NOT NULL DEFAULT 0") as $c) {
            $nm = substr($c, 0, strpos($c, ' '));
            if (!dw_has_column('dw_items', $nm)) { db()->exec('ALTER TABLE dw_items ADD ' . $c . ' AFTER model_path'); }
        }
        $dog = val("SELECT id FROM dw_models WHERE kind = 'dog' AND file_path = 'assets/models/dog.glb'");
        $mp = 'assets/models/dress/dog_vest.glb';
        if ($dog && is_file(DW_ROOT . '/' . $mp)) {
            $seed = array(
                array('말티푸 꽃무늬 조끼', '분홍 바탕에 작은 들꽃을 깐 누빔 조끼', 'flower', 700),
                array('말티푸 체크 조끼', '빨간 깅엄 체크 조끼', 'check', 600),
                array('말티푸 패딩 조끼', '남색 누빔 패딩 조끼', 'padding', 800),
                array('말티푸 빨강 조끼', '단색 빨강 조끼', 'red', 500),
                array('말티푸 초록 조끼', '단색 초록 조끼', 'green', 500),
            );
            $sort = 40;
            foreach ($seed as $s) {
                $tx = 'assets/models/dress/dog_vest_' . $s[2] . '.jpg';
                $th = 'assets/img/item/dress_' . $s[2] . '.png';
                if (!is_file(DW_ROOT . '/' . $tx)) { continue; }
                if (val('SELECT COUNT(*) FROM dw_items WHERE dress_tex = ?', array($tx))) { continue; }
                q('INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, fit_scale, off_x, off_y, off_z, rot, is_active, sort, created_at)
                   VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, 0, \'\', 1, 0, 0, 0, 0, 1, ?, ?)',
                    array('wear', 'body', $s[0], $s[1], $mp, $tx, (int)$dog, is_file(DW_ROOT . '/' . $th) ? $th : '', $s[3], $sort++, now()));
            }
        }
    }
    if ($from < 37) {                                  // 옷을 원래 말티푸 모델에 입혀 다시 만들었다 (강아지 생김새가 바뀌지 않게)
        q("UPDATE dw_items SET dress_model = 'assets/models/dress/dog_vest.glb' WHERE dress_model = 'assets/models/dress/maltipoo_vest.glb'");
        q("UPDATE dw_items SET dress_tex = REPLACE(dress_tex, 'maltipoo_vest_', 'dog_vest_') WHERE dress_tex LIKE '%/maltipoo_vest_%'");
    }
    if ($from < 38) {                                  // 골든리트리버 조끼 (옷 입은 강아지 모델 + 무늬)
        $dog = val("SELECT id FROM dw_models WHERE kind = 'dog' AND file_path = 'assets/models/golden.glb'");
        $mp = 'assets/models/dress/golden_vest.glb';
        if ($dog && is_file(DW_ROOT . '/' . $mp)) {
            $seed = array(
                array('골든 꽃무늬 조끼', '분홍 바탕에 작은 들꽃을 깐 누빔 조끼', 'flower', 700),
                array('골든 체크 조끼', '빨간 깅엄 체크 조끼', 'check', 600),
                array('골든 패딩 조끼', '남색 누빔 패딩 조끼', 'padding', 800),
                array('골든 빨강 조끼', '단색 빨강 조끼', 'red', 500),
                array('골든 초록 조끼', '단색 초록 조끼', 'green', 500),
            );
            $sort = 60;
            foreach ($seed as $s2) {
                $tx = 'assets/models/dress/golden_vest_' . $s2[2] . '.jpg';
                $th = 'assets/img/item/gdress_' . $s2[2] . '.png';
                if (!is_file(DW_ROOT . '/' . $tx)) { continue; }
                if (val('SELECT COUNT(*) FROM dw_items WHERE dress_tex = ?', array($tx))) { continue; }
                q('INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, fit_scale, off_x, off_y, off_z, rot, is_active, sort, created_at)
                   VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, 0, \'\', 1, 0, 0, 0, 0, 1, ?, ?)',
                    array('wear', 'body', $s2[0], $s2[1], $mp, $tx, (int)$dog, is_file(DW_ROOT . '/' . $th) ? $th : '', $s2[3], $sort++, now()));
            }
        }
    }
    if ($from < 39) {                                  // 조끼를 강아지 몸에서 직접 떠서 다시 만들었다 (강아지 생김새가 그대로 유지된다)
        foreach (array('dog_vest' => 'assets/models/dog.glb', 'golden_vest' => 'assets/models/golden.glb') as $stem => $dogf) {
            $dog = val('SELECT id FROM dw_models WHERE kind = \'dog\' AND file_path = ?', array($dogf));
            $mp = 'assets/models/dress/' . $stem . '.glb';
            if (!$dog || !is_file(DW_ROOT . '/' . $mp)) { continue; }
            $tx = 'assets/models/dress/' . $stem . '_gingham.jpg';
            $th = 'assets/img/item/' . ($stem === 'dog_vest' ? 'dress' : 'gdress') . '_gingham.png';
            $nm = ($stem === 'dog_vest' ? '말티푸' : '골든') . ' 체크 꽃 조끼';
            if (is_file(DW_ROOT . '/' . $tx) && !val('SELECT COUNT(*) FROM dw_items WHERE dress_tex = ?', array($tx))) {
                q('INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, fit_scale, off_x, off_y, off_z, rot, is_active, sort, created_at)
                   VALUES (?, ?, ?, ?, \'\', ?, ?, ?, ?, ?, 0, \'\', 1, 0, 0, 0, 0, 1, ?, ?)',
                    array('wear', 'body', $nm, '감청 깅엄 체크에 빨간 꽃을 수놓은 조끼', $mp, $tx, (int)$dog, is_file(DW_ROOT . '/' . $th) ? $th : '', 650, 70, now()));
            }
        }
    }
    if ($from < 40) {                                  // 상점을 두 구역(포인트 상점 / 쇼핑몰)으로 나눈다. 옷은 무늬 한 장만 올리면 모든 강아지가 입는다
        foreach (array("section VARCHAR(8) NOT NULL DEFAULT 'point'", "mall_price VARCHAR(40) NOT NULL DEFAULT ''", "dress_cfg VARCHAR(400) NOT NULL DEFAULT ''") as $c) {
            $nm = substr($c, 0, strpos($c, ' '));
            if (!dw_has_column('dw_items', $nm)) { db()->exec('ALTER TABLE dw_items ADD ' . $c . ' AFTER buy_url'); }
        }
        // 지금까지 올려 둔 옷(등에 입히는 물건)은 모두 지운다. 새 방식(관리자 > 옷 올리기)으로 다시 올린다.
        // 산 사람의 기록도 함께 지워진다 (포인트는 돌려주지 않는다)
        $gone = array();
        foreach (rows("SELECT * FROM dw_items WHERE kind = 'wear' AND slot = 'body'") as $it) {
            $gone[] = (int)$it['id'];
            foreach (array('thumb_path', 'dress_tex', 'dress_model', 'model_path') as $c) {         // 관리자가 올린 파일(uploads/)만 지운다
                $p = (string)$it[$c];
                if (strpos($p, 'uploads/') === 0 && strpos($p, '..') === false && is_file(DW_ROOT . '/' . $p)) { @unlink(DW_ROOT . '/' . $p); }
            }
        }
        if ($gone) {
            $in = implode(',', $gone);
            q('DELETE FROM dw_user_items WHERE item_id IN (' . $in . ')');
            q('DELETE FROM dw_items WHERE id IN (' . $in . ')');
        }
        q('UPDATE dw_users SET wear_body = NULL WHERE wear_body IS NOT NULL');
    }
    if ($from < 41) {                                  // 상점 구역은 물건 종류가 정한다: 입는 물건·간식 = 포인트 상점, 쇼핑몰 상품 = 링크(사러 가기). 쇼핑몰에는 입혀 보기가 없다
        // 1) 예전에 입는 물건·간식에 붙여 둔 '사러 가기' 주소는 (구역이 쇼핑몰이었든 포인트 상점이었든) 쇼핑몰 구역의 링크 상품으로 옮겨 둔다
        foreach (rows("SELECT * FROM dw_items WHERE kind IN ('wear', 'treat') AND buy_url <> ''") as $it) {
            if (!ad_url_ok($it['buy_url'])) { continue; }
            $th = (string)$it['thumb_path'];
            if (strpos($th, 'uploads/') === 0 && strpos($th, '..') === false && is_file(DW_ROOT . '/' . $th)) {        // 올린 사진은 따로 복사해 둔다 (한쪽을 지워도 다른 쪽이 남도록)
                $np = 'uploads/items/' . date('ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . pathinfo($th, PATHINFO_EXTENSION);
                $th = @copy(DW_ROOT . '/' . $th, DW_ROOT . '/' . $np) ? $np : '';
            } elseif (strpos($th, 'assets/') !== 0) { $th = ''; }
            q("INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, section, mall_price, dress_cfg, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
               VALUES ('link', '', ?, ?, '', '', '', 0, ?, 0, 0, ?, 'mall', ?, '', 1, 0, 0, 0, 0, ?, ?, ?)",
                array($it['name'], $it['description'], $th, $it['buy_url'], (string)$it['mall_price'], (int)$it['sort'] + 1, (int)$it['is_active'], now()));
        }
        // 2) 입는 물건·간식은 모두 포인트 상점으로 (쇼핑몰에 올려 두었던 옷·모자는 값 0 = 무료 물건이 되니 필요하면 값을 매기세요). 주소·가격 표시는 링크 상품에만 둔다
        q("UPDATE dw_items SET section = 'point', buy_url = '', mall_price = '' WHERE kind IN ('wear', 'treat')");
        q("UPDATE dw_items SET section = 'mall' WHERE kind = 'link'");
        // 3) 쇼핑몰 안내 문구가 예전 기본 문구 그대로면 새 기본 문구로
        if (val("SELECT v FROM dw_settings WHERE k = 'mall_note'") === '마음에 드는 옷을 무료로 입혀 보고, 쇼핑몰에서 구매하세요.') {
            set_setting('mall_note', '실제 쇼핑몰 상품이에요. 마음에 드는 상품은 [사러 가기] 를 눌러 쇼핑몰에서 구매하세요.');
        }
    }
    if ($from < 42) {                                  // AI 동물병원: 질문과 답, 쓴 포인트
        db()->exec("CREATE TABLE IF NOT EXISTS dw_vet_chat (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            sid VARCHAR(24) NOT NULL DEFAULT '',
            question TEXT NOT NULL,
            answer TEXT NOT NULL,
            cost INT NOT NULL DEFAULT 0,
            model VARCHAR(60) NOT NULL DEFAULT '',
            tok_in INT UNSIGNED NOT NULL DEFAULT 0,
            tok_out INT UNSIGNED NOT NULL DEFAULT 0,
            ok TINYINT NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            KEY ix_user (user_id, id),
            KEY ix_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 43) {                                  // 하트 선글라스: 얼굴 자리 물건이라 강아지마다 머리 크기를 재서 씌운다 (모든 강아지)
        if (!val("SELECT 1 FROM dw_items WHERE model_path = 'assets/models/shop/heart_glasses.glb'")) {
            q("INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, section, mall_price, dress_cfg, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
               VALUES ('wear', 'face', '하트 선글라스', '빨간 하트 모양 선글라스. 모든 강아지가 쓸 수 있어요', 'assets/models/shop/heart_glasses.glb', '', '', 0, 'assets/img/item/heart_glasses.png', 600, 0, '', 'point', '', '', 1.35, 0, 0.05, 0.5, 0, 71, 1, ?)", array(now()));
        }
    }
    if ($from < 44) {
        $pb = 'assets/models/pitbull.glb';
        if (is_file(DW_ROOT . '/' . $pb) && !val('SELECT COUNT(*) FROM dw_models WHERE file_path = ?', array($pb))) {
            q('INSERT INTO dw_models (kind, name, description, file_path, thumb_path, height, rot, walk_ref, run_ref, price, is_active, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, 70, ?)',
                array('dog', '핏불테리어', '푸른 회색 짧은 털에 가슴이 하얀 근육질 핏불테리어', $pb, is_file(DW_ROOT . '/assets/img/dog_pitbull.jpg') ? 'assets/img/dog_pitbull.jpg' : null, 0.55, 0, 0.85, 3.2, now()));
        }
    }
    if ($from < 45) {                                  // 루돌프 머리띠: 모자 자리 물건이라 강아지마다 머리 크기를 재서 씌운다 (모든 강아지)
        if (!val("SELECT 1 FROM dw_items WHERE model_path = 'assets/models/shop/rudolph_band.glb'")) {
            q("INSERT INTO dw_items (kind, slot, name, description, model_path, dress_model, dress_tex, dress_dog_id, thumb_path, price, amount, buy_url, section, mall_price, dress_cfg, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
               VALUES ('wear', 'head', '루돌프 머리띠', '빨간 뿔과 귀가 달린 크리스마스 머리띠. 모든 강아지가 쓸 수 있어요', 'assets/models/shop/rudolph_band.glb', '', '', 0, 'assets/img/item/rudolph_band.png', 500, 0, '', 'point', '', '', 1.0, 0, 0, 0, 0, 72, 1, ?)", array(now()));
        }
    }
    if ($from < 46) {                                  // 아이디·비밀번호 찾기: 요청 기록(횟수 제한)과 비밀번호 재설정 링크의 열쇠(해시만 저장, 30분, 한 번)
        db()->exec("CREATE TABLE IF NOT EXISTS dw_find (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            kind ENUM('id','pw') NOT NULL,
            user_id INT UNSIGNED NULL,
            email VARCHAR(120) NOT NULL,
            token_hash CHAR(64) NULL,
            expires_at DATETIME NULL,
            used_at DATETIME NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY ix_token (token_hash), KEY ix_email (email, created_at), KEY ix_ip (ip, created_at), KEY ix_user (user_id, kind)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 47) {                                  // 산책이야기: 붙은 쪽지, 그리고 심사한 기록(통과·거절 이유·토큰). status 1 = 공개, 0 = 관리자가 숨김
        db()->exec("CREATE TABLE IF NOT EXISTS dw_stories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            nickname VARCHAR(30) NOT NULL,
            dog_name VARCHAR(20) NOT NULL DEFAULT '',
            body VARCHAR(600) NOT NULL,
            photo_path VARCHAR(160) NULL,
            color TINYINT NOT NULL DEFAULT 0,
            status TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            KEY ix_list (status, id), KEY ix_user (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_story_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            body VARCHAR(600) NOT NULL,
            has_photo TINYINT(1) NOT NULL DEFAULT 0,
            ok TINYINT(1) NOT NULL DEFAULT 0,
            why VARCHAR(12) NOT NULL DEFAULT '',
            detail VARCHAR(300) NOT NULL DEFAULT '',
            tok_in INT UNSIGNED NOT NULL DEFAULT 0,
            tok_out INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            KEY ix_user (user_id, created_at), KEY ix_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 48) {                                  // 애견카페 파라솔 의자: 앉은 의자(1~12, 0 = 서 있음)와 앉은 때. 대화는 탁자(1~4)별로 나눈다
        if (!dw_has_column('dw_presence', 'seat')) { db()->exec('ALTER TABLE dw_presence ADD COLUMN seat TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD COLUMN seat_at INT UNSIGNED NOT NULL DEFAULT 0'); }
        if (!dw_has_column('dw_cafe_chat', 'tbl')) { db()->exec('ALTER TABLE dw_cafe_chat ADD COLUMN tbl TINYINT UNSIGNED NOT NULL DEFAULT 0, ADD KEY ix_tbl (room, tbl, id)'); }
    }
    if ($from < 49) {                                  // 선물 상자: 누가 언제 열어 무엇을 받았는지 (하루 개수 제한과 통계에 쓴다)
        db()->exec("CREATE TABLE IF NOT EXISTS dw_gifts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            kind ENUM('point','item') NOT NULL,
            amount INT NOT NULL DEFAULT 0,
            item_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            KEY ix_user (user_id, created_at), KEY ix_time (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 50) {                                  // 기기별 계정
        if (!dw_has_column('dw_users', 'device')) { db()->exec("ALTER TABLE dw_users ADD COLUMN device TINYINT(1) NOT NULL DEFAULT 0 AFTER status"); }
        if (!dw_has_column('dw_users', 'reg_ip')) { db()->exec("ALTER TABLE dw_users ADD COLUMN reg_ip VARCHAR(45) NULL AFTER device, ADD KEY ix_regip (reg_ip, created_at)"); }
    }
    if ($from < 51) {                                  // 접속 인원: 화면이 열려 있는 동안 30초마다 알린다
        db()->exec("CREATE TABLE IF NOT EXISTS dw_online (
            vid CHAR(16) NOT NULL PRIMARY KEY,
            seen INT UNSIGNED NOT NULL,
            KEY ix_seen (seen)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 52) {                                  // 산책이야기 예시 쪽지: 운영진이 쓴 글이라는 것이 보이게 '도그워크 예시'로 붙인다
        if (!dw_has_column('dw_stories', 'sample')) { db()->exec('ALTER TABLE dw_stories ADD COLUMN sample TINYINT(1) NOT NULL DEFAULT 0 AFTER status'); }
        if (!(int)val('SELECT COUNT(*) FROM dw_stories WHERE sample = 1')) {
            $admin = (int)val("SELECT id FROM dw_users WHERE role = 'admin' ORDER BY id LIMIT 1");
            $list = array(
                array('호두', '오늘 한강에서 바람이 시원해서 호두가 귀를 펄럭이며 뛰었어요. 다리 밑 그늘에서 잠깐 쉬었다 가니 딱 좋네요 🐾', 2, 6, 7),
                array('두부', '서울숲 흙길은 발바닥이 편한지 두부가 냄새 맡느라 한 걸음에 세 번씩 멈춰요. 오늘은 천천히 걷는 날!', 4, 5, 15),
                array('콩이', '노을 산책 처음 해 봤는데 하늘이 주황색으로 물들어서 사진을 몇 장이나 찍었는지 몰라요. 콩이도 얌전히 기다려 줬어요.', 1, 5, 18),
                array('보리', '보리가 공 던지기에 빠져서 오늘 산책은 거의 공놀이였어요 ㅎㅎ 돌아오는 길엔 물 꼭 챙기기!', 3, 4, 8),
                array('밤이', '밤 산책은 가로등 불빛이 예뻐요. 다만 어두우니 목줄은 짧게, 반짝이 목걸이 하나 있으면 든든합니다.', 0, 4, 21),
                array('초코', '해운대 바닷길 걸었어요. 초코가 파도 소리에 깜짝 놀라 제 뒤에 숨었는데 금방 적응해서 신나게 걸었답니다 🌊', 5, 3, 11),
                array('라떼', '오늘 라떼한테 루돌프 머리띠 씌워 봤어요. 지나가는 보호자분들이 다들 웃어 주셔서 기분 좋은 산책이었어요 🦌', 2, 3, 16),
                array('감자', '제주 해안길 코스 강추해요. 길이 넓어서 감자가 마음껏 뛰고, 중간중간 벤치에서 쉬어 가기 좋아요.', 4, 2, 10),
                array('모카', '모카는 아파트 단지 한 바퀴가 딱 맞는 체력이에요. 짧아도 매일 나가는 게 중요하다고 하더라고요!', 1, 1, 20),
                array('하루', '비 그친 뒤 산책은 냄새가 많아서 그런지 하루가 엄청 신나 해요. 집에 와서 발 닦아 주는 것까지 산책 끝 ✔️', 3, 0, 9),
            );
            foreach ($list as $i => $s) {
                $at = date('Y-m-d', time() - $s[3] * 86400) . ' ' . sprintf('%02d:%02d:00', $s[4], ($i * 17 + 5) % 60);
                q('INSERT INTO dw_stories (user_id, nickname, dog_name, body, photo_path, color, status, sample, created_at) VALUES (?, ?, ?, ?, NULL, ?, 1, 1, ?)',
                    array($admin, '도그워크 예시', $s[0], $s[1], $s[2], $at));
            }
        }
    }
    if ($from < 53) {                                  // 맞춤 굿즈
        db()->exec("CREATE TABLE IF NOT EXISTS dw_goods_products (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(40) NOT NULL,
            description VARCHAR(300) NOT NULL DEFAULT '',
            price INT NOT NULL DEFAULT 0,
            sizes VARCHAR(120) NOT NULL DEFAULT '',
            colors VARCHAR(160) NOT NULL DEFAULT '',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_goods_styles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(40) NOT NULL,
            description VARCHAR(200) NOT NULL DEFAULT '',
            sample_path VARCHAR(160) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_goods_orders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_no VARCHAR(20) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            product_id INT UNSIGNED NULL,
            product_name VARCHAR(40) NOT NULL DEFAULT '',
            style_name VARCHAR(40) NOT NULL DEFAULT '',
            size VARCHAR(20) NOT NULL DEFAULT '',
            color VARCHAR(20) NOT NULL DEFAULT '',
            qty SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            dog_name VARCHAR(20) NOT NULL DEFAULT '',
            text_on VARCHAR(40) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'new',
            price INT NOT NULL DEFAULT 0,
            ship_fee INT NOT NULL DEFAULT 0,
            payer VARCHAR(30) NOT NULL DEFAULT '',
            contact_name VARCHAR(30) NOT NULL DEFAULT '',
            contact_phone VARCHAR(20) NOT NULL DEFAULT '',
            zipcode VARCHAR(10) NOT NULL DEFAULT '',
            addr1 VARCHAR(200) NOT NULL DEFAULT '',
            addr2 VARCHAR(120) NOT NULL DEFAULT '',
            ship_memo VARCHAR(120) NOT NULL DEFAULT '',
            courier VARCHAR(20) NOT NULL DEFAULT '',
            tracking VARCHAR(40) NOT NULL DEFAULT '',
            admin_memo VARCHAR(500) NOT NULL DEFAULT '',
            unread_user SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            unread_admin SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_no (order_no), KEY ix_user (user_id, id), KEY ix_status (status, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_goods_msgs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            sender VARCHAR(6) NOT NULL,
            body VARCHAR(1000) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            KEY ix_order (order_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        db()->exec("CREATE TABLE IF NOT EXISTS dw_goods_files (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            msg_id INT UNSIGNED NULL,
            kind VARCHAR(6) NOT NULL DEFAULT 'photo',
            path VARCHAR(160) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY ix_order (order_id, id), KEY ix_msg (msg_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        if (!(int)val('SELECT COUNT(*) FROM dw_goods_products')) {
            $cl = '화이트,블랙,크림,네이비'; $sz = 'S,M,L,XL,2XL';
            foreach (array(array('반팔 티셔츠', '면 100% 반팔. 가슴 또는 등판에 크게 찍어 드려요.', 29000, $sz, $cl), array('맨투맨', '기모 맨투맨. 쌀쌀한 날 산책할 때 딱이에요.', 39000, $sz, $cl),
                array('후드티', '도톰한 후드티. 앞판 가운데에 찍어 드려요.', 45000, $sz, $cl), array('에코백', '캔버스 에코백. 산책 간식·배변봉투 넣기 좋아요.', 19000, '', '내추럴,블랙')) as $i => $p) {
                q('INSERT INTO dw_goods_products (name, description, price, sizes, colors, sort) VALUES (?, ?, ?, ?, ?, ?)', array($p[0], $p[1], $p[2], $p[3], $p[4], $i + 1));
            }
        }
        if (!(int)val('SELECT COUNT(*) FROM dw_goods_styles')) {
            foreach (array(array('얼굴 누끼 + 이름', '얼굴만 깔끔하게 오려 이름 글씨와 함께'), array('수채화', '번지는 물감 느낌의 부드러운 그림'), array('팝아트', '쨍한 색 배경의 앤디워홀 느낌'),
                array('라인 드로잉', '한 줄 선으로 그린 세련된 그림'), array('카툰 캐릭터', '귀여운 만화 캐릭터처럼'), array('빈티지 스탬프', '도장·우표처럼 오래된 인쇄 느낌'),
                array('크레용 낙서', '아이가 그린 듯한 크레용 그림'), array('미니멀 아이콘', '작은 아이콘처럼 단순하게'), array('사진 그대로', '사진을 다듬어 그대로'), array('디자이너에게 맡기기', '사진을 보고 가장 잘 어울리게')) as $i => $s) {
                q('INSERT INTO dw_goods_styles (name, description, sort) VALUES (?, ?, ?)', array($s[0], $s[1], $i + 1));
            }
        }
    }
    if ($from < 54) {                                  // 애견카페 주문
        if (!dw_has_column('dw_presence', 'food')) { db()->exec("ALTER TABLE dw_presence ADD COLUMN food VARCHAR(40) NOT NULL DEFAULT ''"); }
    }
    if ($from < 55) {                                  // 실제 산책 자세히
        if (!dw_has_column('dw_real_walks', 'moving')) { db()->exec("ALTER TABLE dw_real_walks ADD COLUMN moving INT UNSIGNED NOT NULL DEFAULT 0 AFTER duration"); }
        if (!dw_has_column('dw_real_walks', 'kcal')) { db()->exec("ALTER TABLE dw_real_walks ADD COLUMN kcal SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER moving"); }
        if (!dw_has_column('dw_real_walks', 'weight')) { db()->exec("ALTER TABLE dw_real_walks ADD COLUMN weight DECIMAL(4,1) NOT NULL DEFAULT 0 AFTER kcal"); }
        if (!dw_has_column('dw_real_walks', 'events')) { db()->exec("ALTER TABLE dw_real_walks ADD COLUMN events TEXT NULL AFTER path"); }
        if (!dw_has_column('dw_users', 'dog_weight')) { db()->exec("ALTER TABLE dw_users ADD COLUMN dog_weight DECIMAL(4,1) NULL"); }
    }
    if ($from < 56) {                                  // 상담 읽어 주기: 회원별 하루 서버 음성 사용량
        db()->exec("CREATE TABLE IF NOT EXISTS dw_tts_use (
            user_id INT UNSIGNED NOT NULL, day DATE NOT NULL, chars INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id, day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 57) {                                  // 게임장 기록
        db()->exec("CREATE TABLE IF NOT EXISTS dw_game_scores (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            game VARCHAR(20) NOT NULL, user_id INT UNSIGNED NOT NULL, ms INT UNSIGNED NOT NULL, best_lap INT UNSIGNED NOT NULL DEFAULT 0,
            place TINYINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
            KEY ix_game (game, ms), KEY ix_user (user_id, game)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 58) {                                  // 강아지 음악방: 골라 둔 유튜브 영상
        db()->exec("CREATE TABLE IF NOT EXISTS dw_mroom (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cat VARCHAR(20) NOT NULL, yt_id VARCHAR(11) NOT NULL, title VARCHAR(200) NOT NULL DEFAULT '', channel VARCHAR(120) NOT NULL DEFAULT '',
            secs INT UNSIGNED NOT NULL DEFAULT 0, sort INT NOT NULL DEFAULT 0, is_active TINYINT(1) NOT NULL DEFAULT 1, plays INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_cat_yt (cat, yt_id), KEY ix_cat (cat, is_active, sort)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 59) {                                  // 애견신문: 하루 한 호, 네이버 뉴스에서 모은 기사
        db()->exec("CREATE TABLE IF NOT EXISTS dw_news (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            day DATE NOT NULL, section VARCHAR(30) NOT NULL DEFAULT '', title VARCHAR(200) NOT NULL, descr VARCHAR(400) NOT NULL DEFAULT '',
            link VARCHAR(500) NOT NULL, nlink VARCHAR(500) NOT NULL DEFAULT '', press VARCHAR(40) NOT NULL DEFAULT '',
            pub_at DATETIME NOT NULL, sort INT NOT NULL DEFAULT 0, pick TINYINT(1) NOT NULL DEFAULT 0, hidden TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL,
            KEY ix_day (day, hidden, pub_at), KEY ix_link (link(190))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    if ($from < 60) {                                  // 애견신문: 1면 기사의 원문 대표 사진 주소 (NULL = 아직 안 찾아봄, '' = 없음)
        try { db()->exec("ALTER TABLE dw_news ADD img VARCHAR(500) NULL DEFAULT NULL"); } catch (Exception $e) { }
    }
    set_setting('schema_ver', DW_SCHEMA);
}
