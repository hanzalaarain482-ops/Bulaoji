<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$b = booking_for(input_int('id'), $me);
if (!$b) {
    flash('error', 'Order nahi mila.');
    redirect('technician/index.php');
}
if (booking_is_closed($b)) {
    redirect('technician/history.php?id=' . $b['id']);
}
app_header('Order #' . $b['id'], ['map' => true, 'bare' => true, 'no_topbar' => true]);
$dest = $b['customer_lat'] . ',' . $b['customer_lng'];
?>
<div class="relative h-[50dvh] min-h-[300px]">
  <div id="map" class="map-full"></div>
  <a href="https://www.google.com/maps/dir/?api=1&destination=<?= e(urlencode($dest)) ?>&travelmode=driving" target="_blank" rel="noopener" class="absolute right-4 top-[max(16px,env(safe-area-inset-top))] z-[5] flex items-center gap-2 rounded-full bg-blue-600 px-4 py-3 text-sm font-extrabold text-white shadow-lg"><i class="fa-solid fa-diamond-turn-right"></i> Navigate</a>
  <div id="etaPill" class="absolute left-4 top-[max(16px,env(safe-area-inset-top))] z-[5] hidden rounded-full bg-ink px-4 py-3 text-sm font-extrabold text-white shadow-lg"></div>
</div>
<div class="sheet -mt-6 min-h-[50dvh] px-5 pb-10">
  <div class="sheet-handle"></div>
  <div class="mt-2 flex items-center gap-3">
    <span class="grid h-14 w-14 place-items-center rounded-full bg-blue-100 text-xl font-extrabold text-blue-700"><?= e(mb_substr((string)$b['customer_name'], 0, 1)) ?></span>
    <div class="flex-1"><p class="text-lg font-extrabold text-ink"><?= e($b['customer_name']) ?></p><p class="text-xs font-semibold text-slate-500"><?= e($b['category_name']) ?> · #<?= (int)$b['id'] ?></p></div>
    <div class="text-right"><p class="text-xs font-bold uppercase text-slate-400">Tay shuda</p><p class="text-2xl font-extrabold text-ink"><?= money($b['final_price']) ?></p></div>
  </div>
  <div class="mt-4 rounded-2xl bg-slate-50 p-4 text-sm">
    <?php if ((int)$b['is_emergency'] === 1): ?><p class="mb-2 rounded-xl bg-rose-600 px-3 py-2 text-xs font-extrabold text-white">🚨 EMERGENCY: <?= (int)setting('nf_emergency_minutes', 30) ?> minute mein pohanchein (+<?= money($b['emergency_fee']) ?> shamil)</p><?php endif; ?>
    <?php if ((int)$b['preferred_technician_id'] === (int)$me['id']): ?><p class="mb-2 rounded-xl bg-rose-50 px-3 py-2 text-xs font-extrabold text-rose-700">❤️ Is customer ne aap ko favourite se bulaya hai</p><?php endif; ?>
    <p class="font-semibold text-slate-700"><?= nl2br(e($b['problem_details'])) ?></p>
    <?php if ($b['voice_path']): ?><p class="mt-2 text-xs font-bold text-slate-500">🎤 Customer ka voice note</p><audio controls preload="none" src="<?= e(upload_url($b['voice_path'])) ?>" class="mt-1 h-10 w-full"></audio><?php endif; ?>
    <p class="mt-2 text-slate-500"><i class="fa-solid fa-location-dot text-rose-500"></i> <?= e($b['customer_address']) ?></p>
    <?php if ($b['customer_image_path']): ?><img src="<?= e(upload_url($b['customer_image_path'])) ?>" alt="Problem photo" class="mt-3 max-h-40 rounded-xl"><?php endif; ?>
  </div>
  <div class="mt-4 grid grid-cols-3 gap-3">
    <a href="<?= e(url('chat.php?booking=' . $b['id'])) ?>" class="btn btn-light relative flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-message text-lg"></i>Chat<span id="chatBadge" class="absolute right-3 top-2 hidden rounded-full bg-rose-500 px-1.5 text-[10px] text-white"></span></a>
    <a href="<?= e(url('call.php?booking=' . $b['id'])) ?>" class="btn btn-green flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-phone text-lg"></i>App call</a>
    <?php if (masking_on() && masked_calls_ready()): ?>
      <button type="button" onclick="BJ.maskedCall(<?= (int)$b['id'] ?>)" class="btn btn-light flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-user-shield text-lg"></i>Phone (private)</button>
    <?php elseif (masking_on()): ?>
      <span class="btn btn-light flex-col !gap-1 !py-3 text-xs opacity-60"><i class="fa-solid fa-user-shield text-lg"></i>Number private</span>
    <?php else: ?>
      <a href="tel:<?= e($b['customer_phone']) ?>" class="btn btn-light flex-col !gap-1 !py-3 text-xs"><i class="fa-solid fa-mobile-screen text-lg"></i>Phone</a>
    <?php endif; ?>
  </div>
  <div id="payInfo" class="mt-4 rounded-2xl bg-emerald-50 p-4 text-sm font-bold text-emerald-800"></div>
  <?php if ($b['status'] === 'booked'): ?>
    <div class="mt-4 rounded-2xl bg-sky-50 p-4 text-sm font-bold text-sky-800"><i class="fa-regular fa-calendar"></i> Scheduled: <?= e(schedule_label($b['scheduled_at'])) ?>. Waqt se <?= (int)setting('schedule_start_before_min', 45) ?> minute pehle ye order live ho jayega.</div>
  <?php endif; ?>
  <div id="photoBox" class="mt-4 hidden rounded-2xl border border-slate-100 p-4">
    <div class="flex items-center justify-between"><p class="font-extrabold text-ink">Kaam ki photos <?= photos_required() ? '<span class="text-xs font-bold text-rose-600">(lazmi)</span>' : '' ?></p></div>
    <div class="mt-3 grid grid-cols-2 gap-3">
      <label class="cursor-pointer rounded-2xl border-[1.5px] border-dashed border-slate-300 p-3 text-center text-xs font-bold text-slate-500"><i class="fa-solid fa-camera text-lg text-ink"></i><br>Before photo<input type="file" accept="image/*" capture="environment" class="hidden" data-kind="before"></label>
      <label id="afterLbl" class="cursor-pointer rounded-2xl border-[1.5px] border-dashed border-slate-300 p-3 text-center text-xs font-bold text-slate-500"><i class="fa-solid fa-camera text-lg text-ink"></i><br>After photo<input type="file" accept="image/*" capture="environment" class="hidden" data-kind="after"></label>
    </div>
    <div id="photoList" class="mt-3 space-y-2"></div>
  </div>
  <div id="actions" class="mt-5"></div>
