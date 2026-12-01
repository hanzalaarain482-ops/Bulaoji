<?php
/** Language chooser (customer + technician app and website). */
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$back = input('back');
if ($back === '' || $back[0] !== '/' || strpos($back, '//') === 0) {
    $back = $me ? url(home_for($me['type'])) : url('index.php');
}
$cur = bj_lang();
app_header('Language', ['back' => $me ? ($me['type'] === 'technician' ? 'technician/profile.php' : 'customer/profile.php') : 'index.php']);
?>
<p class="mb-4 text-sm text-slate-500">Choose the language of the app. You can change it any time.</p>
<div class="card divide-y divide-slate-100 bj-notr">
  <?php foreach (bj_lang_enabled() as $code): $l = bj_lang_info($code); $on = $code === $cur; ?>
    <a href="<?= e(url('lang.php?l=' . $code . '&back=' . rawurlencode($back))) ?>" class="flex items-center gap-3 p-4 <?= $on ? 'bg-brand-50' : '' ?>">
      <span class="grid h-10 w-10 place-items-center rounded-full <?= $on ? 'bg-brand-400 text-ink' : 'bg-slate-100 text-slate-500' ?>"><i class="fa-solid <?= $on ? 'fa-check' : 'fa-language' ?>"></i></span>
      <span class="flex-1"><span class="block text-base font-extrabold text-ink" lang="<?= e($code) ?>" dir="<?= e($l['dir']) ?>"><?= e($l['native']) ?></span><span class="block text-xs font-semibold text-slate-500"><?= e($l['name']) ?></span></span>
    </a>
  <?php endforeach; ?>
</div>
<?php app_footer('profile', ['no_nav' => !$me]); ?>
