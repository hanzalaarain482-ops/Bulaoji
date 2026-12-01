<?php
/**
 * City franchises (super admins only; city admins cannot open it).
 * List: one small row per city. Manage (?city=ID): on/off, delete, city admins, what they can open,
 * which features this city has, office address, franchise share.
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');

/** Big Pakistani cities with their centre, to add a city in one click. */
const FR_PRESET_CITIES = [
    'Karachi' => [24.8607, 67.0011, 45], 'Lahore' => [31.5204, 74.3587, 35], 'Islamabad' => [33.6844, 73.0479, 25], 'Rawalpindi' => [33.5651, 73.0169, 20],
    'Hyderabad' => [25.3960, 68.3578, 20], 'Faisalabad' => [31.4504, 73.1350, 20], 'Multan' => [30.1575, 71.5249, 20], 'Peshawar' => [34.0151, 71.5249, 20],
    'Quetta' => [30.1798, 66.9750, 20], 'Sialkot' => [32.4945, 74.5229, 15], 'Gujranwala' => [32.1877, 74.1945, 15], 'Sukkur' => [27.7052, 68.8574, 15],
    'Larkana' => [27.5570, 68.2264, 12], 'Bahawalpur' => [29.3544, 71.6911, 15], 'Sargodha' => [32.0836, 72.6711, 15], 'Abbottabad' => [34.1688, 73.2215, 12],
    'Mardan' => [34.1986, 72.0404, 12], 'Nawabshah' => [26.2442, 68.4100, 12], 'Mirpur Khas' => [25.5276, 69.0111, 12], 'Gujrat' => [32.5731, 74.0789, 12],
];

