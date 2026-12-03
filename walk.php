<?php
/**
 * 도그워크(DogWalk) - 실제 산책 재기 (휴대폰 전용)
 *   휴대폰의 위치(GPS)로 실제로 걸은 시간과 거리를 재서 기록으로 남긴다.
 *   위치는 브라우저 안에서만 쓰고 서버에는 걸은 시간과 거리만 보낸다.
 */
require __DIR__ . '/inc/page.php';

$u = require_login();                 // 실제 산책은 로그인한 회원만 (기록이 내 산책 기록으로 남는다)
$arg = array($u['id']);
$sum = row('SELECT COUNT(*) c, COALESCE(SUM(distance),0) d, COALESCE(SUM(duration),0) t FROM dw_real_walks WHERE user_id = ?', $arg);
$list = rows('SELECT * FROM dw_real_walks WHERE user_id = ? ORDER BY id DESC LIMIT 20', $arg);
$dogName = !empty($u['dog_name']) ? $u['dog_name'] : '';

function rw_dist($m) { return $m >= 1000 ? number_format($m / 1000, 2) . ' km' : nf(round($m)) . ' m'; }
function rw_time($s)
{
    $s = (int)$s;
    return $s >= 3600 ? sprintf('%d시간 %d분', intdiv($s, 3600), intdiv($s % 3600, 60)) : sprintf('%d분 %02d초', intdiv($s, 60), $s % 60);
}

page_head('실제 산책 재기', 'walk');
?>
<link rel="stylesheet" href="<?php echo h(asset('assets/vendor/leaflet/leaflet.css')); ?>">
<script src="<?php echo h(asset('assets/vendor/leaflet/leaflet.js')); ?>"></script>
<h1>실제 산책 재기</h1>
<p class="lead">휴대폰을 들고 강아지와 밖을 걸으면 걸은 시간과 거리를 재 드립니다. 걸은 길은 지도로 볼 수 있게 <b>내 기록에만</b> 저장되며, 다른 회원에게는 보이지 않습니다.</p>

<div class="card rw-note" id="rwDesktop" hidden>
  <p><b>이 기능은 휴대폰에서 씁니다.</b> 지금 화면은 컴퓨터로 보입니다. 휴대폰 브라우저로 이 주소를 열어 주세요.</p>
</div>
<div class="card rw-note warn" id="rwNoGeo" hidden>
  <p id="rwNoGeoMsg">이 브라우저에서는 위치를 쓸 수 없습니다.</p>
</div>

<div class="card rw-card" id="rwCard">
  <div class="rw-big"><span id="rwDist">0</span><em id="rwDistU">m</em></div>
  <div class="rw-row">
    <div><span>시간</span><b id="rwTime">0분 00초</b></div>
    <div><span>속도</span><b id="rwPace">-</b></div>
    <div><span>위치 정확도</span><b id="rwAcc">-</b></div>
  </div>
  <div class="rw-map" id="rwMap"></div>
  <label class="rw-name">강아지 이름<input type="text" id="rwDog" maxlength="12" value="<?php echo h($dogName); ?>" placeholder="이름을 적어 주세요"></label>
  <div class="rw-btns">
    <button type="button" class="btn btn-primary lg" id="rwStart">산책 시작</button>
    <button type="button" class="btn lg hidden" id="rwPause">잠시 멈춤</button>
    <button type="button" class="btn lg hidden" id="rwStop">끝내고 저장</button>
  </div>
  <p class="rw-state" id="rwState">시작을 누르면 위치 사용을 묻습니다. 허락해 주세요.</p>
</div>

<div class="rw-sum">
  <div><span>지금까지</span><b><?php echo (int)$sum['c']; ?>번</b></div>
  <div><span>걸은 거리</span><b><?php echo h(rw_dist((float)$sum['d'])); ?></b></div>
  <div><span>걸은 시간</span><b><?php echo h(rw_time((int)$sum['t'])); ?></b></div>
</div>

<h2>지난 기록</h2>
<?php if (!$list): ?>
  <div class="card empty"><p>아직 기록이 없습니다. 휴대폰을 들고 한 바퀴 돌아 보세요.</p></div>
