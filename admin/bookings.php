<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$where = ['1'];
$params = [];
$status = input('status');
if ($status !== '') { $where[] = 'b.status = ?'; $params[] = $status; }
if (($s = input('q')) !== '') { $where[] = '(u.name LIKE ? OR u.phone LIKE ? OR t.name LIKE ? OR b.id = ?)'; array_push($params, "%$s%", "%$s%", "%$s%", (int)$s); }
if (($from = input('from')) !== '') { $where[] = 'DATE(b.created_at) >= ?'; $params[] = $from; }
if (($to = input('to')) !== '') { $where[] = 'DATE(b.created_at) <= ?'; $params[] = $to; }
[$frW, $frP, $frSel] = fr_city_filter('b.city_id');
$w = implode(' AND ', $where) . $frW;
$params = array_merge($params, $frP);
$base = "FROM bookings b LEFT JOIN users u ON u.id = b.customer_id LEFT JOIN technicians t ON t.id = b.technician_id LEFT JOIN categories c ON c.id = b.category_id WHERE $w";
$total = (int)q_val("SELECT COUNT(*) $base", $params);
$p = paginate($total, 30);
$rows = q("SELECT b.*, u.name cust, u.phone cust_phone, t.name tech, c.name cat $base ORDER BY b.id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params)->fetchAll();
admin_header('Orders', 'bookings');
admin_card_start("Orders ($total)");
?>
<form class="mb-4 flex flex-wrap gap-2">
  <input class="field !w-56 !py-2" name="q" value="<?= e(input('q')) ?>" placeholder="Name, phone or #id">
  <select class="field !w-44 !py-2" name="status"><option value="">All statuses</option><?php foreach (['searching', 'accepted', 'arrived', 'in_progress', 'completed', 'cancelled', 'expired', 'pending'] as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(booking_status_label($st)[0]) ?></option><?php endforeach; ?></select>
  <input class="field !w-40 !py-2" type="date" name="from" value="<?= e(input('from')) ?>"><input class="field !w-40 !py-2" type="date" name="to" value="<?= e(input('to')) ?>">
  <?= fr_city_select($frSel) ?>
  <button class="btn btn-dark !py-2">Filter</button>
</form>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Date</th><th>Service</th><?php if (fr_on()): ?><th>City</th><?php endif; ?><th>Customer</th><th>Technician</th><th>Offer</th><th>Final</th><th>Commission</th><th>Status</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><a class="font-bold underline" href="<?= e(url('admin/booking.php?id=' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td class="whitespace-nowrap text-slate-500"><?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></td><td><?= e($r['cat']) ?></td><?php if (fr_on()): ?><td class="text-xs"><?= e(fr_city_name($r['city_id'] ? (int)$r['city_id'] : null) ?: '—') ?></td><?php endif; ?><td><?= e($r['cust']) ?><br><span class="text-xs text-slate-400"><?= e($r['cust_phone']) ?></span></td><td><?= e($r['tech'] ?: '—') ?></td><td><?= money($r['customer_price']) ?></td><td class="font-bold"><?= $r['final_price'] !== null ? money($r['final_price']) : '—' ?></td><td><?= $r['commission'] !== null ? money($r['commission']) : '—' ?></td><td><?= status_badge($r['status']) ?></td></tr>
<?php endforeach; ?>
</table></div>
<?= pagination_links($p) ?>
<?php admin_card_end(); admin_footer();
