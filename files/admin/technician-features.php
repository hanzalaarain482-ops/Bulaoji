<?php
/** Admin > Technician Features: everything about technicians in one short page (lists, switches, app-only login). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');

/** Features shown here: everything whose "who" is the technician, plus verification, photos and auto-block. */
$all = bj_app_features();
$keys = [];
foreach ($all as $k => $f) {
    $who = strtolower((string)($f['who'] ?? ''));
    if ($f['cat'] === 'Technicians' || in_array($k, ['tech_verify', 'photos', 'autoblock'], true) || $who === 'technician') {
        $keys[] = $k;
    }
}

if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'feature' && in_array(input('key'), $keys, true)) {
        app_feature_set(input('key'), input('on') === '1');
        flash('ok', $all[input('key')]['title'] . (input('on') === '1' ? ' is ON.' : ' is OFF.'));
    } elseif ($a === 'web_login') {
        $role = input('role') === 'customer' ? 'customer' : 'technician';
        set_setting('web_login_' . $role, input('on') === '1' ? '1' : '0');
        flash('ok', ucfirst($role) . 's ' . (input('on') === '1' ? 'can log in on the website and in the app.' : 'can now log in only from the app. The website login is closed for them.'));
    } elseif ($a === 'play') {
        foreach (['play_url_partner', 'play_url_customer'] as $k) {
            $v = trim(input($k));
            set_setting($k, preg_match('#^https://#', $v) ? mb_substr($v, 0, 250) : '');
        }
        flash('ok', 'App links saved.');
    }
    redirect('admin/technician-features.php');
}