$cid = input_int('city');
if (is_post()) {
    csrf_check();
    $a = input('action');
    $cid = input_int('city');
    $city = fr_cities()[$cid] ?? null;
    if ($a === 'add_city') {
        $name = mb_substr(trim(input('name')), 0, 100);
        $pre = FR_PRESET_CITIES[$name] ?? null;
        $lat = input_float('lat') ?? ($pre[0] ?? null);
        $lng = input_float('lng') ?? ($pre[1] ?? null);
        if ($name === '' || $lat === null || $lng === null) {
            flash('error', 'Pick a city from the list, or type a name with its latitude and longitude.');
        } elseif (q_val('SELECT id FROM nf_cities WHERE name = ?', [$name])) {
            flash('error', 'This city is already in the list.');
        } else {
            q("INSERT INTO nf_cities (name, lat, lng, radius_km, multiplier, status, sort_order, franchise_status) VALUES (?, ?, ?, ?, 1, 'active', 99, 'active')", [$name, $lat, $lng, $pre[2] ?? 20]);
            flash('ok', $name . ' added.');
            redirect('admin/franchise.php?city=' . (int)db()->lastInsertId());
        }
        redirect('admin/franchise.php');
    }
    if (!$city) {
        redirect('admin/franchise.php');
    }
    $tabBack = 'overview';
    switch ($a) {
        case 'status':
            $on = input('to') === 'active';
            q('UPDATE nf_cities SET franchise_status = ? WHERE id = ?', [$on ? 'active' : 'inactive', $cid]);
            flash('ok', $city['name'] . ' franchise ' . ($on ? 'activated. Its city admins can log in again.' : 'deactivated. Its city admins cannot use the panel until you activate it.'));
            break;
        case 'delete_franchise':
            q("DELETE FROM users WHERE role = 'admin' AND city_id = ?", [$cid]);
            q('DELETE FROM fr_city_features WHERE city_id = ?', [$cid]);
            q("UPDATE nf_cities SET franchise_status = 'active', admin_perms = NULL, franchise_share = 0, franchise_owner = NULL WHERE id = ?", [$cid]);
            flash('ok', $city['name'] . ' franchise deleted: its city admins were removed and its settings reset. The city, its orders, technicians and customers stay with the super admin.');
            break;
        case 'delete_city':
            $used = (int)q_val('SELECT (SELECT COUNT(*) FROM bookings WHERE city_id = ?) + (SELECT COUNT(*) FROM technicians WHERE city_id = ?) + (SELECT COUNT(*) FROM users WHERE city_id = ?)', [$cid, $cid, $cid]);
            if ($used > 0) {
                flash('error', 'This city has orders, technicians, customers or admins, so it cannot be deleted. Deactivate the franchise or turn the service off instead.');
                break;
            }
            q('DELETE FROM fr_city_features WHERE city_id = ?', [$cid]);
            q('DELETE FROM nf_city_fares WHERE city_id = ?', [$cid]);
            q('DELETE FROM nf_cities WHERE id = ?', [$cid]);
            flash('ok', $city['name'] . ' deleted.');
            redirect('admin/franchise.php');
        case 'service':
            $s = in_array(input('to'), ['active', 'coming_soon', 'off'], true) ? input('to') : 'active';
            q('UPDATE nf_cities SET status = ? WHERE id = ?', [$s, $cid]);
            flash('ok', 'Service in ' . $city['name'] . ': ' . ['active' => 'on', 'coming_soon' => 'coming soon', 'off' => 'off'][$s] . '.');
            break;
        case 'details':
            q('UPDATE nf_cities SET franchise_owner = ?, franchise_share = ?, office_address = ?, office_phone = ?, office_hours = ? WHERE id = ?', [
                mb_substr(input('franchise_owner'), 0, 150) ?: null, max(0, min(100, (float)input('franchise_share'))),
                mb_substr(input('office_address'), 0, 250) ?: null, mb_substr(input('office_phone'), 0, 40) ?: null, mb_substr(input('office_hours'), 0, 120) ?: null, $cid,
            ]);
            flash('ok', 'Saved.');
            $tabBack = 'office';
            break;
        case 'perms':
            $p = array_values(array_intersect(array_keys(FR_PERMS), (array)($_POST['perm'] ?? [])));
            q('UPDATE nf_cities SET admin_perms = ? WHERE id = ?', [count($p) === count(FR_PERMS) ? null : implode(',', $p), $cid]);
            flash('ok', 'City admin access saved.');
            $tabBack = 'admins';
            break;
        case 'feature':
            $key = input('key');
            if (isset(fr_city_feature_list()[$key])) {
                $on = input('on') === '1';
                q('INSERT INTO fr_city_features (city_id, feature_key, enabled) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)', [$cid, $key, $on ? 1 : 0]);
                flash('ok', fr_city_feature_list()[$key]['title'] . ($on ? ' ON' : ' OFF') . ' in ' . $city['name'] . '.');
            }
            $tabBack = 'features';
            break;
        case 'add_admin':
            $phone = normalize_phone(input('phone'));
            $pw = (string)($_POST['password'] ?? '');
            if (!valid_phone($phone) || mb_strlen(input('name')) < 2) {
                flash('error', 'Enter a name and a valid phone.');
            } elseif ($p = password_problem($pw)) {
                flash('error', $p);
            } elseif (q_val('SELECT id FROM users WHERE phone = ?', [$phone])) {
                flash('error', 'This phone is already on an account.');
            } elseif (input('email') !== '' && q_val('SELECT id FROM users WHERE email = ?', [strtolower(input('email'))])) {
                flash('error', 'This email is already on an account.');
            } else {
                q("INSERT INTO users (name, phone, email, password, role, status, city_id) VALUES (?, ?, ?, ?, 'admin', 'active', ?)", [mb_substr(input('name'), 0, 120), $phone, input('email') !== '' ? strtolower(input('email')) : null, password_hash($pw, PASSWORD_DEFAULT), $cid]);
                flash('ok', 'City admin added. They log in with this phone and password' . (admin_gate_enabled() ? ' through the admin secret door.' : ' on the login page.'));
            }
            $tabBack = 'admins';
            break;
        case 'admin_toggle':
            q("UPDATE users SET status = IF(status = 'active', 'blocked', 'active') WHERE id = ? AND role = 'admin' AND city_id = ?", [input_int('id'), $cid]);
            flash('ok', 'Admin status changed.');
            $tabBack = 'admins';
            break;
        case 'admin_delete':
            q("DELETE FROM users WHERE id = ? AND role = 'admin' AND city_id = ?", [input_int('id'), $cid]);
            flash('ok', 'City admin deleted.');
            $tabBack = 'admins';
            break;
        case 'admin_move':
            $to = input_int('to');
            if ($to !== $cid) {
                q("UPDATE users SET city_id = ? WHERE id = ? AND role = 'admin' AND city_id = ?", [$to && isset(fr_cities()[$to]) ? $to : null, input_int('id'), $cid]);
                flash('ok', $to ? 'Admin moved to ' . fr_city_name($to) . '.' : 'Admin is now a super admin (all cities).');
            }
            $tabBack = 'admins';
            break;
    }
    redirect('admin/franchise.php?city=' . $cid . '&tab=' . $tabBack);
}

