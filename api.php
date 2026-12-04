<?php
/**
 * 도그워크(DogWalk) - 산책 기록 API (MySQL)
 *   GET  api.php?action=list          내 기록(회원) 또는 이 기기의 기록(비회원)
 *   POST api.php?action=save  (JSON)  산책 기록 저장 + 회원이면 포인트 적립
 *   POST api.php?action=prefs (JSON)  회원의 강아지·보호자·코스·털 색 선택 저장
 *   POST api.php?action=presence (JSON)  내 위치를 알리고 같은 코스를 걷는(같은 애견카페에 있는) 회원들의 위치를 받는다
 *   POST api.php?action=cafe_say (JSON)  애견카페 안에서 다른 보호자에게 말하기
 *   POST api.php?action=photo (JSON)  산책 사진을 사진첩에 올린다 (회원)
 *   POST api.php?action=real_save (JSON)  휴대폰으로 잰 실제 산책(시간·거리·걸은 길) 기록 저장
 *   GET  api.php?action=real_path&id=  지난 실제 산책의 걸은 길 좌표
 *   POST api.php?action=shop_buy (JSON)   애견상점에서 포인트로 물건 사기 (회원)
 *   POST api.php?action=shop_wear (JSON)  산 물건을 입히거나 벗기기 (회원)
 *   POST api.php?action=vet_ask (JSON)    AI 동물병원 상담: 질문 하나에 포인트를 쓰고 Claude 의 답을 받는다 (회원)
 */
require __DIR__ . '/inc/bootstrap.php';
$u = current_user();
$gid = guest_id();
$action = get('action', 'list');
// 이 기기의 계정은 실제로 무언가를 할 때 만든다 (화면만 보고 간 방문은 계정을 만들지 않는다)
if (!$u && is_post() && in_array($action, array('save', 'dog_name', 'prefs', 'presence', 'cafe_say', 'cafe_order', 'vet_tts', 'game_score', 'photo', 'shop_buy', 'shop_wear', 'gift_open', 'vet_ask', 'real_save'), true)) {
    $raw = json_decode(file_get_contents('php://input'), true);
    if ($action === 'save') { $make = is_array($raw) && isset($raw['duration']) && is_numeric($raw['duration']) && $raw['duration'] >= 30; }   // 30초 이상 걸은 산책만
    elseif ($action === 'presence') { $make = is_array($raw) && empty($raw['leave']); csrf_check(); }
    else { $make = true; csrf_check(); }
    if ($make) { $u = device_user(true); }
}

function num_in($arr, $key, $min, $max, $isInt = true)
{
    $v = isset($arr[$key]) && is_numeric($arr[$key]) ? $arr[$key] + 0 : 0;
    $v = max($min, min($max, $v));
    return $isInt ? (int)round($v) : round($v, 1);
}

if ($action === 'list') {
    $where = $u ? 'user_id = ?' : 'user_id IS NULL AND guest_id = ?';
    $arg = array($u ? $u['id'] : $gid);
    $sum = row("SELECT COUNT(*) c, COALESCE(SUM(distance),0) d FROM dw_walks WHERE $where", $arg);
    $limit = clampi(setting('history_rows', 30), 5, 100);
    $list = array();
    foreach (rows("SELECT * FROM dw_walks WHERE $where ORDER BY id DESC LIMIT $limit", $arg) as $w) {
        $list[] = array('date' => substr($w['created_at'], 0, 16), 'name' => $w['dog_name'], 'time' => $w['time_of_day'], 'distance' => (float)$w['distance'],
            'duration' => (int)$w['duration'], 'treats' => (int)$w['treats'], 'fetches' => (int)$w['fetches'], 'pooped' => (int)$w['pooped'], 'cleaned' => (int)$w['cleaned'],
            'happiness' => (int)$w['happiness'], 'score' => (int)$w['score'], 'points' => (int)$w['points']);
    }
    json_out(array('ok' => true, 'count' => (int)$sum['c'], 'total_distance' => round((float)$sum['d'], 1), 'walks' => $list,
        'user' => $u ? array('nickname' => $u['nickname'], 'points' => (int)$u['points'], 'streak' => (int)$u['streak']) : null));
}

if ($action === 'save') {
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    track_visit('walk');
    $rec = array(
        'name' => cut(isset($in['name']) ? $in['name'] : '', 12), 'time' => in_array(isset($in['time']) ? $in['time'] : '', array('day', 'sunset', 'night'), true) ? $in['time'] : 'day',
        'distance' => num_in($in, 'distance', 0, 100000, false), 'duration' => num_in($in, 'duration', 0, 86400), 'treats' => num_in($in, 'treats', 0, 9999),
        'fetches' => num_in($in, 'fetches', 0, 9999), 'pooped' => num_in($in, 'pooped', 0, 99), 'cleaned' => num_in($in, 'cleaned', 0, 99),
        'happiness' => num_in($in, 'happiness', 0, 100), 'score' => num_in($in, 'score', 0, 100),
    );
    if ($rec['name'] === '') { $rec['name'] = '강아지'; }
    // 걸은 시간으로 갈 수 있는 거리보다 길면 줄인다 (달리기 속도의 1.3배까지)
    $maxDist = $rec['duration'] * (float)setting('run_speed', 3.6) * 1.3 + 5;
    if ($rec['distance'] > $maxDist) { $rec['distance'] = round($maxDist, 1); }

    $earned = 0; $notes = array(); $streakBonus = 0; $streak = 0;
    $pdo = db();
    $pdo->beginTransaction();
    if ($u && $rec['duration'] >= (int)setting('pt_min_seconds', 30)) {
        $today = date('Y-m-d');
        $me = row('SELECT * FROM dw_users WHERE id = ? FOR UPDATE', array($u['id']));
        $walkPt = min((int)setting('pt_walk_max', 40), (int)floor($rec['distance'] / 100) * (int)setting('pt_per_100m', 2)
            + $rec['treats'] * (int)setting('pt_treat', 0) + $rec['cleaned'] * (int)setting('pt_clean', 1));
        if ($walkPt > 0) { add_points($u['id'], $walkPt, 'walk', $rec['name'] . '와 ' . nf($rec['distance']) . 'm 산책'); $earned += $walkPt; }
        if ($me['last_walk_day'] !== $today) {
            $streak = $me['last_walk_day'] === date('Y-m-d', time() - 86400) ? (int)$me['streak'] + 1 : 1;
            q('UPDATE dw_users SET last_walk_day = ?, streak = ? WHERE id = ?', array($today, $streak, $u['id']));
            $d = (int)setting('pt_daily_first', 10);
            if ($d > 0) { add_points($u['id'], $d, 'daily', '오늘 첫 산책'); $earned += $d; $notes[] = '오늘 첫 산책 +' . $d . 'P'; }
            $sd = (int)setting('pt_streak_days', 7); $sb = (int)setting('pt_streak_bonus', 50);
            if ($sd > 0 && $sb > 0 && $streak % $sd === 0) { add_points($u['id'], $sb, 'streak', $streak . '일 연속 산책'); $earned += $sb; $streakBonus = $sb; $notes[] = $streak . '일 연속 보너스 +' . $sb . 'P'; }
        }
    }
    if ($u && $rec['name'] !== '강아지' && $rec['name'] !== (string)$u['dog_name']) { q('UPDATE dw_users SET dog_name = ? WHERE id = ?', array($rec['name'], $u['id'])); }   // 이 기기의 강아지 이름으로 남긴다
    q('INSERT INTO dw_walks (user_id, guest_id, dog_name, time_of_day, distance, duration, treats, fetches, pooped, cleaned, happiness, score, points, device, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        array($u ? $u['id'] : null, $u ? null : $gid, $rec['name'], $rec['time'], $rec['distance'], $rec['duration'], $rec['treats'], $rec['fetches'], $rec['pooped'], $rec['cleaned'],
            $rec['happiness'], $rec['score'], $earned, ua_info()['device'], now()));
    $pdo->commit();

    $bal = $u ? (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id'])) : 0;
    if ($streakBonus > 0) {
        require_once __DIR__ . '/inc/notify.php';
        notify_user($u['id'], 'streak', array('연속일' => (string)$streak, '포인트' => nf($streakBonus) . 'P', '잔액' => nf($bal) . 'P'));
    }
    if ($u) { $msg = $earned > 0 ? '기록 저장 · ' . nf($earned) . 'P 적립 (보유 ' . nf($bal) . 'P)' . ($notes ? ' · ' . implode(', ', $notes) : '') : '기록을 저장했습니다.'; }
    else { $msg = '기록을 저장했습니다.'; }
    json_out(array('ok' => true, 'record' => $rec, 'points' => $earned, 'balance' => $bal, 'msg' => $msg));
}

