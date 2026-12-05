<?php
/**
 * 도그워크(DogWalk) - 공통 모듈 (PHP 7.2+)
 * DB 연결, 세션, CSRF, 로그인, 설정(DB 저장), 포인트, 접속 기록
 */
if (defined('DW_BOOT')) { return; }
define('DW_BOOT', 1);
define('DW_ROOT', dirname(__DIR__));
define('DW_SCHEMA', 60);          // DB 구조 번호 (inc/migrate.php)
date_default_timezone_set('Asia/Seoul');
mb_internal_encoding('UTF-8');

$GLOBALS['dw_config'] = require DW_ROOT . '/config.php';

/* ---------- 기본 도우미 ---------- */
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function now() { return date('Y-m-d H:i:s'); }
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function post($k, $d = '') { return isset($_POST[$k]) && !is_array($_POST[$k]) ? trim((string)$_POST[$k]) : $d; }
function get($k, $d = '') { return isset($_GET[$k]) && !is_array($_GET[$k]) ? trim((string)$_GET[$k]) : $d; }
function nf($n) { return number_format((float)$n); }
function cut($s, $len) { return mb_substr(trim(strip_tags((string)$s)), 0, $len); }
function clampi($v, $min, $max) { $v = (int)$v; return $v < $min ? $min : ($v > $max ? $max : $v); }
function clampf($v, $min, $max) { $v = (float)$v; return $v < $min ? $min : ($v > $max ? $max : $v); }

function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}
/** 사이트가 놓인 경로 (예: /dogwalk3d/). admin/ 안에서 불러도 같은 값 */
function base_path()
{
    static $b = null;
    if ($b !== null) { return $b; }
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
    if (substr($dir, -6) === '/admin') { $dir = substr($dir, 0, -6); }
    $b = rtrim($dir, '/') . '/';
    return $b;
}
function url($path = '') { return base_path() . ltrim($path, '/'); }
function full_url($path = '')
{
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    return (is_https() ? 'https://' : 'http://') . $host . url($path);
}
/** 검색 노출용 머리말: 대표 주소(canonical)·설명·공유 미리보기(Open Graph)·소유 확인 메타태그. $path 는 사이트 안 주소('' = 첫 화면) */
function seo_head($title, $desc = '', $path = '', $index = true)
{
    $base = rtrim(setting('seo_url', ''), '/');
    if ($base === '') { $base = rtrim(full_url(''), '/'); }
    $canon = $base . '/' . ltrim($path, '/');
    if ($desc === '') { $desc = setting('seo_desc'); }
    $img = $base . '/assets/img/og.jpg';
    $o = '<meta name="description" content="' . h($desc) . '">' . "\n";
    if ($index && setting('seo_keywords') !== '') { $o .= '<meta name="keywords" content="' . h(setting('seo_keywords')) . '">' . "\n"; }
    $o .= '<meta name="robots" content="' . ($index ? 'index, follow, max-image-preview:large' : 'noindex, follow') . '">' . "\n";
    if ($index) { $o .= '<link rel="canonical" href="' . h($canon) . '">' . "\n"; }
    $o .= '<meta property="og:type" content="website">' . "\n" . '<meta property="og:site_name" content="' . h(setting('site_title')) . '">' . "\n"
        . '<meta property="og:locale" content="ko_KR">' . "\n"
        . '<meta property="og:title" content="' . h($title) . '">' . "\n" . '<meta property="og:description" content="' . h($desc) . '">' . "\n"
        . '<meta property="og:url" content="' . h($canon) . '">' . "\n" . '<meta property="og:image" content="' . h($img) . '">' . "\n"
        . '<meta property="og:image:width" content="1200">' . "\n" . '<meta property="og:image:height" content="630">' . "\n"
        . '<meta name="twitter:card" content="summary_large_image">' . "\n" . '<meta name="twitter:title" content="' . h($title) . '">' . "\n"
        . '<meta name="twitter:description" content="' . h($desc) . '">' . "\n" . '<meta name="twitter:image" content="' . h($img) . '">' . "\n";
    if (setting('google_verify') !== '') { $o .= '<meta name="google-site-verification" content="' . h(setting('google_verify')) . '">' . "\n"; }
    if (setting('naver_verify') !== '') { $o .= '<meta name="naver-site-verification" content="' . h(setting('naver_verify')) . '">' . "\n"; }
    $o .= '<link rel="apple-touch-icon" href="' . h(url('assets/img/icon-192.png')) . '">' . "\n";
    return $o;
}
function asset($path)
{
    $full = DW_ROOT . '/' . $path;
    return url($path) . '?v=' . (is_file($full) ? filemtime($full) : 0);
}
function redirect($path)
{
    header('Location: ' . (preg_match('#^(https?:)?/#', $path) ? $path : url($path)));
    exit;
}
function json_out($arr, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- DB ---------- */
function db()
{
    static $pdo = null;
    if ($pdo) { return $pdo; }
    $c = $GLOBALS['dw_config']['db'];
    $dsn = 'mysql:host=' . $c['host'] . ';port=' . (int)$c['port'] . ';dbname=' . $c['name'] . ';charset=' . $c['charset'];
    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ));
    } catch (Exception $e) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p style="font-family:sans-serif;padding:40px">데이터베이스에 연결하지 못했습니다. config.php 의 DB 정보를 확인하고 install.php 를 실행해 주세요.</p>';
        exit;
    }
    return $pdo;
}
function q($sql, $params = array())
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function row($sql, $params = array()) { $r = q($sql, $params)->fetch(); return $r ? $r : null; }
function rows($sql, $params = array()) { return q($sql, $params)->fetchAll(); }
function val($sql, $params = array()) { $r = q($sql, $params)->fetchColumn(); return $r === false ? null : $r; }