</div>
<?= sos_button((int)$b['id'], 'left-4 bottom-6') ?>
<?php ob_start(); ?>
<script>
(function () {
  var BID = <?= (int)$b['id'] ?>, status = <?= json_encode($b['status']) ?>, price = <?= (float)$b['final_price'] ?>, cashDue = <?= booking_cash_due($b) ?>;
  function paintPay(s) {
    var el = document.getElementById('payInfo'), parts = [];
    if (s.discount > 0) parts.push('Promo ' + BJ.money(s.discount));
    if (s.wallet_used > 0) parts.push('Wallet ' + BJ.money(s.wallet_used));
    if (s.online_paid > 0) parts.push('Online ' + BJ.money(s.online_paid));
    if (s.company || s.paylater) {
      el.innerHTML = '<i class="fa-solid fa-circle-check"></i> Cash na lein: ' + (s.company ? BJ.esc(s.company) + ' (company account)' : 'customer qiston mein ada karega') + '. Kaam mukammal hote hi poori raqam aap ke wallet mein.';
      return;
    }
    el.innerHTML = '<i class="fa-solid fa-money-bill-wave"></i> Customer se cash lein: <span class="text-lg">' + BJ.money(s.cash_due) + '</span>'
      + (parts.length ? '<br><span class="text-xs font-semibold">BulaoJi aap ke wallet mein dega: ' + parts.join(' + ') + '</span>' : '');
  }
  function paintPhotos(ph) {
    if (!ph) return;
    var row = function (label, list) { return list.length ? '<p class="text-xs font-bold uppercase text-slate-400">' + label + ' (' + list.length + ')</p><div class="flex gap-2 overflow-x-auto">' + list.map(function (u) { return '<img src="' + BJ.esc(u) + '" class="h-16 w-16 flex-none rounded-xl object-cover" alt="">'; }).join('') + '</div>' : ''; };
    document.getElementById('photoList').innerHTML = row('Before', ph.before) + row('After', ph.after);
  }
  document.querySelectorAll('#photoBox input[type=file]').forEach(function (inp) {
    inp.onchange = function () {
      if (!inp.files[0]) return;
      BJ.toast('Photo upload ho rahi hai…', 'info');
      BJ.upload('api/technician.php', inp.files[0], { action: 'photo', booking_id: BID, kind: inp.dataset.kind }).then(function (r) {
        inp.value = '';
        if (!r.ok) { BJ.toast(r.error || 'Upload nahi hui', 'error'); return; }
        BJ.toast('Photo lag gayi ✓', 'ok'); paintPhotos(r.photos);
      });
    };
  });
  var cust = [<?= (float)$b['customer_lat'] ?>, <?= (float)$b['customer_lng'] ?>];
  var map = BJ.map('map', cust, 15), custMarker = L.marker(cust, { icon: BJ.icon('me') }).addTo(map), meMarker = null, line = null, fitted = false, roadRoute = null;
  function draw(myPos) {
    if (!myPos) return;
    var p = [myPos.lat, myPos.lng];
    if (meMarker) meMarker.setLatLng(p); else meMarker = L.marker(p, { icon: BJ.icon('tech') }).addTo(map);
    if (!roadRoute) line = BJ.drawRoute(map, line, null, [p, custMarker.getLatLng()]);
    if (!fitted) { map.fitBounds(L.latLngBounds([p, custMarker.getLatLng()]).pad(0.3)); fitted = true; }
  }
  BJ.startTracking(null, draw);
  function render() {
    var a = document.getElementById('actions'), h = '';
    var steps = { accepted: ['arrived', 'Main pohanch gaya', 'fa-location-dot', 'btn-primary'], arrived: ['in_progress', 'Kaam shuru karein', 'fa-play', 'btn-dark'], in_progress: ['completed', 'Kaam mukammal · ' + BJ.money(cashDue) + ' cash wasool', 'fa-check', 'btn-green'] };
    document.getElementById('photoBox').classList.toggle('hidden', ['arrived', 'in_progress'].indexOf(status) === -1);
    document.getElementById('afterLbl').classList.toggle('hidden', status !== 'in_progress');
    var s = steps[status];
    if (s) h += '<button class="btn ' + s[3] + ' w-full text-lg" onclick="jobStep(\'' + s[0] + '\')"><i class="fa-solid ' + s[2] + '"></i> ' + s[1] + '</button>';
    if (status !== 'in_progress') h += '<button class="mt-4 w-full py-2 text-sm font-bold text-rose-600" onclick="jobCancel()">Order chhorna hai?</button>';
    a.innerHTML = h;
  }
  window.jobStep = function (st) {
    if (st === 'completed' && !confirm('Kya kaam mukammal ho gaya aur ' + BJ.money(cashDue) + ' cash mil gaye?')) return;
    BJ.api('api/technician.php', { action: 'status', booking_id: BID, status: st }).then(function (r) {
      if (!r.ok) { BJ.toast(r.error, 'error'); return; }
      if (st === 'completed') { BJ.toast('Shabash! Order mukammal.', 'ok'); setTimeout(function () { location.href = BJ.url('technician/index.php'); }, 1200); return; }
      status = st; render();
    });
  };
  window.jobCancel = function () {
    var reason = prompt('Order kyun chhor rahe hain?');
    if (reason === null) return;
    BJ.api('api/technician.php', { action: 'status', booking_id: BID, status: 'cancelled', reason: reason }).then(function (r) {
      if (!r.ok) { BJ.toast(r.error, 'error'); return; }
      location.href = BJ.url('technician/index.php');
    });
  };
  function poll() {
    BJ.api('api/technician.php?action=job&booking_id=' + BID).then(function (r) {
      if (!r.ok) return;
      var s = r.state;
      if (s.closed) { BJ.toast('Order ' + s.status_label, 'info'); setTimeout(function () { location.href = BJ.url('technician/index.php'); }, 1500); return; }
      if (s.status !== status) { status = s.status; render(); }
      cashDue = s.cash_due; paintPay(s); paintPhotos(s.photos);
      if (s.route && s.route.polyline) { roadRoute = true; line = BJ.drawRoute(map, line, s.route.polyline); }
      custMarker.setLatLng([s.customer.lat, s.customer.lng]);
      if (s.tech && s.tech.km !== undefined) { var e = document.getElementById('etaPill'); e.textContent = s.tech.km + ' km · ' + s.tech.eta + ' min'; e.classList.remove('hidden'); }
      var cb = document.getElementById('chatBadge'); cb.textContent = s.unread_chat; cb.classList.toggle('hidden', !s.unread_chat);
    });
  }
  render(); poll();
  setInterval(function () { if (!document.hidden) poll(); }, 3500);
})();
</script>
<?php app_footer('home', ['no_nav' => true, 'scripts' => ob_get_clean()]); ?>
