<?php
/** Monthly plans: pay once, lower (or zero) commission on every order for the month. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
if (is_post()) {
    csrf_check();
    $plan = q_one("SELECT * FROM plans WHERE id = ? AND status = 'active' AND price > 0", [input_int('plan_id')]);
    try {
        if (!$plan) {
            throw new RuntimeException('Plan nahi mila.');
        }
        $pdo = db();
        $pdo->beginTransaction();
        q('SELECT id FROM technicians WHERE id = ? FOR UPDATE', [$me['id']]);
        if (wallet_balance('technician', $me['id']) < (float)$plan['price']) {
            $pdo->rollBack();
            throw new RuntimeException('Wallet mein itna balance nahi. Online pay karein.');
        }
        wallet_add('technician', $me['id'], -(float)$plan['price'], 'subscription', null, $plan['name']);
        $pdo->commit();
        plan_activate($me['id'], (int)$plan['id'], 'wallet');
        flash('ok', $plan['name'] . ' active ho gaya!');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('technician/plans.php');
}
$plans = q("SELECT * FROM plans WHERE status = 'active' AND price > 0 ORDER BY sort_order, price")->fetchAll();
$active = tech_active_plan($me['id']);
$gws = gateways_available();
$wallet = wallet_balance('technician', $me['id']);
$monthJobs = q_one("SELECT COUNT(*) n, COALESCE(SUM(final_price),0) gmv FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at > NOW() - INTERVAL 30 DAY", [$me['id']]);
app_header('Monthly plans', ['back' => 'technician/wallet.php']);
?>
<div class="overflow-hidden rounded-3xl bg-gradient-to-br from-ink to-ink-800 p-6 text-white shadow-xl">
  <p class="text-xs font-bold uppercase tracking-widest text-brand-300">Abhi aap ka commission</p>
  <p class="mt-1 text-5xl font-extrabold"><?= e(rtrim(rtrim(number_format(tech_commission_percent($me['id']), 2), '0'), '.')) ?>%</p>
  <p class="mt-2 text-sm text-slate-300"><?= $active ? e($active['name']) . ' · ' . e(date('d M Y', strtotime($active['ends_at']))) . ' tak' : 'Koi plan nahi (normal commission)' ?></p>
  <p class="mt-3 text-xs text-slate-400">Pichle 30 din: <?= (int)$monthJobs['n'] ?> jobs, <?= money($monthJobs['gmv']) ?> kamai.</p>
</div>
<div class="mt-4 space-y-3">
<?php foreach ($plans as $p): $save = (float)$monthJobs['gmv'] * (commission_percent() - (float)$p['commission_percent']) / 100 - (float)$p['price']; ?>
  <div class="card p-5">
    <div class="flex items-start justify-between gap-3"><div><h3 class="text-lg font-extrabold text-ink"><i class="fa-solid fa-crown text-brand-500"></i> <?= e($p['name']) ?></h3><p class="text-sm text-slate-500"><?= e($p['description']) ?></p></div><div class="text-right"><p class="text-2xl font-extrabold text-ink"><?= money($p['price']) ?></p><p class="text-xs font-bold text-slate-400"><?= (int)$p['days'] ?> din</p></div></div>
    <p class="mt-2 text-sm font-bold text-emerald-700">Commission sirf <?= e(rtrim(rtrim((string)$p['commission_percent'], '0'), '.')) ?>%<?= $save > 0 ? ' · pichle mahine jitna kaam ho to taqreeban ' . money($save) . ' bachat' : '' ?></p>
    <div class="mt-3 grid gap-2 <?= $gws ? 'grid-cols-2' : '' ?>">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-dark w-full !py-2.5 text-sm" <?= $wallet < (float)$p['price'] ? 'disabled' : '' ?>>Wallet se (<?= money($wallet) ?>)</button></form>
      <?php if ($gws): ?><form method="post" action="<?= e(url('pay/start.php')) ?>" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="purpose" value="subscription"><input type="hidden" name="plan_id" value="<?= (int)$p['id'] ?>"><select name="gateway" class="field !px-2 !py-2 text-xs"><?php foreach ($gws as $gw => $l): ?><option value="<?= e($gw) ?>"><?= e($l) ?></option><?php endforeach; ?></select><button class="btn btn-primary !px-3 !py-2 text-sm">Pay</button></form><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$plans): ?><div class="card p-6 text-center text-slate-500">Abhi koi plan available nahi.</div><?php endif; ?>
</div>
<p class="mt-4 text-center text-xs text-slate-400">Cash mein plan lena ho to support se rabta karein, admin aap ko plan de dega.</p>
<?php app_footer('wallet'); ?>
