<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$t = current_technician();
if ($job = technician_active_job($me['id'])) {
    redirect('technician/job.php?id=' . $job['id']);
}
$today = q_one("SELECT COUNT(*) AS jobs, COALESCE(SUM(final_price),0) AS earned FROM bookings WHERE technician_id = ? AND status = 'completed' AND DATE(completed_at) = CURDATE()", [$me['id']]);
$balance = tech_fee_balance($me['id']);
$overdue = tech_fee_overdue($me['id']);

// ---------- 3-step verification (feature "Technician 3-step verification") ----------
if ($t['status'] !== 'approved' && tv_on()) {
    require BJ_CORE . '/tv-status.php';
    exit;
}
// ---------- not approved yet ----------
if ($t['status'] !== 'approved') {
    $docs = q('SELECT doc_type, status, note FROM technician_documents WHERE technician_id = ? ORDER BY id DESC', [$me['id']])->fetchAll();
    app_header('Verification');
    $rejected = $t['status'] === 'rejected';
    ?>
    <div class="card p-6 text-center">
      <div class="mx-auto grid h-20 w-20 place-items-center rounded-full <?= $rejected ? 'bg-rose-100 text-rose-600' : 'bg-amber-100 text-amber-600' ?> text-4xl"><i class="fa-solid <?= $rejected ? 'fa-circle-xmark' : 'fa-hourglass-half' ?>"></i></div>
      <h2 class="mt-4 text-xl font-extrabold text-ink"><?= $rejected ? 'Application not accepted' : ($t['status'] === 'suspended' ? 'Account suspended' : 'Documents are being checked') ?></h2>
      <p class="mt-2 text-sm text-slate-500"><?= $rejected || $t['status'] === 'suspended' ? e($t['admin_note'] ?: 'Upload the documents again or contact support.') : 'Our team will verify your documents within 24 hours. As soon as you are approved you will get an email and a notification.' ?></p>
      <a href="<?= e(url('technician/documents.php')) ?>" class="btn btn-primary mt-6 w-full"><i class="fa-solid fa-id-card"></i> View / upload documents</a>
    </div>
    <?php if (feature_on('training') && !$rejected): $tp = training_passed($me['id']); ?>
    <a href="<?= e(url('technician/training.php')) ?>" class="card mt-4 flex items-center gap-4 p-5 <?= $tp ? 'ring-2 ring-emerald-300' : 'ring-2 ring-amber-300' ?>">
      <span class="grid h-12 w-12 place-items-center rounded-2xl <?= $tp ? 'bg-emerald-500 text-white' : 'bg-amber-400 text-ink' ?> text-xl"><i class="fa-solid fa-graduation-cap"></i></span>
      <span class="flex-1"><span class="block font-extrabold text-ink"><?= $tp ? 'Training test pass ✅' : 'Training videos + test (required)' ?></span><span class="block text-xs text-slate-500"><?= $tp ? 'Now waiting for admin verification.' : 'Watch the videos and pass a short test before verification.' ?></span></span>
      <i class="fa-solid fa-chevron-right text-slate-300"></i>
    </a>
    <?php endif; ?>
    <div class="card mt-4 p-5">
      <h3 class="font-extrabold text-ink">Steps</h3>
      <ol class="mt-3 space-y-3 text-sm">
        <li class="flex items-center gap-3"><i class="fa-solid fa-circle-check text-emerald-500"></i> Account created</li>
        <li class="flex items-center gap-3"><i class="fa-solid <?= $docs ? 'fa-circle-check text-emerald-500' : 'fa-circle text-slate-300' ?>"></i> Documents upload (<?= count($docs) ?>)</li>
        <?php if (feature_on('training')): ?><li class="flex items-center gap-3"><i class="fa-solid <?= training_passed($me['id']) ? 'fa-circle-check text-emerald-500' : 'fa-circle text-slate-300' ?>"></i> Training test pass</li><?php endif; ?>
        <li class="flex items-center gap-3"><i class="fa-solid <?= $rejected ? 'fa-circle-xmark text-rose-500' : 'fa-spinner fa-spin text-amber-500' ?>"></i> Admin verification</li>
        <li class="flex items-center gap-3"><i class="fa-solid fa-circle text-slate-300"></i> Go online and start working</li>
      </ol>
    </div>
    <?php
    app_footer('home');
    exit;
}