if ($action === 'online') {                                  // 지금 접속한 사람 수: 화면이 열린 기기가 30초마다 알린다 (70초 안에 알린 기기를 센다)
    if (ua_info()['bot']) { json_out(array('ok' => true, 'n' => 0)); }
    session_write_close();
    $t = time();
    q('INSERT INTO dw_online (vid, seen) VALUES (?, ?) ON DUPLICATE KEY UPDATE seen = VALUES(seen)', array($gid, $t));
    if (mt_rand(1, 50) === 1) { q('DELETE FROM dw_online WHERE seen < ?', array($t - 600)); }
    json_out(array('ok' => true, 'n' => (int)val('SELECT COUNT(*) FROM dw_online WHERE seen > ?', array($t - 70))));
}
if ($action === 'dog_name') {                                // 산책을 시작할 때 적은 강아지 이름을 이 기기의 계정에 남긴다
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    $in = json_decode(file_get_contents('php://input'), true);
    $nm = cut(is_array($in) && isset($in['name']) ? trim((string)$in['name']) : '', 12);
    if ($nm !== '' && $nm !== '강아지') { q('UPDATE dw_users SET dog_name = ? WHERE id = ?', array($nm, $u['id'])); }
    json_out(array('ok' => true, 'name' => $nm));
}
if ($action === 'prefs') {       // 회원의 선택 저장: 강아지, 보호자, 코스, 털 색
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    foreach (array('dog_model' => 'dog', 'owner_model' => 'owner') as $key => $kind) {
        if (!isset($in[$key])) { continue; }
        $m = row('SELECT * FROM dw_models WHERE id = ? AND kind = ? AND is_active = 1', array((int)$in[$key], $kind));
        if (!$m) { json_out(array('ok' => false, 'msg' => '고를 수 없는 모델입니다.'), 400); }
        if ($m['price'] > 0 && $u['role'] !== 'admin' && !val('SELECT 1 FROM dw_user_models WHERE user_id = ? AND model_id = ?', array($u['id'], $m['id']))) {
            json_out(array('ok' => false, 'msg' => $m['name'] . '은(는) 내 정보에서 ' . nf($m['price']) . 'P로 구입한 뒤 고를 수 있습니다.'), 403);
        }
        q('UPDATE dw_users SET ' . $kind . '_model_id = ? WHERE id = ?', array($m['id'], $u['id']));
    }
    if (isset($in['course'])) {
        $c = row('SELECT id FROM dw_courses WHERE id = ? AND is_active = 1', array((int)$in['course']));
        if (!$c) { json_out(array('ok' => false, 'msg' => '고를 수 없는 코스입니다.'), 400); }
        q('UPDATE dw_users SET course_id = ? WHERE id = ?', array($c['id'], $u['id']));
    }
    if (isset($in['dog_color'])) {
        $col = (string)$in['dog_color']; $ok = $col === 'none';
        foreach (dog_colors() as $c) { if ($c[0] === $col) { $ok = true; } }
        if (!$ok) { json_out(array('ok' => false, 'msg' => '고를 수 없는 색입니다.'), 400); }
        q('UPDATE dw_users SET dog_color = ? WHERE id = ?', array($col === 'none' ? null : $col, $u['id']));
    }
    json_out(array('ok' => true));
}

/** 카페에서 다른 회원을 제 모습으로 보여 주기 위한 모델 정보. $p: dw_presence 와 dw_users 를 묶은 한 줄 */
function cafe_model($kind, $p)
{
    static $all = null;
    if ($all === null) {
        $all = array('dog' => array(), 'owner' => array());
        foreach (rows('SELECT id, kind, file_path, height, rot, walk_ref, run_ref, price FROM dw_models WHERE is_active = 1 ORDER BY sort, id') as $m) { $all[$m['kind']][(int)$m['id']] = $m; }
    }
    $id = (int)$p[$kind === 'dog' ? 'dog_model_id' : 'owner_model_id'];
    $m = isset($all[$kind][$id]) ? $all[$kind][$id] : null;
    if ($m && $m['price'] > 0 && $p['role'] !== 'admin' && !val('SELECT 1 FROM dw_user_models WHERE user_id = ? AND model_id = ?', array($p['user_id'], $m['id']))) { $m = null; }
    if (!$m) { foreach ($all[$kind] as $x) { if ((int)$x['price'] === 0) { $m = $x; break; } } }
    if (!$m || !model_file_ok($m['file_path'])) { return null; }
    return array('src' => $m['file_path'], 'h' => (float)$m['height'], 'rot' => (float)$m['rot'], 'walk' => (float)$m['walk_ref'], 'run' => (float)$m['run_ref']);
}