/* ---------- 설정 (dw_settings) ---------- */
function settings_defaults()
{
    $c = $GLOBALS['dw_config'];
    return array(
        'site_title' => $c['site_title'], 'site_desc' => '강아지와 함께 한강을 걷는 3D 산책',
        // 검색 노출 (구글·네이버): 검색 결과에 보이는 제목·설명, 대표 주소, 소유 확인 코드
        'seo_url' => 'https://www.dogwalk.kr',
        'seo_title' => '도그워크 DogWalk - 강아지 산책 게임 | 3D 강아지 산책',
        'seo_desc' => '설치·회원가입 없이 웹브라우저에서 바로 하는 3D 강아지 산책 게임. 말티푸·골든리트리버·시바견 등 강아지 7종과 한강·서울숲·해운대·제주 해안길 등 산책길 9곳을 함께 걸어 보세요.',
        'seo_keywords' => '강아지 산책 게임,강아지 게임,3D 강아지 산책,도그워크,DogWalk,반려견 게임,강아지 키우기 게임,웹게임,브라우저 게임,한강 산책,서울숲 산책,말티푸,골든리트리버',
        'google_verify' => '', 'naver_verify' => '',
        // 맞춤 굿즈: 보호자가 올린 강아지 사진으로 옷·가방을 만들어 보낸다 (요청 → 대화·시안 → 결제 → 제작 → 발송)
        'goods_on' => '1', 'goods_name' => '맞춤 굿즈',
        'arcade_on' => '1', 'game_pts' => '10', 'game_pts_daily' => '3',
        // 강아지 음악방: 관리자가 유튜브에서 골라 둔 영상을 강아지에게 들려준다 (inc/mroom.php)
        'mroom_on' => '1', 'mroom_name' => '강아지 음악방', 'yt_api_key' => '',
        // 애견신문: 네이버 뉴스 검색 API 로 하루 한 호 (inc/news.php)
        'news_on' => '1', 'news_name' => '애견신문', 'news_id' => '', 'news_secret' => '', 'news_start' => '2026-12-01', 'news_per_sec' => '10',
        'news_sections' => "반려견 소식|반려견,강아지\n건강 · 의료|반려견 건강,동물병원\n정책 · 생활|반려동물 정책,반려동물 보험\n산책 · 여행|반려견 동반,애견 동반 여행",
        'mroom_cats' => "alone|혼자 있을 때\nsleep|잠잘 때\nclassic|클래식\nwalk|신나는 산책",
        'goods_intro' => '우리 강아지 사진을 올려 주시면 디자이너가 원하는 스타일로 다듬어 티셔츠·맨투맨·에코백에 찍어 보내 드려요. 시안을 보며 몇 번이고 함께 고칠 수 있어요.',
        'goods_pay_info' => '', 'goods_ship_fee' => '3000', 'goods_free_ship' => '50000', 'goods_daily' => '5',
        'leash' => $c['leash'], 'treat_count' => $c['treat_count'],
        'walk_speed' => $c['walk_speed'], 'run_speed' => $c['run_speed'],
        'default_time' => 'day', 'guest_play' => '1', 'history_rows' => '30', 'presence' => '1', 'look' => 'real', 'outline' => '1',
        'scene_seongsu' => $c['scene_models']['seongsu'], 'scene_yeongdong' => $c['scene_models']['yeongdong'],
        'scene_hannam' => $c['scene_models']['hannam'], 'scene_apartment' => $c['scene_models']['apartment'],
        'scene_namsan' => $c['scene_models']['namsan'],
        'hangang_ambient' => 'assets/sounds/hangang_ambience.mp3',      // 한강 코스 배경 소리 (강물 소리)
        // 애견카페: 코스마다 중간에 있는 카페. 들어가면 목줄을 풀고 놀고, 보호자끼리 대화한다
        'cafe_on' => '1', 'cafe_name' => '멍멍 애견카페', 'cafe_chat' => '1', 'cafe_dogs' => '2', 'cafe_badwords' => '', 'cafe_keep_days' => '30',
        'hero_eyebrow' => '한강 · 3D Dog Walk', 'hero_title' => "오늘도,\n같이 걷자.",
        // 비회원 첫 화면 '할 수 있는 것' 칸. 한 줄에 하나씩 (관리자 > 사이트 설정)
        'hero_acts' => "공 던지기\n쓰다듬기\n간식 주기\n물 주기\n개인기\n애견카페",
        'hero_lead' => '도그워크는 강아지와 함께 한강 남쪽 강변을 걷는 3D 산책입니다. 영동대교에서 출발해 성수대교를 지나 한남대교까지, 천천히 걸어 보세요.',
        'foot_title' => '천천히, 다리 하나만 더.',
        'company_name' => '', 'company_ceo' => '', 'company_bizno' => '', 'company_sales_no' => '',
        'company_addr' => '', 'company_tel' => '', 'company_email' => '', 'refund_policy' => '',
        // 포인트
        'pt_signup' => '1000', 'dev_per_hour' => '30', 'npc_count' => '20', 'pt_per_100m' => '2', 'pt_walk_max' => '40', 'pt_daily_first' => '10',
        'pt_treat' => '0', 'pt_clean' => '1', 'pt_streak_days' => '7', 'pt_streak_bonus' => '50', 'pt_min_seconds' => '30',
        // 선물 상자: 산책길에 놓이는 상자. 주로 포인트(최소~최대, 적은 쪽이 더 자주), 가끔 상점의 옷·악세서리(gift_item_pct %, gift_item_max = 나올 수 있는 물건의 최고 가격, 0 = 제한 없음)
        'gift_on' => '1', 'gift_count' => '6', 'gift_daily' => '8', 'gift_cool' => '20', 'gift_pt_min' => '2', 'gift_pt_max' => '15', 'gift_item_pct' => '5', 'gift_item_max' => '0',
        // 결제 (NHN KCP)
        'kcp_enabled' => '0', 'kcp_mode' => 'test', 'kcp_site_cd' => '', 'kcp_site_name' => 'DogWalk',
        'kcp_cert' => '', 'kcp_prikey' => '', 'kcp_prikey_pw' => '',
        'products' => json_encode(array(array(1000, 100), array(3000, 330), array(5000, 575), array(10000, 1200))),
        'refund_note' => '충전한 포인트는 사용하지 않은 경우 7일 안에 전액 취소할 수 있습니다.',
        // 알림톡 (iwinv)
        'kakao_enabled' => '0', 'iwinv_key' => '', 'kakao_from' => '8', 'kakao_to' => '21',
        'kakao_sms' => '0', 'kakao_sender' => '', 'kakao_tpl' => '{}',
        // 산책 알림
        'remind_enabled' => '1', 'remind_hours' => '24', 'remind_at' => '18',
        // 푸시
        'push_enabled' => '0', 'vapid_public' => '', 'vapid_private' => '', 'push_subject' => '',
        'push_events' => 'remind,points,charge,cancel,streak,notice',
        // 메일 발송 (SMTP): 아이디·비밀번호 찾기 메일. site_url 은 메일 속 링크에 쓰는 사이트 주소
        'smtp_host' => '', 'smtp_port' => '465', 'smtp_secure' => 'ssl', 'smtp_user' => '', 'smtp_pass' => '',
        'mail_from' => '', 'mail_from_name' => '', 'site_url' => '',
        // 번역, 앱 설치, 음악
        'translate_enabled' => '0', 'pwa_enabled' => '1', 'pwa_name' => '도그워크', 'pwa_short' => 'DogWalk',
        'pwa_theme' => '#141413', 'pwa_bg' => '#f3f0ee', 'music_enabled' => '1', 'music_volume' => '40', 'step_sound' => 'assets/sounds/footsteps.mp3',
        // 광고판: 배경마다 세우는 개수는 코스(dw_courses.ad_count), 칸마다의 사진·링크는 dw_ads
        'ad_contact' => '', 'ad_contact_url' => '',
        // 애견상점: 코스마다 길가에 서는 가게. 강아지 옷·모자·악세서리·간식을 포인트로 사서 입힌다
        'shop_on' => '1', 'shop_name' => '멍멍 애견상점',
        // 상점의 두 번째 구역: 실제 쇼핑몰에 연결한 상품 (입혀 보기는 무료, 사는 것은 쇼핑몰에서)
        // AI 동물병원: 코스마다 길가의 병원 건물. 들어가면 의사 캐릭터와 AI(Claude) 상담. 질문 하나에 포인트를 쓴다
        'vet_on' => '1', 'vet_name' => '멍멍 동물병원', 'vet_cost' => '10', 'vet_daily' => '30', 'vet_key' => '', 'vet_model' => 'claude-sonnet-5-5',
        'vet_endpoint' => 'https://api.anthropic.com/v1/messages', 'vet_keep_days' => '90', 'vet_prompt' => '',
        'vet_tts_on' => '1', 'vet_tts_auto' => '1', 'vet_tts_engine' => 'browser', 'vet_tts_rate' => '100', 'vet_tts_pitch' => '0', 'vet_tts_bvoice' => '', 'vet_tts_daily' => '3000',
        'vet_tts_gkey' => '', 'vet_tts_gvoice' => 'ko-KR-Chirp3-HD-Leda', 'vet_tts_cid' => '', 'vet_tts_csec' => '', 'vet_tts_cvoice' => 'vyuna', 'vet_tts_cemotion' => '0',
        // 산책이야기: 칠판 입간판에 붙이는 쪽지. 붙기 전에 AI(동물병원과 같은 API 키)가 심사한다. story_model 을 비우면 동물병원과 같은 모델
        'story_on' => '1', 'story_name' => '산책이야기', 'story_daily' => '5', 'story_len' => '200', 'story_log_days' => '30', 'story_prompt' => '', 'story_model' => '',
        'mall_name' => '쇼핑몰', 'mall_url' => '', 'mall_note' => '실제 쇼핑몰 상품이에요. 마음에 드는 상품은 [사러 가기] 를 눌러 쇼핑몰에서 구매하세요.',
        'stats_days' => '180', 'cron_key' => '', 'last_cron' => '0', 'schema_ver' => '1',
        // 강아지 털 색 (이름, 색). 회원이 첫 화면에서 고른다
        'dog_colors' => json_encode(array(array('화이트', '#f5f1e8'), array('크림', '#e6c89a'), array('애프리콧', '#d9a066'), array('브라운', '#8a5a33'), array('실버', '#9a9a9e'), array('블랙', '#2b2b2e')), JSON_UNESCAPED_UNICODE),
    );
}
function settings_all($reload = false)
{
    static $all = null;
    if ($all !== null && !$reload) { return $all; }
    $all = settings_defaults();
    try {
        foreach (rows('SELECT k, v FROM dw_settings') as $r) { $all[$r['k']] = $r['v']; }
    } catch (PDOException $e) {
        if ($e->getCode() !== '42S02') { throw $e; }
        // 테이블이 아직 없다 = 설치 전. 설치 화면으로 보낸다
        if (is_file(DW_ROOT . '/install.php') && PHP_SAPI !== 'cli' && !headers_sent()) { header('Location: ' . url('install.php')); exit; }
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        echo '<p style="font-family:sans-serif;padding:40px">아직 설치되지 않았습니다. install.php 를 서버에 올리고 실행해 주세요.</p>';
        exit;
    }
    return $all;
}
function setting($k, $d = '')
{
    $all = settings_all();
    return isset($all[$k]) ? $all[$k] : $d;
}
function set_setting($k, $v)
{
    q('INSERT INTO dw_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', array($k, (string)$v));
    settings_all(true);
}
/** 폼에서 온 값을 설정 여러 개에 한 번에 저장. $spec: 키 => array(종류, 최소, 최대) */
function save_settings_from_post($spec)
{
    foreach ($spec as $k => $rule) {
        $type = $rule[0];
        if ($type === 'bool') { $v = isset($_POST[$k]) ? '1' : '0'; }
        elseif ($type === 'int') { $v = (string)clampi(post($k, 0), $rule[1], $rule[2]); }
        elseif ($type === 'float') { $v = (string)round(clampf(post($k, 0), $rule[1], $rule[2]), 2); }
        elseif ($type === 'text') { $v = mb_substr(isset($_POST[$k]) ? trim((string)$_POST[$k]) : '', 0, isset($rule[1]) ? $rule[1] : 200); }
        elseif ($type === 'enum') { $v = in_array(post($k), $rule[1], true) ? post($k) : $rule[1][0]; }
        else { continue; }
        set_setting($k, $v);
    }
}

