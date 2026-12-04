<?php
/**
 * 도그워크(DogWalk) - 애견신문: 네이버 뉴스 검색 API 로 하루에 한 호씩 반려견 소식을 모아 신문처럼 보여 준다
 *   - 첫 호: 2026년 12월 1일 (news_start). 하루가 한 호(제 N 호)
 *   - 지난 날의 호는 한 번 만들면 그대로 두고, 오늘 호는 한 시간마다 새 소식을 더한다 (maybe_cron, 또는 신문을 볼 때)
 *   - 네이버 API 는 제목·두세 줄 요약·원문 주소만 준다. 기사 전문은 싣지 않고 [원문 보기]로 언론사 사이트로 보낸다
 *   - 검색은 최신순으로 한 검색어에 최대 1000건까지 거슬러 갈 수 있다. 너무 오래된 날은 다 못 찾을 수 있다
 */

/** 면(섹션): 설정(news_sections) 한 줄 = "이름|검색어1,검색어2" */
function news_sections()
{
    $out = array();
    foreach (preg_split('/[\r\n]+/', (string)setting('news_sections', '')) as $ln) {
        $p = array_map('trim', explode('|', $ln, 2));
        if (count($p) < 2 || $p[0] === '' || $p[1] === '') { continue; }
        $qs = array_values(array_filter(array_map('trim', explode(',', $p[1])), 'strlen'));
        if ($qs) { $out[mb_substr($p[0], 0, 12)] = array_slice($qs, 0, 4); }
    }
    if (!$out) { $out = array('반려견 소식' => array('반려견', '강아지'), '건강 · 의료' => array('반려견 건강', '동물병원'), '정책 · 생활' => array('반려동물 정책', '반려동물 보험'), '산책 · 여행' => array('반려견 동반', '애견 동반 여행')); }
    return $out;
}

function news_start() { $d = setting('news_start', '2026-12-01'); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '2026-12-01'; }
function news_no($day) { return (int)floor((strtotime($day) - strtotime(news_start())) / 86400) + 1; }      // 제 N 호
function news_ready() { return trim((string)setting('news_id', '')) !== '' && trim((string)setting('news_secret', '')) !== ''; }

/** 네이버 뉴스 검색 한 번. 성공하면 items 배열, 실패하면 array('error' => 이유) */
function news_api($q, $start)
{
    if (!function_exists('curl_init')) { return array('error' => 'PHP curl 확장이 필요합니다.'); }
    // 네이버 검색 API는 NAVER API HUB(네이버 클라우드 플랫폼)로 옮겨졌습니다.
    $ch = curl_init('https://naverapihub.apigw.ntruss.com/search/v1/news?' . http_build_query(array('query' => $q, 'display' => 100, 'start' => $start, 'sort' => 'date')));
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_HTTPHEADER => array('X-NCP-APIGW-API-KEY-ID: ' . trim(setting('news_id')), 'X-NCP-APIGW-API-KEY: ' . trim(setting('news_secret')))));
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $j = json_decode((string)$body, true);
    if ($code !== 200 || !is_array($j)) {
        $m = is_array($j) && isset($j['errorMessage']) ? $j['errorMessage'] : (is_array($j) && isset($j['error']['message']) ? $j['error']['message'] : ($err !== '' ? $err : 'HTTP ' . $code));
        if ($code === 401 || $code === 403) { $m = 'Client ID / Secret 이 맞지 않거나 Application 에 뉴스 검색 API가 선택되지 않았습니다. (' . $m . ')'; }
        elseif ($code === 429) { $m = '검색 한도를 넘었습니다. (' . $m . ')'; }
        return array('error' => $m);
    }
    return isset($j['items']) ? $j['items'] : array();
}

function news_clean($t) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$t), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }

