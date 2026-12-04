<?php
/**
 * 도그워크(DogWalk) - 강아지 음악방: 유튜브 영상을 골라 두고 강아지에게 들려준다
 *   - 관리자가 유튜브에서 찾아(검색: YouTube Data API 키 필요 / 주소 붙여넣기: 키 없이도 됨) 칸(카테고리)마다 담아 둔다
 *   - 회원은 그 목록에서 골라 듣는다. 재생은 유튜브 공식 플레이어(IFrame)로만 한다 (화면에 보이게, 200x200 이상)
 *   - 검색은 하루 한도(약 100회)가 있으므로 같은 검색어는 하루 동안 data/yt 에 저장해 두고 다시 쓴다
 */

/** 칸 목록: 설정(mroom_cats)의 한 줄 = "코드|이름". 코드는 영문 소문자·숫자 */
function mroom_cats()
{
    $out = array();
    foreach (preg_split('/[\r\n]+/', (string)setting('mroom_cats', '')) as $ln) {
        $p = array_map('trim', explode('|', $ln, 2));
        if (count($p) < 2 || $p[1] === '') { continue; }
        $code = strtolower(preg_replace('/[^a-z0-9_]/i', '', $p[0]));
        if ($code === '' || isset($out[$code])) { continue; }
        $out[$code] = mb_substr($p[1], 0, 20);
    }
    if (!$out) { $out = array('alone' => '혼자 있을 때', 'sleep' => '잠잘 때', 'classic' => '클래식', 'walk' => '신나는 산책'); }
    return $out;
}

/** 유튜브 주소(또는 영상 ID)에서 11자리 영상 ID 를 뽑는다. 못 찾으면 '' */
function yt_id_from($s)
{
    $s = trim((string)$s);
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $s)) { return $s; }
    if (preg_match('#(?:youtu\.be/|youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/|v/))([A-Za-z0-9_-]{11})#', $s, $m)) { return $m[1]; }
    return '';
}

/** ISO 8601 길이(PT1H2M3S) → 초 */
function yt_secs($iso)
{
    if (!preg_match('/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', (string)$iso, $m)) { return 0; }
    $g = function ($i) use ($m) { return isset($m[$i]) && $m[$i] !== '' ? (int)$m[$i] : 0; };
    return $g(1) * 86400 + $g(2) * 3600 + $g(3) * 60 + $g(4);
}
function yt_len_txt($s)
{
    $s = (int)$s;
    if ($s <= 0) { return ''; }
    return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60), $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
}

/** 주소 하나를 가져온다. [본문, HTTP 코드, 오류] */
function yt_http($url)
{
    if (!function_exists('curl_init')) { return array('', 0, 'PHP curl 확장이 필요합니다.'); }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => array('Referer: ' . rtrim(setting('seo_url', 'https://www.dogwalk.kr'), '/') . '/')));
    $body = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch);
    curl_close($ch);
    return array($body === false ? '' : (string)$body, $code, $err);
}

/** YouTube Data API 호출. 성공하면 배열, 실패하면 array('error' => 이유) */
function yt_api($path, $params)
{
    $key = trim((string)setting('yt_api_key', ''));
    if ($key === '') { return array('error' => '관리자 > 음악방에서 YouTube Data API 키를 먼저 넣어 주세요.'); }
    $params['key'] = $key;
    list($body, $code, $err) = yt_http('https://www.googleapis.com/youtube/v3/' . $path . '?' . http_build_query($params));
    $j = json_decode($body, true);
    if ($code !== 200 || !is_array($j)) {
        $why = is_array($j) && isset($j['error']['errors'][0]['reason']) ? $j['error']['errors'][0]['reason'] : '';
        $msg = is_array($j) && isset($j['error']['message']) ? strip_tags($j['error']['message']) : ($err !== '' ? $err : 'HTTP ' . $code);
        if (in_array($why, array('quotaExceeded', 'dailyLimitExceeded'), true)) { $msg = '오늘 검색 한도를 다 썼습니다. 내일(한국 시간 오후 4~5시쯤) 다시 쓸 수 있어요. 그동안은 주소 붙여넣기로 담아 주세요.'; }
        elseif (in_array($why, array('keyInvalid', 'badRequest'), true) && stripos($msg, 'key') !== false) { $msg = 'API 키가 맞지 않습니다. 키를 다시 확인해 주세요.'; }
        return array('error' => $msg);
    }
    return $j;
}

