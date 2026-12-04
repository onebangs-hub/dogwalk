<?php
/**
 * 도그워크(DogWalk) - 맞춤 굿즈 사진 보기
 *   data/goods/ 의 사진(보호자가 올린 사진, 관리자가 보낸 시안)을 그 요청의 보호자와 관리자에게만 보여 준다.
 */
require __DIR__ . '/inc/goods.php';
$u = current_user();
$f = row('SELECT f.*, o.user_id FROM dw_goods_files f JOIN dw_goods_orders o ON o.id = f.order_id WHERE f.id = ?', array((int)get('id')));
if (!$f || !$u || ((int)$f['user_id'] !== (int)$u['id'] && $u['role'] !== 'admin') || strpos($f['path'], 'data/goods/') !== 0 || strpos($f['path'], '..') !== false || !is_file(DW_ROOT . '/' . $f['path'])) {
    http_response_code(404); exit('사진을 찾을 수 없어요.');
}
session_write_close();
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize(DW_ROOT . '/' . $f['path']));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
if (get('dl') === '1') { header('Content-Disposition: attachment; filename="' . basename($f['path']) . '"'); }
readfile(DW_ROOT . '/' . $f['path']);