// ---------- suspended for unpaid platform fee ----------
if ((int)$t['fee_suspended'] === 1) {
    app_header('Account suspended');
    ?>
    <div class="overflow-hidden rounded-3xl bg-rose-600 p-6 text-white shadow-xl">
      <i class="fa-solid fa-ban text-4xl"></i>
      <h2 class="mt-4 text-2xl font-extrabold leading-tight"><?= e(BJ_FEE_SUSPEND_MESSAGE) ?></h2>
      <p class="mt-2 text-rose-100">Your account is suspended because the platform fee was not paid. Pay the fee, and your account will turn on as soon as admin approves it.</p>
      <div class="mt-5 rounded-2xl bg-white/15 p-4"><p class="text-xs font-bold uppercase tracking-wider text-rose-100">Amount due</p><p class="text-4xl font-extrabold"><?= money(max($overdue, $balance)) ?></p></div>
      <a href="<?= e(url('technician/wallet.php')) ?>" class="btn mt-5 w-full bg-white text-rose-700">Pay fee now <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <?php
    app_footer('home');
    exit;
}

app_header('Home', ['map' => true]);
?>
<div class="card flex items-center gap-4 p-4">
  <div class="flex-1">
    <p id="onLabel" class="text-lg font-extrabold <?= $t['is_online'] ? 'text-emerald-600' : 'text-slate-500' ?>"><?= $t['is_online'] ? 'You are online' : 'You are offline' ?></p>
    <p class="text-xs font-semibold text-slate-500"><?= e($t['category_name']) ?> · <i class="fa-solid fa-star text-amber-400"></i> <?= $t['rating_count'] ? number_format((float)$t['rating'], 1) : 'New' ?> <?= level_badge($t['level']) ?></p>
  </div>
  <button id="toggle" role="switch" aria-checked="<?= $t['is_online'] ? 'true' : 'false' ?>" class="relative h-11 w-20 rounded-full transition <?= $t['is_online'] ? 'bg-emerald-500' : 'bg-slate-300' ?>">
    <span class="absolute top-1 h-9 w-9 rounded-full bg-white shadow transition-all <?= $t['is_online'] ? 'left-10' : 'left-1' ?>"></span>
  </button>
</div>

<?php if (bj_testing_mode()): ?>
  <div class="mt-3 rounded-2xl bg-amber-50 p-3 text-xs font-bold text-amber-800 ring-1 ring-amber-200">🧪 Testing mode: you will see requests from every city and every service.</div>
<?php endif; ?>
<?php if ($t['warning_note']): ?>
  <div class="mt-3 rounded-2xl bg-rose-50 p-3 text-sm font-bold text-rose-700 ring-1 ring-rose-200"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($t['warning_note']) ?></div>
<?php endif; ?>
<div id="upcoming" class="mt-3 hidden"></div>
<?php if ($balance > 0): ?>
  <a href="<?= e(url('technician/wallet.php')) ?>" class="mt-3 flex items-center gap-3 rounded-2xl <?= $overdue > 0 ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200' ?> p-4 text-sm font-bold">
    <i class="fa-solid fa-wallet text-lg"></i>
    <span class="flex-1"><?= $overdue > 0 ? 'Old fee due: ' . money($overdue) . '. Pay today by ' . (int)setting('fee_check_hour', 9) . ':00, otherwise the account will be suspended.' : 'Pay today’s platform fee of ' . money($balance) . ' tonight.' ?></span>
    <i class="fa-solid fa-chevron-right"></i>
  </a>
<?php endif; ?>

<div class="mt-3 grid grid-cols-3 gap-3">
  <div class="card p-3 text-center"><p class="text-[10px] font-bold uppercase text-slate-400">Jobs today</p><p class="text-xl font-extrabold text-ink"><?= (int)$today['jobs'] ?></p></div>
  <div class="card p-3 text-center"><p class="text-[10px] font-bold uppercase text-slate-400">Earned today</p><p class="text-xl font-extrabold text-ink"><?= money($today['earned']) ?></p></div>
  <div class="card p-3 text-center"><p class="text-[10px] font-bold uppercase text-slate-400">Fee due</p><p class="text-xl font-extrabold text-ink"><?= money($balance) ?></p></div>
</div>

