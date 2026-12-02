<?php
/** Technician profile for admins: verify documents (sends email), suspend, fee adjustments. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$id = input_int('id');
$t = q_one('SELECT t.*, c.name cat FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.id = ?', [$id]);
if (!$t) { flash('error', 'No technician found.'); redirect('admin/technicians.php'); }
fr_require_city($t['city_id'] ? (int)$t['city_id'] : null, 'admin/technicians.php');
$frCityAdmin = fr_admin_city() !== null;

if (is_post()) {
    csrf_check();
    $note = mb_substr(input('note'), 0, 250);
    switch (input('action')) {
        case 'approve':
            if (feature_on('training') && !training_passed($id) && input('skip_training') !== '1') {
                flash('error', 'This technician has not passed the training test yet. Have them pass the test first, or tick "without training" and approve.');
                redirect('admin/technician.php?id=' . $id);
            }
            if (tv_on()) {
                if ($err = tv_advance($t, 'final_approve', $me)) {
                    flash('error', $err);
                    redirect('admin/technician.php?id=' . $id);
                }
            } elseif ($frCityAdmin) {
                flash('error', 'Only the super admin can give the final approval. Use "Send for final approval".');
                redirect('admin/technician.php?id=' . $id);
            }
            q("UPDATE technicians SET status = 'approved', verify_stage = NULL, verified_at = NOW(), final_by = ?, admin_note = NULL WHERE id = ?", [$me['id'], $id]);
            q("UPDATE technician_documents SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$id]);
            notify('technician', $id, 'Congratulations! Account verified', 'Now go online and start working.', 'technician/index.php', 'account');
            $sent = $t['email'] ? send_mail($t['email'], 'BulaoJi: your account is verified ✅', '<p>Assalam o Alaikum ' . e($t['name']) . ',</p><p>Congratulations! Your documents (CNIC) have been verified and your <b>BulaoJi Partner</b> account has been approved.</p><p>Open the app, tap the <b>Online</b> button and send offers on nearby requests.</p><p><a href="' . e(url('login.php?as=technician')) . '" style="display:inline-block;background:#facc15;color:#1e1b4b;padding:12px 22px;border-radius:12px;font-weight:bold;text-decoration:none">Log in</a></p><p style="color:#64748b;font-size:13px">Remember: on every completed order ' . e(commission_percent()) . '% platform fee has to be paid every night.</p>') : false;
            flash('ok', 'Technician approved.' . ($t['email'] ? ($sent ? ' Email sent.' : ' Email could not be sent (check SMTP settings).') : ' (There was no email address.)'));
            break;
        case 'tv_docs_ok':
        case 'tv_physical_done':
            $err = tv_advance($t, input('action') === 'tv_docs_ok' ? 'docs_ok' : 'physical_done', $me, $note);
            flash($err ? 'error' : 'ok', $err ?: (input('action') === 'tv_docs_ok' ? 'Step 1 done. The technician was asked to visit the office.' : 'Office verification marked done. Sent to the super admin for final approval.'));
            break;
        case 'tv_forward':
            if ($t['status'] === 'pending' && !tv_on()) {
                q("UPDATE technicians SET verify_stage = 'final', physical_by = ?, physical_note = ? WHERE id = ?", [$me['id'], $note ?: null, $id]);
                fr_notify_city_admins(null, 'Final approval needed', $t['name'] . ' was checked by the ' . fr_city_name($t['city_id'] ? (int)$t['city_id'] : null) . ' city admin. Please give the final approval.', 'admin/technician.php?id=' . $id, true);
                flash('ok', 'Sent to the super admin for final approval.');
            }
            break;
        case 'set_city':
            if (fr_is_super()) {
                $nc = input_int('city_id');
                q('UPDATE technicians SET city_id = ? WHERE id = ?', [$nc && isset(fr_cities()[$nc]) ? $nc : null, $id]);
                flash('ok', 'City saved.');
            }
            break;
        case 'reject':
            q("UPDATE technicians SET status = 'rejected', admin_note = ?, is_online = 0 WHERE id = ?", [$note ?: 'Documents were not clear.', $id]);
            q("UPDATE technician_documents SET status = 'rejected', note = ? WHERE technician_id = ? AND status = 'pending'", [$note, $id]);
            notify('technician', $id, 'Application not accepted', $note ?: 'Upload the documents again.', 'technician/documents.php', 'account');
            if ($t['email']) send_mail($t['email'], 'BulaoJi: please send your documents again', '<p>Assalam o Alaikum ' . e($t['name']) . ',</p><p>Sorry, your application could not be approved yet.</p><p><b>Reason:</b> ' . e($note ?: 'Documents were not clear.') . '</p><p>Log in to the app and upload the correct documents again from the Documents section.</p>');
            flash('ok', 'Application rejected.');
            break;
        case 'suspend':
            q("UPDATE technicians SET status = 'suspended', admin_note = ?, is_online = 0 WHERE id = ?", [$note ?: 'Suspended by admin', $id]);
            notify('technician', $id, 'Account suspend', $note ?: 'Please contact support.', 'technician/index.php', 'account');
            flash('ok', 'Suspended.');
            break;
        case 'block':
            q("UPDATE technicians SET status = 'blocked', admin_note = ?, is_online = 0 WHERE id = ?", [$note, $id]);
            flash('ok', 'Blocked.');
            break;
        case 'reactivate':
            if ($frCityAdmin && !$t['verified_at']) {
                flash('error', 'This technician never had the final approval. The super admin must approve them.');
                break;
            }
            q("UPDATE technicians SET status = 'approved', admin_note = NULL WHERE id = ?", [$id]);
            notify('technician', $id, 'Account active', 'Your account is active again.', 'technician/index.php', 'account');
            flash('ok', 'Active again.');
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
                flash('ok', 'Ledger updated.');
            }
            break;
        case 'unsuspend_fee':
            q('UPDATE technicians SET fee_suspended = 0, suspended_reason = NULL WHERE id = ?', [$id]);
            notify('technician', $id, 'Account active', 'Admin has turned your account on again.', 'technician/index.php', 'fee');
            flash('ok', 'Fee suspension removed (if the fee is still due, it may apply again at the next check).');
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
$docLabels = tv_doc_labels();
$stage = $t['status'] === 'pending' ? tv_stage($t) : null;
admin_header($t['name'], 'technicians');
?>
<div class="grid gap-6 xl:grid-cols-[1fr_1.3fr]">
<div>
<?php admin_card_start('Profile'); ?>
  <div class="flex items-center gap-4"><?php if ($t['avatar']): ?><img src="<?= e(upload_url($t['avatar'])) ?>" class="h-16 w-16 rounded-full object-cover" alt=""><?php else: ?><span class="grid h-16 w-16 place-items-center rounded-full bg-brand-400 text-2xl font-extrabold text-ink"><?= e(mb_substr($t['name'], 0, 1)) ?></span><?php endif; ?>
  <div><p class="text-xl font-extrabold text-ink"><?= e($t['name']) ?></p><p class="text-sm text-slate-500"><?= e($t['cat']) ?> · <?= e($t['city']) ?></p><p class="text-sm"><b>Status:</b> <?= e($t['status']) ?><?= $t['fee_suspended'] ? ' · <span class="font-bold text-rose-600">FEE SUSPENDED</span>' : '' ?></p></div></div>
  <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
    <div><dt class="label">Phone</dt><dd><?= e($t['phone']) ?></dd></div><div><dt class="label">Email</dt><dd><?= e($t['email'] ?: '—') ?></dd></div>
    <div><dt class="label">CNIC</dt><dd class="font-mono"><?= e($t['cnic']) ?></dd></div><div><dt class="label">Experience</dt><dd><?= e($t['experience']) ?></dd></div>
    <div><dt class="label">Rating</dt><dd><?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . '★ (' . (int)$t['rating_count'] . ')' : '—' ?></dd></div><div><dt class="label">Total earnings</dt><dd><?= money($t['total_earnings']) ?></dd></div>
    <?php if ($t['father_name'] || $t['dob'] || $t['caste'] || $t['last_name']): ?>
    <div><dt class="label">Father’s name</dt><dd><?= e($t['father_name'] ?: '—') ?></dd></div><div><dt class="label">Last name / caste</dt><dd><?= e(trim(($t['last_name'] ?: '') . ' / ' . ($t['caste'] ?: ''), ' /') ?: '—') ?></dd></div>
    <div><dt class="label">Date of birth</dt><dd><?= $t['dob'] ? e(date('d M Y', strtotime($t['dob']))) . ' (' . (int)((time() - strtotime($t['dob'])) / 31557600) . ' yrs)' : '—' ?></dd></div><div><dt class="label">Address</dt><dd><?= e($t['address'] ?: '—') ?></dd></div>
    <?php endif; ?>
    <?php if (fr_on()): ?><div class="col-span-2"><dt class="label">Franchise city</dt><dd>
      <?php if (fr_is_super()): ?><form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="set_city"><select class="field !w-44 !py-2" name="city_id"><option value="0">No city</option><?php foreach (fr_cities() as $cid => $c): ?><option value="<?= $cid ?>" <?= (int)$t['city_id'] === $cid ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select><button class="btn btn-light !py-2 text-sm">Save city</button></form>
      <?php else: ?><?= e(fr_city_name($t['city_id'] ? (int)$t['city_id'] : null) ?: '—') ?><?php endif; ?>
    </dd></div><?php endif; ?>
    <?php if ($t['admin_note']): ?><div class="col-span-2"><dt class="label">Admin note</dt><dd><?= e($t['admin_note']) ?></dd></div><?php endif; ?>
  </dl>
  <?php if ($stage && (tv_on() || $stage === 'final')): $order = array_keys(TV_STAGES); $pos = array_search($stage, $order, true); ?>
  <ol class="mt-5 grid gap-2 sm:grid-cols-3">
    <?php foreach (TV_STAGES as $k => [$sl, $sd]): $i = array_search($k, $order, true); $done = $i < $pos; $cur = $i === $pos; ?>
      <li class="rounded-xl p-3 text-sm <?= $done ? 'bg-emerald-50 text-emerald-800' : ($cur ? 'bg-amber-50 text-amber-800 ring-2 ring-amber-300' : 'bg-slate-50 text-slate-500') ?>"><p class="font-extrabold"><i class="fa-solid <?= $done ? 'fa-circle-check' : ($cur ? 'fa-hourglass-half' : 'fa-circle') ?>"></i> <?= $i + 1 ?>. <?= e($sl) ?></p><p class="mt-0.5 text-xs"><?= e($sd) ?></p>
        <?php if ($k === 'review' && $t['docs_checked_at']): ?><p class="mt-1 text-[11px] font-bold">Done <?= e(date('d M, h:i A', strtotime($t['docs_checked_at']))) ?></p><?php endif; ?>
        <?php if ($k === 'physical' && $t['physical_at']): ?><p class="mt-1 text-[11px] font-bold">Done <?= e(date('d M, h:i A', strtotime($t['physical_at']))) ?><?= $t['physical_note'] ? ' · ' . e($t['physical_note']) : '' ?></p><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <form method="post" class="mt-5 space-y-3 border-t border-slate-100 pt-4">
    <?= csrf_field() ?>
    <input class="field !py-2" name="note" placeholder="Note / reason (for reject, suspend)">
    <?php if (feature_on('training') && $t['status'] !== 'approved'): $tr = training_row($id); ?>
      <div class="rounded-xl p-3 text-sm font-bold <?= (int)$tr['passed'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' ?>"><i class="fa-solid fa-graduation-cap"></i> Training: <?= (int)$tr['passed'] ? 'Pass (' . (int)$tr['score'] . '%)' : 'Not passed yet' . ($tr['attempts'] ? ' (' . (int)$tr['score'] . '%, ' . (int)$tr['attempts'] . ' attempts)' : '') ?>
      <?php if (!(int)$tr['passed']): ?><label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="skip_training" value="1"> Approve without training</label><?php endif; ?></div>
    <?php endif; ?>
    <div class="flex flex-wrap gap-2">
      <?php if (tv_on() && $stage === 'review' && tv_can_act($t, 'review')): ?><button name="action" value="tv_docs_ok" class="btn btn-green !py-2"><i class="fa-solid fa-file-circle-check"></i> Step 1: documents OK, call to office</button><?php endif; ?>
      <?php if (tv_on() && $stage === 'physical' && tv_can_act($t, 'physical')): ?><button name="action" value="tv_physical_done" class="btn btn-green !py-2"><i class="fa-solid fa-building-circle-check"></i> Step 2: office verification done</button><?php endif; ?>
      <?php if (tv_on() && $stage === 'final' && !fr_is_super()): ?><span class="rounded-xl bg-sky-50 px-3 py-2 text-sm font-bold text-sky-800"><i class="fa-solid fa-hourglass-half"></i> Waiting for the super admin’s final approval</span><?php endif; ?>
      <?php if (!tv_on() && $frCityAdmin && $t['status'] === 'pending' && $stage !== 'final'): ?><button name="action" value="tv_forward" class="btn btn-green !py-2"><i class="fa-solid fa-share"></i> Send for final approval</button><?php endif; ?>
      <?php if (!tv_on() && $frCityAdmin && $stage === 'final'): ?><span class="rounded-xl bg-sky-50 px-3 py-2 text-sm font-bold text-sky-800"><i class="fa-solid fa-hourglass-half"></i> Waiting for the super admin’s final approval</span><?php endif; ?>
      <?php if ($t['status'] !== 'approved' && (tv_on() ? ($stage === 'final' && fr_is_super()) : !$frCityAdmin)): ?><button name="action" value="approve" class="btn btn-green !py-2"><i class="fa-solid fa-check"></i> <?= tv_on() ? 'Step 3: final approval + email' : 'Approve + email' ?></button><?php endif; ?>
      <?php if (in_array($t['status'], ['pending', 'approved'], true)): ?><button name="action" value="reject" class="btn btn-danger !py-2">Reject</button><?php endif; ?>
      <?php if ($t['status'] === 'approved'): ?><button name="action" value="suspend" class="btn btn-light !py-2">Suspend</button><?php endif; ?>
      <?php if (in_array($t['status'], ['suspended', 'blocked'], true)): ?><button name="action" value="reactivate" class="btn btn-green !py-2">Reactivate</button><?php endif; ?>
      <?php if ($t['status'] !== 'blocked'): ?><button name="action" value="block" class="btn btn-danger !py-2" onclick="return confirm('Block?')">Block</button><?php endif; ?>
    </div>
  </form>
<?php admin_card_end(); ?>
<?php admin_card_start('Platform fee'); ?>
  <div class="grid grid-cols-2 gap-3"><div class="rounded-xl bg-slate-50 p-3"><p class="label !mb-0">Remaining</p><p class="text-2xl font-extrabold"><?= money($balance) ?></p></div><div class="rounded-xl <?= $overdue > 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-50' ?> p-3"><p class="label !mb-0">Overdue</p><p class="text-2xl font-extrabold"><?= money($overdue) ?></p></div></div>
  <form method="post" class="mt-4 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="adjust">
    <input class="field !w-28 !py-2" name="amount" placeholder="Rs"><select class="field !w-44 !py-2" name="kind"><option value="payment">Cash payment received</option><option value="adjustment">Waiver</option></select><input class="field !w-48 !py-2" name="note" placeholder="Note"><button class="btn btn-dark !py-2">Add</button></form>
  <?php if ($t['fee_suspended']): ?><form method="post" class="mt-3"><?= csrf_field() ?><button name="action" value="unsuspend_fee" class="btn btn-light !py-2 text-sm">Remove fee suspension manually</button></form><?php endif; ?>
  <table class="tbl mt-4"><?php foreach ($ledger as $l): ?><tr><td><?= e($l['ledger_date']) ?></td><td><?= e($l['type']) ?></td><td><?= e($l['note']) ?></td><td class="font-bold <?= $l['type'] === 'commission' ? 'text-rose-600' : 'text-emerald-600' ?>"><?= $l['type'] === 'commission' ? '-' : '+' ?><?= money($l['amount']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
</div>
<div>
<?php if (av_on() && ($avc = q_one("SELECT * FROM av_checks WHERE subject_type = 'technician' AND subject_id = ?", [$id]))): ?>
<a href="<?= e(url('admin/ai-verification.php?id=' . $avc['id'])) ?>" class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm"><i class="fa-solid fa-fingerprint text-2xl text-ink"></i><span class="flex-1"><span class="block text-xs font-bold uppercase text-slate-500">AI verification</span><span class="font-bold text-ink"><?= (int)$avc['open_flags'] ?> open flag(s) · risk <?= e($avc['risk']) ?> · official check <?= $avc['official_status'] === 'confirmed' ? 'recorded' : 'not recorded' ?></span></span><?= av_verdict_pill($avc['verdict'] ?? null, $avc['score'] ?? null) ?> <?= av_check_badge($avc) ?><span class="text-sm font-bold underline">Open report</span></a>
<?php endif; ?>
<?php admin_card_start('Documents (' . count($docs) . ')'); ?>
  <div class="grid gap-4 sm:grid-cols-2">
  <?php foreach ($docs as $d): $isPdf = str_ends_with($d['file_path'], '.pdf'); $src = strpos($d['file_path'], 'public/') === 0 ? upload_url($d['file_path']) : url('admin/file.php?path=' . urlencode($d['file_path'])); ?>
    <div class="rounded-xl border border-slate-200 p-3">
      <a href="<?= e($src) ?>" target="_blank"><?php if ($isPdf): ?><div class="grid h-40 place-items-center rounded-lg bg-slate-100 text-4xl text-slate-400"><i class="fa-solid fa-file-pdf"></i></div><?php else: ?><img src="<?= e($src) ?>" alt="" class="h-40 w-full rounded-lg object-cover"><?php endif; ?></a>
      <div class="mt-2 flex items-center justify-between"><p class="text-sm font-bold"><?= e($docLabels[$d['doc_type']] ?? $d['doc_type']) ?></p><span class="text-xs font-bold <?= $d['status'] === 'approved' ? 'text-emerald-600' : ($d['status'] === 'rejected' ? 'text-rose-600' : 'text-amber-600') ?>"><?= e($d['status']) ?></span></div>
      <form method="post" class="mt-2 flex gap-1"><?= csrf_field() ?><input type="hidden" name="action" value="doc"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><input class="field !px-2 !py-1.5 text-xs" name="note" placeholder="note"><button name="doc_status" value="approved" class="btn btn-green !px-2 !py-1.5 text-xs" aria-label="Approve doc"><i class="fa-solid fa-check"></i></button><button name="doc_status" value="rejected" class="btn btn-danger !px-2 !py-1.5 text-xs" aria-label="Reject doc"><i class="fa-solid fa-xmark"></i></button></form>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if (!$docs): ?><p class="text-sm text-slate-400">No documents uploaded (may be an old v1 account).</p><?php endif; ?>
<?php admin_card_end(); ?>
<?php admin_card_start('Recent jobs'); ?>
  <table class="tbl"><?php foreach ($jobs as $j): ?><tr><td><a class="underline" href="<?= e(url('admin/booking.php?id=' . $j['id'])) ?>">#<?= (int)$j['id'] ?></a></td><td><?= e($j['cust']) ?></td><td><?= $j['final_price'] !== null ? money($j['final_price']) : '—' ?></td><td><?= status_badge($j['status']) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); ?>
<?php admin_card_start('Reviews'); ?>
  <?php foreach ($reviews as $r): ?><div class="border-b border-slate-50 py-2 text-sm"><span class="text-amber-400"><?= str_repeat('★', (int)$r['rating']) ?></span> <b><?= e($r['cust']) ?></b>: <?= e($r['comment']) ?></div><?php endforeach; ?>
  <?php if (!$reviews): ?><p class="text-sm text-slate-400">No reviews</p><?php endif; ?>
<?php admin_card_end(); ?>
</div>
</div>
<?php admin_footer();
