/* BulaoJi front-end core: API calls, toasts, live notifications, incoming calls, location sharing, maps, push. */
(function () {
  'use strict';
  var CFG = window.BJ_CFG || {};
  var BJ = window.BJ = { cfg: CFG };

  // ------------------------------------------------------------ API
  BJ.url = function (p) { return CFG.base + String(p).replace(/^\//, ''); };
  BJ.api = function (path, data, method) {
    var opts = { method: method || (data ? 'POST' : 'GET'), headers: { 'X-CSRF-Token': CFG.csrf, 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (data) {
      if (data instanceof FormData) { opts.body = data; } else {
        var fd = new FormData();
        Object.keys(data).forEach(function (k) { if (data[k] !== undefined && data[k] !== null) fd.append(k, data[k]); });
        opts.body = fd;
      }
    }
    return fetch(BJ.url(path), opts).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'Server error (' + r.status + ')' }; });
    }).catch(function () { return { ok: false, error: 'Check your internet connection.' }; });
  };

  // ------------------------------------------------------------ Toasts
  BJ.toast = function (msg, type, link) {
    var box = document.getElementById('bj-toasts');
    if (!box) { return; }
    var el = document.createElement(link ? 'a' : 'div');
    if (link) { el.href = link; }
    var color = type === 'error' ? 'bg-rose-600' : (type === 'ok' ? 'bg-emerald-600' : 'bg-ink');
    el.className = 'pointer-events-auto bj-in flex items-start gap-3 rounded-2xl px-4 py-3 text-sm font-semibold text-white shadow-xl ' + color;
    el.innerHTML = '<i class="fa-solid ' + (type === 'error' ? 'fa-circle-exclamation' : 'fa-bell') + ' mt-0.5 text-brand-400"></i><span></span>';
    el.querySelector('span').textContent = msg;
    box.appendChild(el);
    setTimeout(function () { el.style.transition = 'opacity .3s'; el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 300); }, 4500);
  };
  BJ.esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  BJ.money = function (n) { return 'Rs ' + Math.round(Number(n) || 0).toLocaleString('en-PK'); };

  // ------------------------------------------------------------ Sounds + vibration
  var audioCtx = null, ringTimer = null;
  function beep(freq, dur) {
    try {
      audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)();
      var o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.frequency.value = freq; o.connect(g); g.connect(audioCtx.destination);
      g.gain.setValueAtTime(0.18, audioCtx.currentTime);
      g.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + dur);
      o.start(); o.stop(audioCtx.currentTime + dur);
    } catch (e) { /* ignore */ }
  }
  BJ.ding = function () { beep(880, 0.15); setTimeout(function () { beep(1320, 0.2); }, 160); if (navigator.vibrate) navigator.vibrate(120); };
  BJ.startRing = function () {
    BJ.stopRing();
    var ring = function () { beep(700, 0.4); setTimeout(function () { beep(900, 0.4); }, 450); if (navigator.vibrate) navigator.vibrate([400, 200, 400]); };
    ring(); ringTimer = setInterval(ring, 2200);
  };
  BJ.stopRing = function () { if (ringTimer) { clearInterval(ringTimer); ringTimer = null; } if (navigator.vibrate) navigator.vibrate(0); };
  document.addEventListener('click', function () { try { audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)(); if (audioCtx.state === 'suspended') audioCtx.resume(); } catch (e) {} }, { once: true });

  // ------------------------------------------------------------ Browser notifications
  BJ.systemNotify = function (title, body, link, tag) {
    if (!('Notification' in window) || Notification.permission !== 'granted' || !document.hidden) { return; }
    try {
      var n = new Notification(title, { body: body, icon: BJ.url('assets/img/icon-192.png'), tag: tag || 'bj' });
      n.onclick = function () { window.focus(); if (link) location.href = link; n.close(); };
    } catch (e) { /* some mobile browsers only allow notifications via service worker */ }
  };
  BJ.askNotifications = function () {
    if (!('Notification' in window)) { BJ.toast('This browser does not support notifications.', 'error'); return Promise.resolve('unsupported'); }
    return Notification.requestPermission().then(function (p) { if (p === 'granted') { BJ.toast('Notifications turned on!', 'ok'); BJ.initPush(); } return p; });
  };

  // ------------------------------------------------------------ Poller: notifications + incoming calls
  var lastId = Number(localStorage.getItem('bj_last_notif_' + CFG.role + CFG.uid) || 0);
  var ringingCall = null, firstPoll = true;
  BJ.onPoll = [];
  function poll() {
    if (!CFG.role) { return; }
    BJ.api('api/poll.php?since=' + lastId).then(function (r) {
      if (!r || !r.ok) { return; }
      var badge = document.getElementById('bj-unread');
      if (badge) { badge.textContent = r.unread > 9 ? '9+' : r.unread; badge.classList.toggle('hidden', !r.unread); }
      (r.items || []).forEach(function (n) {
        if (n.id > lastId) { lastId = n.id; }
        if (!firstPoll && n.type !== 'call') {
          BJ.toast(n.title + ': ' + n.message, 'info', n.link ? BJ.url(n.link) : null);
          BJ.ding();
          BJ.systemNotify(n.title, n.message, n.link ? BJ.url(n.link) : null, 'n' + n.id);
        }
      });
      localStorage.setItem('bj_last_notif_' + CFG.role + CFG.uid, String(lastId));
      firstPoll = false;
      handleCall(r.call);
      BJ.onPoll.forEach(function (fn) { try { fn(r); } catch (e) {} });
    });
  }
  function handleCall(call) {
    var box = document.getElementById('bj-call');
    if (!box || location.pathname.indexOf('/call.php') !== -1) { return; }
    if (call && (!ringingCall || ringingCall.id !== call.id)) {
      ringingCall = call;
      document.getElementById('bj-call-name').textContent = call.name;
      box.classList.remove('hidden'); box.classList.add('flex');
      BJ.startRing();
      BJ.systemNotify('Incoming call', call.name + ' is calling you', BJ.url('call.php?id=' + call.id), 'call');
    } else if (!call && ringingCall) {
      ringingCall = null; box.classList.add('hidden'); box.classList.remove('flex'); BJ.stopRing();
    }
  }

  // ------------------------------------------------------------ Phones: tables become cards
  // Each cell gets its column name as data-label; CSS (max-width 639px) shows one card per row.
  BJ.stackTables = function (root) {
    (root || document).querySelectorAll('table:not(.no-stack):not(.bj-fares):not(.bj-stack)').forEach(function (t) {
      var rows = t.rows;
      if (!rows.length) return;
      var head = t.tHead && t.tHead.rows.length ? t.tHead.rows[t.tHead.rows.length - 1] : null;
      if (!head) {
        var r0 = rows[0];
        if (r0.cells.length && [].every.call(r0.cells, function (c) { return c.tagName === 'TH'; })) { head = r0; r0.classList.add('bj-head'); }
      }
      if (!head || head.cells.length < 3) return; // small key/value tables stay as they are
      var labels = [];
      [].forEach.call(head.cells, function (c) { var span = c.colSpan || 1; for (var i = 0; i < span; i++) labels.push((c.textContent || '').trim()); });
      [].forEach.call(rows, function (r) {
        if (r === head || (r.parentNode && r.parentNode.tagName === 'THEAD')) return;
        var col = 0, first = true;
        [].forEach.call(r.cells, function (c) {
          var lbl = labels[col] || '';
          if (c.colSpan > 1 && r.cells.length === 1) { c.classList.add('bj-full'); }
          else if (first && c.tagName === 'TD') { c.classList.add('bj-first'); first = false; }
          else if (lbl) { c.setAttribute('data-label', lbl); }
          else { c.classList.add('bj-full'); }
          col += c.colSpan || 1;
        });
      });
      t.classList.add('bj-stack');
      // tablets / small laptops: a wide table scrolls sideways inside its card instead of pushing the page
      var par = t.parentElement;
      if (par && !/(auto|scroll)/.test(getComputedStyle(par).overflowX)) {
        var w = document.createElement('div'); w.className = 'bj-scroll'; par.insertBefore(w, t); w.appendChild(t);
      }
    });
  };
  document.addEventListener('DOMContentLoaded', function () {
    try { BJ.stackTables(); } catch (e) {}
    var acc = document.getElementById('bj-call-accept'), rej = document.getElementById('bj-call-reject');
    if (acc) acc.onclick = function () { if (ringingCall) { BJ.stopRing(); location.href = BJ.url('call.php?go=1&id=' + ringingCall.id); } };
    if (rej) rej.onclick = function () {
      if (!ringingCall) return;
      BJ.api('api/call.php', { action: 'end', call_id: ringingCall.id });
      handleCall(null);
    };
  });
  var pollTimer = null;
  function schedulePoll() { clearInterval(pollTimer); pollTimer = setInterval(poll, document.hidden ? 15000 : 4000); }
  if (CFG.role) {
    document.addEventListener('visibilitychange', function () { schedulePoll(); if (!document.hidden) poll(); });
    setTimeout(poll, 400); schedulePoll();
  }

  // ------------------------------------------------------------ Location sharing
  var watchId = null, lastSent = 0, lastPos = null;
  BJ.position = null;
  BJ.startTracking = function (bookingId, onPos) {
    if (!navigator.geolocation || watchId !== null) { return; }
    watchId = navigator.geolocation.watchPosition(function (p) {
      lastPos = { lat: p.coords.latitude, lng: p.coords.longitude };
      BJ.position = lastPos;
      if (onPos) onPos(lastPos);
      if (Date.now() - lastSent > 7000) { send(); }
    }, function (err) {
      if (err.code === 1) BJ.toast('Allow location access (browser settings), otherwise live tracking will not work.', 'error');
    }, { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 });
    function send() {
      lastSent = Date.now();
      BJ.api('api/location.php', { lat: lastPos ? lastPos.lat : '', lng: lastPos ? lastPos.lng : '', booking_id: bookingId || '' });
    }
    setInterval(function () { if (Date.now() - lastSent > 25000) send(); }, 10000); // heartbeat
  };
  BJ.stopTracking = function () { if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; } };
  BJ.locateOnce = function () {
    return new Promise(function (resolve, reject) {
      if (!navigator.geolocation) { reject(new Error('no geo')); return; }
      navigator.geolocation.getCurrentPosition(function (p) { resolve({ lat: p.coords.latitude, lng: p.coords.longitude }); }, reject, { enableHighAccuracy: true, timeout: 15000, maximumAge: 10000 });
    });
  };

  // ------------------------------------------------------------ Maps (Leaflet + OpenStreetMap)
  BJ.map = function (el, center, zoom) {
    var m = L.map(el, { zoomControl: false, attributionControl: false }).setView(center, zoom || 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(m);
    L.control.attribution({ prefix: false, position: 'bottomleft' }).addAttribution('&copy; OpenStreetMap').addTo(m);
    return m;
  };
  BJ.icon = function (kind, small) {
    if (kind === 'dot') { return L.divIcon({ className: '', html: '<div class="bj-dot"></div>', iconSize: [18, 18], iconAnchor: [9, 9] }); }
    var html = kind === 'tech' ? '<i class="fa-solid fa-screwdriver-wrench"></i>' : '<i class="fa-solid fa-user"></i>';
    var s = small ? 26 : 38;
    return L.divIcon({ className: '', html: '<div class="bj-marker ' + (kind === 'tech' ? 'tech' : 'me') + (small ? ' small' : '') + '">' + html + '</div>', iconSize: [s, s], iconAnchor: [s / 2, s / 2] });
  };
  BJ.reverseGeocode = function (lat, lng) {
    return fetch('https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=18&lat=' + lat + '&lon=' + lng, { headers: { 'Accept-Language': 'en' } })
      .then(function (r) { return r.json(); }).then(function (j) { return (j && j.display_name) ? j.display_name.split(',').slice(0, 4).join(',') : ''; })
      .catch(function () { return ''; });
  };


  // ------------------------------------------------------------ Route line (Google / OSRM encoded polyline)
  BJ.decodePolyline = function (str) {
    var index = 0, lat = 0, lng = 0, out = [];
    while (index < str.length) {
      var b, shift = 0, result = 0;
      do { b = str.charCodeAt(index++) - 63; result |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
      lat += (result & 1) ? ~(result >> 1) : (result >> 1);
      shift = 0; result = 0;
      do { b = str.charCodeAt(index++) - 63; result |= (b & 0x1f) << shift; shift += 5; } while (b >= 0x20);
      lng += (result & 1) ? ~(result >> 1) : (result >> 1);
      out.push([lat / 1e5, lng / 1e5]);
    }
    return out;
  };
  BJ.drawRoute = function (map, layer, encoded, fallbackPts) {
    var pts = encoded ? BJ.decodePolyline(encoded) : fallbackPts;
    if (!pts || pts.length < 2) { return layer; }
    if (layer) { layer.setLatLngs(pts); layer.setStyle({ dashArray: encoded ? null : '8 8' }); return layer; }
    return L.polyline(pts, { color: '#1e1b4b', weight: 5, opacity: 0.85, dashArray: encoded ? null : '8 8' }).addTo(map);
  };

  // ------------------------------------------------------------ SOS
  BJ.sos = function (bookingId) {
    var box = document.getElementById('bj-sos');
    if (!box) { return; }
    box.classList.remove('hidden'); box.classList.add('flex');
    var st = document.getElementById('bj-sos-status');
    st.textContent = 'Alerting admin…';
    var send = function (p) {
      BJ.api('api/sos.php', { booking_id: bookingId || '', lat: p ? p.lat : '', lng: p ? p.lng : '' }).then(function (r) {
        if (!r.ok) { st.textContent = r.error || 'Error'; return; }
        st.textContent = 'Your location has been sent to the BulaoJi team. Send it to your family too from below.';
        document.getElementById('bj-sos-call').href = 'tel:' + r.helpline;
        document.getElementById('bj-sos-call-label').textContent = r.helpline;
        document.getElementById('bj-sos-wa').href = r.whatsapp;
        document.getElementById('bj-sos-sms').href = r.sms;
        if (r.support) { document.getElementById('bj-sos-support').href = 'tel:' + r.support; }
      });
    };
    BJ.locateOnce().then(send).catch(function () { send(BJ.position); });
    if (navigator.vibrate) navigator.vibrate([200, 100, 200]);
  };
  BJ.closeSos = function () { var b = document.getElementById('bj-sos'); b.classList.add('hidden'); b.classList.remove('flex'); };

  // ------------------------------------------------------------ Masked call (Twilio bridge)
  BJ.maskedCall = function (bookingId) {
    BJ.api('api/masked-call.php', { booking_id: bookingId }).then(function (r) { BJ.toast(r.ok ? r.message : (r.error || 'Error'), r.ok ? 'ok' : 'error'); });
  };

  // ------------------------------------------------------------ Photo upload helper (before / after)
  BJ.upload = function (path, file, extra) {
    var fd = new FormData(); fd.append('photo', file);
    Object.keys(extra || {}).forEach(function (k) { fd.append(k, extra[k]); });
    return BJ.api(path, fd);
  };

  // ------------------------------------------------------------ Firebase push (optional)
  BJ.initPush = function () {
    if (!CFG.fcm || !CFG.role || !('serviceWorker' in navigator) || !('Notification' in window) || Notification.permission !== 'granted') { return; }
    var load = function (src) { return new Promise(function (res, rej) { var s = document.createElement('script'); s.src = src; s.onload = res; s.onerror = rej; document.head.appendChild(s); }); };
    load('https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js')
      .then(function () { return load('https://www.gstatic.com/firebasejs/10.12.2/firebase-messaging-compat.js'); })
      .then(function () { return navigator.serviceWorker.register(BJ.url('sw.php'), { scope: CFG.base }); })
      .then(function (reg) {
        if (!firebase.apps.length) firebase.initializeApp(CFG.fcm);
        var messaging = firebase.messaging();
        messaging.onMessage(function () { poll(); });
        return messaging.getToken({ vapidKey: CFG.fcm.vapidKey, serviceWorkerRegistration: reg });
      })
      .then(function (token) { if (token && localStorage.getItem('bj_push_token') !== token) { localStorage.setItem('bj_push_token', token); BJ.api('api/push-token.php', { token: token }); } })
      .catch(function (e) { console.warn('Push setup failed', e); });
  };
  if (CFG.role) { setTimeout(BJ.initPush, 2500); }
})();