// ---------------------------------------------------------------- numbers per city
$stats = [];
foreach (q("SELECT city_id, SUM(status = 'approved') ok, SUM(status = 'pending') wait FROM technicians WHERE city_id IS NOT NULL GROUP BY city_id")->fetchAll() as $r) {
    $stats[(int)$r['city_id']]['ok'] = (int)$r['ok'];
    $stats[(int)$r['city_id']]['wait'] = (int)$r['wait'];
}
foreach (q("SELECT city_id, COUNT(*) n FROM users WHERE role = 'customer' AND city_id IS NOT NULL GROUP BY city_id")->fetchAll() as $r) {
    $stats[(int)$r['city_id']]['cust'] = (int)$r['n'];
}
foreach (q("SELECT city_id, COUNT(*) n, COALESCE(SUM(final_price), 0) gmv, COALESCE(SUM(commission), 0) com FROM bookings WHERE city_id IS NOT NULL AND status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY city_id")->fetchAll() as $r) {
    $stats[(int)$r['city_id']]['done'] = (int)$r['n'];
    $stats[(int)$r['city_id']]['gmv'] = (float)$r['gmv'];
    $stats[(int)$r['city_id']]['com'] = (float)$r['com'];
}
$admins = [];
foreach (q("SELECT * FROM users WHERE role = 'admin' AND city_id IS NOT NULL ORDER BY id")->fetchAll() as $a) {
    $admins[(int)$a['city_id']][] = $a;
}
$st = static fn(int $id, string $k) => $stats[$id][$k] ?? 0;
$pill = static function (string $text, string $tone): string {
    $c = ['green' => 'bg-emerald-100 text-emerald-800', 'grey' => 'bg-slate-200 text-slate-600', 'blue' => 'bg-sky-100 text-sky-800', 'amber' => 'bg-amber-100 text-amber-800', 'red' => 'bg-rose-100 text-rose-700'][$tone];
    return '<span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-bold ' . $c . '">' . e($text) . '</span>';
};
$city = $cid ? (fr_cities()[$cid] ?? null) : null;

admin_header($city ? $city['name'] . ' franchise' : 'City franchises', 'franchise');

if (!$city):
    echo nf_admin_bar('franchise');
    $all = fr_cities();
    $running = count(array_filter($all, static fn($c) => $c['franchise_status'] === 'active' && !empty($admins[(int)$c['id']])));
    ?>
<div class="mb-4 grid grid-cols-3 gap-2 text-center">
  <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><p class="text-xl font-extrabold"><?= count($all) ?></p><p class="text-[11px] font-bold uppercase text-slate-500">Cities</p></div>
  <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><p class="text-xl font-extrabold"><?= $running ?></p><p class="text-[11px] font-bold uppercase text-slate-500">Franchises running</p></div>
  <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><p class="text-xl font-extrabold"><?= array_sum(array_map('count', $admins)) ?></p><p class="text-[11px] font-bold uppercase text-slate-500">City admins</p></div>
</div>
<?php admin_card_start('Cities', '<span class="text-xs text-slate-500">Tap a city to manage it</span>'); ?>
<div class="-mx-2 divide-y divide-slate-100">
<?php foreach ($all as $id => $c): $n = count($admins[$id] ?? []); ?>
  <a href="?city=<?= $id ?>" class="flex items-center gap-3 rounded-xl px-2 py-3">
    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl <?= $c['franchise_status'] === 'active' ? 'bg-brand-400 text-ink' : 'bg-slate-200 text-slate-500' ?> font-extrabold"><?= e(mb_substr($c['name'], 0, 1)) ?></span>
    <span class="min-w-0 flex-1">
      <span class="flex flex-wrap items-center gap-1.5"><b class="text-ink"><?= e($c['name']) ?></b>
        <?= $c['franchise_status'] !== 'active' ? $pill('Franchise off', 'red') : ($n ? $pill($n . ' admin' . ($n > 1 ? 's' : ''), 'green') : $pill('No franchise', 'grey')) ?>
        <?= $c['status'] === 'off' ? $pill('Service off', 'grey') : ($c['status'] === 'coming_soon' ? $pill('Coming soon', 'blue') : '') ?>
        <?= $st($id, 'wait') ? $pill($st($id, 'wait') . ' waiting', 'amber') : '' ?></span>
      <span class="block truncate text-xs text-slate-500"><?= $st($id, 'ok') ?> technicians · <?= $st($id, 'cust') ?> customers · <?= $st($id, 'done') ?> orders this month</span>
    </span>
    <i class="fa-solid fa-chevron-right text-slate-300"></i>
  </a>
