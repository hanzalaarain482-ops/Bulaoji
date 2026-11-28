<?php
/** Customer wallet: balance, top-up (Safepay / JazzCash / Easypaisa), history, invite friends. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$balance = wallet_balance('customer', $me['id']);
$tx = q('SELECT * FROM wallet_tx WHERE owner_type = ? AND owner_id = ? ORDER BY id DESC LIMIT 40', ['customer', $me['id']])->fetchAll();
$gws = gateways_available();
$code = ensure_referral_code('customer', $me['id']);
$invite = url('register.php?ref=' . $code);
$shareText = 'BulaoJi app se mechanic, electrician, plumber minton mein bulayein! Mera code ' . $code . ' istemal karein aur ' . money(setting('referral_bonus_new', 100)) . ' bonus payein: ' . $invite;
$friends = (int)q_val('SELECT COUNT(*) FROM users WHERE referred_by = ?', [$me['id']]);
app_header('Wallet');
?>
<div class="overflow-hidden rounded-3xl bg-gradient-to-br from-ink to-ink-800 p-6 text-white shadow-xl">
  <p class="text-xs font-bold uppercase tracking-widest text-brand-300">BulaoJi wallet</p>
  <p class="mt-1 text-5xl font-extrabold"><?= money($balance) ?></p>
  <p class="mt-2 text-xs text-slate-300">Order ki payment wallet se karein. Cancel hone par refund bhi yahin aata hai.</p>
</div>

<?php if ($gws): ?>
<form method="post" action="<?= e(url('pay/start.php')) ?>" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="purpose" value="topup">
  <h3 class="font-extrabold text-ink">Paise dalein (top-up)</h3>
  <div class="grid grid-cols-4 gap-2"><?php foreach ([500, 1000, 2000, 5000] as $amt): ?><button type="button" class="btn btn-light !px-2 !py-2 text-sm" onclick="this.form.amount.value=<?= $amt ?>"><?= money($amt) ?></button><?php endforeach; ?></div>
  <div><label class="label">Raqam (Rs)</label><input class="field" name="amount" inputmode="numeric" value="1000" required></div>
  <div class="space-y-2">
    <?php $i = 0; foreach ($gws as $gw => $label): ?>
      <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-slate-200 px-4 py-3 has-[:checked]:border-ink"><input type="radio" name="gateway" value="<?= e($gw) ?>" <?= $i++ === 0 ? 'checked' : '' ?>><span class="font-bold"><?= e($label) ?></span></label>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary w-full">Top-up karein <i class="fa-solid fa-arrow-right"></i></button>
</form>
<?php else: ?>
  <div class="card mt-4 p-5 text-sm text-slate-500"><i class="fa-solid fa-circle-info mr-1"></i> Online top-up jald aa raha hai. Abhi order ki payment cash mein karein.</div>
<?php endif; ?>

<?php if (setting('referral_enabled', '1') === '1'): ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Dost ko bulao, <?= money(setting('referral_bonus_referrer', 100)) ?> kamao 🎁</h3>
  <p class="mt-1 text-sm text-slate-500">Aap ka dost is code se sign up kare aur pehla order mukammal kare, to aap ko <?= money(setting('referral_bonus_referrer', 100)) ?> aur dost ko <?= money(setting('referral_bonus_new', 100)) ?> wallet mein milenge.</p>
  <div class="mt-3 flex items-center justify-between rounded-2xl border-2 border-dashed border-brand-400 bg-brand-50 px-4 py-3"><span class="bj-notr font-mono text-2xl font-extrabold tracking-widest text-ink"><?= e($code) ?></span><button type="button" class="btn btn-dark !px-3 !py-2 text-sm" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?= e(json_encode($invite)) ?>);BJ.toast('Link copy ho gaya','ok')"><i class="fa-regular fa-copy"></i> Copy</button></div>
  <a class="btn btn-green mt-3 w-full" target="_blank" rel="noopener" href="https://wa.me/?text=<?= e(rawurlencode($shareText)) ?>"><i class="fa-brands fa-whatsapp"></i> WhatsApp par bhejein</a>
  <p class="mt-2 text-center text-xs font-bold text-slate-400"><?= $friends ?> dost join kar chuke</p>
</div>
<?php endif; ?>

<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Hisaab</h3>
  <div class="mt-3 divide-y divide-slate-100">
    <?php if (!$tx): ?><p class="py-4 text-center text-sm text-slate-400">Abhi koi entry nahi</p><?php endif; ?>
    <?php foreach ($tx as $t): $plus = (float)$t['amount'] > 0; ?>
      <div class="flex items-center justify-between py-3 text-sm"><div><p class="font-bold"><?= e(wallet_kind_label($t['kind'])) ?></p><p class="text-xs text-slate-500"><?= e(date('d M Y, h:i A', strtotime($t['created_at']))) ?><?= $t['note'] ? ' · ' . e($t['note']) : '' ?></p></div><span class="font-extrabold <?= $plus ? 'text-emerald-600' : 'text-rose-600' ?>"><?= $plus ? '+' : '-' ?><?= money(abs((float)$t['amount'])) ?></span></div>
    <?php endforeach; ?>
  </div>
</div>
<p class="mt-4 text-center text-xs text-slate-400"><a class="underline" href="<?= e(url('page.php?slug=refund-policy')) ?>">Refund policy</a> · <a class="underline" href="<?= e(url('page.php?slug=cancellation-policy')) ?>">Cancellation policy</a></p>
<?php app_footer('wallet'); ?>
