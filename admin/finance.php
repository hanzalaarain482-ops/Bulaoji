<?php
/** Finance: revenue, commission, technician fee balances, approve nightly fee payments, CSV export. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $pay = q_one("SELECT p.*, t.name FROM fee_payments p JOIN technicians t ON t.id = p.technician_id WHERE p.id = ? AND p.status = 'pending'", [input_int('payment_id')]);
    if (input('action') === 'run') {
        $r = finance_run();
        flash('ok', 'Fee check chal gaya: ' . $r['technicians_checked'] . ' technicians check hue.' . ($r['suspend_hour_reached'] ? '' : ' (Suspension ' . (int)setting('fee_check_hour', 9) . ' baje ke baad lagti hai.)'));
    } elseif ($pay) {
        $amount = round((float)(input('amount') !== '' ? input('amount') : $pay['amount']), 2);
        if (input('action') === 'approve') {
            q("UPDATE fee_payments SET status = 'approved', amount = ?, admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [$amount, mb_substr(input('note'), 0, 250) ?: null, $me['id'], $pay['id']]);
            q("INSERT INTO fee_ledger (technician_id, payment_id, type, amount, ledger_date, note) VALUES (?, ?, 'payment', ?, CURDATE(), ?)", [$pay['technician_id'], $pay['id'], $amount, $pay['method'] . ' ' . $pay['reference']]);
            finance_enforce_one((int)$pay['technician_id'], fee_hour_reached());
            notify('technician', (int)$pay['technician_id'], 'Payment approve ho gayi', money($amount) . ' aap ke wallet mein jama. Shukriya!', 'technician/wallet.php', 'fee');
            flash('ok', $pay['name'] . ' ki payment approve.');
        } else {
            q("UPDATE fee_payments SET status = 'rejected', admin_note = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?", [mb_substr(input('note'), 0, 250) ?: 'Payment nahi mili', $me['id'], $pay['id']]);
            notify('technician', (int)$pay['technician_id'], 'Payment reject', (input('note') ?: 'Payment hamare account mein nahi mili.') . ' Dobara check karein.', 'technician/wallet.php', 'fee');
            flash('ok', 'Payment reject kar di.');
        }
    }
    redirect('admin/finance.php');
}
$from = input('from', date('Y-m-01'));
$to = input('to', date('Y-m-d'));
$range = q_one("SELECT COUNT(*) orders, COALESCE(SUM(final_price),0) gmv, COALESCE(SUM(commission),0) commission FROM bookings WHERE status = 'completed' AND DATE(completed_at) BETWEEN ? AND ?", [$from, $to]);
$collected = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM fee_ledger WHERE type = 'payment' AND ledger_date BETWEEN ? AND ?", [$from, $to]);
$outstanding = (float)q_val("SELECT COALESCE(SUM(CASE WHEN type='commission' THEN amount ELSE -amount END),0) FROM fee_ledger");
$donations = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM donations WHERE status = 'verified' AND DATE(created_at) BETWEEN ? AND ?", [$from, $to]);

if (input('export') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bulaoji-orders-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order', 'Completed at', 'Service', 'Customer', 'Technician', 'Final price', 'Commission']);
    foreach (q("SELECT b.id, b.completed_at, c.name cat, u.name cust, t.name tech, b.final_price, b.commission FROM bookings b LEFT JOIN categories c ON c.id=b.category_id LEFT JOIN users u ON u.id=b.customer_id LEFT JOIN technicians t ON t.id=b.technician_id WHERE b.status='completed' AND DATE(b.completed_at) BETWEEN ? AND ? ORDER BY b.id", [$from, $to]) as $r) {
        fputcsv($out, array_values($r));
    }
    exit;
}
$pending = q("SELECT p.*, t.name, t.phone FROM fee_payments p JOIN technicians t ON t.id = p.technician_id WHERE p.status = 'pending' ORDER BY p.id")->fetchAll();
$balances = q("SELECT t.id, t.name, t.phone, t.fee_suspended,
      SUM(CASE WHEN l.type='commission' THEN l.amount ELSE -l.amount END) balance,
      SUM(CASE WHEN l.type='commission' AND l.ledger_date = CURDATE() THEN l.amount ELSE 0 END) today
    FROM fee_ledger l JOIN technicians t ON t.id = l.technician_id GROUP BY t.id HAVING balance > 0 ORDER BY t.fee_suspended DESC, balance DESC LIMIT 100")->fetchAll();
$recentPays = q("SELECT p.*, t.name FROM fee_payments p JOIN technicians t ON t.id = p.technician_id WHERE p.status <> 'pending' ORDER BY p.reviewed_at DESC LIMIT 15")->fetchAll();
admin_header('Finance & platform fee', 'finance');
?>
<form class="mb-4 flex flex-wrap items-end gap-2"><div><label class="label">From</label><input class="field !py-2" type="date" name="from" value="<?= e($from) ?>"></div><div><label class="label">To</label><input class="field !py-2" type="date" name="to" value="<?= e($to) ?>"></div><button class="btn btn-dark !py-2">Show</button><a class="btn btn-light !py-2" href="?from=<?= e($from) ?>&to=<?= e($to) ?>&export=csv"><i class="fa-solid fa-file-csv"></i> CSV</a></form>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
  <?php foreach ([['Mukammal orders', number_format((int)$range['orders'])], ['GMV (order value)', money($range['gmv'])], ['Commission kamaya', money($range['commission'])], ['Fee wasool hui', money($collected)], ['Abhi baqi (sab)', money($outstanding)]] as [$l, $v]): ?>
    <div class="rounded-2xl border border-slate-200 bg-white p-5"><p class="text-xs font-bold uppercase tracking-wider text-slate-500"><?= e($l) ?></p><p class="mt-2 text-2xl font-extrabold text-ink"><?= $v ?></p></div>
  <?php endforeach; ?>
</div>
<p class="mt-2 text-xs text-slate-500">Commission rate: <?= e(commission_percent()) ?>% · Suspension check rozana <?= (int)setting('fee_check_hour', 9) ?>:00 baje ke baad · Donations (verified) is range mein: <?= money($donations) ?> · <a class="underline" href="<?= e(url('admin/settings.php')) ?>">Settings</a></p>

<div class="mt-6">
<?php admin_card_start('Pending fee payments (' . count($pending) . ')', '<form method="post">' . csrf_field() . '<button name="action" value="run" class="btn btn-light !py-2 text-sm"><i class="fa-solid fa-rotate"></i> Fee check abhi chalayein</button></form>'); ?>
  <?php if (!$pending): ?><p class="text-sm text-slate-400">Koi pending payment nahi.</p><?php endif; ?>
  <div class="overflow-x-auto"><table class="tbl"><?php if ($pending): ?><tr><th>Technician</th><th>Amount</th><th>Method / Ref</th><th>Proof</th><th>Baqi</th><th>Date</th><th>Action</th></tr><?php endif; ?>
  <?php foreach ($pending as $p): ?>
    <tr><td><a class="font-bold underline" href="<?= e(url('admin/technician.php?id=' . $p['technician_id'])) ?>"><?= e($p['name']) ?></a><br><span class="text-xs text-slate-400"><?= e($p['phone']) ?></span></td><td class="font-bold"><?= money($p['amount']) ?></td><td><?= e($p['method']) ?><br><span class="font-mono text-xs"><?= e($p['reference']) ?></span></td>
    <td><?= $p['proof_path'] ? '<a class="underline" target="_blank" href="' . e(url('admin/file.php?path=' . urlencode($p['proof_path']))) . '">Dekhein</a>' : '—' ?></td><td><?= money(tech_fee_balance((int)$p['technician_id'])) ?></td><td class="text-slate-500"><?= e(time_ago($p['created_at'])) ?></td>
    <td><form method="post" class="flex flex-wrap gap-1"><?= csrf_field() ?><input type="hidden" name="payment_id" value="<?= (int)$p['id'] ?>"><input class="field !w-24 !px-2 !py-1.5 text-sm" name="amount" value="<?= e($p['amount']) ?>" aria-label="Amount"><input class="field !w-32 !px-2 !py-1.5 text-sm" name="note" placeholder="note"><button name="action" value="approve" class="btn btn-green !px-3 !py-1.5 text-xs">Approve</button><button name="action" value="reject" class="btn btn-danger !px-3 !py-1.5 text-xs">Reject</button></form></td></tr>
  <?php endforeach; ?></table></div>
<?php admin_card_end(); ?>
</div>
<div class="grid gap-6 xl:grid-cols-2">
<?php admin_card_start('Technicians jin par fee baqi hai'); ?>
  <table class="tbl"><tr><th>Technician</th><th>Aaj</th><th>Kul baqi</th><th>Status</th></tr>
  <?php foreach ($balances as $b): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/technician.php?id=' . $b['id'])) ?>"><?= e($b['name']) ?></a></td><td><?= money($b['today']) ?></td><td class="font-bold"><?= money($b['balance']) ?></td><td><?= $b['fee_suspended'] ? '<span class="rounded-full bg-rose-600 px-2 py-1 text-xs font-bold text-white">Suspended</span>' : '<span class="text-xs text-slate-500">Active</span>' ?></td></tr><?php endforeach; ?>
  <?php if (!$balances): ?><tr><td colspan="4" class="text-slate-400">Sab clear hai 🎉</td></tr><?php endif; ?></table>
<?php admin_card_end(); ?>
<?php admin_card_start('Recent reviewed payments'); ?>
  <table class="tbl"><?php foreach ($recentPays as $p): ?><tr><td><?= e($p['name']) ?></td><td><?= money($p['amount']) ?></td><td><?= e($p['method']) ?></td><td class="<?= $p['status'] === 'approved' ? 'text-emerald-600' : 'text-rose-600' ?> font-bold"><?= e($p['status']) ?></td><td class="text-slate-500"><?= e($p['reviewed_at']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<?php admin_footer();
