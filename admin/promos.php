<?php
/** Promo codes: flat or % discount, paid by BulaoJi (technician gets the full price). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $id = input_int('id');
    if (input('action') === 'toggle') {
        q("UPDATE promo_codes SET status = IF(status = 'active', 'paused', 'active') WHERE id = ?", [$id]);
    } else {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('code')));
        if (strlen($code) < 3) {
            flash('error', 'Code kam se kam 3 harf ka ho.');
            redirect('admin/promos.php');
        }
        $vals = [
            $code, mb_substr(input('title'), 0, 150) ?: null, input('discount_type') === 'percent' ? 'percent' : 'flat', max(0, (float)input('discount_value')),
            input('max_discount') !== '' ? max(0, (float)input('max_discount')) : null, max(0, (float)input('min_order')), input_int('category_id') ?: null,
            input('new_users_only') ? 1 : 0, input('usage_limit') !== '' ? max(0, input_int('usage_limit')) : null, max(1, input_int('per_user_limit', 1)),
            input('starts_at') ? date('Y-m-d H:i:s', strtotime(input('starts_at'))) : null, input('ends_at') ? date('Y-m-d H:i:s', strtotime(input('ends_at'))) : null,
        ];
        try {
            if ($id) {
                q('UPDATE promo_codes SET code=?, title=?, discount_type=?, discount_value=?, max_discount=?, min_order=?, category_id=?, new_users_only=?, usage_limit=?, per_user_limit=?, starts_at=?, ends_at=? WHERE id = ?', array_merge($vals, [$id]));
            } else {
                q('INSERT INTO promo_codes (code, title, discount_type, discount_value, max_discount, min_order, category_id, new_users_only, usage_limit, per_user_limit, starts_at, ends_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', $vals);
            }
            flash('ok', 'Promo save ho gaya: ' . $code);
        } catch (PDOException $e) {
            flash('error', 'Ye code pehle se maujood hai.');
        }
    }
    redirect('admin/promos.php');
}
$cats = q('SELECT id, name FROM categories ORDER BY sort_order, name')->fetchAll();
$promos = q('SELECT p.*, (SELECT COALESCE(SUM(discount),0) FROM promo_redemptions r WHERE r.promo_id = p.id) AS given FROM promo_codes p ORDER BY p.id DESC')->fetchAll();
$edit = input_int('edit') ? q_one('SELECT * FROM promo_codes WHERE id = ?', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'code' => '', 'title' => '', 'discount_type' => 'flat', 'discount_value' => 100, 'max_discount' => '', 'min_order' => 0, 'category_id' => null, 'new_users_only' => 0, 'usage_limit' => '', 'per_user_limit' => 1, 'starts_at' => '', 'ends_at' => ''];
admin_header('Promo codes', 'promos');
admin_card_start($edit ? 'Promo edit: ' . $edit['code'] : 'Naya promo code');
?>
<form method="post" class="grid gap-3 md:grid-cols-4"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div><label class="label">Code</label><input class="field uppercase" name="code" value="<?= e($v['code']) ?>" placeholder="WELCOME100" required></div>
  <div class="md:col-span-3"><label class="label">Title (customer ko dikhega)</label><input class="field" name="title" value="<?= e($v['title']) ?>" placeholder="Pehle order par Rs 100 off"></div>
  <div><label class="label">Type</label><select class="field" name="discount_type"><option value="flat" <?= $v['discount_type'] === 'flat' ? 'selected' : '' ?>>Flat Rs</option><option value="percent" <?= $v['discount_type'] === 'percent' ? 'selected' : '' ?>>Percent %</option></select></div>
  <div><label class="label">Value</label><input class="field" name="discount_value" value="<?= e((float)$v['discount_value']) ?>"></div>
  <div><label class="label">Max discount (Rs, % ke liye)</label><input class="field" name="max_discount" value="<?= e($v['max_discount'] !== null && $v['max_discount'] !== '' ? (float)$v['max_discount'] : '') ?>"></div>
  <div><label class="label">Min order (Rs)</label><input class="field" name="min_order" value="<?= e((float)$v['min_order']) ?>"></div>
  <div><label class="label">Service</label><select class="field" name="category_id"><option value="0">Sab services</option><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label class="label">Kul istemal limit</label><input class="field" name="usage_limit" value="<?= e($v['usage_limit'] ?? '') ?>" placeholder="khaali = unlimited"></div>
  <div><label class="label">Har customer kitni baar</label><input class="field" name="per_user_limit" value="<?= (int)$v['per_user_limit'] ?>"></div>
  <div class="flex items-end"><label class="flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="new_users_only" value="1" <?= (int)$v['new_users_only'] ? 'checked' : '' ?>> Sirf pehla order</label></div>
  <div><label class="label">Shuru</label><input class="field" type="datetime-local" name="starts_at" value="<?= $v['starts_at'] ? e(date('Y-m-d\TH:i', strtotime($v['starts_at']))) : '' ?>"></div>
  <div><label class="label">Khatam</label><input class="field" type="datetime-local" name="ends_at" value="<?= $v['ends_at'] ? e(date('Y-m-d\TH:i', strtotime($v['ends_at']))) : '' ?>"></div>
  <div class="flex items-end gap-2 md:col-span-2"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/promos.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<p class="mt-3 text-xs text-slate-500">Discount BulaoJi deta hai: technician ko poori qeemat milti hai (discount us ke wallet mein jata hai aur fee mein se kat jata hai).</p>
<?php admin_card_end(); admin_card_start('Sab promo codes'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Code</th><th>Discount</th><th>Min</th><th>Used</th><th>Kul discount diya</th><th>Waqt</th><th>Status</th><th></th></tr>
<?php foreach ($promos as $p): ?><tr>
  <td class="font-mono font-bold"><?= e($p['code']) ?><br><span class="font-sans text-xs text-slate-500"><?= e($p['title']) ?></span></td>
  <td><?= $p['discount_type'] === 'percent' ? e((float)$p['discount_value']) . '%' . ($p['max_discount'] ? ' (max ' . money($p['max_discount']) . ')' : '') : money($p['discount_value']) ?><?= $p['new_users_only'] ? '<br><span class="text-xs text-slate-500">pehla order</span>' : '' ?></td>
  <td><?= money($p['min_order']) ?></td><td><?= (int)$p['used_count'] ?><?= $p['usage_limit'] !== null ? ' / ' . (int)$p['usage_limit'] : '' ?></td><td><?= money($p['given']) ?></td>
  <td class="text-xs text-slate-500"><?= e($p['starts_at'] ?: '—') ?><br><?= e($p['ends_at'] ?: '—') ?></td>
  <td><?= $p['status'] === 'active' ? '<span class="font-bold text-emerald-600">Active</span>' : '<span class="text-slate-400">Paused</span>' ?></td>
  <td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $p['status'] === 'active' ? 'Pause' : 'Start' ?></button></form></td>
</tr><?php endforeach; ?>
<?php if (!$promos): ?><tr><td colspan="8" class="text-slate-400">Abhi koi promo nahi</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
