<?php
/** 도그워크(DogWalk) 관리자 - 공통 틀과 도우미 */
require_once dirname(__DIR__) . '/inc/bootstrap.php';
$GLOBALS['admin_user'] = require_admin();
if (is_post()) { csrf_check(); }

function admin_menu()
{
    return array('index.php' => '대시보드', 'members.php' => '회원관리', 'walks.php' => '산책 기록', 'models.php' => '강아지·보호자', 'points.php' => '포인트',
        'payments.php' => '결제', 'music.php' => '배경음악', 'scene.php' => '배경·코스', 'ads.php' => '광고판', 'shop.php' => '애견상점', 'dress.php' => '옷 올리기', 'mall.php' => '쇼핑몰 상품', 'cafe.php' => '애견카페', 'vet.php' => 'AI 동물병원', 'story.php' => '산책이야기', 'mroom.php' => '음악방', 'news.php' => '애견신문', 'goods.php' => admin_goods_label(), 'kakao.php' => '알림톡', 'push.php' => '푸시 알림',
        'stats.php' => '접속 통계', 'languages.php' => '언어(번역)', 'settings.php' => '사이트 설정');
}
function admin_goods_label()                                   // 맞춤 굿즈: 새 요청·답장이 있으면 숫자를 붙인다
{
    require_once DW_ROOT . '/inc/goods.php';
    $n = goods_admin_unread();
    return '맞춤 굿즈' . ($n > 0 ? ' <b style="background:#cf4500;color:#fff;border-radius:999px;padding:0 6px;font-size:11px">' . $n . '</b>' : '');
}
function admin_head($title, $active, $lead = '')
{
    $u = $GLOBALS['admin_user'];
    ?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo h($title); ?> · 관리자 · 도그워크</title>
<link rel="icon" href="<?php echo h(asset('assets/img/icon-192.png')); ?>">
<link rel="stylesheet" href="<?php echo h(asset('assets/css/admin.css')); ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="index.php">도그워크 관리자</a>
  <button type="button" class="menu-btn" id="menuBtn" aria-label="메뉴">메뉴</button>
  <nav id="menu"><?php foreach (admin_menu() as $file => $name): ?><a href="<?php echo $file; ?>" class="<?php echo $file === $active ? 'on' : ''; ?>"><?php echo $name; ?></a><?php endforeach; ?></nav>
  <div class="top-right">
    <span><?php echo h($u['nickname']); ?></span>
    <a class="b ghost" href="<?php echo h(url('index.php')); ?>" target="_blank" rel="noopener">사이트 보기</a>
    <form method="post" action="<?php echo h(url('logout.php')); ?>"><?php echo csrf_field(); ?><button type="submit" class="b ghost">로그아웃</button></form>
  </div>
</header>
<main>
  <h1><?php echo h($title); ?></h1>
  <?php if ($lead !== ''): ?><p class="lead"><?php echo $lead; ?></p><?php endif; ?>
  <?php foreach (flash_take() as $f): ?><p class="flash <?php echo h($f[1]); ?>"><?php echo h($f[0]); ?></p><?php endforeach;
}
function admin_foot()
{
    ?>
</main>
<div id="dwLayer" class="layer hidden"><div class="box"><p id="dwLayerMsg"></p><div class="btns"><button type="button" class="b" id="dwNo">취소</button><button type="button" class="b pri" id="dwYes">확인</button></div></div></div>
<script src="<?php echo h(asset('assets/js/admin.js')); ?>"></script>
</body>
</html>
<?php
}
function back($to) { redirect('admin/' . $to); }
/** 브라우저가 줄여서 보낸 그림(data URL)을 확인해 uploads/items 에 저장한다. 성공하면 사이트 기준 경로, 없으면 '' ($err 에 이유).
 *  큰 사진도 브라우저에서 미리 줄여 보내니 휴대폰 사진도 가볍게 올라가고, 서버는 받은 그림이 진짜 그림인지 확인해서 저장만 한다 */
