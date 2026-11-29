<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
const NF_COLORS = ['emerald' => 'Hara (Eid/Ramzan)', 'amber' => 'Sunehri', 'sky' => 'Neela', 'rose' => 'Gulabi', 'violet' => 'Jamni'];
if (is_post()) {
    csrf_check();
    $id = input_int('id');
    if (input('action') === 'toggle') {
        q("UPDATE promo_codes SET status = IF(status = 'active', 'paused', 'active') WHERE id = ? AND festival IS NOT NULL", [$id]);
    } else {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('code')));
        $fest = mb_substr(input('festival'), 0, 60);
        if (strlen($code) < 3 || $fest === '') {
            flash('error', 'Code (3+ harf) aur festival ka naam likhein.');
            redirect('admin/nf-festival.php');
        }
        $color = array_key_exists(input('banner_color'), NF_COLORS) ? input('banner_color') : 'emerald';
        $vals = [$code, mb_substr(input('title'), 0, 150) ?: $fest . ' offer', input('discount_type') === 'percent' ? 'percent' : 'flat', max(0, (float)input('discount_value')),
            input('max_discount') !== '' ? max(0, (float)input('max_discount')) : null, max(0, (float)input('min_order')), max(1, input_int('per_user_limit', 1)),
            input('starts_at') ? date('Y-m-d H:i:s', strtotime(input('starts_at'))) : null, input('ends_at') ? date('Y-m-d H:i:s', strtotime(input('ends_at'))) : null, $fest, $color];
        try {
            if ($id) {
                q('UPDATE promo_codes SET code=?, title=?, discount_type=?, discount_value=?, max_discount=?, min_order=?, per_user_limit=?, starts_at=?, ends_at=?, festival=?, banner_color=? WHERE id = ?', array_merge($vals, [$id]));
            } else {
                q('INSERT INTO promo_codes (code, title, discount_type, discount_value, max_discount, min_order, per_user_limit, starts_at, ends_at, festival, banner_color) VALUES (?,?,?,?,?,?,?,?,?,?,?)', $vals);
            }
            flash('ok', 'Festival offer save: ' . $code);
        } catch (PDOException $e) {
            flash('error', 'Ye code pehle se maujood hai.');
        }
    }
    redirect('admin/nf-festival.php');
}
$rows = q('SELECT p.*, (SELECT COALESCE(SUM(discount),0) FROM promo_redemptions r WHERE r.promo_id = p.id) given FROM promo_codes p WHERE p.festival IS NOT NULL ORDER BY p.starts_at')->fetchAll();
$edit = input_int('edit') ? q_one('SELECT * FROM promo_codes WHERE id = ? AND festival IS NOT NULL', [input_int('edit')]) : null;
$v = $edit ?: ['id' => 0, 'code' => '', 'title' => '', 'festival' => '', 'discount_type' => 'flat', 'discount_value' => 200, 'max_discount' => '', 'min_order' => 1000, 'per_user_limit' => 1, 'starts_at' => '', 'ends_at' => '', 'banner_color' => 'emerald'];
admin_header('Coupons + festival offers', 'nf-festival');
echo nf_admin_bar('festival');
admin_card_start($edit ? 'Offer edit: ' . $edit['code'] : 'Naya festival offer', '<a class="text-sm font-bold text-ink underline" href="' . e(url('admin/promos.php')) . '">Aam promo codes</a>'); ?>
<form method="post" class="grid gap-3 md:grid-cols-4"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
  <div><label class="label">Festival</label><input class="field" name="festival" value="<?= e($v['festival']) ?>" placeholder="Eid ul Adha" required></div>
  <div><label class="label">Code</label><input class="field uppercase" name="code" value="<?= e($v['code']) ?>" placeholder="EIDADHA" required></div>
  <div class="md:col-span-2"><label class="label">Banner par text</label><input class="field" name="title" value="<?= e($v['title']) ?>" placeholder="Eid Mubarak! Rs 200 off"></div>
  <div><label class="label">Type</label><select class="field" name="discount_type"><option value="flat" <?= $v['discount_type'] === 'flat' ? 'selected' : '' ?>>Flat Rs</option><option value="percent" <?= $v['discount_type'] === 'percent' ? 'selected' : '' ?>>Percent %</option></select></div>
  <div><label class="label">Value</label><input class="field" name="discount_value" value="<?= e((float)$v['discount_value']) ?>"></div>
  <div><label class="label">Max discount (% ke liye)</label><input class="field" name="max_discount" value="<?= e($v['max_discount'] !== null && $v['max_discount'] !== '' ? (float)$v['max_discount'] : '') ?>"></div>
  <div><label class="label">Min order</label><input class="field" name="min_order" value="<?= e((float)$v['min_order']) ?>"></div>
  <div><label class="label">Shuru</label><input class="field" type="datetime-local" name="starts_at" value="<?= $v['starts_at'] ? e(date('Y-m-d\TH:i', strtotime($v['starts_at']))) : '' ?>"></div>
  <div><label class="label">Khatam</label><input class="field" type="datetime-local" name="ends_at" value="<?= $v['ends_at'] ? e(date('Y-m-d\TH:i', strtotime($v['ends_at']))) : '' ?>"></div>
  <div><label class="label">Har customer kitni baar</label><input class="field" name="per_user_limit" value="<?= (int)$v['per_user_limit'] ?>"></div>
  <div><label class="label">Banner ka rang</label><select class="field" name="banner_color"><?php foreach (NF_COLORS as $k => $l): ?><option value="<?= $k ?>" <?= $v['banner_color'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="flex items-end gap-2 md:col-span-4"><button class="btn btn-primary">Save</button><?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/nf-festival.php')) ?>">Naya</a><?php endif; ?></div>
</form>
<p class="mt-3 text-xs text-slate-500">Jab feature ON ho aur offer ki tareekh chal rahi ho, customer app ke home par rangeen banner aata hai ("code copy karein"). Feature OFF ho to festival codes kaam nahi karte.</p>
<?php admin_card_end(); admin_card_start('Festival offers'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Festival</th><th>Code</th><th>Discount</th><th>Waqt</th><th>Istemal</th><th>Kul discount</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $p): $live = $p['status'] === 'active' && (!$p['starts_at'] || strtotime($p['starts_at']) <= time()) && (!$p['ends_at'] || strtotime($p['ends_at']) >= time()); ?><tr>
  <td class="font-bold"><?= e($p['festival']) ?><br><span class="text-xs font-normal text-slate-500"><?= e($p['title']) ?></span></td><td class="font-mono font-bold"><?= e($p['code']) ?></td>
  <td><?= $p['discount_type'] === 'percent' ? e((float)$p['discount_value']) . '%' . ($p['max_discount'] ? ' (max ' . money($p['max_discount']) . ')' : '') : money($p['discount_value']) ?><br><span class="text-xs text-slate-500">min <?= money($p['min_order']) ?></span></td>
  <td class="text-xs text-slate-500"><?= $p['starts_at'] ? e(date('d M Y', strtotime($p['starts_at']))) : '—' ?> → <?= $p['ends_at'] ? e(date('d M Y', strtotime($p['ends_at']))) : '—' ?></td>
  <td><?= (int)$p['used_count'] ?></td><td><?= money($p['given']) ?></td>
  <td><?= $live ? '<span class="font-bold text-emerald-600">Chal raha</span>' : ($p['status'] === 'active' ? '<span class="text-sky-600">Tareekh ka intezar / khatam</span>' : '<span class="text-slate-400">Paused</span>') ?></td>
  <td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $p['status'] === 'active' ? 'Pause' : 'Start' ?></button></form></td>
</tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_footer();
