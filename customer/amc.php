<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
feature_require('amc');
if (is_post()) {
    csrf_check();
    $p = q_one("SELECT * FROM nf_amc_plans WHERE id = ? AND status = 'active'", [input_int('plan')]);
    if (!$p) {
        flash('error', 'Plan nahi mila.');
    } elseif (q_val("SELECT id FROM nf_amc_subs WHERE customer_id = ? AND plan_id = ? AND status IN ('pending','active') AND is_demo = 0", [$me['id'], $p['id']])) {
        flash('error', 'Ye plan aap ke paas pehle se hai.');
    } elseif (input('pay') === 'wallet') {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$me['id']]);
            if (wallet_balance('customer', $me['id']) < (float)$p['price']) {
                throw new RuntimeException('Wallet mein ' . money($p['price']) . ' nahi. Pehle top-up karein.');
            }
            q('INSERT INTO nf_amc_subs (customer_id, plan_id, visits_total, amount, status) VALUES (?, ?, ?, ?, ?)', [$me['id'], $p['id'], $p['visits'], $p['price'], 'pending']);
            $sid = (int)db()->lastInsertId();
            q('INSERT INTO wallet_tx (owner_type, owner_id, amount, kind, note) VALUES (?, ?, ?, ?, ?)', ['customer', $me['id'], -(float)$p['price'], 'amc', $p['name']]);
            $pdo->commit();
            amc_activate($sid, 'wallet');
            flash('ok', $p['name'] . ' active ho gaya ✅');
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash('error', $e->getMessage());
        }
    } else {
        q('INSERT INTO nf_amc_subs (customer_id, plan_id, visits_total, amount, status, paid_via) VALUES (?, ?, ?, ?, ?, ?)', [$me['id'], $p['id'], $p['visits'], $p['price'], 'pending', 'cash']);
        notify_admins('AMC request: ' . $p['name'], $me['name'] . ' ne plan maanga (cash/bank se ada karega).', 'admin/nf-amc.php');
        flash('ok', 'Request bhej di. Payment hone par admin plan active kar dega.');
    }
    redirect('customer/amc.php');
}
$plans = q("SELECT p.*, c.name cat, c.icon FROM nf_amc_plans p LEFT JOIN categories c ON c.id = p.category_id WHERE p.status = 'active' ORDER BY p.sort_order, p.id")->fetchAll();
$mine = q("SELECT s.*, p.name, p.discount_percent FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id WHERE s.customer_id = ? AND s.is_demo = 0 ORDER BY s.id DESC", [$me['id']])->fetchAll();
$wallet = wallet_balance('customer', $me['id']);
app_header('Mahana packages', ['back' => 'customer/profile.php']);
?>
<?php foreach ($mine as $s): ?>
  <div class="card mb-3 p-4 <?= $s['status'] === 'active' ? 'ring-2 ring-emerald-300' : '' ?>">
    <div class="flex items-center justify-between"><p class="font-extrabold text-ink"><?= e($s['name']) ?></p><span class="rounded-full px-2.5 py-1 text-xs font-bold <?= $s['status'] === 'active' ? 'bg-emerald-100 text-emerald-800' : ($s['status'] === 'pending' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-500') ?>"><?= e(['active' => 'Active', 'pending' => 'Payment ka intezar', 'expired' => 'Khatam', 'cancelled' => 'Cancel'][$s['status']] ?? $s['status']) ?></span></div>
    <?php if ($s['status'] === 'active'): ?>
      <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-emerald-500" style="width: <?= round($s['visits_used'] / max(1, $s['visits_total']) * 100) ?>%"></div></div>
      <p class="mt-2 text-xs font-bold text-slate-500"><?= (int)$s['visits_total'] - (int)$s['visits_used'] ?> visits baqi · <?= e((float)$s['discount_percent']) ?>% off · <?= e(date('d M Y', strtotime($s['ends_at']))) ?> tak</p>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<p class="mb-3 mt-2 text-sm text-slate-500">Aik dafa package lein, saal bhar / mahine bhar fikar se azaad. Har visit par discount khud lagta hai.</p>
<div class="space-y-3">
<?php foreach ($plans as $p): ?>
  <div class="card overflow-hidden">
    <div class="flex items-center gap-3 bg-gradient-to-br from-ink to-ink-800 p-4 text-white"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand-400 text-xl text-ink"><i class="<?= e($p['icon'] ?: 'fa-solid fa-file-contract') ?>"></i></span><div class="flex-1"><p class="text-lg font-extrabold"><?= e($p['name']) ?></p><p class="text-xs font-bold text-brand-300"><?= e($p['cat'] ?: 'Har service') ?> · <?= (int)$p['months'] ?> mahine</p></div><p class="text-right text-2xl font-extrabold"><?= money($p['price']) ?></p></div>
    <div class="p-4">
      <div class="grid grid-cols-2 gap-2 text-center"><div class="rounded-xl bg-slate-50 p-2"><p class="text-xl font-extrabold text-ink"><?= (int)$p['visits'] ?></p><p class="text-[11px] font-bold text-slate-500">Visits</p></div><div class="rounded-xl bg-emerald-50 p-2"><p class="text-xl font-extrabold text-emerald-700"><?= e((float)$p['discount_percent']) ?>%</p><p class="text-[11px] font-bold text-slate-500">Har visit par off</p></div></div>
      <?php if ($p['description']): ?><ul class="mt-3 space-y-1 text-sm text-slate-600"><?php foreach (array_filter(explode("\n", (string)$p['description'])) as $line): ?><li><i class="fa-solid fa-check text-emerald-500"></i> <?= e(trim($line)) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <form method="post" class="mt-4 grid grid-cols-2 gap-2"><?= csrf_field() ?><input type="hidden" name="plan" value="<?= (int)$p['id'] ?>">
        <button name="pay" value="wallet" class="btn btn-primary !py-2.5 text-sm" <?= $wallet < (float)$p['price'] ? 'disabled title="Wallet mein balance kam hai"' : '' ?>><i class="fa-solid fa-wallet"></i> Wallet se</button>
        <button name="pay" value="cash" class="btn btn-light !py-2.5 text-sm">Cash / bank</button>
      </form>
      <?php if ($wallet < (float)$p['price']): ?><p class="mt-2 text-center text-xs text-slate-500">Wallet: <?= money($wallet) ?> · <a class="font-bold underline" href="<?= e(url('customer/wallet.php')) ?>">Top-up</a></p><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$plans): ?><div class="card p-8 text-center text-slate-500">Abhi koi package nahi.</div><?php endif; ?>
</div>
<?php app_footer('profile');