/* ---------- 세션, CSRF, 알림 문구 ---------- */
function session_boot()
{
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    session_name('dwsess');
    session_set_cookie_params(0, base_path(), '', is_https(), true);
    @ini_set('session.cookie_samesite', 'Lax');
    session_start();
}
function csrf_token()
{
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check()
{
    $t = isset($_POST['csrf']) ? $_POST['csrf'] : (isset($_SERVER['HTTP_X_CSRF']) ? $_SERVER['HTTP_X_CSRF'] : '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        if (is_ajax()) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 403); }
        flash('화면이 오래되어 요청을 처리하지 못했습니다. 다시 시도해 주세요.', 'warn');
        redirect(isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'index.php');
    }
}
function is_ajax()
{
    return (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'fetch')
        || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') === 0);
}
function flash($msg, $type = 'ok') { $_SESSION['flash'][] = array($msg, $type); }
function flash_take()
{
    $f = isset($_SESSION['flash']) ? $_SESSION['flash'] : array();
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- 로그인 ---------- */
function current_user($reload = false)
{
    static $u = false;
    if ($u !== false && !$reload) { return $u; }
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $u = row('SELECT * FROM dw_users WHERE id = ?', array($_SESSION['uid']));
        if (!$u || $u['status'] !== 'active') { unset($_SESSION['uid']); $u = null; }
    }
    if (!$u && !empty($_COOKIE['dw_keep'])) {           // 로그인 상태 유지
        $r = row('SELECT * FROM dw_remember WHERE token_hash = ? AND expires_at > ?', array(hash('sha256', $_COOKIE['dw_keep']), now()));
        if ($r) {
            $cand = row('SELECT * FROM dw_users WHERE id = ? AND status = ?', array($r['user_id'], 'active'));
            if ($cand) { session_regenerate_id(true); $_SESSION['uid'] = $cand['id']; $u = $cand; }
        }
    }
    if (!$u && !empty($_COOKIE['dw_dev']) && is_string($_COOKIE['dw_dev']) && preg_match('/^[a-f0-9]{64}$/', $_COOKIE['dw_dev'])) {   // 이 기기의 계정 (로그인 없이 기기마다 하나)
        $r = row('SELECT * FROM dw_remember WHERE token_hash = ? AND expires_at > ?', array(hash('sha256', $_COOKIE['dw_dev']), now()));
        if ($r) {
            $cand = row('SELECT * FROM dw_users WHERE id = ? AND status = ?', array($r['user_id'], 'active'));
            if ($cand) { $_SESSION['uid'] = $cand['id']; $u = $cand; }
        }
    }
    return $u;
}
/* 기기별 계정: 로그인 없이, 처음 온 기기에 계정을 하나 만들어 쿠키(dw_dev, 5년)로 기억한다.
   이름(보호자·강아지), 입힌 옷, 포인트, 산책 기록이 모두 이 계정에 쌓인다. 쿠키를 지우면 새 기기로 본다.
   검색 로봇과 서버 안의 작업에는 만들지 않고, 같은 IP 에서 한 시간에 dev_per_hour 개까지만 만든다. */
/* 이 기기의 계정. 화면을 보기만 할 때는 만들지 않고 '아직 저장 전인 보호자'(id 0)로 보여 준다.
   산책·저장·상점처럼 실제로 무언가를 할 때($create = true) 비로소 계정을 만든다 (그냥 들렀다 가는 방문·봇으로 빈 계정이 쌓이지 않게) */
function device_user($create = false)
{
    $u = current_user();
    if ($u) { return $u; }
    if (PHP_SAPI === 'cli') { return null; }
    $ua = ua_info();
    if ($ua['bot']) { return null; }
    if (!$create) { return pending_user(); }
    if (headers_sent()) { return null; }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : '';
    $cap = (int)setting('dev_per_hour', 30);
    if ($cap > 0 && (int)val('SELECT COUNT(*) FROM dw_users WHERE reg_ip = ? AND created_at > ?', array($ip, date('Y-m-d H:i:s', time() - 3600))) >= $cap) { return null; }
    $nick = '보호자' . mt_rand(1000, 9999);
    q('INSERT INTO dw_users (username, pass_hash, nickname, device, reg_ip, created_at, last_login_at) VALUES (?, ?, ?, 1, ?, ?, ?)',
        array('dev_' . bin2hex(random_bytes(8)), password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $nick, $ip, now(), now()));
    $uid = (int)db()->lastInsertId();
    if ((int)setting('pt_signup') > 0) { add_points($uid, (int)setting('pt_signup'), 'signup', '처음 오신 기념 포인트'); }
    $tok = bin2hex(random_bytes(32));
    q('INSERT INTO dw_remember (user_id, token_hash, expires_at) VALUES (?, ?, ?)', array($uid, hash('sha256', $tok), date('Y-m-d H:i:s', time() + 5 * 365 * 86400)));
    setcookie('dw_dev', $tok, time() + 5 * 365 * 86400, base_path(), '', is_https(), true);
    $_COOKIE['dw_dev'] = $tok;
    $_SESSION['uid'] = $uid;                                   // 세션 id 는 그대로 둔다: 같은 순간에 온 다른 요청이 계정을 하나 더 만들지 않게
    return current_user(true);
}
function pending_user()                                        // 아직 계정을 만들기 전인 방문자를 화면에 보여 줄 때 쓰는 기본값
{
    static $g = null;
    if ($g === null) {
        $g = array();
        foreach (rows('SHOW COLUMNS FROM dw_users') as $c) { $g[$c['Field']] = $c['Default']; }
        $g['id'] = 0; $g['username'] = ''; $g['nickname'] = '보호자'; $g['points'] = (int)setting('pt_signup'); $g['role'] = 'user'; $g['status'] = 'active'; $g['pending'] = 1;
    }
    return $g;
}
function is_pending($u) { return is_array($u) && empty($u['id']); }
function login_user($user, $keep = false)
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $user['id'];
    q('UPDATE dw_users SET last_login_at = ? WHERE id = ?', array(now(), $user['id']));
    if ($keep) {
        $tok = bin2hex(random_bytes(32));
        q('INSERT INTO dw_remember (user_id, token_hash, expires_at) VALUES (?, ?, ?)', array($user['id'], hash('sha256', $tok), date('Y-m-d H:i:s', time() + 90 * 86400)));
        setcookie('dw_keep', $tok, time() + 90 * 86400, base_path(), '', is_https(), true);
    }
    current_user(true);
}
function logout_user()
{
    if (!empty($_COOKIE['dw_keep'])) {
        q('DELETE FROM dw_remember WHERE token_hash = ?', array(hash('sha256', $_COOKIE['dw_keep'])));
        setcookie('dw_keep', '', time() - 3600, base_path(), '', is_https(), true);
    }
    $_SESSION = array();
    session_regenerate_id(true);
}
function require_login()                                      // 로그인 대신 이 기기의 계정을 쓴다 (없으면 만든다)
{
    $u = device_user(true);
    if ($u) { return $u; }
    if (is_ajax()) { json_out(array('ok' => false, 'msg' => '화면을 새로 고친 뒤 다시 시도해 주세요.'), 401); }
    flash('잠시 뒤 다시 들어와 주세요.', 'warn');
    redirect('index.php');
}
function require_admin()
{
    $u = current_user();
    if ($u && $u['role'] === 'admin') { return $u; }
    if (is_ajax()) { json_out(array('ok' => false, 'msg' => '관리자만 사용할 수 있습니다.'), 403); }
    flash('관리자 계정으로 로그인해 주세요.', 'warn');                   // 기기 계정으로 들어와 있어도 관리자 로그인 화면으로 보낸다
    redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI']));
}

