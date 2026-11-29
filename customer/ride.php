<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$b = booking_for(input_int('id'), $me);
if (!$b) {
    flash('error', 'Order not found.');
    redirect('customer/index.php');
}
if (!in_array($b['status'], ['searching', 'booked', 'accepted', 'arrived', 'in_progress', 'completed', 'cancelled', 'expired'], true)) {
    redirect('customer/order.php?id=' . $b['id']);
}
app_header('Order #' . $b['id'], ['map' => true, 'bare' => true, 'no_topbar' => true]);
?>
<div class="relative h-[50dvh] min-h-[300px]">
  <div id="map" class="map-full"></div>
  <a href="<?= e(url('customer/index.php')) ?>" class="absolute left-4 top-[max(16px,env(safe-area-inset-top))] z-[5] grid h-11 w-11 place-items-center rounded-full bg-white text-ink shadow-lg" aria-label="Home"><i class="fa-solid fa-house"></i></a>
  <div id="radar" class="pointer-events-none absolute left-1/2 top-1/2 z-[4] hidden h-24 w-24 -translate-x-1/2 -translate-y-1/2 bj-radar"><span></span><span></span><span></span></div>
  <div id="etaPill" class="absolute left-1/2 top-[max(16px,env(safe-area-inset-top))] z-[5] hidden -translate-x-1/2 rounded-full bg-ink px-4 py-2 text-sm font-extrabold text-white shadow-lg"></div>
</div>
<div class="sheet -mt-6 min-h-[50dvh] px-5 pb-10">
  <div class="sheet-handle"></div>
  <div id="view" class="pt-2"><div class="py-10 text-center text-slate-400"><i class="fa-solid fa-spinner fa-spin text-2xl"></i></div></div>
</div>

<div id="counterModal" class="fixed inset-0 z-50 hidden items-end justify-center bg-black/40">
  <div class="w-full max-w-[480px] rounded-t-[2rem] bg-white p-6 bj-in">
    <h3 class="text-lg font-extrabold text-ink">Send your price</h3>
    <p id="counterInfo" class="mt-1 text-sm text-slate-500"></p>
    <div class="mt-4 flex items-baseline justify-center gap-1 text-ink"><span class="text-xl font-extrabold">Rs</span><input id="counterPrice" inputmode="numeric" class="w-36 border-b-2 border-brand-400 bg-transparent text-center text-4xl font-extrabold outline-none"></div>
    <div class="mt-6 grid grid-cols-2 gap-3"><button type="button" class="btn btn-light" onclick="closeCounter()">Back</button><button type="button" id="counterSend" class="btn btn-primary">Send</button></div>
  </div>