<?php if (feature_on('earnings')): $tg = tech_target($t); $pc = $tg ? min(100, round($today['earned'] / $tg * 100)) : 0; ?>
<a href="<?= e(url('technician/earnings.php')) ?>" class="card mt-3 block p-4">
  <div class="flex items-center justify-between text-sm"><span class="font-extrabold text-ink"><i class="fa-solid fa-bullseye text-rose-500"></i> Today’s target</span><span class="font-bold text-slate-600"><?= money($today['earned']) ?> / <?= money($tg) ?></span></div>
  <div class="mt-2 h-3 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full <?= $pc >= 100 ? 'bg-emerald-500' : 'bg-brand-400' ?>" style="width: <?= $pc ?>%"></div></div>
  <p class="mt-1 text-xs font-bold <?= $pc >= 100 ? 'text-emerald-600' : 'text-slate-500' ?>"><?= $pc >= 100 ? 'Congratulations! Target reached 🎉' : money(max(0, $tg - $today['earned'])) . ' and' ?></p>
</a>
<?php endif; ?>
<?php if ($nfLinks = nf_app_links('technician')): ?>
<div class="mt-3 grid grid-cols-<?= max(2, min(3, count($nfLinks))) ?> gap-2"><?php foreach ($nfLinks as [$ic, $lb, $hr]): ?><a href="<?= e(url($hr)) ?>" class="flex flex-col items-center gap-1.5 rounded-2xl bg-white p-3 text-center shadow-sm ring-1 ring-slate-100"><i class="fa-solid <?= $ic ?> text-lg text-ink"></i><span class="text-[11px] font-bold text-slate-700"><?= e($lb) ?></span></a><?php endforeach; ?></div>
<?php endif; ?>
<div id="map" class="mt-3 h-40 overflow-hidden rounded-3xl"></div>

<div class="mt-5 flex items-center justify-between"><h2 class="text-lg font-extrabold text-ink">Nearby requests</h2><span id="feedInfo" class="text-xs font-bold text-slate-400"></span></div>
<div id="feed" class="mt-3 space-y-3"></div>

<div id="offerModal" class="fixed inset-0 z-50 hidden items-end justify-center bg-black/40">
  <div class="w-full max-w-[480px] rounded-t-[2rem] bg-white p-6 bj-in">
    <h3 class="text-lg font-extrabold text-ink">Send your price</h3>
    <p id="offerInfo" class="mt-1 text-sm text-slate-500"></p>
    <div class="mt-4 flex items-baseline justify-center gap-1 text-ink"><span class="text-xl font-extrabold">Rs</span><input id="offerPrice" inputmode="numeric" class="w-36 border-b-2 border-brand-400 bg-transparent text-center text-4xl font-extrabold outline-none"></div>
    <div id="offerChips" class="mt-4 grid grid-cols-3 gap-2"></div>
    <div class="mt-5 grid grid-cols-2 gap-3"><button type="button" class="btn btn-light" onclick="closeOffer()">Back</button><button type="button" id="offerSend" class="btn btn-primary">Send offer</button></div>
  </div>