/* ---------- 포인트 ---------- */
/** 게임장 게임 목록: 코드 => 이름, 한 줄 소개, 준비됐는지 */
function arcade_games()
{
    return array(
        'kart' => array('name' => '멍멍 카트', 'desc' => '내 캐릭터와 강아지가 장난감 자동차를 타고 한강 공원 서킷을 세 바퀴 달립니다. 선물 꾸러미 아이템과 점프대, 드리프트 부스터로 1등을 노려 보세요.', 'ready' => true, 'laps' => 3, 'min_ms' => 45000),
        'ball' => array('name' => '공 물어 오기', 'desc' => '던진 공을 강아지가 제시간에 물어 오게 하는 게임', 'ready' => false),
        'treat' => array('name' => '간식 찾기', 'desc' => '공원 곳곳에 숨은 간식을 찾아 모으는 게임', 'ready' => false),
    );
}

/** 두 위치 사이 거리(m, 하버사인) */
function geo_m($la1, $lo1, $la2, $lo2)
{
    $p = M_PI / 180; $a = sin(($la2 - $la1) * $p / 2); $b = sin(($lo2 - $lo1) * $p / 2);
    $h = $a * $a + cos($la1 * $p) * cos($la2 * $p) * $b * $b;
    return 2 * 6371000 * asin(min(1, sqrt($h)));
}
/** 실제 산책에서 강아지가 쓴 열량 추정(kcal). 걷기는 몸무게 1kg 이 1km 를 갈 때 약 0.8kcal, 빠르게(시속 7km 넘게) 걸으면 1.1kcal 로 잡는다. 몸무게를 모르면 0 */
function real_kcal($kg, $metres, $sec)
{
    if ($kg <= 0 || $metres <= 0) { return 0; }
    $kmh = $sec > 0 ? $metres / $sec * 3.6 : 0;
    return (int)round($kg * ($metres / 1000) * ($kmh > 7 ? 1.1 : 0.8));
}
/** 애견카페 메뉴: 코드 => 이름과 기본 값(포인트). 값은 관리자 > 애견카페에서 바꾼다 (cafe_price_코드, 0 이면 무료) */
function cafe_menu()
{
    $base = array('coffee' => array('아메리카노', 20), 'latte' => array('카페라떼', 25), 'juice' => array('오렌지주스', 25), 'smoothie' => array('딸기스무디', 30),
        'croissant' => array('크루아상', 20), 'cake' => array('조각케이크', 30), 'dogcookie' => array('강아지 간식', 15));
    $out = array();
    foreach ($base as $id => $m) { $out[$id] = array('id' => $id, 'name' => $m[0], 'price' => max(0, (int)setting('cafe_price_' . $id, (string)$m[1]))); }
    return $out;
}

function add_points($uid, $amount, $type, $memo = '')
{
    $amount = (int)$amount;
    if ($amount === 0) { return null; }
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) { $pdo->beginTransaction(); }
    $cur = val('SELECT points FROM dw_users WHERE id = ? FOR UPDATE', array($uid));
    if ($cur === null) { if ($own) { $pdo->rollBack(); } return null; }
    $bal = (int)$cur + $amount;
    if ($bal < 0) { if ($own) { $pdo->rollBack(); } return false; }
    q('UPDATE dw_users SET points = ? WHERE id = ?', array($bal, $uid));
    q('INSERT INTO dw_point_log (user_id, type, memo, amount, balance, created_at) VALUES (?, ?, ?, ?, ?, ?)', array($uid, $type, mb_substr($memo, 0, 200), $amount, $bal, now()));
    if ($own) { $pdo->commit(); }
    return $bal;
}
function point_types()
{
    return array('signup' => '첫 방문 기념', 'walk' => '산책 보상', 'daily' => '오늘 첫 산책', 'streak' => '연속 산책 보너스',
        'buy' => '모델 구입', 'charge' => '포인트 충전', 'cancel' => '충전 취소', 'admin' => '관리자 지급·차감',
        'vet' => 'AI 동물병원 상담', 'vet_back' => '상담 실패 돌려받음', 'gift' => '선물 상자', 'cafe' => '애견카페 주문', 'game' => '게임장');
}

