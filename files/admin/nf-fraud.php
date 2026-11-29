<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'settings') {
        nf_save_settings(['nf_fraud_cancel_limit' => 'int', 'nf_fraud_fast_minutes' => 'int', 'nf_fraud_pair_limit' => 'int', 'nf_fraud_requests_hour' => 'int']);
    } else {
        $f = q_one('SELECT * FROM nf_fraud_alerts WHERE id = ?', [input_int('id')]);
        if ($f && $a === 'reviewed') {
            q("UPDATE nf_fraud_alerts SET status = 'reviewed' WHERE id = ?", [$f['id']]);
            flash('ok', 'Theek hai, review ho gaya.');
        } elseif ($f && $a === 'block' && !$f['is_demo'] && $f['subject_id']) {
            if ($f['subject_type'] === 'technician') {
                q("UPDATE technicians SET status = 'suspended', is_online = 0, admin_note = ? WHERE id = ?", ['Fraud alert: ' . mb_substr($f['details'], 0, 200), $f['subject_id']]);
            } else {
                q("UPDATE users SET status = 'blocked' WHERE id = ? AND role = 'customer'", [$f['subject_id']]);
            }
            q("UPDATE nf_fraud_alerts SET status = 'blocked' WHERE id = ?", [$f['id']]);
            flash('ok', ($f['subject_type'] === 'technician' ? 'Technician suspend' : 'Customer block') . ' ho gaya.');
        } elseif ($f && $a === 'block') {
            q("UPDATE nf_fraud_alerts SET status = 'blocked' WHERE id = ?", [$f['id']]);
            flash('ok', 'Demo alert: block mark kiya (asal account nahi).');
        }
    }
    redirect('admin/nf-fraud.php');
}
$rows = q("SELECT * FROM nf_fraud_alerts ORDER BY status = 'open' DESC, FIELD(severity, 'high', 'medium', 'low'), id DESC LIMIT 100")->fetchAll();
$open = count(array_filter($rows, static fn($r) => $r['status'] === 'open'));
admin_header('Fraud alerts', 'nf-fraud');
echo nf_admin_bar('fraud');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3"><div class="rounded-2xl <?= $open ? 'bg-rose-600 text-white' : 'bg-white' ?> p-5 shadow-sm"><p class="text-xs font-bold uppercase <?= $open ? 'text-rose-100' : 'text-slate-500' ?>">Khule alerts</p><p class="mt-1 text-3xl font-extrabold"><?= $open ?></p></div>
<div class="rounded-2xl bg-white p-5 shadow-sm sm:col-span-2"><p class="text-xs font-bold uppercase text-slate-500">Rules (khud check hote hain)</p><ul class="mt-1 grid gap-x-4 text-sm text-slate-700 sm:grid-cols-2"><li>• Customer 24 ghante mein <?= (int)setting('nf_fraud_cancel_limit', 3) ?>+ cancel</li><li>• Accept ke <?= (int)setting('nf_fraud_fast_minutes', 5) ?> min ke andar "complete"</li><li>• Same jodi 7 din mein <?= (int)setting('nf_fraud_pair_limit', 3) ?>+ orders (promo ka ghalat istemal)</li><li>• Customer se 2 km+ door "pohanch gaya"</li><li>• 1 ghante mein <?= (int)setting('nf_fraud_requests_hour', 5) ?>+ requests</li><li>• Aaj bana account, 3 guna qeemat</li></ul></div></div>
<?php admin_card_start('Alerts'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Shiddat</th><th>Rule</th><th>Kaun</th><th>Tafseel</th><th>Order</th><th>Waqt</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $r): $link = $r['subject_id'] ? ($r['subject_type'] === 'technician' ? 'admin/technician.php?id=' . $r['subject_id'] : 'admin/customers.php?q=' . urlencode((string)$r['subject_name'])) : null; ?><tr class="<?= $r['status'] !== 'open' ? 'opacity-60' : '' ?>">
<td><span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold <?= ['high' => 'bg-rose-100 text-rose-700', 'medium' => 'bg-amber-100 text-amber-800', 'low' => 'bg-slate-100 text-slate-600'][$r['severity']] ?? '' ?>"><?= e(strtoupper($r['severity'])) ?></span></td>
<td class="font-bold"><?= e(NF_FRAUD_RULES[$r['rule']] ?? $r['rule']) ?></td>
<td><?= $link ? '<a class="underline" href="' . e(url($link)) . '">' . e($r['subject_name']) . '</a>' : e($r['subject_name']) ?><?= nf_demo_badge($r) ?><br><span class="text-xs text-slate-500"><?= e($r['subject_type']) ?></span></td>
<td class="max-w-xs text-sm"><?= e($r['details']) ?></td><td><?= $r['booking_id'] ? '<a class="underline" href="' . e(url('admin/booking.php?id=' . $r['booking_id'])) . '">#' . (int)$r['booking_id'] . '</a>' : '—' ?></td>
<td class="text-xs text-slate-500"><?= e(time_ago($r['created_at'])) ?></td><td class="font-bold"><?= e($r['status']) ?></td>
<td class="whitespace-nowrap"><?php if ($r['status'] === 'open'): ?><form method="post" class="inline-flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="action" value="reviewed" class="btn btn-light !px-3 !py-1.5 text-xs">Theek hai</button><button name="action" value="block" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('<?= $r['subject_type'] === 'technician' ? 'Technician suspend' : 'Customer block' ?> karein?')"><?= $r['subject_type'] === 'technician' ? 'Suspend' : 'Block' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-slate-400">Koi alert nahi 🎉</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Rules ki settings');
echo nf_settings_form(['nf_fraud_cancel_limit' => ['Customer cancel limit (24h)', 'int', ''], 'nf_fraud_fast_minutes' => ['Jaldi complete (minute se kam)', 'int', ''], 'nf_fraud_pair_limit' => ['Same jodi orders (7 din)', 'int', ''], 'nf_fraud_requests_hour' => ['Requests per ghanta', 'int', '']]);
admin_card_end(); admin_footer();
