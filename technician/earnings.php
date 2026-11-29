<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
if (!feature_on('earnings') && !feature_on('attendance')) {
    feature_require('earnings');
}
$t = current_technician();
if (is_post()) {
    csrf_check();
    $tg = input_int('target');
    q('UPDATE technicians SET daily_target = ? WHERE id = ?', [$tg > 0 ? min($tg, 1000000) : null, $me['id']]);
    flash('ok', 'Target saved.');
    redirect('technician/earnings.php');
}
$e = tech_earnings($me['id']);
$days = [];
for ($i = 6; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime("-$i day"))] = ['g' => 0.0, 'm' => 0];
}
foreach (q("SELECT DATE(completed_at) d, SUM(final_price) g FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= CURDATE() - INTERVAL 6 DAY GROUP BY d", [$me['id']])->fetchAll() as $r) {
    $days[$r['d']]['g'] = (float)$r['g'];
}
if (feature_on('attendance')) {
    foreach ($days as $d => &$v) {
        $v['m'] = attendance_minutes($me['id'], $d . ' 00:00:00', date('Y-m-d H:i:s', min(time(), strtotime($d . ' 23:59:59'))));
    }
    unset($v);
}
$max = max(1, max(array_column($days, 'g')));
$tg = tech_target($t);
$pc = $tg ? min(100, round($e['today']['gross'] / $tg * 100)) : 0;
$wallet = wallet_balance('technician', $me['id']);
app_header('My earnings', ['back' => 'technician/index.php']);
?>
<?php if (feature_on('earnings')): ?>
<div class="rounded-3xl bg-ink p-5 text-white shadow-lg">
  <p class="text-xs font-bold uppercase tracking-widest text-brand-300">Today’s earnings</p>
  <p class="mt-1 text-4xl font-extrabold"><?= money($e['today']['gross']) ?></p>
  <p class="text-sm text-slate-300"><?= (int)$e['today']['jobs'] ?> jobs · platform fee <?= money($e['today']['fee']) ?> · take-home <?= money($e['today']['gross'] - $e['today']['fee']) ?></p>
  <div class="mt-4 flex items-center justify-between text-xs font-bold"><span>🎯 Target <?= money($tg) ?></span><span><?= $pc ?>%</span></div>
  <div class="mt-1 h-3 overflow-hidden rounded-full bg-white/15"><div class="h-full rounded-full <?= $pc >= 100 ? 'bg-emerald-400' : 'bg-brand-400' ?>" style="width: <?= $pc ?>%"></div></div>
  <p class="mt-1 text-xs text-slate-300"><?= $pc >= 100 ? 'Congratulations! Today’s target reached 🎉' : money(max(0, $tg - $e['today']['gross'])) . ' more to earn' ?></p>
</div>
<div class="mt-3 grid grid-cols-2 gap-3">
  <div class="card p-4"><p class="text-[10px] font-bold uppercase text-slate-400">7 days</p><p class="text-xl font-extrabold text-ink"><?= money($e['week']['gross']) ?></p><p class="text-xs text-slate-500"><?= (int)$e['week']['jobs'] ?> jobs</p></div>
  <div class="card p-4"><p class="text-[10px] font-bold uppercase text-slate-400">This month</p><p class="text-xl font-extrabold text-ink"><?= money($e['month']['gross']) ?></p><p class="text-xs text-slate-500"><?= (int)$e['month']['jobs'] ?> jobs</p></div>
</div>
<?php endif; ?>
<div class="card mt-3 p-4">
  <p class="font-extrabold text-ink">Last 7 days</p>
  <div class="mt-3 flex h-36 items-end gap-2" role="img" aria-label="7-day earnings">
    <?php foreach ($days as $d => $v): ?>
      <div class="flex h-full flex-1 flex-col items-center justify-end gap-1">
        <?php if (feature_on('earnings')): ?><span class="text-[9px] font-bold text-slate-500"><?= $v['g'] ? number_format($v['g'] / 1000, 1) . 'k' : '' ?></span><div class="w-full rounded-t-lg <?= $d === date('Y-m-d') ? 'bg-brand-400' : 'bg-ink/80' ?>" style="height: <?= max(2, round($v['g'] / $max * 100)) ?>%"></div><?php endif; ?>
        <span class="text-[10px] font-bold text-slate-400"><?= e(date('D', strtotime($d))) ?></span>
        <?php if (feature_on('attendance')): ?><span class="text-[9px] font-bold <?= $v['m'] >= 30 ? 'text-emerald-600' : 'text-slate-300' ?>"><?= $v['m'] ? floor($v['m'] / 60) . 'h' . ($v['m'] % 60 ? str_pad((string)($v['m'] % 60), 2, '0', STR_PAD_LEFT) : '') : '—' ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (feature_on('attendance')): ?><p class="mt-2 text-xs text-slate-500"><i class="fa-solid fa-user-clock"></i> Online hours below. Total in 7 days <b><?= e(hours_label(array_sum(array_column($days, 'm')))) ?></b> online, <?= count(array_filter($days, static fn($v) => $v['m'] >= 30)) ?> days attended.</p><?php endif; ?>
</div>
<?php if (feature_on('earnings')): ?>
<form method="post" class="card mt-3 flex items-end gap-2 p-4"><?= csrf_field() ?><div class="flex-1"><label class="label">My daily target (Rs)</label><input class="field" name="target" inputmode="numeric" value="<?= (int)$tg ?>"></div><button class="btn btn-dark">Save</button></form>
<a href="<?= e(url('technician/wallet.php')) ?>" class="card mt-3 flex items-center gap-3 p-4"><i class="fa-solid fa-wallet text-ink"></i><span class="flex-1 font-bold">Earnings wallet (online earnings)</span><b><?= money($wallet) ?></b></a>
<?php endif; ?>
<?php app_footer('home');
