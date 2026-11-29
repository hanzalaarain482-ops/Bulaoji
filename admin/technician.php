<?php
/** Technician profile for admins: verify documents (sends email), suspend, fee adjustments. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$id = input_int('id');
$t = q_one('SELECT t.*, c.name cat FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.id = ?', [$id]);
if (!$t) { flash('error', 'Technician nahi mila.'); redirect('admin/technicians.php'); }

if (is_post()) {
    csrf_check();
    $note = mb_substr(input('note'), 0, 250);
    switch (input('action')) {
        case 'approve':
            if (feature_on('training') && !training_passed($id) && input('skip_training') !== '1') {
                flash('error', 'Is technician ne abhi training test pass nahi kiya. Pehle test pass karwayein, ya "training ke baghair" tick kar ke approve karein.');
                redirect('admin/technician.php?id=' . $id);
            }
            q("UPDATE technicians SET status = 'approved', verified_at = NOW(), admin_note = NULL WHERE id = ?", [$id]);
            q("UPDATE technician_documents SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$id]);
            notify('technician', $id, 'Mubarak ho! Account verify ho gaya', 'Ab online ho kar kaam shuru karein.', 'technician/index.php', 'account');
            $sent = $t['email'] ? send_mail($t['email'], 'BulaoJi: aap ka account verify ho gaya ✅', '<p>Assalam o Alaikum ' . e($t['name']) . ',</p><p>Mubarak ho! Aap ke documents (CNIC) verify ho gaye hain aur aap ka <b>BulaoJi Partner</b> account approve kar diya gaya hai.</p><p>App kholein, <b>Online</b> ka button dabayein aur qareeb ki requests par offer bhejein.</p><p><a href="' . e(url('login.php?as=technician')) . '" style="display:inline-block;background:#facc15;color:#1e1b4b;padding:12px 22px;border-radius:12px;font-weight:bold;text-decoration:none">Login karein</a></p><p style="color:#64748b;font-size:13px">Yaad rahe: har mukammal order par ' . e(commission_percent()) . '% platform fee rozana raat ada karni hai.</p>') : false;
            flash('ok', 'Technician approve ho gaya.' . ($t['email'] ? ($sent ? ' Email bhej di gayi.' : ' Email nahi ja saki (SMTP settings check karein).') : ' (Email address nahi tha.)'));
            break;
        case 'reject':
            q("UPDATE technicians SET status = 'rejected', admin_note = ?, is_online = 0 WHERE id = ?", [$note ?: 'Documents saaf nahi the.', $id]);
            q("UPDATE technician_documents SET status = 'rejected', note = ? WHERE technician_id = ? AND status = 'pending'", [$note, $id]);
            notify('technician', $id, 'Application qubool nahi hui', $note ?: 'Documents dobara upload karein.', 'technician/documents.php', 'account');
            if ($t['email']) send_mail($t['email'], 'BulaoJi: documents dobara bhejein', '<p>Assalam o Alaikum ' . e($t['name']) . ',</p><p>Afsos, aap ki application abhi approve nahi ho saki.</p><p><b>Wajah:</b> ' . e($note ?: 'Documents saaf nahi the.') . '</p><p>App mein login kar ke Documents section se sahi documents dobara upload karein.</p>');
            flash('ok', 'Application reject kar di gayi.');
            break;
        case 'suspend':
            q("UPDATE technicians SET status = 'suspended', admin_note = ?, is_online = 0 WHERE id = ?", [$note ?: 'Admin ne suspend kiya', $id]);
            notify('technician', $id, 'Account suspend', $note ?: 'Support se rabta karein.', 'technician/index.php', 'account');
            flash('ok', 'Suspend kar diya.');
            break;
        case 'block':
            q("UPDATE technicians SET status = 'blocked', admin_note = ?, is_online = 0 WHERE id = ?", [$note, $id]);
            flash('ok', 'Block kar diya.');
            break;
        case 'reactivate':
            q("UPDATE technicians SET status = 'approved', admin_note = NULL WHERE id = ?", [$id]);
            notify('technician', $id, 'Account active', 'Aap ka account dobara active hai.', 'technician/index.php', 'account');
            flash('ok', 'Dobara active.');
            break;
        case 'doc':
            q('UPDATE technician_documents SET status = ?, note = ? WHERE id = ? AND technician_id = ?', [input('doc_status') === 'approved' ? 'approved' : 'rejected', $note, input_int('doc_id'), $id]);
            flash('ok', 'Document update.');
            break;
        case 'adjust':
            $amount = round((float)input('amount'), 2);
            $kind = input('kind') === 'payment' ? 'payment' : 'adjustment';
            if ($amount != 0) {
                q('INSERT INTO fee_ledger (technician_id, type, amount, ledger_date, note) VALUES (?, ?, ?, CURDATE(), ?)', [$id, $kind, $amount, $note ?: ($kind === 'payment' ? 'Cash payment (admin)' : 'Waiver')]);
                finance_enforce_one($id, fee_hour_reached());
                flash('ok', 'Ledger update ho gaya.');
            }
            break;
        case 'unsuspend_fee':
            q('UPDATE technicians SET fee_suspended = 0, suspended_reason = NULL WHERE id = ?', [$id]);
            notify('technician', $id, 'Account active', 'Admin ne aap ka account dobara chalu kar diya.', 'technician/index.php', 'fee');
            flash('ok', 'Fee suspension hata di (agar fee abhi bhi baqi hai to agle check par dobara lag sakti hai).');
            break;
    }
    redirect('admin/technician.php?id=' . $id);
}
$docs = q('SELECT * FROM technician_documents WHERE technician_id = ? ORDER BY id DESC', [$id])->fetchAll();
$jobs = q("SELECT b.id, b.status, b.final_price, b.created_at, u.name cust FROM bookings b LEFT JOIN users u ON u.id = b.customer_id WHERE b.technician_id = ? ORDER BY b.id DESC LIMIT 15", [$id])->fetchAll();
$reviews = q('SELECT r.*, u.name cust FROM reviews r LEFT JOIN users u ON u.id = r.customer_id WHERE r.technician_id = ? ORDER BY r.id DESC LIMIT 10', [$id])->fetchAll();
$ledger = q('SELECT * FROM fee_ledger WHERE technician_id = ? ORDER BY id DESC LIMIT 20', [$id])->fetchAll();
$balance = tech_fee_balance($id);
$overdue = tech_fee_overdue($id);
$docLabels = ['cnic_front' => 'CNIC front', 'cnic_back' => 'CNIC back', 'selfie' => 'Selfie', 'certificate' => 'Certificate', 'other' => 'Other'];
admin_header($t['name'], 'technicians');
?>
<div class="grid gap-6 xl:grid-cols-[1fr_1.3fr]">
<div>
<?php admin_card_start('Profile'); ?>
  <div class="flex items-center gap-4"><?php if ($t['avatar']): ?><img src="<?= e(upload_url($t['avatar'])) ?>" class="h-16 w-16 rounded-full object-cover" alt=""><?php else: ?><span class="grid h-16 w-16 place-items-center rounded-full bg-brand-400 text-2xl font-extrabold text-ink"><?= e(mb_substr($t['name'], 0, 1)) ?></span><?php endif; ?>
  <div><p class="text-xl font-extrabold text-ink"><?= e($t['name']) ?></p><p class="text-sm text-slate-500"><?= e($t['cat']) ?> · <?= e($t['city']) ?></p><p class="text-sm"><b>Status:</b> <?= e($t['status']) ?><?= $t['fee_suspended'] ? ' · <span class="font-bold text-rose-600">FEE SUSPENDED</span>' : '' ?></p></div></div>
  <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
    <div><dt class="label">Phone</dt><dd><?= e($t['phone']) ?></dd></div><div><dt class="label">Email</dt><dd><?= e($t['email'] ?: '—') ?></dd></div>
    <div><dt class="label">CNIC</dt><dd class="font-mono"><?= e($t['cnic']) ?></dd></div><div><dt class="label">Tajurba</dt><dd><?= e($t['experience']) ?></dd></div>
    <div><dt class="label">Rating</dt><dd><?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . '★ (' . (int)$t['rating_count'] . ')' : '—' ?></dd></div><div><dt class="label">Kul kamai</dt><dd><?= money($t['total_earnings']) ?></dd></div>
    <?php if ($t['admin_note']): ?><div class="col-span-2"><dt class="label">Admin note</dt><dd><?= e($t['admin_note']) ?></dd></div><?php endif; ?>
  </dl>
  <form method="post" class="mt-5 space-y-3 border-t border-slate-100 pt-4">
    <?= csrf_field() ?>
    <input class="field !py-2" name="note" placeholder="Note / wajah (reject, suspend ke liye)">
    <?php if (feature_on('training') && $t['status'] !== 'approved'): $tr = training_row($id); ?>
      <div class="rounded-xl p-3 text-sm font-bold <?= (int)$tr['passed'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' ?>"><i class="fa-solid fa-graduation-cap"></i> Training: <?= (int)$tr['passed'] ? 'Pass (' . (int)$tr['score'] . '%)' : 'Abhi pass nahi' . ($tr['attempts'] ? ' (' . (int)$tr['score'] . '%, ' . (int)$tr['attempts'] . ' koshish)' : '') ?>
      <?php if (!(int)$tr['passed']): ?><label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="skip_training" value="1"> Training ke baghair approve karein</label><?php endif; ?></div>
    <?php endif; ?>
    <div class="flex flex-wrap gap-2">
      <?php if ($t['status'] !== 'approved'): ?><button name="action" value="approve" class="btn btn-green !py-2"><i class="fa-solid fa-check"></i> Approve + email</button><?php endif; ?>
      <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?><button name="action" value="reject" class="btn btn-danger !py-2">Reject</button><?php endif; ?>
      <?php if ($t['status'] === 'approved'): ?><button name="action" value="suspend" class="btn btn-light !py-2">Suspend</button><?php endif; ?>
      <?php if (in_array($t['status'], ['suspended', 'blocked'], true)): ?><button name="action" value="reactivate" class="btn btn-green !py-2">Reactivate</button><?php endif; ?>
      <?php if ($t['status'] !== 'blocked'): ?><button name="action" value="block" class="btn btn-danger !py-2" onclick="return confirm('Block karein?')">Block</button><?php endif; ?>
    </div>
  </form>
<?php admin_card_end(); ?>
<?php admin_card_start('Platform fee'); ?>
  <div class="grid grid-cols-2 gap-3"><div class="rounded-xl bg-slate-50 p-3"><p class="label !mb-0">Baqi</p><p class="text-2xl font-extrabold"><?= money($balance) ?></p></div><div class="rounded-xl <?= $overdue > 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-50' ?> p-3"><p class="label !mb-0">Overdue</p><p class="text-2xl font-extrabold"><?= money($overdue) ?></p></div></div>
  <form method="post" class="mt-4 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="adjust">
    <input class="field !w-28 !py-2" name="amount" placeholder="Rs"><select class="field !w-44 !py-2" name="kind"><option value="payment">Cash payment mili</option><option value="adjustment">Waiver / maafi</option></select><input class="field !w-48 !py-2" name="note" placeholder="Note"><button class="btn btn-dark !py-2">Add</button></form>
  <?php if ($t['fee_suspended']): ?><form method="post" class="mt-3"><?= csrf_field() ?><button name="action" value="unsuspend_fee" class="btn btn-light !py-2 text-sm">Fee suspension manually hatayein</button></form><?php endif; ?>
  <table class="tbl mt-4"><?php foreach ($ledger as $l): ?><tr><td><?= e($l['ledger_date']) ?></td><td><?= e($l['type']) ?></td><td><?= e($l['note']) ?></td><td class="font-bold <?= $l['type'] === 'commission' ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $l['type'] === 'commission' ? '-' : '+' ?><?= money($l['amount']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<div>
<?php admin_card_start('Documents (' . count($docs) . ')'); ?>
  <div class="grid gap-4 sm:grid-cols-2">
  <?php foreach ($docs as $d): $isPdf = str_ends_with($d['file_path'], '.pdf'); $src = url('admin/file.php?path=' . urlencode($d['file_path'])); ?>
    <div class="rounded-xl border border-slate-200 p-3">
      <a href="<?= e($src) ?>" target="_blank"><?php if ($isPdf): ?><div class="grid h-40 place-items-center rounded-lg bg-slate-100 text-4xl text-slate-400"><i class="fa-solid fa-file-pdf"></i></div><?php else: ?><img src="<?= e($src) ?>" alt="" class="h-40 w-full rounded-lg object-cover"><?php endif; ?></a>
      <div class="mt-2 flex items-center justify-between"><p class="text-sm font-bold"><?= e($docLabels[$d['doc_type']] ?? $d['doc_type']) ?></p><span class="text-xs font-bold <?= $d['status'] === 'approved' ? 'text-emerald-600' : ($d['status'] === 'rejected' ? 'text-rose-600' : 'text-amber-600') ?>"><?= e($d['status']) ?></span></div>
      <form method="post" class="mt-2 flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="doc"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><input class="field !px-2 !py-1.5 text-xs" name="note" placeholder="note"><button name="doc_status" value="approved" class="btn btn-green !px-2 !py-1.5 text-xs" aria-label="Approve doc"><i class="fa-solid fa-check"></i></button><button name="doc_status" value="rejected" class="btn btn-danger !px-2 !py-1.5 text-xs" aria-label="Reject doc"><i class="fa-solid fa-xmark"></i></button></form>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if (!$docs): ?><p class="text-sm text-slate-400">Koi document upload nahi hua (purana v1 account ho sakta hai).</p><?php endif; ?>
<?php admin_card_end(); ?>
<?php admin_card_start('Recent jobs'); ?>
  <table class="tbl"><?php foreach ($jobs as $j): ?><tr><td><a class="underline" href="<?= e(url('admin/booking.php?id=' . $j['id'])) ?>">#<?= (int)$j['id'] ?></a></td><td><?= e($j['cust']) ?></td><td><?= $j['final_price'] !== null ? money($j['final_price']) : '—' ?></td><td><?= status_badge($j['status']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
<?php admin_card_start('Reviews'); ?>
  <?php foreach ($reviews as $r): ?><div class="border-b border-slate-50 py-2 text-sm"><span class="text-amber-400"><?= str_repeat('★', (int)$r['rating']) ?></span> <b><?= e($r['cust']) ?></b>: <?= e($r['comment']) ?></div><?php endforeach; ?>
  <?php if (!$reviews): ?><p class="text-sm text-slate-400">Koi review nahi</p><?php endif; ?>
<?php admin_card_end(); ?>
</div>
</div>
<?php admin_footer();
