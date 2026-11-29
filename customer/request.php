<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
if ($open = customer_open_booking($me['id'])) {
    flash('error', 'You already have an order in progress.');
    redirect('customer/ride.php?id=' . $open['id']);
}
$cats = q("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$catId = input_int('cat');
$fav = feature_on('favourite') && input_int('fav') ? q_one('SELECT t.id, t.name, t.category_id FROM nf_favourites f JOIN technicians t ON t.id = f.technician_id WHERE f.customer_id = ? AND t.id = ?', [$me['id'], input_int('fav')]) : null;
if ($fav && !$catId) {
    $catId = (int)$fav['category_id'];
}
$cat = null;
foreach ($cats as $c) {
    if ((int)$c['id'] === $catId) {
        $cat = $c;
    }
}
if (!$cat) {
    app_header('Choose a service', ['back' => 'customer/index.php']);
    ?>
    <p class="mb-4 text-slate-500">Which service do you need?</p>
    <div class="space-y-2">
      <?php foreach ($cats as $c): ?>
        <a href="?cat=<?= (int)$c['id'] ?>" class="flex items-center gap-4 rounded-2xl bg-white p-4 shadow-sm active:scale-[.99]">
          <span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand-50 text-xl text-ink ring-1 ring-brand-200"><i class="<?= e($c['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
          <span class="flex-1"><span class="block font-extrabold text-ink"><?= e($c['name']) ?></span><span class="block text-xs text-slate-500">From <?= money($c['min_fare']) ?></span></span>
          <i class="fa-solid fa-chevron-right text-slate-300"></i>
        </a>
      <?php endforeach; ?>
    </div>
    <?php
    app_footer('home');
    exit;
}
$chips = ['Tyre puncture', 'Car is not starting', 'Battery down', 'No electricity', 'Water leak', 'Need fitting', 'Service/repair'];
app_header($cat['name'], ['map' => true, 'bare' => true, 'no_topbar' => true]);
?>
<div class="relative h-[44dvh] min-h-[280px]">
  <div id="map" class="map-full"></div>
  <a href="<?= e(url('customer/index.php')) ?>" class="absolute left-4 top-[max(16px,env(safe-area-inset-top))] z-[5] grid h-11 w-11 place-items-center rounded-full bg-white text-ink shadow-lg" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
  <div class="pointer-events-none absolute left-1/2 top-1/2 z-[5] -translate-x-1/2 -translate-y-full text-center">
    <div class="rounded-full bg-ink px-3 py-1 text-xs font-bold text-white shadow">Call here</div>
    <i class="fa-solid fa-location-dot -mt-1 text-5xl text-ink drop-shadow-lg"></i>
  </div>
  <button id="locate" class="absolute bottom-10 right-4 z-[5] grid h-12 w-12 place-items-center rounded-full bg-white text-ink shadow-lg" aria-label="My location"><i class="fa-solid fa-location-crosshairs"></i></button>
</div>
<form id="reqForm" class="sheet -mt-6 px-5 pb-32" enctype="multipart/form-data">
  <div class="sheet-handle"></div>
  <div class="mt-2 flex items-center gap-3">
    <span class="grid h-11 w-11 place-items-center rounded-2xl bg-brand-400 text-ink"><i class="<?= e($cat['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
    <div class="flex-1"><p class="text-xs font-bold uppercase tracking-wider text-slate-400">Service</p><p class="font-extrabold text-ink"><?= e($cat['name']) ?></p></div>
    <a href="?" class="text-sm font-bold text-slate-500">Change</a>
  </div>
  <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
  <?php if ($fav): ?><input type="hidden" name="fav" value="<?= (int)$fav['id'] ?>"><div class="mt-4 rounded-2xl bg-rose-50 p-3 text-sm font-bold text-rose-700 ring-1 ring-rose-200">❤️ Request goes first to <span class="bj-notr"><?= e($fav['name']) ?></span> (your favourite). If they do not come, to the other technicians.</div><?php endif; ?>
  <?php if (($amc = feature_on('amc') ? amc_active_for($me['id'], (int)$cat['id']) : null)): ?><div class="mt-4 rounded-2xl bg-emerald-50 p-3 text-sm font-bold text-emerald-800 ring-1 ring-emerald-200"><i class="fa-solid fa-file-contract"></i> <?= e($amc['name']) ?>: a <?= e((float)$amc['discount_percent']) ?>% discount applies to this order automatically (<?= (int)$amc['visits_total'] - (int)$amc['visits_used'] ?> visits left). Do not use a promo code.</div><?php endif; ?>
  <input type="hidden" name="lat" id="lat"><input type="hidden" name="lng" id="lng">

  <label class="label mt-5" for="address">Location</label>
  <div class="flex items-center gap-2 rounded-2xl border-[1.5px] border-slate-200 bg-white px-3">
    <i class="fa-solid fa-location-dot text-rose-500"></i>
    <input id="address" name="address" class="w-full bg-transparent py-3.5 font-semibold text-ink outline-none" placeholder="Move the map to choose the location" maxlength="300">
  </div>

  <label class="label mt-5" for="problem">What is the problem?</label>
  <div class="no-scrollbar -mx-5 mb-2 flex gap-2 overflow-x-auto px-5">
    <?php foreach ($chips as $ch): ?><button type="button" class="chip flex-none rounded-full bg-slate-100 px-3 py-2 text-xs font-bold text-slate-600"><?= e($ch) ?></button><?php endforeach; ?>
  </div>
  <textarea id="problem" name="problem" rows="2" class="field" maxlength="1000" placeholder="For example: front tyre is punctured, no spare"></textarea>
  <?php if (feature_on('voice')): ?>
  <div id="voiceBox" class="mt-3 flex items-center gap-3 rounded-2xl bg-brand-50 p-3 ring-1 ring-brand-200">
    <button type="button" id="micBtn" class="grid h-12 w-12 flex-none place-items-center rounded-full bg-ink text-lg text-white shadow active:scale-95" aria-label="Say it"><i class="fa-solid fa-microphone"></i></button>
    <div class="min-w-0 flex-1"><p id="micLabel" class="text-sm font-extrabold text-ink">Hard to type? Say it instead</p><p id="micHint" class="text-xs font-semibold text-slate-500">Tap the mic, speak, then tap again (max <?= (int)setting('nf_voice_max_sec', 60) ?> sec)</p><audio id="micPlay" controls class="mt-2 hidden h-9 w-full"></audio></div>
    <button type="button" id="micDel" class="hidden h-9 w-9 flex-none place-items-center rounded-full bg-white text-rose-600" aria-label="Remove voice"><i class="fa-solid fa-trash"></i></button>
  </div>
  <?php endif; ?>
  <label class="mt-3 flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-slate-300 px-4 py-3 text-sm font-semibold text-slate-500">
    <i class="fa-solid fa-camera text-ink"></i><span id="photoName">Add a photo (optional)</span>
    <input type="file" name="photo" accept="image/*" capture="environment" class="hidden" onchange="document.getElementById('photoName').textContent=this.files[0]?this.files[0].name:'Add a photo (optional)'">
  </label>

  <?php if (setting('schedule_enabled', '1') === '1'): $minDt = date('Y-m-d\TH:i', time() + (int)setting('schedule_min_minutes', 60) * 60 + 300); $maxDt = date('Y-m-d\TH:i', time() + (int)setting('schedule_max_days', 7) * 86400); ?>
  <p class="label mt-5">When do you need it?</p>
  <div class="grid grid-cols-2 gap-2 rounded-2xl bg-slate-100 p-1">
    <label class="cursor-pointer"><input type="radio" name="when" value="now" class="peer sr-only" checked><span class="block rounded-xl py-2.5 text-center text-sm font-extrabold text-slate-500 peer-checked:bg-white peer-checked:text-ink peer-checked:shadow"><i class="fa-solid fa-bolt"></i> Now</span></label>
    <label class="cursor-pointer"><input type="radio" name="when" value="later" class="peer sr-only"><span class="block rounded-xl py-2.5 text-center text-sm font-extrabold text-slate-500 peer-checked:bg-white peer-checked:text-ink peer-checked:shadow"><i class="fa-regular fa-calendar"></i> Later</span></label>
  </div>
  <div id="schedBox" class="mt-2 hidden"><input type="datetime-local" name="scheduled_at" id="scheduled_at" class="field" min="<?= e($minDt) ?>" max="<?= e($maxDt) ?>" value="<?= e(date('Y-m-d\TH:00', strtotime('tomorrow 10:00'))) ?>"><p class="mt-1 text-xs text-slate-500">For example "tomorrow at 10 am". The technician will be confirmed in advance and will come on time.</p></div>
  <?php endif; ?>

  <?php if (feature_on('emergency')): ?>
  <label id="emBox" class="mt-5 flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-rose-200 bg-rose-50 p-3">
    <input type="checkbox" name="emergency" value="1" id="emergency" class="h-5 w-5 accent-rose-600">
    <span class="flex-1"><span class="block text-sm font-extrabold text-rose-700">🚨 Emergency: technician in <?= (int)setting('nf_emergency_minutes', 30) ?> minutes</span><span class="block text-xs font-semibold text-rose-600">+<?= money(setting('nf_emergency_fee', 300)) ?> extra charge · to all nearby technicians at once</span></span>
  </label>
  <?php endif; ?>
  <div class="mt-6 rounded-3xl bg-slate-50 p-4 ring-1 ring-slate-100">
    <div class="flex items-center justify-between">
      <p class="label !mb-0">Your price</p>
      <p id="nearInfo" class="text-xs font-bold text-slate-500"><i class="fa-solid fa-spinner fa-spin"></i> Calculating…</p>
    </div>
    <div class="mt-3 flex items-center justify-between gap-3">
      <button type="button" class="step grid h-12 w-12 place-items-center rounded-full bg-white text-xl font-extrabold text-ink shadow" data-step="-10" aria-label="Less">−</button>
      <div class="flex items-baseline gap-1 text-ink"><span class="text-xl font-extrabold">Rs</span><input id="price" name="price" inputmode="numeric" class="w-32 bg-transparent text-center text-4xl font-extrabold outline-none" value="<?= (int)$cat['min_fare'] ?>"></div>
      <button type="button" class="step grid h-12 w-12 place-items-center rounded-full bg-white text-xl font-extrabold text-ink shadow" data-step="10" aria-label="More">+</button>
    </div>
    <p id="fareHint" class="mt-2 text-center text-xs font-semibold text-slate-500"></p>
    <p id="surgeInfo" class="mt-2 hidden rounded-xl bg-amber-100 px-3 py-2 text-center text-xs font-extrabold text-amber-800"></p>
  </div>

  <div class="mt-3 flex items-center gap-2">
    <div class="flex flex-1 items-center gap-2 rounded-2xl border-[1.5px] border-dashed border-slate-300 bg-white px-3"><i class="fa-solid fa-ticket text-ink"></i><input id="promo" name="promo" class="w-full bg-transparent py-3 font-bold uppercase text-ink outline-none" placeholder="Promo code (optional)" maxlength="40"></div>
    <button type="button" id="promoBtn" class="btn btn-light !py-3 text-sm">Apply</button>
  </div>
  <p id="promoInfo" class="mt-1 hidden text-xs font-bold"></p>

  <div class="fixed bottom-0 left-1/2 z-20 w-full max-w-[480px] -translate-x-1/2 bg-white/95 px-5 pb-[max(16px,env(safe-area-inset-bottom))] pt-3 shadow-[0_-8px_24px_-12px_rgba(0,0,0,.2)]">
    <button id="submitBtn" class="btn btn-primary w-full text-lg">Technician dhoondein <i class="fa-solid fa-magnifying-glass"></i></button>
  </div>
</form>
<?php ob_start(); ?>
<script>
(function () {
  var catId = <?= (int)$cat['id'] ?>, est = null, techLayer = null, geoTimer = null, estTimer = null, userTyped = false;
  var start = [24.8607, 67.0011];
  try { var last = JSON.parse(localStorage.getItem('bj_last_pos')); if (last) start = [last.lat, last.lng]; } catch (e) {}
  var map = BJ.map('map', start, 16);
  techLayer = L.layerGroup().addTo(map);
  var priceEl = document.getElementById('price'), hint = document.getElementById('fareHint');

  function onMove() {
    var c = map.getCenter();
    document.getElementById('lat').value = c.lat.toFixed(7);
    document.getElementById('lng').value = c.lng.toFixed(7);
    clearTimeout(geoTimer); clearTimeout(estTimer);
    geoTimer = setTimeout(function () { BJ.reverseGeocode(c.lat, c.lng).then(function (a) { if (a && !userTyped) document.getElementById('address').value = a; }); }, 700);
    estTimer = setTimeout(function () { estimate(c.lat, c.lng); }, 500);
  }
  function estimate(lat, lng) {
    BJ.api('api/fare.php?category_id=' + catId + '&lat=' + lat + '&lng=' + lng).then(function (r) {
      if (!r.ok) { return; }
      var first = !est; est = r;
      if (first || Number(priceEl.value) < r.min_allowed) priceEl.value = r.suggested;
      var si = document.getElementById('surgeInfo');
      if (r.surge > 1 && r.surge_label) { si.textContent = '⚡ ' + r.surge_label + ' · the price is a bit higher right now'; si.classList.remove('hidden'); }
      else if (r.surge_label) { si.textContent = '🕒 ' + r.surge_label + ' · lower price right now'; si.classList.remove('hidden'); }
      else si.classList.add('hidden');
      document.getElementById('nearInfo').innerHTML = r.tech_count
        ? '<i class="fa-solid fa-circle text-[8px] text-emerald-500"></i> ' + r.tech_count + ' technicians nearby · ' + r.nearest_km + ' km'
        : '<i class="fa-solid fa-circle text-[8px] text-amber-500"></i> No technician online nearby right now';
      techLayer.clearLayers();
      r.markers.forEach(function (m) { L.marker([m.lat, m.lng], { icon: BJ.icon('tech', true) }).addTo(techLayer); });
      updateHint();
    });
  }
  function updateHint() {
    if (!est) return;
    var p = Number(priceEl.value) || 0;
    var em = document.getElementById('emergency');
    hint.textContent = p < est.min_allowed ? 'Set at least ' + BJ.money(est.min_allowed)
      : 'Suggested: ' + BJ.money(est.suggested) + ' (Rs ' + est.base_fare + ' + Rs ' + est.per_km + '/km' + (est.city ? ', ' + est.city : '') + ') · Zyada qeemat = jaldi technician' + (em && em.checked ? ' · +' + BJ.money(est.emergency_fee) + ' emergency' : '');
    hint.className = 'mt-2 text-center text-xs font-semibold ' + (p < est.min_allowed ? 'text-rose-600' : 'text-slate-500');
  }
  map.on('moveend', onMove);
  var emEl = document.getElementById('emergency');
  if (emEl) emEl.onchange = function () { updateHint(); var l = document.querySelector('input[name=when][value=later]'); if (l) { l.disabled = emEl.checked; if (emEl.checked) document.querySelector('input[name=when][value=now]').click(); } };
  var voiceBlob = null;
  (function () {
    var btn = document.getElementById('micBtn'); if (!btn) return;
    var rec = null, chunks = [], timer = null, secs = 0, MAX = <?= (int)setting('nf_voice_max_sec', 60) ?>;
    var label = document.getElementById('micLabel'), hint2 = document.getElementById('micHint'), play = document.getElementById('micPlay'), del = document.getElementById('micDel');
    if (!navigator.mediaDevices || !window.MediaRecorder) { document.getElementById('voiceBox').classList.add('hidden'); return; }
    function stop() { if (rec && rec.state === 'recording') rec.stop(); clearInterval(timer); }
    btn.onclick = function () {
      if (rec && rec.state === 'recording') { stop(); return; }
      navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
        chunks = []; secs = 0;
        var type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].filter(function (t) { return MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(t); })[0];
        rec = type ? new MediaRecorder(stream, { mimeType: type }) : new MediaRecorder(stream);
        rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
        rec.onstop = function () {
          stream.getTracks().forEach(function (t) { t.stop(); });
          voiceBlob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' });
          play.src = URL.createObjectURL(voiceBlob); play.classList.remove('hidden'); del.classList.remove('hidden'); del.classList.add('grid');
          btn.className = 'grid h-12 w-12 flex-none place-items-center rounded-full bg-emerald-600 text-lg text-white shadow active:scale-95'; btn.innerHTML = '<i class="fa-solid fa-microphone"></i>';
          label.textContent = '✓ Voice note ready (' + secs + ' sec)'; hint2.textContent = 'Tap the mic to record again';
        };
        rec.start();
        btn.className = 'grid h-12 w-12 flex-none place-items-center rounded-full bg-rose-600 text-lg text-white shadow animate-pulse'; btn.innerHTML = '<i class="fa-solid fa-stop"></i>';
        label.textContent = 'Speak… 0 sec'; hint2.textContent = 'Tap stop when done';
        timer = setInterval(function () { secs++; label.textContent = 'Bolein… ' + secs + ' sec'; if (secs >= MAX) stop(); }, 1000);
      }).catch(function () { BJ.toast('Allow the microphone (phone settings > app > microphone).', 'error'); });
    };
    del.onclick = function () { voiceBlob = null; play.classList.add('hidden'); play.removeAttribute('src'); del.classList.add('hidden'); del.classList.remove('grid'); label.textContent = 'Hard to type? Say it instead'; hint2.textContent = 'Tap the mic, speak, then tap again'; };
  })();
  var promoOk = null;
  document.getElementById('promoBtn').onclick = function () {
    var code = document.getElementById('promo').value.trim(), info = document.getElementById('promoInfo');
    if (!code) return;
    BJ.api('api/customer.php', { action: 'promo', code: code, price: priceEl.value, category_id: catId }).then(function (r) {
      info.classList.remove('hidden');
      if (r.ok) { promoOk = r; info.className = 'mt-1 text-xs font-bold text-emerald-600'; info.textContent = '✓ ' + r.label + ': ' + BJ.money(r.discount) + ' off (paid by BulaoJi)'; }
      else { promoOk = null; info.className = 'mt-1 text-xs font-bold text-rose-600'; info.textContent = r.error; }
    });
  };
  document.querySelectorAll('input[name=when]').forEach(function (r) { r.onchange = function () { var sb = document.getElementById('schedBox'); if (sb) sb.classList.toggle('hidden', !(document.querySelector('input[name=when]:checked').value === 'later')); }; });
  document.getElementById('address').addEventListener('input', function () { userTyped = true; });
  document.querySelectorAll('.step').forEach(function (b) { b.onclick = function () { priceEl.value = Math.max(0, (Number(priceEl.value) || 0) + Number(b.dataset.step)); updateHint(); }; });
  priceEl.addEventListener('input', function () { priceEl.value = priceEl.value.replace(/\D/g, ''); updateHint(); });
  document.querySelectorAll('.chip').forEach(function (c) { c.onclick = function () { var t = document.getElementById('problem'); t.value = (t.value ? t.value + ', ' : '') + c.textContent; }; });
  document.getElementById('locate').onclick = function () { BJ.locateOnce().then(function (p) { userTyped = false; map.setView([p.lat, p.lng], 17); }).catch(function () { BJ.toast('Location not found. Move the map to choose.', 'error'); }); };
  BJ.locateOnce().then(function (p) { map.setView([p.lat, p.lng], 17); localStorage.setItem('bj_last_pos', JSON.stringify(p)); }).catch(function () {});
  onMove();

  document.getElementById('reqForm').addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (est && Number(priceEl.value) < est.min_allowed) { BJ.toast('Set at least ' + BJ.money(est.min_allowed) + '.', 'error'); return; }
    var btn = document.getElementById('submitBtn'); btn.disabled = true; btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sending…';
    var fd = new FormData(this); fd.append('action', 'create');
    if (voiceBlob) fd.append('voice', voiceBlob, 'voice.' + ((voiceBlob.type || '').indexOf('mp4') > -1 ? 'm4a' : ((voiceBlob.type || '').indexOf('ogg') > -1 ? 'ogg' : 'webm')));
    var later = document.querySelector('input[name=when]:checked');
    if (later && later.value === 'later' && !document.getElementById('scheduled_at').value) { BJ.toast('Choose date and time.', 'error'); btn.disabled = false; btn.innerHTML = 'Technician dhoondein <i class="fa-solid fa-magnifying-glass"></i>'; return; }
    BJ.api('api/customer.php', fd).then(function (r) {
      if (r.ok) { location.href = r.redirect; return; }
      BJ.toast(r.error || 'Error', 'error'); btn.disabled = false; btn.innerHTML = 'Technician dhoondein <i class="fa-solid fa-magnifying-glass"></i>';
    });
  });
})();
</script>
<?php app_footer('home', ['no_nav' => true, 'scripts' => ob_get_clean()]); ?>
