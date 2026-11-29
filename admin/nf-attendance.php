<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $days[] = date('Y-m-d', strtotime("-$i day"));
}
$from = $days[0] . ' 00:00:00';
$rows = q("SELECT s.technician_id, s.is_demo, COALESCE(t.name, s.demo_name) name, DATE(s.started_at) d, MIN(s.started_at) first_on,
                  SUM(TIMESTAMPDIFF(MINUTE, s.started_at, COALESCE(s.ended_at, s.last_ping))) mins
           FROM nf_tech_sessions s LEFT JOIN technicians t ON t.id = s.technician_id
           WHERE s.started_at >= ? GROUP BY s.technician_id, s.is_demo, name, d ORDER BY name", [$from])->fetchAll();
$grid = [];
foreach ($rows as $r) {
    $k = $r['is_demo'] . ':' . $r['technician_id'] . ':' . $r['name'];
    $grid[$k]['name'] = $r['name'];
    $grid[$k]['id'] = (int)$r['technician_id'];
    $grid[$k]['is_demo'] = (int)$r['is_demo'];
    $grid[$k]['d'][$r['d']] = ['m' => (int)$r['mins'], 'first' => $r['first_on']];
}
foreach ($grid as &$g) {
    $g['total'] = array_sum(array_column($g['d'], 'm'));
    $g['present'] = count(array_filter($g['d'], static fn($x) => $x['m'] >= 30));
}
unset($g);
uasort($grid, static fn($a, $b) => $b['total'] <=> $a['total']);
$onlineNow = (int)q_val('SELECT COUNT(*) FROM nf_tech_sessions WHERE ended_at IS NULL AND is_demo = 0 AND last_ping > NOW() - INTERVAL 15 MINUTE');
admin_header('Attendance + online hours', 'nf-attendance');
echo nf_admin_bar('attendance');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3"><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Online now</p><p class="mt-1 text-3xl font-extrabold text-emerald-600"><?= $onlineNow ?></p></div><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Technicians (7 days)</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= count($grid) ?></p></div><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Total online hours (7 days)</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= e(hours_label(array_sum(array_column($grid, 'total')))) ?></p></div></div>
<?php admin_card_start('Last 7 days'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Technician</th><?php foreach ($days as $d): ?><th class="text-center"><?= e(date('D d', strtotime($d))) ?></th><?php endforeach; ?><th>Attendance</th><th>Total</th></tr>
<?php foreach ($grid as $g): ?><tr><td class="whitespace-nowrap"><?= $g['id'] ? '<a class="font-bold underline" href="' . e(url('admin/technician.php?id=' . $g['id'])) . '">' . e($g['name']) . '</a>' : e($g['name']) ?><?= nf_demo_badge($g) ?></td>
<?php foreach ($days as $d): $c = $g['d'][$d] ?? null; ?><td class="text-center text-xs"><?php if ($c): ?><span class="inline-block rounded-lg px-2 py-1 font-bold <?= $c['m'] >= 360 ? 'bg-emerald-100 text-emerald-800' : ($c['m'] >= 120 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') ?>" title="First online <?= e(date('h:i A', strtotime($c['first']))) ?>"><?= e(hours_label($c['m'])) ?></span><?php else: ?><span class="text-slate-300">—</span><?php endif; ?></td><?php endforeach; ?>
<td class="font-bold"><?= $g['present'] ?>/7</td><td class="font-extrabold"><?= e(hours_label($g['total'])) ?></td></tr><?php endforeach; ?>
<?php if (!$grid): ?><tr><td colspan="10" class="text-slate-400">No records yet. After the feature is ON, technicians going online/offline is recorded here.</td></tr><?php endif; ?>
</table></div>
<p class="mt-3 text-xs text-slate-500">Attendance = a day with at least 30 minutes online. Colours: green 6+ hours, yellow 2+ hours. Technicians also see their hours on the "My earnings" screen.</p>
<?php admin_card_end(); admin_footer();
