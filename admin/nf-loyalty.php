<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'adjust') {
        $u = q_one("SELECT id, name FROM users WHERE phone = ? AND role = 'customer'", [normalize_phone(input('phone'))]);
        $pts = input_int('points');
        if (!$u || $pts === 0) {
            flash('error', 'Customer ka number aur points (+ ya -) likhein.');
        } else {
            q('INSERT INTO nf_loyalty_tx (customer_id, points, kind, note) VALUES (?, ?, ?, ?)', [$u['id'], $pts, 'admin', mb_substr(input('note'), 0, 200) ?: 'Admin']);
            q('UPDATE users SET loyalty_points = GREATEST(0, loyalty_points + ?) WHERE id = ?', [$pts, $u['id']]);
            notify('customer', (int)$u['id'], ($pts > 0 ? '+' : '') . $pts . ' loyalty points', input('note') ?: 'Admin ki taraf se', 'customer/loyalty.php', 'payment');
            flash('ok', $u['name'] . ': ' . $pts . ' points.');
        }
    } else {
        nf_save_settings(['nf_points_per_100' => 'int', 'nf_points_value' => 'float', 'nf_points_min_redeem' => 'int']);
    }
    redirect('admin/nf-loyalty.php');
}
$top = q("SELECT id, name, phone, loyalty_points FROM users WHERE role = 'customer' AND loyalty_points > 0 ORDER BY loyalty_points DESC LIMIT 20")->fetchAll();
$tx = q('SELECT l.*, u.name FROM nf_loyalty_tx l LEFT JOIN users u ON u.id = l.customer_id ORDER BY l.id DESC LIMIT 60')->fetchAll();
$st = q_one('SELECT COALESCE(SUM(CASE WHEN points > 0 THEN points END),0) given, COALESCE(-SUM(CASE WHEN kind = \'redeem\' THEN points END),0) redeemed FROM nf_loyalty_tx WHERE is_demo = 0');
$per = (int)setting('nf_points_per_100', 5);
$val = (float)setting('nf_points_value', 1);
admin_header('Loyalty points', 'nf-loyalty');
echo nf_admin_bar('loyalty');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3"><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Points diye gaye</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= number_format((float)$st['given']) ?></p></div><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Redeem (wallet mein)</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= number_format((float)$st['redeemed']) ?></p><p class="text-xs text-slate-500">= <?= money($st['redeemed'] * $val) ?></p></div><div class="rounded-2xl bg-ink p-5 text-white"><p class="text-xs font-bold uppercase text-brand-300">Hisaab</p><p class="mt-1 text-lg font-extrabold">Rs 100 = <?= $per ?> points · 1 point = Rs <?= e($val) ?></p><p class="text-xs text-slate-300">Yaani <?= e(round($per * $val, 1)) ?>% cashback</p></div></div>
<div class="grid gap-6 xl:grid-cols-2">
<?php admin_card_start('Settings');
echo nf_settings_form(['nf_points_per_100' => ['Har Rs 100 par points', 'int', ''], 'nf_points_value' => ['1 point = kitne Rs', 'float', ''], 'nf_points_min_redeem' => ['Kam se kam kitne points redeem', 'int', '']]);
admin_card_end(); admin_card_start('Points dein / kaatein'); ?>
<form method="post" class="grid gap-3 sm:grid-cols-3"><?= csrf_field() ?><input type="hidden" name="action" value="adjust"><div><label class="label">Customer ka number</label><input class="field" name="phone" required></div><div><label class="label">Points (+/-)</label><input class="field" name="points" placeholder="50" required></div><div><label class="label">Wajah</label><input class="field" name="note" placeholder="Eid bonus"></div><div><button class="btn btn-dark">Save</button></div></form>
<?php admin_card_end(); ?>
</div>
<div class="grid gap-6 xl:grid-cols-2">
<?php admin_card_start('Top customers'); ?>
<table class="tbl"><tr><th>Customer</th><th>Points</th><th>Qeemat</th></tr><?php foreach ($top as $t): ?><tr><td><b><?= e($t['name']) ?></b><br><span class="text-xs text-slate-500"><?= e($t['phone']) ?></span></td><td class="font-extrabold"><?= number_format((int)$t['loyalty_points']) ?></td><td><?= money($t['loyalty_points'] * $val) ?></td></tr><?php endforeach; ?><?php if (!$top): ?><tr><td colspan="3" class="text-slate-400">Abhi kisi ke paas points nahi</td></tr><?php endif; ?></table>
<?php admin_card_end(); admin_card_start('Points ki history'); ?>
<table class="tbl"><tr><th>Customer</th><th>Points</th><th>Kya</th><th>Waqt</th></tr><?php foreach ($tx as $t): ?><tr><td><?= nf_name($t) ?></td><td class="font-bold <?= $t['points'] > 0 ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $t['points'] > 0 ? '+' : '' ?><?= (int)$t['points'] ?></td><td class="text-xs"><?= e($t['kind']) ?> · <?= e($t['note']) ?></td><td class="text-xs text-slate-500"><?= e(time_ago($t['created_at'])) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<?php admin_footer();