$pending = (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'pending'");
$approved = (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'approved'");
$online = (int)q_val('SELECT COUNT(*) FROM technicians WHERE is_online = 1 AND last_seen_at > NOW() - INTERVAL 10 MINUTE');
$feeSusp = (int)q_val('SELECT COUNT(*) FROM technicians WHERE fee_suspended = 1');
$switch = static function (bool $on, string $label, array $hidden): string {
    $h = '<form method="post">' . csrf_field();
    foreach ($hidden as $n => $v) {
        $h .= '<input type="hidden" name="' . e($n) . '" value="' . e($v) . '">';
    }
    return $h . '<input type="hidden" name="on" value="' . ($on ? '0' : '1') . '"><button class="relative h-7 w-12 rounded-full ' . ($on ? 'bg-emerald-500' : 'bg-slate-300') . '" aria-label="' . e($label) . ': ' . ($on ? 'on' : 'off') . '"><span class="absolute top-1 h-5 w-5 rounded-full bg-white shadow ' . ($on ? 'right-1' : 'left-1') . '"></span></button></form>';
};
admin_header('Technician Features', 'technician-features');
?>
<div class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
  <?php foreach ([['Approved', $approved, 'admin/technicians.php?status=approved'], ['Online now', $online, 'admin/technicians.php?status=online'], ['Waiting', $pending, tv_on() ? 'admin/verification.php' : 'admin/technicians.php?status=pending'], ['Fee suspended', $feeSusp, 'admin/technicians.php?status=fee_suspended']] as [$l, $v, $h]): ?>
    <a href="<?= e(url($h)) ?>" class="rounded-xl bg-white p-3 ring-1 ring-slate-200"><p class="text-xl font-extrabold <?= $l === 'Waiting' && $v ? 'text-amber-600' : ($l === 'Fee suspended' && $v ? 'text-rose-600' : 'text-ink') ?>"><?= $v ?></p><p class="text-[11px] font-bold uppercase text-slate-500"><?= e($l) ?></p></a>
  <?php endforeach; ?>
</div>

<?php admin_card_start('Manage'); ?>
<div class="-mx-2 divide-y divide-slate-100">
  <?php foreach ([
      ['fa-screwdriver-wrench', 'All technicians', 'Approve, suspend, documents, fee', 'admin/technicians.php', $pending],
      ['fa-user-shield', 'Verification (3 steps)', tv_on() ? 'Documents, office visit, final approval' : 'Turn on “Technician 3-step verification” below', 'admin/verification.php', 0],
      ['fa-crown', 'Technician plans', 'Monthly plans with lower commission', 'admin/plans.php', 0],
      ['fa-sack-dollar', 'Platform fee', 'Daily fee, payment proofs, suspensions', 'admin/finance.php', 0],
  ] as [$i, $t, $d, $h, $b]): ?>
    <a href="<?= e(url($h)) ?>" class="flex items-center gap-3 px-2 py-3">
      <i class="fa-solid <?= $i ?> w-6 text-center text-lg text-slate-500"></i>
      <span class="min-w-0 flex-1"><span class="block text-sm font-bold text-ink"><?= e($t) ?></span><span class="block truncate text-xs text-slate-500"><?= e($d) ?></span></span>
      <?php if ($b): ?><span class="rounded-full bg-rose-500 px-2 text-[11px] font-bold text-white"><?= $b ?></span><?php endif; ?>
      <i class="fa-solid fa-chevron-right text-slate-300"></i>
    </a>
  <?php endforeach; ?>
</div>
<?php admin_card_end(); ?>

<?php admin_card_start('Technician features (on / off)'); ?>
<div class="-mx-2 divide-y divide-slate-100">
  <?php foreach ($keys as $k): $f = $all[$k]; $on = app_feature_on($k); ?>
    <div class="flex items-center gap-3 px-2 py-2.5">
      <i class="fa-<?= !empty($f['brand']) ? 'brands' : 'solid' ?> <?= e($f['icon']) ?> w-6 text-center text-slate-400"></i>
      <a href="<?= e(url($f['page'])) ?>" class="min-w-0 flex-1"><span class="block truncate text-sm font-bold text-ink"><?= e($f['title']) ?></span><span class="block truncate text-xs text-slate-500"><?= e($f['desc']) ?></span></a>
      <?= $switch($on, $f['title'], ['action' => 'feature', 'key' => $k]) ?>
    </div>
  <?php endforeach; ?>
</div>
<p class="mt-2 text-xs text-slate-500">Tap a name for its settings.</p>
<?php admin_card_end(); ?>

<?php admin_card_start('Website or app only'); ?>
<p class="mb-2 text-xs text-slate-500">Like inDrive: the website stays for the admin panel, and customers and technicians use only the app. The admin login is never closed.</p>
<div class="-mx-2 divide-y divide-slate-100">
  <?php foreach (['technician' => ['fa-screwdriver-wrench', 'Technicians can log in on the website'], 'customer' => ['fa-user', 'Customers can log in on the website']] as $r => [$i, $l]): $on = setting('web_login_' . $r, '1') === '1'; ?>
    <div class="flex items-center gap-3 px-2 py-2.5">
      <i class="fa-solid <?= $i ?> w-6 text-center text-slate-400"></i>
      <div class="min-w-0 flex-1"><p class="text-sm font-bold text-ink"><?= e($l) ?></p><p class="text-xs text-slate-500"><?= $on ? 'Website and app' : 'App only: the website login is closed' ?></p></div>
      <?= $switch($on, $l, ['action' => 'web_login', 'role' => $r]) ?>
    </div>
  <?php endforeach; ?>
</div>
<details class="mt-2 text-sm"><summary class="cursor-pointer py-1 text-xs font-bold text-slate-500">Play Store links (shown when the website login is closed)</summary>
  <form method="post" class="mt-2 grid gap-2 sm:grid-cols-2"><?= csrf_field() ?><input type="hidden" name="action" value="play">
    <input class="field !py-2" name="play_url_partner" value="<?= e(setting('play_url_partner', '')) ?>" placeholder="Partner app link https://play.google.com/...">
    <input class="field !py-2" name="play_url_customer" value="<?= e(setting('play_url_customer', '')) ?>" placeholder="Customer app link https://play.google.com/...">
    <div class="sm:col-span-2"><button class="btn btn-primary !py-2 text-sm">Save links</button></div>
  </form>
</details>
<?php admin_card_end(); ?>
<?php admin_footer();
