<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$rows = q("SELECT b.*, u.name AS customer_name, r.rating AS review_rating, r.comment AS review_comment
           FROM bookings b LEFT JOIN users u ON u.id = b.customer_id LEFT JOIN reviews r ON r.booking_id = b.id
           WHERE b.technician_id = ? AND b.status IN ('completed','cancelled') ORDER BY b.id DESC LIMIT 100", [$me['id']])->fetchAll();
$stats = q_one("SELECT COUNT(*) AS jobs, COALESCE(SUM(final_price),0) AS earned, COALESCE(SUM(commission),0) AS fee FROM bookings WHERE technician_id = ? AND status = 'completed'", [$me['id']]);
$week = (float)q_val("SELECT COALESCE(SUM(final_price),0) FROM bookings WHERE technician_id = ? AND status = 'completed' AND completed_at >= CURDATE() - INTERVAL 6 DAY", [$me['id']]);
app_header('My orders', ['back' => 'technician/index.php']);
?>
<div class="grid grid-cols-2 gap-3">
  <div class="card p-4"><p class="label !mb-1">Total earnings</p><p class="text-2xl font-extrabold text-ink"><?= money($stats['earned']) ?></p></div>
  <div class="card p-4"><p class="label !mb-1">This week</p><p class="text-2xl font-extrabold text-ink"><?= money($week) ?></p></div>
  <div class="card p-4"><p class="label !mb-1">Jobs</p><p class="text-2xl font-extrabold text-ink"><?= (int)$stats['jobs'] ?></p></div>
  <div class="card p-4"><p class="label !mb-1">Platform fee</p><p class="text-2xl font-extrabold text-ink"><?= money($stats['fee']) ?></p></div>
</div>
<div class="mt-5 space-y-3">
<?php if (!$rows): ?><p class="py-12 text-center text-slate-400">No completed orders yet</p><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="card p-4 <?= input_int('id') === (int)$r['id'] ? 'ring-2 ring-brand-400' : '' ?>">
    <div class="flex items-center justify-between"><p class="font-extrabold text-ink"><?= e($r['customer_name']) ?> <span class="text-xs text-slate-400">#<?= (int)$r['id'] ?></span></p><?= status_badge($r['status']) ?></div>
    <p class="mt-1 text-sm text-slate-600"><?= e(mb_strimwidth($r['problem_details'], 0, 90, '…')) ?></p>
    <div class="mt-2 flex items-center justify-between text-sm"><span class="text-slate-500"><?= e(date('d M, h:i A', strtotime($r['completed_at'] ?: $r['created_at']))) ?></span><span class="font-extrabold text-ink"><?= money($r['final_price']) ?></span></div>
    <?php if ($r['review_rating']): ?><p class="mt-2 text-sm text-amber-500"><?= str_repeat('★', (int)$r['review_rating']) ?> <span class="text-slate-500"><?= e($r['review_comment']) ?></span></p><?php endif; ?>
    <p class="mt-2 text-[11px] font-semibold text-slate-400"><i class="fa-solid fa-lock"></i> Chat closed</p>
  </div>
<?php endforeach; ?>
</div>
<?php app_footer('history'); ?>
