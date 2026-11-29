<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'settings') {
        nf_save_settings(['nf_paylater_min' => 'int', 'nf_paylater_max_inst' => 'int']);
    } elseif (input('action') === 'paid') {
        $i = q_one('SELECT i.*, p.customer_id, p.is_demo, p.booking_id FROM nf_paylater_inst i JOIN nf_paylater p ON p.id = i.plan_id WHERE i.id = ? AND i.paid_at IS NULL', [input_int('id')]);
        if ($i) {
            q("UPDATE nf_paylater_inst SET paid_at = NOW(), paid_via = ? WHERE id = ?", [mb_substr(input('via'), 0, 30) ?: 'cash', $i['id']]);
            paylater_refresh((int)$i['plan_id']);
            if (!$i['is_demo']) {
                notify('customer', (int)$i['customer_id'], 'Qist ' . $i['n'] . ' wusool ✅', money($i['amount']) . ' (order #' . $i['booking_id'] . '). Shukriya!', 'customer/paylater.php', 'payment');
            }
            flash('ok', 'Qist ada mark ho gayi.');
        }
    } elseif (input('action') === 'remind') {
        $p = q_one('SELECT * FROM nf_paylater WHERE id = ?', [input_int('id')]);
        $due = $p ? q_one('SELECT * FROM nf_paylater_inst WHERE plan_id = ? AND paid_at IS NULL ORDER BY n LIMIT 1', [$p['id']]) : null;
        if ($p && $due && !$p['is_demo']) {
            notify('customer', (int)$p['customer_id'], 'Qist ki yaad dahani', 'Qist ' . $due['n'] . ': ' . money($due['amount']) . ', aakhri tareekh ' . date('d M', strtotime($due['due_date'])) . '. App mein wallet se ada karein.', 'customer/paylater.php', 'payment');
        }
        flash('ok', 'Customer ko yaad dahani bhej di.');
    }
    redirect('admin/nf-paylater.php');
}
$plans = q('SELECT p.*, u.name, u.phone FROM nf_paylater p LEFT JOIN users u ON u.id = p.customer_id ORDER BY FIELD(p.status, \'overdue\', \'active\', \'paid\', \'cancelled\'), p.id DESC LIMIT 100')->fetchAll();
$inst = [];
foreach (q('SELECT * FROM nf_paylater_inst ORDER BY plan_id, n')->fetchAll() as $i) {
    $inst[$i['plan_id']][] = $i;
}
$out = (float)q_val('SELECT COALESCE(SUM(i.amount),0) FROM nf_paylater_inst i JOIN nf_paylater p ON p.id = i.plan_id WHERE i.paid_at IS NULL AND p.is_demo = 0');
$late = (float)q_val('SELECT COALESCE(SUM(i.amount),0) FROM nf_paylater_inst i JOIN nf_paylater p ON p.id = i.plan_id WHERE i.paid_at IS NULL AND i.due_date < CURDATE() AND p.is_demo = 0');
admin_header('Pay later / installments', 'nf-paylater');
echo nf_admin_bar('paylater');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3"><div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Plans</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= count($plans) ?></p></div><div class="rounded-2xl bg-ink p-5 text-white"><p class="text-xs font-bold uppercase text-brand-300">Wusool baqi</p><p class="mt-1 text-2xl font-extrabold"><?= money($out) ?></p></div><div class="rounded-2xl bg-rose-600 p-5 text-white"><p class="text-xs font-bold uppercase text-rose-100">Late (overdue)</p><p class="mt-1 text-2xl font-extrabold"><?= money($late) ?></p></div></div>
<?php admin_card_start('Settings');
echo nf_settings_form(['nf_paylater_min' => ['Kam se kam bill (Rs)', 'int', 'Is se bade order par hi pay later'], 'nf_paylater_max_inst' => ['Zyada se zyada qistein', 'int', '2 ya 3 (har 30 din)']]);
?><p class="mt-3 text-xs text-slate-500">Customer order ke dauran "Pay later" chunta hai. Kaam mukammal hote hi technician ko poori raqam us ke BulaoJi wallet mein mil jati hai (cash nahi leta), aur customer ki qistein ban jati hain. Customer wallet se qist ada kar sakta hai, ya cash/bank par aap yahan "ada" mark karein.</p>
<?php admin_card_end(); admin_card_start('Customers ki qistein'); ?>
<div class="space-y-3">
<?php foreach ($plans as $p): ?>
  <div class="rounded-2xl border <?= $p['status'] === 'overdue' ? 'border-rose-300' : 'border-slate-200' ?> p-4">
    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-extrabold text-ink"><?= nf_name($p) ?> <span class="text-xs font-semibold text-slate-500"><?= e($p['phone']) ?> <?= $p['booking_id'] ? '· <a class="underline" href="' . e(url('admin/booking.php?id=' . $p['booking_id'])) . '">order #' . (int)$p['booking_id'] . '</a>' : '' ?></span></p>
    <p class="text-sm"><b><?= money($p['total']) ?></b> · <?= (int)$p['installments'] ?> qistein · <span class="font-bold <?= ['overdue' => 'text-rose-600', 'paid' => 'text-emerald-600'][$p['status']] ?? 'text-amber-600' ?>"><?= e($p['status']) ?></span>
    <?php if (in_array($p['status'], ['active', 'overdue'], true)): ?><form method="post" class="ml-2 inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="remind" class="btn btn-light !px-3 !py-1 text-xs"><i class="fa-solid fa-bell"></i> Yaad dilayein</button></form><?php endif; ?></p></div>
    <div class="mt-3 grid gap-2 sm:grid-cols-3">
    <?php foreach ($inst[$p['id']] ?? [] as $i): $over = !$i['paid_at'] && strtotime($i['due_date']) < strtotime('today'); ?>
      <div class="rounded-xl p-3 text-sm <?= $i['paid_at'] ? 'bg-emerald-50' : ($over ? 'bg-rose-50' : 'bg-slate-50') ?>"><p class="font-bold">Qist <?= (int)$i['n'] ?>: <?= money($i['amount']) ?></p><p class="text-xs text-slate-500">Tareekh <?= e(date('d M Y', strtotime($i['due_date']))) ?></p>
      <?php if ($i['paid_at']): ?><p class="text-xs font-bold text-emerald-700">Ada <?= e(date('d M', strtotime($i['paid_at']))) ?> (<?= e($i['paid_via']) ?>)</p>
      <?php else: ?><form method="post" class="mt-2 flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$i['id'] ?>"><select name="via" class="field !py-1 text-xs"><option>cash</option><option>bank</option><option>jazzcash</option><option>easypaisa</option></select><button name="action" value="paid" class="btn btn-green !px-2 !py-1 text-xs">Ada</button></form><?php endif; ?></div>
    <?php endforeach; ?>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$plans): ?><p class="text-slate-400">Abhi koi pay later plan nahi</p><?php endif; ?>
</div>
<?php admin_card_end(); admin_footer();
