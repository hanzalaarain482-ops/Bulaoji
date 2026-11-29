<?php
/** Dashboard for a city admin (included by admin/index.php). Only this city's numbers. */
$cid = (int)fr_admin_city();
$city = fr_cities()[$cid] ?? ['name' => 'Your city'];
$v = static fn(string $sql, array $p = []) => q_val($sql, array_merge($p, [$cid])) ?? 0;
$kpi = [
    ['Today’s orders', (int)$v("SELECT COUNT(*) FROM bookings WHERE DATE(created_at) = CURDATE() AND city_id = ?"), 'fa-list-check', 'admin/bookings.php'],
    ['Live orders', (int)$v("SELECT COUNT(*) FROM bookings WHERE status IN ('searching','accepted','arrived','in_progress') AND city_id = ?"), 'fa-route', 'admin/live-map.php'],
    ['Online technicians', (int)$v("SELECT COUNT(*) FROM technicians WHERE is_online = 1 AND last_seen_at > NOW() - INTERVAL 10 MINUTE AND city_id = ?"), 'fa-signal', 'admin/live-map.php'],
    ['Approved technicians', (int)$v("SELECT COUNT(*) FROM technicians WHERE status = 'approved' AND city_id = ?"), 'fa-screwdriver-wrench', 'admin/technicians.php?status=approved'],
    ['Customers', (int)$v("SELECT COUNT(*) FROM users u WHERE u.role = 'customer' AND u.city_id = ?"), 'fa-users', 'admin/customers.php'],
    ['Completed this month', (int)$v("SELECT COUNT(*) FROM bookings WHERE status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND city_id = ?"), 'fa-circle-check', 'admin/bookings.php?status=completed'],
];
$gmv = $v("SELECT COALESCE(SUM(final_price),0) FROM bookings WHERE status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') AND city_id = ?");
$queue = q("SELECT t.id, t.name, t.phone, t.created_at, t.verify_stage, t.status, c.name cat FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.status = 'pending' AND t.city_id = ? ORDER BY t.id DESC LIMIT 10", [$cid])->fetchAll();
$recent = q("SELECT b.id, b.status, b.created_at, COALESCE(b.final_price, b.customer_price) price, u.name cust, t.name tech, c.name cat FROM bookings b LEFT JOIN users u ON u.id=b.customer_id LEFT JOIN technicians t ON t.id=b.technician_id LEFT JOIN categories c ON c.id=b.category_id WHERE b.city_id = ? ORDER BY b.id DESC LIMIT 10", [$cid])->fetchAll();
admin_header('Dashboard', 'dashboard');
?>
<div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-ink p-5 text-white">
  <span class="grid h-12 w-12 place-items-center rounded-xl bg-brand-400 text-xl text-ink"><i class="fa-solid fa-building-flag"></i></span>
  <div class="min-w-0 flex-1"><p class="text-xs font-bold uppercase tracking-wider text-brand-300">City admin</p><p class="text-2xl font-extrabold"><?= e($city['name']) ?> franchise</p><p class="text-sm text-slate-300">You see only <?= e($city['name']) ?> orders, technicians and customers.</p></div>
  <div class="rounded-xl bg-white/10 px-4 py-2 text-right"><p class="text-[11px] font-bold uppercase text-brand-300">Earnings this month</p><p class="text-xl font-extrabold"><?= money($gmv) ?></p></div>
</div>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
  <?php foreach ($kpi as [$label, $val, $icon, $link]): ?>
    <a href="<?= e(url($link)) ?>" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm hover:shadow-md"><div class="flex items-center justify-between"><p class="text-xs font-bold uppercase tracking-wider text-slate-500"><?= e($label) ?></p><i class="fa-solid <?= $icon ?> text-slate-400"></i></div><p class="mt-2 text-3xl font-extrabold text-ink"><?= number_format($val) ?></p></a>
  <?php endforeach; ?>
</div>
<div class="mt-6 grid gap-6 xl:grid-cols-2">
  <?php admin_card_start('Technicians waiting (' . count($queue) . ')', tv_on() ? '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/verification.php')) . '">Verification</a>' : ''); ?>
    <div class="divide-y divide-slate-100">
    <?php foreach ($queue as $t): ?>
      <a href="<?= e(url('admin/technician.php?id=' . $t['id'])) ?>" class="flex flex-wrap items-center gap-3 py-3">
        <span class="grid h-10 w-10 place-items-center rounded-full bg-amber-100 font-extrabold text-amber-800"><?= e(mb_substr($t['name'], 0, 1)) ?></span>
        <span class="min-w-0 flex-1"><span class="block font-bold text-ink"><?= e($t['name']) ?></span><span class="block text-xs text-slate-500"><?= e($t['cat']) ?> · <?= e($t['phone']) ?> · <?= e(time_ago($t['created_at'])) ?></span></span>
        <?php if (tv_on()): ?><span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800"><?= e(TV_STAGES[tv_stage($t)][0]) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
    <?php if (!$queue): ?><p class="py-4 text-sm text-slate-400">Nobody is waiting.</p><?php endif; ?>
    </div>
  <?php admin_card_end(); ?>
  <?php admin_card_start('Recent orders', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/bookings.php')) . '">All</a>'); ?>
    <div class="overflow-x-auto"><table class="tbl whitespace-nowrap"><tr><th>#</th><th>Service</th><th>Customer</th><th>Technician</th><th>Price</th><th>Status</th></tr>
    <?php foreach ($recent as $r): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/booking.php?id=' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td><?= e($r['cat']) ?></td><td><?= e($r['cust']) ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= money($r['price']) ?></td><td><?= status_badge($r['status']) ?></td></tr><?php endforeach; ?>
    </table></div>
    <?php if (!$recent): ?><p class="py-4 text-sm text-slate-400">No orders yet in <?= e($city['name']) ?>.</p><?php endif; ?>
  <?php admin_card_end(); ?>
</div>
<?php admin_footer();