/** 원문 주소로 언론사 이름 (자주 나오는 곳만, 나머지는 도메인) */
function news_press($url)
{
    $h = strtolower((string)parse_url($url, PHP_URL_HOST));
    $h = preg_replace('/^(www|m|news|n|mobile)\./', '', $h);
    $map = array('yna.co.kr' => '연합뉴스', 'yonhapnewstv.co.kr' => '연합뉴스TV', 'newsis.com' => '뉴시스', 'news1.kr' => '뉴스1', 'chosun.com' => '조선일보', 'joongang.co.kr' => '중앙일보',
        'donga.com' => '동아일보', 'hani.co.kr' => '한겨레', 'khan.co.kr' => '경향신문', 'hankookilbo.com' => '한국일보', 'mk.co.kr' => '매일경제', 'hankyung.com' => '한국경제',
        'sedaily.com' => '서울경제', 'mt.co.kr' => '머니투데이', 'edaily.co.kr' => '이데일리', 'kbs.co.kr' => 'KBS', 'imbc.com' => 'MBC', 'sbs.co.kr' => 'SBS', 'ytn.co.kr' => 'YTN',
        'jtbc.co.kr' => 'JTBC', 'mbn.co.kr' => 'MBN', 'nocutnews.co.kr' => '노컷뉴스', 'ohmynews.com' => '오마이뉴스', 'segye.com' => '세계일보', 'kmib.co.kr' => '국민일보',
        'seoul.co.kr' => '서울신문', 'munhwa.com' => '문화일보', 'heraldcorp.com' => '헤럴드경제', 'asiae.co.kr' => '아시아경제', 'fnnews.com' => '파이낸셜뉴스', 'newspim.com' => '뉴스핌',
        'dailyvet.co.kr' => '데일리벳', 'mypetlife.co.kr' => '마이펫뉴스', 'kbsm.net' => '경북매일', 'busan.com' => '부산일보', 'kookje.co.kr' => '국제신문', 'zdnet.co.kr' => '지디넷코리아', 'etnews.com' => '전자신문');
    if (isset($map[$h])) { return $map[$h]; }
    foreach ($map as $d => $n) { if (substr($h, -strlen($d) - 1) === '.' . $d) { return $n; } }
    return $h;
}

/** 반려견 기사인지 (검색어가 넓어 엉뚱한 기사가 섞이는 것을 거른다) */
function news_ok($title, $desc)
{
    $t = $title . ' ' . $desc;
    if (!preg_match('/(강아지|반려견|반려동물|애견|댕댕|펫|수의|동물병원|유기견|견주|보호자|산책)/u', $t)) { return false; }
    if (preg_match('/(개최|개막|개발|개선|개인|개정|개편)/u', $title) && !preg_match('/(강아지|반려견|반려동물|애견)/u', $t)) { return false; }
    return true;
}

/**
 * 하루치(한 호)를 만든다. $day: Y-m-d. 이미 있으면 새 기사만 더한다.
 * 돌려줌: array('added' => 새로 넣은 수, 'error' => '' 또는 이유)
 */
function news_build($day)
{
    if (!news_ready()) { return array('added' => 0, 'error' => '관리자 > 애견신문에서 네이버 API 키를 먼저 넣어 주세요.'); }
    $t0 = strtotime($day . ' 00:00:00'); $t1 = $t0 + 86400;
    $added = 0; $err = '';
    $seen = array();
    foreach (rows('SELECT title FROM dw_news WHERE day = ?', array($day)) as $r) { $seen[news_key($r['title'])] = 1; }
    $sort = (int)val('SELECT COUNT(*) FROM dw_news WHERE day = ?', array($day));
    $cap = clampi(setting('news_per_sec', '10'), 3, 30);                  // 면마다 하루에 싣는 기사 수
    $live = $day === date('Y-m-d');                                         // 오늘 호: 한 번에 몇 건씩만 더해 하루 내내 고르게 채운다
    foreach (news_sections() as $sec => $qs) {
        $cand = array();
        foreach ($qs as $q) {
            for ($start = 1; $start <= 1000; $start += 100) {          // 최신순으로 내려가다 그날보다 오래된 기사가 나오면 멈춘다
                $items = news_api($q, $start);
                if (isset($items['error'])) { $err = $items['error']; break 3; }
                if (!$items) { break; }
                $older = false;
                foreach ($items as $it) {
                    $ts = strtotime(isset($it['pubDate']) ? $it['pubDate'] : '');
                    if (!$ts) { continue; }
                    if ($ts >= $t1) { continue; }
                    if ($ts < $t0) { $older = true; continue; }
                    $title = news_clean($it['title']); $desc = news_clean($it['description']);
                    if ($title === '' || !news_ok($title, $desc)) { continue; }
                    $k = news_key($title);
                    if (isset($seen[$k])) { continue; }
                    $seen[$k] = 1;
                    $link = isset($it['originallink']) && $it['originallink'] !== '' ? $it['originallink'] : $it['link'];
                    $cand[] = array('ts' => $ts, 'title' => $title, 'desc' => $desc, 'link' => mb_substr($link, 0, 500), 'nlink' => mb_substr((string)$it['link'], 0, 500));
                }
                if ($older) { break; }
            }
        }
        $have = (int)val('SELECT COUNT(*) FROM dw_news WHERE day = ? AND section = ?', array($day, $sec));
        $room = min($cap - $have, $live ? max(2, (int)ceil($cap / 6)) : $cap);
        if ($room <= 0 || !$cand) { continue; }
        usort($cand, function ($x, $y) { return $y['ts'] - $x['ts']; });
        $pickIdx = array();                                                 // 하루 동안 고르게: 시간 순 목록에서 띄엄띄엄 고른다
        $nC = count($cand);
        if ($nC <= $room) { $pickIdx = range(0, $nC - 1); }
        else { for ($i = 0; $i < $room; $i++) { $pickIdx[] = (int)floor($i * $nC / $room); } }
        foreach ($pickIdx as $i) {
            $c = $cand[$i];
            if (val('SELECT 1 FROM dw_news WHERE link = ?', array($c['link']))) { continue; }
            q('INSERT INTO dw_news (day, section, title, descr, link, nlink, press, pub_at, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array($day, $sec, mb_substr($c['title'], 0, 200), mb_substr($c['desc'], 0, 400), $c['link'], $c['nlink'],
                    mb_substr(news_press($c['link']), 0, 40), date('Y-m-d H:i:s', $c['ts']), ++$sort, now()));
            $added++;
        }
    }
    q('INSERT INTO dw_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', array('news_built_' . $day, (string)time()));
    return array('added' => $added, 'error' => $err);
}
/** 같은 기사가 언론사마다 조금씩 다른 제목으로 여러 번 나오는 것을 하나로 본다 */
function news_key($t)
{
    $t = preg_replace('/\[[^\]]*\]|\([^)]*\)|[^\p{L}\p{N}]+/u', '', mb_strtolower($t));
    return mb_substr($t, 0, 18);
}

