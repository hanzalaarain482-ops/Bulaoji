<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$days = in_array(input_int('days', 30), [1, 7, 30, 90, 365], true) ? input_int('days', 30) : 30;
$cat = input_int('cat');
$status = input('s') === 'done' ? 'done' : 'all';
$params = [$days];
$sql = "SELECT ROUND(customer_lat, 2) la, ROUND(customer_lng, 2) ln, COUNT(*) n, SUM(status = 'completed') done, SUM(status = 'expired') missed, COALESCE(SUM(CASE WHEN status = 'completed' THEN final_price END),0) gmv,
               SUBSTRING_INDEX(MIN(customer_address), ',', 2) area
        FROM bookings WHERE customer_lat IS NOT NULL AND created_at >= NOW() - INTERVAL ? DAY";
if ($cat) {
    $sql .= ' AND category_id = ?';
    $params[] = $cat;
}
if ($status === 'done') {
    $sql .= " AND status = 'completed'";
}
$pts = q($sql . ' GROUP BY la, ln ORDER BY n DESC LIMIT 400', $params)->fetchAll();
$demo = !$pts;
if ($demo) {
    $seed = [[24.93, 67.09, 'Gulshan-e-Iqbal, Karachi'], [24.81, 67.06, 'DHA, Karachi'], [24.86, 67.01, 'Saddar, Karachi'], [24.92, 67.03, 'Nazimabad, Karachi'], [24.95, 67.15, 'Gulistan-e-Johar, Karachi'], [31.52, 74.36, 'Gulberg, Lahore'], [31.47, 74.27, 'Johar Town, Lahore'], [33.69, 73.05, 'Blue Area, Islamabad'], [33.60, 73.06, 'Saddar, Rawalpindi']];
    foreach ($seed as $i => [$la, $ln, $area]) {
        for ($k = 0; $k < 4; $k++) {
            $n = (($i * 7 + $k * 13) % 23) + 2;
            $pts[] = ['la' => $la + ($k - 1.5) * 0.012, 'ln' => $ln + (($k * 3) % 4 - 1.5) * 0.012, 'n' => $n, 'done' => (int)($n * 0.7), 'missed' => (int)($n * 0.15), 'gmv' => $n * 1400, 'area' => $area];
        }
    }
}
$max = max(1, max(array_column($pts, 'n')));
$cats = q('SELECT id, name FROM categories ORDER BY sort_order, name')->fetchAll();
$areas = [];
foreach ($pts as $p) {
    $a = trim((string)$p['area']) ?: (round((float)$p['la'], 2) . ', ' . round((float)$p['ln'], 2));
    $areas[$a] = ($areas[$a] ?? ['n' => 0, 'done' => 0, 'missed' => 0, 'gmv' => 0]);
    foreach (['n', 'done', 'missed', 'gmv'] as $k) {
        $areas[$a][$k] += (float)$p[$k];
    }
}
uasort($areas, static fn($x, $y) => $y['n'] <=> $x['n']);
admin_header('Orders heatmap', 'nf-heatmap', ['map' => true]);
echo nf_admin_bar('heatmap');
?>
<form class="mb-4 flex flex-wrap items-end gap-2">
  <div><label class="label">Muddat</label><select class="field !py-2" name="days"><?php foreach ([1 => 'Aaj (24h)', 7 => '7 din', 30 => '30 din', 90 => '3 mahine', 365 => 'Saal'] as $k => $l): ?><option value="<?= $k ?>" <?= $days === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Service</label><select class="field !py-2" name="cat"><option value="0">Sab</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Orders</label><select class="field !py-2" name="s"><option value="all">Sab requests</option><option value="done" <?= $status === 'done' ? 'selected' : '' ?>>Sirf mukammal</option></select></div>
  <button class="btn btn-dark !py-2">Dikhayein</button>
  <?php if ($demo): ?><span class="rounded-xl bg-violet-100 px-3 py-2 text-xs font-extrabold text-violet-700">DEMO: abhi asal orders ki location nahi, namoona dikh raha hai</span><?php endif; ?>
</form>
<div id="hmap" class="h-[520px] overflow-hidden rounded-2xl border border-slate-200"></div>
<p class="mt-2 text-xs text-slate-500">Bara aur gehra laal = zyada orders. "Expire" zyada hon to us area mein technicians kam hain: wahan naye technicians bharti karein.</p>
<?php admin_card_start('Top areas'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Area</th><th>Requests</th><th>Mukammal</th><th>Technician nahi mila</th><th>GMV</th></tr>
<?php foreach (array_slice($areas, 0, 15, true) as $a => $s): ?><tr><td class="font-bold"><?= e($a) ?></td><td><?= (int)$s['n'] ?></td><td><?= (int)$s['done'] ?></td><td class="<?= $s['missed'] > $s['n'] * 0.2 ? 'font-bold text-rose-600' : '' ?>"><?= (int)$s['missed'] ?></td><td><?= money($s['gmv']) ?></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); ob_start(); ?>
<script>
(function () {
  var pts = <?= json_encode(array_map(static fn($p) => [(float)$p['la'], (float)$p['ln'], (int)$p['n'], (int)$p['missed']], $pts)) ?>, max = <?= (int)$max ?>;
  var map = BJ.map('hmap', [30.3753, 69.3451], 5), group = [];
  pts.forEach(function (p) {
    var t = p[2] / max;
    var c = L.circle([p[0], p[1]], { radius: 300 + 1700 * Math.sqrt(t), stroke: false, fillColor: t > .66 ? '#dc2626' : (t > .33 ? '#f97316' : '#facc15'), fillOpacity: .25 + .5 * t }).addTo(map).bindTooltip(p[2] + ' orders' + (p[3] ? ' · ' + p[3] + ' expire' : ''));
    group.push(c);
  });
  if (group.length) map.fitBounds(L.featureGroup(group).getBounds().pad(0.2));
})();
</script>
<?php admin_footer(['scripts' => ob_get_clean()]);
