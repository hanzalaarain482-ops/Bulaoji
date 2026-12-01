<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $st = input('action') === 'block' ? 'blocked' : 'active';
    [$cw, $cp] = fr_scope_customer('users');
    if ($cw !== '' && !q_val("SELECT id FROM users WHERE id = ? AND role = 'customer'$cw", array_merge([input_int('id')], $cp))) {
        flash('error', 'This customer belongs to another city.');
        redirect('admin/customers.php');
    }
    q("UPDATE users SET status = ? WHERE id = ? AND role = 'customer'", [$st, input_int('id')]);
    flash('ok', 'Customer ' . $st);
    redirect('admin/customers.php?' . http_build_query(['q' => input('q')]));
}
$params = [];
$w = "role = 'customer'";
if (($s = input('q')) !== '') { $w .= ' AND (name LIKE ? OR phone LIKE ? OR email LIKE ?)'; $params = ["%$s%", "%$s%", "%$s%"]; }
$frSel = 0;
if (fr_on() || fr_admin_city() !== null) {
    [$cw, $cp] = fr_scope_customer('users');
    if ($cw === '' && ($frSel = input_int('city')) !== 0) {
        [$cw, $cp] = $frSel === -1 ? [' AND users.city_id IS NULL', []] : [' AND users.city_id = ?', [$frSel]];
    }
    $w .= $cw;
    $params = array_merge($params, $cp);
}
$total = (int)q_val("SELECT COUNT(*) FROM users WHERE $w", $params);
$p = paginate($total, 30);
$rows = q("SELECT users.*, (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = users.id) orders, (SELECT COALESCE(SUM(final_price),0) FROM bookings b WHERE b.customer_id = users.id AND b.status='completed') spent FROM users WHERE $w ORDER BY id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params)->fetchAll();
admin_header('Customers', 'customers');
admin_card_start("Customers ($total)", '<form class="flex flex-wrap gap-2">' . fr_city_select($frSel) . '<input class="field !w-56 !py-2" name="q" value="' . e(input('q')) . '" placeholder="Name, phone, email"><button class="btn btn-dark !py-2">Search</button></form>');
?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Name</th><?php if (fr_on()): ?><th>City</th><?php endif; ?><th>Phone</th><th>Email</th><th>Orders</th><th>Spent</th><th>Joined</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $u): ?><tr><td class="font-bold"><?= e($u['name']) ?></td><?php if (fr_on()): ?><td class="text-xs"><?= e(fr_city_name($u['city_id'] ? (int)$u['city_id'] : null) ?: '—') ?></td><?php endif; ?><td><?= e($u['phone']) ?></td><td><?= e($u['email']) ?></td><td><a class="underline" href="<?= e(url('admin/bookings.php?q=' . urlencode($u['phone']))) ?>"><?= (int)$u['orders'] ?></a></td><td><?= money($u['spent']) ?></td><td class="text-slate-500"><?= e(date('d M Y', strtotime($u['created_at']))) ?></td><td><?= e($u['status']) ?></td>
<td><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><input type="hidden" name="q" value="<?= e(input('q')) ?>"><?php if ($u['status'] === 'active'): ?><button name="action" value="block" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('Block?')">Block</button><?php else: ?><button name="action" value="unblock" class="btn btn-green !px-3 !py-1.5 text-xs">Unblock</button><?php endif; ?></form></td></tr><?php endforeach; ?>
</table></div><?= pagination_links($p) ?>
<?php admin_card_end(); admin_footer();
