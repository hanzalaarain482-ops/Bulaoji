<?php
/** Online payments, wallets, technician withdrawals. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    switch (input('action')) {
        case 'confirm':
            $op = q_one("SELECT * FROM online_payments WHERE id = ? AND status IN ('review','initiated','failed')", [input_int('id')]);
            if ($op) {
                payment_mark_paid($op, mb_substr(input('gateway_ref'), 0, 190) ?: null, 'Confirmed by admin #' . $me['id']);
                flash('ok', 'Payment confirm ho gayi aur apply kar di gayi.');
            }
            break;
        case 'reject':
            $op = q_one("SELECT * FROM online_payments WHERE id = ? AND status IN ('review','initiated')", [input_int('id')]);
            if ($op) {
                payment_mark_failed($op, 'Admin: ' . (input('note') ?: 'payment nahi mili'));
                notify($op['owner_type'], (int)$op['owner_id'], 'Payment confirm nahi hui', 'Ref ' . $op['ref'] . ': ' . (input('note') ?: 'payment nahi mili') . '. Support se rabta karein.', null, 'payment');
                flash('ok', 'Payment reject.');
            }
            break;
        case 'payout_paid':
        case 'payout_reject':
            $p = q_one("SELECT * FROM payout_requests WHERE id = ? AND status = 'pending'", [input_int('id')]);
            if ($p) {
                if (input('action') === 'payout_paid') {
                    q("UPDATE payout_requests SET status = 'paid', admin_note = ?, reviewed_at = NOW() WHERE id = ?", [mb_substr(input('note'), 0, 250) ?: null, $p['id']]);
                    notify('technician', (int)$p['technician_id'], 'Withdraw bhej diya gaya', money($p['amount']) . ' aap ke account (' . $p['account'] . ') mein bhej diye gaye.' . (input('note') ? ' Ref: ' . input('note') : ''), 'technician/wallet.php', 'payment');
                } else {
                    q("UPDATE payout_requests SET status = 'rejected', admin_note = ?, reviewed_at = NOW() WHERE id = ?", [mb_substr(input('note'), 0, 250) ?: null, $p['id']]);
                    wallet_add('technician', (int)$p['technician_id'], (float)$p['amount'], 'payout_reversed', null, 'Withdraw #' . $p['id'] . ' wapas');
                    notify('technician', (int)$p['technician_id'], 'Withdraw reject', 'Raqam wallet mein wapas. ' . input('note'), 'technician/wallet.php', 'payment');
                }
                flash('ok', 'Withdraw update.');
            }
            break;
        case 'adjust':
            $type = input('owner_type') === 'technician' ? 'technician' : 'customer';
            $phone = normalize_phone(input('phone'));
            $oid = $type === 'technician' ? q_val('SELECT id FROM technicians WHERE phone = ?', [$phone]) : q_val("SELECT id FROM users WHERE phone = ? AND role = 'customer'", [$phone]);
            $amount = round((float)input('amount'), 2);
            if (!$oid || $amount == 0) {
                flash('error', 'Phone ya raqam ghalat.');
            } else {
                wallet_add($type, (int)$oid, $amount, 'admin', null, input('note') ?: 'Admin adjustment');
                notify($type, (int)$oid, 'Wallet update', ($amount > 0 ? '+' : '') . money($amount) . ' · ' . (input('note') ?: 'Admin'), $type . '/wallet.php', 'payment');
                flash('ok', 'Wallet update ho gaya.');
            }
            break;
    }
    redirect('admin/payments.php');
}
$review = q("SELECT * FROM online_payments WHERE status = 'review' ORDER BY id")->fetchAll();
$recent = q('SELECT * FROM online_payments ORDER BY id DESC LIMIT 50')->fetchAll();
$payouts = q("SELECT p.*, t.name, t.phone FROM payout_requests p JOIN technicians t ON t.id = p.technician_id ORDER BY p.status = 'pending' DESC, p.id DESC LIMIT 40")->fetchAll();
$tot = q_one("SELECT COALESCE(SUM(CASE WHEN status='paid' THEN amount END),0) paid, COUNT(CASE WHEN status='paid' THEN 1 END) n FROM online_payments WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$custWallets = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM wallet_tx WHERE owner_type = 'customer'");
$techWallets = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM wallet_tx WHERE owner_type = 'technician'");
admin_header('Online payments & wallets', 'payments');
?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <?php foreach ([['Online aaya (is mahine)', money($tot['paid']) . ' · ' . (int)$tot['n']], ['Customer wallets (kul)', money($custWallets)], ['Technician wallets (withdraw baqi)', money($techWallets)], ['Gateways', implode(', ', array_values(gateways_available())) ?: 'Koi chalu nahi']] as [$l, $v]): ?>
    <div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs font-bold uppercase tracking-wider text-slate-500"><?= e($l) ?></p><p class="mt-2 text-xl font-extrabold text-ink"><?= e($v) ?></p></div>
  <?php endforeach; ?>
</div>
<div class="mt-6">
<?php admin_card_start('Confirm karni hain (' . count($review) . ')'); ?>
<?php if (!$review): ?><p class="text-sm text-slate-400">Kuch nahi.</p><?php endif; ?>
<table class="tbl"><?php foreach ($review as $op): ?><tr><td class="font-mono text-xs"><?= e($op['ref']) ?></td><td><?= e($op['gateway']) ?></td><td><?= e($op['purpose']) ?> · <?= e($op['owner_type']) ?> #<?= (int)$op['owner_id'] ?></td><td class="font-bold"><?= money($op['amount']) ?></td><td><?= e($op['message']) ?></td>
<td><form method="post" class="flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$op['id'] ?>"><input class="field !w-36 !px-2 !py-1.5 text-xs" name="gateway_ref" placeholder="Gateway txn id"><button name="action" value="confirm" class="btn btn-green !px-3 !py-1.5 text-xs" onclick="return confirm('Gateway portal mein check kar liya?')">Confirm</button><input class="field !w-32 !px-2 !py-1.5 text-xs" name="note" placeholder="note"><button name="action" value="reject" class="btn btn-danger !px-3 !py-1.5 text-xs">Reject</button></form></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<?php admin_card_start('Technician withdraw requests'); ?>
<table class="tbl"><tr><th>Technician</th><th>Raqam</th><th>Account</th><th>Wallet</th><th>Status</th><th></th></tr>
<?php foreach ($payouts as $p): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/technician.php?id=' . $p['technician_id'])) ?>"><?= e($p['name']) ?></a><br><span class="text-xs text-slate-400"><?= e($p['phone']) ?></span></td><td class="font-bold"><?= money($p['amount']) ?></td><td><?= e($p['account']) ?></td><td><?= money(wallet_balance('technician', (int)$p['technician_id'])) ?></td><td><?= e($p['status']) ?><?= $p['admin_note'] ? '<br><span class="text-xs text-slate-500">' . e($p['admin_note']) . '</span>' : '' ?></td>
<td><?php if ($p['status'] === 'pending'): ?><form method="post" class="flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input class="field !w-36 !px-2 !py-1.5 text-xs" name="note" placeholder="Txn ID / wajah"><button name="action" value="payout_paid" class="btn btn-green !px-3 !py-1.5 text-xs">Bhej diya</button><button name="action" value="payout_reject" class="btn btn-danger !px-3 !py-1.5 text-xs">Reject</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$payouts): ?><tr><td colspan="6" class="text-slate-400">Koi request nahi</td></tr><?php endif; ?></table>
<?php admin_card_end(); admin_card_start('Wallet mein raqam dalein / nikalein'); ?>
<form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="adjust"><select class="field !w-40 !py-2" name="owner_type"><option value="customer">Customer</option><option value="technician">Technician</option></select><input class="field !w-44 !py-2" name="phone" placeholder="03XXXXXXXXX" required><input class="field !w-28 !py-2" name="amount" placeholder="+/- Rs" required><input class="field !w-60 !py-2" name="note" placeholder="Wajah (refund, bonus...)"><button class="btn btn-dark !py-2">Save</button></form>
<?php admin_card_end(); admin_card_start('Recent online payments'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Ref</th><th>Gateway</th><th>Kis liye</th><th>Kaun</th><th>Raqam</th><th>Status</th><th>Waqt</th></tr>
<?php foreach ($recent as $op): $c = ['paid' => 'text-emerald-600', 'failed' => 'text-rose-600', 'review' => 'text-amber-600'][$op['status']] ?? 'text-slate-500'; ?><tr><td class="font-mono text-xs"><?= e($op['ref']) ?></td><td><?= e($op['gateway']) ?></td><td><?= e($op['purpose']) ?><?= $op['booking_id'] ? ' #' . (int)$op['booking_id'] : '' ?></td><td><?= e($op['owner_type']) ?> #<?= (int)$op['owner_id'] ?></td><td class="font-bold"><?= money($op['amount']) ?></td><td class="font-bold <?= $c ?>"><?= e($op['status']) ?></td><td class="text-xs text-slate-500"><?= e($op['created_at']) ?></td></tr><?php endforeach; ?>
<?php if (!$recent): ?><tr><td colspan="7" class="text-slate-400">Abhi koi online payment nahi</td></tr><?php endif; ?></table></div>
<?php admin_card_end(); admin_footer();
