<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$where = ['1'];
$params = [];
$status = input('status');
if ($status === 'fee_suspended') { $where[] = 't.fee_suspended = 1'; }
elseif ($status === 'online') { $where[] = 't.is_online = 1 AND t.last_seen_at > NOW() - INTERVAL 10 MINUTE'; }
elseif ($status !== '') { $where[] = 't.status = ?'; $params[] = $status; }
if (($s = input('q')) !== '') { $where[] = '(t.name LIKE ? OR t.phone LIKE ? OR t.cnic LIKE ?)'; array_push($params, "%$s%", "%$s%", "%$s%"); }
[$frW, $frP, $frSel] = fr_city_filter('t.city_id');
$w = implode(' AND ', $where) . $frW;
$params = array_merge($params, $frP);
$total = (int)q_val("SELECT COUNT(*) FROM technicians t WHERE $w", $params);
$p = paginate($total, 30);
$rows = q("SELECT t.*, c.name cat,
    (SELECT COUNT(*) FROM bookings b WHERE b.technician_id = t.id AND b.status = 'completed') jobs,
    (SELECT COALESCE(SUM(CASE WHEN type='commission' THEN amount ELSE -amount END),0) FROM fee_ledger l WHERE l.technician_id = t.id) fee_due
    FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE $w ORDER BY (t.status = 'pending') DESC, t.id DESC LIMIT {$p['limit']} OFFSET {$p['offset']}", $params)->fetchAll();
$tabs = ['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'online' => 'Online', 'fee_suspended' => 'Fee suspended', 'rejected' => 'Rejected', 'suspended' => 'Suspended', 'blocked' => 'Blocked'];
admin_header('Technicians', 'technicians');
?>
<div class="mb-4 flex flex-wrap gap-2"><?php foreach ($tabs as $k => $l): ?><a href="?status=<?= e($k) ?>" class="rounded-full px-4 py-2 text-sm font-bold <?= $status === $k ? 'bg-ink text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php admin_card_start("Technicians ($total)", '<form class="flex flex-wrap gap-2"><input type="hidden" name="status" value="' . e($status) . '">' . fr_city_select($frSel) . '<input class="field !w-56 !py-2" name="q" value="' . e(input('q')) . '" placeholder="Name, phone, CNIC"><button class="btn btn-dark !py-2">Search</button></form>'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Name</th><th>Service</th><?php if (fr_on()): ?><th>City</th><?php endif; ?><th>Phone</th><th>Status</th><th>Jobs</th><th>Rating</th><th>Fee due</th><th>Joined</th><th></th></tr>
<?php foreach ($rows as $t): $sc = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'][$t['status']] ?? 'bg-slate-200 text-slate-700'; ?>
<tr><td class="font-bold"><?= e($t['name']) ?><?php if ($t['is_online'] && strtotime((string)$t['last_seen_at']) > time() - 600): ?> <span class="ml-1 inline-block h-2 w-2 rounded-full bg-emerald-500" title="Online"></span><?php endif; ?></td><td><?= e($t['cat']) ?></td><?php if (fr_on()): ?><td class="text-xs"><?= e(fr_city_name($t['city_id'] ? (int)$t['city_id'] : null) ?: ($t['city'] ?: '—')) ?></td><?php endif; ?><td><?= e($t['phone']) ?></td>
<td><span class="rounded-full px-2 py-1 text-xs font-bold <?= $sc ?>"><?= e($t['status']) ?></span><?php if (tv_on() && $t['status'] === 'pending'): ?> <span class="text-[11px] font-bold text-slate-500"><?= e(TV_STAGES[tv_stage($t)][0] ?? '') ?></span><?php endif; ?><?php if ($t['fee_suspended']): ?> <span class="rounded-full bg-rose-600 px-2 py-1 text-xs font-bold text-white">fee</span><?php endif; ?></td>
<td><?= (int)$t['jobs'] ?></td><td><?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . '★' : '—' ?></td><td class="<?= $t['fee_due'] > 0 ? 'font-bold text-rose-600' : '' ?>"><?= money($t['fee_due']) ?></td><td class="text-slate-500"><?= e(date('d M Y', strtotime($t['created_at']))) ?></td>
<td><a class="btn btn-light !px-3 !py-1.5 text-xs" href="<?= e(url('admin/technician.php?id=' . $t['id'])) ?>">Open</a></td></tr>
<?php endforeach; ?>
</table></div><?= pagination_links($p) ?>
<?php admin_card_end(); admin_footer();
