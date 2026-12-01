<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (input('json') === '1') {
    [$tw, $tp] = fr_scope('t.city_id');
    [$bw, $bp] = fr_scope('b.city_id');
    $techs = q("SELECT t.id, t.name, t.current_lat lat, t.current_lng lng, c.name cat, (SELECT COUNT(*) FROM bookings b WHERE b.technician_id = t.id AND b.status IN ('accepted','arrived','in_progress')) busy FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.is_online = 1 AND t.last_seen_at > NOW() - INTERVAL 10 MINUTE AND t.current_lat IS NOT NULL$tw", $tp)->fetchAll();
    $reqs = q("SELECT b.id, b.status, b.customer_lat lat, b.customer_lng lng, c.name cat, b.customer_price price FROM bookings b LEFT JOIN categories c ON c.id = b.category_id WHERE b.status IN ('searching','accepted','arrived','in_progress')$bw", $bp)->fetchAll();
    json_out(['ok' => true, 'techs' => $techs, 'requests' => $reqs]);
}
admin_header('Live map', 'live', ['map' => true]);
?>
<div class="mb-3 flex flex-wrap gap-4 text-sm font-semibold"><span><span class="bj-marker tech small mr-1 inline-grid align-middle"><i class="fa-solid fa-screwdriver-wrench"></i></span> Online technician</span><span><span class="bj-marker me small mr-1 inline-grid align-middle"><i class="fa-solid fa-user"></i></span> Live order / request</span><span id="counts" class="text-slate-500"></span></div>
<div id="map" class="h-[70vh] rounded-2xl border border-slate-200"></div>
<?php ob_start(); ?>
<script>
var map = BJ.map('map', [30.3753, 69.3451], 5), layer = L.layerGroup().addTo(map), first = true;
function load() {
  fetch(location.pathname + '?json=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
    layer.clearLayers(); var pts = [];
    d.techs.forEach(function (t) { pts.push([t.lat, t.lng]); L.marker([t.lat, t.lng], { icon: BJ.icon('tech', true) }).bindPopup('<b>' + BJ.esc(t.name) + '</b><br>' + BJ.esc(t.cat) + (Number(t.busy) ? '<br>On a job' : '<br>Free')).addTo(layer); });
    d.requests.forEach(function (b) { pts.push([b.lat, b.lng]); L.marker([b.lat, b.lng], { icon: BJ.icon('me', true) }).bindPopup('<a href="' + BJ.url('admin/booking.php?id=' + b.id) + '"><b>#' + b.id + '</b></a> ' + BJ.esc(b.cat) + '<br>' + BJ.esc(b.status) + ' · ' + BJ.money(b.price)).addTo(layer); });
    document.getElementById('counts').textContent = d.techs.length + ' technicians online · ' + d.requests.length + ' live orders';
    if (first && pts.length) { map.fitBounds(pts, { padding: [40, 40], maxZoom: 14 }); first = false; }
  });
}
load(); setInterval(load, 10000);
</script>
<?php admin_footer(['scripts' => ob_get_clean()]);
