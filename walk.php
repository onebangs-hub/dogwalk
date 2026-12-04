<?php
/**
 * 도그워크(DogWalk) - 밖으로 산책 가기 (밖에서 강아지와 걷는 산책을 휴대폰으로 잰다)
 *   휴대폰의 위치(GPS)로 실제로 걸은 시간과 거리를 재서 기록으로 남긴다.
 *   - 위치 흔들림을 걸러 낸다: 정확도가 낮은 위치는 버리고, 칼만 필터로 다듬고, 제자리 흔들림·순간 튐은 거리에 넣지 않는다
 *   - 시간은 시계로 잰다(화면이 꺼져 타이머가 느려져도 맞는다). 멈춰 서 있던 시간은 '움직인 시간'에서 뺀다
 *   - 산책 중 소변·대변·물·쉼을 지도에 표시하고, 몸무게로 강아지가 쓴 열량을 어림한다
 *   - 끝나면 걸은 길과 기록을 한 장에 담은 '산책 인증샷'을 만들어 저장·공유한다
 *   걸은 길은 내 기록에만 저장되며 다른 보호자에게는 보이지 않는다.
 */
require __DIR__ . '/inc/page.php';

$u = require_login();                 // 실제 산책은 이 기기의 계정에 기록한다
$arg = array($u['id']);
$sum = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d, COALESCE(SUM(duration),0) t, COALESCE(SUM(kcal),0) k FROM dw_real_walks WHERE user_id = ?', $arg);
$list = rows('SELECT id, dog_name, distance, duration, moving, kcal, weight, events, path IS NOT NULL AND path <> \'\' has_path, created_at FROM dw_real_walks WHERE user_id = ? ORDER BY id DESC LIMIT 20', $arg);
$dogName = !empty($u['dog_name']) ? $u['dog_name'] : '';
$dogKg = isset($u['dog_weight']) && $u['dog_weight'] !== null && (float)$u['dog_weight'] > 0 ? (float)$u['dog_weight'] : '';

function rw_dist($m) { return $m >= 1000 ? number_format($m / 1000, 2) . ' km' : nf(round($m)) . ' m'; }
function rw_time($s)
{
    $s = (int)$s;
    return $s >= 3600 ? sprintf('%d시간 %d분', intdiv($s, 3600), intdiv($s % 3600, 60)) : sprintf('%d분 %02d초', intdiv($s, 60), $s % 60);
}
function rw_count($events)
{
    $c = array('pee' => 0, 'poop' => 0, 'water' => 0, 'rest' => 0);
    foreach ((array)json_decode((string)$events, true) as $e) { if (isset($e['k'], $c[$e['k']])) { $c[$e['k']]++; } }
    return $c;
}
$ico = array(   // 표시 아이콘 (지도·버튼·인증샷이 같은 모양을 쓴다)
    'pee' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.2c-3.4 4.6-5.6 8-5.6 10.9a5.6 5.6 0 0 0 11.2 0c0-2.9-2.2-6.3-5.6-10.9z" fill="currentColor"/></svg>',
    'poop' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12.6 3.4c.6 1.6-.3 2.6-1.6 3.1 2.6.1 4.3 1.3 4.1 3.2 2 .3 3.3 1.6 3.1 3.4 1.6.6 2.4 1.9 2.2 3.4-.3 2.3-2.7 3.5-8.4 3.5S3.6 18.8 3.4 16.5c-.1-1.5.7-2.8 2.3-3.4-.2-1.8 1.1-3.1 3.1-3.4-.3-2.2 1.7-3.6 3.8-6.3z" fill="currentColor"/></svg>',
    'water' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 9h14l-1.6 9.1A2.4 2.4 0 0 1 15 20H9a2.4 2.4 0 0 1-2.4-1.9L5 9z" fill="currentColor"/><path d="M4 9h16" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>',
    'rest' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="5" width="3.4" height="14" rx="1.2" fill="currentColor"/><rect x="13.6" y="5" width="3.4" height="14" rx="1.2" fill="currentColor"/></svg>',
);
$evName = array('pee' => '소변', 'poop' => '대변', 'water' => '물', 'rest' => '쉼');

page_head('밖으로 산책 가기', 'walk');
?>
<link rel="stylesheet" href="<?php echo h(asset('assets/vendor/leaflet/leaflet.css')); ?>">
<script src="<?php echo h(asset('assets/vendor/leaflet/leaflet.js')); ?>"></script>
<h1>밖으로 산책 가기</h1>
<p class="lead">휴대폰을 들고 강아지와 밖을 걸으면 걸은 길·시간·거리와 강아지가 쓴 열량을 재 드립니다. 걸은 길은 <b>내 기록에만</b> 저장되며, 다른 보호자에게는 보이지 않습니다.</p>

<div class="card rw-note" id="rwDesktop" hidden>
  <p><b>밖으로 산책 가기는 휴대폰에서 씁니다.</b> 지금 화면은 컴퓨터로 보입니다. 휴대폰 브라우저로 이 주소를 열어 주세요. 지난 기록과 인증샷은 여기서도 볼 수 있습니다.</p>
</div>
<div class="card rw-note warn" id="rwNoGeo" hidden>
  <p id="rwNoGeoMsg">이 브라우저에서는 위치를 쓸 수 없습니다.</p>
</div>