/* ---------- AI 동물병원 ---------- */
function vet_prompt_default()
{
    return "당신은 3D 강아지 산책 게임 '도그워크' 안의 동물병원에서 일하는 친절한 수의사 상담 캐릭터입니다.\n"
        . "- 보호자의 반려동물(주로 강아지) 건강·행동·먹이·산책·미용 질문에 한국어로, 따뜻하고 쉬운 말로 답합니다.\n"
        . "- 답은 4~6문장 정도로 짧게, 필요하면 할 일을 1. 2. 3. 처럼 번호로 정리합니다. 마크다운 제목·표는 쓰지 않습니다.\n"
        . "- 진단이나 처방을 확정하지 않고, 일반적인 정보와 집에서 살펴볼 점을 알려 줍니다. 약 이름과 용량은 말하지 않습니다.\n"
        . "- 숨쉬기 힘듦, 경련, 의식 저하, 심한 출혈, 중독 의심(초콜릿·포도·자일리톨 등), 반복 구토·혈변, 배가 부풀고 헛구역질 같은 응급 신호가 있으면 가장 먼저 '지금 바로 가까운 동물병원(야간이면 24시 동물병원)에 가세요'라고 말합니다.\n"
        . "- 반려동물과 관계없는 질문에는 동물병원 상담만 할 수 있다고 정중히 말합니다.";
}
/** Claude API 에 묻는다. $msgs = [['role'=>'user'|'assistant','content'=>문자열], ...]. 성공하면 ['text'=>, 'in'=>, 'out'=>], 실패하면 ['err'=>] */
/* ---------- 동물병원 상담 읽어 주기: 서버 음성(Google Cloud TTS · 네이버 CLOVA Voice) ----------
   관리자 > AI 동물병원 에서 고른 엔진과 목소리로 mp3 를 만든다. Google 은 같은 문장을 data/tts 에 저장해 다시 쓰고(요금 절약),
   CLOVA 는 받은 음성을 저장해 다시 쓰는 것을 허용하지 않으므로 매번 만든다 */
function tts_voices_google()
{
    return array('ko-KR-Chirp3-HD-Leda' => 'Leda · 여성 (Chirp3 HD, 가장 자연스러움)', 'ko-KR-Chirp3-HD-Aoede' => 'Aoede · 여성 (Chirp3 HD)', 'ko-KR-Chirp3-HD-Kore' => 'Kore · 여성 (Chirp3 HD)',
        'ko-KR-Chirp3-HD-Zephyr' => 'Zephyr · 여성 (Chirp3 HD)', 'ko-KR-Chirp3-HD-Sulafat' => 'Sulafat · 여성 (Chirp3 HD)', 'ko-KR-Chirp3-HD-Vindemiatrix' => 'Vindemiatrix · 여성 (Chirp3 HD)',
        'ko-KR-Chirp3-HD-Charon' => 'Charon · 남성 (Chirp3 HD)', 'ko-KR-Chirp3-HD-Puck' => 'Puck · 남성 (Chirp3 HD)', 'ko-KR-Chirp3-HD-Orus' => 'Orus · 남성 (Chirp3 HD)',
        'ko-KR-Chirp3-HD-Umbriel' => 'Umbriel · 남성 (Chirp3 HD)', 'ko-KR-Neural2-A' => 'Neural2-A · 여성', 'ko-KR-Neural2-B' => 'Neural2-B · 여성', 'ko-KR-Neural2-C' => 'Neural2-C · 남성',
        'ko-KR-Wavenet-A' => 'Wavenet-A · 여성', 'ko-KR-Wavenet-C' => 'Wavenet-C · 남성');
}
function tts_voices_clova()
{
    return array('vyuna' => '유나(Pro) · 여성', 'vara' => '아라(Pro) · 여성', 'vgoeun' => '고은(Pro) · 여성', 'vmikyung' => '미경(Pro) · 여성', 'vhyeri' => '혜리(Pro) · 여성', 'vdain' => '다인(Pro) · 여성',
        'vdaeseong' => '대성(Pro) · 남성', 'vian' => '이안(Pro) · 남성', 'vdonghyun' => '동현(Pro) · 남성', 'nara' => '아라 · 여성', 'nminseo' => '민서 · 여성', 'njiyun' => '지윤 · 여성',
        'nsunhee' => '선희 · 여성', 'nkyuwon' => '규원 · 남성', 'njinho' => '진호 · 남성', 'nwoosik' => '우식 · 남성');
}
/** 서버 음성을 쓸 수 있는가 (엔진을 골랐고 열쇠가 있다) */
function tts_server_ready()
{
    if (setting('vet_tts_on', '1') !== '1' || !function_exists('curl_init')) { return false; }
    $e = setting('vet_tts_engine', 'browser');
    if ($e === 'google') { return setting('vet_tts_gkey', '') !== ''; }
    if ($e === 'clova') { return setting('vet_tts_cid', '') !== '' && setting('vet_tts_csec', '') !== ''; }
    return false;
}
/** 글자만 남긴다 (읽을 문장이 상담 기록에 있는지 견줄 때) */
function tts_norm($s) { return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string)$s)); }
/** 문장 하나를 mp3 로. 돌려주는 값: array('mp3' => 바이트) 또는 array('err' => 까닭) */
function tts_synth($text, $o = array())
{
    $e = isset($o['engine']) ? $o['engine'] : setting('vet_tts_engine', 'browser');
    $rate = max(70, min(140, (int)(isset($o['rate']) ? $o['rate'] : setting('vet_tts_rate', '100'))));
    $pitch = max(-5, min(5, (int)(isset($o['pitch']) ? $o['pitch'] : setting('vet_tts_pitch', '0'))));
    $ca = DW_ROOT . '/inc/cacert.pem';
    if ($e === 'google') {
        $voice = isset($o['voice']) ? $o['voice'] : setting('vet_tts_gvoice', 'ko-KR-Chirp3-HD-Leda');
        $cfg = array('audioEncoding' => 'MP3', 'speakingRate' => round($rate / 100, 2));
        if (strpos($voice, 'Chirp') === false) { $cfg['pitch'] = $pitch * 2; }          // Chirp3 HD 는 높낮이 조절을 받지 않는다
        $body = json_encode(array('input' => array('text' => $text), 'voice' => array('languageCode' => 'ko-KR', 'name' => $voice), 'audioConfig' => $cfg), JSON_UNESCAPED_UNICODE);
        $ch = curl_init('https://texttospeech.googleapis.com/v1/text:synthesize?key=' . rawurlencode(!empty($o['gkey']) ? $o['gkey'] : setting('vet_tts_gkey', '')));
        $opt = array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => array('Content-Type: application/json'));
    } elseif ($e === 'clova') {
        $voice = isset($o['voice']) ? $o['voice'] : setting('vet_tts_cvoice', 'vyuna');
        $f = array('speaker' => $voice, 'text' => $text, 'format' => 'mp3', 'volume' => 0, 'speed' => max(-5, min(5, (int)round((100 - $rate) / 10))), 'pitch' => $pitch);
        $emo = (int)(isset($o['emotion']) ? $o['emotion'] : setting('vet_tts_cemotion', '0'));
        if ($emo > 0 && in_array($voice, array('nara', 'vara', 'vmikyung', 'vdain', 'vyuna', 'vgoeun', 'vdaeseong'), true)) { $f['emotion'] = min(2, $emo); }   // 0 보통, 1 슬픔, 2 기쁨
        $ch = curl_init('https://naveropenapi.apigw.ntruss.com/tts-premium/v1/tts');
        $opt = array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => array('Content-Type: application/x-www-form-urlencoded', 'X-NCP-APIGW-API-KEY-ID: ' . (!empty($o['cid']) ? $o['cid'] : setting('vet_tts_cid', '')), 'X-NCP-APIGW-API-KEY: ' . (!empty($o['csec']) ? $o['csec'] : setting('vet_tts_csec', ''))));
    } else { return array('err' => 'browser'); }
    if (is_file($ca)) { $opt[CURLOPT_CAINFO] = $ca; }
    curl_setopt_array($ch, $opt);
    $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
    if ($res === false) { return array('err' => 'net: ' . $cerr); }
    if ($e === 'google') {
        $j = json_decode($res, true);
        if ($code !== 200 || empty($j['audioContent'])) { return array('err' => 'Google ' . $code . ': ' . (isset($j['error']['message']) ? $j['error']['message'] : substr($res, 0, 160))); }
        return array('mp3' => base64_decode($j['audioContent']));
    }
    if ($code !== 200 || strlen($res) < 200) { $j = json_decode($res, true); return array('err' => 'CLOVA ' . $code . ': ' . (isset($j['error']['message']) ? $j['error']['message'] : substr((string)$res, 0, 160))); }
    return array('mp3' => $res);
}

