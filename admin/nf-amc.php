<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    $id = input_int('id');
    if ($a === 'plan') {
        $vals = [mb_substr(input('name'), 0, 150), input_int('category_id') ?: null, max(0, (float)input('price')), max(1, input_int('months', 1)), max(1, input_int('visits', 1)), min(100, max(0, (float)input('discount_percent'))), mb_substr(input('description'), 0, 2000), input_int('sort_order')];
        if ($vals[0] === '') {
            flash('error', 'Plan ka naam likhein.');
        } elseif ($id) {
            q('UPDATE nf_amc_plans SET name=?, category_id=?, price=?, months=?, visits=?, discount_percent=?, description=?, sort_order=? WHERE id = ?', array_merge($vals, [$id]));
            flash('ok', 'Plan update ho gaya.');
        } else {
            q('INSERT INTO nf_amc_plans (name, category_id, price, months, visits, discount_percent, description, sort_order) VALUES (?,?,?,?,?,?,?,?)', $vals);
            flash('ok', 'Naya plan ban gaya.');
        }
    } elseif ($a === 'toggle') {
        q("UPDATE nf_amc_plans SET status = IF(status = 'active', 'hidden', 'active') WHERE id = ?", [$id]);
    } elseif ($a === 'activate') {
        amc_activate($id, 'admin');
        flash('ok', 'Subscription active.');
    } elseif ($a === 'cancel') {
        q("UPDATE nf_amc_subs SET status = 'cancelled' WHERE id = ?", [$id]);
        flash('ok', 'Subscription cancel.');
    }
    redirect('admin/nf-amc.php');
}
$cats = q('SELECT id, name FROM categories ORDER BY sort_order, name')->fetchAll();
$plans = q("SELECT p.*, c.name cat, (SELECT COUNT(*) FROM nf_amc_subs s WHERE s.plan_id = p.id AND s.status = 'active') subs FROM nf_amc_plans p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.sort_order, p.id")->fetchAll();
$subs = q("SELECT s.*, p.name plan, u.name, u.phone FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id LEFT JOIN users u ON u.id = s.customer_id ORDER BY s.status = 'pending' DESC, s.id DESC LIMIT 100")->fetchAll();
$edit = input_int('edit') ? q_one('SELECT * FROM nf_amc_plans WHERE id = ?', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'name' => '', 'category_id' => null, 'price' => 2000, 'months' => 3, 'visits' => 2, 'discount_percent' => 15, 'description' => '', 'sort_order' => 0];
$income = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM nf_amc_subs WHERE status IN ('active','expired') AND is_demo = 0");
admin_header('AMC / mahana packages', 'nf-amc');
echo nf_admin_bar('amc');
admin_card_start($edit ? 'Plan edit' : 'Naya plan');
?>
<form method="post" class="grid gap-3 md:grid-cols-4"><?= csrf_field() ?><input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div class="md:col-span-2"><label class="label">Plan ka naam</label><input class="field" name="name" value="<?= e($v['name']) ?>" placeholder="AC Care: Saal bhar" required></div>
  <div><label class="label">Service</label><select class="field" name="category_id"><option value="0">Sab services</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Qeemat (Rs)</label><input class="field" name="price" value="<?= e((float)$v['price']) ?>"></div>
  <div><label class="label">Muddat (mahine)</label><input class="field" name="months" value="<?= (int)$v['months'] ?>"></div>
  <div><label class="label">Visits</label><input class="field" name="visits" value="<?= (int)$v['visits'] ?>"></div>
  <div><label class="label">Har visit par discount %</label><input class="field" name="discount_percent" value="<?= e((float)$v['discount_percent']) ?>"></div>
  <div><label class="label">Tarteeb</label><input class="field" name="sort_order" value="<?= (int)$v['sort_order'] ?>"></div>
  <div class="md:col-span-3"><label class="label">Tafseel (har line aik point)</label><textarea class="field" name="description" rows="3"><?= e($v['description']) ?></textarea></div>
  <div class="flex items-end gap-2"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/nf-amc.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<p class="mt-3 text-xs text-slate-500">Customer plan khareedta hai (wallet se, ya cash admin ko). Us service ki request par discount khud lagta hai (BulaoJi deta hai, technician ko poori qeemat milti hai) aur aik visit kam ho jata hai.</p>
<?php admin_card_end(); admin_card_start('Plans', '<span class="text-sm font-bold text-slate-500">Kul AMC aamdani: ' . money($income) . '</span>'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Plan</th><th>Service</th><th>Qeemat</th><th>Muddat</th><th>Visits</th><th>Discount</th><th>Active customers</th><th>Status</th><th></th></tr>
<?php foreach ($plans as $p): ?><tr><td class="font-bold"><?= e($p['name']) ?></td><td><?= e($p['cat'] ?: 'Sab') ?></td><td><?= money($p['price']) ?></td><td><?= (int)$p['months'] ?> mahine</td><td><?= (int)$p['visits'] ?></td><td><?= e((float)$p['discount_percent']) ?>%</td><td><?= (int)$p['subs'] ?></td><td><?= $p['status'] === 'active' ? '<span class="font-bold text-emerald-600">Active</span>' : '<span class="text-slate-400">Hidden</span>' ?></td>
<td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $p['status'] === 'active' ? 'Chhupayein' : 'Dikhayein' ?></button></form></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Customers ke subscriptions'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Customer</th><th>Plan</th><th>Visits</th><th>Muddat</th><th>Raqam</th><th>Status</th><th></th></tr>
<?php foreach ($subs as $s): ?><tr><td><?= nf_name($s) ?><br><span class="text-xs text-slate-500"><?= e($s['phone']) ?></span></td><td><?= e($s['plan']) ?></td><td><?= (int)$s['visits_used'] ?> / <?= (int)$s['visits_total'] ?></td><td class="text-xs text-slate-500"><?= $s['ends_at'] ? 'tak ' . e(date('d M Y', strtotime($s['ends_at']))) : '—' ?></td><td><?= money($s['amount']) ?><br><span class="text-xs text-slate-500"><?= e($s['paid_via']) ?></span></td>
<td><span class="font-bold <?= $s['status'] === 'active' ? 'text-emerald-600' : ($s['status'] === 'pending' ? 'text-amber-600' : 'text-slate-400') ?>"><?= e($s['status']) ?></span></td>
<td class="whitespace-nowrap"><?php if ($s['status'] === 'pending'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button name="action" value="activate" class="btn btn-green !px-3 !py-1.5 text-xs">Cash mil gaya: Active</button></form><?php endif; ?><?php if (in_array($s['status'], ['pending', 'active'], true)): ?> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button name="action" value="cancel" class="btn btn-light !px-3 !py-1.5 text-xs" onclick="return confirm('Cancel?')">Cancel</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$subs): ?><tr><td colspan="7" class="text-slate-400">Abhi koi subscription nahi</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
