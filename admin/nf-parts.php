<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    $id = input_int('id');
    try {
        if ($a === 'settings') {
            nf_save_settings(['nf_parts_delivery' => 'int']);
        } elseif ($a === 'part') {
            $img = save_upload('image', 'public/parts', BJ_IMAGE_TYPES, 4);
            $vals = [mb_substr(input('name'), 0, 150), input_int('category_id') ?: null, max(0, (float)input('price')), input_int('stock'), mb_substr(input('unit'), 0, 30) ?: 'piece'];
            if ($vals[0] === '') {
                throw new RuntimeException('Part ka naam likhein.');
            }
            if ($id) {
                q('UPDATE nf_parts SET name=?, category_id=?, price=?, stock=?, unit=? WHERE id = ?', array_merge($vals, [$id]));
            } else {
                q('INSERT INTO nf_parts (name, category_id, price, stock, unit) VALUES (?,?,?,?,?)', $vals);
                $id = (int)db()->lastInsertId();
            }
            if ($img) {
                q('UPDATE nf_parts SET image = ? WHERE id = ?', [$img, $id]);
            }
            flash('ok', 'Part save ho gaya.');
        } elseif ($a === 'toggle') {
            q("UPDATE nf_parts SET status = IF(status = 'active', 'hidden', 'active') WHERE id = ?", [$id]);
        } elseif (in_array($a, ['dispatched', 'delivered', 'cancelled'], true)) {
            $o = q_one('SELECT o.*, p.name FROM nf_part_orders o JOIN nf_parts p ON p.id = o.part_id WHERE o.id = ?', [$id]);
            if ($o && !in_array($o['status'], ['delivered', 'cancelled'], true)) {
                q('UPDATE nf_part_orders SET status = ? WHERE id = ?', [$a, $id]);
                if ($a === 'cancelled') {
                    q('UPDATE nf_parts SET stock = stock + ? WHERE id = ?', [$o['qty'], $o['part_id']]);
                }
                if (!$o['is_demo']) {
                    $msg = ['dispatched' => 'raste mein hai 🚚', 'delivered' => 'deliver ho gaya ✅', 'cancelled' => 'cancel ho gaya'][$a];
                    notify('technician', (int)$o['technician_id'], 'Parts order #' . $o['id'] . ' ' . $msg, $o['qty'] . ' x ' . $o['name'] . ' · ' . money($o['total']), 'technician/parts.php', 'account');
                }
                flash('ok', 'Order #' . $id . ': ' . $a);
            }
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/nf-parts.php');
}
$cats = q('SELECT id, name FROM categories ORDER BY sort_order, name')->fetchAll();
$parts = q('SELECT p.*, c.name cat, (SELECT COALESCE(SUM(qty),0) FROM nf_part_orders o WHERE o.part_id = p.id AND o.status <> \'cancelled\') sold FROM nf_parts p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.status, c.name, p.name')->fetchAll();
$orders = q("SELECT o.*, p.name part, t.name, t.phone FROM nf_part_orders o JOIN nf_parts p ON p.id = o.part_id LEFT JOIN technicians t ON t.id = o.technician_id ORDER BY o.status = 'pending' DESC, o.id DESC LIMIT 100")->fetchAll();
$edit = input_int('edit') ? q_one('SELECT * FROM nf_parts WHERE id = ?', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'name' => '', 'category_id' => null, 'price' => '', 'stock' => 10, 'unit' => 'piece'];
$sales = (float)q_val("SELECT COALESCE(SUM(total),0) FROM nf_part_orders WHERE status = 'delivered' AND is_demo = 0");
admin_header('Spare parts ki dukaan', 'nf-parts');
echo nf_admin_bar('parts');
admin_card_start('Orders', '<span class="text-sm font-bold text-slate-500">Deliver hue parts ki kul sale: ' . money($sales) . '</span>'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Technician</th><th>Part</th><th>Qty</th><th>Kul (delivery samait)</th><th>Pata</th><th>Status</th><th></th></tr>
<?php foreach ($orders as $o): ?><tr><td>#<?= (int)$o['id'] ?></td><td><?= nf_name($o) ?><br><span class="text-xs text-slate-500"><?= e($o['phone']) ?></span></td><td><?= e($o['part']) ?></td><td><?= (int)$o['qty'] ?></td><td><b><?= money($o['total']) ?></b><br><span class="text-xs text-slate-500"><?= $o['pay_mode'] === 'cod' ? 'Cash on delivery' : e($o['pay_mode']) ?></span></td><td class="max-w-[220px] text-xs text-slate-600"><?= e($o['address']) ?><?= $o['note'] ? '<br><i>' . e($o['note']) . '</i>' : '' ?></td>
<td><span class="font-bold <?= $o['status'] === 'pending' ? 'text-amber-600' : ($o['status'] === 'delivered' ? 'text-emerald-600' : 'text-slate-500') ?>"><?= e($o['status']) ?></span><br><span class="text-xs text-slate-400"><?= e(time_ago($o['created_at'])) ?></span></td>
<td class="whitespace-nowrap"><?php if (!in_array($o['status'], ['delivered', 'cancelled'], true)): ?><form method="post" class="inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><?php if ($o['status'] === 'pending'): ?><button name="action" value="dispatched" class="btn btn-light !px-3 !py-1.5 text-xs">Rawana</button><?php endif; ?><button name="action" value="delivered" class="btn btn-green !px-3 !py-1.5 text-xs">Deliver</button><button name="action" value="cancelled" class="btn btn-light !px-3 !py-1.5 text-xs" onclick="return confirm('Cancel?')">Cancel</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$orders): ?><tr><td colspan="8" class="text-slate-400">Abhi koi order nahi</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_card_start($edit ? 'Part edit' : 'Naya part'); ?>
<form method="post" enctype="multipart/form-data" class="grid gap-3 md:grid-cols-6"><?= csrf_field() ?><input type="hidden" name="action" value="part"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div class="md:col-span-2"><label class="label">Naam</label><input class="field" name="name" value="<?= e($v['name']) ?>" required></div>
  <div><label class="label">Service</label><select class="field" name="category_id"><option value="0">Aam</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Qeemat (Rs)</label><input class="field" name="price" value="<?= e($v['price']) ?>" required></div>
  <div><label class="label">Stock</label><input class="field" name="stock" value="<?= (int)$v['stock'] ?>"></div>
  <div><label class="label">Unit</label><input class="field" name="unit" value="<?= e($v['unit']) ?>"></div>
  <div class="md:col-span-3"><label class="label">Photo (optional)</label><input type="file" name="image" accept="image/*" class="field"></div>
  <div class="flex items-end gap-2"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/nf-parts.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<?php admin_card_end(); admin_card_start('Parts (' . count($parts) . ')'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th></th><th>Part</th><th>Service</th><th>Qeemat</th><th>Stock</th><th>Bika</th><th>Status</th><th></th></tr>
<?php foreach ($parts as $p): ?><tr><td><?= $p['image'] ? '<img src="' . e(upload_url($p['image'])) . '" class="h-10 w-10 rounded-lg object-cover" alt="">' : '<span class="grid h-10 w-10 place-items-center rounded-lg bg-slate-100 text-slate-400"><i class="fa-solid fa-gear"></i></span>' ?></td><td class="font-bold"><?= e($p['name']) ?></td><td><?= e($p['cat'] ?: 'Aam') ?></td><td><?= money($p['price']) ?> / <?= e($p['unit']) ?></td><td class="<?= (int)$p['stock'] <= 3 ? 'font-bold text-rose-600' : '' ?>"><?= (int)$p['stock'] ?></td><td><?= (int)$p['sold'] ?></td><td><?= $p['status'] === 'active' ? '<span class="font-bold text-emerald-600">Active</span>' : '<span class="text-slate-400">Hidden</span>' ?></td>
<td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $p['status'] === 'active' ? 'Chhupayein' : 'Dikhayein' ?></button></form></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Settings');
echo nf_settings_form(['nf_parts_delivery' => ['Delivery charge (Rs)', 'int', 'Har order par']]);
admin_card_end(); admin_footer();