/** 오늘 호는 한 시간마다, 어제 호는 아직 안 만들었으면 만든다 (maybe_cron 과 신문 화면에서 부른다) */
function news_auto()
{
    if (setting('news_on', '1') !== '1' || !news_ready()) { return; }
    $today = date('Y-m-d'); $yest = date('Y-m-d', time() - 86400);
    foreach (array($yest, $today) as $d) {
        if ($d < news_start()) { continue; }
        $last = (int)val('SELECT v FROM dw_settings WHERE k = ?', array('news_built_' . $d));
        $stale = $d === $today ? time() - $last > 3600 : ($last === 0 || $last < strtotime($d . ' 23:59:59'));   // 어제 호는 하루가 끝난 뒤 한 번 더
        if ($stale) { @set_time_limit(60); news_build($d); }
    }
}

/** 기사 원문의 대표 사진 주소 (og:image). 못 찾으면 '' */
function news_ogimage($url)
{
    if (!function_exists('curl_init') || !preg_match('#^https?://#i', $url)) { return ''; }
    $buf = '';
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; DogWalkNews/1.0; +https://www.dogwalk.kr)', CURLOPT_ENCODING => '',
        CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf) { $buf .= $d; return strlen($buf) > 300000 ? 0 : strlen($d); }));   // 앞부분만 읽는다
    curl_exec($ch); $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL); curl_close($ch);
    $img = '';
    foreach (array('og:image', 'twitter:image') as $p) {
        if (preg_match('#<meta[^>]+(?:property|name)\s*=\s*["\']' . preg_quote($p, '#') . '["\'][^>]*>#i', $buf, $m)
            && preg_match('#content\s*=\s*["\']([^"\']+)["\']#i', $m[0], $c)) { $img = html_entity_decode(trim($c[1]), ENT_QUOTES, 'UTF-8'); break; }
    }
    if ($img === '') { return ''; }
    if (strpos($img, '//') === 0) { $img = 'https:' . $img; }
    elseif (!preg_match('#^https?://#i', $img)) { $b = parse_url($final !== '' ? $final : $url); if (empty($b['host'])) { return ''; } $img = 'https://' . $b['host'] . ($img[0] === '/' ? '' : '/') . $img; }
    $img = preg_replace('#^http://#i', 'https://', $img);                    // 우리 사이트가 https 라서
    return strlen($img) <= 500 ? $img : '';
}

/** 1면 기사의 사진: 처음 보여 줄 때 한 번만 찾아서 저장 */
function news_lead_img(&$r)
{
    if (!$r) { return ''; }
    if (!array_key_exists('img', $r) || $r['img'] === null) {
        $r['img'] = news_ogimage($r['link'] !== '' ? $r['link'] : $r['nlink']);
        q('UPDATE dw_news SET img = ? WHERE id = ?', array($r['img'], (int)$r['id']));
    }
    return (string)$r['img'];
}

/** 한 호의 기사 (면 순서대로) */
function news_issue($day)
{
    $secs = array_keys(news_sections()); $out = array();
    foreach ($secs as $s) { $out[$s] = array(); }
    foreach (rows('SELECT * FROM dw_news WHERE day = ? AND hidden = 0 ORDER BY pub_at DESC, id DESC', array($day)) as $r) {
        if (!isset($out[$r['section']])) { $out[$r['section']] = array(); }
        $out[$r['section']][] = $r;
    }
    return $out;
}