<?php endforeach; ?>
</div>
<?php admin_card_end(); ?>
<?php admin_card_start('Add a city'); ?>
<form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_city">
  <div class="flex flex-wrap gap-2"><input class="field !w-56 !py-2" name="name" list="presetCities" placeholder="City name, e.g. Quetta" required><button class="btn btn-primary !py-2">Add city</button></div>
  <datalist id="presetCities"><?php foreach (FR_PRESET_CITIES as $n => $x): if (!q_val('SELECT id FROM nf_cities WHERE name = ?', [$n])): ?><option value="<?= e($n) ?>"><?php endif; endforeach; ?></datalist>
  <details class="text-xs text-slate-500"><summary class="cursor-pointer py-1">City not in the list? Add its map point</summary><div class="mt-1 flex flex-wrap gap-2"><input class="field !w-36 !py-2" name="lat" placeholder="Latitude"><input class="field !w-36 !py-2" name="lng" placeholder="Longitude"></div></details>
</form>
<?php admin_card_end(); ?>
<p class="mt-3 text-xs text-slate-500">City admins see only their own city. Admins without a city are super admins and see everything. Map area and city fares: <a class="font-bold underline" href="<?= e(url('admin/nf-cities.php')) ?>">City-based fares</a>.</p>
<?php
else:
    $id = (int)$city['id'];
    $cAdmins = $admins[$id] ?? [];
    $perms = fr_city_perms($id);
    $off = [];
    foreach (q('SELECT feature_key FROM fr_city_features WHERE city_id = ? AND enabled = 0', [$id])->fetchAll(PDO::FETCH_COLUMN) as $k) {
        $off[$k] = true;
    }
    $tab = in_array(input('tab'), ['overview', 'admins', 'features', 'office'], true) ? input('tab') : 'overview';
    $tabs = ['overview' => 'Overview', 'admins' => 'Admins (' . count($cAdmins) . ')', 'features' => 'Features', 'office' => 'Office & share'];
    $active = $city['franchise_status'] === 'active';
    ?>
<a class="mb-3 inline-block text-sm font-bold text-ink underline" href="<?= e(url('admin/franchise.php')) ?>">← All cities</a>
<div class="mb-3 flex flex-wrap items-center gap-2 rounded-2xl bg-white p-4 ring-1 ring-slate-200">
  <div class="min-w-0 flex-1"><p class="text-lg font-extrabold text-ink"><?= e($city['name']) ?></p>
    <p class="mt-0.5 flex flex-wrap gap-1.5"><?= $active ? $pill('Franchise active', 'green') : $pill('Franchise off', 'red') ?><?= $city['status'] === 'off' ? $pill('Service off', 'grey') : ($city['status'] === 'coming_soon' ? $pill('Coming soon', 'blue') : $pill('Service on', 'green')) ?></p></div>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="<?= $active ? 'inactive' : 'active' ?>"><button class="btn <?= $active ? 'btn-light' : 'btn-green' ?> !py-2 text-sm"><?= $active ? '<i class="fa-solid fa-pause"></i> Deactivate' : '<i class="fa-solid fa-play"></i> Activate' ?></button></form>
</div>
<div class="mb-4 flex gap-1 overflow-x-auto rounded-xl bg-white p-1 ring-1 ring-slate-200">
  <?php foreach ($tabs as $k => $l): ?><a href="?city=<?= $id ?>&tab=<?= $k ?>" class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-bold <?= $tab === $k ? 'bg-ink text-white' : 'text-slate-600' ?>"><?= e($l) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'overview'): ?>
