<?php
/** 쇼핑몰 상품 올리기: 실제 쇼핑몰의 상품을 하나씩 올립니다.
 *   상품 사진 + 상품 이름 + 가격 + 링크 주소 만 적으면, 게임 애견상점의 [쇼핑몰] 구역에 상품 카드가 놓입니다.
 *   회원이 카드(사진·이름·[사러 가기])를 누르면 올려 둔 링크 주소가 새 창으로 열립니다. 입혀 보기·포인트 결제는 없습니다.
 *  - 상품 = dw_items 의 kind = 'link' (section = 'mall'). 가격은 글자 그대로 보여 주는 문구(mall_price), 주소는 buy_url
 *  - 사진은 브라우저에서 줄여서 보내고(휴대폰 사진도 가볍게), 서버는 받은 그림이 진짜 그림인지 확인해 저장만 합니다
 *  - 올리기에 문제가 있으면 쓴 내용과 고른 사진을 그대로 둔 채 같은 화면에서 이유를 알려 줍니다 */
require __DIR__ . '/_layout.php';

/** 가격 칸: 숫자만(또는 ₩·원 과 함께) 적으면 29000 → 29,000원 으로 다듬고, 글을 적었으면 그대로 둔다 */
function mall_price_text($s)
{
    $s = cut($s, 40);
    $t = trim((string)preg_replace('/^₩\s*|\s*원$/u', '', $s));
    if ($t !== '' && preg_match('/^[0-9][0-9,\s]*$/', $t)) {
        $d = preg_replace('/[^0-9]/', '', $t);
        if (strlen($d) <= 12) { return number_format((float)$d) . '원'; }
    }
    return $s;
}
/** 주소 칸: https:// 를 빼고 적었으면(www.shop.com/…) 붙여 준다 */
function mall_link_fix($u)
{
    $u = trim((string)$u);
    if ($u !== '' && strpos($u, '://') === false && preg_match('#^(www\.)?[a-z0-9][a-z0-9-]*(\.[a-z0-9-]+)+(:\d+)?([/?\#].*)?$#i', $u)) { $u = 'https://' . $u; }
    return $u;
}
/** 주소에서 사이트 이름만 (https://www.shop.com/a → shop.com) */
function mall_host($u)
{
    $h = parse_url((string)$u, PHP_URL_HOST);
    return is_string($h) ? preg_replace('/^www\./i', '', $h) : '';
}

/** 스마트스토어 대표 사진을 서버가 직접 받아 uploads/items 에 저장 (긴 쪽 800px JPEG). 실패하면 '' */
function mall_fetch_image($src, $key)
{
    if (!preg_match('#^https?://[a-z0-9.-]+\.(pstatic\.net|naver\.net)/#i', $src) || !function_exists('curl_init')) { return ''; }
    $ch = curl_init($src);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 20,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36', CURLOPT_SSL_VERIFYPEER => false));
    $bin = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if (!is_string($bin) || $code !== 200 || strlen($bin) < 200 || strlen($bin) > 20 * 1048576) { return ''; }
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[0] * $info[1] > 40000000) { return ''; }
    $im = @imagecreatefromstring($bin);
    if (!$im) { return ''; }
    $w = imagesx($im); $h = imagesy($im); $k = min(1, 800 / max($w, $h)); $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh); imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $dir = 'uploads/items'; if (!is_dir(DW_ROOT . '/' . $dir)) { @mkdir(DW_ROOT . '/' . $dir, 0755, true); }
    $p = $dir . '/mall_ss_' . preg_replace('/\D/', '', $key) . '_' . bin2hex(random_bytes(3)) . '.jpg';
    $ok = @imagejpeg($out, DW_ROOT . '/' . $p, 86); imagedestroy($im); imagedestroy($out);
    return $ok ? $p : '';
}
/**
 * 스마트스토어센터 [상품 조회/수정 > 엑셀 다운로드] 파일(CSV)로 상품을 한꺼번에 올린다.
 * 판매중·전시중 상품만, 같은 상품(링크가 같은 것)은 이름·가격·사진을 새로 고친다. 결과: array(새로, 고침, 사진 실패, 건너뜀)
 */