if ($action === 'presence') {    // 같은 코스를 걷는(또는 같은 애견카페에 있는) 회원끼리 위치를 주고받는다 (1초쯤마다 호출)
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => true, 'others' => array())); }
    csrf_check();
    session_write_close();       // 자주 부르는 요청이라 세션 잠금을 바로 푼다
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    if (!empty($in['leave'])) { q('DELETE FROM dw_presence WHERE user_id = ?', array($u['id'])); json_out(array('ok' => true, 'others' => array())); }
    // 카페 안: 산책길의 실루엣 설정과 상관없이 서로 보인다 (카페를 쓰는 동안)
    $cafe = !empty($in['cafe']) && setting('cafe_on', '1') === '1' ? 1 : 0;
    if (!$cafe && setting('presence', '1') !== '1') { q('DELETE FROM dw_presence WHERE user_id = ?', array($u['id'])); json_out(array('ok' => true, 'cafe' => 0, 'others' => array())); }
    $course = pick_course($u);
    // 한강 코스들은 출발 지점만 다른 같은 공간이므로 한 방(0)으로 묶고, 직접 만든 배경은 코스마다 따로
    $cid = isset($course['bg_type']) && $course['bg_type'] === 'custom' ? (int)$course['id'] : 0; $t = time();
    // 강아지 이름(산책 시작 때 지은 이름): 다른 회원 화면의 이름표에 쓴다. 꺾쇠와 제어 문자는 빼고 12자까지
    $dn = isset($in['nm']) && is_string($in['nm']) ? mb_substr(trim(preg_replace('/[\x00-\x1F<>]/u', '', $in['nm'])), 0, 12) : '';
    // 파라솔 의자(1~12): 먼저 앉은 사람이 임자. 같은 의자에 둘이 앉으려 하면 늦은 쪽은 앉지 못한다 (응답의 seat 가 0)
    $seat = $cafe ? num_in($in, 'seat', 0, 12) : 0; $seatAt = 0;
    $mine = $cafe ? row('SELECT seat, seat_at FROM dw_presence WHERE user_id = ?', array($u['id'])) : null;
    if ($seat > 0) {
        $seatAt = $mine && (int)$mine['seat'] === $seat && (int)$mine['seat_at'] > 0 ? (int)$mine['seat_at'] : $t;
        $rival = row('SELECT user_id, seat_at FROM dw_presence WHERE course_id = ? AND cafe = 1 AND seat = ? AND user_id <> ? AND updated_at >= ? ORDER BY seat_at, user_id LIMIT 1', array($cid, $seat, $u['id'], $t - 20));
        if ($rival && ((int)$rival['seat_at'] < $seatAt || ((int)$rival['seat_at'] === $seatAt && (int)$rival['user_id'] < (int)$u['id']))) { $seat = 0; $seatAt = 0; }
    }
    // 탁자에 놓인 주문(food)은 cafe_order 만 쓴다. 여기서는 같은 의자에 그대로 앉아 있으면 두고, 일어나거나 자리를 옮기면 치운다
    // (food 를 seat 보다 먼저 고쳐야 바뀌기 전의 seat 와 견준다. 주문과 동시에 와도 주문이 지워지지 않게 한 문장으로 처리)
    q('INSERT INTO dw_presence (user_id, course_id, x, z, h, dx, dz, dh, sit, cafe, pose, dog_name, seat, seat_at, food, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'\', ?)'
        . ' ON DUPLICATE KEY UPDATE food = IF(VALUES(seat) > 0 AND seat = VALUES(seat), food, \'\'), course_id = VALUES(course_id), x = VALUES(x), z = VALUES(z), h = VALUES(h), dx = VALUES(dx), dz = VALUES(dz), dh = VALUES(dh),'
        . ' sit = VALUES(sit), cafe = VALUES(cafe), pose = VALUES(pose), dog_name = VALUES(dog_name), seat = VALUES(seat), seat_at = VALUES(seat_at), updated_at = VALUES(updated_at)', array($u['id'], $cid,
        num_in($in, 'x', -2000, 2000, false), num_in($in, 'z', -2000, 2000, false), round(max(-10, min(10, isset($in['h']) && is_numeric($in['h']) ? $in['h'] + 0 : 0)), 2),
        num_in($in, 'dx', -2000, 2000, false), num_in($in, 'dz', -2000, 2000, false), round(max(-10, min(10, isset($in['dh']) && is_numeric($in['dh']) ? $in['dh'] + 0 : 0)), 2),
        empty($in['sit']) ? 0 : 1, $cafe, num_in($in, 'pose', 0, 9), (string)$dn, $seat, $seatAt, $t));
    if (mt_rand(1, 60) === 1) { q('DELETE FROM dw_presence WHERE updated_at < ?', array($t - 120)); }
    $others = array();
    $sql = 'SELECT p.*, us.nickname, us.role, us.dog_model_id, us.owner_model_id, us.dog_color, COALESCE(m.height, 0.4) dog_h FROM dw_presence p JOIN dw_users us ON us.id = p.user_id LEFT JOIN dw_models m ON m.id = us.dog_model_id AND m.kind = \'dog\''
        . ' WHERE p.course_id = ? AND p.cafe = ? AND p.user_id <> ? AND p.updated_at >= ? ORDER BY p.updated_at DESC LIMIT ' . ($cafe ? 16 : 30);
    foreach (rows($sql, array($cid, $cafe, $u['id'], $t - 20)) as $p) {
        $o = array('id' => (int)$p['user_id'], 'name' => $p['nickname'], 'x' => (float)$p['x'], 'z' => (float)$p['z'], 'h' => (float)$p['h'],
            'dx' => (float)$p['dx'], 'dz' => (float)$p['dz'], 'dh' => (float)$p['dh'], 'sit' => (int)$p['sit'], 'dogH' => (float)$p['dog_h'], 'dog' => (string)$p['dog_name']);
        if ($cafe) { $o['seat'] = (int)$p['seat']; $o['food'] = isset($p['food']) ? (string)$p['food'] : ''; $o['pose'] = (int)$p['pose']; $o['col'] = (string)$p['dog_color']; $o['dm'] = cafe_model('dog', $p); $o['om'] = cafe_model('owner', $p); }
        $others[] = $o;
    }
    $out = array('ok' => true, 'cafe' => $cafe, 'others' => $others);
    if ($cafe) { $out['seat'] = $seat; }
    if ($cafe && setting('cafe_chat', '1') === '1') {             // 카페 대화: 파라솔 의자에 앉은 사람만, 같은 탁자(의자 셋)끼리만 주고받는다
        $since = isset($in['since']) && is_numeric($in['since']) ? (int)$in['since'] : -1;
        $tbl = $seat > 0 ? (int)ceil($seat / 3) : 0;
        $out['chat'] = array();
        if ($since < 0 || $tbl === 0) {                           // 서 있거나 막 앉았다: 지금까지의 이야기는 건너뛴다 (앉기 전에 오간 말은 보여 주지 않는다)
            $out['last'] = (int)val('SELECT COALESCE(MAX(id), 0) FROM dw_cafe_chat');
        } else {
            $out['last'] = $since;
            foreach (rows('SELECT id, user_id, nickname, msg FROM dw_cafe_chat WHERE room = ? AND tbl = ? AND id > ? ORDER BY id LIMIT 40', array($cid, $tbl, $since)) as $m) {
                $out['chat'][] = array('id' => (int)$m['id'], 'uid' => (int)$m['user_id'], 'name' => $m['nickname'], 'msg' => $m['msg'], 'me' => (int)$m['user_id'] === (int)$u['id'] ? 1 : 0, 'old' => 0);
                $out['last'] = max($out['last'], (int)$m['id']);
            }
        }
    }
    json_out($out);
}