</div>
<?php ob_start(); ?>
<script>
var offerFor = null;
function closeOffer() { var m = document.getElementById('offerModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
(function () {
  var online = <?= $t['is_online'] ? 'true' : 'false' ?>;
  var start = [<?= (float)($t['current_lat'] ?: 24.8607) ?>, <?= (float)($t['current_lng'] ?: 67.0011) ?>];
  var map = BJ.map('map', start, 14), me = L.marker(start, { icon: BJ.icon('tech') }).addTo(map), reqLayer = L.layerGroup().addTo(map);
  var feed = document.getElementById('feed'), lastKey = '', known = {};
  function paintToggle() {
    var b = document.getElementById('toggle'), l = document.getElementById('onLabel');
    b.className = 'relative h-11 w-20 rounded-full transition ' + (online ? 'bg-emerald-500' : 'bg-slate-300');
    b.firstElementChild.className = 'absolute top-1 h-9 w-9 rounded-full bg-white shadow transition-all ' + (online ? 'left-10' : 'left-1');
    b.setAttribute('aria-checked', online); l.textContent = online ? 'You are online' : 'You are offline';
    l.className = 'text-lg font-extrabold ' + (online ? 'text-emerald-600' : 'text-slate-500');
  }
  document.getElementById('toggle').onclick = function () {
    var want = !online;
    var go = function (p) {
      BJ.api('api/technician.php', { action: 'online', online: want ? 1 : 0, lat: p ? p.lat : '', lng: p ? p.lng : '' }).then(function (r) {
        if (!r.ok) { BJ.toast(r.error, 'error'); return; }
        online = r.online; paintToggle(); if (online) { BJ.startTracking(null, moved); BJ.askNotifications && 'Notification' in window && Notification.permission === 'default' && BJ.askNotifications(); } else BJ.stopTracking();
        loadFeed();
      });
    };
    if (want) BJ.locateOnce().then(go).catch(function () { BJ.toast('Turn on location to go online.', 'error'); });
    else go(null);
  };
  function moved(p) { me.setLatLng([p.lat, p.lng]); map.panTo([p.lat, p.lng]); }
  if (online) BJ.startTracking(null, moved);

  window.techAct = function (action, data) {
    data = data || {}; data.action = action;
    return BJ.api('api/technician.php', data).then(function (r) {
      if (!r.ok) BJ.toast(r.error || 'Error', 'error');
      if (r.redirect) { location.href = r.redirect; return r; }
      loadFeed(); return r;
    });
  };
  window.openOffer = function (id, price) {
    offerFor = id;
    document.getElementById('offerInfo').textContent = 'The customer offered ' + BJ.money(price) + '.';
    document.getElementById('offerPrice').value = price + 50;
    document.getElementById('offerChips').innerHTML = [50, 100, 200].map(function (n) { return '<button type="button" class="btn btn-light !py-2 text-sm" onclick="document.getElementById(\'offerPrice\').value=' + (price + n) + '">' + BJ.money(price + n) + '</button>'; }).join('');
    var m = document.getElementById('offerModal'); m.classList.remove('hidden'); m.classList.add('flex');
  };
  document.getElementById('offerSend').onclick = function () {
    techAct('offer', { booking_id: offerFor, price: document.getElementById('offerPrice').value }).then(function (r) { if (r.ok) { closeOffer(); BJ.toast('Offer sent!', 'ok'); } });
  };

  function card(r) {
    var o = r.offer, h = '<div class="card overflow-hidden bj-in' + (r.emergency ? ' ring-2 ring-rose-500' : (r.fav ? ' ring-2 ring-rose-300' : '')) + '">';
    if (r.emergency) h += '<div class="bg-rose-600 px-4 py-1.5 text-xs font-extrabold text-white">🚨 EMERGENCY: ' + r.emergency + ': arrive within this many minutes</div>';
    if (r.fav) h += '<div class="bg-rose-50 px-4 py-1.5 text-xs font-extrabold text-rose-700">❤️ Your favourite customer has called you</div>';
    if (r.photo) h += '<img src="' + BJ.esc(r.photo) + '" alt="" class="h-32 w-full object-cover">';
    h += '<div class="p-4">';
    if (r.scheduled || r.surge || r.service) h += '<div class="mb-2 flex flex-wrap gap-1">' + (r.scheduled ? '<span class="rounded-full bg-sky-100 px-2 py-0.5 text-[11px] font-extrabold text-sky-800"><i class="fa-regular fa-calendar"></i> ' + BJ.esc(r.scheduled) + '</span>' : '') + (r.surge ? '<span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-extrabold text-amber-800">⚡ ' + BJ.esc(r.surge) + '</span>' : '') + (r.service ? '<span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-600">' + BJ.esc(r.service) + '</span>' : '') + '</div>';
    h += '<div class="flex items-start gap-3"><div class="flex-1"><p class="font-extrabold text-ink">' + BJ.esc(r.customer) + ' <span class="text-xs font-semibold text-slate-400">· ' + BJ.esc(r.ago) + '</span></p>'
      + '<p class="mt-1 text-sm text-slate-600">' + BJ.esc(r.problem) + '</p>' + (r.voice ? '<audio controls preload="none" src="' + BJ.esc(r.voice) + '" class="mt-2 h-9 w-full"></audio>' : '') + '<p class="mt-1 text-xs text-slate-500"><i class="fa-solid fa-location-dot text-rose-500"></i> ' + BJ.esc(r.address) + '</p></div>'
      + '<div class="text-right"><p class="text-2xl font-extrabold text-ink">' + BJ.money(r.price) + '</p><p class="text-xs font-bold text-slate-500">' + r.km + ' km · ' + r.eta + ' min</p></div></div>';
    if (o && o.last_by === 'technician') {
      h += '<div class="mt-3 rounded-2xl bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800"><i class="fa-solid fa-hourglass-half"></i> Your offer of ' + BJ.money(o.price) + ' was sent. Waiting for the customer’s reply…</div>';
    } else if (o && o.last_by === 'customer') {
      h += '<div class="mt-3 rounded-2xl bg-blue-50 px-3 py-2 text-sm font-bold text-blue-800">Customer’s reply: ' + BJ.money(o.counter) + ' (you asked for ' + BJ.money(o.price) + ')</div>'
        + '<div class="mt-3 grid grid-cols-[auto_1fr_1.4fr] gap-2"><button class="btn btn-danger !px-4" onclick="techAct(\'decline\',{booking_id:' + r.id + '})" aria-label="Leave"><i class="fa-solid fa-xmark"></i></button>'
        + '<button class="btn btn-light" onclick="openOffer(' + r.id + ',' + o.counter + ')">New offer</button>'
        + '<button class="btn btn-green" onclick="techAct(\'accept_counter\',{offer_id:' + o.id + '})">Accept ' + BJ.money(o.counter) + '</button></div>';
    }
    if (!o || o.last_by === 'technician') {
      h += '<div class="mt-3 grid grid-cols-[auto_1fr_1.4fr] gap-2"><button class="btn btn-danger !px-4" onclick="techAct(\'decline\',{booking_id:' + r.id + '})" aria-label="Skip"><i class="fa-solid fa-xmark"></i></button>'
        + '<button class="btn btn-light" onclick="openOffer(' + r.id + ',' + r.price + ')">Your own price</button>'
        + '<button class="btn btn-green" onclick="techAct(\'offer\',{booking_id:' + r.id + ',price:' + r.price + '}).then(function(x){if(x.ok)BJ.toast(\'Customer has been told!\',\'ok\')})">Accept ' + BJ.money(r.price) + '</button></div>';
    }
    return h + '</div></div>';
  }
  function loadFeed() {
    BJ.api('api/technician.php?action=feed').then(function (r) {
      if (!r.ok) return;
      if (r.active_job) { location.href = BJ.url('technician/job.php?id=' + r.active_job); return; }
      if (r.blocked) { location.reload(); return; }
      var up = document.getElementById('upcoming'), ul = r.upcoming || [];
      up.classList.toggle('hidden', !ul.length);
      up.innerHTML = ul.length ? '<div class="card p-4"><p class="font-extrabold text-ink"><i class="fa-regular fa-calendar-check text-sky-600"></i> Incoming orders</p>' + ul.map(function (u) { return '<a href="' + BJ.url('technician/job.php?id=' + u.id) + '" class="mt-2 flex items-center justify-between rounded-xl bg-sky-50 p-3 text-sm"><span><b>' + BJ.esc(u.when) + '</b><br><span class="text-xs text-slate-500">' + BJ.esc(u.customer) + ' · ' + BJ.esc(u.address) + '</span></span><b>' + BJ.money(u.price) + '</b></a>'; }).join('') + '</div>' : '';
      var list = r.requests || [];
      document.getElementById('feedInfo').textContent = online ? (list.length + ' request') : '';
      var key = JSON.stringify(list);
      if (key === lastKey) return; lastKey = key;
      list.forEach(function (x) { if (!known[x.id]) { if (Object.keys(known).length) { BJ.ding(); } known[x.id] = 1; } });
      reqLayer.clearLayers();
      if (!online) { feed.innerHTML = '<div class="card p-8 text-center text-slate-500"><i class="fa-solid fa-power-off text-4xl text-slate-300"></i><p class="mt-3 font-bold">Go online to see requests</p></div>'; return; }
      if (!list.length) { feed.innerHTML = '<div class="card p-8 text-center text-slate-500"><div class="relative mx-auto h-16 w-16 bj-radar"><span></span><span></span><span></span><i class="fa-solid fa-satellite-dish absolute inset-0 grid place-items-center text-2xl text-ink"></i></div><p class="mt-4 font-bold">Waiting for requests…</p><p class="text-xs">A sound will play as soon as a new request arrives</p></div>'; return; }
      feed.innerHTML = list.map(card).join('');
    });
  }
  loadFeed();
  setInterval(function () { if (!document.hidden) loadFeed(); }, 4000);
})();
</script>
<?php app_footer('home', ['scripts' => ob_get_clean()]); ?>
