<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
feature_require('paylater');
if (is_post()) {
    csrf_check();
    try {
        $amt = paylater_pay_from_wallet(input_int('inst'), $me['id']);
        flash('ok', money($amt) . ' installment paid. Thank you!');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('customer/paylater.php');
}
$plans = q("SELECT p.*, c.name cat FROM nf_paylater p LEFT JOIN bookings b ON b.id = p.booking_id LEFT JOIN categories c ON c.id = b.category_id WHERE p.customer_id = ? AND p.is_demo = 0 ORDER BY p.id DESC", [$me['id']])->fetchAll();
$wallet = wallet_balance('customer', $me['id']);
app_header('My installments', ['back' => 'customer/profile.php']);
?>
<p class="mb-4 text-sm text-slate-500"><?= money(setting('nf_paylater_min', 3000)) ?> or more: choose "Pay later" during the job, and the bill is split into up to <?= (int)setting('nf_paylater_max_inst', 3) ?> installments, every 30 days. Wallet: <b><?= money($wallet) ?></b> · <a class="font-bold underline" href="<?= e(url('customer/wallet.php')) ?>">Top-up</a></p>
<?php foreach ($plans as $p): $inst = q('SELECT * FROM nf_paylater_inst WHERE plan_id = ? ORDER BY n', [$p['id']])->fetchAll(); ?>
  <div class="card mb-3 p-4">
    <div class="flex items-center justify-between"><p class="font-extrabold text-ink">Order #<?= (int)$p['booking_id'] ?> · <?= e($p['cat']) ?></p><span class="text-sm font-extrabold"><?= money($p['total']) ?></span></div>
    <div class="mt-3 space-y-2">
    <?php foreach ($inst as $i): $late = !$i['paid_at'] && strtotime($i['due_date']) < strtotime('today'); ?>
      <div class="flex items-center gap-3 rounded-2xl p-3 <?= $i['paid_at'] ? 'bg-emerald-50' : ($late ? 'bg-rose-50' : 'bg-slate-50') ?>">
        <span class="grid h-9 w-9 place-items-center rounded-full text-sm font-extrabold <?= $i['paid_at'] ? 'bg-emerald-500 text-white' : 'bg-white text-ink' ?>"><?= $i['paid_at'] ? '✓' : (int)$i['n'] ?></span>
        <div class="flex-1"><p class="text-sm font-bold"><?= money($i['amount']) ?></p><p class="text-xs <?= $late ? 'font-bold text-rose-600' : 'text-slate-500' ?>"><?= $i['paid_at'] ? 'Paid ' . e(date('d M', strtotime($i['paid_at']))) : ($late ? 'Late! ' : '') . e(date('d M Y', strtotime($i['due_date']))) . ' ' ?></p></div>
        <?php if (!$i['paid_at']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="inst" value="<?= (int)$i['id'] ?>"><button class="btn btn-primary !px-3 !py-2 text-xs" <?= $wallet < (float)$i['amount'] ? 'disabled' : '' ?>>Paid from wallet</button></form><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$plans): ?><div class="card p-8 text-center text-slate-500"><i class="fa-solid fa-calendar-days text-4xl text-slate-300"></i><p class="mt-3 font-bold">No installments due</p></div><?php endif; ?>
<?php app_footer('profile');
