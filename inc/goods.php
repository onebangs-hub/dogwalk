<?php
/**
 * 도그워크(DogWalk) - 맞춤 굿즈 공통 함수
 *   보호자가 강아지 사진을 올려 옷·가방 제작을 요청하면, 관리자와 대화(시안 주고받기)를 거쳐 결제 → 제작 → 발송까지 진행한다.
 *   올린 사진과 시안은 웹에서 바로 열리지 않는 data/goods/ 에 두고 goods_file.php 를 거쳐 본인과 관리자에게만 보여 준다.
 */
require_once __DIR__ . '/bootstrap.php';

/** 진행 상태: 키 => array(이름, 보호자에게 보이는 설명) */
function goods_statuses()
{
    return array(
        'new'     => array('요청 접수', '요청을 받았어요. 디자이너가 사진을 살펴보고 곧 연락드릴게요.'),
        'talk'    => array('상담 중', '디자이너와 이야기하는 중이에요. 궁금한 점은 아래 대화창에 남겨 주세요.'),
        'draft'   => array('시안 확인', '시안을 보내 드렸어요. 마음에 들면 [이 시안으로 확정]을, 고칠 곳이 있으면 대화창에 적어 주세요.'),
        'fixed'   => array('시안 확정', '시안이 확정되었어요. 받으실 주소를 적어 주시면 결제 금액을 안내해 드릴게요.'),
        'pay'     => array('결제 대기', '아래 안내대로 결제해 주시고 [입금했어요]를 눌러 주세요.'),
        'paid'    => array('결제 확인', '결제를 확인했어요. 곧 제작을 시작해요.'),
        'making'  => array('제작 중', '정성껏 만들고 있어요.'),
        'shipped' => array('발송', '보내 드렸어요. 아래 운송장 번호로 배송 상황을 볼 수 있어요.'),
        'done'    => array('완료', '잘 받으셨나요? 산책할 때 꼭 입혀 주세요!'),
        'cancel'  => array('취소', '요청이 취소되었어요.'),
    );
}
function goods_status_name($k) { $s = goods_statuses(); return isset($s[$k]) ? $s[$k][0] : $k; }
/** 보호자가 아직 고칠 수 있는 단계 (주소·내용 바꾸기, 취소) */
function goods_open_for_user($o) { return in_array($o['status'], array('new', 'talk', 'draft', 'fixed', 'pay'), true); }

function goods_products($all = false) { return rows('SELECT * FROM dw_goods_products' . ($all ? '' : ' WHERE is_active = 1') . ' ORDER BY sort, id'); }
function goods_styles($all = false) { return rows('SELECT * FROM dw_goods_styles' . ($all ? '' : ' WHERE is_active = 1') . ' ORDER BY sort, id'); }
function goods_list_opts($s) { $o = array(); foreach (explode(',', (string)$s) as $v) { $v = trim($v); if ($v !== '') { $o[] = $v; } } return $o; }

/** 결제 금액(상품 금액 × 수량 + 배송비) */
function goods_total($o) { return (int)$o['price'] + (int)$o['ship_fee']; }
function goods_ship_fee_for($price)
{
    $free = (int)setting('goods_free_ship', 50000);
    return $free > 0 && $price >= $free ? 0 : (int)setting('goods_ship_fee', 3000);
}

/** 주문 번호: G + 날짜 + 4자리 (사람이 불러 주기 쉬운 길이) */
function goods_new_no()
{
    for ($i = 0; $i < 20; $i++) {
        $no = 'G' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        if (!val('SELECT 1 FROM dw_goods_orders WHERE order_no = ?', array($no))) { return $no; }
    }
    return 'G' . date('ymdHis');
}

/**
 * 올린 사진 하나를 확인해 data/goods/{주문}/ 에 JPEG 로 다시 저장한다 (긴 쪽 2400px 까지, 촬영 위치 같은 덧붙은 정보는 빠진다).
 * $f: $_FILES 의 한 항목. 성공하면 array(true, 경로), 실패하면 array(false, 이유)
 */
