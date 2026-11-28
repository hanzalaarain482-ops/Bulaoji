<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$open = customer_open_booking($me['id']);
$cats = q("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$promos = q("SELECT * FROM promotions WHERE status = 'active' AND image IS NOT NULL ORDER BY id DESC LIMIT 5")->fetchAll();
$recent = q("SELECT b.id, b.status, b.created_at, b.final_price, b.customer_price, c.name AS category_name, c.icon FROM bookings b LEFT JOIN categories c ON c.id = b.category_id WHERE b.customer_id = ? ORDER BY b.id DESC LIMIT 3", [$me['id']])->fetchAll();
$first = explode(' ', $me['name'])[0];
$upcoming = q("SELECT b.id, b.status, b.scheduled_at, c.name AS category_name FROM bookings b LEFT JOIN categories c ON c.id = b.category_id WHERE b.customer_id = ? AND b.scheduled_at IS NOT NULL AND b.status IN ('searching','booked') ORDER BY b.scheduled_at LIMIT 3", [$me['id']])->fetchAll();
$wallet = wallet_balance('customer', $me['id']);
app_header('Home', ['map' => true, 'bare' => true]);
?>
<div class="relative h-[38dvh] min-h-[240px]">
  <div id="map" class="map-full"></div>
  <button id="locate" class="absolute bottom-10 right-4 z-[5] grid h-12 w-12 place-items-center rounded-full bg-white text-ink shadow-lg" aria-label="My location"><i class="fa-solid fa-location-crosshairs"></i></button>
</div>
<div class="sheet -mt-6 min-h-[62dvh] px-5 pb-28">
  <div class="sheet-handle"></div>
  <?php bj_flashes(); ?>
  <?php if ($open): ?>
    <a href="<?= e(url('customer/ride.php?id=' . $open['id'])) ?>" class="mb-5 mt-2 flex items-center gap-4 rounded-3xl bg-ink p-4 text-white shadow-lg bj-in">
      <span class="relative grid h-12 w-12 place-items-center rounded-2xl bg-brand-400 text-ink"><i class="fa-solid fa-route"></i></span>
      <span class="flex-1"><span class="block text-xs font-bold uppercase tracking-wider text-brand-300">Aap ka order chal raha hai</span><span class="block font-extrabold"><?= e(booking_status_label($open['status'])[0]) ?></span></span>
      <i class="fa-solid fa-chevron-right"></i>
    </a>
  <?php endif; ?>
  <?php foreach ($upcoming as $u): ?>
    <a href="<?= e(url('customer/ride.php?id=' . $u['id'])) ?>" class="mb-3 mt-2 flex items-center gap-3 rounded-2xl bg-sky-50 p-3 ring-1 ring-sky-200">
      <span class="grid h-10 w-10 place-items-center rounded-xl bg-sky-500 text-white"><i class="fa-regular fa-calendar"></i></span>
      <span class="flex-1"><span class="block text-sm font-extrabold text-ink"><?= e($u['category_name']) ?> · <?= e(schedule_label($u['scheduled_at'])) ?></span><span class="block text-xs font-bold text-sky-700"><?= $u['status'] === 'booked' ? 'Technician confirm' : 'Offers ka intezar' ?></span></span>
      <i class="fa-solid fa-chevron-right text-sky-400"></i>
    </a>
  <?php endforeach; ?>
  <div class="mt-3 flex items-start justify-between gap-3">
    <div><h2 class="text-2xl font-extrabold text-ink">Salam, <?= e($first) ?> 👋</h2></div>
    <a href="<?= e(url('customer/wallet.php')) ?>" class="flex items-center gap-2 rounded-full bg-ink px-3 py-1.5 text-xs font-extrabold text-white"><i class="fa-solid fa-wallet text-brand-400"></i><?= money($wallet) ?></a>
  </div>
  <p class="text-slate-500">Aaj aap ko kya chahiye?</p>

  <div class="mt-5 grid grid-cols-4 gap-3">
    <?php foreach ($cats as $c): ?>
      <a href="<?= e(url('customer/request.php?cat=' . $c['id'])) ?>" class="group flex flex-col items-center gap-2 text-center">
        <span class="grid h-16 w-16 place-items-center rounded-2xl bg-brand-50 text-2xl text-ink ring-1 ring-brand-200 transition group-active:scale-95"><i class="<?= e($c['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
        <span class="text-[11px] font-bold leading-tight text-slate-700"><?= e($c['name']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <a href="<?= e(url('customer/request.php')) ?>" class="mt-6 flex items-center gap-3 rounded-2xl bg-slate-100 px-4 py-4 text-slate-500">
    <i class="fa-solid fa-magnifying-glass text-ink"></i><span class="font-semibold">Kya masla hai? Request daalein…</span>
  </a>

  <?php if ($promos): ?>
    <div class="no-scrollbar -mx-5 mt-6 flex snap-x gap-3 overflow-x-auto px-5">
      <?php foreach ($promos as $p): ?>
        <img src="<?= e(upload_url($p['image'])) ?>" alt="<?= e($p['title']) ?>" class="h-32 w-[85%] flex-none snap-center rounded-3xl object-cover shadow">
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="mt-6 overflow-hidden rounded-3xl bg-gradient-to-br from-ink to-ink-800 p-5 text-white">
      <p class="text-xs font-bold uppercase tracking-widest text-brand-300">Apni qeemat, apni marzi</p>
      <p class="mt-1 text-lg font-extrabold">Technician ka offer pasand nahi? Apna offer bhejein!</p>
    </div>
  <?php endif; ?>

  <?php if ($recent): ?>
    <div class="mt-7 flex items-center justify-between"><h3 class="font-extrabold text-ink">Recent orders</h3><a class="text-sm font-bold text-slate-500" href="<?= e(url('customer/history.php')) ?>">Sab dekhein</a></div>
    <div class="mt-3 space-y-2">
      <?php foreach ($recent as $r): $link = in_array($r['status'], ['searching', 'booked', 'accepted', 'arrived', 'in_progress'], true) ? 'customer/ride.php?id=' : 'customer/order.php?id='; ?>
        <a href="<?= e(url($link . $r['id'])) ?>" class="flex items-center gap-3 rounded-2xl border border-slate-100 bg-white p-3">
          <span class="grid h-11 w-11 place-items-center rounded-xl bg-slate-100 text-ink"><i class="<?= e($r['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
          <span class="flex-1"><span class="block text-sm font-bold"><?= e($r['category_name']) ?></span><span class="block text-xs text-slate-500"><?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></span></span>
          <span class="text-right"><span class="block text-sm font-extrabold"><?= money($r['final_price'] ?? $r['customer_price']) ?></span><?= status_badge($r['status']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php ob_start(); ?>
<script>
(function () {
  var center = [24.8607, 67.0011];
  var map = BJ.map('map', center, 13), me = null;
  function show(p) {
    if (me) me.setLatLng([p.lat, p.lng]); else me = L.marker([p.lat, p.lng], { icon: BJ.icon('dot') }).addTo(map);
    map.setView([p.lat, p.lng], 15);
    localStorage.setItem('bj_last_pos', JSON.stringify(p));
  }
  try { var last = JSON.parse(localStorage.getItem('bj_last_pos')); if (last) show(last); } catch (e) {}
  function locate() { BJ.locateOnce().then(show).catch(function () { BJ.toast('Location on karein taa ke qareeb ke technician dikh sakein.', 'error'); }); }
  document.getElementById('locate').onclick = locate;
  locate();
})();
</script>
<?php app_footer('home', ['scripts' => ob_get_clean()]); ?>