</div>
<?= booking_is_closed($b) ? '' : sos_button((int)$b['id'], 'right-4 top-[max(16px,env(safe-area-inset-top))]') ?>
<?php ob_start(); ?>
<script>
var RIDE_ID = <?= (int)$b['id'] ?>, counterOffer = null;
function closeCounter() { var m = document.getElementById('counterModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
(function () {
  var pickup = [<?= (float)$b['customer_lat'] ?>, <?= (float)$b['customer_lng'] ?>];
  var map = BJ.map('map', pickup, 15), meMarker = L.marker(pickup, { icon: BJ.icon('me') }).addTo(map), techMarker = null;
  var view = document.getElementById('view'), lastStatus = null, fitted = false, tracking = false, lastHtmlKey = '';
  var phone = <?= json_encode(masking_on() ? '' : ($b['tech_phone'] ?? '')) ?>, masked = <?= masking_on() && masked_calls_ready() ? 'true' : 'false' ?>;
  var GWS = <?= json_encode(gateways_available(), JSON_UNESCAPED_UNICODE) ?>, WALLET = <?= json_encode(setting('pay_wallet_enabled', '1') === '1' ? wallet_balance('customer', $me['id']) : 0) ?>;
  var routeLine = null;
  var NF = { fav: <?= feature_on('favourite') ? 'true' : 'false' ?>, isFav: <?= $b['technician_id'] && feature_on('favourite') && q_val('SELECT 1 FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']]) ? 'true' : 'false' ?>, warranty: <?= feature_on('warranty') ? warranty_days() : 0 ?>, maxInst: <?= max(2, (int)setting('nf_paylater_max_inst', 3)) ?>, emMin: <?= (int)setting('nf_emergency_minutes', 30) ?> };
  var LEVELS = { gold: '🥇 Gold', silver: '🥈 Silver', bronze: '🥉 Bronze' }, showLevels = <?= setting('levels_enabled', '1') === '1' ? 'true' : 'false' ?>;
  function lvl(l) { return showLevels && l ? ' · <span class="font-extrabold">' + LEVELS[l] + '</span>' : ''; }
  function payBox(s) {
    var h = '<div class="mt-4 rounded-3xl border border-slate-100 p-4"><div class="flex items-center justify-between"><p class="font-extrabold text-ink">Payment</p><p class="text-right"><span class="block text-xs font-bold uppercase text-slate-400">Cash to pay</span><span class="text-xl font-extrabold text-ink">' + BJ.money(s.cash_due) + '</span></p></div>';
    var rows = [];
    if (s.discount > 0) rows.push(['Promo discount (BulaoJi)', '-' + BJ.money(s.discount)]);
    if (s.wallet_used > 0) rows.push(['Paid from wallet', '-' + BJ.money(s.wallet_used)]);
    if (s.online_paid > 0) rows.push(['Paid online', '-' + BJ.money(s.online_paid)]);
    if (s.billed > 0) rows.push([s.billed_via === 'corporate' ? 'Company bill' : 'In installments (pay later)', '-' + BJ.money(s.billed)]);
    if (s.amc && s.discount > 0) rows[0] = ['Package discount (' + BJ.esc(s.amc) + ')', '-' + BJ.money(s.discount)];
    if (s.emergency_fee > 0) rows.push(['Emergency charge (included)', '+' + BJ.money(s.emergency_fee)]);
    if (rows.length) h += '<div class="mt-2 space-y-1 text-xs font-semibold text-slate-500">' + rows.map(function (r) { return '<div class="flex justify-between"><span>' + r[0] + '</span><span class="text-emerald-600">' + r[1] + '</span></div>'; }).join('') + '</div>';
    if (s.cash_due > 0 && !s.closed) {
      if (WALLET > 0) h += '<button class="btn btn-dark mt-3 w-full !py-2.5 text-sm" onclick="rideAct(\'pay_wallet\').then(function(r){if(r.ok){WALLET-=r.used;BJ.toast(\'Paid \'+BJ.money(r.used)+\' from wallet\',\'ok\')}})"><i class="fa-solid fa-wallet"></i> Pay from wallet (' + BJ.money(Math.min(WALLET, s.cash_due)) + ')</button>';
      var keys = Object.keys(GWS);
      if (keys.length) {
        h += '<form method="post" action="' + BJ.url('pay/start.php') + '" class="mt-2 flex gap-2"><input type="hidden" name="csrf" value="' + BJ.esc(BJ.cfg.csrf) + '"><input type="hidden" name="purpose" value="booking"><input type="hidden" name="booking_id" value="' + RIDE_ID + '">'
          + '<select name="gateway" class="field !py-2.5 text-sm">' + keys.map(function (k) { return '<option value="' + k + '">' + BJ.esc(GWS[k]) + '</option>'; }).join('') + '</select>'
          + '<button class="btn btn-primary !py-2.5 text-sm whitespace-nowrap">Online pay</button></form>';
      }
    }
    if (s.company && !s.closed && s.cash_due > 0) h += '<p class="mt-2 rounded-xl bg-emerald-50 p-2 text-center text-xs font-bold text-emerald-700"><i class="fa-solid fa-building"></i> ' + BJ.esc(s.company) + ' account: the bill goes to the company after the job, do not pay cash.</p>';
    else if (s.paylater_ok) {
      h += '<div class="mt-3 rounded-2xl bg-sky-50 p-3 ring-1 ring-sky-200"><p class="text-sm font-extrabold text-sky-900"><i class="fa-solid fa-calendar-days"></i> Pay later: pay in installments</p>';
      if (s.paylater) h += '<p class="mt-1 text-xs font-bold text-sky-800">✓ ' + s.paylater + ' installments chosen (every 30 days). Do not pay the technician in cash.</p><button class="mt-2 text-xs font-bold text-slate-500 underline" onclick="rideAct(\'paylater\',{n:0})">Back to cash</button>';
      else { h += '<div class="mt-2 flex gap-2">'; for (var n = 2; n <= NF.maxInst; n++) h += '<button class="btn btn-light !py-2 text-xs" onclick="rideAct(\'paylater\',{n:' + n + '})">' + n + ' qistein · ' + BJ.money(Math.ceil(s.cash_due / n)) + '</button>'; h += '</div>'; }
      h += '</div>';
    }
    if (s.cash_due <= 0) h += '<p class="mt-2 rounded-xl bg-emerald-50 p-2 text-center text-sm font-bold text-emerald-700"><i class="fa-solid fa-circle-check"></i> Payment done</p>';
    return h + '</div>';
  }
  function photoStrip(s) {
    if (!s.photos || (!s.photos.before.length && !s.photos.after.length)) return '';
    var row = function (label, list) { return list.length ? '<p class="mt-3 text-xs font-bold uppercase text-slate-400">' + label + '</p><div class="mt-1 flex gap-2 overflow-x-auto">' + list.map(function (u) { return '<a href="' + BJ.esc(u) + '" target="_blank"><img src="' + BJ.esc(u) + '" class="h-20 w-20 flex-none rounded-xl object-cover" alt=""></a>'; }).join('') + '</div>' : ''; };
    return '<div class="mt-4">' + row('Before work', s.photos.before) + row('After work', s.photos.after) + '</div>';
  }
  var stars = function (r, n) { return '<span class="text-amber-500"><i class="fa-solid fa-star"></i></span> ' + (n ? Number(r).toFixed(1) + ' <span class="text-slate-400">(' + n + ')</span>' : '<span class="text-slate-400">New</span>'); };

  function act(action, data) {
    data = data || {}; data.action = action; data.booking_id = RIDE_ID;
    return BJ.api('api/customer.php', data).then(function (r) { if (!r.ok) BJ.toast(r.error || 'Error', 'error'); load(); return r; });
  }
  window.rideAct = act;
  window.openCounter = function (id, price) {
    counterOffer = id;
    document.getElementById('counterInfo').textContent = 'The technician asked for ' + BJ.money(price) + '. How much do you want to pay?';
    document.getElementById('counterPrice').value = Math.max(0, Math.round(price * 0.85 / 10) * 10);
    var m = document.getElementById('counterModal'); m.classList.remove('hidden'); m.classList.add('flex');
  };
  document.getElementById('counterSend').onclick = function () {
    act('counter', { offer_id: counterOffer, price: document.getElementById('counterPrice').value }).then(function (r) { if (r.ok) { closeCounter(); BJ.toast(r.accepted ? 'Offer accepted!' : 'Your price has been sent', 'ok'); } });
  };
  window.cancelRide = function () {
    var reason = prompt('Why are you cancelling? (optional)');
    if (reason === null) return;
    act('cancel', { reason: reason });
  };

  function renderSearching(s) {
    var offers = s.offers || [];
    var h = '<div class="flex items-center justify-between"><div><h2 class="text-xl font-extrabold text-ink">' + (offers.length ? offers.length + ' offers received' : 'Looking for a technician…') + '</h2>'
      + '<p class="text-sm text-slate-500">' + (s.nearby ? s.nearby + ' technicians online nearby' : 'Request sent to nearby technicians') + '</p></div>'
      + '<div class="text-right"><p class="text-xs font-bold uppercase text-slate-400">Your price</p><p class="text-2xl font-extrabold text-ink">' + BJ.money(s.price) + '</p></div></div>';
    if (s.emergency) h += '<p class="mt-3 rounded-2xl bg-rose-50 px-3 py-2 text-sm font-extrabold text-rose-700">🚨 Emergency request: sent to all nearby technicians (' + NF.emMin + ' min). +' + BJ.money(s.emergency_fee) + ' included.</p>';
    if (s.favourite) h += '<p class="mt-3 rounded-2xl bg-rose-50 px-3 py-2 text-sm font-bold text-rose-700">❤️ Sent first to your favourite technician</p>';
    if (s.scheduled_label) h += '<p class="mt-3 rounded-2xl bg-sky-50 px-3 py-2 text-sm font-bold text-sky-800"><i class="fa-regular fa-calendar"></i> Scheduled: ' + BJ.esc(s.scheduled_label) + '</p>';
    if (s.surge_label && s.surge > 1) h += '<p class="mt-2 rounded-2xl bg-amber-50 px-3 py-2 text-xs font-bold text-amber-800">⚡ ' + BJ.esc(s.surge_label) + '</p>';
    else if (s.surge_label) h += '<p class="mt-2 rounded-2xl bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700"><i class="fa-solid fa-clock"></i> ' + BJ.esc(s.surge_label) + '</p>';
    if (s.discount > 0) h += '<p class="mt-2 rounded-2xl bg-emerald-50 px-3 py-2 text-xs font-bold text-emerald-700"><i class="fa-solid fa-ticket"></i> Promo: ' + BJ.money(s.discount) + ' off</p>';
    h += '<div class="mt-4 grid grid-cols-3 gap-2">' + [20, 50, 100].map(function (n) { return '<button class="btn btn-light !py-2.5 text-sm" onclick="rideAct(\'raise\',{price:' + (s.price + n) + '})">+ Rs ' + n + '</button>'; }).join('') + '</div>';
    h += '<p class="mt-2 text-center text-xs text-slate-400">Raising the price gets a technician faster</p>';
    h += '<div class="mt-5 space-y-3">';
    offers.forEach(function (o) {
      var waiting = o.last_by === 'customer';
      h += '<div class="rounded-3xl border border-slate-100 bg-white p-4 shadow-sm bj-in">'
        + '<div class="flex items-center gap-3"><span class="grid h-12 w-12 place-items-center rounded-full bg-brand-100 text-lg font-extrabold text-ink">' + BJ.esc(o.tech_name.charAt(0)) + '</span>'
        + '<div class="flex-1"><p class="font-extrabold text-ink">' + BJ.esc(o.tech_name) + '</p><p class="text-xs font-semibold text-slate-500">' + stars(o.rating, o.rating_count) + ' · ' + o.jobs + ' jobs' + lvl(o.level) + '</p></div>'
        + '<div class="text-right"><p class="text-2xl font-extrabold text-ink">' + BJ.money(o.price) + '</p><p class="text-xs font-bold text-slate-500">' + (o.km !== null ? o.km + ' km · ' + o.eta + ' min' : '') + '</p></div></div>';
      if (waiting) {
        h += '<div class="mt-3 rounded-2xl bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-800"><i class="fa-solid fa-hourglass-half mr-1"></i> You offered ' + BJ.money(o.counter) + '. Waiting for a reply…</div>';
      } else {
        h += '<div class="mt-3 grid grid-cols-[auto_1fr_1.4fr] gap-2"><button class="btn btn-danger !px-4" onclick="rideAct(\'reject\',{offer_id:' + o.id + '})" aria-label="Reject"><i class="fa-solid fa-xmark"></i></button>'
          + '<button class="btn btn-light" onclick="openCounter(' + o.id + ',' + o.price + ')">Counter</button>'
          + '<button class="btn btn-green" onclick="rideAct(\'accept\',{offer_id:' + o.id + '})">Accept</button></div>';
      }
      h += '</div>';
    });
    h += '</div><button class="mt-6 w-full py-3 text-sm font-bold text-rose-600" onclick="cancelRide()">Cancel request</button>';
    return h;
  }
  function renderActive(s) {
    var t = s.tech || {}, titles = { accepted: 'Technician is on the way', arrived: 'Technician has arrived!', in_progress: 'Work in progress' };
    var sub = s.status === 'accepted' ? (t.eta ? 'About ' + t.eta + ' minutes away (' + t.km + ' km)' : 'Loading location…') : (s.status === 'arrived' ? 'Go outside and meet the technician' : 'The order ends when the job is completed');
    var h = '<h2 class="text-xl font-extrabold text-ink">' + titles[s.status] + '</h2><p class="text-sm text-slate-500">' + sub + '</p>';
    h += '<ol class="mt-4 grid grid-cols-3 gap-2">' + ['accepted', 'arrived', 'in_progress'].map(function (st, i) {
      var idx = ['accepted', 'arrived', 'in_progress'].indexOf(s.status);
      return '<li class="h-1.5 rounded-full ' + (i <= idx ? 'bg-brand-400' : 'bg-slate-200') + '"></li>';
    }).join('') + '</ol>';
    h += '<div class="mt-5 flex items-center gap-3 rounded-3xl bg-slate-50 p-4"><span class="grid h-14 w-14 place-items-center rounded-full bg-brand-400 text-xl font-extrabold text-ink">' + BJ.esc((t.name || '?').charAt(0)) + '</span>'
      + '<div class="flex-1"><p class="text-lg font-extrabold text-ink">' + BJ.esc(t.name || '') + '</p><p class="text-xs font-semibold text-slate-500">' + stars(t.rating, t.rating_count) + lvl(t.level) + '</p></div>'
      + '<div class="text-right"><p class="text-xs font-bold uppercase text-slate-400">Agreed</p><p class="text-xl font-extrabold text-ink">' + BJ.money(s.final_price) + '</p></div></div>';
    h += '<div class="mt-4 grid grid-cols-3 gap-3">'
      + '<a href="' + BJ.url('chat.php?booking=' + RIDE_ID) + '" class="btn btn-light relative flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-message text-lg"></i>Chat' + (s.unread_chat ? '<span class="absolute right-3 top-2 rounded-full bg-rose-500 px-1.5 text-[10px] text-white">' + s.unread_chat + '</span>' : '') + '</a>'
      + '<a href="' + BJ.url('call.php?booking=' + RIDE_ID) + '" class="btn btn-green flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-phone text-lg"></i>App call</a>'
      + (masked ? '<button onclick="BJ.maskedCall(RIDE_ID)" class="btn btn-light flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-user-shield text-lg"></i>Phone (private)</button>'
         : (phone ? '<a href="tel:' + BJ.esc(phone) + '" class="btn btn-light flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-mobile-screen text-lg"></i>Phone</a>' : '<span class="btn btn-light flex-col !gap-1 !py-3 text-xs opacity-60"><i class="fa-solid fa-user-shield text-lg"></i>Number private</span>')) + '</div>';
    h += photoStrip(s) + payBox(s);
    if (s.status !== 'in_progress') h += '<button class="mt-5 w-full py-3 text-sm font-bold text-rose-600" onclick="cancelRide()">Cancel order</button>';
    h += '<p class="mt-2 text-center text-xs text-slate-400"><i class="fa-solid fa-shield-halved"></i> Pay the remaining amount to the technician in cash after the job. Tap SOS if you are in danger.</p>';
    return h;
  }
  function renderBooked(s) {
    var t = s.tech || {};
    var h = '<h2 class="text-xl font-extrabold text-ink"><i class="fa-regular fa-calendar-check text-sky-600"></i> Booking confirmed</h2><p class="text-sm text-slate-500">' + BJ.esc(s.scheduled_label || '') + ': the technician will come then. We will remind you before the time.</p>';
    h += '<div class="mt-5 flex items-center gap-3 rounded-3xl bg-slate-50 p-4"><span class="grid h-14 w-14 place-items-center rounded-full bg-brand-400 text-xl font-extrabold text-ink">' + BJ.esc((t.name || '?').charAt(0)) + '</span>'
      + '<div class="flex-1"><p class="text-lg font-extrabold text-ink">' + BJ.esc(t.name || '') + '</p><p class="text-xs font-semibold text-slate-500">' + stars(t.rating, t.rating_count) + lvl(t.level) + '</p></div>'
      + '<div class="text-right"><p class="text-xs font-bold uppercase text-slate-400">Agreed</p><p class="text-xl font-extrabold text-ink">' + BJ.money(s.final_price) + '</p></div></div>';
    h += '<a href="' + BJ.url('chat.php?booking=' + RIDE_ID) + '" class="btn btn-light mt-4 w-full"><i class="fa-solid fa-message"></i> Chat</a>';
    h += payBox(s);
    h += '<button class="mt-5 w-full py-3 text-sm font-bold text-rose-600" onclick="cancelRide()">Cancel booking</button>';
    return h;
  }
  function renderDone(s) {
    if (s.status === 'completed') {
      var h = '<div class="py-4 text-center"><div class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-emerald-100 text-4xl text-emerald-600"><i class="fa-solid fa-check"></i></div>'
        + '<h2 class="mt-4 text-2xl font-extrabold text-ink">Order completed!</h2><p class="text-slate-500">' + (s.cash_due > 0 ? 'Pay <b>' + BJ.money(s.cash_due) + '</b> cash to the technician.' : 'Payment done. Thank you!') + '</p></div>' + photoStrip(s);
      if (!s.rated) {
        h += '<div class="rounded-3xl bg-slate-50 p-5 text-center"><p class="font-extrabold text-ink">Rate the technician</p><div id="stars" class="mt-3 flex justify-center gap-2 text-4xl text-slate-300">'
          + [1, 2, 3, 4, 5].map(function (n) { return '<button data-n="' + n + '" aria-label="' + n + ' star"><i class="fa-solid fa-star"></i></button>'; }).join('') + '</div>'
          + '<textarea id="rateComment" class="field mt-4" rows="2" placeholder="Write something (optional)"></textarea><button id="rateBtn" class="btn btn-primary mt-3 w-full">Send rating</button></div>';
      } else {
        h += '<p class="rounded-2xl bg-emerald-50 p-4 text-center text-sm font-bold text-emerald-700">Thanks for the rating! 💛</p>';
      }
      if (NF.fav) h += '<button id="favBtn" class="btn ' + (NF.isFav ? 'btn-danger' : 'btn-light') + ' mt-4 w-full" onclick="rideAct(\'favourite\').then(function(r){if(r.ok){NF.isFav=r.fav;BJ.toast(r.fav?\'Added to favourites ❤️\':\'Removed from favourites\',\'ok\')}})">' + (NF.isFav ? '❤️ Favourite technician' : '🤍 Make this technician a favourite') + '</button>';
      if (NF.warranty) h += '<a href="' + BJ.url('customer/order.php?id=' + RIDE_ID) + '" class="mt-3 block rounded-2xl bg-emerald-50 p-3 text-center text-sm font-bold text-emerald-700 ring-1 ring-emerald-200"><i class="fa-solid fa-shield-halved"></i> ' + NF.warranty + '-day warranty: free re-visit if the problem comes back</a>';
      h += '<p class="mt-4 text-center text-xs text-slate-400"><i class="fa-solid fa-lock"></i> Chat closed. This order has moved to History.</p>';
      h += '<a href="' + BJ.url('customer/index.php') + '" class="btn btn-dark mt-4 w-full">Home</a>';
      return h;
    }
    return '<div class="py-6 text-center"><div class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-slate-100 text-4xl text-slate-400"><i class="fa-solid fa-ban"></i></div>'
      + '<h2 class="mt-4 text-xl font-extrabold text-ink">' + BJ.esc(s.status_label) + '</h2><p class="text-slate-500">' + (s.status === 'expired' ? 'Raise the price a little and try again.' : 'This order was cancelled.') + '</p>'
      + '<a href="' + BJ.url('customer/request.php') + '" class="btn btn-primary mt-6 w-full">New request</a><a href="' + BJ.url('customer/index.php') + '" class="btn btn-light mt-3 w-full">Home</a></div>';
  }
  function bindStars() {
    var box = document.getElementById('stars'); if (!box) return; var val = 5;
    var paint = function (n) { box.querySelectorAll('button').forEach(function (b) { b.className = Number(b.dataset.n) <= n ? 'text-amber-400' : 'text-slate-300'; }); };
    paint(5);
    box.querySelectorAll('button').forEach(function (b) { b.onclick = function () { val = Number(b.dataset.n); paint(val); }; });
    document.getElementById('rateBtn').onclick = function () { act('rate', { rating: val, comment: document.getElementById('rateComment').value }).then(function (r) { if (r.ok) BJ.toast('Thank you!', 'ok'); }); };
  }

  function load() {
    BJ.api('api/customer.php?action=state&booking_id=' + RIDE_ID).then(function (r) {
      if (!r.ok) return;
      var s = r.state;
      if (lastStatus && lastStatus !== s.status) { BJ.ding(); fitted = false; }
      lastStatus = s.status;
      document.getElementById('radar').classList.toggle('hidden', s.status !== 'searching');
      var pill = document.getElementById('etaPill');
      if (s.tech && s.tech.eta && s.status === 'accepted') { pill.textContent = s.tech.eta + ' min · ' + s.tech.km + ' km'; pill.classList.remove('hidden'); } else pill.classList.add('hidden');

      if (s.tech && s.tech.lat !== null) {
        var tl = [s.tech.lat, s.tech.lng];
        if (techMarker) techMarker.setLatLng(tl); else techMarker = L.marker(tl, { icon: BJ.icon('tech') }).addTo(map);
        if (!fitted) { map.fitBounds(L.latLngBounds([tl, meMarker.getLatLng()]).pad(0.35)); fitted = true; }
      } else if (techMarker) { map.removeLayer(techMarker); techMarker = null; }
      if ((['accepted', 'arrived', 'in_progress'].indexOf(s.status) !== -1 || (s.status === 'searching' && !s.scheduled_label)) && !tracking) {
        tracking = true; BJ.startTracking(RIDE_ID, function (p) { meMarker.setLatLng([p.lat, p.lng]); });
      }
      if (s.status === 'accepted' && s.tech && s.tech.lat !== null) {
        routeLine = BJ.drawRoute(map, routeLine, s.route && s.route.polyline, [[s.tech.lat, s.tech.lng], [s.customer.lat, s.customer.lng]]);
      } else if (routeLine) { map.removeLayer(routeLine); routeLine = null; }
      var html = s.status === 'searching' ? renderSearching(s) : (s.status === 'booked' ? renderBooked(s) : (s.closed ? renderDone(s) : renderActive(s)));
      var key = html;
      if (key !== lastHtmlKey) { view.innerHTML = html; lastHtmlKey = key; bindStars(); }
      if (s.closed) { BJ.stopTracking(); clearInterval(timer); }
    });
  }
  var timer = setInterval(function () { if (!document.hidden) load(); }, 3000);
  load();
})();
</script>
<?php app_footer('home', ['no_nav' => true, 'scripts' => ob_get_clean()]); ?>
