<?php
/**
 * "My verification" for customers and technicians: status of the automatic checks, what to fix,
 * permission for document reading (OCR), and a form to send a correction or an appeal to the team.
 */
require_once __DIR__ . '/core/bootstrap.php';
$me = require_role(['customer', 'technician']);
$type = $me['type'];
$back = $type === 'technician' ? 'technician/documents.php' : 'customer/profile.php';
if (!av_on()) {
    app_header('My verification', ['back' => $back]);
    echo '<div class="card p-6 text-center text-sm text-slate-500">Automatic verification is not switched on.</div>';
    app_footer('profile');
    exit;
}
av_migrate();
$check = q_one('SELECT * FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$type, $me['id']]);
if (!$check) {
    av_on_account($type, (int)$me['id'], 'backfill');
    $check = q_one('SELECT * FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$type, $me['id']]);
}
if (!$check) {
    redirect($back);
}
$actor = ['type' => $type, 'id' => $me['id'], 'name' => $me['name']];
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'consent' && $type === 'technician') {
        if (input('on') === '1') {
            q('UPDATE av_checks SET consent_at = NOW(), needs_network = 1 WHERE id = ?', [$check['id']]);
            av_audit('consent_given', $check, 'Allowed automatic document reading (OCR).', $actor);
            flash('ok', 'Thank you. Your documents will be read automatically.');
        } else {
            q('UPDATE av_checks SET consent_at = NULL WHERE id = ?', [$check['id']]);
            q("UPDATE av_files SET ocr_enc = NULL, ocr_status = 'withdrawn' WHERE subject_type = 'technician' AND subject_id = ?", [$me['id']]);
            av_audit('consent_withdrawn', $check, 'Withdrew permission for OCR; stored document text deleted.', $actor);
            flash('ok', 'Done. Document reading is off and the text read before was deleted.');
        }
    } elseif ($a === 'request') {
        $kind = input('kind') === 'appeal' ? 'appeal' : 'correction';
        $msg = trim(mb_substr(input('message'), 0, 1000));
        $openCount = (int)q_val("SELECT COUNT(*) FROM av_requests WHERE check_id = ? AND status = 'open'", [$check['id']]);
        if (mb_strlen($msg) < 10) {
            flash('error', 'Please write at least a sentence (10 letters or more).');
        } elseif ($openCount >= 3) {
            flash('error', 'You already have 3 open requests. Please wait for the team to answer.');
        } else {
            q('INSERT INTO av_requests (check_id, subject_type, subject_id, kind, message) VALUES (?, ?, ?, ?, ?)', [$check['id'], $type, $me['id'], $kind, $msg]);
            q('UPDATE av_checks SET needs_run = 1 WHERE id = ?', [$check['id']]);
            av_audit($kind . '_sent', $check, ucfirst($kind) . ' sent by the user.', $actor);
            fr_notify_city_admins($check['city_id'] ? (int)$check['city_id'] : null, 'Verification ' . $kind, ucfirst($type) . ' #' . $me['id'] . ' sent a ' . $kind . '.', 'admin/ai-verification.php?id=' . $check['id']);
            flash('ok', $kind === 'appeal' ? 'Your appeal was sent. A team member will answer.' : 'Your correction was sent. A team member will update your details.');
        }
    }
    redirect('my-verification.php');
}
$todo = av_user_todo($check);
$reqs = q('SELECT * FROM av_requests WHERE check_id = ? ORDER BY id DESC LIMIT 20', [$check['id']])->fetchAll();
$status = $check['status'];
$userText = [
    'pending' => 'We are checking your account. This usually takes a few minutes.',
    'basic_passed' => 'The automatic checks found no problem.',
    'duplicate' => 'Some of your details or files are already used by another account. A team member will look at it. If this is a mistake, send a correction or appeal below.',
    'suspicious' => 'A team member needs to review your account. If you think this is a mistake, send an appeal below.',
    'docs_incomplete' => 'Some documents are missing or need a clearer photo. Please see the list below.',
    'manual_review' => 'A team member is checking your documents by hand.',
    'official_pending' => 'Your automatic checks are done. Your CNIC and police certificate will now be checked with the official source by our team.',
    'approved' => 'Your account has been verified by our team.',
    'rejected' => 'Your verification was not accepted by our team. You can appeal below.',
][$status] ?? '';
app_header('My verification', ['back' => $back]);
?>
<div class="card p-5">
  <p class="label !mb-1">Verification status</p>
  <div class="mt-1"><?= av_badge($status) ?></div>
  <p class="mt-3 text-sm text-slate-600"><?= e($userText) ?></p>
  <?php if ($check['decision_note'] && in_array($status, ['approved', 'rejected'], true)): ?><p class="mt-2 rounded-xl bg-slate-50 p-3 text-sm text-slate-600"><b>Team:</b> <?= e($check['decision_note']) ?></p><?php endif; ?>
