<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    nf_save_settings(['nf_target_default' => 'int']);
    redirect('admin/nf-earnings.php');
}
$period = in_array(input('p'), ['today', 'week', 'month'], true) ? input('p') : 'week';
$where = ['today' => 'DATE(b.completed_at) = CURDATE()', 'week' => 'b.completed_at >= CURDATE() - INTERVAL 6 DAY', 'month' => "b.completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"][$period];
$rows = q("SELECT t.id, t.name, t.daily_target, c.name cat, COUNT(b.id) jobs, COALESCE(SUM(b.final_price),0) gross, COALESCE(SUM(b.commission),0) fee,
                  (SELECT COALESCE(SUM(final_price),0) FROM bookings x WHERE x.technician_id = t.id AND x.status = 'completed' AND DATE(x.completed_at) = CURDATE()) today
           FROM technicians t LEFT JOIN categories c ON c.id = t.category_id
           JOIN bookings b ON b.technician_id = t.id AND b.status = 'completed' AND $where
           GROUP BY t.id ORDER BY gross DESC LIMIT 50")->fetchAll();
$demo = !$rows;
if ($demo) {
    $rows = [];
    foreach ([['Imran (AC)', 'AC Service', 9, 21400], ['Naveed (Electrician)', 'Electrician', 12, 14800], ['Kashif (Plumber)', 'Plumber', 10, 9900], ['Shahid (Tyre)', 'Car Puncture & Tyre', 15, 8700], ['Rizwan (Mechanic)', 'Car Mechanic', 6, 7300]] as $i => $d) {
        $rows[] = ['id' => 0, 'name' => $d[0], 'cat' => $d[1], 'jobs' => $d[2], 'gross' => $d[3], 'fee' => $d[3] * 0.1, 'today' => [3800, 2600, 1200, 3100, 900][$i], 'daily_target' => null, 'is_demo' => 1];
    }
}
$total = array_sum(array_column($rows, 'gross'));
$def = (int)setting('nf_target_default', 3000);
admin_header('Technician earnings', 'nf-earnings');
echo nf_admin_bar('earnings');
?>
<div class="mb-4 flex flex-wrap items-center gap-2"><?php foreach (['today' => 'Today', 'week' => '7 days', 'month' => 'This month'] as $k => $l): ?><a href="?p=<?= $k ?>" class="rounded-full px-4 py-2 text-sm font-bold <?= $period === $k ? 'bg-ink text-white' : 'bg-white text-slate-600' ?>"><?= $l ?></a><?php endforeach; ?><span class="ml-auto text-sm font-bold text-slate-500">Total: <?= money($total) ?></span></div>
<?php admin_card_start('Leaderboard'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Technician</th><th>Service</th><th>Jobs</th><th>Earnings</th><th>Platform fee</th><th>Today’s target</th></tr>
<?php foreach ($rows as $i => $r): $tg = (int)($r['daily_target'] ?: $def); $pc = $tg ? min(100, round($r['today'] / $tg * 100)) : 0; ?><tr><td class="font-bold text-slate-400"><?= $i + 1 ?></td><td><?= $r['id'] ? '<a class="font-bold underline" href="' . e(url('admin/technician.php?id=' . $r['id'])) . '">' . e($r['name']) . '</a>' : e($r['name']) ?><?= nf_demo_badge($r) ?></td><td><?= e($r['cat']) ?></td><td><?= (int)$r['jobs'] ?></td><td class="font-extrabold"><?= money($r['gross']) ?></td><td><?= money($r['fee']) ?></td>
<td class="min-w-[180px]"><div class="flex items-center gap-2"><div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full <?= $pc >= 100 ? 'bg-emerald-500' : 'bg-amber-400' ?>" style="width: <?= $pc ?>%"></div></div><span class="text-xs font-bold"><?= money($r['today']) ?> / <?= money($tg) ?></span></div></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Settings');
echo nf_settings_form(['nf_target_default' => ['Daily target (default, Rs)', 'int', 'The technician can also change their own target in the app']]);
?><p class="mt-3 text-xs text-slate-500">"My earnings" screen in the technician app: today / week / month earnings, a day-by-day chart, and a target progress bar (on home too).</p>
<?php admin_card_end(); admin_footer();
