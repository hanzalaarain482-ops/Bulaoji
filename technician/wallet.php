<?php
/** Platform fee wallet: see what you owe, pay every night, upload payment proof. Works even while suspended. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$t = current_technician();
if (is_post() && in_array(input('form'), ['payout', 'fee_wallet'], true)) {
    csrf_check();
    try {
        $pdo = db();
        $pdo->beginTransaction();
        q('SELECT id FROM technicians WHERE id = ? FOR UPDATE', [$me['id']]);
        $bal = wallet_balance('technician', $me['id']);
        if (input('form') === 'fee_wallet') {
            $amt = round(min($bal, max(0, tech_fee_balance($me['id']))), 2);
            if ($amt <= 0) {
                throw new RuntimeException('Wallet mein balance ya fee baqi nahi.');
            }
            wallet_add('technician', $me['id'], -$amt, 'fee_pay', null, 'Platform fee');
            $pdo->commit();
            tech_fee_paid_online($me['id'], $amt, null, 'Wallet');
            flash('ok', money($amt) . ' fee wallet se ada ho gayi.');
        } else {
            $amt = round((float)input('amount'), 2);
            $acc = mb_substr(input('account'), 0, 250);
            if ($amt < (float)setting('min_payout', 500)) {
                throw new RuntimeException('Kam se kam ' . money(setting('min_payout', 500)) . ' withdraw karein.');
            }
            if ($amt > $bal) {
                throw new RuntimeException('Wallet mein itna balance nahi.');
            }
            if ($acc === '') {
                throw new RuntimeException('Account likhein (JazzCash / Easypaisa / bank).');
            }
            if (tech_fee_balance($me['id']) > 0) {
                throw new RuntimeException('Pehle platform fee ada karein (wallet se ada kar sakte hain).');
            }
            wallet_add('technician', $me['id'], -$amt, 'payout', null, $acc);
            q('INSERT INTO payout_requests (technician_id, amount, account) VALUES (?, ?, ?)', [$me['id'], $amt, $acc]);
            q('UPDATE technicians SET payout_account = ? WHERE id = ?', [$acc, $me['id']]);
            $pdo->commit();
            notify_admins('Withdraw request', $t['name'] . ': ' . money($amt) . ' → ' . $acc, 'admin/payments.php');
            flash('ok', 'Withdraw request bhej di. Admin jald bhej dega.');
        }
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        flash('error', $e->getMessage());
    }
    redirect('technician/wallet.php');
}
if (is_post()) {
    csrf_check();
    $amount = (float)input('amount');
    $method = mb_substr(input('method'), 0, 60);
    $ref = mb_substr(input('reference'), 0, 120);
    try {
        if ($amount < 1) {
            throw new RuntimeException('Raqam likhein.');
        }
        if ($ref === '') {
            throw new RuntimeException('Transaction ID / reference likhein.');
        }
        if (q_val("SELECT COUNT(*) FROM fee_payments WHERE technician_id = ? AND status = 'pending'", [$me['id']]) >= 3) {
            throw new RuntimeException('Pehle wali payments approve hone ka intezar karein.');
        }
        $proof = save_upload('proof', 'private/payments', BJ_DOC_TYPES, 6);
        q("INSERT INTO fee_payments (technician_id, amount, method, reference, proof_path) VALUES (?, ?, ?, ?, ?)", [$me['id'], $amount, $method, $ref, $proof]);
        notify_admins('Fee payment aayi', $t['name'] . ' ne ' . money($amount) . ' (' . $method . ') bheje. Approve karein.', 'admin/finance.php');
        flash('ok', 'Payment bhej di gayi. Admin approve karte hi balance update ho jayega.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('technician/wallet.php');
}
$balance = tech_fee_balance($me['id']);
$overdue = tech_fee_overdue($me['id']);
$todayFee = tech_fee_today($me['id']);
$ledger = q("SELECT l.*, b.final_price FROM fee_ledger l LEFT JOIN bookings b ON b.id = l.booking_id WHERE l.technician_id = ? ORDER BY l.id DESC LIMIT 40", [$me['id']])->fetchAll();
$payments = q('SELECT * FROM fee_payments WHERE technician_id = ? ORDER BY id DESC LIMIT 10', [$me['id']])->fetchAll();
$earn = wallet_balance('technician', $me['id']);
$etx = q("SELECT * FROM wallet_tx WHERE owner_type = 'technician' AND owner_id = ? ORDER BY id DESC LIMIT 15", [$me['id']])->fetchAll();
$gws = gateways_available();
$plan = tech_active_plan($me['id']);
app_header('Wallet & platform fee', ['back' => 'technician/index.php']);
?>
<?php if ((int)$t['fee_suspended'] === 1): ?>
  <div class="mb-4 rounded-2xl bg-rose-600 p-4 text-sm font-bold text-white"><i class="fa-solid fa-ban mr-1"></i> <?= e(BJ_FEE_SUSPEND_MESSAGE) ?></div>
<?php endif; ?>
<div class="overflow-hidden rounded-3xl bg-gradient-to-br from-ink to-ink-800 p-6 text-white shadow-xl">
  <p class="text-xs font-bold uppercase tracking-widest text-brand-300">Platform fee baqi</p>
  <p class="mt-1 text-5xl font-extrabold"><?= money(max(0, $balance)) ?></p>
  <div class="mt-4 grid grid-cols-2 gap-3 text-sm">
    <div class="rounded-2xl bg-white/10 p-3"><p class="text-slate-300">Aaj ki fee</p><p class="text-lg font-extrabold"><?= money($todayFee) ?></p></div>
    <div class="rounded-2xl <?= $overdue > 0 ? 'bg-rose-500/80' : 'bg-white/10' ?> p-3"><p class="text-slate-200">Purani (overdue)</p><p class="text-lg font-extrabold"><?= money($overdue) ?></p></div>
  </div>
  <p class="mt-4 text-xs text-slate-300">Har mukammal order par <?= e(rtrim(rtrim(number_format(tech_commission_percent($me['id']), 2), '0'), '.')) ?>% fee. Rozana raat ada karein. Agle din <?= (int)setting('fee_check_hour', 9) ?> baje tak approve na hui to account suspend ho jayega.</p>
</div>

<div class="card mt-4 p-5">
  <div class="flex items-center justify-between"><div><p class="text-xs font-bold uppercase tracking-wider text-slate-400">Online kamai wallet</p><p class="text-3xl font-extrabold text-ink"><?= money($earn) ?></p></div><a href="<?= e(url('technician/plans.php')) ?>" class="rounded-full bg-brand-50 px-3 py-1.5 text-xs font-extrabold text-ink ring-1 ring-brand-200"><i class="fa-solid fa-crown"></i> <?= $plan ? e($plan['name']) : 'Plan lein' ?></a></div>
  <p class="mt-1 text-xs text-slate-500">Jab customer online / wallet se pay kare ya promo lagaye, woh raqam yahan aati hai aur fee khud is mein se kat jati hai.</p>
  <?php if ($earn > 0 && $balance > 0): ?>
    <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="form" value="fee_wallet"><button class="btn btn-dark w-full">Fee wallet se ada karein (<?= money(min($earn, $balance)) ?>)</button></form>
  <?php endif; ?>
  <?php if ($earn >= (float)setting('min_payout', 500)): ?>
    <form method="post" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="form" value="payout">
      <div class="grid grid-cols-[1fr_2fr] gap-2"><input class="field" name="amount" inputmode="numeric" value="<?= (int)floor($earn) ?>"><input class="field" name="account" value="<?= e($t['payout_account']) ?>" placeholder="JazzCash 03XX..., naam"></div>
      <button class="btn btn-light w-full">Withdraw request</button></form>
  <?php else: ?><p class="mt-2 text-xs text-slate-400">Kam se kam <?= money(setting('min_payout', 500)) ?> par withdraw kar sakte hain.</p><?php endif; ?>
  <?php if ($etx): ?><details class="mt-3 text-sm"><summary class="cursor-pointer font-bold text-slate-500">Wallet hisaab</summary><div class="mt-2 divide-y divide-slate-100"><?php foreach ($etx as $x): $plus = (float)$x['amount'] > 0; ?><div class="flex justify-between py-2"><span><?= e(wallet_kind_label($x['kind'])) ?><br><span class="text-xs text-slate-400"><?= e(date('d M, h:i A', strtotime($x['created_at']))) ?> <?= e($x['note']) ?></span></span><b class="<?= $plus ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $plus ? '+' : '-' ?><?= money(abs((float)$x['amount'])) ?></b></div><?php endforeach; ?></div></details><?php endif; ?>
</div>

<?php if ($gws && $balance > 0): ?>
<form method="post" action="<?= e(url('pay/start.php')) ?>" class="card mt-4 space-y-3 p-5"><?= csrf_field() ?><input type="hidden" name="purpose" value="tech_fee">
  <h3 class="font-extrabold text-ink">Fee online ada karein (foran approve)</h3>
  <div class="grid grid-cols-[1fr_1.4fr] gap-2"><input class="field" name="amount" inputmode="numeric" value="<?= (int)ceil($balance) ?>"><select class="field" name="gateway"><?php foreach ($gws as $gw => $l): ?><option value="<?= e($gw) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <button class="btn btn-primary w-full">Abhi pay karein <i class="fa-solid fa-arrow-right"></i></button>
</form>
<?php endif; ?>

<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Fee kahan bhejein?</h3>
  <pre class="mt-2 whitespace-pre-wrap rounded-2xl bg-slate-50 p-4 font-sans text-sm font-semibold text-slate-700"><?= e(setting('fee_payment_accounts')) ?></pre>
</div>

<form method="post" enctype="multipart/form-data" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?>
  <h3 class="font-extrabold text-ink">Payment ki tasdeeq bhejein</h3>
  <div class="grid grid-cols-2 gap-3">
    <div><label class="label">Raqam (Rs)</label><input class="field" name="amount" inputmode="numeric" value="<?= (int)ceil(max(0, $balance)) ?>" required></div>
    <div><label class="label">Tareeqa</label><select class="field" name="method"><option>JazzCash</option><option>Easypaisa</option><option>Bank transfer</option><option>Cash to office</option></select></div>
  </div>
  <div><label class="label">Transaction ID</label><input class="field" name="reference" placeholder="Masalan 0123456789" required></div>
  <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-slate-300 px-4 py-3 text-sm font-semibold text-slate-500"><i class="fa-solid fa-receipt text-ink"></i><span class="fname">Screenshot lagayein</span><input type="file" name="proof" accept="image/*,application/pdf" class="hidden" onchange="this.parentNode.querySelector('.fname').textContent=this.files[0]?'✓ '+this.files[0].name:''"></label>
  <button class="btn btn-primary w-full">Payment bhej di <i class="fa-solid fa-paper-plane"></i></button>
</form>

<?php if ($payments): ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Meri payments</h3>
  <div class="mt-3 divide-y divide-slate-100">
    <?php foreach ($payments as $p): $c = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'][$p['status']] ?? 'bg-slate-100'; ?>
      <div class="flex items-center justify-between py-3 text-sm"><div><p class="font-bold"><?= money($p['amount']) ?> · <?= e($p['method']) ?></p><p class="text-xs text-slate-500"><?= e(date('d M, h:i A', strtotime($p['created_at']))) ?><?= $p['admin_note'] ? ' · ' . e($p['admin_note']) : '' ?></p></div><span class="rounded-full px-2.5 py-1 text-xs font-bold <?= $c ?>"><?= e(ucfirst($p['status'])) ?></span></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Hisaab (ledger)</h3>
  <div class="mt-3 divide-y divide-slate-100">
    <?php if (!$ledger): ?><p class="py-4 text-center text-sm text-slate-400">Abhi koi entry nahi</p><?php endif; ?>
    <?php foreach ($ledger as $l): $debit = $l['type'] === 'commission'; ?>
      <div class="flex items-center justify-between py-3 text-sm"><div><p class="font-bold"><?= $debit ? 'Fee: ' . e($l['note']) : ($l['type'] === 'payment' ? 'Payment approve' : 'Adjustment: ' . e($l['note'])) ?></p><p class="text-xs text-slate-500"><?= e(date('d M Y', strtotime($l['ledger_date']))) ?><?= $l['final_price'] ? ' · order ' . money($l['final_price']) : '' ?></p></div><span class="font-extrabold <?= $debit ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $debit ? '-' : '+' ?><?= money($l['amount']) ?></span></div>
    <?php endforeach; ?>
  </div>
</div>
<?php app_footer('wallet'); ?>
