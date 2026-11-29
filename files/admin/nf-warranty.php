<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'settings') {
        nf_save_settings(['nf_warranty_days' => 'int']);
    } else {
        $c = q_one('SELECT * FROM nf_warranty_claims WHERE id = ?', [input_int('id')]);
        if ($c) {
            $note = mb_substr(input('note'), 0, 250);
            if ($a === 'approve') {
                $when = input('revisit_at') ? date('Y-m-d H:i:s', strtotime(input('revisit_at'))) : null;
                q("UPDATE nf_warranty_claims SET status = 'approved', admin_note = ?, revisit_at = ? WHERE id = ?", [$note ?: null, $when, $c['id']]);
                if (!$c['is_demo']) {
                    $whenTxt = $when ? date('d M, h:i A', strtotime($when)) : 'jald';
                    notify('customer', (int)$c['customer_id'], 'Warranty claim manzoor ✅', 'Order #' . $c['booking_id'] . ': technician ' . $whenTxt . ' muft dobara aayega.' . ($note ? ' ' . $note : ''), 'customer/order.php?id=' . $c['booking_id'], 'booking');
                    if ($c['technician_id']) {
                        notify('technician', (int)$c['technician_id'], 'Warranty re-visit (muft)', 'Order #' . $c['booking_id'] . ' ka customer dobara bula raha hai: ' . $whenTxt . '. ' . ($note ?: 'Masla theek karein.'), 'technician/history.php', 'booking');
                    }
                }
                flash('ok', 'Claim approve: re-visit tay.');
            } elseif ($a === 'reject') {
                q("UPDATE nf_warranty_claims SET status = 'rejected', admin_note = ? WHERE id = ?", [$note ?: null, $c['id']]);
                if (!$c['is_demo']) {
                    notify('customer', (int)$c['customer_id'], 'Warranty claim', 'Order #' . $c['booking_id'] . ' ka claim manzoor nahi hua.' . ($note ? ' Wajah: ' . $note : ''), 'customer/order.php?id=' . $c['booking_id'], 'booking');
                }
                flash('ok', 'Claim reject.');
            } elseif ($a === 'done') {
                q("UPDATE nf_warranty_claims SET status = 'done' WHERE id = ?", [$c['id']]);
                flash('ok', 'Re-visit mukammal.');
            }
        }
    }
    redirect('admin/nf-warranty.php');
}
$rows = q("SELECT w.*, u.name cust, u.phone, t.name tech, b.final_price, b.completed_at, c.name cat FROM nf_warranty_claims w LEFT JOIN users u ON u.id = w.customer_id LEFT JOIN technicians t ON t.id = w.technician_id LEFT JOIN bookings b ON b.id = w.booking_id LEFT JOIN categories c ON c.id = b.category_id ORDER BY w.status = 'open' DESC, w.id DESC LIMIT 100")->fetchAll();
$under = (int)q_val('SELECT COUNT(*) FROM bookings WHERE warranty_until > NOW()');
admin_header('Warranty claims', 'nf-warranty');
echo nf_admin_bar('warranty');
admin_card_start('Settings', '<span class="text-sm font-bold text-slate-500">Abhi warranty mein orders: ' . $under . '</span>');
echo nf_settings_form(['nf_warranty_days' => ['Warranty kitne din', 'int', 'Kaam mukammal hone ke baad itne din tak customer muft re-visit maang sakta hai']]);
admin_card_end(); admin_card_start('Claims'); ?>
<div class="space-y-3">
<?php foreach ($rows as $r): ?>
  <div class="rounded-2xl border border-slate-200 p-4">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div><p class="font-extrabold text-ink"><?= $r['booking_id'] ? '<a class="underline" href="' . e(url('admin/booking.php?id=' . $r['booking_id'])) . '">Order #' . (int)$r['booking_id'] . '</a> · ' : '' ?><?= $r['cust'] ? e($r['cust']) . ' → ' . e($r['tech'] ?: '—') : nf_name($r) ?><?= $r['cust'] ? nf_demo_badge($r) : '' ?></p>
        <p class="text-xs text-slate-500"><?= e($r['cat'] ?: '') ?> <?= $r['completed_at'] ? '· kaam ' . e(date('d M', strtotime($r['completed_at']))) : '' ?> · claim <?= e(time_ago($r['created_at'])) ?> <?= $r['phone'] ? '· ' . e($r['phone']) : '' ?></p>
        <p class="mt-2 text-sm text-slate-700">"<?= e($r['note']) ?>"</p>
        <?php if ($r['admin_note'] || $r['revisit_at']): ?><p class="mt-1 text-xs font-bold text-slate-500">Admin: <?= e($r['admin_note']) ?> <?= $r['revisit_at'] ? '· re-visit ' . e(date('d M h:i A', strtotime($r['revisit_at']))) : '' ?></p><?php endif; ?>
      </div>
      <span class="rounded-full px-3 py-1 text-xs font-extrabold <?= ['open' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-sky-100 text-sky-800', 'done' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'][$r['status']] ?? 'bg-slate-100' ?>"><?= e($r['status']) ?></span>
    </div>
    <?php if ($r['status'] === 'open'): ?>
    <form method="post" class="mt-3 flex flex-wrap items-end gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <div><label class="label">Re-visit kab</label><input type="datetime-local" class="field !py-2" name="revisit_at" value="<?= e(date('Y-m-d\TH:00', strtotime('+1 day 11:00'))) ?>"></div>
      <div class="min-w-[200px] flex-1"><label class="label">Note</label><input class="field !py-2" name="note" placeholder="Masalan: wohi technician muft aayega"></div>
      <button name="action" value="approve" class="btn btn-green !py-2">Approve (muft re-visit)</button><button name="action" value="reject" class="btn btn-light !py-2">Reject</button>
    </form>
    <?php elseif ($r['status'] === 'approved'): ?>
    <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="action" value="done" class="btn btn-dark !py-2">Re-visit ho gaya</button></form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="text-slate-400">Abhi koi claim nahi</p><?php endif; ?>
</div>
<?php admin_card_end(); admin_footer();
