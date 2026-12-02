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
<?php [$sm, $sl] = surge_now(24.86, 67.0); $rainOn = setting('surge_rain_on', '0') === '1';
$hr = (int)date('G'); $greet = $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening'); ?>
<div class="bjd-hero mb-4">
  <div style="position:relative;z-index:1">
    <p><?= e(date('l, d M Y')) ?></p>
    <h2><?= e($greet) ?>, <?= e(explode(' ', (string)($me['name'] ?? 'Admin'))[0]) ?> 👋</h2>
    <p class="mt-1"><?= $testing ? 'Testing mode: every request goes to every online technician.' : 'Live mode: requests go to technicians within ' . (int)setting('search_radius_km', 15) . ' km.' ?> <?= $sm > 1 ? 'Surge: ' . e($sl) . '.' : 'Normal fare.' ?></p>
  </div>
  <div class="bjd-pills">
    <?php if ($isSuper): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mode"><input type="hidden" name="mode" value="<?= $testing ? 'live' : 'testing' ?>"><button class="bjd-pill <?= $testing ? 'test' : 'live' ?>" title="Tap to switch"><i class="fa-solid <?= $testing ? 'fa-flask' : 'fa-circle-check' ?>"></i><?= $testing ? 'Testing mode' : 'Live mode' ?> <span style="opacity:.7">· switch</span></button></form>
    <?php else: ?><span class="bjd-pill <?= $testing ? 'test' : 'live' ?>"><i class="fa-solid <?= $testing ? 'fa-flask' : 'fa-circle-check' ?>"></i><?= $testing ? 'Testing mode' : 'Live mode' ?></span><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="rain"><button class="bjd-pill <?= $rainOn ? 'rain' : '' ?>"><i class="fa-solid fa-cloud-rain"></i>Rain fare <?= $rainOn ? 'ON (' . e(setting('surge_rain_multiplier', 1.5)) . 'x)' : 'OFF' ?></button></form>
    <a class="bjd-pill" href="<?= e(url('admin/bookings.php')) ?>"><i class="fa-solid fa-list-check"></i>Orders</a>
    <a class="bjd-pill" href="<?= e(url('admin/app-features.php')) ?>"><i class="fa-solid fa-toggle-on"></i>Features</a>
  </div>
</div>
<?php $kc = [['#eef2ff','#4338ca'], ['#ecfdf5','#059669'], ['#fff7ed','#ea580c'], ['#fdf2f8','#db2777']]; ?>
<div class="bjd-kpis">
  <?php foreach ($kpi as $i => [$label, $val, $icon, $link]): ?>
    <a href="<?= e(url($link)) ?>" class="bjd-kpi"><span class="ic" style="background:<?= $kc[$i][0] ?>;color:<?= $kc[$i][1] ?>"><i class="fa-solid <?= $icon ?>"></i></span><p class="n"><?= number_format($val) ?></p><p class="l"><?= e($label) ?></p></a>
  <?php endforeach; ?>
</div>
<div class="bjd-money mt-4">
  <?php foreach ($money as [$label, $val]): ?><div><p class="l"><?= e($label) ?></p><p class="n"><?= money($val) ?></p></div><?php endforeach; ?>
</div>
<?php $nfOn = array_filter(array_keys(nf_list()), 'feature_on'); $nfB = nf_badges(); $nfL = nf_list();
$todo = [];
if ($pendingTechs) $todo[] = ['fa-user-check', '#eef2ff', '#4338ca', 'Technicians waiting for approval', 'Check documents and approve', count($pendingTechs) . (count($pendingTechs) >= 5 ? '+' : ''), 'admin/technicians.php?status=pending'];
if ($pendingPays) $todo[] = ['fa-money-bill-wave', '#ecfdf5', '#059669', 'Fee payments to approve', 'Technicians sent their fee', count($pendingPays) . (count($pendingPays) >= 5 ? '+' : ''), 'admin/finance.php'];
if ($suspended) $todo[] = ['fa-ban', '#fff1f2', '#e11d48', 'Technicians suspended', 'They did not pay the fee', $suspended, 'admin/finance.php'];
foreach (['warranty' => 'Warranty claims', 'parts' => 'Parts orders', 'fraud' => 'Fraud alerts', 'whatsapp' => 'WhatsApp messages', 'amc' => 'AMC pending', 'paylater' => 'Late instalments'] as $k => $l) {
    if (!empty($nfB[$k]) && isset($nfL[$k])) $todo[] = [$nfL[$k]['icon'], '#fff7ed', '#ea580c', $l, $nfL[$k]['title'], (int)$nfB[$k], $nfL[$k]['page']];
} ?>
<div class="mt-4 grid gap-4 lg:grid-cols-2">
  <?php admin_card_start('Needs your attention'); ?>
    <?php if (!$todo): ?><p class="py-2 text-sm text-slate-500">All clear. Nothing is waiting for you 🎉</p><?php endif; ?>
    <?php foreach ($todo as [$ic, $bg, $fg, $t, $s, $n, $link]): ?><a class="bjd-todo" href="<?= e(url($link)) ?>"><span class="ic" style="background:<?= $bg ?>;color:<?= $fg ?>"><i class="fa-solid <?= e($ic) ?>"></i></span><span class="min-w-0 flex-1"><b><?= e($t) ?></b><small><?= e($s) ?></small></span><span class="cnt"><?= e((string)$n) ?></span></a><?php endforeach; ?>
  <?php admin_card_end(); ?>
  <?php admin_card_start('Features that are ON (' . count($nfOn) . '/' . count($nfL) . ')', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/app-features.php')) . '">Manage</a>'); ?>
    <div class="flex flex-wrap gap-2">
    <?php foreach ($nfL as $k => $f): if (!feature_on($k)) continue; ?><a href="<?= e(url($f['page'])) ?>" class="inline-flex items-center gap-1.5 rounded-full bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 ring-1 ring-slate-200 hover:bg-indigo-50"><i class="fa-<?= !empty($f['brand']) ? 'brands' : 'solid' ?> <?= $f['icon'] ?> text-indigo-500"></i><?= e($f['title']) ?></a><?php endforeach; ?>
    <?php if (!$nfOn): ?><p class="text-sm text-slate-500">No extra feature is ON yet.</p><?php endif; ?>
    </div>
  <?php admin_card_end(); ?>
</div>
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
