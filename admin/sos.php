<?php
/** SOS alerts from customers and technicians (live location). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    q("UPDATE sos_alerts SET status = 'resolved', admin_note = ?, resolved_at = NOW() WHERE id = ?", [mb_substr(input('note'), 0, 250) ?: null, input_int('id')]);
    flash('ok', 'SOS resolve kar diya.');
    redirect('admin/sos.php');
}
$rows = q("SELECT s.*, CASE s.user_type WHEN 'technician' THEN (SELECT CONCAT(name, ' · ', phone) FROM technicians WHERE id = s.user_id) ELSE (SELECT CONCAT(name, ' · ', phone) FROM users WHERE id = s.user_id) END AS who
           FROM sos_alerts s ORDER BY s.status = 'open' DESC, s.id DESC LIMIT 100")->fetchAll();
admin_header('SOS alerts', 'sos');
echo nf_admin_bar('sos');
admin_card_start('SOS alerts');
?>
<?php if (!$rows): ?><p class="text-sm text-slate-400">Koi SOS nahi 🙏</p><?php endif; ?>
<div class="space-y-3">
<?php foreach ($rows as $r): $open = $r['status'] === 'open'; ?>
  <div class="rounded-2xl border <?= $open ? 'border-rose-300 bg-rose-50' : 'border-slate-200' ?> p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <p class="font-extrabold <?= $open ? 'text-rose-700' : 'text-ink' ?>"><?= $open ? '🚨 OPEN · ' : '' ?><?= e(ucfirst($r['user_type'])) ?>: <?= e($r['who']) ?></p>
        <p class="text-sm text-slate-600"><?= e($r['message'] ?: 'SOS dabaya gaya') ?></p>
        <p class="text-xs text-slate-500"><?= e($r['created_at']) ?> · <?= $r['booking_id'] ? '<a class="underline" href="' . e(url('admin/booking.php?id=' . $r['booking_id'])) . '">Order #' . (int)$r['booking_id'] . '</a>' : 'Order nahi' ?><?= $r['admin_note'] ? ' · ' . e($r['admin_note']) : '' ?></p>
      </div>
      <div class="flex flex-wrap gap-2">
        <?php if ($r['lat'] !== null): ?><a target="_blank" rel="noopener" class="btn btn-dark !py-2 text-sm" href="https://www.google.com/maps?q=<?= e($r['lat'] . ',' . $r['lng']) ?>"><i class="fa-solid fa-location-dot"></i> Location</a><?php endif; ?>
        <?php if ($open): ?><form method="post" class="flex gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input class="field !w-48 !py-2 text-sm" name="note" placeholder="Kya kiya?"><button class="btn btn-green !py-2 text-sm">Resolve</button></form><?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php admin_card_end(); admin_footer();
