<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (fr_admin_city() !== null) {
    require BJ_CORE . '/franchise-dashboard.php';
    exit;
}
$isSuper = (int)q_val("SELECT MIN(id) FROM users WHERE role = 'admin'") === $me['id'];
if (is_post()) {
    csrf_check();
    if (input('action') === 'mode' && $isSuper) {
        set_setting('app_mode', input('mode') === 'testing' ? 'testing' : 'live');
        flash('ok', input('mode') === 'testing' ? 'Testing mode ON: every request goes to every online technician.' : 'Live mode ON: requests only to nearby technicians.');
    } elseif (input('action') === 'rain') {
        set_setting('surge_rain_on', setting('surge_rain_on', '0') === '1' ? '0' : '1');
        flash('ok', setting('surge_rain_on') === '1' ? 'Rain mode ON (' . setting('surge_rain_multiplier', 1.5) . 'x).' : 'Rain mode OFF.');
    }
    redirect('admin/index.php');
}
$stat = static fn(string $sql, array $p = []) => q_val($sql, $p) ?? 0;
$kpi = [
    ['Today’s orders', (int)$stat("SELECT COUNT(*) FROM bookings WHERE DATE(created_at) = CURDATE()"), 'fa-list-check', 'admin/bookings.php'],
    ['Live orders', (int)$stat("SELECT COUNT(*) FROM bookings WHERE status IN ('searching','accepted','arrived','in_progress')"), 'fa-route', 'admin/live-map.php'],
    ['Online technicians', (int)$stat("SELECT COUNT(*) FROM technicians WHERE is_online = 1 AND last_seen_at > NOW() - INTERVAL 10 MINUTE"), 'fa-signal', 'admin/live-map.php'],
    ['Customers', (int)$stat("SELECT COUNT(*) FROM users WHERE role = 'customer'"), 'fa-users', 'admin/customers.php'],
];
$money = [
    ['GMV today', $stat("SELECT COALESCE(SUM(final_price),0) FROM bookings WHERE status = 'completed' AND DATE(completed_at) = CURDATE()")],
    ['Commission today', $stat("SELECT COALESCE(SUM(commission),0) FROM bookings WHERE status = 'completed' AND DATE(completed_at) = CURDATE()")],
    ['Commission this month', $stat("SELECT COALESCE(SUM(commission),0) FROM bookings WHERE status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")],
    ['Fee due (all techs)', $stat("SELECT COALESCE(SUM(CASE WHEN type='commission' THEN amount ELSE -amount END),0) FROM fee_ledger")],
];
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime("-$i day"))] = 0.0;
}
foreach (q("SELECT DATE(completed_at) d, SUM(commission) c FROM bookings WHERE status = 'completed' AND completed_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d")->fetchAll() as $r) {
    $days[$r['d']] = (float)$r['c'];
}
$max = max(1, max($days));
$pendingTechs = q("SELECT t.id, t.name, t.phone, t.created_at, c.name AS cat FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.status = 'pending' ORDER BY t.id DESC LIMIT 5")->fetchAll();
$pendingPays = q("SELECT p.*, t.name FROM fee_payments p JOIN technicians t ON t.id = p.technician_id WHERE p.status = 'pending' ORDER BY p.id DESC LIMIT 5")->fetchAll();
$recent = q("SELECT b.id, b.status, b.created_at, COALESCE(b.final_price, b.customer_price) price, u.name cust, t.name tech, c.name cat FROM bookings b LEFT JOIN users u ON u.id=b.customer_id LEFT JOIN technicians t ON t.id=b.technician_id LEFT JOIN categories c ON c.id=b.category_id ORDER BY b.id DESC LIMIT 8")->fetchAll();
$suspended = (int)$stat('SELECT COUNT(*) FROM technicians WHERE fee_suspended = 1');
$openSos = q("SELECT * FROM sos_alerts WHERE status = 'open' ORDER BY id DESC LIMIT 3")->fetchAll();
$testing = bj_testing_mode();
admin_header('Dashboard', 'dashboard');
?>
<?php foreach ($openSos as $s): ?>
  <a href="<?= e(url('admin/sos.php')) ?>" class="mb-3 flex items-center gap-3 rounded-2xl bg-rose-600 p-4 font-extrabold text-white shadow-lg"><i class="fa-solid fa-triangle-exclamation text-2xl"></i><span class="flex-1">SOS! <?= e(ucfirst($s['user_type'])) ?> #<?= (int)$s['user_id'] ?><?= $s['booking_id'] ? ' · order #' . (int)$s['booking_id'] : '' ?> · <?= e(time_ago($s['created_at'])) ?></span><span class="rounded-xl bg-white px-3 py-1.5 text-sm text-rose-700">View</span></a>