if ($action === 'cafe_say') {    // 애견카페 안에서 보호자끼리 나누는 말
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    session_write_close();
    if (setting('cafe_on', '1') !== '1' || setting('cafe_chat', '1') !== '1') { json_out(array('ok' => false, 'msg' => '지금은 대화를 쓸 수 없습니다.'), 403); }
    $in = json_decode(file_get_contents('php://input'), true);
    $msg = is_array($in) && isset($in['msg']) && is_string($in['msg']) ? $in['msg'] : '';
    $msg = mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', ' ', $msg))), 0, 80);
    if ($msg === '') { json_out(array('ok' => false, 'msg' => '보낼 말을 적어 주세요.'), 400); }
    $t = time();
    $p = row('SELECT course_id, seat FROM dw_presence WHERE user_id = ? AND cafe = 1 AND updated_at >= ?', array($u['id'], $t - 30));
    if (!$p) { json_out(array('ok' => false, 'msg' => '카페 안에서만 대화할 수 있습니다.'), 403); }
    if ((int)$p['seat'] < 1) { json_out(array('ok' => false, 'msg' => '파라솔 의자에 앉으면 대화할 수 있어요.'), 403); }
    if ((int)val('SELECT COUNT(*) FROM dw_cafe_chat WHERE user_id = ? AND created_at >= ?', array($u['id'], $t - 10)) >= 5) { json_out(array('ok' => false, 'msg' => '조금 천천히 보내 주세요.'), 429); }
    foreach (preg_split('/[,\n]+/u', (string)setting('cafe_badwords', '')) as $w) {      // 관리자가 정한 금칙어는 별표로 가린다
        $w = trim($w);
        if ($w !== '') { $msg = str_ireplace($w, str_repeat('*', mb_strlen($w)), $msg); }
    }
    q('INSERT INTO dw_cafe_chat (room, tbl, user_id, nickname, msg, created_at) VALUES (?, ?, ?, ?, ?, ?)', array((int)$p['course_id'], (int)ceil((int)$p['seat'] / 3), $u['id'], $u['nickname'], $msg, $t));   // 같은 탁자에 앉은 사람에게만 간다
    $id = (int)db()->lastInsertId();
    if (mt_rand(1, 50) === 1) { q('DELETE FROM dw_cafe_chat WHERE created_at < ?', array($t - 86400 * clampi(setting('cafe_keep_days', '30'), 1, 365))); }
    json_out(array('ok' => true, 'id' => $id, 'name' => $u['nickname'], 'msg' => $msg));
}

if ($action === 'photo') {                                   // 산책 사진 올리기 (회원만)
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    $in = json_decode(file_get_contents('php://input'), true);
    $img = is_array($in) && isset($in['img']) && is_string($in['img']) ? $in['img'] : '';
    if (strpos($img, 'data:image/jpeg;base64,') !== 0) { json_out(array('ok' => false, 'msg' => '사진을 읽지 못했습니다.'), 400); }
    $raw = base64_decode(substr($img, 23), true);
    if ($raw === false || strlen($raw) < 2000 || strlen($raw) > 3500000) { json_out(array('ok' => false, 'msg' => '사진 크기가 맞지 않습니다.'), 400); }
    $info = @getimagesizefromstring($raw);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 100 || $info[0] > 4000) { json_out(array('ok' => false, 'msg' => '사진을 읽지 못했습니다.'), 400); }
    if ((int)val('SELECT COUNT(*) FROM dw_photos WHERE user_id = ? AND created_at >= ?', array($u['id'], date('Y-m-d H:i:s', time() - 60))) >= 12) {
        json_out(array('ok' => false, 'msg' => '조금 천천히 찍어 주세요.'), 429);
    }
    $dir = DW_ROOT . '/uploads/photos/' . date('Ym');
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { json_out(array('ok' => false, 'msg' => 'uploads/photos 폴더를 만들지 못했습니다.'), 500); }
    $name = date('d_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8) . '.jpg';
    if (@file_put_contents($dir . '/' . $name, $raw) === false) { json_out(array('ok' => false, 'msg' => 'uploads/photos 폴더에 쓰기 권한이 없습니다.'), 500); }
    $rel = 'uploads/photos/' . date('Ym') . '/' . $name;
    q('INSERT INTO dw_photos (user_id, dog_name, course_name, distance, file_path, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        array($u['id'], mb_substr((string)(isset($in['dog']) ? $in['dog'] : ''), 0, 40), mb_substr((string)(isset($in['course']) ? $in['course'] : ''), 0, 60),
            max(0, min(99999, (float)(isset($in['distance']) ? $in['distance'] : 0))), $rel, now()));
    $keep = 60;                                              // 한 사람당 최근 60장만 남긴다
    foreach (rows('SELECT id, file_path FROM dw_photos WHERE user_id = ? ORDER BY id DESC LIMIT 200 OFFSET ' . $keep, array($u['id'])) as $old) {
        @unlink(DW_ROOT . '/' . $old['file_path']);
        q('DELETE FROM dw_photos WHERE id = ?', array($old['id']));
    }
    json_out(array('ok' => true, 'url' => url($rel), 'album' => url('photos.php')));
}

