<?php
/** Technician monthly subscription plans: pay a fixed fee, get lower commission. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'assign') {
        $tid = input_int('technician_id');
        $plan = q_one('SELECT * FROM plans WHERE id = ?', [input_int('plan_id')]);
        if ($plan && q_val('SELECT id FROM technicians WHERE id = ?', [$tid])) {
            plan_activate($tid, (int)$plan['id'], 'admin');
            flash('ok', 'Plan de diya gaya.');
        } else {
            flash('error', 'Technician ya plan nahi mila.');
        }
    } elseif (input('action') === 'end') {
        q('UPDATE tech_subscriptions SET ends_at = NOW() WHERE id = ?', [input_int('sub_id')]);
        flash('ok', 'Subscription khatam kar di.');
    } else {
        $id = input_int('id');
        $vals = [mb_substr(input('name'), 0, 120), max(0, (float)input('price')), max(1, input_int('days', 30)), max(0, min(100, (float)input('commission_percent'))), mb_substr(input('description'), 0, 500), input_int('sort_order'), input('status') === 'hidden' ? 'hidden' : 'active'];
        if ($vals[0] === '') {
            flash('error', 'Naam likhein.');
        } elseif ($id) {
            q('UPDATE plans SET name=?, price=?, days=?, commission_percent=?, description=?, sort_order=?, status=? WHERE id = ?', array_merge($vals, [$id]));
            flash('ok', 'Plan save.');
        } else {
            q('INSERT INTO plans (name, price, days, commission_percent, description, sort_order, status) VALUES (?,?,?,?,?,?,?)', $vals);
            flash('ok', 'Plan ban gaya.');
        }
    }
    redirect('admin/plans.php');
}
$plans = q('SELECT p.*, (SELECT COUNT(*) FROM tech_subscriptions s WHERE s.plan_id = p.id AND s.ends_at > NOW()) AS active_subs FROM plans p ORDER BY sort_order, id')->fetchAll();
$subs = q('SELECT s.*, p.name plan, t.name tech FROM tech_subscriptions s JOIN plans p ON p.id = s.plan_id JOIN technicians t ON t.id = s.technician_id ORDER BY s.ends_at > NOW() DESC, s.id DESC LIMIT 60')->fetchAll();
$techs = q("SELECT id, name, phone FROM technicians WHERE status = 'approved' ORDER BY name")->fetchAll();
$revenue = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM tech_subscriptions WHERE paid_via <> 'admin' AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
admin_header('Technician subscription plans', 'plans');
admin_card_start('Plans', '<span class="text-sm font-bold text-slate-500">Is mahine plan sales: ' . money($revenue) . '</span>');
?>
<p class="mb-3 text-sm text-slate-600">Bina plan ke technician par normal commission (<?= e(commission_percent()) ?>%) lagta hai. Plan lene par mahine bhar kam commission.</p>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Name</th><th>Price</th><th>Din</th><th>Commission %</th><th>Description</th><th>Order</th><th>Status</th><th>Active</th><th></th></tr>
<?php foreach (array_merge($plans, [['id' => 0, 'name' => '', 'price' => 0, 'days' => 30, 'commission_percent' => 5, 'description' => '', 'sort_order' => 9, 'status' => 'active', 'active_subs' => '']]) as $p): ?>
<tr><td colspan="9" class="!p-0"><form method="post" class="grid grid-cols-[1.2fr_.6fr_.5fr_.6fr_2fr_.4fr_.7fr_.4fr_auto] items-center gap-2 px-3 py-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
<input class="field !py-2 text-sm" name="name" value="<?= e($p['name']) ?>" placeholder="<?= $p['id'] ? '' : '+ Naya plan' ?>"><input class="field !py-2 text-sm" name="price" value="<?= e((float)$p['price']) ?>"><input class="field !py-2 text-sm" name="days" value="<?= (int)$p['days'] ?>"><input class="field !py-2 text-sm" name="commission_percent" value="<?= e((float)$p['commission_percent']) ?>"><input class="field !py-2 text-sm" name="description" value="<?= e($p['description']) ?>"><input class="field !py-2 text-sm" name="sort_order" value="<?= (int)$p['sort_order'] ?>">
<select class="field !py-2 text-sm" name="status"><option value="active" <?= $p['status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="hidden" <?= $p['status'] !== 'active' ? 'selected' : '' ?>>Hidden</option></select><span class="text-sm font-bold"><?= e($p['active_subs']) ?></span>
<button class="btn <?= $p['id'] ? 'btn-dark' : 'btn-primary' ?> !px-3 !py-2 text-xs"><?= $p['id'] ? 'Save' : 'Add' ?></button></form></td></tr>
<?php endforeach; ?></table></div>
<?php admin_card_end(); admin_card_start('Technician ko plan dein (cash / muft)'); ?>
<form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="assign">
<select class="field !w-72 !py-2" name="technician_id"><?php foreach ($techs as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name'] . ' · ' . $t['phone']) ?></option><?php endforeach; ?></select>
<select class="field !w-56 !py-2" name="plan_id"><?php foreach ($plans as $p): if ($p['price'] <= 0) continue; ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select><button class="btn btn-dark !py-2">Assign</button></form>
<?php admin_card_end(); admin_card_start('Subscriptions'); ?>
<table class="tbl"><tr><th>Technician</th><th>Plan</th><th>Commission</th><th>Shuru</th><th>Khatam</th><th>Paid</th><th></th></tr>
<?php foreach ($subs as $s): $active = strtotime($s['ends_at']) > time(); ?><tr><td><a class="underline" href="<?= e(url('admin/technician.php?id=' . $s['technician_id'])) ?>"><?= e($s['tech']) ?></a></td><td><?= e($s['plan']) ?></td><td><?= e((float)$s['commission_percent']) ?>%</td><td><?= e($s['starts_at']) ?></td><td class="<?= $active ? 'font-bold text-emerald-600' : 'text-slate-400' ?>"><?= e($s['ends_at']) ?></td><td><?= money($s['amount']) ?> · <?= e($s['paid_via']) ?></td><td><?php if ($active): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="sub_id" value="<?= (int)$s['id'] ?>"><button name="action" value="end" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('Khatam karein?')">End</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$subs): ?><tr><td colspan="7" class="text-slate-400">Abhi koi subscription nahi</td></tr><?php endif; ?></table>
<?php admin_card_end(); admin_footer();