function mall_import_csv($path, $storeBase)
{
    @set_time_limit(600);
    $raw = file_get_contents($path);
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") { $raw = substr($raw, 3); }
    if (!mb_check_encoding($raw, 'UTF-8')) { $raw = mb_convert_encoding($raw, 'UTF-8', 'CP949'); }
    $fp = fopen('php://temp', 'r+'); fwrite($fp, $raw); rewind($fp);
    $head = fgetcsv($fp);
    if (!$head) { return array(0, 0, 0, 0, '파일을 읽지 못했습니다.'); }
    $col = array_flip(array_map('trim', $head));
    foreach (array('상품번호(스마트스토어)', '상품명', '판매가', '대표이미지 URL') as $need) { if (!isset($col[$need])) { return array(0, 0, 0, 0, '스마트스토어 상품 파일이 아닌 것 같습니다. (' . $need . ' 칸이 없음)'); } }
    $g = function ($r, $k) use ($col) { return isset($col[$k], $r[$col[$k]]) ? trim($r[$col[$k]]) : ''; };
    $rowsIn = array();
    while (($r = fgetcsv($fp)) !== false) { if (count($r) > 3) { $rowsIn[] = $r; } }
    fclose($fp);
    $new = $upd = $noimg = $skip = 0;
    $sort = (int)val("SELECT COALESCE(MAX(sort), 0) FROM dw_items WHERE kind = 'link'");
    foreach ($rowsIn as $r) {
        $no = preg_replace('/\D/', '', $g($r, '상품번호(스마트스토어)'));
        $name = cut($g($r, '스마트스토어전용 상품명') !== '' ? $g($r, '스마트스토어전용 상품명') : $g($r, '상품명'), 60);
        if ($no === '' || $name === '' || ($g($r, '판매상태') !== '' && $g($r, '판매상태') !== '판매중') || ($g($r, '전시상태') !== '' && $g($r, '전시상태') !== '전시중')) { $skip++; continue; }
        $list = (int)preg_replace('/\D/', '', $g($r, '판매가')); $sale = (int)preg_replace('/\D/', '', $g($r, '할인가'));
        $price = $sale > 0 && $sale < $list ? number_format($sale) . '원 (정가 ' . number_format($list) . '원)' : number_format($list) . '원';
        $desc = cut(trim($g($r, '소분류') . ($g($r, '세분류') !== '' ? ' · ' . $g($r, '세분류') : '')), 200);
        $link = rtrim($storeBase, '/') . '/products/' . $no;
        $old = row("SELECT * FROM dw_items WHERE kind = 'link' AND buy_url = ?", array($link));
        $thumb = $old && $old['thumb_path'] !== '' && is_file(DW_ROOT . '/' . $old['thumb_path']) ? '' : mall_fetch_image($g($r, '대표이미지 URL'), $no);
        if (!$old && $thumb === '') { $noimg++; }
        if ($old) {
            q('UPDATE dw_items SET name = ?, mall_price = ?, description = ?, thumb_path = ? WHERE id = ?', array($name, $price, $desc, $thumb !== '' ? $thumb : $old['thumb_path'], $old['id']));
            $upd++;
        } else {
            $sort += 10;
            q("INSERT INTO dw_items (kind, slot, name, description, model_path, thumb_path, price, amount, buy_url, section, mall_price, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
               VALUES ('link', '', ?, ?, '', ?, 0, 0, ?, 'mall', ?, 1, 0, 0, 0, 0, ?, 1, ?)", array($name, $desc, $thumb, $link, $price, min($sort, 9999), now()));
            $new++;
        }
    }
    return array($new, $upd, $noimg, $skip, '');
}

$formErr = false;                // 올리기·고치기에 문제가 있으면 true: 같은 화면을 쓴 내용 그대로 다시 보여 준다
$keep = null; $keepImg = '';
if (is_post()) {
    $act = post('act'); $id = (int)post('id');
    $old = $id > 0 ? row("SELECT * FROM dw_items WHERE id = ? AND kind = 'link'", array($id)) : null;
    if ($act === 'import') {                                         // 스마트스토어 상품 파일로 한꺼번에 올리기
        $base = mall_link_fix(post('store_base'));
        if (!preg_match('#^https://smartstore\.naver\.com/[A-Za-z0-9_\-]+/?$#', $base)) { flash('스토어 주소는 https://smartstore.naver.com/스토어이름 형식으로 적어 주세요.', 'warn'); back('mall.php#import'); }
        set_setting('mall_store_base', rtrim($base, '/'));
        if (empty($_FILES['csv']['tmp_name']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) { flash('상품 파일(CSV)을 골라 주세요.', 'warn'); back('mall.php#import'); }
        if (strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION)) !== 'csv') { flash('CSV 파일만 올릴 수 있습니다. (엑셀은 [다른 이름으로 저장 > CSV UTF-8])', 'warn'); back('mall.php#import'); }
        $r = mall_import_csv($_FILES['csv']['tmp_name'], $base);
        if ($r[4] !== '') { flash($r[4], 'warn'); }
        else { flash('스마트스토어 상품을 가져왔습니다. 새로 ' . $r[0] . '개, 고침 ' . $r[1] . '개' . ($r[3] ? ', 판매중이 아니라 건너뜀 ' . $r[3] . '개' : '') . ($r[2] ? ' · 사진을 받지 못한 상품 ' . $r[2] . '개는 [고치기] 에서 사진을 올려 주세요.' : '.'), $r[2] ? 'warn' : 'ok'); }
        back('mall.php#list');
    }
    if ($act === 'settings') {
        $mu = mall_link_fix(post('mall_url'));
        if ($mu !== '' && !ad_url_ok($mu)) { flash('바로가기 주소는 http:// 또는 https:// 로 시작해야 합니다. (주소는 저장하지 않았습니다)', 'warn'); $mu = (string)setting('mall_url'); }
        $_POST['mall_url'] = $mu;
        save_settings_from_post(array('mall_name' => array('text', 20), 'mall_url' => array('text', 290), 'mall_note' => array('text', 120)));
        if (trim((string)setting('mall_name')) === '') { set_setting('mall_name', '쇼핑몰'); }
        flash('쇼핑몰 설정을 저장했습니다.');
    } elseif ($act === 'toggle' && $old) {
        q('UPDATE dw_items SET is_active = 1 - is_active WHERE id = ?', array($id));
        flash($old['name'] . ($old['is_active'] ? ' 상품을 숨겼습니다. 게임에는 나오지 않습니다.' : ' 상품을 공개했습니다.'));
    } elseif ($act === 'delete' && $old) {
        shop_item_delete($old);
        flash($old['name'] . ' 상품을 지웠습니다.');
    } elseif ($act === 'move' && $old) {                            // ◀ ▶ : 이웃한 상품과 자리를 바꾼다 (순서 숫자는 10, 20, 30 … 으로 다시 매긴다)
        $ids = array();
        foreach (rows("SELECT id FROM dw_items WHERE kind = 'link' ORDER BY sort, id") as $r) { $ids[] = (int)$r['id']; }
        $i = array_search($id, $ids, true);
        $j = post('dir') === 'up' ? $i - 1 : $i + 1;
        if ($i !== false && $j >= 0 && $j < count($ids)) { $t = $ids[$i]; $ids[$i] = $ids[$j]; $ids[$j] = $t; }
        foreach ($ids as $n => $iid) { q('UPDATE dw_items SET sort = ? WHERE id = ?', array(($n + 1) * 10, $iid)); }
    } elseif ($act === 'save' && ($id === 0 || $old)) {
        $name = cut(post('name'), 60);
        $price = mall_price_text(post('price'));
        $link = mall_link_fix(post('buy_url'));
        $desc = cut(post('description'), 200);
        $max = (int)val("SELECT COALESCE(MAX(sort), 0) FROM dw_items WHERE kind = 'link'");
        $sort = post('sort') === '' ? min($max + 10, 9999) : clampi(post('sort'), 0, 9999);
        $err = '';
        if ($name === '') { $err = '상품 이름을 적어 주세요.'; }
        elseif ($link === '') { $err = '상품 링크 주소를 적어 주세요. 회원이 상품을 누르면 이 주소로 갑니다.'; }
        elseif (strlen($link) > 298) { $err = '링크 주소가 너무 깁니다. 쇼핑몰의 [공유] 로 얻은 짧은 주소를 써 주세요.'; }
        elseif (!ad_url_ok($link)) { $err = '링크 주소는 https:// 로 시작하고 빈칸이 없어야 합니다. 쇼핑몰 상품 페이지의 주소를 그대로 붙여 넣어 주세요.'; }
        $thumb = '';
        if ($err === '') {                                           // 사진: 브라우저가 줄여 보낸 그림을 먼저 쓰고, 없으면 고른 파일을 그대로 받는다
            $e2 = '';
            $thumb = admin_save_image_data('img_data', 'mall_', $e2);
            if ($thumb === '' && $e2 !== '') { $err = '사진: ' . $e2; }
            elseif ($thumb === '' && !empty($_FILES['img']['name'])) {
                $tu = upload_to('img', 'uploads/items', array('jpg', 'jpeg', 'png', 'webp'), 8);
                if ($tu[0] && @getimagesize(DW_ROOT . '/' . $tu[1])) { $thumb = $tu[1]; }
                else { if ($tu[0]) { remove_upload($tu[1]); } $err = '사진: ' . ($tu[0] ? '이미지 파일이 아닙니다.' : $tu[1]); }
            }
        }
        if ($err === '' && !$old && $thumb === '') { $err = '상품 사진을 올려 주세요. 사진을 눌러 고르거나 끌어다 놓으면 됩니다.'; }
        if ($err !== '') {
            flash($err, 'warn'); $formErr = true;
            $keep = array('name' => $name, 'price' => post('price'), 'buy_url' => post('buy_url'), 'description' => $desc, 'sort' => post('sort'));
            $d = post('img_data');                                   // 고른 사진은 다시 고르지 않아도 되게 돌려 보낸다
            if ($d !== '' && strlen($d) < 12 * 1048576 && preg_match('#^data:image/(png|jpeg|webp);base64,#', $d, $m) && strspn(substr($d, strlen($m[0])), 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/=') === strlen($d) - strlen($m[0])) { $keepImg = $d; }
        } elseif ($old) {
            if ($thumb !== '' && strpos((string)$old['thumb_path'], 'uploads/') === 0) { remove_upload($old['thumb_path']); }
            q('UPDATE dw_items SET name = ?, description = ?, thumb_path = ?, buy_url = ?, mall_price = ?, sort = ? WHERE id = ?',
                array($name, $desc, $thumb !== '' ? $thumb : $old['thumb_path'], $link, $price, $sort, $id));
            flash($name . ' 상품을 고쳤습니다.');
        } else {
            q("INSERT INTO dw_items (kind, slot, name, description, model_path, thumb_path, price, amount, buy_url, section, mall_price, fit_scale, off_x, off_y, off_z, rot, sort, is_active, created_at)
               VALUES ('link', '', ?, ?, '', ?, 0, 0, ?, 'mall', ?, 1, 0, 0, 0, 0, ?, 1, ?)", array($name, $desc, $thumb, $link, $price, $sort, now()));
            flash($name . ' 상품을 올렸습니다. 게임 애견상점의 [쇼핑몰] 에 바로 나오고, 누르면 올린 링크 주소가 열립니다.');
        }
    }
    if (!$formErr) { back('mall.php#list'); }
}

$S = settings_all();
$list = rows("SELECT * FROM dw_items WHERE kind = 'link' ORDER BY sort, id");
$on = 0; foreach ($list as $it) { if ($it['is_active']) { $on++; } }
$editId = is_post() ? (int)post('id') : (int)(isset($_GET['id']) ? $_GET['id'] : 0);
$edit = $editId > 0 ? row("SELECT * FROM dw_items WHERE id = ? AND kind = 'link'", array($editId)) : null;
$maxSort = 0; foreach ($list as $it) { $maxSort = max($maxSort, (int)$it['sort']); }
$fv = $edit
    ? array('name' => $edit['name'], 'price' => $edit['mall_price'], 'buy_url' => $edit['buy_url'], 'description' => $edit['description'], 'sort' => (int)$edit['sort'])
    : array('name' => '', 'price' => '', 'buy_url' => '', 'description' => '', 'sort' => min($maxSort + 10, 9999));
if ($keep) { $fv = $keep; }
$curThumb = $edit && model_file_ok($edit['thumb_path']) ? url($edit['thumb_path']) : '';
$noMall = !$on && trim((string)$S['mall_url']) === '';

admin_head('쇼핑몰 상품', 'mall.php', '실제 쇼핑몰의 상품을 <b>하나씩</b> 올리는 곳입니다. <b>사진 · 상품 이름 · 가격 · 링크 주소</b>만 적으면 게임 애견상점의 <b>[쇼핑몰]</b> 에 상품 카드가 놓이고, 회원이 사진이나 [사러 가기] 를 누르면 <b>올려 둔 링크 주소</b>의 쇼핑몰 상품 페이지가 새 창으로 열립니다. (입혀 보기·포인트 결제는 없습니다. 강아지 옷은 <a href="dress.php">옷 올리기</a>, 모자·간식은 <a href="shop.php">애견상점</a>에서 올려요.)');
?>
<style>
#form [hidden] { display: none !important; }
#mForm .row { align-items: end; }
.mp-grid { display: grid; grid-template-columns: minmax(0, 1fr) 270px; gap: 16px; align-items: start; }
@media (max-width: 900px) { .mp-grid { grid-template-columns: 1fr; } }
.mp-drop { position: relative; display: flex; align-items: center; gap: 14px; min-height: 132px; padding: 14px; border: 2px dashed #b9c2cd; border-radius: 14px; background: #f8fafb; cursor: pointer; transition: border-color .15s, background .15s; }
.mp-drop:hover, .mp-drop.over, .mp-drop:focus-within { border-color: #2d6a4f; background: #eef7f1; }
.mp-drop input[type=file] { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
.mp-drop.has { border-style: solid; border-color: #cfd5dc; background: #fff; }
.mp-thumb { flex: 0 0 104px; width: 104px; height: 104px; border-radius: 12px; background: #eef1f4; display: grid; place-items: center; overflow: hidden; color: #9aa4b1; font-size: 34px; }
.mp-thumb img { width: 100%; height: 100%; object-fit: contain; display: block; background: #fff; }
.mp-drop-t { display: grid; gap: 3px; font-size: 13px; color: #1c2430; line-height: 1.5; }
.mp-drop-t b { font-size: 15px; } .mp-drop-t small { color: #6b7686; font-size: 12px; }
.mp-step { display: inline-grid; place-items: center; width: 22px; height: 22px; margin-right: 6px; border-radius: 50%; background: #141413; color: #fff; font-size: 12px; font-weight: 700; vertical-align: 1px; }
#mForm h3 { margin: 4px 0 0; font-size: 15px; }
#mForm details { border: 1px solid #e3e7ec; border-radius: 10px; padding: 8px 12px; background: #fafbfc; }
#mForm summary { cursor: pointer; font-size: 13px; font-weight: 600; color: #3a4452; }
#mForm details .row { margin-top: 10px; }
.mp-urlrow { display: flex; gap: 8px; align-items: center; } .mp-urlrow input { flex: 1; min-width: 0; }
.mp-sub { font-size: 12px; color: #6b7686; margin: 4px 0 0; line-height: 1.5; }
.mp-sub.bad { color: #b45309; font-weight: 600; }
/* 게임 상점 카드와 같은 모습 */
.mp-pvbox { position: sticky; top: 12px; }
.mp-card { display: flex; flex-direction: column; gap: 3px; padding: 10px; border-radius: 16px; background: #fff; border: 1px solid rgba(62, 40, 23, .14); text-align: center; width: 190px; margin: 0 auto; box-shadow: 0 2px 10px rgba(62, 40, 23, .08); }
.mp-pic { height: 104px; display: grid; place-items: center; }
.mp-pic img { max-width: 100%; max-height: 104px; object-fit: contain; }
.mp-blank { display: block; width: 72px; height: 72px; border-radius: 14px; background: rgba(62, 40, 23, .08); }
.mp-card b { font-size: 14.5px; font-weight: 700; color: #141413; word-break: break-all; }
.mp-card b.ph { color: #aab2bd; font-weight: 600; }
.mp-price { font-size: 13px; font-weight: 600; color: #c9740d; }
.mp-desc { font-size: 11.5px; line-height: 1.4; color: rgba(62, 40, 23, .55); }
.mp-btns { margin-top: 7px; }
.mp-buy { display: inline-flex; align-items: center; min-height: 34px; padding: 7px 15px; border-radius: 999px; background: #2d6a4f; color: #fff; font-size: 13px; font-weight: 700; }
.mp-go { margin: 12px 0 0; padding: 9px 12px; border-radius: 10px; background: #fff7e8; border: 1px solid rgba(239, 143, 30, .35); font-size: 12.5px; color: #5b4630; line-height: 1.55; word-break: break-all; }
.mp-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(206px, 1fr)); gap: 12px; }
.mp-item { display: flex; flex-direction: column; gap: 4px; padding: 12px; border: 1px solid #e3e7ec; border-radius: 14px; background: #fff; text-align: center; }
.mp-item.off { background: #f4f5f7; } .mp-item.off .mp-ipic, .mp-item.off b { opacity: .5; }
.mp-item.mine { border-color: #2d6a4f; box-shadow: 0 0 0 2px rgba(45, 106, 79, .25); }
.mp-ipic { height: 112px; display: grid; place-items: center; } .mp-ipic img { max-width: 100%; max-height: 112px; object-fit: contain; }
.mp-item b { font-size: 14px; word-break: break-all; }
.mp-item .acts { justify-content: center; margin-top: 6px; }
.mp-item .mv { display: inline-flex; gap: 4px; }
.mp-item .b[disabled] { opacity: .35; cursor: default; }
.mp-badges { display: flex; gap: 4px; justify-content: center; flex-wrap: wrap; min-height: 22px; }
</style>

<?php if ($noMall): ?><p class="flash warn" style="background:#fff7e8;color:#8a5a12">아직 쇼핑몰 상품이 없고 바로가기 주소도 비어 있어서, 게임 상점 창에는 <b>쇼핑몰 구역이 보이지 않습니다.</b> 아래에서 상품을 하나 올리면 나타납니다.</p><?php endif; ?>

<div class="mp-grid" id="form">
  <div class="card">
    <h2><?php echo $edit ? '상품 고치기' : '새 상품 올리기'; ?><?php if ($edit): ?> <a class="hint" href="mall.php" style="margin-left:8px">새 상품 올리기</a><?php endif; ?></h2>
    <form method="post" enctype="multipart/form-data" id="mForm" class="f" autocomplete="off">
      <?php echo csrf_field(); ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?php echo $edit ? (int)$edit['id'] : 0; ?>">
      <input type="hidden" name="img_data" id="mData" value="<?php echo h($keepImg); ?>">

      <h3><span class="mp-step">1</span>상품 사진</h3>
      <label class="mp-drop" id="mDrop" data-cur="<?php echo h($curThumb); ?>">
        <input type="file" name="img" id="mImg" accept="image/*">
        <span class="mp-thumb" id="mThumb">🖼</span>
        <span class="mp-drop-t"><b id="mDropT">사진 올리기</b><small id="mDropS">여기를 눌러 고르거나, 사진을 끌어다 놓으세요. 복사한 사진은 Ctrl+V 로 붙여넣어도 됩니다. 휴대폰 사진도 자동으로 줄여서 올려요.<?php echo $curThumb !== '' ? ' (지금 올라간 사진이 있습니다. 새로 고르면 바뀝니다)' : ''; ?></small></span>
      </label>

      <h3><span class="mp-step">2</span>상품 이름</h3>
      <label><input type="text" name="name" id="mName" maxlength="60" required value="<?php echo h($fv['name']); ?>" placeholder="체크 꽃 강아지 조끼"></label>

      <h3><span class="mp-step">3</span>가격</h3>
      <label><input type="text" name="price" id="mPrice" maxlength="40" value="<?php echo h($fv['price']); ?>" placeholder="29,000원">
        <span class="mp-sub">숫자만 적어도 됩니다 (29000 → 29,000원). “1+1 행사 19,900원” 처럼 글로 적으면 그대로 나옵니다. 비워도 됩니다.</span></label>

      <h3><span class="mp-step">4</span>링크 주소</h3>
      <label><span class="mp-urlrow"><input type="text" name="buy_url" id="mUrl" maxlength="298" required inputmode="url" value="<?php echo h($fv['buy_url']); ?>" placeholder="https://smartstore.naver.com/…"><a class="b sm" id="mTest" href="#" target="_blank" rel="noopener" hidden>열어서 확인</a></span>
        <span class="mp-sub" id="mUrlNote">쇼핑몰의 <b>상품 페이지 주소</b>를 그대로 붙여 넣으세요. 회원이 상품을 누르면 이 주소가 새 창으로 열립니다.</span></label>

      <details<?php echo ($fv['description'] !== '' || ($edit && (int)$fv['sort'] !== (int)$edit['sort'])) ? ' open' : ''; ?>><summary>설명·순서 (안 적어도 됩니다)</summary>
        <div class="row">
          <label>한 줄 설명<input type="text" name="description" id="mDesc" maxlength="200" value="<?php echo h($fv['description']); ?>" placeholder="감청 깅엄 체크에 빨간 꽃을 수놓은 조끼"></label>
          <label>순서 <small>작을수록 앞에 나옵니다</small><input type="number" name="sort" min="0" max="9999" value="<?php echo h($fv['sort']); ?>"></label>
        </div>
      </details>
      <div><button class="b pri" id="mSave"><?php echo $edit ? '저장' : '쇼핑몰에 올리기'; ?></button> <span class="hint" id="mStat"></span></div>
    </form>
  </div>

  <div class="card mp-pvbox">
    <h2>게임에서 이렇게 보여요</h2>
    <div class="mp-card">
      <div class="mp-pic"><img id="pvImg" alt="" hidden><i class="mp-blank" id="pvBlank"></i></div>
      <b id="pvName" class="ph">상품 이름</b>
      <span class="mp-price" id="pvPrice">쇼핑몰 상품</span>
      <span class="mp-desc" id="pvDesc"></span>
      <div class="mp-btns"><span class="mp-buy">사러 가기</span></div>
    </div>
    <p class="mp-go" id="pvGo">사진이나 [사러 가기] 를 누르면 <b>링크 주소</b>가 새 창으로 열립니다.</p>
  </div>
</div>

<div class="card" id="import"><h2>스마트스토어에서 한꺼번에 가져오기</h2>
  <form method="post" enctype="multipart/form-data" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="import">
    <div class="row"><label>스토어 주소<input type="text" name="store_base" value="<?php echo h(setting('mall_store_base', 'https://smartstore.naver.com/aiyo')); ?>"></label>
      <label>상품 파일 (CSV)<input type="file" name="csv" accept=".csv,text/csv" required></label></div>
    <p class="hint">스마트스토어센터 › 상품관리 › 상품 조회/수정 › [엑셀 다운로드] 로 받은 CSV 파일을 올리세요. 판매중·전시중 상품만 올라가고, 이미 올린 상품(링크가 같은 것)은 이름·가격만 새로 고칩니다. 대표 사진은 서버가 네이버에서 직접 받아 옵니다. (상품이 많으면 1~2분 걸립니다)</p>
    <div><button class="b pri" onclick="this.textContent='가져오는 중… 잠시만요';">가져오기</button></div></form>
</div>
<div class="card" id="list"><h2>올린 상품 <small class="hint"><?php echo count($list); ?>개<?php echo $list ? ' · 게임에 보이는 것 ' . $on . '개 · ◀ ▶ 로 순서를 바꿉니다' : ''; ?></small></h2>
  <?php if ($list): ?>
  <div class="mp-list">
  <?php foreach ($list as $i => $it): $okUrl = ad_url_ok($it['buy_url']); ?>
    <div class="mp-item<?php echo $it['is_active'] ? '' : ' off'; ?><?php echo $edit && (int)$edit['id'] === (int)$it['id'] ? ' mine' : ''; ?>">
      <div class="mp-ipic"><?php if (model_file_ok($it['thumb_path'])): ?><img src="<?php echo h(url($it['thumb_path'])); ?>" alt=""><?php else: ?><i class="mp-blank"></i><?php endif; ?></div>
      <b><?php echo h($it['name']); ?></b>
      <span class="mp-price"><?php echo h($it['mall_price'] !== '' ? $it['mall_price'] : '쇼핑몰 상품'); ?></span>
      <?php if ($it['description'] !== ''): ?><span class="hint"><?php echo h($it['description']); ?></span><?php endif; ?>
      <span class="hint"><?php echo $okUrl ? '→ ' . h(mall_host($it['buy_url'])) : '링크 주소가 없습니다'; ?></span>
      <div class="mp-badges"><?php echo $it['is_active'] ? badge('공개', 'ok') : badge('숨김', 'no'); ?><?php if (!$okUrl): ?><?php echo badge('주소 확인', 'no'); ?><?php endif; ?><?php if (!model_file_ok($it['thumb_path'])): ?><?php echo badge('사진 없음', 'no'); ?><?php endif; ?></div>
      <div class="acts">
        <form method="post" class="mv"><?php echo csrf_field(); ?><input type="hidden" name="act" value="move"><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
          <button class="b sm" name="dir" value="up" title="앞으로" <?php echo $i === 0 ? 'disabled' : ''; ?>>◀</button><button class="b sm" name="dir" value="down" title="뒤로" <?php echo $i === count($list) - 1 ? 'disabled' : ''; ?>>▶</button></form>
        <a class="b sm pri" href="mall.php?id=<?php echo (int)$it['id']; ?>#form">수정</a>
        <?php if ($okUrl): ?><a class="b sm" href="<?php echo h($it['buy_url']); ?>" target="_blank" rel="noopener">열기</a><?php endif; ?>
      </div>
      <div class="acts">
        <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int)$it['id']; ?>">
          <button class="b sm" name="act" value="toggle"><?php echo $it['is_active'] ? '숨기기' : '공개'; ?></button>
          <button class="b sm danger" name="act" value="delete" data-confirm="<?php echo h($it['name'] . ' 상품을 지울까요? (올린 사진도 함께 지워집니다)'); ?>">삭제</button></form>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <?php else: ?><p class="empty">아직 올린 상품이 없습니다. 위에서 사진·상품 이름·가격·링크 주소를 적어 첫 상품을 올려 보세요.</p><?php endif; ?>
</div>

<div class="card"><h2><?php echo h($S['mall_name']); ?> 구역 설정</h2>
  <form method="post" class="f"><?php echo csrf_field(); ?><input type="hidden" name="act" value="settings">
    <div class="row">
      <label>구역 이름 <small>상점 창의 두 번째 단추 글자 (예: 우리 쇼핑몰)</small><input type="text" name="mall_name" maxlength="20" value="<?php echo h($S['mall_name']); ?>"></label>
      <label>쇼핑몰 바로가기 주소 <small>구역 위쪽의 [쇼핑몰 바로가기] 단추 (비워도 됩니다)</small><input type="text" name="mall_url" maxlength="290" inputmode="url" value="<?php echo h($S['mall_url']); ?>" placeholder="https://"></label>
    </div>
    <div class="row">
      <label>안내 문구 <small>쇼핑몰 구역 위쪽에 나옵니다</small><input type="text" name="mall_note" maxlength="120" value="<?php echo h($S['mall_note']); ?>"></label>
    </div>
    <div><button class="b pri">설정 저장</button></div></form>
  <p class="hint">상품을 하나라도 올리거나 바로가기 주소를 넣으면 상점 창에 쇼핑몰 구역을 고르는 단추가 나타납니다. 둘 다 비어 있으면 포인트 상점만 보입니다.</p>
</div>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var f = $('mForm'), inp = $('mImg'), data = $('mData'), drop = $('mDrop'), cur = drop.getAttribute('data-cur') || '';
  var img = { src: data.value || cur };            // 지금 보이는 사진: 새로 고른 것(없으면 이미 올라간 것)
  var saveText = $('mSave').textContent;
  var shown = null;                                 // 화면 그림 칸에 그려 둔 사진 (바뀔 때만 다시 그린다)

  /* ---- 서버(PHP)와 같은 규칙으로 가격·주소를 다듬어 미리 보여 준다 (저장할 때는 서버가 다시 다듬는다) ---- */
  function fixUrl(u) {
    u = (u || '').trim();
    if (u && u.indexOf('://') < 0 && /^(www\.)?[a-z0-9][a-z0-9-]*(\.[a-z0-9-]+)+(:\d+)?([\/?#].*)?$/i.test(u)) { u = 'https://' + u; }
    return u;
  }
  function okUrl(u) { return /^https?:\/\/[^\s"'<>]{3,290}$/i.test(u); }
  function priceText(s) {
    s = (s || '').trim().slice(0, 40);
    var t = s.replace(/^₩\s*|\s*원$/g, '').trim();
    if (t && /^[0-9][0-9,\s]*$/.test(t)) { var d = t.replace(/[^0-9]/g, ''); if (d.length <= 12) { return Number(d).toLocaleString('en-US') + '원'; } }
    return s;
  }
  function host(u) { try { return new URL(u).host.replace(/^www\./i, ''); } catch (e) { return ''; } }

  function paint() {
    var name = $('mName').value.trim(), url = fixUrl($('mUrl').value), good = okUrl(url);
    $('pvName').textContent = name || '상품 이름'; $('pvName').className = name ? '' : 'ph';
    $('pvPrice').textContent = priceText($('mPrice').value) || '쇼핑몰 상품';
    $('pvDesc').textContent = $('mDesc').value.trim();
    var pic = $('pvImg'); pic.hidden = !img.src; $('pvBlank').hidden = !!img.src;
    if (shown !== img.src) {
      shown = img.src; var th = $('mThumb');
      if (img.src) { pic.src = img.src; th.innerHTML = ''; var im = document.createElement('img'); im.alt = ''; im.src = img.src; th.appendChild(im); } else { th.textContent = '🖼'; }
    }
    drop.classList.toggle('has', !!img.src);
    $('mDropT').textContent = img.src ? (data.value ? '사진이 준비됐어요 (다시 누르면 바꿉니다)' : '올라간 사진 (다시 누르면 바꿉니다)') : '사진 올리기';
    var go = $('pvGo'), note = $('mUrlNote'), test = $('mTest');
    if (good) { go.innerHTML = '사진이나 [사러 가기] 를 누르면 <b></b> 이(가) 새 창으로 열립니다.'; go.querySelector('b').textContent = host(url) || url; test.href = url; test.hidden = false; }
    else { go.innerHTML = '사진이나 [사러 가기] 를 누르면 <b>링크 주소</b>가 새 창으로 열립니다.'; test.hidden = true; }
    if (url && !good) { note.className = 'mp-sub bad'; note.textContent = '주소가 https:// 로 시작하고 빈칸이 없어야 합니다. 쇼핑몰 상품 페이지의 주소를 그대로 붙여 넣어 주세요.'; }
    else { note.className = 'mp-sub'; note.innerHTML = '쇼핑몰의 <b>상품 페이지 주소</b>를 그대로 붙여 넣으세요. 회원이 상품을 누르면 이 주소가 새 창으로 열립니다.'; }
  }

  /* ---- 사진 줄이기: 큰 사진도 브라우저에서 줄여 보낸다 (긴 쪽 900px, 투명한 그림은 PNG, 아니면 JPEG) ---- */
  function shrink(file) {
    return new Promise(function (res, rej) {
      var url = URL.createObjectURL(file), im = new Image();
      im.onload = function () {
        URL.revokeObjectURL(url);
        try {
          var k = Math.min(1, 900 / Math.max(im.naturalWidth, im.naturalHeight, 1));
          var w = Math.max(1, Math.round(im.naturalWidth * k)), h = Math.max(1, Math.round(im.naturalHeight * k));
          var c = document.createElement('canvas'); c.width = w; c.height = h;
          var x = c.getContext('2d'); x.drawImage(im, 0, 0, w, h);
          var alpha = false, px = x.getImageData(0, 0, w, h).data;
          for (var i = 3; i < px.length; i += 16) { if (px[i] < 250) { alpha = true; break; } }
          if (alpha) { res(c.toDataURL('image/png')); return; }
          var c2 = document.createElement('canvas'); c2.width = w; c2.height = h;         // 투명이 없으면 JPEG (흰 바탕)
          var x2 = c2.getContext('2d'); x2.fillStyle = '#fff'; x2.fillRect(0, 0, w, h); x2.drawImage(c, 0, 0);
          res(c2.toDataURL('image/jpeg', 0.88));
        } catch (e) { rej(e); }
      };
      im.onerror = function () { URL.revokeObjectURL(url); rej(new Error('read')); };
      im.src = url;
    });
  }
  function take(file) {
    if (!file) { return; }
    if (!/^image\//.test(file.type) && !/\.(jpe?g|png|webp|gif|bmp|heic)$/i.test(file.name || '')) { $('mStat').textContent = '그림 파일(jpg, png, webp)을 골라 주세요.'; return; }
    $('mStat').textContent = '사진 줄이는 중...';
    shrink(file).then(function (d) {
      data.value = d; img.src = d; $('mStat').textContent = '';
      try { inp.value = ''; } catch (e) { /* 지우지 못해도 줄인 그림을 서버가 먼저 쓴다 */ }
      paint();
    }, function () { $('mStat').textContent = '이 사진은 읽을 수 없습니다. jpg 나 png 로 바꿔서 올려 주세요.'; });
  }
  inp.addEventListener('change', function () { take(inp.files && inp.files[0]); });
  function hasFiles(e) { var t = e.dataTransfer && e.dataTransfer.types; return !!t && [].indexOf.call(t, 'Files') >= 0; }
  document.addEventListener('dragover', function (e) { if (hasFiles(e)) { e.preventDefault(); drop.classList.add('over'); } });
  document.addEventListener('dragleave', function (e) { if (!e.relatedTarget) { drop.classList.remove('over'); } });
  document.addEventListener('drop', function (e) {
    if (!hasFiles(e)) { return; }
    e.preventDefault(); drop.classList.remove('over');
    var fl = e.dataTransfer.files; if (fl && fl[0]) { take(fl[0]); }
  });
  document.addEventListener('paste', function (e) {            // 복사한 사진 붙여넣기 (글을 붙여넣는 중이면 건드리지 않는다)
    var cd = e.clipboardData; if (!cd || !cd.files || !cd.files.length) { return; }
    if ([].indexOf.call(cd.types || [], 'text/plain') >= 0) { return; }
    take(cd.files[0]); e.preventDefault();
  });

  ['mName', 'mPrice', 'mUrl', 'mDesc'].forEach(function (id) { $(id).addEventListener('input', paint); });
  f.addEventListener('submit', function (e) {
    if (!data.value && !cur && !(inp.files && inp.files.length)) { e.preventDefault(); $('mStat').textContent = '상품 사진을 올려 주세요.'; drop.scrollIntoView({ block: 'center' }); return; }
    if (data.value) { inp.disabled = true; }                    // 줄인 그림을 보내니 원래 큰 파일은 보내지 않는다
    var b = $('mSave'); b.disabled = true; b.textContent = '올리는 중...';
  });
  window.addEventListener('pageshow', function (e) {          // 뒤로 가기로 돌아왔을 때 단추가 굳어 있지 않게
    if (e.persisted) { $('mSave').disabled = false; $('mSave').textContent = saveText; inp.disabled = false; }
  });
  paint();
})();
</script>
<?php admin_foot();
