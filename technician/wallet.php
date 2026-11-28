<?php
/** Platform fee wallet: see what you owe, pay every night, upload payment proof. Works even while suspended. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$t = current_technician();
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
  <p class="mt-4 text-xs text-slate-300">Har mukammal order par <?= e(commission_percent()) ?>% fee. Rozana raat ada karein. Agle din <?= (int)setting('fee_check_hour', 9) ?> baje tak approve na hui to account suspend ho jayega.</p>
</div>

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
