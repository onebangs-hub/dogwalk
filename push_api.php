<?php
/** 도그워크(DogWalk) - 웹 푸시: 기기 등록·해제, 서비스워커가 알림 내용을 받아 가는 곳 */
require __DIR__ . '/inc/bootstrap.php';
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) { $in = array(); }
$action = get('action');
$ep = isset($in['endpoint']) && is_string($in['endpoint']) ? $in['endpoint'] : '';
if (!preg_match('#^https://[a-z0-9.-]+/#i', $ep) || strlen($ep) > 500) { json_out(array('ok' => false, 'msg' => '잘못된 요청입니다.'), 400); }
$hash = hash('sha256', $ep);

if ($action === 'latest') {            // 서비스워커: 이 기기에 온 가장 오래된 알림 하나
    $sub = row('SELECT id FROM dw_push_subs WHERE endpoint_hash = ?', array($hash));
    $n = $sub ? row('SELECT * FROM dw_push_queue WHERE sub_id = ? ORDER BY id LIMIT 1', array($sub['id'])) : null;
    if ($n) { q('DELETE FROM dw_push_queue WHERE id = ?', array($n['id'])); }
    json_out(array('ok' => true, 'title' => $n ? $n['title'] : setting('pwa_name'), 'body' => $n ? $n['body'] : '새 소식이 있습니다.', 'url' => $n && $n['url'] ? $n['url'] : full_url('index.php')));
}
if (!isset($_SERVER['HTTP_X_CSRF']) || !hash_equals(csrf_token(), $_SERVER['HTTP_X_CSRF'])) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 403); }
$u = current_user();
if ($action === 'subscribe') {
    if (!$u) { $u = device_user(true); }               // 처음 온 기기는 알림을 켤 때 기기 계정을 만든다
    if (!$u) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    $ua = ua_info();
    q('INSERT INTO dw_push_subs (user_id, endpoint, endpoint_hash, device, browser, created_at) VALUES (?, ?, ?, ?, ?, ?)
       ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), fails = 0', array($u['id'], $ep, $hash, $ua['device'], $ua['os'] . ' · ' . $ua['browser'], now()));
    json_out(array('ok' => true));
}
if ($action === 'unsubscribe') {
    q('DELETE FROM dw_push_subs WHERE endpoint_hash = ?', array($hash));
    json_out(array('ok' => true));
}
json_out(array('ok' => false), 400);