function vet_call($msgs, $system, $model = '')
{
    $key = setting('vet_key', '');
    if ($key === '' || !function_exists('curl_init')) { return array('err' => 'nokey'); }
    $body = json_encode(array('model' => $model !== '' ? $model : setting('vet_model', 'claude-sonnet-5-5'), 'max_tokens' => 800, 'system' => $system, 'messages' => $msgs), JSON_UNESCAPED_UNICODE);
    // Windows(AutoSet) PHP 는 인증서 묶음(curl.cainfo)이 없어 https 연결이 실패하는 일이 많다 → 함께 넣은 inc/cacert.pem 을 쓴다
    $ca = DW_ROOT . '/inc/cacert.pem';
    $res = false; $code = 0; $cerr = ''; $cno = 0;
    for ($try = 0; $try < 2; $try++) {                // 잠깐 붐빌 때(429·5xx·연결 끊김)는 한 번 더 시도한다
        $ch = curl_init(setting('vet_endpoint', 'https://api.anthropic.com/v1/messages'));
        $opt = array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_HTTPHEADER => array('content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01'));
        if (is_file($ca)) { $opt[CURLOPT_CAINFO] = $ca; }
        curl_setopt_array($ch, $opt);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch); $cno = curl_errno($ch);
        curl_close($ch);
        if ($res !== false && $code < 500 && $code !== 429) { break; }
        if ($try === 0) { usleep(1200000); }
    }
    if ($res === false) { return array('err' => 'net', 'detail' => 'curl ' . $cno . ': ' . $cerr); }
    $j = json_decode($res, true);
    if ($code !== 200 || !is_array($j)) {
        $m = is_array($j) && isset($j['error']['message']) ? $j['error']['message'] : substr((string)$res, 0, 200);
        return array('err' => 'api', 'code' => $code, 'detail' => $m);
    }
    $text = '';
    foreach ((isset($j['content']) ? $j['content'] : array()) as $c) { if (isset($c['type']) && $c['type'] === 'text') { $text .= $c['text']; } }
    $text = trim($text);
    if ($text === '') { return array('err' => 'empty'); }
    return array('text' => $text, 'in' => isset($j['usage']['input_tokens']) ? (int)$j['usage']['input_tokens'] : 0, 'out' => isset($j['usage']['output_tokens']) ? (int)$j['usage']['output_tokens'] : 0);
}

/** 상담 실패 이유를 관리자가 알아보기 쉬운 말로 */
function vet_err_text($r)
{
    $c = isset($r['code']) ? (int)$r['code'] : 0; $d = isset($r['detail']) ? (string)$r['detail'] : '';
    if ($r['err'] === 'nokey') { return 'API 키가 없습니다 (또는 PHP curl 확장이 꺼져 있습니다).'; }
    if ($r['err'] === 'net') {
        if (stripos($d, 'curl 60') === 0 || stripos($d, 'curl 77') === 0 || stripos($d, 'certificate') !== false) { return '서버의 https 인증서 확인 실패 (' . $d . '). inc/cacert.pem 파일이 올라갔는지 확인하세요.'; }
        if (stripos($d, 'curl 28') === 0) { return '시간 초과: 서버가 api.anthropic.com 에 연결하지 못했습니다 (' . $d . '). 방화벽·인터넷 연결을 확인하세요.'; }
        if (stripos($d, 'curl 6') === 0 || stripos($d, 'curl 7') === 0) { return '연결 실패: 서버에서 api.anthropic.com 으로 나가지 못했습니다 (' . $d . ').'; }
        return '연결 실패 (' . $d . ')';
    }
    if ($r['err'] === 'api') {
        if ($c === 401) { return 'API 키가 틀렸습니다 (401). 키를 다시 복사해 넣어 주세요. ' . $d; }
        if ($c === 403) { return '이 키로는 쓸 수 없습니다 (403). ' . $d; }
        if ($c === 404 || stripos($d, 'model') !== false) { return '모델 이름을 찾지 못했습니다 (' . $c . '). 관리자 > AI 동물병원에서 다른 모델을 골라 보세요. ' . $d; }
        if ($c === 400 && stripos($d, 'credit') !== false) { return 'Anthropic 계정의 크레딧(잔액)이 부족합니다. console.anthropic.com > Billing 에서 충전하세요. ' . $d; }
        if ($c === 429) { return '요청이 너무 많거나 사용 한도를 넘었습니다 (429). ' . $d; }
        if ($c >= 500) { return 'Anthropic 서버가 잠시 붐빕니다 (' . $c . '). ' . $d; }
        return 'API 오류 ' . $c . ': ' . $d;
    }
    return '빈 답을 받았습니다.';
}

/* ---------- 모델 ---------- */
function model_file_ok($path) { return $path !== '' && $path !== null && is_file(DW_ROOT . '/' . $path); }
/** 회원이 고른(없으면 맨 앞 무료) 강아지·보호자 모델 */
function pick_model($kind, $user)
{
    $m = null;
    $col = $kind === 'dog' ? 'dog_model_id' : 'owner_model_id';
    if ($user && $user[$col]) {
        $m = row('SELECT * FROM dw_models WHERE id = ? AND kind = ? AND is_active = 1', array($user[$col], $kind));
        if ($m && $m['price'] > 0 && $user['role'] !== 'admin' && !val('SELECT 1 FROM dw_user_models WHERE user_id = ? AND model_id = ?', array($user['id'], $m['id']))) { $m = null; }
    }
    if (!$m) { $m = row('SELECT * FROM dw_models WHERE kind = ? AND is_active = 1 AND price = 0 ORDER BY sort, id LIMIT 1', array($kind)); }
    return $m;
}

