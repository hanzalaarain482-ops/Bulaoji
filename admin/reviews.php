<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $r = q_one('SELECT technician_id FROM reviews WHERE id = ?', [input_int('id')]);
    if ($r) {
        q('DELETE FROM reviews WHERE id = ?', [input_int('id')]);
        q('UPDATE technicians t SET rating = COALESCE((SELECT ROUND(AVG(rating),2) FROM reviews WHERE technician_id = t.id),0), rating_count = (SELECT COUNT(*) FROM reviews WHERE technician_id = t.id) WHERE id = ?', [$r['technician_id']]);
        flash('ok', 'Review delete ho gaya.');
    }
    redirect('admin/reviews.php');
}
$rows = q('SELECT r.*, u.name cust, t.name tech FROM reviews r LEFT JOIN users u ON u.id = r.customer_id LEFT JOIN technicians t ON t.id = r.technician_id ORDER BY r.id DESC LIMIT 150')->fetchAll();
admin_header('Reviews', 'reviews');
admin_card_start('Reviews');
?>
<table class="tbl"><tr><th>Order</th><th>Technician</th><th>Customer</th><th>Rating</th><th>Comment</th><th>Date</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr><td><a class="underline" href="<?= e(url('admin/booking.php?id=' . $r['booking_id'])) ?>">#<?= (int)$r['booking_id'] ?></a></td><td><?= e($r['tech']) ?></td><td><?= e($r['cust']) ?></td><td class="text-amber-500"><?= str_repeat('★', (int)$r['rating']) ?></td><td><?= e($r['comment']) ?></td><td class="text-slate-500"><?= e(date('d M Y', strtotime($r['created_at']))) ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="text-xs font-bold text-rose-600" onclick="return confirm('Delete review?')">Delete</button></form></td></tr><?php endforeach; ?>
</table>
<?php admin_card_end(); admin_footer();
