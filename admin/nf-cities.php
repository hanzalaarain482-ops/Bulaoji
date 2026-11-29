<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
const NF_CITY_STATUS = ['active' => 'Active (service chalu)', 'coming_soon' => 'Jald aa raha', 'off' => 'Band'];
if (is_post()) {
    csrf_check();
    $a = input('action');
    $id = input_int('id');
    if ($a === 'city') {
        $lat = input_float('lat');
        $lng = input_float('lng');
        if (input('name') === '' || $lat === null || $lng === null) {
            flash('error', 'Naam, latitude aur longitude likhein (Google Maps par shehar ke beech right-click se milte hain).');
        } else {
            $vals = [mb_substr(input('name'), 0, 100), $lat, $lng, max(1, (float)input('radius_km')), max(0.1, (float)input('multiplier')), array_key_exists(input('status'), NF_CITY_STATUS) ? input('status') : 'active'];
            try {
                if ($id) {
                    q('UPDATE nf_cities SET name=?, lat=?, lng=?, radius_km=?, multiplier=?, status=? WHERE id = ?', array_merge($vals, [$id]));
                } else {
                    q('INSERT INTO nf_cities (name, lat, lng, radius_km, multiplier, status, sort_order) VALUES (?,?,?,?,?,?,99)', $vals);
                }
                flash('ok', 'Shehar save ho gaya.');
            } catch (PDOException $e) {
                flash('error', 'Is naam ka shehar pehle se hai.');
            }
        }
    } elseif ($a === 'fares') {
        foreach ((array)($_POST['f'] ?? []) as $cat => $row) {
            $val = static fn($k) => isset($row[$k]) && $row[$k] !== '' ? max(0, (float)$row[$k]) : null;
            if ($val('base_fare') === null && $val('per_km') === null && $val('min_fare') === null) {
                q('DELETE FROM nf_city_fares WHERE city_id = ? AND category_id = ?', [$id, (int)$cat]);
            } else {
                q('INSERT INTO nf_city_fares (city_id, category_id, base_fare, per_km, min_fare) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE base_fare = VALUES(base_fare), per_km = VALUES(per_km), min_fare = VALUES(min_fare)', [$id, (int)$cat, $val('base_fare'), $val('per_km'), $val('min_fare')]);
            }
        }
        flash('ok', 'Shehar ke fares save.');
        redirect('admin/nf-cities.php?city=' . $id);
    }
    redirect('admin/nf-cities.php');
}
$cities = q('SELECT c.*, (SELECT COUNT(*) FROM bookings b WHERE b.city_id = c.id) orders, (SELECT COUNT(*) FROM nf_city_fares f WHERE f.city_id = c.id) custom FROM nf_cities c ORDER BY c.sort_order, c.name')->fetchAll();
$cats = q("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$city = input_int('city') ? q_one('SELECT * FROM nf_cities WHERE id = ?', [input_int('city')]) : null;
$edit = input_int('edit') ? q_one('SELECT * FROM nf_cities WHERE id = ?', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'name' => '', 'lat' => '', 'lng' => '', 'radius_km' => 25, 'multiplier' => 1, 'status' => 'active'];
admin_header('Sheher ke hisab se fare', 'nf-cities', ['map' => true]);
echo nf_admin_bar('cities');
if ($city):
    $fares = [];
    foreach (q('SELECT * FROM nf_city_fares WHERE city_id = ?', [$city['id']])->fetchAll() as $f) {
        $fares[$f['category_id']] = $f;
    }
    admin_card_start($city['name'] . ': har service ka fare', '<a class="text-sm font-bold underline" href="' . e(url('admin/nf-cities.php')) . '">← Sab shehar</a>'); ?>
    <p class="mb-3 text-sm text-slate-500">Khaali chhorein to aam fare x <b><?= e((float)$city['multiplier']) ?></b> (shehar ka multiplier) lagta hai. Number likhein to wahi lagega.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="fares"><input type="hidden" name="id" value="<?= (int)$city['id'] ?>">
    <div class="overflow-x-auto"><table class="tbl"><tr><th>Service</th><th>Aam fare (base / km / min)</th><th>Is shehar mein base</th><th>Per km</th><th>Min fare</th></tr>
    <?php foreach ($cats as $c): $f = $fares[$c['id']] ?? []; $m = (float)$city['multiplier']; ?><tr><td class="font-bold"><?= e($c['name']) ?></td><td class="text-xs text-slate-500"><?= money($c['base_fare']) ?> / <?= money($c['per_km']) ?> / <?= money($c['min_fare']) ?></td>
      <?php foreach (['base_fare', 'per_km', 'min_fare'] as $k): ?><td><input class="field !w-28 !py-2" name="f[<?= (int)$c['id'] ?>][<?= $k ?>]" value="<?= isset($f[$k]) && $f[$k] !== null ? e((float)$f[$k]) : '' ?>" placeholder="<?= e(round((float)$c[$k] * $m)) ?>"></td><?php endforeach; ?></tr><?php endforeach; ?>
    </table></div><button class="btn btn-primary mt-4">Save fares</button></form>
    <?php admin_card_end();
else: ?>
<div class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
<?php admin_card_start('Shehar (' . count($cities) . ')'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Shehar</th><th>Radius</th><th>Fare multiplier</th><th>Khaas fares</th><th>Orders</th><th>Status</th><th></th></tr>
<?php foreach ($cities as $c): ?><tr><td class="font-bold"><?= e($c['name']) ?><br><span class="text-xs font-normal text-slate-400"><?= e(round((float)$c['lat'], 3)) ?>, <?= e(round((float)$c['lng'], 3)) ?></span></td><td><?= e((float)$c['radius_km']) ?> km</td><td><?= e((float)$c['multiplier']) ?>x</td><td><?= (int)$c['custom'] ?></td><td><?= (int)$c['orders'] ?></td><td class="text-xs font-bold <?= $c['status'] === 'active' ? 'text-emerald-600' : ($c['status'] === 'coming_soon' ? 'text-sky-600' : 'text-slate-400') ?>"><?= e(NF_CITY_STATUS[$c['status']] ?? $c['status']) ?></td>
<td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?city=<?= (int)$c['id'] ?>">Fares</a> <a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$c['id'] ?>">Edit</a></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); ?>
<div>
<?php admin_card_start($edit ? 'Shehar edit' : 'Naya shehar add karein'); ?>
<form method="post" class="grid gap-3 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="action" value="city"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div class="sm:col-span-2"><label class="label">Naam</label><input class="field" name="name" value="<?= e($v['name']) ?>" placeholder="Sialkot" required></div>
  <div><label class="label">Latitude</label><input class="field" id="clat" name="lat" value="<?= e($v['lat']) ?>" required></div>
  <div><label class="label">Longitude</label><input class="field" id="clng" name="lng" value="<?= e($v['lng']) ?>" required></div>
  <div><label class="label">Radius (km)</label><input class="field" name="radius_km" value="<?= e((float)$v['radius_km']) ?>"></div>
  <div><label class="label">Fare multiplier</label><input class="field" name="multiplier" value="<?= e((float)$v['multiplier']) ?>"><p class="mt-1 text-xs text-slate-500">1 = aam, 1.2 = 20% zyada, 0.9 = 10% kam</p></div>
  <div class="sm:col-span-2"><label class="label">Status</label><select class="field" name="status"><?php foreach (NF_CITY_STATUS as $k => $l): ?><option value="<?= $k ?>" <?= $v['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="sm:col-span-2"><button class="btn btn-primary">Save</button><?php if ($edit): ?> <a class="btn btn-light" href="<?= e(url('admin/nf-cities.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<p class="mt-2 text-xs text-slate-500">Map par click kar ke bhi latitude/longitude bhar sakte hain.</p>
<?php admin_card_end(); ?>
</div>
</div>
<div id="cmap" class="h-[420px] overflow-hidden rounded-2xl border border-slate-200"></div>
<?php endif;
ob_start(); ?>
<script>
(function () {
  var el = document.getElementById('cmap'); if (!el) return;
  var map = BJ.map('cmap', [30.3753, 69.3451], 5);
  var cities = <?= json_encode(array_map(static fn($c) => ['n' => $c['name'], 'lat' => (float)$c['lat'], 'lng' => (float)$c['lng'], 'r' => (float)$c['radius_km'], 's' => $c['status'], 'm' => (float)$c['multiplier']], $cities), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
  cities.forEach(function (c) {
    L.circle([c.lat, c.lng], { radius: c.r * 1000, color: c.s === 'active' ? '#059669' : (c.s === 'coming_soon' ? '#0284c7' : '#94a3b8'), weight: 2, fillOpacity: .12 }).addTo(map).bindTooltip(c.n + ' · ' + c.m + 'x', { permanent: true, direction: 'center' });
  });
  map.on('click', function (ev) { var a = document.getElementById('clat'), b = document.getElementById('clng'); if (a) { a.value = ev.latlng.lat.toFixed(5); b.value = ev.latlng.lng.toFixed(5); } });
})();
</script>
<?php admin_footer(['scripts' => ob_get_clean()]);