<?php endforeach; ?>
<div class="mb-4 grid gap-4 lg:grid-cols-2">
  <div class="rounded-2xl border-2 <?= $testing ? 'border-amber-400 bg-amber-50' : 'border-emerald-400 bg-emerald-50' ?> p-5">
    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">App mode</p>
    <p class="mt-1 text-xl font-extrabold text-ink"><?= $testing ? '🧪 Testing mode' : '✅ Live mode' ?></p>
    <p class="mt-1 text-sm text-slate-600"><?= $testing ? 'Every request goes to every online technician (any city, any service). The OTP shows on screen if SMS is not set up.' : 'Requests go only to technicians nearby (' . (int)setting('search_radius_km', 15) . ' km) for the same service.' ?></p>
    <?php if ($isSuper): ?><form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="mode"><input type="hidden" name="mode" value="<?= $testing ? 'live' : 'testing' ?>"><button class="btn <?= $testing ? 'btn-green' : 'btn-dark' ?> !py-2"><?= $testing ? 'Turn on live mode' : 'Turn on testing mode' ?></button></form><?php endif; ?>
  </div>
  <div class="rounded-2xl border-2 <?= setting('surge_rain_on', '0') === '1' ? 'border-sky-400 bg-sky-50' : 'border-slate-200 bg-white' ?> p-5">
    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Surge pricing</p>
    <?php [$sm, $sl] = surge_now(24.86, 67.0); ?>
    <p class="mt-1 text-xl font-extrabold text-ink"><?= $sm > 1 ? '⚡ ' . e($sl) : 'Normal fare (1x)' ?></p>
    <p class="mt-1 text-sm text-slate-600">Night <?= (int)setting('surge_night_start', 23) ?>:00 to <?= (int)setting('surge_night_end', 6) ?>:00 <?= e(setting('surge_night_multiplier', 1.2)) ?>x. In rain <?= e(setting('surge_rain_multiplier', 1.5)) ?>x.</p>
    <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="action" value="rain"><button class="btn btn-light !py-2"><i class="fa-solid fa-cloud-rain"></i> Rain mode <?= setting('surge_rain_on', '0') === '1' ? 'OFF' : 'ON' ?> </button></form>
  </div>
</div>
<?php $nfOn = array_filter(array_keys(nf_list()), 'feature_on'); $nfB = nf_badges(); $nfL = nf_list(); ?>
<div class="mb-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-extrabold text-ink"><i class="fa-solid fa-wand-magic-sparkles text-brand-500"></i> New Features: <?= count($nfOn) ?>/<?= count($nfL) ?> live</p><a href="<?= e(url('admin/app-features.php')) ?>" class="btn btn-light !py-1.5 text-sm">Turn on/off</a></div>
  <div class="mt-3 flex flex-wrap gap-2">
    <?php foreach ($nfL as $k => $f): if (!feature_on($k)) continue; ?><a href="<?= e(url($f['page'])) ?>" class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 ring-1 ring-emerald-200"><i class="fa-<?= !empty($f['brand']) ? 'brands' : 'solid' ?> <?= $f['icon'] ?>"></i><?= e($f['title']) ?><?php if (!empty($nfB[$k])): ?><span class="rounded-full bg-rose-500 px-1.5 text-white"><?= (int)$nfB[$k] ?></span><?php endif; ?></a><?php endforeach; ?>
    <?php if (!$nfOn): ?><p class="text-sm text-slate-500">No new feature is ON yet. Turn on whatever you want with "Turn on/off".</p><?php endif; ?>
  </div>
  <?php $alerts = array_filter([
      'warranty' => [$nfB['warranty'] ?? 0, 'warranty claims'], 'parts' => [$nfB['parts'] ?? 0, 'parts orders'], 'fraud' => [$nfB['fraud'] ?? 0, 'fraud alerts'],
      'whatsapp' => [$nfB['whatsapp'] ?? 0, 'WhatsApp messages'], 'amc' => [$nfB['amc'] ?? 0, 'AMC pending'], 'paylater' => [$nfB['paylater'] ?? 0, 'late qistein'],
  ], static fn($x) => $x[0] > 0); if ($alerts): ?>
  <div class="mt-3 grid grid-cols-3 gap-2 xl:grid-cols-6"><?php foreach ($alerts as $k => [$n, $l]): ?><a href="<?= e(url($nfL[$k]['page'])) ?>" class="rounded-xl bg-rose-50 p-3 text-center ring-1 ring-rose-200"><p class="text-2xl font-extrabold text-rose-700"><?= (int)$n ?></p><p class="text-[11px] font-bold uppercase text-rose-600"><?= e($l) ?></p></a><?php endforeach; ?></div>
  <?php endif; ?>