<section class="rw-live" id="rwCard">
  <div class="rw-mapwrap">
    <div class="rw-map" id="rwMap"><div class="rw-mapempty" id="rwMapEmpty">산책을 시작하면 걸은 길이 여기에 그려집니다.</div></div>
    <div class="rw-gps hidden" id="rwGps"><i></i><span id="rwGpsTxt">GPS</span></div>
    <button type="button" class="rw-follow" id="rwFollow" hidden aria-label="내 위치로">내 위치</button>
  </div>
  <div class="rw-stats">
    <div><span>산책 시간</span><b id="rwMin">0</b><em>min</em></div>
    <div><span>거리</span><b id="rwKm">0.00</b><em>km</em></div>
    <div><span>강아지 칼로리 <button type="button" class="rw-q" id="rwKcalQ" aria-label="칼로리 계산 방법">?</button></span><b id="rwKcal">-</b><em>kcal</em></div>
  </div>
  <p class="rw-kcalhelp" id="rwKcalHelp" hidden>강아지 열량은 걷기에서 몸무게 1kg 이 1km 를 갈 때 약 0.8kcal(빠르게 걸으면 1.1kcal)를 쓴다는 일반적인 어림값으로 셉니다. 견종·나이·몸 상태에 따라 다르니 참고로만 봐 주세요.</p>
  <div class="rw-sub">
    <div><span>움직인 시간</span><b id="rwMove">0분</b></div>
    <div><span>평균 속도</span><b id="rwPace">-</b></div>
    <div><span>지금 상태</span><b id="rwMode">대기</b></div>
  </div>

  <div class="rw-marks" id="rwMarks" aria-label="산책 중 표시">
    <?php foreach ($evName as $k => $n): ?><button type="button" class="rw-mark m-<?php echo $k; ?>" data-k="<?php echo $k; ?>" disabled><i><?php echo $ico[$k]; ?></i><span><?php echo $n; ?></span><b id="rwC_<?php echo $k; ?>"></b></button><?php endforeach; ?>
  </div>
  <p class="rw-undo hidden" id="rwUndoRow"><span id="rwUndoTxt"></span> <button type="button" class="linkbtn" id="rwUndo">지우기</button></p>

  <div class="rw-dog">
    <label>강아지 이름<input type="text" id="rwDog" maxlength="12" value="<?php echo h($dogName); ?>" placeholder="이름"></label>
    <label>몸무게 (kg)<input type="number" id="rwKg" min="0.5" max="90" step="0.1" inputmode="decimal" value="<?php echo h((string)$dogKg); ?>" placeholder="예: 6.5"></label>
  </div>
  <div class="rw-btns">
    <button type="button" class="btn btn-primary lg" id="rwStart">산책 시작</button>
    <button type="button" class="btn lg hidden" id="rwPause">잠시 멈춤</button>
    <button type="button" class="btn lg hidden" id="rwStop">끝내고 저장</button>
  </div>
  <p class="rw-state" id="rwState">시작을 누르면 위치 사용을 묻습니다. 허락해 주세요. 하늘이 트인 곳에서 더 정확합니다.</p>

  <div class="rw-done hidden" id="rwDone">
    <p class="rw-done-t" id="rwDoneT">기록했습니다.</p>
    <button type="button" class="btn rw-shotbtn lg" id="rwShotNow">산책 인증샷 만들기</button>
    <button type="button" class="btn lg" id="rwNew">새 산책</button>
  </div>
</section>

<div class="rw-sum">
  <div><span>지금까지</span><b><?php echo (int)$sum['c']; ?>번</b></div>
  <div><span>걸은 거리</span><b><?php echo h(rw_dist((float)$sum['d'])); ?></b></div>
  <div><span>걸은 시간</span><b><?php echo h(rw_time((int)$sum['t'])); ?></b></div>
  <div><span>강아지 열량</span><b><?php echo nf((int)$sum['k']); ?> kcal</b></div>
</div>

<h2>지난 기록</h2>
<?php if (!$list): ?>
  <div class="card empty"><p>아직 기록이 없습니다. 휴대폰을 들고 한 바퀴 돌아 보세요.</p></div>
<?php else: ?>
  <div class="rw-list">
    <?php foreach ($list as $w): $c = rw_count($w['events']); $id = (int)$w['id']; ?>
      <article class="rw-item" id="rwItem<?php echo $id; ?>" data-id="<?php echo $id; ?>" data-dog="<?php echo h($w['dog_name']); ?>" data-dist="<?php echo (float)$w['distance']; ?>"
        data-sec="<?php echo (int)$w['duration']; ?>" data-kcal="<?php echo (int)$w['kcal']; ?>" data-date="<?php echo h(substr($w['created_at'], 0, 16)); ?>">
        <div class="rw-item-h">
          <b><?php echo h($w['dog_name'] !== '' ? $w['dog_name'] : '강아지'); ?></b>
          <span><?php echo h(substr($w['created_at'], 0, 16)); ?></span>
        </div>
        <div class="rw-item-s">
          <div><span>거리</span><b><?php echo h(rw_dist((float)$w['distance'])); ?></b></div>
          <div><span>시간</span><b><?php echo h(rw_time((int)$w['duration'])); ?></b></div>
          <div><span>열량</span><b><?php echo (int)$w['kcal'] > 0 ? nf((int)$w['kcal']) . ' kcal' : '-'; ?></b></div>
        </div>
        <?php if (array_sum($c)): ?><p class="rw-item-e"><?php foreach ($c as $k => $n) { if ($n) { echo '<span class="m-' . $k . '"><i>' . $ico[$k] . '</i>' . $evName[$k] . ' ' . $n . '</span>'; } } ?></p><?php endif; ?>
        <?php if ($w['has_path']): ?>
          <div class="rw-item-b"><button type="button" class="btn sm rw-see">지도</button><button type="button" class="btn sm rw-shot">인증샷</button></div>
          <div class="rw-map past hidden" id="rwPast<?php echo $id; ?>"></div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="rw-sheet hidden" id="rwSheet" role="dialog" aria-modal="true" aria-labelledby="rwSheetT">
  <div class="rw-sheet-in">
    <div class="rw-sheet-h"><b id="rwSheetT">산책 인증샷</b><button type="button" class="linkbtn" id="rwSheetX">닫기</button></div>
    <div class="rw-shot-wrap"><img id="rwShotImg" alt="산책 인증샷"><p id="rwShotWait">만드는 중…</p></div>
    <div class="rw-sheet-b">
      <label class="btn sm">강아지 사진 넣기<input type="file" id="rwPhoto" accept="image/*" hidden></label>
      <button type="button" class="btn sm hidden" id="rwPhotoX">사진 빼기</button>
      <a class="btn btn-primary sm" id="rwSave" download="dogwalk.png">저장하기</a>
      <button type="button" class="btn sm hidden" id="rwShare">공유하기</button>
    </div>
  </div>
