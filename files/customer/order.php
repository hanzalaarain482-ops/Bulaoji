<?php
/** Past order details. Chat is NOT shown here: once an order is finished its chat is closed for ever. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$b = booking_for(input_int('id'), $me);
if (!$b) {
    flash('error', 'Order nahi mila.');
    redirect('customer/history.php');
}
if (in_array($b['status'], ['searching', 'booked', 'accepted', 'arrived', 'in_progress'], true)) {
    redirect('customer/ride.php?id=' . $b['id']);
}
if (is_post()) {
    csrf_check();
    if (input('action') === 'warranty' && feature_on('warranty') && $b['status'] === 'completed' && $b['warranty_until'] && strtotime($b['warranty_until']) > time()) {
        if (q_val("SELECT id FROM nf_warranty_claims WHERE booking_id = ? AND status IN ('open','approved')", [$b['id']])) {
            flash('error', 'Is order ka claim pehle se chal raha hai.');
        } else {
            $note = mb_substr(input('note'), 0, 1000) ?: 'Masla dobara ho gaya';
            q('INSERT INTO nf_warranty_claims (booking_id, customer_id, technician_id, note) VALUES (?, ?, ?, ?)', [$b['id'], $me['id'], $b['technician_id'], $note]);
            notify_admins('Warranty claim: order #' . $b['id'], $note, 'admin/nf-warranty.php');
            flash('ok', 'Claim darj ho gaya. Hamari team jald muft re-visit tay karegi.');
        }
    } elseif (input('action') === 'favourite' && feature_on('favourite') && $b['technician_id']) {
        if (q_val('SELECT 1 FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']])) {
            q('DELETE FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']]);
            flash('ok', 'Favourite se hata diya.');
        } else {
            q('INSERT IGNORE INTO nf_favourites (customer_id, technician_id) VALUES (?, ?)', [$me['id'], $b['technician_id']]);
            flash('ok', 'Favourite mein add ho gaya ❤️');
        }
    }
    redirect('customer/order.php?id=' . $b['id']);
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
<?php $ph = booking_photos((int)$b['id']); if ($ph['before'] || $ph['after']): ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Kaam ki photos</h3>
  <?php foreach (['before' => 'Kaam se pehle', 'after' => 'Kaam ke baad'] as $k => $label): if (!$ph[$k]) continue; ?>
    <p class="mt-3 text-xs font-bold uppercase text-slate-400"><?= e($label) ?></p>
    <div class="mt-1 flex gap-2 overflow-x-auto"><?php foreach ($ph[$k] as $p): ?><a href="<?= e(upload_url($p['file_path'])) ?>" target="_blank"><img src="<?= e(upload_url($p['file_path'])) ?>" class="h-24 w-24 flex-none rounded-xl object-cover" alt=""></a><?php endforeach; ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php if ((float)$b['discount'] > 0 || (float)$b['wallet_used'] > 0 || (float)$b['online_paid'] > 0 || (float)$b['billed_amount'] > 0): ?>
<div class="card mt-4 p-5 text-sm">
  <h3 class="font-extrabold text-ink">Payment</h3>
  <div class="mt-2 space-y-1">
    <?php if ((float)$b['discount'] > 0): ?><div class="flex justify-between"><span>Promo discount</span><b class="text-emerald-600">-<?= money($b['discount']) ?></b></div><?php endif; ?>
    <?php if ((float)$b['wallet_used'] > 0): ?><div class="flex justify-between"><span>Wallet</span><b><?= money($b['wallet_used']) ?></b></div><?php endif; ?>
    <?php if ((float)$b['online_paid'] > 0): ?><div class="flex justify-between"><span>Online</span><b><?= money($b['online_paid']) ?></b></div><?php endif; ?>
    <?php if ((float)$b['billed_amount'] > 0): ?><div class="flex justify-between"><span><?= $b['billed_via'] === 'corporate' ? 'Company bill' : 'Qistein (pay later)' ?></span><b><?= money($b['billed_amount']) ?></b></div><?php endif; ?>
    <div class="flex justify-between border-t border-slate-100 pt-1"><span>Cash</span><b><?= money(booking_cash_due($b)) ?></b></div>
  </div>
</div>
<?php endif; ?>
<?php if ($review): ?>
  <div class="card mt-4 p-5"><h3 class="font-extrabold text-ink">Aap ki rating</h3><p class="mt-2 text-2xl text-amber-400"><?= str_repeat('★', (int)$review['rating']) ?><span class="text-slate-200"><?= str_repeat('★', 5 - (int)$review['rating']) ?></span></p><?php if ($review['comment']): ?><p class="mt-1 text-sm text-slate-600"><?= e($review['comment']) ?></p><?php endif; ?></div>
<?php elseif ($b['status'] === 'completed'): ?>
  <a href="<?= e(url('customer/ride.php?id=' . $b['id'])) ?>" class="btn btn-primary mt-4 w-full">Rating dein</a>
<?php endif; ?>
<?php if ($b['status'] === 'completed' && $b['technician_id'] && feature_on('favourite')): $isFav = (bool)q_val('SELECT 1 FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']]); ?>
  <div class="card mt-4 flex items-center gap-3 p-4"><span class="text-2xl"><?= $isFav ? '❤️' : '🤍' ?></span><p class="flex-1 text-sm font-bold text-ink"><?= $isFav ? 'Favourite technician' : 'Kaam pasand aaya? Favourite banayein' ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="favourite"><button class="btn btn-light !py-2 text-sm"><?= $isFav ? 'Hatayein' : 'Favourite' ?></button></form>
    <?php if ($isFav): ?><a class="btn btn-primary !py-2 text-sm" href="<?= e(url('customer/request.php?fav=' . $b['technician_id'])) ?>">Dobara bulayein</a><?php endif; ?></div>
<?php endif; ?>
<?php if ($b['status'] === 'completed' && feature_on('warranty') && $b['warranty_until']): $claim = q_one('SELECT * FROM nf_warranty_claims WHERE booking_id = ? ORDER BY id DESC LIMIT 1', [$b['id']]); $valid = strtotime($b['warranty_until']) > time(); ?>
  <div class="card mt-4 p-5 <?= $valid ? 'ring-1 ring-emerald-200' : '' ?>">
    <h3 class="font-extrabold text-ink"><i class="fa-solid fa-shield-halved text-emerald-600"></i> Warranty</h3>
    <p class="mt-1 text-sm text-slate-600"><?= $valid ? 'Is kaam ki guarantee <b>' . e(date('d M Y, h:i A', strtotime($b['warranty_until']))) . '</b> tak hai. Masla dobara ho to muft re-visit.' : 'Warranty ' . e(date('d M Y', strtotime($b['warranty_until']))) . ' ko khatam ho gayi.' ?></p>
    <?php if ($claim): ?>
      <p class="mt-3 rounded-xl bg-slate-50 p-3 text-sm"><b>Aap ka claim:</b> <?= e(['open' => 'Jaanch ho rahi hai', 'approved' => 'Manzoor: muft re-visit' . ($claim['revisit_at'] ? ' ' . date('d M h:i A', strtotime($claim['revisit_at'])) : ''), 'done' => 'Re-visit mukammal', 'rejected' => 'Manzoor nahi hua'][$claim['status']] ?? $claim['status']) ?><?= $claim['admin_note'] ? '<br><span class="text-xs text-slate-500">' . e($claim['admin_note']) . '</span>' : '' ?></p>
    <?php endif; ?>
    <?php if ($valid && (!$claim || in_array($claim['status'], ['done', 'rejected'], true))): ?>
      <form method="post" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="action" value="warranty"><textarea class="field" name="note" rows="2" placeholder="Kya masla dobara hua?" required></textarea><button class="btn btn-green w-full">Muft re-visit maangein</button></form>
    <?php endif; ?>
  </div>
<?php endif; ?>
<p class="mt-5 rounded-2xl bg-slate-100 p-4 text-center text-xs font-semibold text-slate-500"><i class="fa-solid fa-lock mr-1"></i> Ye order band ho chuka hai, is ki chat ab nahi khul sakti.</p>
<a href="<?= e(url('complaint.php?booking=' . $b['id'])) ?>" class="mt-3 block text-center text-sm font-bold text-rose-600">Is order ki complaint karein</a>
<?php app_footer('history'); ?>