<div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
  <?php foreach ([['Technicians', $st($id, 'ok'), 'admin/technicians.php?city=' . $id], ['Waiting', $st($id, 'wait'), 'admin/verification.php?city=' . $id], ['Customers', $st($id, 'cust'), 'admin/customers.php?city=' . $id], ['Orders this month', $st($id, 'done'), 'admin/bookings.php?city=' . $id]] as [$l, $v, $h]): ?>
    <a href="<?= e(url($h)) ?>" class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><p class="text-xl font-extrabold text-ink"><?= (int)$v ?></p><p class="text-[11px] font-bold uppercase text-slate-500"><?= e($l) ?></p></a>
  <?php endforeach; ?>
</div>
<div class="mb-4 mt-2 grid grid-cols-2 gap-2">
  <div class="rounded-xl bg-ink p-3 text-white"><p class="text-[11px] font-bold uppercase text-brand-300">Earnings this month</p><p class="text-lg font-extrabold"><?= money($st($id, 'gmv')) ?></p></div>
  <div class="rounded-xl bg-ink p-3 text-white"><p class="text-[11px] font-bold uppercase text-brand-300">Franchise share (<?= e((float)$city['franchise_share']) ?>%)</p><p class="text-lg font-extrabold"><?= money(round($st($id, 'com') * (float)$city['franchise_share'] / 100)) ?></p></div>
</div>
<?php admin_card_start('Service in this city'); ?>
  <form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="service">
    <?php foreach (['active' => 'On', 'coming_soon' => 'Coming soon', 'off' => 'Off'] as $k => $l): ?><button name="to" value="<?= $k ?>" class="btn <?= $city['status'] === $k ? 'btn-dark' : 'btn-light' ?> !py-2 text-sm"><?= e($l) ?></button><?php endforeach; ?>
  </form>
  <p class="mt-2 text-xs text-slate-500">“Off” hides the city from the sign-up form. Map area and fares: <a class="font-bold underline" href="<?= e(url('admin/nf-cities.php?edit=' . $id)) ?>">edit</a>.</p>
<?php admin_card_end(); ?>
<?php admin_card_start('Delete'); ?>
  <div class="flex flex-wrap gap-2">
    <form method="post" onsubmit="return confirm('Delete the <?= e($city['name']) ?> franchise? Its city admins will be removed. Orders, technicians and customers stay.')"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><button name="action" value="delete_franchise" class="btn btn-danger !py-2 text-sm"><i class="fa-solid fa-user-xmark"></i> Delete franchise</button></form>
    <form method="post" onsubmit="return confirm('Delete the city <?= e($city['name']) ?> completely?')"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><button name="action" value="delete_city" class="btn btn-light !py-2 text-sm text-rose-600"><i class="fa-solid fa-trash"></i> Delete city</button></form>
  </div>
  <p class="mt-2 text-xs text-slate-500"><b>Delete franchise</b> removes its city admins and resets its settings. <b>Delete city</b> works only when the city has no orders, technicians or customers.</p>
<?php admin_card_end(); ?>

<?php elseif ($tab === 'admins'): ?>
<?php admin_card_start('City admins'); ?>
  <div class="-mx-2 divide-y divide-slate-100">
  <?php foreach ($cAdmins as $a): ?>
    <div class="flex flex-wrap items-center gap-2 px-2 py-3">
      <div class="min-w-0 flex-1"><p class="font-bold text-ink"><?= e($a['name']) ?> <?= $a['status'] === 'active' ? $pill('Active', 'green') : $pill('Disabled', 'red') ?></p><p class="text-xs text-slate-500"><?= e($a['phone']) ?><?= $a['email'] ? ' · ' . e($a['email']) : '' ?></p></div>
      <form method="post" class="flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
        <button name="action" value="admin_toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $a['status'] === 'active' ? 'Disable' : 'Enable' ?></button>
        <button name="action" value="admin_delete" class="btn btn-light !px-3 !py-1.5 text-xs text-rose-600" onclick="return confirm('Delete this city admin?')">Delete</button>
      </form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="action" value="admin_move">
        <select class="field !w-36 !py-1.5 text-xs" name="to" onchange="this.form.submit()" aria-label="Move to"><option value="<?= $id ?>">Move to…</option><option value="0">Super admin</option><?php foreach (fr_cities() as $oid => $oc): if ($oid !== $id): ?><option value="<?= $oid ?>"><?= e($oc['name']) ?></option><?php endif; endforeach; ?></select></form>
    </div>
  <?php endforeach; ?>
  <?php if (!$cAdmins): ?><p class="px-2 py-3 text-sm text-slate-500">No city admin yet. The super admin handles <?= e($city['name']) ?>.</p><?php endif; ?>
  </div>
