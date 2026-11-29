<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
feature_require('loyalty');
$val = (float)setting('nf_points_value', 1);
$min = max(1, (int)setting('nf_points_min_redeem', 200));
if (is_post()) {
    csrf_check();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pts = (int)q_val('SELECT loyalty_points FROM users WHERE id = ? FOR UPDATE', [$me['id']]);
        $use = input_int('points') ?: $pts;
        $use = min($use, $pts);
        if ($use < $min) {
            throw new RuntimeException('Kam se kam ' . $min . ' points chahiye.');
        }
        $rs = round($use * $val, 2);
        q('INSERT INTO nf_loyalty_tx (customer_id, points, kind, note) VALUES (?, ?, ?, ?)', [$me['id'], -$use, 'redeem', money($rs) . ' wallet mein']);
        q('UPDATE users SET loyalty_points = loyalty_points - ? WHERE id = ?', [$use, $me['id']]);
        q('INSERT INTO wallet_tx (owner_type, owner_id, amount, kind, note) VALUES (?, ?, ?, ?, ?)', ['customer', $me['id'], $rs, 'loyalty', $use . ' points']);
        $pdo->commit();
        flash('ok', $use . ' points = ' . money($rs) . ' wallet mein aa gaye 🎉');
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        flash('error', $e->getMessage());
    }
    redirect('customer/loyalty.php');
}
$pts = (int)q_val('SELECT loyalty_points FROM users WHERE id = ?', [$me['id']]);
$tx = q('SELECT * FROM nf_loyalty_tx WHERE customer_id = ? AND is_demo = 0 ORDER BY id DESC LIMIT 40', [$me['id']])->fetchAll();
$per = (int)setting('nf_points_per_100', 5);
app_header('Loyalty points', ['back' => 'customer/profile.php']);
?>
<div class="overflow-hidden rounded-3xl bg-gradient-to-br from-amber-400 to-orange-500 p-6 text-ink shadow-lg">
  <p class="text-xs font-extrabold uppercase tracking-widest">Mere points</p>
  <p class="mt-1 text-5xl font-extrabold bj-notr"><?= number_format($pts) ?> 🪙</p>
  <p class="mt-1 text-sm font-bold">= <?= money($pts * $val) ?> · har Rs 100 ke order par <?= $per ?> points</p>
  <form method="post" class="mt-4"><?= csrf_field() ?><button class="btn w-full bg-ink text-white" <?= $pts < $min ? 'disabled' : '' ?>><?= $pts < $min ? 'Redeem ke liye ' . $min . ' points chahiye' : 'Sab points wallet mein dalein (' . money($pts * $val) . ')' ?></button></form>
</div>
<?php if ($pts < $min): ?><div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200"><div class="h-full rounded-full bg-amber-500" style="width: <?= round($pts / $min * 100) ?>%"></div></div><p class="mt-1 text-center text-xs font-bold text-slate-500"><?= $min - $pts ?> points aur</p><?php endif; ?>
<div class="card mt-4 p-5"><h3 class="font-extrabold text-ink">History</h3>
<div class="mt-2 divide-y divide-slate-100">
<?php foreach ($tx as $t): ?><div class="flex items-center justify-between py-2 text-sm"><span><?= e($t['note']) ?><br><span class="text-xs text-slate-400"><?= e(time_ago($t['created_at'])) ?></span></span><b class="<?= $t['points'] > 0 ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $t['points'] > 0 ? '+' : '' ?><?= (int)$t['points'] ?></b></div><?php endforeach; ?>
<?php if (!$tx): ?><p class="py-4 text-center text-sm text-slate-400">Order mukammal karein, points khud milenge.</p><?php endif; ?>
</div></div>
<?php app_footer('profile');
