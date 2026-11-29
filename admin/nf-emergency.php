<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    nf_save_settings(['nf_emergency_fee' => 'int', 'nf_emergency_minutes' => 'int']);
    redirect('admin/nf-emergency.php');
}
$mins = (int)setting('nf_emergency_minutes', 30);
$rows = q("SELECT b.*, u.name cust, t.name tech, c.name cat, TIMESTAMPDIFF(MINUTE, b.created_at, b.arrived_at) reach FROM bookings b LEFT JOIN users u ON u.id = b.customer_id LEFT JOIN technicians t ON t.id = b.technician_id LEFT JOIN categories c ON c.id = b.category_id WHERE b.is_emergency = 1 ORDER BY b.id DESC LIMIT 60")->fetchAll();
$st = q_one("SELECT COUNT(*) n, SUM(status = 'completed') done, COALESCE(SUM(CASE WHEN status = 'completed' THEN emergency_fee END),0) fees, SUM(arrived_at IS NOT NULL AND TIMESTAMPDIFF(MINUTE, created_at, arrived_at) <= ?) ontime, SUM(arrived_at IS NOT NULL) arrived FROM bookings WHERE is_emergency = 1", [$mins]);
$demo = !$rows;
if ($demo) {
    $rows = [
        ['id' => 0, 'cust' => 'Sana Khan', 'tech' => 'Naveed (Electrician)', 'cat' => 'Electrician', 'customer_price' => 1100, 'final_price' => 1100, 'emergency_fee' => 300, 'reach' => 22, 'status' => 'completed', 'created_at' => date('Y-m-d H:i:s', time() - 7200), 'is_demo' => 1],
        ['id' => 0, 'cust' => 'Bilal Hussain', 'tech' => 'Shahid (Tyre)', 'cat' => 'Car Puncture & Tyre', 'customer_price' => 900, 'final_price' => 950, 'emergency_fee' => 300, 'reach' => 34, 'status' => 'completed', 'created_at' => date('Y-m-d H:i:s', time() - 86400), 'is_demo' => 1],
        ['id' => 0, 'cust' => 'Hamza Ali', 'tech' => null, 'cat' => 'Plumber', 'customer_price' => 800, 'final_price' => null, 'emergency_fee' => 300, 'reach' => null, 'status' => 'searching', 'created_at' => date('Y-m-d H:i:s', time() - 300), 'is_demo' => 1],
    ];
}
admin_header('Emergency orders', 'nf-emergency');
echo nf_admin_bar('emergency');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-4">
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Emergency orders</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= (int)$st['n'] ?></p></div>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Mukammal</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= (int)$st['done'] ?></p></div>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500"><?= $mins ?> min mein pohanche</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= $st['arrived'] ? round($st['ontime'] / $st['arrived'] * 100) . '%' : '—' ?></p></div>
  <div class="rounded-2xl bg-ink p-5 text-white"><p class="text-xs font-bold uppercase text-brand-300">Emergency fee (kul)</p><p class="mt-1 text-2xl font-extrabold"><?= money($st['fees']) ?></p></div>
</div>
<?php admin_card_start('Settings');
echo nf_settings_form(['nf_emergency_fee' => ['Emergency extra charge (Rs)', 'int', 'Customer ki qeemat mein jud jata hai, technician ko milta hai'], 'nf_emergency_minutes' => ['Waada (minute mein pohanchna)', 'int', 'Customer ko dikhaya jata hai']]);
admin_card_end(); admin_card_start('Emergency orders'); ?>
<p class="mb-3 text-sm text-slate-500">Emergency request level ka intezar kiye baghair <b>sab qareeb ke technicians</b> ko foran jati hai aur un ki list mein sab se upar laal nishan ke saath dikhti hai.</p>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Customer</th><th>Technician</th><th>Service</th><th>Qeemat (fee)</th><th>Pohanchne mein</th><th>Status</th><th>Waqt</th></tr>
<?php foreach ($rows as $r): ?><tr><td><?= $r['id'] ? '<a class="font-bold underline" href="' . e(url('admin/booking.php?id=' . $r['id'])) . '">#' . (int)$r['id'] . '</a>' : '—' ?></td><td><?= e($r['cust']) ?><?= nf_demo_badge($r) ?></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= e($r['cat']) ?></td><td><?= money($r['final_price'] ?? $r['customer_price']) ?> <span class="text-xs text-rose-600">(+<?= money($r['emergency_fee']) ?>)</span></td>
<td><?= $r['reach'] !== null ? '<span class="font-bold ' . ((int)$r['reach'] <= $mins ? 'text-emerald-600' : 'text-rose-600') . '">' . (int)$r['reach'] . ' min</span>' : '—' ?></td><td><?= status_badge($r['status']) ?></td><td class="text-xs text-slate-500"><?= e(time_ago($r['created_at'])) ?></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_footer();
