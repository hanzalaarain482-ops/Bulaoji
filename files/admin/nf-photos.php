<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$rows = q("SELECT p.*, b.id bid, t.name tech, c.name cat FROM booking_photos p JOIN bookings b ON b.id = p.booking_id LEFT JOIN technicians t ON t.id = b.technician_id LEFT JOIN categories c ON c.id = b.category_id ORDER BY p.id DESC LIMIT 120")->fetchAll();
$byBooking = [];
foreach ($rows as $r) {
    $byBooking[$r['bid']]['info'] = $r;
    $byBooking[$r['bid']][$r['kind']][] = $r;
}
$withBoth = (int)q_val("SELECT COUNT(DISTINCT booking_id) FROM booking_photos WHERE kind = 'after'");
$done = max(1, (int)q_val("SELECT COUNT(*) FROM bookings WHERE status = 'completed'"));
admin_header('Photo pehle aur baad', 'nf-photos');
echo nf_admin_bar('photos');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-2"><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Orders jin ki "after" photo hai</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= $withBoth ?></p></div><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Mukammal orders mein se</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= round($withBoth / $done * 100) ?>%</p></div></div>
<?php admin_card_start('Kaam ka saboot (naye pehle)'); ?>
<p class="mb-4 text-sm text-slate-500">ON ho to technician "Kaam shuru" se pehle <b>before</b> aur "Mukammal" se pehle <b>after</b> photo lagaye baghair aage nahi barh sakta. Customer ko bhi order mein dikhti hain.</p>
<div class="grid gap-4 md:grid-cols-2">
<?php foreach ($byBooking as $bid => $g): ?>
  <div class="rounded-2xl border border-slate-200 p-3"><p class="text-sm font-bold"><a class="underline" href="<?= e(url('admin/booking.php?id=' . $bid)) ?>">#<?= (int)$bid ?></a> · <?= e($g['info']['cat']) ?> · <?= e($g['info']['tech']) ?></p>
  <?php foreach (['before' => 'Pehle', 'after' => 'Baad'] as $k => $label): ?><p class="mt-2 text-[11px] font-bold uppercase text-slate-400"><?= $label ?></p><div class="flex gap-2 overflow-x-auto"><?php foreach ($g[$k] ?? [] as $p): ?><a href="<?= e(upload_url($p['file_path'])) ?>" target="_blank"><img src="<?= e(upload_url($p['file_path'])) ?>" class="h-20 w-20 flex-none rounded-xl object-cover" alt=""></a><?php endforeach; ?><?php if (empty($g[$k])): ?><span class="text-xs text-slate-400">—</span><?php endif; ?></div><?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php if (!$byBooking): ?><div class="rounded-2xl border border-dashed border-slate-300 p-6 text-sm text-slate-500">Abhi koi photo nahi. Technician job screen par "Before" / "After" photo laga sakte hain; yahan har order ki dono photos saath dikhengi.</div><?php endif; ?>
</div>
<?php admin_card_end(); admin_footer();
