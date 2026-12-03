/* 도그워크(DogWalk) 서비스워커: 앱 설치 조건 충족 + 푸시 알림 표시 (페이지는 캐시하지 않고 항상 서버에서 받는다) */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function () { /* 네트워크 그대로 */ });

self.addEventListener('push', function (e) {
  e.waitUntil(
    self.registration.pushManager.getSubscription().then(function (sub) {
      if (!sub) { return null; }
      return fetch('push_api.php?action=latest', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ endpoint: sub.endpoint }) })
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