</div>
<?php if ($todo): ?>
<div class="card mt-4 p-5">
  <p class="font-extrabold text-ink">What to fix</p>
  <ul class="mt-2 space-y-2 text-sm text-slate-700"><?php foreach ($todo as $t): ?><li class="flex gap-2"><i class="fa-solid fa-circle-exclamation mt-0.5 text-amber-500"></i><span><?= e($t) ?></span></li><?php endforeach; ?></ul>
  <?php if ($type === 'technician'): ?><a class="btn btn-primary mt-4 w-full" href="<?= e(url('technician/documents.php')) ?>"><i class="fa-solid fa-upload"></i> Upload documents</a><?php else: ?><a class="btn btn-primary mt-4 w-full" href="<?= e(url('customer/profile.php')) ?>">Edit my profile</a><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($type === 'technician'): ?>
<div class="card mt-4 space-y-2 p-5 text-sm text-slate-600">
  <p class="font-extrabold text-ink">Official check</p>
  <p><?= $check['official_status'] === 'confirmed' ? 'Your CNIC / police documents were checked with the official source by our team.' : 'Not done yet. Automatic checks never count as an official CNIC or police verification; our team does this separately.' ?></p>
  <p class="pt-2 font-extrabold text-ink">Automatic document reading (OCR)</p>
  <p><?= $check['consent_at'] ? 'On. The text on your documents is read automatically and compared with your form. Your documents are not sent to any AI chat service.' : 'Off. A team member checks your documents by eye.' ?></p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="consent"><input type="hidden" name="on" value="<?= $check['consent_at'] ? '0' : '1' ?>"><button class="btn btn-light w-full"><?= $check['consent_at'] ? 'Turn off and delete the read text' : 'Allow automatic reading' ?></button></form>
</div>
<?php endif; ?>
<form method="post" class="card mt-4 space-y-3 p-5">
  <?= csrf_field() ?><input type="hidden" name="action" value="request">
  <p class="font-extrabold text-ink">Correct my details or appeal</p>
  <select class="field" name="kind"><option value="correction">Correction: some of my details are wrong</option><option value="appeal">Appeal: I disagree with a decision</option></select>
  <textarea class="field" name="message" rows="4" maxlength="1000" placeholder="What is wrong and what is correct? (Do not write passwords.)" required></textarea>
  <button class="btn btn-primary w-full">Send</button>
</form>
<?php if ($reqs): ?>
<div class="card mt-4 divide-y divide-slate-100">
  <?php foreach ($reqs as $r): ?>
  <div class="p-4 text-sm"><p class="flex items-center justify-between"><b><?= e(ucfirst($r['kind'])) ?></b><span class="rounded-full px-2 py-0.5 text-[11px] font-bold <?= $r['status'] === 'open' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>"><?= e(ucfirst($r['status'])) ?></span></p><p class="mt-1 text-slate-600"><?= nl2br(e($r['message'])) ?></p><?php if ($r['reply']): ?><p class="mt-2 rounded-xl bg-slate-50 p-3 text-slate-700"><b>Team:</b> <?= e($r['reply']) ?></p><?php endif; ?><p class="mt-1 text-xs text-slate-400"><?= e(time_ago($r['created_at'])) ?></p></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php app_footer('profile'); ?>
