<?php
/** City franchises: each city, its admins and its numbers. Super admins only (city admins cannot open it). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'add_admin') {
        $phone = normalize_phone(input('phone'));
        $pw = (string)($_POST['password'] ?? '');
        $cid = input_int('city_id');
        if (!valid_phone($phone) || mb_strlen(input('name')) < 2) {
            flash('error', 'Enter a name and a valid phone.');
        } elseif (!isset(fr_cities()[$cid])) {
            flash('error', 'Choose the city.');
        } elseif ($p = password_problem($pw)) {
            flash('error', $p);
        } elseif (q_val('SELECT id FROM users WHERE phone = ?', [$phone])) {
            flash('error', 'This phone is already on an account.');
        } elseif (input('email') !== '' && q_val('SELECT id FROM users WHERE email = ?', [strtolower(input('email'))])) {
            flash('error', 'This email is already on an account.');
        } else {
            q("INSERT INTO users (name, phone, email, password, role, status, city_id) VALUES (?, ?, ?, ?, 'admin', 'active', ?)", [mb_substr(input('name'), 0, 120), $phone, input('email') !== '' ? strtolower(input('email')) : null, password_hash($pw, PASSWORD_DEFAULT), $cid]);
            flash('ok', 'City admin for ' . fr_city_name($cid) . ' created. They log in from the Customer tab with this phone and password' . (admin_gate_enabled() ? ' (after the admin secret door)' : '') . '.');
        }
    } elseif ($a === 'admin_city' && input_int('id') !== $me['id']) {
        $cid = input_int('city_id');
        q("UPDATE users SET city_id = ? WHERE id = ? AND role = 'admin'", [$cid && isset(fr_cities()[$cid]) ? $cid : null, input_int('id')]);
        flash('ok', $cid ? 'Admin moved to ' . fr_city_name($cid) . '.' : 'Admin is now a super admin (sees all cities).');
    } elseif ($a === 'toggle' && input_int('id') !== $me['id']) {
        q("UPDATE users SET status = IF(status = 'active', 'blocked', 'active') WHERE id = ? AND role = 'admin'", [input_int('id')]);
        flash('ok', 'Status changed.');
    } elseif ($a === 'office' && isset(fr_cities()[input_int('id')])) {
        q('UPDATE nf_cities SET office_address = ?, office_phone = ?, office_hours = ? WHERE id = ?', [mb_substr(input('office_address'), 0, 250) ?: null, mb_substr(input('office_phone'), 0, 40) ?: null, mb_substr(input('office_hours'), 0, 120) ?: null, input_int('id')]);
        flash('ok', 'Office saved.');
    }
    redirect('admin/franchise.php');
}
$stats = [];
foreach (q("SELECT city_id, COUNT(*) n, SUM(status = 'approved') ok, SUM(status = 'pending') wait FROM technicians WHERE city_id IS NOT NULL GROUP BY city_id")->fetchAll() as $r) {
    $stats[$r['city_id']]['t'] = $r;
}
foreach (q("SELECT city_id, COUNT(*) n FROM users WHERE role = 'customer' AND city_id IS NOT NULL GROUP BY city_id")->fetchAll() as $r) {
    $stats[$r['city_id']]['c'] = (int)$r['n'];
}
foreach (q("SELECT city_id, COUNT(*) n, SUM(status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) m, COALESCE(SUM(CASE WHEN status = 'completed' AND completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN final_price END), 0) gmv FROM bookings WHERE city_id IS NOT NULL GROUP BY city_id")->fetchAll() as $r) {
    $stats[$r['city_id']]['b'] = $r;
}
$admins = q("SELECT * FROM users WHERE role = 'admin' ORDER BY city_id IS NOT NULL, city_id, id")->fetchAll();
$byCity = [];
foreach ($admins as $a) {
    $byCity[(int)$a['city_id']][] = $a;
}
$noCity = [
    't' => (int)q_val('SELECT COUNT(*) FROM technicians WHERE city_id IS NULL'),
    'c' => (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'customer' AND city_id IS NULL"),
    'b' => (int)q_val('SELECT COUNT(*) FROM bookings WHERE city_id IS NULL'),
];
$editOffice = input_int('office');
admin_header('City franchises', 'nf-franchise');
echo nf_admin_bar('franchise');
?>
<div class="mb-4 rounded-2xl bg-white p-4 text-sm text-slate-600 ring-1 ring-slate-200">
  <p><b>How it works:</b> every city below can have one or more <b>city admins</b>. A city admin sees only that city’s orders, technicians and customers, gives the technician’s first approval (documents + office visit), and cannot open settings, money or website pages. Admins without a city are <b>super admins</b>: they see everything and give the final approval.</p>
  <p class="mt-1">Add or edit cities (name, map area) in <a class="font-bold underline" href="<?= e(url('admin/nf-cities.php')) ?>">City-based fares</a>. A city set to “Off” is hidden from the sign-up form.</p>
</div>
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
<?php foreach (fr_cities() as $cid => $c): $s = $stats[$cid] ?? []; ?>
  <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="flex items-start justify-between gap-2">
      <div><p class="text-lg font-extrabold text-ink"><?= e($c['name']) ?></p><p class="text-xs font-bold <?= $c['status'] === 'active' ? 'text-emerald-600' : ($c['status'] === 'coming_soon' ? 'text-sky-600' : 'text-slate-400') ?>"><?= e(['active' => 'Active', 'coming_soon' => 'Coming soon', 'off' => 'Off'][$c['status']] ?? $c['status']) ?></p></div>
      <a class="btn btn-light !px-3 !py-1.5 text-xs" href="<?= e(url('admin/bookings.php?city=' . $cid)) ?>">Orders</a>
    </div>
    <div class="mt-3 grid grid-cols-3 gap-2 text-center">
      <a href="<?= e(url('admin/technicians.php?city=' . $cid)) ?>" class="rounded-xl bg-slate-50 p-2"><p class="text-xl font-extrabold"><?= (int)($s['t']['ok'] ?? 0) ?></p><p class="text-[10px] font-bold uppercase text-slate-500">Technicians</p></a>
      <a href="<?= e(url('admin/customers.php?city=' . $cid)) ?>" class="rounded-xl bg-slate-50 p-2"><p class="text-xl font-extrabold"><?= (int)($s['c'] ?? 0) ?></p><p class="text-[10px] font-bold uppercase text-slate-500">Customers</p></a>
      <a href="<?= e(url('admin/verification.php?city=' . $cid)) ?>" class="rounded-xl <?= ($s['t']['wait'] ?? 0) > 0 ? 'bg-amber-50' : 'bg-slate-50' ?> p-2"><p class="text-xl font-extrabold"><?= (int)($s['t']['wait'] ?? 0) ?></p><p class="text-[10px] font-bold uppercase text-slate-500">Waiting</p></a>
    </div>
    <p class="mt-2 text-xs text-slate-500">This month: <?= (int)($s['b']['m'] ?? 0) ?> orders done · <?= money($s['b']['gmv'] ?? 0) ?></p>
    <div class="mt-3 border-t border-slate-100 pt-3">
      <p class="label !mb-1">City admins</p>
      <?php foreach ($byCity[$cid] ?? [] as $a): ?><p class="text-sm"><i class="fa-solid fa-user-tie text-slate-400"></i> <b><?= e($a['name']) ?></b> · <?= e($a['phone']) ?><?= $a['status'] !== 'active' ? ' <span class="text-xs font-bold text-rose-600">(disabled)</span>' : '' ?></p><?php endforeach; ?>
      <?php if (empty($byCity[$cid])): ?><p class="text-sm text-slate-400">None yet: the super admin handles this city.</p><?php endif; ?>
    </div>
    <div class="mt-3 border-t border-slate-100 pt-3">
      <p class="label !mb-1">Office (for the technician’s visit)</p>
      <?php if ($editOffice === $cid): ?>
        <form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="office"><input type="hidden" name="id" value="<?= $cid ?>">
          <input class="field !py-2" name="office_address" value="<?= e($c['office_address']) ?>" placeholder="Address"><div class="grid grid-cols-2 gap-2"><input class="field !py-2" name="office_phone" value="<?= e($c['office_phone']) ?>" placeholder="Phone"><input class="field !py-2" name="office_hours" value="<?= e($c['office_hours']) ?>" placeholder="Mon-Sat 10am-5pm"></div>
          <button class="btn btn-primary !py-2 text-sm">Save</button> <a class="btn btn-light !py-2 text-sm" href="<?= e(url('admin/franchise.php')) ?>">Cancel</a></form>
      <?php else: ?>
        <p class="text-sm text-slate-600"><?= $c['office_address'] ? e($c['office_address']) . ($c['office_hours'] ? ' · ' . e($c['office_hours']) : '') . ($c['office_phone'] ? ' · ' . e($c['office_phone']) : '') : '<span class="text-slate-400">Not set</span>' ?> <a class="ml-1 text-xs font-bold underline" href="?office=<?= $cid ?>">Edit</a></p>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if ($noCity['t'] || $noCity['c'] || $noCity['b']): ?>
<p class="mt-3 rounded-2xl bg-amber-50 p-4 text-sm text-amber-800 ring-1 ring-amber-200"><i class="fa-solid fa-circle-info"></i> Without a city (only super admins see these): <a class="font-bold underline" href="<?= e(url('admin/technicians.php?city=-1')) ?>"><?= $noCity['t'] ?> technicians</a>, <a class="font-bold underline" href="<?= e(url('admin/customers.php?city=-1')) ?>"><?= $noCity['c'] ?> customers</a>, <a class="font-bold underline" href="<?= e(url('admin/bookings.php?city=-1')) ?>"><?= $noCity['b'] ?> orders</a> (outside every city’s map area). Set a technician’s city on their profile.</p>
<?php endif; ?>

<div class="mt-6 grid gap-6">
<?php admin_card_start('All admins'); ?>
<div class="overflow-x-auto"><table class="tbl whitespace-nowrap"><tr><th>Name</th><th>Phone</th><th>Role</th><th>City</th><th>Status</th><th></th></tr>
<?php foreach ($admins as $a): $self = (int)$a['id'] === $me['id']; ?>
<tr><td class="font-bold"><?= e($a['name']) ?><?= $self ? ' (you)' : '' ?></td><td><?= e($a['phone']) ?></td><td><?= $a['city_id'] ? 'City admin' : '<b>Super admin</b>' ?></td>
<td><?php if ($self): ?><?= e(fr_city_name($a['city_id'] ? (int)$a['city_id'] : null) ?: 'All cities') ?><?php else: ?><form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="admin_city"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><select class="field !w-40 !py-1.5 text-sm" name="city_id" onchange="this.form.submit()" aria-label="City"><option value="0">All cities (super)</option><?php foreach (fr_cities() as $cid => $c): ?><option value="<?= $cid ?>" <?= (int)$a['city_id'] === $cid ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></form><?php endif; ?></td>
<td><?= e($a['status']) ?></td><td><?php if (!$self): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-light !px-3 !py-1.5 text-xs"><?= $a['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</table></div>
<?php admin_card_end(); ?>
<?php admin_card_start('New city admin'); ?>
<form method="post" class="grid gap-3 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_admin">
  <div class="sm:col-span-2"><label class="label">City</label><select class="field" name="city_id" required><option value="">Choose…</option><?php foreach (fr_cities() as $cid => $c): ?><option value="<?= $cid ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Name</label><input class="field" name="name" required></div>
  <div><label class="label">Phone (login)</label><input class="field" name="phone" placeholder="03XXXXXXXXX" required></div>
  <div><label class="label">Email</label><input class="field" type="email" name="email"></div>
  <div><label class="label">Password</label><input class="field" type="password" name="password" minlength="8" required></div>
  <div class="sm:col-span-2"><button class="btn btn-primary">Add city admin</button></div>
</form>
<?php admin_card_end(); ?>
</div>
<?php admin_footer();