function admin_save_image_data($field, $prefix, &$err)
{
    $d = (string)post($field);
    if ($d === '') { return ''; }
    if (!preg_match('#^data:image/(png|jpeg|webp);base64,#', $d, $m)) { $err = '그림 형식이 맞지 않습니다.'; return ''; }
    $bin = base64_decode(substr($d, strlen($m[0])), true);
    if ($bin === false || strlen($bin) < 100 || strlen($bin) > 8 * 1048576) { $err = '그림이 너무 크거나 깨졌습니다.'; return ''; }
    $info = @getimagesizefromstring($bin);
    if (!$info || !in_array($info[2], array(IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP), true) || $info[0] > 4096 || $info[1] > 4096) { $err = '이미지 파일이 아닙니다.'; return ''; }
    $ext = $info[2] === IMAGETYPE_PNG ? 'png' : ($info[2] === IMAGETYPE_WEBP ? 'webp' : 'jpg');
    $dir = 'uploads/items';
    if (!is_dir(DW_ROOT . '/' . $dir)) { @mkdir(DW_ROOT . '/' . $dir, 0755, true); }
    $p = $dir . '/' . $prefix . date('ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!@file_put_contents(DW_ROOT . '/' . $p, $bin)) { $err = $dir . ' 폴더에 쓰기 권한이 없습니다.'; return ''; }
    return $p;
}
/** 상점 물건 하나를 지운다. 올린 파일과, 그 물건을 입고 있는 기록·산 기록도 함께 지워진다 */
function shop_item_delete($it)
{
    foreach (array('model_path', 'thumb_path', 'dress_model', 'dress_tex') as $c) { if (strpos((string)$it[$c], 'uploads/') === 0) { remove_upload($it[$c]); } }
    foreach (array('body', 'head', 'face', 'neck') as $sl) { q('UPDATE dw_users SET wear_' . $sl . ' = NULL WHERE wear_' . $sl . ' = ?', array($it['id'])); }
    q('DELETE FROM dw_user_items WHERE item_id = ?', array($it['id']));
    q('DELETE FROM dw_items WHERE id = ?', array($it['id']));
}

/** 최근 $days 일을 날짜 => 0 으로 채운 배열 */
function day_range($days)
{
    $out = array();
    for ($i = $days - 1; $i >= 0; $i--) { $out[date('Y-m-d', time() - $i * 86400)] = 0; }
    return $out;
}
function day_series($sql, $params, $days = 30)
{
    $out = day_range($days);
    foreach (rows($sql, $params) as $r) { if (isset($out[$r['d']])) { $out[$r['d']] = (float)$r['v']; } }
    return $out;
}
/** 날짜별 값을 SVG 그래프로 (type: line | bar) */
function chart_svg($series, $type = 'bar', $unit = '')
{
    $w = 520; $hgt = 170; $pl = 38; $pb = 22; $pt = 8; $n = count($series);
    $max = max(1, max($series)); $step = pow(10, floor(log10($max))); $max = ceil($max / $step * 2) / 2 * $step; if ($max < 4) { $max = 4; }
    $iw = $w - $pl - 6; $ih = $hgt - $pb - $pt;
    $s = '<svg viewBox="0 0 ' . $w . ' ' . $hgt . '" class="chart" role="img">';
    for ($g = 0; $g <= 4; $g++) {
        $y = $pt + $ih - $ih * $g / 4;
        $s .= '<line x1="' . $pl . '" x2="' . ($w - 6) . '" y1="' . $y . '" y2="' . $y . '" class="grid"/><text x="' . ($pl - 6) . '" y="' . ($y + 4) . '" text-anchor="end">' . nf($max * $g / 4) . '</text>';
    }
    $i = 0; $pts = array(); $keys = array_keys($series);
    foreach ($series as $d => $v) {
        $x = $pl + ($n > 1 ? $iw * $i / ($n - 1) : $iw / 2); $y = $pt + $ih - $ih * $v / $max;
        if ($type === 'bar') {
            $bw = max(3, $iw / $n * 0.6);
            $bx = $pl + $iw * ($i + 0.5) / $n - $bw / 2;
            if ($v > 0) { $s .= '<rect x="' . round($bx, 1) . '" y="' . round($y, 1) . '" width="' . round($bw, 1) . '" height="' . round($pt + $ih - $y, 1) . '" rx="2" class="bar"><title>' . h($d . ' · ' . nf($v) . $unit) . '</title></rect>'; }
        } else { $pts[] = round($x, 1) . ',' . round($y, 1); }
        if ($i % 7 === ($n - 1) % 7) {
            $tx = $type === 'bar' ? $pl + $iw * ($i + 0.5) / $n : $x;
            $s .= '<text x="' . round($tx, 1) . '" y="' . ($hgt - 6) . '" text-anchor="middle">' . (int)substr($d, 5, 2) . '/' . (int)substr($d, 8, 2) . '</text>';
        }
        $i++;
    }
    if ($type !== 'bar' && $pts) {
        $s .= '<polygon points="' . $pl . ',' . ($pt + $ih) . ' ' . implode(' ', $pts) . ' ' . ($pl + $iw) . ',' . ($pt + $ih) . '" class="area"/><polyline points="' . implode(' ', $pts) . '" class="line"/>';
    }
    return $s . '</svg>';
}
/** 비율 막대 목록: array(array(이름, 값)) */
function share_list($items, $unit = '명')
{
    $total = 0; foreach ($items as $it) { $total += $it[1]; }
    if (!$items || $total <= 0) { return '<p class="empty">아직 기록이 없습니다.</p>'; }
    $s = '<ul class="share">';
    foreach ($items as $it) {
        $pct = round($it[1] / $total * 100);
        $s .= '<li><span>' . h($it[0]) . '</span><i><b style="width:' . $pct . '%"></b></i><em>' . nf($it[1]) . $unit . ' ' . $pct . '%</em></li>';
    }
    return $s . '</ul>';
}
function pager($total, $per, $page, $query = array())
{
    $pages = max(1, (int)ceil($total / $per));
    if ($pages <= 1) { return ''; }
    $s = '<nav class="pager">'; $from = max(1, $page - 4); $to = min($pages, $from + 9);
    $link = function ($p, $label) use ($query, $page) {
        $query['page'] = $p;
        return '<a href="?' . h(http_build_query($query)) . '" class="' . ($p === $page ? 'on' : '') . '">' . $label . '</a>';
    };
    if ($page > 1) { $s .= $link($page - 1, '이전'); }
    for ($p = $from; $p <= $to; $p++) { $s .= $link($p, $p); }
    if ($page < $pages) { $s .= $link($page + 1, '다음'); }
    return $s . '</nav>';
}
/** 파일 올리기. 성공하면 사이트 기준 경로, 실패하면 array(false, 이유) */
function upload_to($field, $dir, $exts, $maxMb)
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) { return array(false, '파일을 골라 주세요.'); }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) { return array(false, $f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE ? '파일이 서버 업로드 한도(' . ini_get('upload_max_filesize') . ')보다 큽니다.' : '파일을 올리지 못했습니다. (오류 ' . $f['error'] . ')'); }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $exts, true)) { return array(false, '올릴 수 있는 형식: ' . implode(', ', $exts)); }
    if ($f['size'] > $maxMb * 1048576) { return array(false, '파일은 ' . $maxMb . 'MB 까지 올릴 수 있습니다.'); }
    if ($ext === 'glb') { $fp = fopen($f['tmp_name'], 'rb'); $magic = fread($fp, 4); fclose($fp); if ($magic !== 'glTF') { return array(false, 'GLB 파일이 아닙니다.'); } }
    $abs = DW_ROOT . '/' . $dir;
    if (!is_dir($abs)) { @mkdir($abs, 0755, true); }
    $name = date('ymdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!@move_uploaded_file($f['tmp_name'], $abs . '/' . $name)) { return array(false, $dir . ' 폴더에 쓰기 권한이 없습니다.'); }
    return array(true, $dir . '/' . $name, (int)$f['size']);
}
function remove_upload($path)
{
    if (strpos($path, 'uploads/') === 0 && strpos($path, '..') === false && is_file(DW_ROOT . '/' . $path)) { @unlink(DW_ROOT . '/' . $path); }
}
function fmt_dur($sec) { return sprintf('%02d:%02d', $sec / 60, $sec % 60); }
function fmt_dist($m) { return $m >= 1000 ? number_format($m / 1000, 2) . ' km' : nf($m) . ' m'; }
function badge($text, $kind = '') { return '<span class="badge ' . $kind . '">' . h($text) . '</span>'; }
