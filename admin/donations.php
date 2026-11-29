<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $st = input('action') === 'verify' ? 'verified' : 'rejected';
    q('UPDATE donations SET status = ? WHERE id = ?', [$st, input_int('id')]);
    $d = q_one('SELECT * FROM donations WHERE id = ?', [input_int('id')]);
    if ($d && $st === 'verified' && $d['email']) {
        send_mail($d['email'], 'JazakAllah! BulaoJi donation receipt', '<p>Assalam o Alaikum ' . e($d['name']) . ',</p><p>Your donation of ' . money($d['amount']) . ' (' . e($d['method']) . ') has been received. Thank you very much!</p><p>Receipt #D' . (int)$d['id'] . ' · ' . e(date('d M Y')) . '</p>');
    }
    flash('ok', 'Donation ' . $st);
    redirect('admin/donations.php');
}
$rows = q("SELECT * FROM donations ORDER BY (status = 'pending') DESC, id DESC LIMIT 200")->fetchAll();
$total = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM donations WHERE status = 'verified'");
admin_header('Donations', 'donations');
admin_card_start('Donations · verified total ' . money($total), '<a class="text-sm font-bold underline" href="' . e(url('admin/settings.php?section=donation')) . '">Donation page text / accounts</a>');
?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Name</th><th>Contact</th><th>Amount</th><th>Method / Ref</th><th>Proof</th><th>Message</th><th>Status</th><th></th></tr>
<?php foreach ($rows as $d): ?><tr><td>D<?= (int)$d['id'] ?></td><td class="font-bold"><?= e($d['name']) ?><br><span class="text-xs font-normal text-slate-400"><?= e($d['created_at']) ?></span></td><td class="text-xs"><?= e($d['phone']) ?><br><?= e($d['email']) ?></td><td class="font-bold"><?= money($d['amount']) ?></td><td><?= e($d['method']) ?><br><span class="font-mono text-xs"><?= e($d['reference']) ?></span></td><td><?= $d['proof_path'] ? '<a class="underline" target="_blank" href="' . e(url('admin/file.php?path=' . urlencode($d['proof_path']))) . '">View</a>' : '—' ?></td><td class="max-w-xs text-xs"><?= e($d['message']) ?></td><td><?= e($d['status']) ?></td>
<td><?php if ($d['status'] === 'pending'): ?><form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button name="action" value="verify" class="btn btn-green !px-3 !py-1.5 text-xs">Verify</button><button name="action" value="reject" class="btn btn-danger !px-3 !py-1.5 text-xs">Reject</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_footer();
