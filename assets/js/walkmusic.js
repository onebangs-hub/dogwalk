/**
 * 도그워크 - 산책하면서 듣기 (index.php 산책 화면)
 *   음악방의 [산책하면서 듣기] 를 체크해 두면(dw_walkmusic_on, 다음에도 그대로) 음악방에서 고른 곡(그 칸의 목록)을
 *   산책 화면 구석의 작은 TV 에서 이어 튼다. 음악방을 닫으면 이어 나오고, 다음 산책을 시작할 때도 마지막 곡부터 나온다.
 *   - 음악방을 산책 화면 위에 겹쳐 열었으면: 음악방이 postMessage 로 알려 준다
 *   - 음악방 페이지(mroom.php)에서 왔으면: localStorage(dw_walkmusic) 에 남긴 것을 index.php?open=music 에서 이어 받는다
 *   유튜브 규칙상 플레이어는 늘 화면에 보여야 하므로(200x200 이상), 접으면(닫으면) 음악도 멈춘다.
 *   음악이 나오는 동안은 발걸음·코스 소리·새소리를 쉬고, 카페·병원·음악방·게임장에 들어가면 잠깐 멈췄다가 나오면 다시 튼다.
 */
(function () {
  var box = document.getElementById('walkMusic');
  // 작은 TV 를 끌어서 옮긴다 (제목 막대를 잡고). 화면 안에만 두고, 옮긴 자리는 기억한다
  (function () {
    var grip = document.getElementById('wmTitle'); if (!grip) return;
    var KEY = 'dw_wm_pos', st = null;
    function clampPut(x, y) {
      var pw = box.offsetParent ? box.offsetParent.clientWidth : window.innerWidth, ph = box.offsetParent ? box.offsetParent.clientHeight : window.innerHeight;
      x = Math.max(4, Math.min(pw - box.offsetWidth - 4, x)); y = Math.max(4, Math.min(ph - box.offsetHeight - 4, y));
      box.style.left = x + 'px'; box.style.top = y + 'px'; box.style.right = 'auto'; box.style.bottom = 'auto';
      return [x, y];
    }
    function restore() { try { var p = JSON.parse(localStorage.getItem(KEY) || 'null'); if (p && window.innerWidth === p[2]) clampPut(p[0], p[1]); } catch (e) { /* 처음 자리 */ } }
    grip.addEventListener('pointerdown', function (e) {
      st = { id: e.pointerId, x: e.clientX, y: e.clientY, l: box.offsetLeft, t: box.offsetTop, moved: false };
      grip.setPointerCapture(e.pointerId); e.preventDefault(); e.stopPropagation();
    });
    grip.addEventListener('pointermove', function (e) {
      if (!st || e.pointerId !== st.id) return;
      var dx = e.clientX - st.x, dy = e.clientY - st.y;
      if (!st.moved && Math.abs(dx) + Math.abs(dy) < 4) return;
      st.moved = true; box.classList.add('drag'); clampPut(st.l + dx, st.t + dy); e.stopPropagation();
    });
    function end(e) {
      if (!st) return; box.classList.remove('drag');
      if (st.moved) { try { localStorage.setItem(KEY, JSON.stringify([box.offsetLeft, box.offsetTop, window.innerWidth])); } catch (er) { /* 다음엔 처음 자리 */ } }
      st = null; if (e) e.stopPropagation();
    }
    grip.addEventListener('pointerup', end); grip.addEventListener('pointercancel', end);
    window.addEventListener('resize', function () { box.style.left = box.style.top = box.style.right = box.style.bottom = ''; restore(); });
    var wasHid = box.classList.contains('hidden');
    if (window.MutationObserver) new MutationObserver(function () { var h = box.classList.contains('hidden'); if (wasHid && !h) restore(); wasHid = h; }).observe(box, { attributes: true, attributeFilter: ['class'] });
  })();
  if (!box) return;
  var $ = function (id) { return document.getElementById(id); };
  var S = { queue: [], idx: 0, player: null, ready: false, want: null, held: false, playing: false };
  function store(v) { try { if (v === undefined) return JSON.parse(localStorage.getItem('dw_walkmusic') || 'null'); if (v === null) localStorage.removeItem('dw_walkmusic'); else localStorage.setItem('dw_walkmusic', JSON.stringify(v)); } catch (e) { return null; } return null; }
  function quiet(on) { if (window.__dogwalk && window.__dogwalk.soundQuiet) window.__dogwalk.soundQuiet('ytmusic', on); }
  function title() { var s = S.queue[S.idx]; $('wmTitle').textContent = s ? s.title : ''; }
  function loadApi(cb) {
    if (window.YT && window.YT.Player) { cb(); return; }
    var prev = window.onYouTubeIframeAPIReady;
    window.onYouTubeIframeAPIReady = function () { if (prev) prev(); cb(); };
    if (!document.querySelector('script[src*="youtube.com/iframe_api"]')) {
      var s = document.createElement('script'); s.src = 'https://www.youtube.com/iframe_api'; s.async = true; document.head.appendChild(s);
    }
  }
  function make() {
    S.player = new window.YT.Player('wmPlayer', {
      width: '100%', height: '100%',
      playerVars: { playsinline: 1, rel: 0, controls: 1, origin: location.origin },
      events: {
        onReady: function () { S.ready = true; S.player.setVolume(Math.max(0, Math.min(100, parseInt(localStorageGet('mr_vol') || '40', 10)))); if (S.want !== null) { var i = S.want; S.want = null; play(i); } },
        onStateChange: function (e) {
          var Y = window.YT.PlayerState;
          if (e.data === Y.PLAYING) { S.playing = true; quiet(true); }
          else if (e.data === Y.PAUSED) { S.playing = false; if (!S.held) quiet(false); }
          else if (e.data === Y.ENDED) { S.playing = false; next(); }
        },
        onError: function () { setTimeout(next, 1200); },
      },
    });
  }
  function localStorageGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function play(i) {
    if (!S.queue.length) return;
    S.idx = (i + S.queue.length) % S.queue.length; title();
    store({ queue: S.queue, idx: S.idx });
    if (!S.ready) { S.want = S.idx; return; }
    S.player.loadVideoById(S.queue[S.idx].yt);
  }
  function next() { play(S.idx + 1); }
  function prev() { play(S.idx - 1); }
  function start(data) {
    if (!data || !data.queue || !data.queue.length) return;
    S.queue = data.queue; S.idx = data.idx | 0;
    box.classList.remove('hidden'); title();
    if (!S.player) loadApi(make);
    play(S.idx);
  }
  function on() { return localStorageGet('dw_walkmusic_on') === '1'; }
  function close(keep) {
    if (S.player && S.ready) S.player.stopVideo();
    S.playing = false; S.held = false; quiet(false);
    box.classList.add('hidden');
    if (!keep && !on()) store(null);                             // [산책하면서 듣기] 를 켜 두었으면 다음 산책을 위해 남겨 둔다
  }
  $('wmPrev').addEventListener('click', prev);
  $('wmNext').addEventListener('click', next);
  $('wmClose').addEventListener('click', function () { close(false); });
  // 음악방(겹쳐 연 것)에서 곡을 고르면 남겨 두었다가, 음악방을 닫을 때 이어 튼다
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || e.data.type !== 'dw-walkmusic-pick') return;
    S.pending = e.data.data;
  });
  var mL = document.getElementById('mroomLayer');
  if (mL && window.MutationObserver) new MutationObserver(function () {
    if (!mL.classList.contains('hidden') || !S.pending) return;
    var d = S.pending; S.pending = null;
    if (on()) setTimeout(function () { start(d); }, 60);          // 음악방이 닫히며 소리를 다시 켠 뒤에 튼다
  }).observe(mL, { attributes: true, attributeFilter: ['class'] });
  // 음악방(겹쳐 연 것)에서 [산책하면서 듣기]
  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || !e.data || e.data.type !== 'dw-walkmusic') return;
    var c = document.getElementById('mroomClose'); if (c) c.click();          // 음악방을 닫고
    start(e.data.data);                                                       // 산책 화면에서 이어 튼다
  });
  // 카페·병원·음악방·게임장에 들어가면 잠깐 멈췄다가, 나오면 다시
  window.addEventListener('dw-quiet', function (e) {
    var others = (e.detail || []).filter(function (k) { return k !== 'ytmusic'; }).length > 0;
    if (!S.player || !S.ready || box.classList.contains('hidden')) return;
    if (others && S.playing) { S.held = true; S.player.pauseVideo(); }
    else if (!others && S.held) { S.held = false; S.player.playVideo(); }
  });
  // 산책을 끝내 산책 화면이 사라지면 음악도 멈춘다 (보이지 않는 채로 틀지 않는다)
  var hud = document.getElementById('hud');
  var hudWas = hud ? hud.classList.contains('hidden') : true;
  if (hud && window.MutationObserver) new MutationObserver(function () {
    var now = hud.classList.contains('hidden'), shown = hudWas && !now; hudWas = now;
    if (now) { if (!box.classList.contains('hidden')) close(true); return; }
    if (shown && on() && box.classList.contains('hidden')) { var d = store(); if (d && d.queue && d.queue.length) start(d); }   // 산책을 시작하면 지난번 곡부터 이어서
  }).observe(hud, { attributes: true, attributeFilter: ['class'] });
  window.dwWalkMusic = { start: start, close: close, resume: function () { start(store()); }, state: S };
})();