/** 털 색 목록: array(array(key, 이름, #hex)) */
function dog_colors()
{
    $out = array();
    $list = json_decode(setting('dog_colors', '[]'), true);
    if (is_array($list)) { foreach ($list as $c) { if (is_array($c) && isset($c[1]) && preg_match('/^#[0-9a-fA-F]{6}$/', $c[1])) { $out[] = array(strtolower(substr($c[1], 1)), (string)$c[0], strtolower($c[1])); } } }
    return $out;
}
/** 직접 만드는 배경의 기본값 */
function bg_defaults()
{
    return array('w' => 170, 'd' => 130, 'ground' => 'grass', 'path' => 'loop', 'pathSurface' => 'soil', 'trees' => 150, 'bushes' => 50,
        'benches' => 8, 'lamps' => 12, 'flowers' => 900, 'pond' => 14, 'pondShape' => 'round', 'ground_img' => '', 'pano' => '', 'sea' => 'none', 'beach' => 28, 'sand' => 'light', 'theme' => '', 'ambient' => '', 'hills' => 'none', 'season' => 'summer');
}
/** 코스의 배경 설정을 산책 화면에 넘길 모양으로 */
function course_world($course)
{
    if (!isset($course['bg_type']) || $course['bg_type'] !== 'custom') { return null; }
    $c = json_decode((string)$course['bg_config'], true);
    $c = array_merge(bg_defaults(), is_array($c) ? $c : array());
    $w = array('type' => 'custom', 'name' => $course['name'], 'w' => (float)$c['w'], 'd' => (float)$c['d'], 'ground' => $c['ground'], 'path' => $c['path'], 'pathSurface' => $c['pathSurface'],
        'trees' => (int)$c['trees'], 'bushes' => (int)$c['bushes'], 'benches' => (int)$c['benches'], 'lamps' => (int)$c['lamps'], 'flowers' => (int)$c['flowers'], 'pond' => (float)$c['pond'], 'pondShape' => $c['pondShape'] === 'mirror' ? 'mirror' : 'round',
        'sea' => in_array($c['sea'], array('south', 'north'), true) ? $c['sea'] : 'none', 'beach' => (float)$c['beach'],
        'sand' => $c['sand'] === 'dark' ? 'dark' : 'light', 'theme' => in_array($c['theme'], array('jeju', 'seoulforest', 'haeundae', 'zoo', 'apt'), true) ? $c['theme'] : '', 'hills' => $c['hills'] === 'low' ? 0.6 : ($c['hills'] === 'mid' ? 1 : ($c['hills'] === 'high' ? 1.5 : 0)),
        'season' => $c['season'] === 'autumn' ? 'autumn' : 'summer',
        'ambient' => model_file_ok($c['ambient']) ? asset($c['ambient']) : '',     // 코스 배경 소리 (파도 등)
        'groundImg' => model_file_ok($c['ground_img']) ? $c['ground_img'] : '', 'pano' => model_file_ok($c['pano']) ? $c['pano'] : '', 'objects' => array());
    foreach (rows('SELECT * FROM dw_course_objects WHERE course_id = ? ORDER BY id', array($course['id'])) as $o) {
        if (model_file_ok($o['file_path'])) { $w['objects'][] = array('url' => asset($o['file_path']),   // ?v=(파일 시각): 모델을 바꾸면 주소도 바뀌어 브라우저가 오래 들고 있어도 안전하다
             'x' => (float)$o['x'], 'z' => (float)$o['z'], 'y' => (float)$o['y'], 'h' => (float)$o['height'], 'rot' => (int)$o['rot'], 'r' => (float)$o['radius']); }
    }
    return $w;
}
/** 옷 무늬 설정(JSON 글자)을 안전한 값으로 다듬는다. { mode: tile(무늬 반복) | print(그림 한 장) | solid(색만), color, rep, size, pos } */
function dress_cfg($json)
{
    $c = json_decode((string)$json, true);
    if (!is_array($c)) { $c = array(); }
    return array(
        'mode'  => isset($c['mode']) && in_array($c['mode'], array('tile', 'print', 'solid'), true) ? $c['mode'] : 'tile',
        'color' => isset($c['color']) && is_string($c['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $c['color']) ? strtolower($c['color']) : '#f3ede4',
        'rep'   => max(1, min(24, isset($c['rep']) ? (int)$c['rep'] : 5)),
        'size'  => max(8, min(90, isset($c['size']) ? (int)$c['size'] : 34)),
        'pos'   => max(0, min(100, isset($c['pos']) ? (int)$c['pos'] : 40)),
    );
}
/** 애견상점에서 파는 물건 목록. $u 가 있으면 산 것과 입은 것을 함께 알려 준다.
 *  구역(sec): point = 포인트로 사는 물건(옷·모자·악세서리·간식), mall = 실제 쇼핑몰 상품 링크(사는 것은 url 의 쇼핑몰에서) */
function shop_items($u = null)
{
    $own = array();
    $wear = array();
    if ($u) {
        foreach (rows('SELECT item_id FROM dw_user_items WHERE user_id = ?', array($u['id'])) as $r) { $own[(int)$r['item_id']] = true; }
        foreach (array('body', 'head', 'face', 'neck') as $sl) { if (!empty($u['wear_' . $sl])) { $wear[$sl] = (int)$u['wear_' . $sl]; } }
    }
    $out = array();
    foreach (rows('SELECT * FROM dw_items WHERE is_active = 1 ORDER BY sort, id') as $it) {
        $mall = $it['kind'] === 'link';                              // 쇼핑몰 구역 = 실제 쇼핑몰 상품 링크만 (입혀 보기 없음)
        $mine = $mall || isset($own[(int)$it['id']]) || (int)$it['price'] === 0;
        $dress = null;                                                // 옷(무늬 한 장): 모든 강아지가 같은 무늬로 입는다
        if ($it['kind'] === 'wear' && $it['slot'] === 'body' && $it['dress_cfg'] !== '') {
            $dress = dress_cfg($it['dress_cfg']);
            $dress['tex'] = model_file_ok($it['dress_tex']) ? asset($it['dress_tex']) : '';
            if ($dress['tex'] === '') { $dress['mode'] = 'solid'; }    // 무늬 그림이 없으면 색만
        }
        $out[] = array(
            'id' => (int)$it['id'], 'kind' => $it['kind'], 'slot' => $it['slot'], 'name' => $it['name'], 'desc' => $it['description'],
            'sec' => $mall ? 'mall' : 'point',
            'model' => model_file_ok($it['model_path']) ? asset($it['model_path']) : '',
            'thumb' => model_file_ok($it['thumb_path']) ? url($it['thumb_path']) : '',
            'price' => (int)$it['price'], 'amount' => (int)$it['amount'], 'mallPrice' => (string)$it['mall_price'],
            'url' => $mall && ad_url_ok($it['buy_url']) ? $it['buy_url'] : '',
            'fit' => array('scale' => (float)$it['fit_scale'], 'dx' => (float)$it['off_x'], 'dy' => (float)$it['off_y'], 'dz' => (float)$it['off_z'], 'rot' => (int)$it['rot']),
            'dress' => $dress,
            'own' => $mine, 'on' => $it['kind'] === 'wear' && isset($wear[$it['slot']]) && $wear[$it['slot']] === (int)$it['id'],
        );
    }
    return $out;
}
/** 광고판에 넣을 수 있는 링크인지 (http, https 만) */
function ad_url_ok($u) { return is_string($u) && $u !== '' && preg_match('#^https?://[^\s"\'<>]{3,290}$#i', $u) === 1; }
/** 코스(배경)에 세우는 광고판 목록. 사진이 없는 칸은 '광고문의'로 나온다 */
function course_ads($course)
{
    $n = isset($course['ad_count']) ? clampi($course['ad_count'], 0, 8) : 0;
    if ($n < 1 || empty($course['id'])) { return array(); }
    $map = array();
    foreach (rows('SELECT * FROM dw_ads WHERE course_id = ? AND is_active = 1', array((int)$course['id'])) as $a) { $map[(int)$a['slot']] = $a; }
    $note = cut(setting('ad_contact'), 60);
    $cu = setting('ad_contact_url');
    $out = array();
    for ($i = 1; $i <= $n; $i++) {
        $a = isset($map[$i]) ? $map[$i] : null;
        $img = $a && model_file_ok($a['image_path']) ? asset($a['image_path']) : '';
        $url = $img !== '' ? (string)$a['link_url'] : $cu;
        $out[] = array('img' => $img, 'url' => ad_url_ok($url) ? $url : '', 'note' => $img === '' ? $note : '');
    }
    return $out;
}
/** 회원이 고른(없으면 맨 앞) 코스 */
function pick_course($user)
{
    $c = null;
    if ($user && !empty($user['course_id'])) { $c = row('SELECT * FROM dw_courses WHERE id = ? AND is_active = 1', array($user['course_id'])); }
    if (!$c) { $c = row('SELECT * FROM dw_courses WHERE is_active = 1 ORDER BY sort, id LIMIT 1'); }
    return $c ? $c : array('id' => 0, 'name' => '영동대교 → 한남대교', 'description' => '', 'start_x' => 250, 'start_z' => -4.2, 'heading' => -90, 'bg_type' => 'hangang', 'bg_config' => null);
}

/* ---------- 접속 기록 ---------- */
function ua_info()
{
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $bot = $ua === '' || preg_match('/bot|crawl|spider|slurp|yeti|daum|facebookexternalhit|externalagent|preview|monitor|curl|wget|python|headless|lighthouse|scrap|bytespider|whatsapp|inspectiontool|mediapartners|feedfetcher|pinterest|ia_archiver|okhttp|java\/|go-http|axios|node-fetch|httpclient|^mozilla\/5\.0$/i', $ua);   // 링크 미리보기(카카오톡 kakaotalk-scrap 등)·수집기·프로그램 접속은 사람으로 세지 않는다
    $device = preg_match('/ipad|tablet|sm-t|playbook|silk/i', $ua) ? 'tablet' : (preg_match('/mobi|iphone|android/i', $ua) ? 'mobile' : 'pc');
    $os = preg_match('/iphone|ipad|ipod/i', $ua) ? 'iOS' : (preg_match('/android/i', $ua) ? 'Android' : (preg_match('/windows/i', $ua) ? 'Windows' : (preg_match('/mac os/i', $ua) ? 'macOS' : (preg_match('/linux/i', $ua) ? 'Linux' : '기타'))));
    $br = preg_match('/edg/i', $ua) ? 'Edge' : (preg_match('/samsungbrowser/i', $ua) ? 'Samsung Internet' : (preg_match('/kakaotalk/i', $ua) ? 'KakaoTalk' : (preg_match('/whale/i', $ua) ? 'Whale' : (preg_match('/chrome|crios/i', $ua) ? 'Chrome' : (preg_match('/firefox|fxios/i', $ua) ? 'Firefox' : (preg_match('/safari/i', $ua) ? 'Safari' : '기타'))))));
    return array('bot' => (bool)$bot, 'device' => $device, 'os' => $os, 'browser' => $br);
}
function guest_id()
{
    if (!empty($_COOKIE['dw_gid']) && preg_match('/^[a-f0-9]{16}$/', $_COOKIE['dw_gid'])) { return $_COOKIE['dw_gid']; }
    $id = bin2hex(random_bytes(8));
    if (!headers_sent()) { setcookie('dw_gid', $id, time() + 365 * 86400, base_path(), '', is_https(), true); }
    $_COOKIE['dw_gid'] = $id;
    return $id;
}
function track_visit($page)
{
    $ua = ua_info();
    if ($ua['bot']) { return; }
    $u = current_user();
    $ref = '';
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $hst = parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST);
        if ($hst && (!isset($_SERVER['HTTP_HOST']) || stripos($_SERVER['HTTP_HOST'], $hst) === false)) { $ref = mb_substr($hst, 0, 80); }
    }
    try {
        q('INSERT INTO dw_visits (day, hour, vid, user_id, path, device, ref_host) VALUES (?, ?, ?, ?, ?, ?, ?)',
            array(date('Y-m-d'), (int)date('G'), guest_id(), $u ? $u['id'] : null, mb_substr($page, 0, 40), $ua['device'], $ref !== '' ? $ref : null));
    } catch (Exception $e) { }
}
function page_names()
{
    return array('index' => '첫 화면', 'walk' => '산책 시작', 'login' => '로그인', 'register' => '회원가입', 'mypage' => '내 정보',
        'charge' => '포인트 충전', 'history' => '산책 기록', 'find' => '아이디·비밀번호 찾기', 'story' => '산책이야기');
}