function goods_save_image($f, $orderId)
{
    if (!is_array($f) || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) { return array(false, '사진을 골라 주세요.'); }
    if ($f['error'] !== UPLOAD_ERR_OK) { return array(false, $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? '사진이 너무 커요. (' . ini_get('upload_max_filesize') . ' 까지)' : '사진을 올리지 못했어요.'); }
    if ($f['size'] > 20 * 1048576) { return array(false, '사진은 한 장에 20MB 까지 올릴 수 있어요.'); }
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF), true)) {
        return array(false, 'JPG·PNG·WEBP 사진만 올릴 수 있어요. (아이폰 HEIC 사진은 [가장 호환성 높은 형식]으로 바꿔 올려 주세요)');
    }
    if ($info[0] * $info[1] > 60000000) { return array(false, '사진이 너무 커요. 조금 줄여서 올려 주세요.'); }
    $src = @imagecreatefromstring(file_get_contents($f['tmp_name']));
    if (!$src) { return array(false, '사진을 읽지 못했어요.'); }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {          // 휴대폰 사진이 옆으로 눕지 않게 바로 세운다
        $ex = @exif_read_data($f['tmp_name']);
        $or = is_array($ex) && isset($ex['Orientation']) ? (int)$ex['Orientation'] : 1;
        if ($or === 3) { $src = imagerotate($src, 180, 0); } elseif ($or === 6) { $src = imagerotate($src, -90, 0); } elseif ($or === 8) { $src = imagerotate($src, 90, 0); }
    }
    $w = imagesx($src); $h = imagesy($src); $k = min(1, 2400 / max($w, $h));
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));                   // 투명한 PNG 는 흰 바탕으로
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dir = 'data/goods/' . (int)$orderId;
    if (!is_dir(DW_ROOT . '/' . $dir)) { @mkdir(DW_ROOT . '/' . $dir, 0755, true); }
    $rel = $dir . '/' . date('ymdHis') . '_' . bin2hex(random_bytes(6)) . '.jpg';
    $ok = @imagejpeg($dst, DW_ROOT . '/' . $rel, 88);
    imagedestroy($src); imagedestroy($dst);
    return $ok ? array(true, $rel) : array(false, 'data 폴더에 쓰기 권한이 없어 사진을 저장하지 못했어요.');
}
/** $_FILES[$field] (여러 장) 을 펼쳐 한 장씩 */
function goods_files_in($field)
{
    $out = array();
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]['name'])) { return $out; }
    foreach ($_FILES[$field]['name'] as $i => $n) {
        if ($_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) { continue; }
        $out[] = array('name' => $n, 'tmp_name' => $_FILES[$field]['tmp_name'][$i], 'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i]);
    }
    return $out;
}

/** 대화 한 줄 남기기 + 상대에게 안 읽은 표시. 사진 경로들은 같은 줄에 붙는다 */
function goods_msg($order, $sender, $body, $paths = array(), $kind = 'photo')
{
    $t = now();
    q('INSERT INTO dw_goods_msgs (order_id, sender, body, created_at) VALUES (?, ?, ?, ?)', array($order['id'], $sender, mb_substr((string)$body, 0, 1000), $t));
    $mid = (int)db()->lastInsertId();
    foreach ($paths as $p) { q('INSERT INTO dw_goods_files (order_id, msg_id, kind, path, created_at) VALUES (?, ?, ?, ?, ?)', array($order['id'], $mid, $kind, $p, $t)); }
    if ($sender === 'admin') { q('UPDATE dw_goods_orders SET unread_user = unread_user + 1, updated_at = ? WHERE id = ?', array($t, $order['id'])); }
    elseif ($sender === 'user') { q('UPDATE dw_goods_orders SET unread_admin = unread_admin + 1, updated_at = ? WHERE id = ?', array($t, $order['id'])); }
    else { q('UPDATE dw_goods_orders SET updated_at = ? WHERE id = ?', array($t, $order['id'])); }
    return $mid;
}
/** 관리자가 답하거나 상태를 바꾸면 보호자 기기로 알림 (푸시를 켜 둔 경우) */
function goods_notify_user($order, $text)
{
    if (setting('push_enabled') !== '1') { return; }
    try {
        require_once __DIR__ . '/notify.php';
        push_send((int)$order['user_id'], 'goods', setting('goods_name', '맞춤 굿즈') . ' · ' . $order['order_no'], mb_substr($text, 0, 120), full_url('goods.php?id=' . (int)$order['id']), true);
    } catch (Exception $e) { }
}
/** 관리자 메뉴에 보일 '새 소식' 개수 */
function goods_admin_unread() { try { return (int)val("SELECT COUNT(*) FROM dw_goods_orders WHERE unread_admin > 0 OR status = 'new'"); } catch (Exception $e) { return 0; } }

/** 대화 + 붙은 사진을 시간 순으로 */
function goods_thread($orderId)
{
    $msgs = rows('SELECT * FROM dw_goods_msgs WHERE order_id = ? ORDER BY id', array($orderId));
    $files = array();
    foreach (rows('SELECT * FROM dw_goods_files WHERE order_id = ? ORDER BY id', array($orderId)) as $f) { $files[(int)$f['msg_id']][] = $f; }
    foreach ($msgs as &$m) { $m['files'] = isset($files[(int)$m['id']]) ? $files[(int)$m['id']] : array(); }
    return $msgs;
}
function goods_file_url($f) { return url('goods_file.php?id=' . (int)$f['id']); }
function goods_phone_fmt($s) { $d = goods_phone($s); return strlen($d) === 11 ? substr($d, 0, 3) . '-' . substr($d, 3, 4) . '-' . substr($d, 7) : (strlen($d) === 10 ? substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6) : $d); }
function goods_phone($s) { $d = preg_replace('/\D/', '', (string)$s); return substr($d, 0, 11); }
