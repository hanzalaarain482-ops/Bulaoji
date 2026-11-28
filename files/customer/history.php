<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$rows = q("SELECT b.*, c.name AS category_name, c.icon, t.name AS tech_name FROM bookings b
           LEFT JOIN categories c ON c.id = b.category_id LEFT JOIN technicians t ON t.id = b.technician_id
           WHERE b.customer_id = ? ORDER BY b.id DESC LIMIT 100", [$me['id']])->fetchAll();
$spent = (float)q_val("SELECT COALESCE(SUM(COALESCE(final_price, customer_price)),0) FROM bookings WHERE customer_id = ? AND status = 'completed'", [$me['id']]);
app_header('Order history', ['back' => 'customer/index.php']);
?>
<div class="mb-4 grid grid-cols-2 gap-3">
  <div class="card p-4"><p class="label !mb-1">Orders</p><p class="text-2xl font-extrabold text-ink"><?= count($rows) ?></p></div>
  <div class="card p-4"><p class="label !mb-1">Kharch</p><p class="text-2xl font-extrabold text-ink"><?= money($spent) ?></p></div>
</div>
<?php if (!$rows): ?>
  <div class="py-16 text-center text-slate-400"><i class="fa-solid fa-receipt text-5xl"></i><p class="mt-4 font-semibold">Abhi koi order nahi</p><a href="<?= e(url('customer/request.php')) ?>" class="btn btn-primary mt-6">Pehli service mangwayein</a></div>
<?php endif; ?>
<div class="space-y-3">
<?php foreach ($rows as $r): $live = in_array($r['status'], ['searching', 'booked', 'accepted', 'arrived', 'in_progress'], true); ?>
  <a href="<?= e(url(($live ? 'customer/ride.php?id=' : 'customer/order.php?id=') . $r['id'])) ?>" class="card flex items-center gap-3 p-4">
    <span class="grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-ink"><i class="<?= e($r['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
    <span class="min-w-0 flex-1">
      <span class="block truncate font-extrabold text-ink"><?= e($r['category_name']) ?> <span class="text-xs font-semibold text-slate-400">#<?= (int)$r['id'] ?></span></span>
      <span class="block text-xs text-slate-500"><?= e(date('d M Y, h:i A', strtotime($r['created_at']))) ?><?= $r['tech_name'] ? ' · ' . e($r['tech_name']) : '' ?></span>
    </span>
    <span class="text-right"><span class="block font-extrabold text-ink"><?= money($r['final_price'] ?? $r['customer_price']) ?></span><?= status_badge($r['status']) ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php app_footer('history'); ?>
