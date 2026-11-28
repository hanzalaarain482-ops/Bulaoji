<?php
/** Service worker: shows Firebase push notifications (messages, calls, orders) when the app is closed. */
define('BJ_NO_DB', true);
require_once __DIR__ . '/core/bootstrap.php';
header('Content-Type: application/javascript; charset=utf-8');
header('Service-Worker-Allowed: ' . (parse_url(BASE_URL, PHP_URL_PATH) ?: '/'));
header('Cache-Control: no-cache');
$cfg = ['apiKey' => config('fcm_api_key'), 'authDomain' => config('fcm_auth_domain'), 'projectId' => config('fcm_project_id'), 'messagingSenderId' => config('fcm_sender_id'), 'appId' => config('fcm_app_id')];
?>
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
<?php if (config('fcm_api_key') !== ''): ?>
importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js');
firebase.initializeApp(<?= json_encode($cfg, JSON_UNESCAPED_SLASHES) ?>);
var messaging = firebase.messaging();
messaging.onBackgroundMessage(function (payload) {
  var d = payload.data || {};
  if (payload.notification) return; // browser shows it already
  return self.registration.showNotification(d.title || 'BulaoJi', { body: d.body || '', icon: <?= json_encode(url('assets/img/icon-192.png')) ?>, tag: d.kind || 'bj', data: { link: d.link }, requireInteraction: d.kind === 'call', vibrate: d.kind === 'call' ? [500, 200, 500, 200, 500] : [150] });
});
<?php endif; ?>
self.addEventListener('notificationclick', function (e) {
  e.notification.close();
  var link = (e.notification.data && e.notification.data.link) || (e.notification.data && e.notification.data.FCM_MSG && e.notification.data.FCM_MSG.data && e.notification.data.FCM_MSG.data.link) || <?= json_encode(BASE_URL) ?>;
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
    for (var i = 0; i < list.length; i++) { if ('focus' in list[i]) { list[i].navigate(link); return list[i].focus(); } }
    return self.clients.openWindow(link);
  }));
});
