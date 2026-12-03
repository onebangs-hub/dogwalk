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

  /* ---- 앱 설치 (PWA): 홈 화면에 바로가기를 만들지 물어본다. '아니요'를 고르면 다시 묻지 않는다 ---- */
  var deferred = null, swReady = null;
  if (A.pwa && 'serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    swReady = navigator.serviceWorker.register(A.base + 'sw.js', { scope: A.base }).catch(function () { return null; });
    var standalone = (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || navigator.standalone;
    var bar = null, hud = $('hud');
    var walking = function () { return !!hud && !hud.classList.contains('hidden'); };   // 메인의 시작 화면에서는 묻고, 산책 중에는 조작 버튼을 가리지 않게 띄우지 않는다
    var closeBar = function () { if (bar) { bar.remove(); bar = null; } };
    var askInstall = function () { if (!deferred) return; deferred.prompt(); deferred.userChoice.then(function () { deferred = null; closeBar(); }); };
    var showBar = function (onYes) {
      if (bar || standalone || store('dw_install_no') === '1' || walking()) return;
      bar = document.createElement('div'); bar.className = 'dw-install';
      bar.style.cssText = 'max-width:calc(100vw - 24px);box-sizing:border-box;white-space:normal;border-radius:22px';   // 좁은 화면에서는 글이 두 줄로 내려간다
      bar.innerHTML = '<span>홈 화면에 도그워크 바로가기를 만들까요?</span><button type="button" style="white-space:nowrap;flex:none">만들기</button><button type="button" class="x" style="white-space:nowrap;flex:none">아니요</button>';
      bar.children[1].addEventListener('click', onYes);
      bar.children[2].addEventListener('click', function () { store('dw_install_no', '1'); closeBar(); });
      document.body.appendChild(bar);
    };
    if (hud && window.MutationObserver) new MutationObserver(function () { if (walking()) closeBar(); }).observe(hud, { attributes: true, attributeFilter: ['class'] });
    window.addEventListener('appinstalled', closeBar);
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault(); deferred = e;
      var btn = $('btnInstall');
      if (btn) { btn.classList.remove('hidden'); btn.addEventListener('click', askInstall); }
      showBar(askInstall);
    });
    // 아이폰·아이패드 사파리는 설치 창을 띄워 줄 수 없어서, 만들기를 누르면 방법을 알려 준다
    var ua = navigator.userAgent, ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (ios && !/CriOS|FxiOS|EdgiOS|KAKAOTALK|NAVER|Instagram|FBAN|FBAV|Line\//i.test(ua)) {
      showBar(function () {
        if (!bar) return;
        bar.children[0].textContent = '사파리 아래쪽의 공유 버튼을 누른 뒤 "홈 화면에 추가"를 고르면 바로가기가 생깁니다.';
        bar.removeChild(bar.children[1]); bar.children[1].textContent = '확인';
      });
    }
  }

  /* ---- 푸시 알림 ---- */
  var pushBtn = $('btnPush');
  function keyBytes(b64) {
    var pad = '='.repeat((4 - b64.length % 4) % 4), raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/')), out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
    return out;
  }
  function pushApi(action, sub) {
    return fetch(A.base + 'push_api.php?action=' + action, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': A.csrf }, body: JSON.stringify({ endpoint: sub.endpoint }) }).then(function (r) { return r.json(); });
  }
  if (pushBtn && A.push && A.login && swReady && 'PushManager' in window && 'Notification' in window) {
    swReady.then(function (reg) {
      if (!reg) return;
      pushBtn.classList.remove('hidden');
      var paint = function (on) { pushBtn.textContent = on ? '알림 끄기' : '알림 켜기'; pushBtn.dataset.on = on ? '1' : ''; };
      reg.pushManager.getSubscription().then(function (sub) { paint(!!sub); if (sub) pushApi('subscribe', sub); });
      pushBtn.addEventListener('click', function () {
        if (pushBtn.dataset.on) {
          reg.pushManager.getSubscription().then(function (sub) { if (!sub) return paint(false); pushApi('unsubscribe', sub); sub.unsubscribe().then(function () { paint(false); }); });
          return;
        }
        Notification.requestPermission().then(function (p) {
          if (p !== 'granted') { pushBtn.textContent = '브라우저에서 알림이 막혀 있어요'; return; }
          reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(A.push) })
            .then(function (sub) { return pushApi('subscribe', sub); }).then(function () { paint(true); })
            .catch(function () { pushBtn.textContent = '알림을 켜지 못했어요'; });
        });
      });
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