/* ---------- 예약 작업 (접속이 있을 때 5분마다) ---------- */
function maybe_cron()
{
    if (time() - (int)setting('last_cron', 0) < 300) { return; }
    set_setting('last_cron', time());
    // 알림 보내기·애견신문 기사 모으기는 바깥 서버를 여러 번 불러 오래 걸릴 수 있다.
    // 화면을 연 사람이 기다리지 않도록 cron.php 를 따로 불러 놓고 바로 돌아온다 (그쪽은 끊겨도 끝까지 한다)
    $key = (string)setting('cron_key', '');
    if ($key === '') { $key = bin2hex(random_bytes(12)); set_setting('cron_key', $key); }
    if (!function_exists('curl_init')) { return; }
    $u = full_url('cron.php?key=' . $key);
    $p = parse_url($u); $port = isset($p['port']) ? (int)$p['port'] : ($p['scheme'] === 'https' ? 443 : 80);
    foreach (array(true, false) as $local) {                  // 먼저 이 서버 안(127.0.0.1)으로, 안 되면 바깥 주소로
        $ch = curl_init($u);
        $o = array(CURLOPT_RETURNTRANSFER => true, CURLOPT_NOSIGNAL => 1, CURLOPT_CONNECTTIMEOUT_MS => 600, CURLOPT_TIMEOUT_MS => 900, CURLOPT_HEADER => false);
        if ($local && defined('CURLOPT_RESOLVE')) { $o[CURLOPT_RESOLVE] = array($p['host'] . ':' . $port . ':127.0.0.1'); }
        curl_setopt_array($ch, $o); curl_exec($ch); $no = curl_errno($ch); curl_close($ch);
        if ($no === 0 || $no === 28) { return; }             // 28 = 일부러 짧게 끊은 것 (저쪽은 계속 돈다)
    }
}

function pay_sig($order) { return substr(hash_hmac('sha256', $order, setting('cron_key') . '|pay'), 0, 32); }

if (!defined('DW_NO_SESSION')) { session_boot(); }
settings_all();     // 설정을 미리 읽는다 (설치 전이면 여기서 설치 화면으로 넘어간다)
// DB 구조 올리기: 접속이 많을 때 여러 요청이 한꺼번에 하면 같은 칸을 두 번 만들다 멈추므로, 잠금을 잡은 한 요청만 하고 나머지는 끝나기를 기다린다
if ((int)setting('schema_ver', 1) < DW_SCHEMA) {
    $dwLock = (int)val("SELECT GET_LOCK('dw_migrate', 30)");
    settings_all(true);                                        // 기다리는 동안 다른 요청이 끝냈을 수 있다
    if ((int)setting('schema_ver', 1) < DW_SCHEMA) { require_once DW_ROOT . '/inc/migrate.php'; dw_migrate((int)setting('schema_ver', 1)); }
    if ($dwLock) { val("SELECT RELEASE_LOCK('dw_migrate')"); }
}