</div>
<div class="bj-stats grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?php foreach ($kpi as [$label, $val, $icon, $link]): ?>
    <a href="<?= e(url($link)) ?>" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:shadow-md"><div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-slate-500"><?= e($label) ?></p><i class="fa-solid <?= $icon ?> text-slate-400"></i></div><p class="mt-2 text-3xl font-extrabold text-ink"><?= number_format($val) ?></p></a>
  <?php endforeach; ?>
</div>
<div class="bj-stats mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?php foreach ($money as [$label, $val]): ?>
    <div class="rounded-2xl bg-ink p-5 text-white"><p class="text-xs font-bold uppercase tracking-wider text-brand-300"><?= e($label) ?></p><p class="mt-2 text-2xl font-extrabold"><?= money($val) ?></p></div>
  <?php endforeach; ?>
</div>
<?php if ($suspended): ?><a href="<?= e(url('admin/finance.php')) ?>" class="mt-4 block rounded-2xl bg-rose-50 p-4 text-sm font-bold text-rose-700 ring-1 ring-rose-200"><i class="fa-solid fa-ban mr-1"></i> <?= $suspended ?> technicians suspended for not paying the fee →</a><?php endif; ?>

<div class="mt-6 grid gap-6 xl:grid-cols-[1.6fr_1fr]">
  <?php admin_card_start('Platform commission, last 14 days'); ?>
    <div class="flex h-48 items-end gap-[2px]" role="img" aria-label="Daily commission bar chart">
      <?php foreach ($days as $d => $v): ?>
        <div class="group relative flex h-full flex-1 flex-col justify-end">
          <div class="rounded-t bg-ink/85 transition group-hover:bg-brand-500" style="height: <?= max(1, round($v / $max * 100)) ?>%"></div>
          <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded-lg bg-slate-900 px-2 py-1 text-xs font-bold text-white group-hover:block"><?= e(date('d M', strtotime($d))) ?>: <?= money($v) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="mt-2 flex justify-between text-[11px] font-semibold text-slate-400"><span><?= e(date('d M', strtotime(array_key_first($days)))) ?></span><span>Today</span></div>
    <details class="mt-3 text-sm"><summary class="cursor-pointer font-semibold text-slate-500">Table view</summary><table class="tbl mt-2"><?php foreach ($days as $d => $v): ?><tr><td><?= e($d) ?></td><td><?= money($v) ?></td></tr><?php endforeach; ?></table></details>
  <?php admin_card_end(); ?>
  <div>
    <?php admin_card_start('Waiting for verification', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/technicians.php?status=pending')) . '">All</a>'); ?>
      <?php if (!$pendingTechs): ?><p class="text-sm text-slate-400">Nothing pending 🎉</p><?php endif; ?>
      <?php foreach ($pendingTechs as $t): ?><a href="<?= e(url('admin/technician.php?id=' . $t['id'])) ?>" class="flex items-center justify-between border-b border-slate-50 py-2 text-sm last:border-0"><span><b><?= e($t['name']) ?></b><br><span class="text-xs text-slate-500"><?= e($t['cat']) ?> · <?= e($t['phone']) ?></span></span><span class="btn btn-primary !px-3 !py-1.5 text-xs">Review</span></a><?php endforeach; ?>
    <?php admin_card_end(); ?>
    <?php admin_card_start('Approve fee payments', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/finance.php')) . '">Finance</a>'); ?>
      <?php if (!$pendingPays): ?><p class="text-sm text-slate-400">No pending payments</p><?php endif; ?>
      <?php foreach ($pendingPays as $p): ?><div class="flex items-center justify-between border-b border-slate-50 py-2 text-sm last:border-0"><span><b><?= e($p['name']) ?></b><br><span class="text-xs text-slate-500"><?= e($p['method']) ?> · <?= e($p['reference']) ?></span></span><b><?= money($p['amount']) ?></b></div><?php endforeach; ?>
    <?php admin_card_end(); ?>
  </div>
</div>
<?php admin_card_start('Recent orders', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/bookings.php')) . '">All orders</a>'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Service</th><th>Customer</th><th>Technician</th><th>Price</th><th>Status</th><th>Time</th></tr>
<?php foreach ($recent as $r): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/booking.php?id=' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td><?= e($r['cat']) ?></td><td><?= e($r['cust']) ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= money($r['price']) ?></td><td><?= status_badge($r['status']) ?></td><td class="text-slate-500"><?= e(time_ago($r['created_at'])) ?></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_footer();