</div>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var API = <?php echo json_encode(url('api.php'), JSON_UNESCAPED_SLASHES); ?>, CSRF = <?php echo json_encode(csrf_token()); ?>;
  var DOG_IMG = <?php echo json_encode(asset('assets/img/icon-192.png'), JSON_UNESCAPED_SLASHES); ?>, LOGO = <?php echo json_encode(asset('assets/img/logo_row.png'), JSON_UNESCAPED_SLASHES); ?>;
  var ICO = <?php echo json_encode($ico, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, EVN = <?php echo json_encode($evName, JSON_UNESCAPED_UNICODE); ?>;
  var EVC = { pee: '#f2b705', poop: '#8a5a2b', water: '#2f93d8', rest: '#4caf50' };
  var KEY = 'dogwalk_real2', PHOTO_KEY = 'dogwalk_dogphoto';
  var MAX_ACC = 30, Q = 2, MAX_SPEED = 4.5, IDLE_SEC = 60, PATH_MAX = 3000;
  var hasMap = typeof L !== 'undefined';
  var TILE = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', ATTR = '© OpenStreetMap';

  /* ---------- 상태 ---------- */
  var S = null;                       // 기록 중인 산책 (localStorage 에도 둔다)
  function fresh() { return { v: 2, on: false, pause: false, start: 0, paused: 0, pauseAt: 0, dist: 0, moving: 0, path: [], events: [], last: null, lastMove: 0, idle: false, spikes: 0, kf: null, acc: 0, fix: null }; }
  S = fresh();
  var wid = null, tid = null, lock = null, saved = null, follow = true;

  function now() { return Date.now(); }
  function elapsed() { if (!S.start) return 0; return Math.max(0, ((S.pause ? S.pauseAt : now()) - S.start - S.paused) / 1000); }
  function kg() { var v = parseFloat($('rwKg').value); return v > 0 && v <= 90 ? v : 0; }
  function kcalOf(m, sec, w) { if (!w || m <= 0) return 0; var kmh = sec > 0 ? m / sec * 3.6 : 0; return Math.round(w * m / 1000 * (kmh > 7 ? 1.1 : 0.8)); }
  function store() { S.saveAt = now(); try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) {} }
  function clearStore() { try { localStorage.removeItem(KEY); } catch (e) {} }

  /* ---------- 거리·필터 ---------- */
  function metres(a, b) {                       // 하버사인 (m)
    var R = 6371000, p = Math.PI / 180, dLat = (b[0] - a[0]) * p, dLon = (b[1] - a[1]) * p;
    var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * p) * Math.cos(b[0] * p) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }
  function kalman(lat, lon, acc, t) {           // 위치 칼만 필터: 정확도가 낮은 위치일수록 덜 믿는다
    acc = Math.max(acc, 3);
    var K = S.kf;
    if (!K) { S.kf = { lat: lat, lon: lon, v: acc * acc, t: t }; return S.kf; }
    var dt = (t - K.t) / 1000;
    if (dt > 0) { K.v += dt * Q * Q; K.t = t; }
    var g = K.v / (K.v + acc * acc);
    K.lat += g * (lat - K.lat); K.lon += g * (lon - K.lon); K.v = (1 - g) * K.v;
    return K;
  }
  function simplify(pts, tol) {                 // 더글라스-포이커: 모양은 두고 점 수를 줄인다
    if (pts.length < 3) return pts.slice();
    var keep = new Uint8Array(pts.length); keep[0] = keep[pts.length - 1] = 1;
    var st = [[0, pts.length - 1]];
    var toXY = function (p) { return [p[1] * 111320 * Math.cos(pts[0][0] * Math.PI / 180), p[0] * 110540]; };
    var xy = pts.map(toXY);
    while (st.length) {
      var r = st.pop(), a = r[0], b = r[1], md = 0, mi = -1;
      var ax = xy[a][0], ay = xy[a][1], bx = xy[b][0], by = xy[b][1], L2 = (bx - ax) * (bx - ax) + (by - ay) * (by - ay);
      for (var i = a + 1; i < b; i++) {
        var px = xy[i][0], py = xy[i][1], t = L2 ? Math.max(0, Math.min(1, ((px - ax) * (bx - ax) + (py - ay) * (by - ay)) / L2)) : 0;
        var dx = px - (ax + t * (bx - ax)), dy = py - (ay + t * (by - ay)), d = dx * dx + dy * dy;
        if (d > md) { md = d; mi = i; }
      }
      if (mi > 0 && md > tol * tol) { keep[mi] = 1; st.push([a, mi], [mi, b]); }
    }
    return pts.filter(function (p, i) { return keep[i]; });
  }
  function pathForSave() {
    var p = S.path, tol = 1.5;
    while (p.length > PATH_MAX && tol < 40) { p = simplify(S.path, tol); tol *= 1.6; }
    return p.map(function (q) { return [Math.round(q[0] * 1e6) / 1e6, Math.round(q[1] * 1e6) / 1e6]; });
  }

  /* ---------- 지도 ---------- */
  function makeMap(el, center) {
    var m = L.map(el, { zoomControl: false, attributionControl: true }).setView(center || [37.5665, 126.9780], 17);
    L.tileLayer(TILE, { maxZoom: 19, attribution: ATTR }).addTo(m);
    L.control.zoom({ position: 'bottomright' }).addTo(m);
    return m;
  }
  function dogIcon() { return L.divIcon({ className: 'rw-dogpin', html: '<span><img src="' + DOG_IMG + '" alt=""></span>', iconSize: [46, 46], iconAnchor: [23, 23] }); }
  function evIcon(k) { return L.divIcon({ className: 'rw-evpin m-' + k, html: '<i>' + ICO[k] + '</i>', iconSize: [30, 30], iconAnchor: [15, 15] }); }
  function startIcon() { return L.divIcon({ className: 'rw-startpin', html: '<i></i>', iconSize: [18, 18], iconAnchor: [9, 9] }); }
  var live = { map: null, line: null, dog: null, start: null, evs: [] };
  function liveMap() {
    if (!hasMap) return null;
    if (!live.map) {
      var em = $('rwMapEmpty'); if (em) em.remove();
      live.map = makeMap($('rwMap'), S.fix ? [S.fix[0], S.fix[1]] : undefined);
      live.line = L.polyline([], { color: '#ff9f1c', weight: 7, opacity: .95, lineJoin: 'round', lineCap: 'round' }).addTo(live.map);
      live.map.on('dragstart', function () { follow = false; $('rwFollow').hidden = false; });
      setTimeout(function () { live.map.invalidateSize(); }, 200);
    }
    return live.map;
  }
  function paintMap() {
    var m = liveMap(); if (!m) return;
    live.line.setLatLngs(S.path);
    if (S.path.length && !live.start) live.start = L.marker(S.path[0], { icon: startIcon(), interactive: false }).addTo(m);
    var here = S.last ? [S.last[0], S.last[1]] : S.fix;
    if (here) {
      if (!live.dog) live.dog = L.marker(here, { icon: dogIcon(), zIndexOffset: 1000, interactive: false }).addTo(m);
      else live.dog.setLatLng(here);
      if (follow) m.setView(here, m.getZoom() < 15 ? 17 : m.getZoom(), { animate: true });
    }
    while (live.evs.length > S.events.length) m.removeLayer(live.evs.pop());
    for (var i = live.evs.length; i < S.events.length; i++) {
      var e = S.events[i];
      live.evs.push(L.marker([e.la, e.lo], { icon: evIcon(e.k), interactive: false }).addTo(m));
    }
  }
  $('rwFollow').addEventListener('click', function () { follow = true; $('rwFollow').hidden = true; paintMap(); });

  /* ---------- 화면 ---------- */
  function draw() {
    var sec = elapsed(), w = kg();
    $('rwMin').textContent = Math.floor(sec / 60);
    $('rwKm').textContent = (S.dist / 1000).toFixed(2);
    var kc = kcalOf(S.dist, S.moving || sec, w);
    $('rwKcal').textContent = w ? kc : '-';
    $('rwMove').textContent = Math.floor(S.moving / 60) + '분';
    $('rwPace').textContent = S.dist > 50 && S.moving > 30 ? (S.dist / S.moving * 3.6).toFixed(1) + ' km/h' : '-';
    $('rwMode').textContent = !S.on ? (S.start ? '끝남' : '대기') : S.pause ? '멈춤' : !S.last ? '위치 잡는 중' : S.idle ? '쉬는 중' : '걷는 중';
    ['pee', 'poop', 'water', 'rest'].forEach(function (k) { var n = S.events.filter(function (e) { return e.k === k; }).length; $('rwC_' + k).textContent = n || ''; });
    var g = $('rwGps');
    if (S.on && S.acc) {
      var lv = S.acc <= 10 ? 'good' : S.acc <= 20 ? 'ok' : 'weak';
      g.className = 'rw-gps ' + lv;
      $('rwGpsTxt').textContent = 'GPS ' + (lv === 'good' ? '좋음' : lv === 'ok' ? '보통' : '약함') + ' ±' + Math.round(S.acc) + 'm';
    } else g.className = 'rw-gps hidden';
  }
  var warned = false;                                            // 흔들림 안내를 띄웠으면 잘 잡히는 순간 되돌린다
  function say(t, warn) { $('rwState').textContent = t; warned = !!warn; }

  /* ---------- 위치 받기 ---------- */
  function onPos(p) {
    var c = p.coords, t = p.timestamp || now();
    S.acc = c.accuracy || 99;
    if (!S.on) return;
    if (S.pause) { draw(); return; }
    if (S.acc > MAX_ACC) { say('위치가 흔들립니다(±' + Math.round(S.acc) + 'm). 하늘이 트인 곳으로 나가면 잘 잡힙니다.', true); draw(); return; }
    if (S.kf) {                                              // 튀는 위치는 필터에 넣기 전에 거른다 (넣으면 필터가 끌려가 거리가 늘어난다)
      var jump = metres([S.kf.lat, S.kf.lon], [c.latitude, c.longitude]), jdt = Math.max(0.5, (t - S.kf.t) / 1000);
      if (jump > S.acc + 8 && jump / jdt > MAX_SPEED * 1.5) {
        if (++S.spikes < 3) { draw(); return; }
        S.kf = null; S.last = null;                          // 세 번 이어지면 정말 옮겨 간 것: 그 자리에서 다시 시작(거리는 더하지 않는다)
      }
    }
    if (warned) say(S.idle ? '잠시 멈춰 있습니다. 걷기 시작하면 이어서 잽니다.' : '기록 중입니다.');
    var f = kalman(c.latitude, c.longitude, S.acc, t), cur = [f.lat, f.lon];
    S.fix = cur;
    if (!S.last) {                                           // 첫 위치: 25m 안쪽으로 잡힐 때 출발점으로 삼는다
      if (S.acc > 25) { say('위치를 더 정확히 잡는 중입니다…'); draw(); return; }
      S.last = [cur[0], cur[1], t]; S.lastMove = t; S.path.push(cur); S.spikes = 0;
      say('기록 중입니다. 화면을 켜 두면 더 정확합니다.');
      paintMap(); draw(); store(); return;
    }
    var d = metres(S.last, cur), dt = Math.max(0.5, (t - S.last[2]) / 1000);
    var thr = Math.max(5, Math.min(15, S.acc * 0.75));      // 정확도에 맞춰 '움직였다'고 볼 거리 (제자리 흔들림이 거리로 쌓이지 않게)
    if (d < thr) {                                           // 제자리 흔들림은 거리에 넣지 않는다
      if (!S.idle && t - S.lastMove > IDLE_SEC * 1000) { S.idle = true; say('잠시 멈춰 있습니다. 걷기 시작하면 이어서 잽니다.'); }
      draw(); paintMap(); return;
    }
    if (d / dt > MAX_SPEED) { S.last = [cur[0], cur[1], t]; draw(); return; }   // 사람 걸음보다 빠른 구간은 거리에 넣지 않는다
    S.spikes = 0;
    S.dist += d;
    S.moving += dt <= 30 ? dt : d / 1.2;                     // 오래 끊겼다 이어지면 걸음 속도로 어림
    S.last = [cur[0], cur[1], t]; S.lastMove = t;
    if (S.idle) { S.idle = false; say('기록 중입니다.'); }
    S.path.push(cur);
    paintMap(); draw(); store();
  }
  function onErr(e) { say(e && e.code === 1 ? '위치 사용을 허락해 주세요. (브라우저 설정 > 사이트 설정 > 위치)' : '위치를 잡지 못했습니다. 잠시 기다리거나 하늘이 트인 곳으로 가 주세요.'); }

  async function keepAwake(on) {
    try {
      if (on && 'wakeLock' in navigator) { lock = await navigator.wakeLock.request('screen'); }
      else if (!on && lock) { lock.release(); lock = null; }
    } catch (e) { lock = null; }
  }
  document.addEventListener('visibilitychange', function () {   // 다시 화면으로 돌아오면 화면 꺼짐 막기를 다시 건다
    if (document.visibilityState === 'visible' && S.on && !S.pause) { keepAwake(true); draw(); }
  });

  function watch(on) {
    if (on && wid === null && navigator.geolocation) wid = navigator.geolocation.watchPosition(onPos, onErr, { enableHighAccuracy: true, maximumAge: 0, timeout: 30000 });
    if (!on && wid !== null) { navigator.geolocation.clearWatch(wid); wid = null; }
    if (on && !tid) tid = setInterval(draw, 1000);
    if (!on && tid) { clearInterval(tid); tid = null; }
  }
  function buttons() {
    var on = S.on;
    $('rwStart').classList.toggle('hidden', on);
    $('rwPause').classList.toggle('hidden', !on); $('rwStop').classList.toggle('hidden', !on);
    $('rwPause').textContent = S.pause ? '다시 걷기' : '잠시 멈춤';
    Array.prototype.forEach.call(document.querySelectorAll('.rw-mark'), function (b) { b.disabled = !on || S.pause; });
  }
  function begin() {
    if (!navigator.geolocation) return;
    $('rwDone').classList.add('hidden');
    if (!S.on) { S = fresh(); S.on = true; S.start = now(); }
    follow = true;
    watch(true); keepAwake(true); buttons();
    say('위치를 잡는 중입니다…');
    draw(); store();
  }
  $('rwStart').addEventListener('click', begin);
  $('rwPause').addEventListener('click', function () {
    if (S.pause) { S.paused += now() - S.pauseAt; S.pause = false; S.last = null; S.kf = null; say('다시 기록합니다.'); keepAwake(true); }
    else { S.pause = true; S.pauseAt = now(); say('멈춰 있습니다. [다시 걷기]를 누르면 이어서 잽니다.'); }
    buttons(); draw(); store();
  });

  /* ---------- 산책 중 표시 ---------- */
  var undoT = null;
  Array.prototype.forEach.call(document.querySelectorAll('.rw-mark'), function (b) {
    b.addEventListener('click', function () {
      var at = S.last || S.fix;
      if (!at) { say('위치가 잡힌 뒤에 표시할 수 있어요.'); return; }
      var k = b.getAttribute('data-k');
      S.events.push({ k: k, s: Math.round(elapsed()), la: Math.round(at[0] * 1e6) / 1e6, lo: Math.round(at[1] * 1e6) / 1e6 });
      if (navigator.vibrate) navigator.vibrate(30);
      paintMap(); draw(); store();
      $('rwUndoTxt').textContent = EVN[k] + '을(를) 표시했어요.';
      $('rwUndoRow').classList.remove('hidden');
      clearTimeout(undoT); undoT = setTimeout(function () { $('rwUndoRow').classList.add('hidden'); }, 6000);
    });
  });
  $('rwUndo').addEventListener('click', function () { S.events.pop(); paintMap(); draw(); store(); $('rwUndoRow').classList.add('hidden'); });
  $('rwKcalQ').addEventListener('click', function () { $('rwKcalHelp').hidden = !$('rwKcalHelp').hidden; });
  $('rwKg').addEventListener('input', draw);

  /* ---------- 저장 ---------- */
  $('rwStop').addEventListener('click', function () {
    if (S.pause) { S.paused += now() - S.pauseAt; S.pause = false; }
    var sec = Math.floor(elapsed()), dist = Math.round(S.dist * 10) / 10, mov = Math.min(sec, Math.round(S.moving));
    if (sec < 30 || dist < 20) {
      if (!confirm('30초 이상, 20m 이상 걸어야 기록으로 남습니다. 이번 산책을 버릴까요?')) return;
      S.on = false; watch(false); keepAwake(false); clearStore(); buttons(); draw(); say('기록하지 않고 끝냈습니다.'); return;
    }
    S.on = false; watch(false); keepAwake(false); buttons(); draw(); store();
    say('기록을 저장하는 중…');
    var body = { distance: dist, duration: sec, moving: mov, dog: $('rwDog').value.trim().slice(0, 12), weight: kg(), path: pathForSave(), events: S.events };
    fetch(API + '?action=real_save', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF }, body: JSON.stringify(body) })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r || !r.ok) { say(((r && r.msg) || '저장하지 못했습니다.') + ' [끝내고 저장]을 다시 눌러 주세요.'); S.on = true; S.pause = true; S.pauseAt = now(); buttons(); return; }
        clearStore();
        saved = { path: body.path, events: body.events, dist: r.distance, sec: sec, kcal: r.kcal, dog: body.dog, date: new Date() };
        say('');
        $('rwDoneT').textContent = '기록했습니다. ' + (r.distance / 1000).toFixed(2) + 'km, ' + Math.floor(sec / 60) + '분' + (r.kcal ? ', ' + r.kcal + 'kcal' : '') + '.';
        $('rwDone').classList.remove('hidden');
        $('rwStart').textContent = '새로 시작';
      })
      .catch(function () { say('저장하지 못했습니다. 연결을 확인한 뒤 [끝내고 저장]을 다시 눌러 주세요.'); S.on = true; S.pause = true; S.pauseAt = now(); buttons(); });
  });
  $('rwNew').addEventListener('click', function () { location.reload(); });
  $('rwShotNow').addEventListener('click', function () { if (saved) openShot(saved); });

  /* ---------- 지난 기록 ---------- */
  var pathCache = {};
  function loadPath(id) {
    if (pathCache[id]) return Promise.resolve(pathCache[id]);
    return fetch(API + '?action=real_path&id=' + encodeURIComponent(id)).then(function (r) { return r.json(); })
      .then(function (r) { if (!r || !r.ok || !r.path || r.path.length < 2) throw 0; pathCache[id] = r; return r; });
  }
  function itemData(el, r) {
    return { path: r.path, events: r.events || [], dist: +el.dataset.dist, sec: +el.dataset.sec, kcal: +el.dataset.kcal, dog: el.dataset.dog, date: new Date(el.dataset.date.replace(' ', 'T')) };
  }
  Array.prototype.forEach.call(document.querySelectorAll('.rw-item'), function (el) {
    var id = el.dataset.id, see = el.querySelector('.rw-see'), shot = el.querySelector('.rw-shot');
    if (see) see.addEventListener('click', function () {
      var box = $('rwPast' + id), open = box.classList.contains('hidden');
      box.classList.toggle('hidden', !open); see.textContent = open ? '접기' : '지도';
      if (!open || box.dataset.done) return;
      if (!hasMap) { box.textContent = '지도를 불러오지 못했습니다.'; return; }
      box.dataset.done = '1';
      loadPath(id).then(function (r) {
        var m = makeMap(box, r.path[0]);
        var pl = L.polyline(r.path, { color: '#ff9f1c', weight: 6, opacity: .95, lineJoin: 'round' }).addTo(m);
        L.marker(r.path[0], { icon: startIcon() }).addTo(m).bindTooltip('출발');
        L.marker(r.path[r.path.length - 1], { icon: dogIcon() }).addTo(m).bindTooltip('도착');
        (r.events || []).forEach(function (e) { if (e.la !== null) L.marker([e.la, e.lo], { icon: evIcon(e.k) }).addTo(m).bindTooltip(EVN[e.k] + ' · ' + Math.floor(e.s / 60) + '분'); });
        var fit = function () { m.invalidateSize(); m.fitBounds(pl.getBounds(), { padding: [28, 28] }); };
        fit(); setTimeout(fit, 220);
      }).catch(function () { box.textContent = '걸은 길을 불러오지 못했습니다.'; });
    });
    if (shot) shot.addEventListener('click', function () {
      loadPath(id).then(function (r) { openShot(itemData(el, r)); }).catch(function () { alert('걸은 길을 불러오지 못했습니다.'); });
    });
  });

  /* ---------- 산책 인증샷 (1080 x 1350) ---------- */
  var shotData = null, dogPhoto = null, shotUrl = null;
  try { var ph = localStorage.getItem(PHOTO_KEY); if (ph) { dogPhoto = new Image(); dogPhoto.src = ph; } } catch (e) {}
  function img(src, cors) { return new Promise(function (ok) { var i = new Image(); if (cors) i.crossOrigin = 'anonymous'; i.onload = function () { ok(i); }; i.onerror = function () { ok(null); }; i.src = src; }); }
  function merc(lat, lon, z) {
    var n = 256 * Math.pow(2, z), s = Math.sin(lat * Math.PI / 180);
    return [(lon + 180) / 360 * n, (0.5 - Math.log((1 + s) / (1 - s)) / (4 * Math.PI)) * n];
  }
  function withWa(n) { var ch = n.charCodeAt(n.length - 1); return n + (ch >= 0xac00 && ch <= 0xd7a3 && (ch - 0xac00) % 28 ? '과' : '와'); }
  function rr(c, x, y, w, h, r) { c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
  function drawTiles(c, W, H, z, ox, oy) {      // 지도 조각을 받아 그린다. 하나라도 막히면 무늬 배경으로
    var x0 = Math.floor(ox / 256), y0 = Math.floor(oy / 256), x1 = Math.floor((ox + W) / 256), y1 = Math.floor((oy + H) / 256), n = Math.pow(2, z), jobs = [];
    for (var x = x0; x <= x1; x++) for (var y = y0; y <= y1; y++) {
      (function (x, y) {
        var tx = ((x % n) + n) % n;
        jobs.push(img(TILE.replace('{z}', z).replace('{x}', tx).replace('{y}', y), true).then(function (im) { return { im: im, x: x * 256 - ox, y: y * 256 - oy }; }));
      })(x, y);
    }
    return Promise.all(jobs).then(function (ts) {
      var off = document.createElement('canvas'); off.width = W; off.height = H; var o = off.getContext('2d');
      o.fillStyle = '#eef0e6'; o.fillRect(0, 0, W, H);
      var okAll = ts.every(function (t) { return t.im; });
      if (okAll) {
        ts.forEach(function (t) { o.drawImage(t.im, t.x, t.y, 256, 256); });
        try { o.getImageData(0, 0, 1, 1); } catch (e) { okAll = false; }
      }
      if (!okAll) {
        o.fillStyle = '#eef0e6'; o.fillRect(0, 0, W, H); o.strokeStyle = 'rgba(120,130,100,.18)'; o.lineWidth = 2;
        for (var gx = -(ox % 64); gx < W; gx += 64) { o.beginPath(); o.moveTo(gx, 0); o.lineTo(gx, H); o.stroke(); }
        for (var gy = -(oy % 64); gy < H; gy += 64) { o.beginPath(); o.moveTo(0, gy); o.lineTo(W, gy); o.stroke(); }
      }
      c.drawImage(off, 0, 0);
      c.fillStyle = 'rgba(255,255,255,.18)'; c.fillRect(0, 0, W, H);           // 지도를 한 톤 밝게 해 길이 잘 보이게
      return okAll;
    });
  }
  function renderShot(d) {
    var W = 1080, H = 1350, MH = 900, cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    var c = cv.getContext('2d'), font = getComputedStyle(document.body).fontFamily || 'sans-serif';
    c.fillStyle = '#ffd36b'; c.fillRect(0, 0, W, H);
    var la = d.path.map(function (p) { return p[0]; }), lo = d.path.map(function (p) { return p[1]; });
    var minLa = Math.min.apply(null, la), maxLa = Math.max.apply(null, la), minLo = Math.min.apply(null, lo), maxLo = Math.max.apply(null, lo);
    var z = 18, pad = 150;
    for (; z > 3; z--) {                                       // 길 전체가 여백을 두고 들어가는 가장 큰 확대
      var a = merc(maxLa, minLo, z), b = merc(minLa, maxLo, z);
      if (b[0] - a[0] <= W - pad * 2 && b[1] - a[1] <= MH - pad * 2) break;
    }
    var A = merc(maxLa, minLo, z), B = merc(minLa, maxLo, z), cx = (A[0] + B[0]) / 2, cy = (A[1] + B[1]) / 2;
    var ox = Math.round(cx - W / 2), oy = Math.round(cy - MH / 2 + 30);
    var P = function (p) { var m = merc(p[0], p[1], z); return [m[0] - ox, m[1] - oy]; };
    c.save(); rr(c, 36, 36, W - 72, MH, 44); c.clip();
    c.translate(36, 36);
    return drawTiles(c, W - 72, MH, z, ox + 36, oy + 36).then(function () {
      c.translate(-36, -36);
      var pts = d.path.map(P);
      c.lineJoin = 'round'; c.lineCap = 'round';
      c.strokeStyle = 'rgba(255,255,255,.95)'; c.lineWidth = 22; c.beginPath(); pts.forEach(function (p, i) { if (i) c.lineTo(p[0], p[1]); else c.moveTo(p[0], p[1]); }); c.stroke();
      c.strokeStyle = '#ff9f1c'; c.lineWidth = 12; c.stroke();
      var s = pts[0]; c.fillStyle = '#fff'; c.beginPath(); c.arc(s[0], s[1], 16, 0, 7); c.fill(); c.fillStyle = '#3fae5a'; c.beginPath(); c.arc(s[0], s[1], 10, 0, 7); c.fill();
      (d.events || []).forEach(function (e) {
        if (e.la === null || e.la === undefined) return;
        var q = P([e.la, e.lo]); c.fillStyle = '#fff'; c.beginPath(); c.arc(q[0], q[1], 24, 0, 7); c.fill();
        c.fillStyle = EVC[e.k]; c.beginPath(); c.arc(q[0], q[1], 18, 0, 7); c.fill();
        c.fillStyle = '#fff'; c.font = '800 19px ' + font; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(EVN[e.k].charAt(0), q[0], q[1] + 1);
      });
      return img(DOG_IMG).then(function (di) {
        var e = pts[pts.length - 1];
        c.fillStyle = '#ff9f1c'; c.beginPath(); c.arc(e[0], e[1], 50, 0, 7); c.fill();
        c.fillStyle = '#fff'; c.beginPath(); c.arc(e[0], e[1], 42, 0, 7); c.fill();
        if (di) { c.save(); c.beginPath(); c.arc(e[0], e[1], 40, 0, 7); c.clip(); c.drawImage(di, e[0] - 40, e[1] - 40, 80, 80); c.restore(); }
        c.restore();
        if (dogPhoto && dogPhoto.complete && dogPhoto.naturalWidth) {      // 오른쪽 위 강아지 사진
          var r = 120, px = W - 36 - r - 34, py = 36 + r + 34, iw = dogPhoto.naturalWidth, ih = dogPhoto.naturalHeight, sc = Math.max(r * 2 / iw, r * 2 / ih);
          c.save(); c.shadowColor = 'rgba(0,0,0,.25)'; c.shadowBlur = 18; c.fillStyle = '#fff'; c.beginPath(); c.arc(px, py, r + 10, 0, 7); c.fill(); c.restore();
          c.save(); c.beginPath(); c.arc(px, py, r, 0, 7); c.clip(); c.drawImage(dogPhoto, px - iw * sc / 2, py - ih * sc / 2, iw * sc, ih * sc); c.restore();
        }
        // 아래 기록 카드
        var y0 = MH + 36 - 60, cw = W - 72;
        c.save(); c.shadowColor = 'rgba(80,50,0,.18)'; c.shadowBlur = 30; c.fillStyle = '#fff'; rr(c, 36, y0, cw, H - y0 - 36, 44); c.fill(); c.restore();
        c.textAlign = 'left'; c.textBaseline = 'alphabetic'; c.fillStyle = '#141413';
        var dd = d.date instanceof Date && !isNaN(d.date) ? d.date : new Date(), wk = '일월화수목금토'.charAt(dd.getDay());
        c.font = '800 46px ' + font; c.fillText(withWa(d.dog || '우리 강아지') + ' 산책', 86, y0 + 84);
        c.font = '600 28px ' + font; c.fillStyle = '#8a7a66';
        c.fillText(dd.getFullYear() + '.' + (dd.getMonth() + 1) + '.' + dd.getDate() + ' (' + wk + ') ' + ('0' + dd.getHours()).slice(-2) + ':' + ('0' + dd.getMinutes()).slice(-2), 86, y0 + 128);
        var cols = [['산책 시간', String(Math.max(1, Math.round(d.sec / 60))), 'min'], ['거리', (d.dist / 1000).toFixed(2), 'km'], ['강아지 칼로리', d.kcal ? String(d.kcal) : '-', 'kcal']];
        var colW = cw / 3, top = y0 + 176;
        cols.forEach(function (col, i) {
          var x = 36 + colW * i + colW / 2; c.textAlign = 'center';
          c.fillStyle = '#4a4036'; c.font = '700 27px ' + font; c.fillText(col[0], x, top);
          c.fillStyle = '#141413'; c.font = '900 76px ' + font; c.fillText(col[1], x, top + 88);
          c.fillStyle = '#4a4036'; c.font = '600 28px ' + font; c.fillText(col[2], x, top + 130);
          if (i) { c.strokeStyle = '#ece6dc'; c.lineWidth = 2; c.beginPath(); c.moveTo(36 + colW * i, top - 26); c.lineTo(36 + colW * i, top + 136); c.stroke(); }
        });
        var cnt = {}; (d.events || []).forEach(function (e) { cnt[e.k] = (cnt[e.k] || 0) + 1; });
        var chips = ['pee', 'poop', 'water', 'rest'].filter(function (k) { return cnt[k]; });
        var fy = H - 36 - 62;
        if (chips.length) {
          c.font = '700 26px ' + font; var x2 = 86;
          chips.forEach(function (k) {
            var t = EVN[k] + ' ' + cnt[k], tw = c.measureText(t).width + 64;
            c.fillStyle = '#f6f1e8'; rr(c, x2, fy - 40, tw, 54, 27); c.fill();
            c.fillStyle = EVC[k]; c.beginPath(); c.arc(x2 + 26, fy - 13, 11, 0, 7); c.fill();
            c.fillStyle = '#3e2817'; c.textAlign = 'left'; c.fillText(t, x2 + 46, fy - 3); x2 += tw + 12;
          });
        }
        return img(LOGO).then(function (lg) {
          c.textAlign = 'right'; c.fillStyle = '#b0a08c'; c.font = '700 24px ' + font; c.fillText('dogwalk.kr', W - 86, fy - 3);
          var tw = c.measureText('dogwalk.kr').width;
          if (lg) { var lh = 44, lw = lg.naturalWidth * lh / lg.naturalHeight; c.drawImage(lg, W - 86 - tw - 16 - lw, fy - 36, lw, lh); }
          return cv;
        });
      });
    });
  }
  function openShot(d) {
    shotData = d;
    $('rwSheet').classList.remove('hidden'); document.body.style.overflow = 'hidden';
    $('rwShotImg').removeAttribute('src'); $('rwShotWait').hidden = false;
    $('rwPhotoX').classList.toggle('hidden', !dogPhoto);
    renderShot(d).then(function (cv) {
      cv.toBlob(function (b) {
        if (shotUrl) URL.revokeObjectURL(shotUrl);
        shotUrl = URL.createObjectURL(b);
        $('rwShotImg').src = shotUrl; $('rwShotWait').hidden = true;
        var dd = d.date instanceof Date && !isNaN(d.date) ? d.date : new Date();
        var name = 'dogwalk_' + dd.getFullYear() + ('0' + (dd.getMonth() + 1)).slice(-2) + ('0' + dd.getDate()).slice(-2) + '.png';
        $('rwSave').href = shotUrl; $('rwSave').download = name;
        var file = new File([b], name, { type: 'image/png' });
        var sh = $('rwShare');
        if (navigator.canShare && navigator.canShare({ files: [file] })) {
          sh.classList.remove('hidden');
          sh.onclick = function () { navigator.share({ files: [file], title: '도그워크 산책 인증샷', text: '오늘도 같이 걸었어요. www.dogwalk.kr' }).catch(function () {}); };
        } else sh.classList.add('hidden');
      }, 'image/png');
    }).catch(function () { $('rwShotWait').textContent = '인증샷을 만들지 못했습니다.'; });
  }
  function closeShot() { $('rwSheet').classList.add('hidden'); document.body.style.overflow = ''; }
  $('rwSheetX').addEventListener('click', closeShot);
  $('rwSheet').addEventListener('click', function (e) { if (e.target === $('rwSheet')) closeShot(); });
  $('rwPhoto').addEventListener('change', function () {
    var f = this.files && this.files[0]; if (!f) return;
    var rd = new FileReader();
    rd.onload = function () {
      var i = new Image();
      i.onload = function () {                                  // 작게 줄여 이 기기에 남겨 두고 다음 인증샷에도 쓴다
        var s = Math.min(1, 480 / Math.max(i.naturalWidth, i.naturalHeight)), cv = document.createElement('canvas');
        cv.width = Math.round(i.naturalWidth * s); cv.height = Math.round(i.naturalHeight * s); cv.getContext('2d').drawImage(i, 0, 0, cv.width, cv.height);
        var url = cv.toDataURL('image/jpeg', .86);
        try { localStorage.setItem(PHOTO_KEY, url); } catch (e) {}
        dogPhoto = new Image(); dogPhoto.onload = function () { if (shotData) openShot(shotData); }; dogPhoto.src = url;
      };
      i.src = rd.result;
    };
    rd.readAsDataURL(f); this.value = '';
  });
  $('rwPhotoX').addEventListener('click', function () { dogPhoto = null; try { localStorage.removeItem(PHOTO_KEY); } catch (e) {} if (shotData) openShot(shotData); });

  /* ---------- 시작할 때 ---------- */
  var touch = ('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0;
  var mobile = touch && Math.min(screen.width, screen.height) <= 820;
  if (!mobile) { $('rwDesktop').hidden = false; }
  if (!navigator.geolocation) {
    $('rwNoGeo').hidden = false; $('rwNoGeoMsg').textContent = '이 브라우저에서는 위치를 쓸 수 없습니다.'; $('rwStart').disabled = true;
  } else if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
    $('rwNoGeo').hidden = false; $('rwNoGeoMsg').textContent = '위치는 보안 연결(https)에서만 쓸 수 있습니다. 주소가 https 로 시작하는지 확인해 주세요.';
  }
  try {                                                         // 기록 중에 화면을 닫았다 다시 열면 이어서 (3시간 안)
    var old = JSON.parse(localStorage.getItem(KEY) || 'null');
    if (old && old.v === 2 && old.on && now() - (old.lastMove || old.start) < 3 * 3600 * 1000) {
      S = old; S.last = null; S.kf = null; S.spikes = 0;
      if (!S.pause) { S.pause = true; S.pauseAt = S.saveAt || now(); }      // 닫혀 있던 동안은 걸은 것으로 치지 않는다
      buttons(); paintMap(); draw();
      $('rwPause').textContent = '이어서 걷기';
      say('기록하던 산책이 있습니다. [이어서 걷기]를 누르면 이어서 잽니다.');
      watch(true);
    } else if (old) { clearStore(); }
  } catch (e) {}
  draw();
})();
</script>
<?php page_foot(); ?>