<?php admin_card_end(); ?>
<?php admin_card_start('Add a city admin'); ?>
  <form method="post" class="grid gap-2 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="add_admin">
    <input class="field !py-2" name="name" placeholder="Name" required><input class="field !py-2" name="phone" placeholder="Phone (login) 03XXXXXXXXX" required>
    <input class="field !py-2" type="email" name="email" placeholder="Email (optional)"><input class="field !py-2" type="password" name="password" minlength="8" placeholder="Password (8+ characters)" required>
    <div class="sm:col-span-2"><button class="btn btn-primary !py-2">Add admin</button></div>
  </form>
<?php admin_card_end(); ?>
<?php admin_card_start('What city admins can open'); ?>
  <form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="perms">
    <p class="text-xs text-slate-500">The dashboard is always open. Settings, money, website and features are only for the super admin.</p>
    <?php foreach (FR_PERMS as $k => [$l]): ?><label class="flex items-center gap-3 rounded-xl bg-slate-50 px-3 py-2.5 text-sm font-semibold"><input type="checkbox" class="h-5 w-5" name="perm[]" value="<?= $k ?>" <?= in_array($k, $perms, true) ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
    <button class="btn btn-primary !py-2">Save access</button>
  </form>
<?php admin_card_end(); ?>

<?php elseif ($tab === 'features'): ?>
<?php admin_card_start('Features in ' . $city['name'], '<a class="text-xs font-bold underline" href="' . e(url('admin/app-features.php')) . '">All features</a>'); ?>
  <p class="mb-2 text-xs text-slate-500">A feature must be ON for the whole app first. Here you can switch it off only for <?= e($city['name']) ?> customers and technicians.</p>
  <div class="-mx-2 divide-y divide-slate-100">
  <?php foreach (fr_city_feature_list() as $k => $f): $global = setting(nf_setting_key($k), $f['default'] ?? '0') === '1'; $here = $global && empty($off[$k]); ?>
    <div class="flex items-center gap-3 px-2 py-2.5">
      <i class="fa-<?= !empty($f['brand']) ? 'brands' : 'solid' ?> <?= e($f['icon']) ?> w-5 text-center text-slate-400"></i>
      <div class="min-w-0 flex-1"><p class="truncate text-sm font-bold text-ink"><?= e($f['title']) ?></p><p class="text-[11px] text-slate-500"><?= $global ? ($here ? 'On here' : 'Off here (on in other cities)') : 'Off for the whole app' ?></p></div>
      <?php if ($global): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="feature"><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $here ? '0' : '1' ?>">
          <button class="relative h-7 w-12 rounded-full <?= $here ? 'bg-emerald-500' : 'bg-slate-300' ?>" aria-label="<?= e($f['title']) ?> in <?= e($city['name']) ?>: <?= $here ? 'on' : 'off' ?>"><span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow <?= $here ? 'right-1' : 'left-1' ?>"></span></button></form>
      <?php else: ?><span class="text-xs font-bold text-slate-400">OFF</span><?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php admin_card_end(); ?>

<?php else: ?>
<?php admin_card_start('Office and franchise details'); ?>
  <form method="post" class="grid gap-3 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="city" value="<?= $id ?>"><input type="hidden" name="action" value="details">
    <div class="sm:col-span-2"><label class="label">Office address (shown to technicians for the office visit)</label><input class="field !py-2" name="office_address" value="<?= e($city['office_address']) ?>"></div>
    <div><label class="label">Office phone</label><input class="field !py-2" name="office_phone" value="<?= e($city['office_phone']) ?>"></div>
    <div><label class="label">Office timing</label><input class="field !py-2" name="office_hours" value="<?= e($city['office_hours']) ?>" placeholder="Mon-Sat 10am-5pm"></div>
    <div><label class="label">Franchise owner / partner</label><input class="field !py-2" name="franchise_owner" value="<?= e($city['franchise_owner']) ?>"></div>
    <div><label class="label">Franchise share of commission (%)</label><input class="field !py-2" type="number" step="0.5" min="0" max="100" name="franchise_share" value="<?= e((float)$city['franchise_share']) ?>"></div>
    <div class="sm:col-span-2"><button class="btn btn-primary !py-2">Save</button></div>
  </form>
<?php admin_card_end(); ?>
<?php endif; ?>
<?php endif;
admin_footer();
