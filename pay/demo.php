<?php
/** Demo gateway for testing mode only (no real money). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role(['customer', 'technician']);
$op = q_one("SELECT * FROM online_payments WHERE ref = ? AND gateway = 'demo' AND owner_type = ? AND owner_id = ?", [input('ref'), $me['type'], $me['id']]);
if (!$op || !gateway_ready('demo')) {
    flash('error', 'Demo payment band hai.');
    redirect(home_for($me['type']));
}
app_header('Demo payment', ['back' => $me['type'] . '/wallet.php']);
?>
<div class="card p-6 text-center">
  <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-extrabold text-amber-800">TESTING MODE · asli paisa nahi</span>
  <p class="mt-5 text-sm font-bold text-slate-500">Raqam</p>
  <p class="text-4xl font-extrabold text-ink"><?= money($op['amount']) ?></p>
  <p class="mt-1 text-xs text-slate-400">Ref <?= e($op['ref']) ?></p>
  <form method="post" action="<?= e(url('pay/return.php?gw=demo&ref=' . $op['ref'])) ?>" class="mt-6 grid grid-cols-2 gap-3">
    <?= csrf_field() ?>
    <button name="result" value="cancel" class="btn btn-light">Cancel</button>
    <button name="result" value="paid" class="btn btn-green">Pay (demo)</button>
  </form>
</div>
<?php app_footer('', ['no_nav' => true]); ?>
