<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$b = booking_load(input_int('id'));
if (!$b) { flash('error', 'Order not found.'); redirect('admin/bookings.php'); }
fr_require_city(isset($b['city_id']) && $b['city_id'] ? (int)$b['city_id'] : null, 'admin/bookings.php');
if (is_post()) {
    csrf_check();
    try {
        booking_set_status($b, input('status'), $me, input('reason', 'Admin'));
        flash('ok', 'Order updated.');
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('admin/booking.php?id=' . $b['id']);
}
$offers = q('SELECT o.*, t.name FROM booking_offers o JOIN technicians t ON t.id = o.technician_id WHERE o.booking_id = ? ORDER BY o.id', [$b['id']])->fetchAll();
$chat = q('SELECT * FROM chat WHERE booking_id = ? ORDER BY id', [$b['id']])->fetchAll();
$calls = q('SELECT * FROM calls WHERE booking_id = ? ORDER BY id', [$b['id']])->fetchAll();
$review = q_one('SELECT * FROM reviews WHERE booking_id = ?', [$b['id']]);
admin_header('Order #' . $b['id'], 'bookings', ['map' => true]);
?>
<div class="grid gap-6 xl:grid-cols-2">
<div>
<?php admin_card_start('Detail', status_badge($b['status'])); ?>
  <dl class="grid grid-cols-2 gap-4 text-sm">
    <div><dt class="label">Service</dt><dd class="font-bold"><?= e($b['category_name']) ?></dd></div>
    <div><dt class="label">Created</dt><dd><?= e($b['created_at']) ?></dd></div>
    <div><dt class="label">Customer</dt><dd class="font-bold"><?= e($b['customer_name']) ?> · <?= e($b['customer_phone']) ?></dd></div>
    <div><dt class="label">Technician</dt><dd class="font-bold"><?= $b['technician_id'] ? '<a class="underline" href="' . e(url('admin/technician.php?id=' . $b['technician_id'])) . '">' . e($b['tech_name']) . '</a> · ' . e($b['tech_phone']) : '—' ?></dd></div>
    <div><dt class="label">Suggested / customer offer</dt><dd><?= money($b['suggested_price']) ?> / <?= money($b['customer_price']) ?></dd></div>
    <div><dt class="label">Final / commission</dt><dd class="font-bold"><?= $b['final_price'] !== null ? money($b['final_price']) : '—' ?> / <?= $b['commission'] !== null ? money($b['commission']) : '—' ?></dd></div>
    <div class="col-span-2"><dt class="label">Problem</dt><dd><?= nl2br(e($b['problem_details'])) ?></dd></div>
    <div class="col-span-2"><dt class="label">Address</dt><dd><?= e($b['customer_address']) ?></dd></div>
    <?php if ($b['cancel_reason']): ?><div class="col-span-2"><dt class="label">Cancel (<?= e($b['cancelled_by']) ?>)</dt><dd><?= e($b['cancel_reason']) ?></dd></div><?php endif; ?>
  </dl>
  <?php if ($b['customer_image_path']): ?><img src="<?= e(upload_url($b['customer_image_path'])) ?>" class="mt-4 max-h-56 rounded-xl" alt=""><?php endif; ?>
  <?php if (!booking_is_closed($b)): ?>
    <form method="post" class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4" onsubmit="return confirm('Sure?')">
      <?= csrf_field() ?><input class="field !w-64 !py-2" name="reason" placeholder="Reason (optional)">
      <?php if ($b['technician_id']): ?><button name="status" value="completed" class="btn btn-green !py-2">Mark completed</button><?php endif; ?>
      <button name="status" value="cancelled" class="btn btn-danger !py-2">Cancel order</button>
    </form>
  <?php endif; ?>
<?php admin_card_end(); ?>
<?php admin_card_start('Bargaining (offers)'); ?>
  <?php if (!$offers): ?><p class="text-sm text-slate-400">No offers</p><?php endif; ?>
  <table class="tbl"><?php foreach ($offers as $o): ?><tr><td class="font-bold"><?= e($o['name']) ?></td><td>Tech: <?= money($o['tech_price']) ?></td><td>Customer: <?= $o['customer_counter'] ? money($o['customer_counter']) : '—' ?></td><td><?= e($o['distance_km']) ?> km</td><td><?= e($o['status']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<div>
<?php admin_card_start('Map'); ?><div id="map" class="h-64 rounded-xl"></div><?php admin_card_end(); ?>
<?php admin_card_start('Chat log (admin only, ' . count($chat) . ' messages)'); ?>
  <div class="max-h-96 space-y-2 overflow-y-auto">
  <?php if (!$chat): ?><p class="text-sm text-slate-400">No messages</p><?php endif; ?>
  <?php foreach ($chat as $m): ?><div class="rounded-xl <?= $m['sender_type'] === 'customer' ? 'bg-blue-50' : 'bg-amber-50' ?> p-3 text-sm"><b><?= e(ucfirst($m['sender_type'])) ?></b> <span class="text-xs text-slate-400"><?= e($m['created_at']) ?></span><br><?= e($m['message']) ?></div><?php endforeach; ?>
  </div>
  <?php if ($calls): ?><p class="mt-3 text-sm text-slate-500"><i class="fa-solid fa-phone"></i> Calls: <?= implode(', ', array_map(static fn($c) => e($c['caller_type'] . ' → ' . $c['status'] . ' (' . date('h:i A', strtotime($c['created_at'])) . ')'), $calls)) ?></p><?php endif; ?>
<?php admin_card_end(); ?>
<?php if ($review): ?><?php admin_card_start('Review'); ?><p class="text-xl text-amber-400"><?= str_repeat('★', (int)$review['rating']) ?></p><p class="text-sm"><?= e($review['comment']) ?></p><?php admin_card_end(); ?><?php endif; ?>
</div>
</div>
<?php ob_start(); ?>
<script>
var m = BJ.map('map', [<?= (float)$b['customer_lat'] ?>, <?= (float)$b['customer_lng'] ?>], 14);
L.marker([<?= (float)$b['customer_lat'] ?>, <?= (float)$b['customer_lng'] ?>], { icon: BJ.icon('me') }).addTo(m);
<?php if ($b['tech_lat'] !== null): ?>L.marker([<?= (float)$b['tech_lat'] ?>, <?= (float)$b['tech_lng'] ?>], { icon: BJ.icon('tech') }).addTo(m);<?php endif; ?>
</script>
<?php admin_footer(['scripts' => ob_get_clean()]);
