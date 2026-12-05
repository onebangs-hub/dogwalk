<?php
/**
 * 도그워크(DogWalk) - 예약 실행 (산책 알림, 기록 정리, 애견신문 새 소식 모으기)
 *   웹:  cron.php?key=관리자 화면에 나오는 키      명령줄:  php cron.php
 *   작업 스케줄러에 걸지 않아도, 사이트에 접속이 있으면 5분마다 뒤에서(화면을 기다리게 하지 않고) 스스로 부른다 (inc/bootstrap.php maybe_cron)
 */
if (PHP_SAPI === 'cli') { $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['SCRIPT_NAME'] = '/cron.php'; }
define('DW_NO_SESSION', 1);
require __DIR__ . '/inc/bootstrap.php';
require_once __DIR__ . '/inc/notify.php';
$cli = PHP_SAPI === 'cli';
if (!$cli && ((string)setting('cron_key') === '' || !hash_equals((string)setting('cron_key'), (string)get('key')))) { http_response_code(403); echo 'forbidden'; exit; }
@set_time_limit(300);
if (!$cli) {                               // 부른 쪽은 'ok' 두 글자만 받고 바로 끊는다. 끊겨도 끝까지 한다
    ignore_user_abort(true);
    header('Content-Type: text/plain; charset=utf-8');
    header('Connection: close');
    header('Content-Length: 2');
    while (ob_get_level() > 0) { @ob_end_flush(); }
    echo 'ok'; @flush();
}
// 두 요청이 겹쳐 같은 일을 두 번 하지 않게
if (!(int)val("SELECT GET_LOCK('dw_cron', 0)")) { exit; }
set_setting('last_cron', time());
$n = 0;
try { $n = run_scheduled(); } catch (Exception $e) { }
try { require_once DW_ROOT . '/inc/news.php'; news_auto(); } catch (Exception $e) { }      // 애견신문: 오늘 호 새 소식 더하기
val("SELECT RELEASE_LOCK('dw_cron')");
if ($cli) { echo 'ok ' . date('Y-m-d H:i:s') . ' sent=' . $n . "\n"; }
