/* 도그워크(DogWalk) - 공통 스크립트: 확인 창, 번역, 앱 설치, 푸시 알림, 배경음악 */
(function () {
  'use strict';
  var A = window.DW_APP || {};
  function $(id) { return document.getElementById(id); }
  function store(k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } }

  /* ---- 확인 창: data-confirm 이 붙은 폼은 브라우저 창 대신 화면 안 레이어로 묻는다 ---- */
  var layer = $('dwLayer'), pending = null;
  if (layer) {
    document.addEventListener('submit', function (e) {
      var f = e.target, msg = f.getAttribute && f.getAttribute('data-confirm');
      if (!msg || f.__ok) return;
      e.preventDefault(); pending = f;
      $('dwLayerMsg').textContent = msg; layer.classList.remove('hidden');
    }, true);
    $('dwNo').addEventListener('click', function () { layer.classList.add('hidden'); pending = null; });
    $('dwYes').addEventListener('click', function () { layer.classList.add('hidden'); if (pending) { pending.__ok = true; pending.submit(); } });
  }

  /* ---- 번역 (구글 번역): 고른 언어를 쿠키에 적고 다시 불러온다 ---- */
  var slot = $('langSlot');
  if (slot && A.translate && A.translate.length) {
    var m = document.cookie.match(/googtrans=\/ko\/([^;]+)/), cur = m ? decodeURIComponent(m[1]) : 'ko';
    var setLang = function (code) {
      var host = location.hostname, exp = code === 'ko' ? '; expires=Thu, 01 Jan 1970 00:00:00 GMT' : '';
      var val = 'googtrans=' + (code === 'ko' ? '' : '/ko/' + code) + exp + '; path=/';
      document.cookie = val; document.cookie = val + '; domain=' + host; document.cookie = val + '; domain=.' + host.split('.').slice(-2).join('.');
      location.reload();
    };
    [{ code: 'ko', label: '한국어' }].concat(A.translate).forEach(function (l) {
      var b = document.createElement('button');
      b.type = 'button'; b.textContent = l.label; b.className = 'notranslate' + (l.code === cur ? ' on' : '');
      b.setAttribute('translate', 'no');
      b.addEventListener('click', function () { if (l.code !== cur) setLang(l.code); });
      slot.appendChild(b);
    });
    if (cur !== 'ko') {
      var holder = document.createElement('div'); holder.id = 'dwGT'; holder.style.display = 'none'; document.body.appendChild(holder);
      window.dwGTInit = function () { new google.translate.TranslateElement({ pageLanguage: 'ko', autoDisplay: false }, 'dwGT'); };
      var s = document.createElement('script'); s.src = 'https://translate.google.com/translate_a/element.js?cb=dwGTInit'; document.head.appendChild(s);
    }
  }

  /* ---- 앱 설치 (PWA): 홈 화면에 바로가기를 만들지 물어본다 ----
     브라우저가 설치 창을 띄워 줄 수 있으면(크롬·엣지·삼성 인터넷) 그 창을 열고, 아니면(아이폰, 그 밖의 브라우저, 앱 안의 브라우저) 만드는 방법을 알려 준다.
     '아니요'를 고르면 7일 동안 묻지 않고, 설치했으면 묻지 않는다. */
  var deferred = null, swReady = null;
  if (A.pwa && 'serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    swReady = navigator.serviceWorker.register(A.base + 'sw.js', { scope: A.base, updateViaCache: 'none' }).catch(function () { return null; });
    var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone;
    var bar = null, hud = $('hud'), ua = navigator.userAgent;
    var walking = function () { return !!hud && !hud.classList.contains('hidden'); };   // 메인의 시작 화면에서는 묻고, 산책 중에는 조작 버튼을 가리지 않게 띄우지 않는다
    var refused = function () { var t = parseInt(store('dw_install_no'), 10); return t > 1e12 && Date.now() - t < 7 * 86400000; };   // 예전 값 '1' 은 지난 것으로 본다
    var closeBar = function () { if (bar) { bar.remove(); bar = null; } };
    var askInstall = function () { if (!deferred) return; deferred.prompt(); deferred.userChoice.then(function () { deferred = null; closeBar(); }); };
    var howTo = function () {
      if (/KAKAOTALK|NAVER\(|Instagram|FBAN|FBAV|Line\//i.test(ua)) return '이 화면은 앱 안에서 열려 있어요. 크롬이나 사파리 같은 기본 브라우저로 연 뒤 다시 눌러 주세요.';
      if (/iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return '아래쪽(또는 위쪽)의 공유 버튼을 누른 뒤 "홈 화면에 추가"를 고르면 바로가기가 생깁니다.';
      if (/Android/i.test(ua)) return '브라우저 메뉴(⋮ 또는 ≡)에서 "홈 화면에 추가" 또는 "앱 설치"를 눌러 주세요.';
      return '주소창 오른쪽의 설치 아이콘을 누르거나, 브라우저 메뉴에서 "앱 설치" 또는 "바로가기 만들기"를 골라 주세요.';
    };
    var showBar = function (force) {                           // force: 메뉴의 [앱 설치] 를 눌렀을 때 (아니요·설치 기록과 상관없이 바로 보여 준다)
      if (force && bar) closeBar();
      if (window.self !== window.top) return;                 // 산책 화면 위에 겹쳐 연 창(iframe) 안에서는 묻지 않는다
      if (bar || standalone || walking() || (!force && (refused() || store('dw_installed') === '1'))) return;
      bar = document.createElement('div'); bar.className = 'dw-install';
      bar.style.cssText = 'width:max-content;max-width:min(calc(100vw - 24px), 560px);box-sizing:border-box;white-space:normal;border-radius:22px';   // 좁은 화면에서는 글이 두 줄로 내려간다
      bar.innerHTML = '<span>홈 화면에 도그워크 바로가기를 만들까요?</span><button type="button" style="white-space:nowrap;flex:none">만들기</button><button type="button" class="x" style="white-space:nowrap;flex:none">아니요</button>';
      var tell = function () {                                 // 설치 창을 띄울 수 없는 브라우저: 방법을 알려 주고 [확인] 하나만 둔다 (아니요로 치지 않는다)
        bar.children[0].textContent = howTo();
        bar.removeChild(bar.children[2]); bar.children[1].textContent = '확인';
        bar.children[1].onclick = closeBar;
      };
      bar.children[1].onclick = function () { if (deferred) { askInstall(); return; } tell(); };
      bar.children[2].addEventListener('click', function () { store('dw_install_no', String(Date.now())); closeBar(); });
      document.body.appendChild(bar);
      if (force && !deferred) tell();
    };
    var navBtn = $('btnInstallNav');                            // 메뉴의 [앱 설치]: 언제든 다시 물어볼 수 있다 (설치된 앱으로 열었을 때는 숨긴다)
    if (navBtn && !standalone) {
      navBtn.classList.remove('hidden');
      navBtn.addEventListener('click', function () { if (deferred) askInstall(); else showBar(true); });
    }
    if (hud && window.MutationObserver) new MutationObserver(function () { if (walking()) closeBar(); }).observe(hud, { attributes: true, attributeFilter: ['class'] });
    window.addEventListener('appinstalled', function () { store('dw_installed', '1'); closeBar(); });
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault(); deferred = e;
      store('dw_installed', '0');                               // 이 신호가 온다는 것은 아직 설치하지 않았다는 뜻
      var btn = $('btnInstall');
      if (btn) { btn.classList.remove('hidden'); btn.addEventListener('click', askInstall); }
      showBar();
    });
    setTimeout(showBar, 3500);                                  // 설치 신호를 주지 않는 브라우저에서도 물어본다
  }

  /* ---- 푸시 알림 ---- */
  /* 메뉴의 [알림 켜기](.js-push)와 내 정보의 버튼(#btnPush)이 같은 상태를 함께 보여 준다.
     처음 온 기기도 누르면 켤 수 있다(서버가 그때 기기 계정을 만든다). 아이폰은 홈 화면에 추가한 앱에서만 알림을 받을 수 있다 */
  var pushBtns = Array.prototype.slice.call(document.querySelectorAll('#btnPush, .js-push'));
  function keyBytes(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4), raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function pushApi(action, sub) {
    return fetch(A.base + 'push_api.php?action=' + action, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': A.csrf }, body: JSON.stringify({ endpoint: sub.endpoint }) }).then(function (r) { return r.json(); });
  }
  if (pushBtns.length && A.push && swReady && 'PushManager' in window && 'Notification' in window) {
    swReady.then(function (reg) {
      if (!reg) return;
      var on = false, busy = false;
      var say = function (t) { pushBtns.forEach(function (b) { b.textContent = t; }); };
      var paint = function (v) { on = v; say(v ? '알림 끄기' : '알림 켜기'); pushBtns.forEach(function (b) { b.dataset.on = v ? '1' : ''; b.setAttribute('aria-pressed', v ? 'true' : 'false'); }); };
      pushBtns.forEach(function (b) { b.classList.remove('hidden'); });
      reg.pushManager.getSubscription().then(function (sub) { paint(!!sub); if (sub) pushApi('subscribe', sub); });
      var toggle = function () {
        if (busy) return; busy = true;
        if (on) {
          reg.pushManager.getSubscription().then(function (sub) { if (!sub) { paint(false); busy = false; return; } pushApi('unsubscribe', sub); return sub.unsubscribe().then(function () { paint(false); busy = false; }); });
          return;
        }
        Notification.requestPermission().then(function (p) {
          if (p !== 'granted') { say('알림이 막혀 있어요'); busy = false; setTimeout(function () { paint(false); }, 3000); alert('브라우저에서 이 사이트의 알림이 막혀 있어요. 주소창 왼쪽의 자물쇠(사이트 설정)에서 알림을 "허용"으로 바꾼 뒤 다시 눌러 주세요.'); return; }
          reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(A.push) })
            .then(function (sub) { return pushApi('subscribe', sub); })
            .then(function (r) { if (!r || !r.ok) throw 0; paint(true); busy = false; })
            .catch(function () { say('알림을 켜지 못했어요'); busy = false; setTimeout(function () { paint(false); }, 3000); });
        });
      };
      pushBtns.forEach(function (b) { b.addEventListener('click', toggle); });
    });
  }

  /* ---- 배경음악 ---- */
  var mBtn = $('btnMusic');
  if (mBtn && A.music && A.music.length) {
    var audio = new Audio(), idx = 0, on = false;
    audio.volume = Math.max(0, Math.min(1, (A.volume || 40) / 100));
    var play = function () { audio.src = A.music[idx % A.music.length].src; audio.play().catch(function () { setOn(false); }); };
    var setOn = function (v) {
      on = v; store('dw_music', v ? '1' : '0');
      mBtn.textContent = v ? '음악 끄기' : '음악 켜기'; mBtn.setAttribute('aria-pressed', v ? 'true' : 'false');
      mBtn.title = v ? A.music[idx % A.music.length].title : '';
      if (v) play(); else audio.pause();
    };
    audio.addEventListener('ended', function () { idx++; if (on) play(); });
    mBtn.classList.remove('hidden');
    mBtn.addEventListener('click', function () { setOn(!on); });
    if (store('dw_music') === '1') {     // 지난번에 켜 두었으면 첫 클릭 때 이어서 재생 (브라우저는 클릭 없이 소리를 못 낸다)
      var once = function (e) { document.removeEventListener('pointerdown', once, true); if (!on && e.target !== mBtn) setOn(true); };
      document.addEventListener('pointerdown', once, true);
    }
  }
})();