if ($action === 'real_path') {                               // 지난 산책의 걸은 길 (본인 것만)
    $id = (int)get('id');
    $where = $u ? 'user_id = ?' : 'user_id IS NULL AND guest_id = ?';
    $w = $id ? row("SELECT path, events FROM dw_real_walks WHERE id = ? AND $where", array($id, $u ? $u['id'] : $gid)) : null;
    if (!$w) { json_out(array('ok' => false, 'msg' => '기록을 찾지 못했습니다.'), 404); }
    $pts = array();
    foreach (explode(';', (string)$w['path']) as $s) {
        $xy = explode(',', $s);
        if (count($xy) === 2 && is_numeric($xy[0]) && is_numeric($xy[1])) { $pts[] = array((float)$xy[0], (float)$xy[1]); }
    }
    $ev = $w['events'] ? json_decode($w['events'], true) : array();
    json_out(array('ok' => true, 'path' => $pts, 'events' => is_array($ev) ? $ev : array()));
}

if ($action === 'shop_buy' || $action === 'shop_wear') {      // 애견상점: 사기 / 입히기
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    if (setting('shop_on', '1') !== '1') { json_out(array('ok' => false, 'msg' => '지금은 상점을 열지 않았습니다.'), 403); }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    $id = isset($in['id']) ? (int)$in['id'] : 0;
    $it = $id ? row('SELECT * FROM dw_items WHERE id = ? AND is_active = 1', array($id)) : null;

    if ($action === 'shop_buy') {
        if (!$it) { json_out(array('ok' => false, 'msg' => '물건을 찾지 못했습니다.'), 404); }
        if ($it['kind'] === 'link') { json_out(array('ok' => false, 'msg' => '쇼핑몰 상품은 쇼핑몰에서 구매해 주세요.'), 400); }
        $has = (bool)val('SELECT 1 FROM dw_user_items WHERE user_id = ? AND item_id = ?', array($u['id'], $it['id']));
        $once = $it['kind'] === 'wear';                      // 입는 물건은 한 번만, 간식은 살 때마다 늘어난다
        if ($once && $has) { json_out(array('ok' => false, 'msg' => '이미 가지고 있습니다.'), 400); }
        $price = (int)$it['price'];
        if ($price > 0) {
            $bal = add_points($u['id'], -$price, 'buy', $it['name']);
            if ($bal === false) { json_out(array('ok' => false, 'msg' => '포인트가 모자랍니다.'), 400); }
            if ($bal === null) { json_out(array('ok' => false, 'msg' => '잠시 뒤에 다시 시도해 주세요.'), 500); }
        }
        if (!$has) { q('INSERT INTO dw_user_items (user_id, item_id, created_at) VALUES (?, ?, ?)', array($u['id'], $it['id'], now())); }
        $treats = (int)$u['treat_bonus'];
        if ($it['kind'] === 'treat') {
            $treats = min(300, $treats + max(0, (int)$it['amount']));
            q('UPDATE dw_users SET treat_bonus = ? WHERE id = ?', array($treats, $u['id']));
        }
        $pts = (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']));
        json_out(array('ok' => true, 'msg' => $it['name'] . '을(를) 샀습니다.', 'points' => $pts, 'treats' => $treats, 'id' => (int)$it['id']));
    }

    // 입히기 / 벗기기: id 가 0 이면 그 자리를 벗는다
    $slots = array('body', 'head', 'face', 'neck');
    $slot = isset($in['slot']) && in_array($in['slot'], $slots, true) ? $in['slot'] : '';
    if ($id) {
        if (!$it || $it['kind'] !== 'wear') { json_out(array('ok' => false, 'msg' => '입을 수 있는 물건이 아닙니다.'), 400); }
        if (!in_array($it['slot'], $slots, true)) { json_out(array('ok' => false, 'msg' => '입을 수 있는 물건이 아닙니다.'), 400); }
        if ((int)$it['price'] > 0 && !val('SELECT 1 FROM dw_user_items WHERE user_id = ? AND item_id = ?', array($u['id'], $it['id']))) {      // 값이 있는 물건은 사야 입힐 수 있다
            json_out(array('ok' => false, 'msg' => '먼저 사야 입힐 수 있습니다.'), 400);
        }
        $slot = $it['slot'];
    }
    if ($slot === '') { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    q('UPDATE dw_users SET wear_' . $slot . ' = ? WHERE id = ?', array($id ? $id : null, $u['id']));
    json_out(array('ok' => true, 'slot' => $slot, 'id' => $id));
}

if ($action === 'cafe_order') {                              // 애견카페: 앉은 자리에서 메뉴를 포인트로 시킨다 (clear 면 탁자를 치운다)
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    session_write_close();
    if (setting('cafe_on', '1') !== '1') { json_out(array('ok' => false, 'msg' => '지금은 카페를 열지 않았어요.'), 403); }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    $seat = num_in($in, 'seat', 0, 12);
    $p = row('SELECT seat, food FROM dw_presence WHERE user_id = ? AND cafe = 1', array($u['id']));
    if ($p && (int)$p['seat'] !== $seat) { json_out(array('ok' => false, 'msg' => '의자에 앉은 뒤 주문해 주세요.'), 400); }
    $food = $p && $p['food'] !== '' ? explode(',', $p['food']) : array();
    if (!empty($in['clear'])) {
        if ($p) { q('UPDATE dw_presence SET food = \'\' WHERE user_id = ?', array($u['id'])); }
        json_out(array('ok' => true, 'food' => '', 'points' => (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']))));
    }
    if ($seat < 1) { json_out(array('ok' => false, 'msg' => '의자에 앉은 뒤 주문해 주세요.'), 400); }
    $menu = cafe_menu(); $id = isset($in['id']) && is_string($in['id']) ? $in['id'] : '';
    if (!isset($menu[$id])) { json_out(array('ok' => false, 'msg' => '메뉴를 찾지 못했어요.'), 404); }
    $m = $menu[$id];
    if ($m['price'] > 0) {
        $bal = add_points($u['id'], -$m['price'], 'cafe', $m['name']);
        if ($bal === false) { json_out(array('ok' => false, 'msg' => '포인트가 모자라요. ' . $m['name'] . '은(는) ' . $m['price'] . 'P 예요.', 'points' => (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id'])))); }
        if ($bal === null) { json_out(array('ok' => false, 'msg' => '잠시 뒤에 다시 시도해 주세요.'), 500); }
    }
    $food[] = $id; while (count($food) > 3) { array_shift($food); }
    if ($p) { q('UPDATE dw_presence SET food = ? WHERE user_id = ?', array(implode(',', $food), $u['id'])); }
    json_out(array('ok' => true, 'food' => implode(',', $food), 'price' => $m['price'], 'points' => (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']))));
}

if ($action === 'vet_tts') {                                 // 동물병원 상담 읽어 주기: 서버 음성(mp3). 이 회원의 상담에 나온 문장만 읽는다
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    session_write_close();
    if (!tts_server_ready()) { json_out(array('ok' => false, 'msg' => '서버 음성을 쓰지 않습니다.'), 400); }
    $in = json_decode(file_get_contents('php://input'), true);
    $text = is_array($in) && isset($in['text']) && is_string($in['text']) ? trim(preg_replace('/\s+/u', ' ', $in['text'])) : '';
    $len = mb_strlen($text);
    if ($len < 1 || $len > 400) { json_out(array('ok' => false, 'msg' => '읽을 글이 올바르지 않습니다.'), 400); }
    $n = tts_norm($text);
    $okText = $n === '' || in_array($n, array('선생님', '보호자질문'), true)
        || (mb_strpos($n, '안녕하세요') === 0 && mb_strpos($n, tts_norm(setting('vet_name', '멍멍 동물병원'))) !== false && $len <= 160);   // 처음 인사
    if (!$okText) {
        $all = '';
        foreach (rows('SELECT question, answer FROM dw_vet_chat WHERE user_id = ? AND created_at > ? ORDER BY id DESC LIMIT 40', array($u['id'], date('Y-m-d H:i:s', time() - 3 * 86400))) as $r) { $all .= tts_norm($r['question']) . '|' . tts_norm($r['answer']) . '|'; }
        $okText = $n !== '' && mb_strpos($all, $n) !== false;
    }
    if (!$okText) { json_out(array('ok' => false, 'msg' => '상담 내용만 읽을 수 있어요.'), 403); }
    $eng = setting('vet_tts_engine', 'browser');
    $voice = $eng === 'google' ? setting('vet_tts_gvoice', '') : setting('vet_tts_cvoice', '');
    $key = sha1($eng . '|' . $voice . '|' . setting('vet_tts_rate', '100') . '|' . setting('vet_tts_pitch', '0') . '|' . setting('vet_tts_cemotion', '0') . '|' . $text);
    $file = DW_ROOT . '/data/tts/' . substr($key, 0, 2) . '/' . $key . '.mp3';
    $mp3 = $eng === 'google' && is_file($file) ? file_get_contents($file) : false;        // Google 은 같은 문장을 다시 쓴다 (CLOVA 는 다시 쓰기 금지)
    if ($mp3 === false) {
        $cap = (int)setting('vet_tts_daily', '3000');                                   // 회원 한 명이 하루에 서버 음성으로 듣는 글자 수
        $used = (int)val('SELECT chars FROM dw_tts_use WHERE user_id = ? AND day = CURDATE()', array($u['id']));
        if ($cap > 0 && $used + $len > $cap) { json_out(array('ok' => false, 'cap' => 1, 'msg' => '오늘 들을 수 있는 만큼 들었어요. 내일 다시 들려 드릴게요.'), 429); }
        $r = tts_synth($text);
        if (isset($r['err'])) { json_out(array('ok' => false, 'msg' => '음성을 만들지 못했어요.', 'why' => $u['role'] === 'admin' ? $r['err'] : ''), 502); }
        $mp3 = $r['mp3'];
        q('INSERT INTO dw_tts_use (user_id, day, chars) VALUES (?, CURDATE(), ?) ON DUPLICATE KEY UPDATE chars = chars + VALUES(chars)', array($u['id'], $len));
        if ($eng === 'google') { @mkdir(dirname($file), 0775, true); @file_put_contents($file, $mp3); }
    }
    header('Content-Type: audio/mpeg'); header('Content-Length: ' . strlen($mp3)); header('Cache-Control: private, max-age=86400');
    echo $mp3; exit;
}

if ($action === 'game_score') {                              // 게임장: 완주 기록 (가장 좋은 기록은 순위표에, 완주하면 하루 몇 번까지 포인트)
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    session_write_close();
    if (setting('arcade_on', '1') !== '1') { json_out(array('ok' => false, 'msg' => '지금은 게임장을 열지 않았어요.'), 403); }
    $in = json_decode(file_get_contents('php://input'), true);
    $games = arcade_games(); $g = is_array($in) && isset($in['game']) && is_string($in['game']) ? $in['game'] : '';
    if (!isset($games[$g]) || empty($games[$g]['ready'])) { json_out(array('ok' => false, 'msg' => '게임을 찾지 못했어요.'), 404); }
    $ms = num_in($in, 'ms', 0, 3600000); $lap = num_in($in, 'best_lap', 0, 3600000); $place = num_in($in, 'place', 1, 8);
    if ($ms < $games[$g]['min_ms'] || ($lap && $lap * $games[$g]['laps'] > $ms + 1000)) { json_out(array('ok' => false, 'msg' => '기록이 올바르지 않습니다.'), 400); }
    $prev = (int)val('SELECT MIN(ms) FROM dw_game_scores WHERE game = ? AND user_id = ?', array($g, $u['id']));
    q('INSERT INTO dw_game_scores (game, user_id, ms, best_lap, place, created_at) VALUES (?, ?, ?, ?, ?, ?)', array($g, $u['id'], $ms, $lap, $place, now()));
    $best = $prev ? min($prev, $ms) : $ms;
    $rank = 1 + (int)val('SELECT COUNT(*) FROM (SELECT user_id, MIN(ms) m FROM dw_game_scores WHERE game = ? GROUP BY user_id) t WHERE t.m < ?', array($g, $best));
    $pts = 0; $pt = (int)setting('game_pts', '10'); $daily = (int)setting('game_pts_daily', '3');
    if ($pt > 0 && (int)val("SELECT COUNT(*) FROM dw_point_log WHERE user_id = ? AND type = 'game' AND created_at >= CURDATE()", array($u['id'])) < $daily) {
        if (add_points($u['id'], $pt, 'game', $games[$g]['name'] . ' 완주') !== false) { $pts = $pt; }
    }
    json_out(array('ok' => true, 'best' => $best, 'newBest' => !$prev || $ms < $prev, 'rank' => $rank, 'pts' => $pts, 'points' => (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']))));
}

if ($action === 'gift_open') {                               // 산책길 선물 상자 열기 (회원만). 무엇이 나올지는 서버가 정한다: 주로 포인트, 가끔 상점의 옷·악세서리
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    csrf_check();
    session_write_close();
    if (setting('gift_on', '1') !== '1') { json_out(array('ok' => false, 'cap' => 1, 'msg' => '지금은 선물 상자가 없어요.'), 403); }
    $pdo = db();
    $pdo->beginTransaction();                                 // 같은 회원의 요청이 겹쳐도 한 번에 하나씩만 처리한다
    val('SELECT id FROM dw_users WHERE id = ? FOR UPDATE', array($u['id']));
    $daily = clampi(setting('gift_daily', 8), 0, 1000);
    $n = (int)val('SELECT COUNT(*) FROM dw_gifts WHERE user_id = ? AND created_at >= ?', array($u['id'], date('Y-m-d 00:00:00')));
    if ($daily > 0 && $n >= $daily) { $pdo->rollBack(); json_out(array('ok' => false, 'cap' => 1, 'msg' => '오늘 선물 상자는 모두 열었어요. 내일 또 만나요!'), 429); }
    $cool = clampi(setting('gift_cool', 20), 0, 3600);
    $last = val('SELECT MAX(created_at) FROM dw_gifts WHERE user_id = ?', array($u['id']));
    if ($cool > 0 && $last && time() - strtotime($last) < $cool) { $pdo->rollBack(); json_out(array('ok' => false, 'wait' => 1, 'msg' => '빈 상자였어요. 조금 더 걸으면 선물이 든 상자를 만날 수 있어요.'), 429); }
    $left = $daily > 0 ? $daily - $n - 1 : -1;                // 오늘 더 열 수 있는 수 (-1 = 제한 없음)
    $item = null;
    $pct = clampi(setting('gift_item_pct', 5), 0, 100);
    if ($pct > 0 && mt_rand(1, 100) <= $pct && setting('shop_on', '1') === '1') {             // 가끔: 아직 없는 옷·악세서리 하나
        $maxp = clampi(setting('gift_item_max', 0), 0, 100000000);
        $cands = rows("SELECT i.id, i.name FROM dw_items i LEFT JOIN dw_user_items ui ON ui.item_id = i.id AND ui.user_id = ?
            WHERE i.is_active = 1 AND i.kind = 'wear' AND i.price > 0" . ($maxp > 0 ? ' AND i.price <= ' . $maxp : '') . ' AND ui.item_id IS NULL', array($u['id']));
        if ($cands) { $item = $cands[mt_rand(0, count($cands) - 1)]; }
    }
    if ($item) {
        q('INSERT INTO dw_user_items (user_id, item_id, created_at) VALUES (?, ?, ?)', array($u['id'], $item['id'], now()));
        q("INSERT INTO dw_gifts (user_id, kind, amount, item_id, created_at) VALUES (?, 'item', 0, ?, ?)", array($u['id'], $item['id'], now()));
        $pdo->commit();
        json_out(array('ok' => true, 'kind' => 'item', 'id' => (int)$item['id'], 'name' => $item['name'], 'left' => $left));
    }
    $min = clampi(setting('gift_pt_min', 2), 1, 100000); $max = max($min, clampi(setting('gift_pt_max', 15), 1, 100000));
    $r = mt_rand(0, 10000) / 10000;
    $amt = $min + (int)floor(($max - $min + 1) * $r * $r * 0.9999);                           // 적은 포인트가 더 자주, 큰 포인트는 드물게
    $bal = add_points($u['id'], $amt, 'gift', '선물 상자');
    if (!is_int($bal)) { $pdo->rollBack(); json_out(array('ok' => false, 'msg' => '잠시 뒤에 다시 시도해 주세요.'), 500); }
    q("INSERT INTO dw_gifts (user_id, kind, amount, item_id, created_at) VALUES (?, 'point', ?, NULL, ?)", array($u['id'], $amt, now()));
    $pdo->commit();
    json_out(array('ok' => true, 'kind' => 'point', 'amount' => $amt, 'points' => $bal, 'left' => $left));
}

if ($action === 'vet_ask') {                                 // AI 동물병원 상담 (회원만). 포인트를 먼저 쓰고, 답을 받지 못하면 돌려준다
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    if (setting('vet_on', '1') !== '1') { json_out(array('ok' => false, 'msg' => '지금은 동물병원 문을 닫았어요.'), 403); }
    if (setting('vet_key', '') === '') { json_out(array('ok' => false, 'msg' => '상담 선생님이 아직 출근 전이에요. (관리자 > AI 동물병원에서 API 키를 넣어 주세요)'), 503); }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    $qtext = trim(preg_replace('/\s+/u', ' ', strip_tags(isset($in['q']) ? (string)$in['q'] : '')));
    if (mb_strlen($qtext) < 2) { json_out(array('ok' => false, 'msg' => '궁금한 점을 적어 주세요.'), 400); }
    $qtext = mb_substr($qtext, 0, 400);
    $sid = preg_match('/^[a-z0-9]{6,24}$/', isset($in['sid']) ? (string)$in['sid'] : '') ? $in['sid'] : '';
    $daily = clampi(setting('vet_daily', 30), 0, 1000);
    if ($daily > 0 && (int)val('SELECT COUNT(*) FROM dw_vet_chat WHERE user_id = ? AND ok = 1 AND created_at >= ?', array($u['id'], date('Y-m-d 00:00:00'))) >= $daily) {
        json_out(array('ok' => false, 'msg' => '오늘은 상담을 ' . $daily . '번 모두 했어요. 내일 다시 와 주세요.'), 429);
    }
    $cost = clampi(setting('vet_cost', 10), 0, 100000);
    if ($cost > 0) {
        $bal = add_points($u['id'], -$cost, 'vet', mb_substr($qtext, 0, 60));
        if ($bal === false) { json_out(array('ok' => false, 'msg' => '포인트가 모자라요. 질문 하나에 ' . $cost . 'P 가 필요해요.', 'points' => (int)$u['points']), 400); }
        if ($bal === null) { json_out(array('ok' => false, 'msg' => '잠시 뒤에 다시 시도해 주세요.'), 500); }
    }
    // 같은 상담(sid)의 앞선 질문과 답 (최근 6개)을 이어서 보낸다
    $msgs = array();
    if ($sid !== '') {
        $prev = array_reverse(rows('SELECT question, answer FROM dw_vet_chat WHERE user_id = ? AND sid = ? AND ok = 1 ORDER BY id DESC LIMIT 6', array($u['id'], $sid)));
        foreach ($prev as $p) { $msgs[] = array('role' => 'user', 'content' => $p['question']); $msgs[] = array('role' => 'assistant', 'content' => $p['answer']); }
    }
    $msgs[] = array('role' => 'user', 'content' => $qtext);
    $system = trim(setting('vet_prompt', '')) !== '' ? setting('vet_prompt') : vet_prompt_default();
    $dog = cut(isset($in['dog']) ? $in['dog'] : '', 12);
    if ($dog !== '') { $system .= "\n- 보호자의 강아지 이름은 '" . $dog . "' 입니다. 자연스럽게 이름을 불러 주어도 좋습니다."; }
    $r = vet_call($msgs, $system);
    $model = setting('vet_model', '');
    if (isset($r['err'])) {
        if ($cost > 0) { add_points($u['id'], $cost, 'vet_back', '상담 실패'); }
        q('INSERT INTO dw_vet_chat (user_id, sid, question, answer, cost, model, ok, created_at) VALUES (?, ?, ?, ?, 0, ?, 0, ?)',
            array($u['id'], $sid, $qtext, mb_substr(vet_err_text($r), 0, 600), $model, now()));
        $pts = (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']));
        $why = $u['role'] === 'admin' ? ' [관리자에게만 보임] ' . vet_err_text($r) : '';
        json_out(array('ok' => false, 'msg' => '선생님이 잠시 답하지 못했어요. 쓴 포인트는 돌려드렸어요. 잠시 뒤 다시 물어봐 주세요.' . $why, 'points' => $pts), 502);
    }
    $answer = mb_substr($r['text'], 0, 4000);
    q('INSERT INTO dw_vet_chat (user_id, sid, question, answer, cost, model, tok_in, tok_out, ok, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)',
        array($u['id'], $sid, $qtext, $answer, $cost, $model, $r['in'], $r['out'], now()));
    $pts = (int)val('SELECT points FROM dw_users WHERE id = ?', array($u['id']));
    json_out(array('ok' => true, 'answer' => $answer, 'points' => $pts, 'cost' => $cost));
}

if ($action === 'real_save') {                               // 휴대폰으로 잰 실제 산책 기록 저장 (회원만)
    if (!is_post()) { json_out(array('ok' => false, 'msg' => 'POST 요청만 가능합니다.'), 405); }
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    $in = json_decode(file_get_contents('php://input'), true);
    if (!is_array($in)) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
    $dist = num_in($in, 'distance', 0, 100000, false);
    $dur = num_in($in, 'duration', 0, 86400);
    $moving = min($dur, num_in($in, 'moving', 0, 86400));
    if ($dur < 30 || $dist < 20) { json_out(array('ok' => false, 'msg' => '30초 이상, 20m 이상 걸어야 기록으로 남습니다.'), 400); }
    if ($dist / max(1, $dur) > 5.0) { json_out(array('ok' => false, 'msg' => '기록이 올바르지 않습니다.'), 400); }
    $name = mb_substr(trim((string)(isset($in['dog']) ? $in['dog'] : '')), 0, 12);
    $kg = isset($in['weight']) && is_numeric($in['weight']) ? round(max(0, min(90, $in['weight'] + 0)), 1) : 0;
    // 걸은 길: "위도,경도;위도,경도" (소수점 6자리 = 약 10cm, 최대 3000점). 휴대폰이 잰 거리가 길보다 지나치게 길면 길의 거리로 줄인다
    $path = null; $pathM = 0; $prev = null;
    if (isset($in['path']) && is_array($in['path'])) {
        $pts = array();
        foreach ($in['path'] as $pt) {
            if (!is_array($pt) || count($pt) < 2 || !is_numeric($pt[0]) || !is_numeric($pt[1])) { continue; }
            $la = (float)$pt[0]; $lo = (float)$pt[1];
            if ($la < -90 || $la > 90 || $lo < -180 || $lo > 180) { continue; }
            if ($prev) { $pathM += geo_m($prev[0], $prev[1], $la, $lo); }
            $prev = array($la, $lo);
            $pts[] = number_format($la, 6, '.', '') . ',' . number_format($lo, 6, '.', '');
            if (count($pts) >= 3000) { break; }
        }
        if (count($pts) >= 2) { $path = implode(';', $pts); if ($dist > $pathM * 1.2 + 40) { $dist = round($pathM, 1); } }
    }
    // 산책 중 표시: 소변·대변·물·쉼 (최대 200개, 위치는 소수점 6자리)
    $events = array(); $kinds = array('pee', 'poop', 'water', 'rest');
    if (isset($in['events']) && is_array($in['events'])) {
        foreach ($in['events'] as $e) {
            if (!is_array($e) || !isset($e['k']) || !in_array($e['k'], $kinds, true)) { continue; }
            $la = isset($e['la']) && is_numeric($e['la']) ? round(max(-90, min(90, $e['la'] + 0)), 6) : null;
            $lo = isset($e['lo']) && is_numeric($e['lo']) ? round(max(-180, min(180, $e['lo'] + 0)), 6) : null;
            $events[] = array('k' => $e['k'], 's' => num_in($e, 's', 0, 86400), 'la' => $la, 'lo' => $lo);
            if (count($events) >= 200) { break; }
        }
    }
    $kcal = real_kcal($kg, $dist, $moving ? $moving : $dur);
    q('INSERT INTO dw_real_walks (user_id, guest_id, dog_name, distance, duration, moving, kcal, weight, path, events, points, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)',
        array($u['id'], '', $name, $dist, $dur, $moving, $kcal, $kg, $path, $events ? json_encode($events) : null, now()));
    $id = (int)db()->lastInsertId();
    $set = array(); $arg = array();
    if ($kg > 0) { $set[] = 'dog_weight = ?'; $arg[] = $kg; }
    if ($name !== '' && $name !== (string)$u['dog_name']) { $set[] = 'dog_name = ?'; $arg[] = $name; }
    if ($set) { $arg[] = $u['id']; q('UPDATE dw_users SET ' . implode(', ', $set) . ' WHERE id = ?', $arg); }
    $sum = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d, COALESCE(SUM(duration),0) t FROM dw_real_walks WHERE user_id = ?', array($u['id']));
    json_out(array('ok' => true, 'id' => $id, 'distance' => (float)$dist, 'kcal' => $kcal, 'count' => (int)$sum['c'], 'total_distance' => round((float)$sum['d'], 1), 'total_time' => (int)$sum['t']));
}

json_out(array('ok' => false, 'msg' => '알 수 없는 요청입니다.'), 400);
