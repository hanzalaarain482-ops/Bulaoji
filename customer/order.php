<?php
/** Past order details. Chat is NOT shown here: once an order is finished its chat is closed for ever. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$b = booking_for(input_int('id'), $me);
if (!$b) {
    flash('error', 'Order nahi mila.');
    redirect('customer/history.php');
}
if (in_array($b['status'], ['searching', 'accepted', 'arrived', 'in_progress'], true)) {
    redirect('customer/ride.php?id=' . $b['id']);
}
$review = q_one('SELECT * FROM reviews WHERE booking_id = ?', [$b['id']]);
$timeline = array_filter([
    'Request' => $b['created_at'], 'Accepted' => $b['accepted_at'], 'Pohanch gaya' => $b['arrived_at'],
    'Kaam shuru' => $b['started_at'], 'Mukammal' => $b['completed_at'], 'Cancelled' => $b['cancelled_at'],
]);
app_header('Order #' . $b['id'], ['back' => 'customer/history.php']);
?>
<div class="card p-5">
  <div class="flex items-center justify-between"><h2 class="text-xl font-extrabold text-ink"><?= e($b['category_name']) ?></h2><?= status_badge($b['status']) ?></div>
  <p class="mt-2 text-sm text-slate-600"><?= nl2br(e($b['problem_details'])) ?></p>
  <p class="mt-3 text-sm text-slate-500"><i class="fa-solid fa-location-dot mr-1 text-rose-500"></i><?= e($b['customer_address']) ?></p>
  <?php if ($b['customer_image_path']): ?><img src="<?= e(upload_url($b['customer_image_path'])) ?>" alt="Problem photo" class="mt-3 max-h-48 rounded-2xl object-cover"><?php endif; ?>
  <div class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4">
    <div><p class="label !mb-0">Qeemat</p><p class="text-xl font-extrabold text-ink"><?= money($b['final_price'] ?? $b['customer_price']) ?></p></div>
    <div><p class="label !mb-0">Technician</p><p class="font-bold text-ink"><?= e($b['tech_name'] ?: '—') ?></p></div>
  </div>
</div>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Timeline</h3>
  <ol class="mt-3 space-y-3 border-l-2 border-slate-100 pl-4">
    <?php foreach ($timeline as $label => $time): ?>
      <li class="relative"><span class="absolute -left-[23px] top-1 h-3 w-3 rounded-full bg-brand-400 ring-4 ring-white"></span><p class="text-sm font-bold"><?= e($label) ?></p><p class="text-xs text-slate-500"><?= e(date('d M Y, h:i A', strtotime($time))) ?></p></li>
    <?php endforeach; ?>
  </ol>
  <?php if ($b['cancel_reason']): ?><p class="mt-3 text-sm text-slate-500">Wajah: <?= e($b['cancel_reason']) ?></p><?php endif; ?>
</div>
<?php if ($review): ?>
  <div class="card mt-4 p-5"><h3 class="font-extrabold text-ink">Aap ki rating</h3><p class="mt-2 text-2xl text-amber-400"><?= str_repeat('★', (int)$review['rating']) ?><span class="text-slate-200"><?= str_repeat('★', 5 - (int)$review['rating']) ?></span></p><?php if ($review['comment']): ?><p class="mt-1 text-sm text-slate-600"><?= e($review['comment']) ?></p><?php endif; ?></div>
<?php elseif ($b['status'] === 'completed'): ?>
  <a href="<?= e(url('customer/ride.php?id=' . $b['id'])) ?>" class="btn btn-primary mt-4 w-full">Rating dein</a>
<?php endif; ?>
<p class="mt-5 rounded-2xl bg-slate-100 p-4 text-center text-xs font-semibold text-slate-500"><i class="fa-solid fa-lock mr-1"></i> Ye order band ho chuka hai, is ki chat ab nahi khul sakti.</p>
<a href="<?= e(url('complaint.php?booking=' . $b['id'])) ?>" class="mt-3 block text-center text-sm font-bold text-rose-600">Is order ki complaint karein</a>
<?php app_footer('history'); ?>