<?php else: ?>
  <table class="tbl">
    <thead><tr><th>날짜</th><th>강아지</th><th>거리</th><th>시간</th><th>걸은 길</th></tr></thead>
    <tbody>
      <?php foreach ($list as $w): ?>
        <tr>
          <td><?php echo h(substr($w['created_at'], 0, 16)); ?></td>
          <td><?php echo h($w['dog_name'] !== '' ? $w['dog_name'] : '강아지'); ?></td>
          <td><?php echo h(rw_dist((float)$w['distance'])); ?></td>
          <td><?php echo h(rw_time((int)$w['duration'])); ?></td>
          <td><?php if (!empty($w['path'])): ?><button type="button" class="btn sm rw-see" data-id="<?php echo (int)$w['id']; ?>">지도</button><?php endif; ?></td>
        </tr>
        <?php if (!empty($w['path'])): ?><tr class="rw-maprow hidden" id="rwRow<?php echo (int)$w['id']; ?>"><td colspan="5"><div class="rw-map past" id="rwPast<?php echo (int)$w['id']; ?>"></div></td></tr><?php endif; ?>
      <?php endforeach; ?>
    </tbody>
  </table>
<?php endif; ?>

<script>
(function () {
  var $ = function (id) { return document.getElementById(id); };
  var API = <?php echo json_encode(url('api.php'), JSON_UNESCAPED_SLASHES); ?>, CSRF = <?php echo json_encode(csrf_token()); ?>;
  var KEY = 'dogwalk_real';
  var S = { on: false, pause: false, dist: 0, sec: 0, last: null, acc: 0, t0: 0, path: [] };
  var wid = null, tid = null, lock = null;
  var map = null, line = null, dot = null, hasMap = (typeof L !== 'undefined');

  function makeMap(el, center) {                     // 지도 한 장 (배경은 OpenStreetMap)
    var m = L.map(el, { zoomControl: true, attributionControl: true }).setView(center || [37.5665, 126.9780], 17);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '© OpenStreetMap' }).addTo(m);
    return m;
  }
  function liveMap(lat, lon) {
    if (!hasMap) { return; }
    if (!map) {
      map = makeMap($('rwMap'), [lat, lon]);
      line = L.polyline([], { color: '#ef8f1e', weight: 6, opacity: .9 }).addTo(map);
      dot = L.circleMarker([lat, lon], { radius: 7, color: '#fff', weight: 3, fillColor: '#2f93b8', fillOpacity: 1 }).addTo(map);
      setTimeout(function () { map.invalidateSize(); }, 200);
    }
    dot.setLatLng([lat, lon]);
    line.setLatLngs(S.path);
    map.setView([lat, lon], map.getZoom() < 15 ? 17 : map.getZoom());
  }

  // 휴대폰인지 (손가락으로 쓰는 좁은 화면)
  var touch = ('ontouchstart' in window) || (navigator.maxTouchPoints || 0) > 0;
  var mobile = touch && Math.min(screen.width, screen.height) <= 820;
  if (!mobile) { $('rwDesktop').hidden = false; }
  if (!navigator.geolocation) {
    $('rwNoGeo').hidden = false;
    $('rwNoGeoMsg').textContent = '이 브라우저에서는 위치를 쓸 수 없습니다.';
    $('rwStart').disabled = true;
  } else if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
    $('rwNoGeo').hidden = false;
    $('rwNoGeoMsg').textContent = '위치는 보안 연결(https)에서만 쓸 수 있습니다. 주소가 https 로 시작하는지 확인해 주세요.';
  }

  function fmtDist(m) { return m >= 1000 ? (m / 1000).toFixed(2) : Math.round(m); }
  function fmtUnit(m) { return m >= 1000 ? 'km' : 'm'; }
  function fmtTime(s) {
    s = Math.floor(s);
    return s >= 3600 ? Math.floor(s / 3600) + '시간 ' + Math.floor((s % 3600) / 60) + '분' : Math.floor(s / 60) + '분 ' + ('0' + (s % 60)).slice(-2) + '초';
  }
  function draw() {
    $('rwDist').textContent = fmtDist(S.dist); $('rwDistU').textContent = fmtUnit(S.dist);
    $('rwTime').textContent = fmtTime(S.sec);
    $('rwPace').textContent = S.dist > 30 && S.sec > 20 ? (S.dist / S.sec * 3.6).toFixed(1) + ' km/h' : '-';
    $('rwAcc').textContent = S.acc ? '±' + Math.round(S.acc) + ' m' : '-';
  }
  function store() { try { localStorage.setItem(KEY, JSON.stringify({ d: S.dist, s: S.sec, at: Date.now(), on: S.on })); } catch (e) {} }
  function clearStore() { try { localStorage.removeItem(KEY); } catch (e) {} }

  // 두 지점 사이 거리 (하버사인, m)
  function metres(a, b) {
    var R = 6371000, p = Math.PI / 180;
    var dLat = (b.lat - a.lat) * p, dLon = (b.lon - a.lon) * p;
    var la = a.lat * p, lb = b.lat * p;
    var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(la) * Math.cos(lb) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(h)));
  }
  function onPos(p) {
    var c = p.coords, now = p.timestamp || Date.now();
    S.acc = c.accuracy || 0;
    if (S.pause || !S.on) { S.last = null; draw(); return; }
    if (S.acc > 35) { $('rwState').textContent = '위치가 흔들립니다. 하늘이 트인 곳에서 잘 잡힙니다.'; draw(); return; }
    var cur = { lat: c.latitude, lon: c.longitude, t: now };
    if (S.last) {
      var d = metres(S.last, cur), dt = Math.max(0.5, (now - S.last.t) / 1000);
      if (d >= 3 && d / dt <= 5.5) {                                   // 3m 이상 움직였고 사람 걸음·달리기 범위일 때만 더한다
        S.dist += d; S.last = cur;
        if (S.path.length < 1500) { S.path.push([cur.lat, cur.lon]); }
      } else if (d >= 3) { S.last = cur; }
    } else { S.last = cur; S.path.push([cur.lat, cur.lon]); }
    $('rwState').textContent = '기록 중입니다. 화면을 꺼도 잠시는 이어지지만, 켜 두면 더 정확합니다.';
    liveMap(cur.lat, cur.lon);
    draw(); store();
  }
  function onErr(e) {
    var m = e && e.code === 1 ? '위치 사용을 허락해 주세요. (브라우저 설정 > 위치)' : '위치를 잡지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
    $('rwState').textContent = m;
  }
  function tick() { if (S.on && !S.pause) { S.sec++; draw(); if (S.sec % 5 === 0) { store(); } } }

  async function keepAwake(on) {
    try {
      if (on && 'wakeLock' in navigator) { lock = await navigator.wakeLock.request('screen'); }
      else if (lock) { lock.release(); lock = null; }
    } catch (e) { lock = null; }
  }
  function begin(resume) {
    if (!navigator.geolocation) { return; }
    S.on = true; S.pause = false; S.last = null;
    if (!resume) { S.dist = 0; S.sec = 0; S.path = []; if (line) { line.setLatLngs([]); } }
    wid = navigator.geolocation.watchPosition(onPos, onErr, { enableHighAccuracy: true, maximumAge: 2000, timeout: 20000 });
    tid = setInterval(tick, 1000);
    keepAwake(true);
    $('rwStart').classList.add('hidden'); $('rwPause').classList.remove('hidden'); $('rwStop').classList.remove('hidden');
    $('rwState').textContent = '위치를 잡는 중입니다…';
    draw(); store();
  }
  function finish() {
    S.on = false;
    if (wid !== null) { navigator.geolocation.clearWatch(wid); wid = null; }
    if (tid) { clearInterval(tid); tid = null; }
    keepAwake(false);
    $('rwStart').classList.remove('hidden'); $('rwStart').textContent = '다시 시작';
    $('rwPause').classList.add('hidden'); $('rwStop').classList.add('hidden');
  }
  var resumeData = null;
  $('rwStart').addEventListener('click', function () {
    if (resumeData) { S.dist = resumeData.d; S.sec = resumeData.s; resumeData = null; begin(true); }
    else { begin(false); }
  });
  $('rwPause').addEventListener('click', function () {
    S.pause = !S.pause; S.last = null;
    $('rwPause').textContent = S.pause ? '다시 걷기' : '잠시 멈춤';
    $('rwState').textContent = S.pause ? '멈춰 있습니다. [다시 걷기]를 누르면 이어서 잽니다.' : '기록 중입니다.';
  });
  $('rwStop').addEventListener('click', function () {
    var dist = Math.round(S.dist), sec = Math.floor(S.sec);
    finish();
    if (sec < 30 || dist < 20) { $('rwState').textContent = '30초 이상, 20m 이상 걸어야 기록으로 남습니다.'; clearStore(); return; }
    $('rwState').textContent = '기록을 저장하는 중…';
    fetch(API + '?action=real_save', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF },
      body: JSON.stringify({ distance: dist, duration: sec, dog: $('rwDog').value.trim().slice(0, 12), path: S.path }) })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        clearStore();
        if (r && r.ok) { $('rwState').textContent = '기록했습니다. 잠시 뒤 아래 목록에 보입니다.'; setTimeout(function () { location.reload(); }, 900); }
        else { $('rwState').textContent = (r && r.msg) || '저장하지 못했습니다.'; }
      })
      .catch(function () { $('rwState').textContent = '저장하지 못했습니다. 연결을 확인해 주세요.'; });
  });

  // 지난 기록의 걸은 길 보기
  Array.prototype.forEach.call(document.querySelectorAll('.rw-see'), function (btn) {
    btn.addEventListener('click', function () {
      var id = btn.getAttribute('data-id'), row = $('rwRow' + id), box = $('rwPast' + id);
      if (!row) { return; }
      var open = row.classList.contains('hidden');
      row.classList.toggle('hidden', !open);
      btn.textContent = open ? '접기' : '지도';
      if (!open || box.dataset.done) { return; }
      if (!hasMap) { box.textContent = '지도를 불러오지 못했습니다.'; return; }
      box.dataset.done = '1';
      fetch(API + '?action=real_path&id=' + encodeURIComponent(id))
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (!r || !r.ok || !r.path || r.path.length < 2) { box.textContent = '걸은 길이 없습니다.'; return; }
          var m = makeMap(box, r.path[0]);
          var pl = L.polyline(r.path, { color: '#ef8f1e', weight: 6, opacity: .9 }).addTo(m);
          L.circleMarker(r.path[0], { radius: 7, color: '#fff', weight: 3, fillColor: '#4caf50', fillOpacity: 1 }).addTo(m).bindTooltip('출발');
          L.circleMarker(r.path[r.path.length - 1], { radius: 7, color: '#fff', weight: 3, fillColor: '#e2574c', fillOpacity: 1 }).addTo(m).bindTooltip('도착');
          m.fitBounds(pl.getBounds(), { padding: [24, 24] });
          setTimeout(function () { m.invalidateSize(); m.fitBounds(pl.getBounds(), { padding: [24, 24] }); }, 220);
        })
        .catch(function () { box.textContent = '걸은 길을 불러오지 못했습니다.'; });
    });
  });

  // 기록 중에 화면을 닫았다 다시 열면 이어서
  try {
    var old = JSON.parse(localStorage.getItem(KEY) || 'null');
    if (old && old.on && Date.now() - old.at < 3 * 3600 * 1000 && old.s > 10) {
      S.dist = +old.d || 0; S.sec = +old.s || 0; resumeData = { d: S.dist, s: S.sec }; draw();
      $('rwState').textContent = '기록하던 산책이 있습니다. [이어서 걷기]를 누르면 이어서 잽니다.';
      $('rwStart').textContent = '이어서 걷기';
      $('rwStop').classList.remove('hidden');
    } else if (old) { clearStore(); }
  } catch (e) {}
  draw();
})();
</script>
<?php page_foot(); ?>