/** 영상 여러 개의 자세한 정보(길이·퍼가기 허용·제목). id => 정보 */
function yt_videos($ids)
{
    $ids = array_values(array_unique(array_filter($ids)));
    if (!$ids) { return array(); }
    $j = yt_api('videos', array('part' => 'snippet,contentDetails,status', 'id' => implode(',', array_slice($ids, 0, 50)), 'hl' => 'ko'));
    if (isset($j['error'])) { return $j; }
    $out = array();
    foreach (isset($j['items']) ? $j['items'] : array() as $v) {
        $sn = $v['snippet'];
        $out[$v['id']] = array('id' => $v['id'], 'title' => isset($sn['localized']['title']) ? $sn['localized']['title'] : $sn['title'], 'channel' => $sn['channelTitle'],
            'secs' => yt_secs(isset($v['contentDetails']['duration']) ? $v['contentDetails']['duration'] : ''),
            'embed' => !empty($v['status']['embeddable']) && (isset($v['status']['privacyStatus']) ? $v['status']['privacyStatus'] === 'public' : true),
            'kids' => !empty($v['status']['madeForKids']), 'live' => isset($sn['liveBroadcastContent']) && $sn['liveBroadcastContent'] !== 'none');
    }
    return $out;
}

/** 검색: 사이트에서 틀 수 있는 영상만, 한국 기준. 같은 검색어는 하루 동안 저장해 둔 결과를 쓴다 */
function yt_search($q)
{
    $q = mb_substr(trim((string)$q), 0, 80);
    if ($q === '') { return array(); }
    $dir = DW_ROOT . '/data/yt';
    $file = $dir . '/' . md5(mb_strtolower($q)) . '.json';
    if (is_file($file) && filemtime($file) > time() - 86400) {
        $c = json_decode((string)file_get_contents($file), true);
        if (is_array($c)) { return $c; }
    }
    $j = yt_api('search', array('part' => 'snippet', 'q' => $q, 'type' => 'video', 'videoEmbeddable' => 'true', 'safeSearch' => 'strict',
        'maxResults' => 15, 'regionCode' => 'KR', 'relevanceLanguage' => 'ko'));
    if (isset($j['error'])) { return $j; }
    $ids = array();
    foreach (isset($j['items']) ? $j['items'] : array() as $it) { if (isset($it['id']['videoId'])) { $ids[] = $it['id']['videoId']; } }
    $info = yt_videos($ids);
    if (isset($info['error'])) { return $info; }
    $out = array();
    foreach ($ids as $id) { if (isset($info[$id]) && $info[$id]['embed']) { $out[] = $info[$id]; } }   // 퍼가기를 막은 영상은 뺀다
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    @file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
    return $out;
}

/** 키 없이 영상 하나의 제목·채널을 가져온다 (oEmbed). 퍼가기를 막은 영상은 실패한다 */
function yt_oembed($id)
{
    list($body, $code) = yt_http('https://www.youtube.com/oembed?format=json&url=' . rawurlencode('https://www.youtube.com/watch?v=' . $id));
    $j = json_decode($body, true);
    if ($code !== 200 || !is_array($j) || empty($j['title'])) {
        return array('error' => $code === 401 || $code === 403 ? '이 영상은 주인이 다른 사이트에서 트는 것을 막아 두었습니다.' : ($code === 404 || $code === 400 ? '영상을 찾지 못했습니다. 주소를 확인해 주세요.' : '유튜브에 연결하지 못했습니다.'));
    }
    return array('id' => $id, 'title' => $j['title'], 'channel' => isset($j['author_name']) ? $j['author_name'] : '', 'secs' => 0, 'embed' => true);
}

function yt_thumb($id) { return 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/mqdefault.jpg'; }

/** 회원 화면에 보낼 목록: 칸 코드 => [곡...] */
function mroom_list()
{
    $cats = mroom_cats(); $out = array();
    foreach ($cats as $c => $n) { $out[$c] = array(); }
    foreach (rows('SELECT id, cat, yt_id, title, channel, secs FROM dw_mroom WHERE is_active = 1 ORDER BY sort, id') as $r) {
        if (!isset($out[$r['cat']])) { continue; }
        $out[$r['cat']][] = array('id' => (int)$r['id'], 'yt' => $r['yt_id'], 'title' => $r['title'], 'ch' => $r['channel'], 'len' => yt_len_txt($r['secs']));
    }
    return $out;
}
