<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    $id = input_int('id');
    if ($a === 'account') {
        $vals = [mb_substr(input('name'), 0, 150), mb_substr(input('contact_name'), 0, 120) ?: null, normalize_phone(input('phone')) ?: null, filter_var(input('email'), FILTER_VALIDATE_EMAIL) ?: null, mb_substr(input('address'), 0, 300) ?: null, max(0, (float)input('credit_limit'))];
        if ($vals[0] === '') {
            flash('error', 'Company ka naam likhein.');
        } elseif ($id) {
            q('UPDATE nf_corporate SET name=?, contact_name=?, phone=?, email=?, address=?, credit_limit=? WHERE id = ?', array_merge($vals, [$id]));
            flash('ok', 'Account update.');
        } else {
            q('INSERT INTO nf_corporate (name, contact_name, phone, email, address, credit_limit) VALUES (?,?,?,?,?,?)', $vals);
            flash('ok', 'Corporate account ban gaya. Ab employees ke number jorein.');
        }
    } elseif ($a === 'toggle') {
        q("UPDATE nf_corporate SET status = IF(status = 'active', 'paused', 'active') WHERE id = ?", [$id]);
    } elseif ($a === 'link') {
        $u = q_one("SELECT id, name FROM users WHERE phone = ? AND role = 'customer'", [normalize_phone(input('phone'))]);
        if (!$u) {
            flash('error', 'Is number ka customer account nahi mila. Pehle employee app mein sign up kare.');
        } else {
            q('UPDATE users SET corporate_id = ? WHERE id = ?', [$id, $u['id']]);
            $c = q_val('SELECT name FROM nf_corporate WHERE id = ?', [$id]);
            notify('customer', (int)$u['id'], 'Company account: ' . $c, 'Ab aap ke orders ka bill ' . $c . ' ko jayega. Technician ko cash dene ki zaroorat nahi.', 'customer/profile.php', 'account');
            flash('ok', $u['name'] . ' jor diya gaya.');
        }
    } elseif ($a === 'unlink') {
        q('UPDATE users SET corporate_id = NULL WHERE id = ?', [input_int('user_id')]);
    } elseif ($a === 'invoice') {
        $month = preg_match('/^\d{4}-\d{2}$/', input('month')) ? input('month') : date('Y-m');
        $t = corporate_month_total($id, $month);
        q('INSERT INTO nf_corporate_invoices (corporate_id, month, amount, orders) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE amount = IF(status = \'paid\', amount, VALUES(amount)), orders = IF(status = \'paid\', orders, VALUES(orders))', [$id, $month, $t['amount'], $t['orders']]);
        flash('ok', 'Bill ' . $month . ': ' . money($t['amount']) . ' (' . $t['orders'] . ' orders).');
    } elseif ($a === 'inv_paid') {
        q("UPDATE nf_corporate_invoices SET status = 'paid', paid_at = NOW() WHERE id = ?", [input_int('inv')]);
        flash('ok', 'Bill ada mark.');
    }
    redirect('admin/nf-corporate.php' . (input_int('view') ? '?view=' . input_int('view') : ''));
}
$accounts = q("SELECT c.*, (SELECT COUNT(*) FROM users u WHERE u.corporate_id = c.id) staff FROM nf_corporate c ORDER BY c.status, c.name")->fetchAll();
$view = input_int('view') ? q_one('SELECT * FROM nf_corporate WHERE id = ?', [input_int('view')]) : null;
$edit = input_int('edit') ? q_one('SELECT * FROM nf_corporate WHERE id = ?', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'name' => '', 'contact_name' => '', 'phone' => '', 'email' => '', 'address' => '', 'credit_limit' => 50000];
admin_header('Corporate accounts', 'nf-corporate');
echo nf_admin_bar('corporate');
if ($view):
    $staff = q('SELECT id, name, phone FROM users WHERE corporate_id = ? ORDER BY name', [$view['id']])->fetchAll();
    $orders = q("SELECT b.id, b.completed_at, b.billed_amount, u.name, c.name cat FROM bookings b JOIN users u ON u.id = b.customer_id LEFT JOIN categories c ON c.id = b.category_id WHERE u.corporate_id = ? AND b.billed_via = 'corporate' ORDER BY b.id DESC LIMIT 50", [$view['id']])->fetchAll();
    $invoices = q('SELECT * FROM nf_corporate_invoices WHERE corporate_id = ? ORDER BY month DESC', [$view['id']])->fetchAll();
    $cur = corporate_month_total((int)$view['id']);
    admin_card_start($view['name'], '<a class="text-sm font-bold underline" href="' . e(url('admin/nf-corporate.php')) . '">← Sab accounts</a>'); ?>
    <div class="grid gap-4 md:grid-cols-3">
      <div class="rounded-2xl bg-slate-50 p-4 text-sm"><p><b><?= e($view['contact_name']) ?></b></p><p><?= e($view['phone']) ?> · <?= e($view['email']) ?></p><p class="text-slate-500"><?= e($view['address']) ?></p></div>
      <div class="rounded-2xl bg-ink p-4 text-white"><p class="text-xs font-bold uppercase text-brand-300">Is mahine (<?= date('M Y') ?>)</p><p class="text-2xl font-extrabold"><?= money($cur['amount']) ?></p><p class="text-xs text-slate-300"><?= $cur['orders'] ?> orders · limit <?= money($view['credit_limit']) ?></p></div>
      <form method="post" class="rounded-2xl border border-slate-200 p-4"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="view" value="<?= (int)$view['id'] ?>"><label class="label">Bill banayein (mahina)</label><div class="flex gap-2"><input type="month" class="field !py-2" name="month" value="<?= date('Y-m') ?>"><button name="action" value="invoice" class="btn btn-primary !py-2">Bill</button></div></form>
    </div>
    <h3 class="mt-6 font-extrabold text-ink">Employees (<?= count($staff) ?>)</h3>
    <form method="post" class="mt-2 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="view" value="<?= (int)$view['id'] ?>"><input class="field !w-56 !py-2" name="phone" placeholder="Employee ka number 03XX..." required><button name="action" value="link" class="btn btn-dark !py-2">Jorein</button></form>
    <div class="mt-3 flex flex-wrap gap-2"><?php foreach ($staff as $s): ?><form method="post" class="flex items-center gap-2 rounded-full bg-slate-100 py-1 pl-3 pr-1 text-sm"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="view" value="<?= (int)$view['id'] ?>"><b><?= e($s['name']) ?></b> <span class="text-slate-500"><?= e($s['phone']) ?></span><button name="action" value="unlink" class="grid h-7 w-7 place-items-center rounded-full bg-white text-rose-600" aria-label="Hatayein"><i class="fa-solid fa-xmark"></i></button></form><?php endforeach; ?><?php if (!$staff): ?><p class="text-sm text-slate-400">Abhi koi employee nahi</p><?php endif; ?></div>
    <h3 class="mt-6 font-extrabold text-ink">Bills</h3>
    <table class="tbl mt-2"><tr><th>Mahina</th><th>Orders</th><th>Raqam</th><th>Status</th><th></th></tr><?php foreach ($invoices as $i): ?><tr><td><?= e(date('M Y', strtotime($i['month'] . '-01'))) ?></td><td><?= (int)$i['orders'] ?></td><td><b><?= money($i['amount']) ?></b></td><td class="font-bold <?= $i['status'] === 'paid' ? 'text-emerald-600' : 'text-amber-600' ?>"><?= e($i['status']) ?></td><td><?php if ($i['status'] !== 'paid'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="inv" value="<?= (int)$i['id'] ?>"><input type="hidden" name="view" value="<?= (int)$view['id'] ?>"><button name="action" value="inv_paid" class="btn btn-green !px-3 !py-1.5 text-xs">Ada ho gaya</button></form><?php endif; ?></td></tr><?php endforeach; ?><?php if (!$invoices): ?><tr><td colspan="5" class="text-slate-400">Abhi koi bill nahi</td></tr><?php endif; ?></table>
    <h3 class="mt-6 font-extrabold text-ink">Company ke orders</h3>
    <table class="tbl mt-2"><tr><th>#</th><th>Employee</th><th>Service</th><th>Bill</th><th>Tareekh</th></tr><?php foreach ($orders as $o): ?><tr><td><a class="underline" href="<?= e(url('admin/booking.php?id=' . $o['id'])) ?>">#<?= (int)$o['id'] ?></a></td><td><?= e($o['name']) ?></td><td><?= e($o['cat']) ?></td><td><?= money($o['billed_amount']) ?></td><td class="text-xs text-slate-500"><?= e(date('d M Y', strtotime($o['completed_at']))) ?></td></tr><?php endforeach; ?><?php if (!$orders): ?><tr><td colspan="5" class="text-slate-400">Abhi koi order nahi</td></tr><?php endif; ?></table>
    <?php admin_card_end();
else:
admin_card_start('Accounts'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Company</th><th>Rabta</th><th>Employees</th><th>Is mahine</th><th>Limit</th><th>Status</th><th></th></tr>
<?php foreach ($accounts as $c): $m = corporate_month_total((int)$c['id']); if ($c['is_demo']) { $m['amount'] = (float)q_val('SELECT amount FROM nf_corporate_invoices WHERE corporate_id = ? AND month = ?', [$c['id'], date('Y-m')]); } ?><tr><td class="font-bold"><a class="underline" href="?view=<?= (int)$c['id'] ?>"><?= e($c['name']) ?></a><?= nf_demo_badge($c) ?></td><td class="text-xs"><?= e($c['contact_name']) ?><br><?= e($c['phone']) ?></td><td><?= (int)$c['staff'] ?></td><td><?= money($m['amount']) ?></td><td><?= money($c['credit_limit']) ?></td><td><?= $c['status'] === 'active' ? '<span class="font-bold text-emerald-600">Active</span>' : '<span class="text-slate-400">Paused</span>' ?></td>
<td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?view=<?= (int)$c['id'] ?>">Kholein</a> <a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$c['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $c['status'] === 'active' ? 'Pause' : 'Active' ?></button></form></td></tr><?php endforeach; ?>
<?php if (!$accounts): ?><tr><td colspan="7" class="text-slate-400">Abhi koi account nahi</td></tr><?php endif; ?>
</table></div>
<p class="mt-3 text-xs text-slate-500">Company ke employee jab order karte hain to un se cash nahi liya jata: kaam ke baad technician ko raqam BulaoJi wallet mein milti hai aur mahine ke aakhir mein company ko aik bill jata hai (credit limit tak).</p>
<?php admin_card_end(); admin_card_start($edit ? 'Account edit' : 'Naya corporate account'); ?>
<form method="post" class="grid gap-3 md:grid-cols-3"><?= csrf_field() ?><input type="hidden" name="action" value="account"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div><label class="label">Company / dukaan</label><input class="field" name="name" value="<?= e($v['name']) ?>" required></div>
  <div><label class="label">Rabta (naam)</label><input class="field" name="contact_name" value="<?= e($v['contact_name']) ?>"></div>
  <div><label class="label">Phone</label><input class="field" name="phone" value="<?= e($v['phone']) ?>"></div>
  <div><label class="label">Email (bill ke liye)</label><input class="field" type="email" name="email" value="<?= e($v['email']) ?>"></div>
  <div><label class="label">Pata</label><input class="field" name="address" value="<?= e($v['address']) ?>"></div>
  <div><label class="label">Mahana credit limit (Rs)</label><input class="field" name="credit_limit" value="<?= e((float)$v['credit_limit']) ?>"></div>
  <div class="flex items-end gap-2"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/nf-corporate.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<?php admin_card_end(); endif; admin_footer();
