<?php
/**
 * 도그워크(DogWalk) - 예약 실행 (산책 알림, 기록 정리)
 *   웹:  cron.php?key=관리자 화면에 나오는 키      명령줄:  php cron.php
 */
if (PHP_SAPI === 'cli') { $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/cron.php'; define('DW_NO_SESSION', 1); }
else { define('DW_NO_SESSION', 1); }
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/notify.php';
if (PHP_SAPI !== 'cli' && !hash_equals((string)setting('cron_key'), get('key'))) { http_response_code(403); echo 'forbidden'; exit; }
set_setting('last_cron', time());
$n = run_scheduled();
header('Content-Type: text/plain; charset=utf-8');
echo 'ok ' . date('Y-m-d H:i:s') . ' sent=' . $n . "\n";
