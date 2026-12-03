<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/manifest+json; charset=utf-8');
$icons = array();
foreach (array(192, 512) as $sz) {
    $p = 'assets/img/icon-' . $sz . '.png';
    if (is_file(DW_ROOT . '/' . $p)) { $icons[] = array('src' => url($p), 'sizes' => $sz . 'x' . $sz, 'type' => 'image/png', 'purpose' => 'any maskable'); }
}
echo json_encode(array(
    'name' => setting('pwa_name'), 'short_name' => setting('pwa_short'), 'description' => setting('site_desc'),
    'start_url' => url('index.php'), 'scope' => base_path(), 'display' => 'standalone', 'orientation' => 'any',
    'background_color' => setting('pwa_bg'), 'theme_color' => setting('pwa_theme'), 'lang' => 'ko', 'icons' => $icons,
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
