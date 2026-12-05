/* 도그워크(DogWalk) 서비스워커: 푸시 알림 표시만 한다.
   fetch 처리기는 두지 않는다 — 두면 모든 페이지 열기가 서비스워커를 거쳐야 해서, 서비스워커가 멈추면 사이트가 안 열린다 */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });

self.addEventListener('push', function (e) {
  e.waitUntil(
    self.registration.pushManager.getSubscription().then(function (sub) {
      if (!sub) { return null; }
      var ctl = typeof AbortController === 'function' ? new AbortController() : null;
      if (ctl) { setTimeout(function () { ctl.abort(); }, 8000); }          // 서버가 늦어도 8초면 기본 알림을 띄운다
      return fetch('push_api.php?action=latest', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ endpoint: sub.endpoint }), signal: ctl ? ctl.signal : undefined })
        .then(function (r) { return r.json(); });
    }).catch(function () { return null; }).then(function (n) {
      n = n || { title: 'DogWalk', body: '새 소식이 있습니다.', url: './' };
      return self.registration.showNotification(n.title, { body: n.body, icon: 'assets/img/icon-192.png', badge: 'assets/img/icon-192.png', data: { url: n.url } });
    })
  );
});
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var url = (e.notification.data && e.notification.data.url) || './';
  e.waitUntil(self.clients.matchAll({ type: 'window' }).then(function (list) {
    for (var i = 0; i < list.length; i++) { if ('focus' in list[i]) { list[i].navigate(url); return list[i].focus(); } }
    return self.clients.openWindow(url);
  }));
});
