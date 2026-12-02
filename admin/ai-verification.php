<?php
/**
 * AI Verification Center: overview, city / franchise statistics, the review queue, one report per account,
 * reviewer decisions, official-check records, corrections & appeals, audit log and settings.
 * City admins see only their own city (and only customers / technicians if their franchise allows it).
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
av_migrate();
$super = fr_admin_city() === null;
$types = av_visible_types();
if (!$types) {
    flash('error', 'Your franchise has no access to customers or technicians.');
    redirect('admin/index.php');
}
$id = input_int('id');
$tab = input('tab', $id ? 'report' : 'overview');

// ---------------------------------------------------------------- actions
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'settings' && $super) {
        nf_save_settings(['av_dhash_distance' => 'int', 'av_min_px' => 'int', 'av_blur_min' => 'float', 'av_ip_limit' => 'int', 'av_police_months' => 'int', 'av_retention_days' => 'int', 'av_audit_days' => 'int', 'av_ai_on' => 'bool', 'av_notify_users' => 'bool']);
        set_setting('av_dhash_distance', (string)min(16, (int)setting('av_dhash_distance', 6)));
        av_audit('settings', null, 'Verification settings changed.');
        flash('ok', 'Settings saved.');
        redirect('admin/ai-verification.php?tab=settings');
    }
    if ($a === 'auto_settings' && $super) {
        $m = input('av_auto_mode');
        set_setting('av_auto_mode', isset(AV_AUTO_MODES[$m]) ? $m : 'approve');
        set_setting('av_auto_min_score', (string)max(50, min(100, input_int('av_auto_min_score') ?: 90)));
        set_setting('av_auto_activate_tech', input('av_auto_activate_tech') === '1' ? '1' : '0');
        set_setting('av_require_official', input('av_require_official') === '1' ? '1' : '0');
        q('UPDATE av_checks SET needs_run = 1');
        av_audit('settings', null, 'Automatic decisions: ' . av_auto_mode() . ', min score ' . setting('av_auto_min_score', '90') . ', activate technicians ' . setting('av_auto_activate_tech', '0') . ', official check needed ' . setting('av_require_official', '1') . '.');
        flash('ok', 'Saved. All accounts will be checked again with the new rules in the next few minutes.');
        redirect('admin/ai-verification.php?tab=settings');
    }
    if ($a === 'ai_test' && $super) {
        [$ok, $text, $code, $raw] = av_base44('Connection test from the BulaoJi server. Reply with the word OK, then in one sentence say which inputs you accept: plain text only, images, or files.');
        $_SESSION['av_test'] = ['ok' => $ok, 'text' => $text, 'code' => $code, 'raw' => mb_substr((string)$raw, 0, 1500), 'at' => date('d M Y H:i')];
        av_audit('ai_test', null, 'Base44 connection test: ' . ($ok ? 'OK' : 'failed') . ' (HTTP ' . $code . ').');
        redirect('admin/ai-verification.php?tab=settings');
    }
    if ($a === 'run_all' && $super) {
        $r = av_tick(20);
        av_audit('run_all', null, 'Ran checks now: ' . json_encode($r));
        flash('ok', 'Checks ran: ' . (int)($r['checked'] ?? 0) . ' accounts checked, ' . (int)($r['new_checks'] ?? 0) . ' new.');
        redirect('admin/ai-verification.php');
    }
    $check = q_one('SELECT * FROM av_checks WHERE id = ?', [input_int('id')]);
    if (!$check || !av_can_see($check) || !in_array($check['subject_type'], $types, true)) {
        flash('error', 'Record not found or not in your city.');
        redirect('admin/ai-verification.php');
    }
    $cid = (int)$check['id'];
    $note = mb_substr(input('note'), 0, 250);
    $subjectName = av_subject_name($check);
    $userLink = 'my-verification.php';
    switch ($a) {
        case 'approve':
            if ($check['subject_type'] === 'technician' && setting('av_require_official', '1') === '1' && $check['official_status'] !== 'confirmed') {
                flash('error', 'Record the official CNIC / police check first (or switch off "Approval needs the official check" in Settings).');
                break;
            }
            if ((int)q_val("SELECT COUNT(*) FROM av_flags WHERE check_id = ? AND state = 'open' AND severity = 'high'", [$cid]) && input('confirm_flags') !== '1') {
                flash('error', 'There are open high flags. Clear them or tick "I have looked at the open flags".');
                break;
            }
            q("UPDATE av_checks SET status = 'approved', decided_auto = 0, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?", [$me['id'], $note ?: null, $cid]);
            av_audit('approved', $check, 'Approved by reviewer.' . ($note ? ' Note: ' . $note : ''));
            notify($check['subject_type'], (int)$check['subject_id'], 'Verification complete', 'Your account has been verified by our team.', $userLink);
            flash('ok', 'Approved.');
            break;
        case 'reject':
            if (mb_strlen($note) < 5) {
                flash('error', 'Write the reason for the rejection (the person will see it and can appeal).');
                break;
            }
            q("UPDATE av_checks SET status = 'rejected', decided_auto = 0, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?", [$me['id'], $note, $cid]);
            $applied = '';
            if (input('apply_account') === '1') {
                if ($check['subject_type'] === 'technician') {
                    q("UPDATE technicians SET status = 'rejected', is_online = 0, admin_note = ? WHERE id = ? AND status <> 'deleted'", ['Verification: ' . $note, $check['subject_id']]);
                    $applied = ' Technician application set to rejected.';
                } else {
                    q("UPDATE users SET status = 'blocked' WHERE id = ? AND role = 'customer'", [$check['subject_id']]);
                    $applied = ' Customer account blocked.';
                }
            }
            av_audit('rejected', $check, 'Rejected by reviewer. Reason: ' . $note . $applied);
            notify($check['subject_type'], (int)$check['subject_id'], 'Verification not accepted', 'Reason: ' . $note . ' You can appeal in "My verification".', $userLink);
            flash('ok', 'Rejected.' . $applied);
            break;
        case 'reopen':
            q('UPDATE av_checks SET status = auto_status, decided_auto = 2, decided_by = NULL, decided_at = NULL, decision_note = NULL, needs_run = 1 WHERE id = ?', [$cid]);
            av_audit('reopened', $check, 'Decision removed, back to the automatic status.' . ($note ? ' Note: ' . $note : ''));
            flash('ok', 'Decision removed.');
            break;
        case 'official':
            if (mb_strlen($note) < 4) {
                flash('error', 'Write the official source and reference (e.g. "NADRA Verisys ref 12345, police letter no. 678").');
                break;
            }
            q("UPDATE av_checks SET official_status = 'confirmed', official_ref = ?, official_by = ?, official_at = NOW(), needs_run = 1 WHERE id = ?", [$note, $me['id'], $cid]);
            av_audit('official_recorded', $check, 'Official check recorded by reviewer: ' . $note);
            flash('ok', 'Official check recorded.');
            break;
        case 'official_undo':
            q("UPDATE av_checks SET official_status = 'pending', official_ref = NULL, official_by = NULL, official_at = NULL, needs_run = 1 WHERE id = ?", [$cid]);
            av_audit('official_removed', $check, 'Official check record removed.');
            flash('ok', 'Official check removed.');
            break;
        case 'ask':
            if (mb_strlen($note) < 5) {
                flash('error', 'Write what the person should upload or correct.');
                break;
            }
            notify($check['subject_type'], (int)$check['subject_id'], 'Action needed for verification', $note, $check['subject_type'] === 'technician' ? 'technician/documents.php' : $userLink);
            av_audit('asked_user', $check, 'Asked the user: ' . $note);
            flash('ok', 'Message sent to ' . $subjectName . '.');
            break;
        case 'reverify':
            q('UPDATE av_checks SET needs_run = 1, needs_network = 1 WHERE id = ?', [$cid]);
            q("UPDATE av_files SET ocr_status = 'off' WHERE subject_type = ? AND subject_id = ? AND ocr_status = 'error'", [$check['subject_type'], $check['subject_id']]);
            av_run($cid, true);
            av_audit('reverified', $check, 'Re-verification run by reviewer.');
            flash('ok', 'Checked again.');
            break;
        case 'flag':
            $f = q_one('SELECT * FROM av_flags WHERE id = ? AND check_id = ?', [input_int('flag_id'), $cid]);
            $state = input('state') === 'confirmed' ? 'confirmed' : 'cleared';
            if ($f) {
                if ($state === 'cleared' && mb_strlen($note) < 3) {
                    flash('error', 'Write why this flag is not a problem.');
                    break;
                }
                q('UPDATE av_flags SET state = ?, state_by = ?, state_note = ? WHERE id = ?', [$state, $me['id'], $note ?: null, $f['id']]);
                av_audit('flag_' . $state, $check, (AV_FLAGS[$f['code']][0] ?? $f['code']) . ($note ? ': ' . $note : ''));
                // update the counts without new network calls
                q('UPDATE av_checks SET needs_run = 1 WHERE id = ?', [$cid]);
                av_run($cid, false);
                flash('ok', $state === 'cleared' ? 'Flag cleared.' : 'Flag confirmed.');
            }
            break;
        case 'reply':
            $r = q_one('SELECT * FROM av_requests WHERE id = ? AND check_id = ?', [input_int('req_id'), $cid]);
            if ($r && mb_strlen($note) >= 2) {
                q("UPDATE av_requests SET status = ?, reply = ?, replied_by = ?, replied_at = NOW() WHERE id = ?", [input('close') === '1' ? 'closed' : 'answered', $note, $me['id'], $r['id']]);
                notify($check['subject_type'], (int)$check['subject_id'], 'Answer to your ' . $r['kind'], $note, $userLink);
                av_audit('request_answered', $check, ucfirst($r['kind']) . ' answered: ' . $note);
                flash('ok', 'Answer sent.');
            }
            break;
        case 'ocr_view':
            av_audit('ocr_viewed', $check, 'Viewed the document text read by OCR (file #' . input_int('file_id') . ').');
            redirect('admin/ai-verification.php?id=' . $cid . '&ocr=' . input_int('file_id') . '#files');
    }
    redirect('admin/ai-verification.php?id=' . $cid);
}

// ---------------------------------------------------------------- scope helpers
[$cw, $cp] = fr_scope('c.city_id');
$typeIn = "c.subject_type IN ('" . implode("','", $types) . "')";

// ---------------------------------------------------------------- one report
if ($id) {
    $check = q_one('SELECT * FROM av_checks WHERE id = ?', [$id]);
    if (!$check || !av_can_see($check) || !in_array($check['subject_type'], $types, true)) {
        flash('error', 'Record not found or not in your city.');
        redirect('admin/ai-verification.php');
    }
    if (!q_val("SELECT id FROM av_audit WHERE check_id = ? AND action = 'report_viewed' AND actor_id = ? AND created_at > NOW() - INTERVAL 10 MINUTE", [$id, $me['id']])) {
        av_audit('report_viewed', $check, 'Report opened.');
    }
    $s = av_subject($check['subject_type'], (int)$check['subject_id']);
    $flags = q("SELECT * FROM av_flags WHERE check_id = ? ORDER BY state = 'open' DESC, FIELD(severity, 'high', 'medium', 'low'), id", [$id])->fetchAll();
    $files = q('SELECT id, doc_type, file_path, sha256, dhash, width, height, sharpness, editor, ocr_status, ocr_at, created_at FROM av_files WHERE subject_type = ? AND subject_id = ? ORDER BY id', [$check['subject_type'], $check['subject_id']])->fetchAll();
    $reqs = q('SELECT * FROM av_requests WHERE check_id = ? ORDER BY id DESC', [$id])->fetchAll();
    $audit = q('SELECT * FROM av_audit WHERE check_id = ? ORDER BY id DESC LIMIT 60', [$id])->fetchAll();
    $ocrShow = input_int('ocr');
    $names = [];
    foreach (q('SELECT DISTINCT u.id, u.name FROM users u WHERE u.id IN (SELECT decided_by FROM av_checks WHERE id = ? UNION SELECT official_by FROM av_checks WHERE id = ?)', [$id, $id])->fetchAll() as $u) {
        $names[(int)$u['id']] = $u['name'];
    }
    admin_header('Verification report', 'ai-verification');
    $isTech = $check['subject_type'] === 'technician';
    ?>
    <a href="<?= e(url('admin/ai-verification.php')) ?>" class="mb-4 inline-flex items-center gap-2 text-sm font-bold text-slate-600"><i class="fa-solid fa-arrow-left"></i> AI Verification Center</a>
    <?php
    $openFlags = array_values(array_filter($flags, static fn($f) => $f['state'] === 'open'));
    $v = av_verdict($check, $openFlags);
    $vt = ['approve' => ['bjv-ok', 'fa-circle-check', 'Recommended: Approve'], 'reject' => ['bjv-bad', 'fa-circle-xmark', 'Recommended: Reject'], 'review' => ['bjv-wait', 'fa-eye', 'Needs a person']][$v['decision']];
    $icons = ['pass' => ['fa-circle-check', 'text-emerald-500'], 'fail' => ['fa-circle-xmark', 'text-rose-500'], 'warn' => ['fa-triangle-exclamation', 'text-amber-500'], 'skip' => ['fa-circle-minus', 'text-slate-300']];
    $nPass = count(array_filter($v['checks'], static fn($c) => $c[0] === 'pass'));
    ?>
    <section class="bjv <?= $vt[0] ?> mb-5">
      <div class="bjv-top">
        <div class="bjv-score"><svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" stroke-opacity=".18" stroke-width="3.2"/><circle cx="18" cy="18" r="15.9" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-dasharray="<?= (int)$v['score'] ?> 100" transform="rotate(-90 18 18)"/></svg><span><b><?= (int)$v['score'] ?></b><small>/100</small></span></div>
        <div class="min-w-0 flex-1">
          <p class="bjv-kicker"><i class="fa-solid <?= $vt[1] ?>"></i> <?= e($vt[2]) ?> · <?= e(['high' => 'very sure', 'medium' => 'fairly sure', 'low' => 'not sure'][$v['confidence']]) ?></p>
          <h2 class="bjv-head"><?= e($v['headline']) ?></h2>
          <?php if (in_array($check['status'], ['approved', 'rejected'], true)): ?>
            <p class="bjv-done"><i class="fa-solid fa-gavel"></i> Decision: <b><?= e($check['status'] === 'approved' ? 'Approved' : 'Rejected') ?></b> <?= (int)$check['decided_auto'] === 1 ? 'automatically by the system' : 'by ' . e($names[(int)$check['decided_by']] ?? 'a reviewer') ?><?= $check['decided_at'] ? ', ' . e(date('d M Y H:i', strtotime((string)$check['decided_at']))) : '' ?></p>
          <?php elseif ($v['blockers'] && av_auto_mode() !== 'off'): ?>
            <p class="bjv-done"><i class="fa-solid fa-hand"></i> Not approved automatically because: <?= e(implode(' ', $v['blockers'])) ?></p>
          <?php endif; ?>
        </div>
      </div>
      <?php
      // CNIC card read by OCR (front side): the printed details next to the form
      $cardFront = $isTech ? q_one("SELECT id, ocr_enc FROM av_files WHERE subject_type = 'technician' AND subject_id = ? AND doc_type = 'cnic_front' AND ocr_status = 'done' ORDER BY id DESC LIMIT 1", [$check['subject_id']]) : null;
      $cardText = $cardFront ? av_decrypt($cardFront['ocr_enc']) : null;
      if ($cardText !== null && $s):
        $card = av_cnic_fields($cardText);
        $cardRows = av_cnic_compare($card, $s);
        $cardDup = array_filter($openFlags, static fn($f) => in_array($f['code'], ['cnic_reused', 'card_cnic_reused'], true));
      ?>
      <div class="bjv-why"><p class="bjv-label">CNIC card vs form</p>
        <div class="overflow-x-auto"><table class="tbl text-sm"><tr><th>Detail</th><th>On the card</th><th>On the form</th><th></th></tr>
        <?php foreach ($cardRows as [$lab, $cv, $fv, $st]): ?>
          <tr><td class="font-bold"><?= e($lab) ?></td><td class="font-mono"><?= $cv !== null && $cv !== '' ? e($cv) : '—' ?></td><td class="font-mono"><?= $fv !== null && $fv !== '' ? e($fv) : '—' ?></td>
          <td class="whitespace-nowrap"><?= ['match' => '<span class="font-bold text-emerald-700">✓ same</span>', 'ok' => '<span class="font-bold text-emerald-700">✓ valid</span>', 'mismatch' => '<span class="font-bold text-rose-700">✗ different</span>', 'bad' => '<span class="font-bold text-rose-700">✗ not valid</span>'][$st] ?? '<span class="text-slate-400">not read</span>' ?></td></tr>
        <?php endforeach; ?>
        </table></div>
        <?php if (av_card_matches($card, $s) && !$cardDup): ?><p class="mt-2 font-bold text-emerald-700"><i class="fa-solid fa-circle-check"></i> Card matches the form (number, name and date of birth). This is a machine check of the printed card, not a NADRA verification.</p><?php endif; ?>
        <?php if ($cardDup): ?><p class="mt-2 font-bold text-rose-700"><i class="fa-solid fa-bell"></i> This CNIC is already registered to another account. See the flags below.</p><?php endif; ?>
      </div>
      <?php elseif ($isTech): ?>
      <div class="bjv-why"><p class="bjv-label">CNIC card vs form</p><p class="text-sm text-slate-600"><?= e(['no_key' => 'Not read: the OCR key is not set up yet (Settings).', 'no_consent' => 'Not read: the technician did not allow automatic reading.', 'error' => 'Reading failed. Press Re-verify.'][$check['ocr_status']] ?? 'The CNIC front has not been read yet.') ?></p></div>
      <?php endif; ?>
      <?php if ($v['why']): ?>
      <div class="bjv-why"><p class="bjv-label">Why</p><ul><?php foreach (array_slice($v['why'], 0, 5) as $w): ?><li><?= e($w) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <details class="bjv-checks" <?= $v['decision'] !== 'approve' ? 'open' : '' ?>>
        <summary><span>What the system checked</span><span class="bjv-tally"><?= $nPass ?> of <?= count($v['checks']) ?> passed</span><i class="fa-solid fa-chevron-down"></i></summary>
        <ul><?php foreach ($v['checks'] as [$st, $t, $d]): ?><li><i class="fa-solid <?= $icons[$st][0] ?> <?= $icons[$st][1] ?>"></i><span><b><?= e($t) ?></b><?php if ($d !== ''): ?><small><?= e($d) ?></small><?php endif; ?></span></li><?php endforeach; ?></ul>
      </details>
    </section>
    <div class="mb-6 grid gap-4 lg:grid-cols-3">
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-xs font-bold uppercase text-slate-500"><?= $isTech ? 'Technician' : 'Customer' ?> #<?= (int)$check['subject_id'] ?> · <?= e(fr_city_name($check['city_id'] ? (int)$check['city_id'] : null) ?: 'No city') ?> · from <?= e($check['source']) ?></p>
            <h2 class="mt-1 text-2xl font-extrabold text-ink"><a class="underline decoration-slate-300" href="<?= e(url(av_subject_link($check))) ?>"><?= e($s['name'] ?? 'Deleted account') ?></a></h2>
            <?php if ($s): ?><p class="mt-1 text-sm text-slate-600"><?= e($s['phone']) ?><?= !empty($s['email']) ? ' · ' . e($s['email']) : '' ?><?php if ($isTech): ?> · CNIC <?= e(substr((string)$s['cnic'], 0, 5) . '-•••••••-' . substr((string)$s['cnic'], -1)) ?><?= !empty($s['father_name']) ? ' · s/o ' . e($s['father_name']) : '' ?><?= !empty($s['dob']) ? ' · born ' . e(date('d M Y', strtotime($s['dob']))) : '' ?><?php endif; ?> · account <?= e($s['status']) ?></p><?php endif; ?>
          </div>
          <div class="text-right"><?= av_check_badge($check) ?><?php if ($check['status'] !== $check['auto_status']): ?><p class="mt-1 text-xs text-slate-500">Automatic: <?= e(av_label($check['auto_status'])) ?></p><?php endif; ?><p class="mt-1 text-xs font-bold text-slate-500">Risk: <?= e(ucfirst($check['risk'])) ?> · <?= (int)$check['open_flags'] ?> open flag(s)</p></div>
        </div>
        <div class="mt-4 rounded-xl bg-slate-50 p-4 text-sm"><p class="font-extrabold text-ink"><i class="fa-solid fa-route mr-1"></i> Recommended next action</p><p class="mt-1 text-slate-700"><?= e($check['next_action'] ?: '—') ?></p></div>
        <div class="mt-3 rounded-xl border border-violet-100 bg-violet-50/60 p-4 text-sm">
          <p class="font-extrabold text-violet-900"><i class="fa-solid fa-robot mr-1"></i> AI explanation (Base44 <?= e(AV_AGENT) ?>)</p>
          <?php if ($check['ai_status'] === 'ok' && $check['ai_report']): ?><p class="mt-1 whitespace-pre-line text-slate-700"><?= e($check['ai_report']) ?></p><p class="mt-2 text-xs text-violet-700">Written by AI from the flag summary only (no names, numbers, photos or documents were sent). It is advice, not a decision.</p>
          <?php else: ?><p class="mt-1 text-slate-600"><?= e(['no_key' => 'Not connected: add the Base44 API key to core/config.local.php.', 'off' => 'Switched off in Settings.', 'error' => 'The last call to Base44 failed. See Settings > Test connection.'][$check['ai_status']] ?? 'Not run yet.') ?></p><?php endif; ?>
        </div>
      </section>
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h3 class="font-extrabold text-ink">Reviewer decision</h3>
        <?php if (in_array($check['status'], ['approved', 'rejected'], true)): ?>
          <p class="mt-2 text-sm text-slate-600"><?= e($check['status'] === 'approved' ? 'Approved' : 'Rejected') ?> <?= (int)$check['decided_auto'] === 1 ? 'automatically by the system' : 'by ' . e($names[(int)$check['decided_by']] ?? 'admin #' . (int)$check['decided_by']) ?>, <?= e(date('d M Y H:i', strtotime((string)$check['decided_at']))) ?><?= $check['decision_note'] ? '<br>“' . e($check['decision_note']) . '”' : '' ?></p>
          <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="action" value="reopen" class="btn btn-light w-full"><?= (int)$check['decided_auto'] === 1 ? 'Undo automatic decision' : 'Remove decision' ?></button></form>
        <?php else: ?>
          <form method="post" class="mt-3 space-y-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <textarea class="field" name="note" rows="2" placeholder="Note / reason (the person sees a rejection reason)"></textarea>
            <label class="flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox" name="confirm_flags" value="1"> I have looked at the open flags</label>
            <button name="action" value="approve" class="btn btn-primary w-full"><i class="fa-solid fa-check"></i> Approve</button>
            <label class="flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox" name="apply_account" value="1"> Also <?= $isTech ? 'reject the technician application' : 'block the customer account' ?></label>
            <button name="action" value="reject" class="btn btn-danger w-full" onclick="return confirm('Reject this verification?')"><i class="fa-solid fa-xmark"></i> Reject</button>
          </form>
        <?php endif; ?>
        <?php if ($isTech): ?>
        <h3 class="mt-5 font-extrabold text-ink">Official check (CNIC / police)</h3>
        <?php if ($check['official_status'] === 'confirmed'): ?>
          <p class="mt-1 text-sm text-emerald-700"><i class="fa-solid fa-circle-check"></i> Recorded by <?= e($names[(int)$check['official_by']] ?? 'admin') ?>, <?= e(date('d M Y', strtotime((string)$check['official_at']))) ?>: <?= e($check['official_ref']) ?></p>
          <form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="action" value="official_undo" class="text-xs font-bold text-rose-600 underline">Remove record</button></form>
        <?php else: ?>
          <p class="mt-1 text-xs text-slate-500">The system cannot do this. Check with the official source (e.g. NADRA Verisys, the police station) and write the reference here.</p>
          <form method="post" class="mt-2 space-y-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input class="field" name="note" placeholder="Source and reference number"><button name="action" value="official" class="btn btn-dark w-full">Record official check</button></form>
        <?php endif; ?>
        <?php endif; ?>
        <h3 class="mt-5 font-extrabold text-ink">Ask the person</h3>
        <form method="post" class="mt-2 space-y-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><textarea class="field" name="note" rows="2" placeholder="e.g. Please upload a clear photo of your CNIC back side."></textarea><button name="action" value="ask" class="btn btn-light w-full"><i class="fa-solid fa-paper-plane"></i> Ask for documents / correction</button></form>
        <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="action" value="reverify" class="btn btn-light w-full"><i class="fa-solid fa-rotate"></i> Re-verify now</button></form>
        <p class="mt-2 text-xs text-slate-400">Last run <?= $check['last_run_at'] ? e(time_ago($check['last_run_at'])) : 'never' ?> · <?= (int)$check['run_count'] ?> run(s) · OCR: <?= e($check['ocr_status']) ?><?= $check['consent_at'] ? '' : ' (no consent)' ?></p>
      </section>
    </div>
    <?php admin_card_start('Flags and reasons'); ?>
    <div class="overflow-x-auto"><table class="tbl"><tr><th>Severity</th><th>Check</th><th>Reason</th><th>Related</th><th>State</th><th></th></tr>
    <?php foreach ($flags as $f): $rel = $f['related_type'] && $f['related_id'] ? q_one('SELECT id FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$f['related_type'], $f['related_id']]) : null; ?>
      <tr class="<?= $f['state'] !== 'open' ? 'opacity-60' : '' ?>">
        <td><span class="whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-extrabold <?= ['high' => 'bg-rose-100 text-rose-700', 'medium' => 'bg-amber-100 text-amber-800', 'low' => 'bg-slate-100 text-slate-600'][$f['severity']] ?? '' ?>"><?= e(strtoupper($f['severity'])) ?></span></td>
        <td class="font-bold"><?= e(AV_FLAGS[$f['code']][0] ?? $f['code']) ?></td>
        <td class="max-w-md text-sm"><?= e($f['reason']) ?><?= $f['state_note'] ? '<br><span class="text-xs text-slate-500">Reviewer: ' . e($f['state_note']) . '</span>' : '' ?></td>
        <td class="text-sm"><?php if ($f['related_type']): ?><?= $rel ? '<a class="underline" href="' . e(url('admin/ai-verification.php?id=' . $rel['id'])) . '">' . e(ucfirst($f['related_type'])) . ' #' . (int)$f['related_id'] . '</a>' : e(ucfirst($f['related_type'])) . ' #' . (int)$f['related_id'] ?><?php else: ?>—<?php endif; ?></td>
        <td class="text-sm font-bold"><?= e($f['state']) ?></td>
        <td class="whitespace-nowrap"><?php if ($f['state'] === 'open'): ?><form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="flag"><input type="hidden" name="flag_id" value="<?= (int)$f['id'] ?>"><input class="field !w-36 !py-1.5 text-xs" name="note" placeholder="Why?"><button name="state" value="cleared" class="btn btn-light !px-3 !py-1.5 text-xs">Clear</button><button name="state" value="confirmed" class="btn btn-danger !px-3 !py-1.5 text-xs">Confirm</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$flags): ?><tr><td colspan="6" class="text-slate-400">No flags. <?= $check['last_run_at'] ? '' : 'The check has not run yet.' ?></td></tr><?php endif; ?>
    </table></div>
    <?php admin_card_end(); ?>
    <div id="files"></div>
    <?php admin_card_start('Document checks'); ?>
    <div class="overflow-x-auto"><table class="tbl"><tr><th>Document</th><th>Size</th><th>Sharpness</th><th>Fingerprint</th><th>Metadata</th><th>OCR</th><th></th></tr>
    <?php foreach ($files as $f): $private = strpos($f['file_path'], 'private/') === 0; ?>
      <tr>
        <td class="font-bold"><a class="underline" target="_blank" href="<?= e($private ? url('admin/file.php?path=' . rawurlencode($f['file_path'])) : upload_url($f['file_path'])) ?>"><?= e(av_doc_label($f['doc_type'])) ?></a><br><span class="text-xs font-normal text-slate-400"><?= e(date('d M Y', strtotime($f['created_at']))) ?></span></td>
        <td class="text-sm"><?= $f['width'] ? (int)$f['width'] . ' × ' . (int)$f['height'] : 'PDF' ?></td>
        <td class="text-sm"><?= $f['sharpness'] !== null ? e(number_format((float)$f['sharpness'], 1)) : '—' ?></td>
        <td class="font-mono text-[11px] text-slate-500">SHA-256 <?= e(substr($f['sha256'], 0, 12)) ?>…<?= $f['dhash'] !== null ? '<br>dHash ' . e(str_pad(base_convert((string)$f['dhash'], 10, 16), 16, '0', STR_PAD_LEFT)) : '' ?></td>
        <td class="text-sm"><?= $f['editor'] ? '<span class="font-bold text-amber-700">' . e($f['editor']) . '</span>' : '—' ?></td>
        <td class="text-sm"><?= e($f['ocr_status']) ?></td>
        <td><?php if ($f['ocr_status'] === 'done'): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>"><button name="action" value="ocr_view" class="btn btn-light !px-3 !py-1.5 text-xs">Read text</button></form><?php endif; ?></td>
      </tr>
      <?php if ($ocrShow === (int)$f['id']): $txt = av_decrypt((string)q_val('SELECT ocr_enc FROM av_files WHERE id = ?', [$f['id']])); ?>
      <tr><td colspan="7"><pre class="max-h-64 overflow-auto whitespace-pre-wrap rounded-xl bg-slate-50 p-3 text-xs"><?= e($txt ?? '(not available)') ?></pre><p class="text-xs text-slate-400">Opening this text was written to the audit log.</p></td></tr>
      <?php endif; ?>
    <?php endforeach; ?>
    <?php if (!$files): ?><tr><td colspan="7" class="text-slate-400">No files.</td></tr><?php endif; ?>
    </table></div>
    <p class="mt-3 text-xs text-slate-500">SHA-256 finds exactly the same file. dHash finds near copies (resized or re-saved); it does not recognise people. Sharpness is the variance of the Laplacian (low = maybe blurry).</p>
    <?php admin_card_end(); ?>
    <?php admin_card_start('Corrections and appeals'); ?>
    <?php foreach ($reqs as $r): ?>
      <div class="mb-3 rounded-xl border border-slate-200 p-4 text-sm"><p class="flex justify-between"><b><?= e(ucfirst($r['kind'])) ?></b><span class="text-xs text-slate-500"><?= e($r['status']) ?> · <?= e(time_ago($r['created_at'])) ?></span></p><p class="mt-1 whitespace-pre-line text-slate-700"><?= e($r['message']) ?></p>
      <?php if ($r['reply']): ?><p class="mt-2 rounded-lg bg-slate-50 p-2"><b>Answer:</b> <?= e($r['reply']) ?></p><?php endif; ?>
      <?php if ($r['status'] !== 'closed'): ?><form method="post" class="mt-2 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="req_id" value="<?= (int)$r['id'] ?>"><input class="field flex-1" name="note" placeholder="Answer (the person sees it)"><label class="flex items-center gap-1 text-xs font-bold"><input type="checkbox" name="close" value="1"> close</label><button name="action" value="reply" class="btn btn-dark">Send</button></form><?php endif; ?></div>
    <?php endforeach; ?>
    <?php if (!$reqs): ?><p class="text-sm text-slate-400">None.</p><?php endif; ?>
    <?php admin_card_end(); ?>
    <?php admin_card_start('Audit log'); ?>
    <div class="overflow-x-auto"><table class="tbl"><tr><th>Time</th><th>Who</th><th>Action</th><th>Details</th></tr>
    <?php foreach ($audit as $l): ?><tr><td class="whitespace-nowrap text-xs text-slate-500"><?= e(date('d M Y H:i', strtotime($l['created_at']))) ?></td><td class="text-sm"><?= e($l['actor_name']) ?> <span class="text-xs text-slate-400"><?= e($l['actor_type']) ?></span></td><td class="text-sm font-bold"><?= e(str_replace('_', ' ', $l['action'])) ?></td><td class="max-w-md text-sm"><?= e($l['details']) ?></td></tr><?php endforeach; ?>
    </table></div>
    <?php admin_card_end();
    admin_footer();
    exit;
}

// ---------------------------------------------------------------- overview / queue / requests / audit / settings
admin_header('AI Verification Center', 'ai-verification');
$tabs = ['overview' => 'Overview', 'requests' => 'Corrections & appeals', 'audit' => 'Audit log'];
if ($super) {
    $tabs['settings'] = 'Settings';
}
?>
<?php if (!av_on()): ?><div class="mb-4 rounded-2xl bg-amber-50 p-4 text-sm font-bold text-amber-900">AI verification is OFF, so new accounts are not checked. <?php if ($super): ?><a class="underline" href="<?= e(url('admin/app-feature.php?key=ai_verify')) ?>">Switch it on in App Features</a>.<?php endif; ?></div><?php endif; ?>
<div class="mb-5 flex flex-wrap gap-2"><?php foreach ($tabs as $k => $l): ?><a href="<?= e(url('admin/ai-verification.php?tab=' . $k)) ?>" class="rounded-xl px-4 py-2 text-sm font-bold <?= $tab === $k ? 'bg-ink text-white' : 'bg-white text-slate-600' ?>"><?= e($l) ?></a><?php endforeach; ?></div>
<?php
if ($tab === 'requests') {
    $rows = q("SELECT r.*, c.city_id FROM av_requests r JOIN av_checks c ON c.id = r.check_id WHERE $typeIn$cw ORDER BY r.status = 'open' DESC, r.id DESC LIMIT 100", $cp)->fetchAll();
    admin_card_start('Corrections & appeals');
    echo '<div class="overflow-x-auto"><table class="tbl"><tr><th>Kind</th><th>Account</th><th>Message</th><th>Status</th><th>Time</th></tr>';
    foreach ($rows as $r) {
        echo '<tr><td class="font-bold">' . e(ucfirst($r['kind'])) . '</td><td><a class="underline" href="' . e(url('admin/ai-verification.php?id=' . $r['check_id'])) . '">' . e(ucfirst($r['subject_type'])) . ' #' . (int)$r['subject_id'] . '</a></td><td class="max-w-md text-sm">' . e(mb_substr($r['message'], 0, 160)) . '</td><td class="font-bold">' . e($r['status']) . '</td><td class="text-xs text-slate-500">' . e(time_ago($r['created_at'])) . '</td></tr>';
    }
    if (!$rows) {
        echo '<tr><td colspan="5" class="text-slate-400">None.</td></tr>';
    }
    echo '</table></div>';
    admin_card_end();
    admin_footer();
    exit;
}
if ($tab === 'audit') {
    [$aw, $ap] = fr_scope('a.city_id');
    $rows = q("SELECT a.* FROM av_audit a WHERE 1=1$aw ORDER BY a.id DESC LIMIT 200", $ap)->fetchAll();
    admin_card_start('Audit log (latest 200)');
    echo '<div class="overflow-x-auto"><table class="tbl"><tr><th>Time</th><th>Who</th><th>Action</th><th>Account</th><th>Details</th></tr>';
    foreach ($rows as $l) {
        echo '<tr><td class="whitespace-nowrap text-xs text-slate-500">' . e(date('d M Y H:i', strtotime($l['created_at']))) . '</td><td class="text-sm">' . e($l['actor_name']) . ' <span class="text-xs text-slate-400">' . e($l['actor_type']) . '</span></td><td class="text-sm font-bold">' . e(str_replace('_', ' ', $l['action'])) . '</td><td class="text-sm">' . ($l['check_id'] ? '<a class="underline" href="' . e(url('admin/ai-verification.php?id=' . $l['check_id'])) . '">' . e(ucfirst((string)$l['subject_type'])) . ' #' . (int)$l['subject_id'] . '</a>' : '—') . '</td><td class="max-w-md text-sm">' . e($l['details']) . '</td></tr>';
    }
    echo '</table></div>';
    admin_card_end();
    admin_footer();
    exit;
}
if ($tab === 'settings' && $super) {
    $test = $_SESSION['av_test'] ?? null;
    unset($_SESSION['av_test']);
    $ocr = av_ocr_provider();
    $key = av_cfg('base44_api_key', 'BULAOJI_BASE44_KEY') !== '';
    $am = av_auto_mode();
    admin_card_start('Automatic decisions');
    ?>
    <form method="post" class="space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="auto_settings">
      <p class="text-sm text-slate-600">The system gives every account a score out of 100 and a reason in plain words. Choose what it may decide by itself. Doubtful accounts always go to a person, and every automatic decision can be undone in the report.</p>
      <div class="grid gap-3 md:grid-cols-3">
      <?php foreach (AV_AUTO_MODES as $k => [$l, $d]): ?>
        <label class="bjv-opt"><input type="radio" name="av_auto_mode" value="<?= e($k) ?>" <?= $am === $k ? 'checked' : '' ?>><span><b><?= e($l) ?><?= $k === 'approve' ? ' <em>recommended</em>' : '' ?></b><small><?= e($d) ?></small></span></label>
      <?php endforeach; ?>
      </div>
      <div class="grid gap-3 md:grid-cols-3">
        <div><label class="label">Approve only from score</label><input class="field" type="number" min="50" max="100" name="av_auto_min_score" value="<?= (int)setting('av_auto_min_score', 90) ?>"><p class="mt-1 text-xs text-slate-500">Default 90. Higher = more careful.</p></div>
        <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm"><input class="mt-1" type="checkbox" name="av_require_official" value="1" <?= setting('av_require_official', '1') === '1' ? 'checked' : '' ?>><span><b>Technicians need the official CNIC / police check</b><br><span class="text-xs text-slate-500">When ticked, technicians are never approved automatically before a person records the NADRA / police reference. Untick to let a matching CNIC card (OCR) be enough.</span></span></label>
        <label class="flex items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm"><input class="mt-1" type="checkbox" name="av_auto_activate_tech" value="1" <?= setting('av_auto_activate_tech', '0') === '1' ? 'checked' : '' ?>><span><b>Also open the technician's account</b><br><span class="text-xs text-slate-500">After an automatic approval the technician can go online at once (not when 3-step verification or the training test is still open).</span></span></label>
      </div>
      <button class="btn btn-dark">Save</button>
    </form>
    <?php
    admin_card_end();
    admin_card_start('Connections');
    ?>
    <div class="grid gap-4 md:grid-cols-3 text-sm">
      <div class="rounded-xl border border-slate-200 p-4"><p class="font-extrabold text-ink">Base44 agent</p><p class="mt-1"><?= $key ? '<span class="font-bold text-emerald-700">Key set</span>' : '<span class="font-bold text-rose-600">No key</span>' ?> · <?= e(AV_AGENT) ?></p><p class="mt-1 break-all text-xs text-slate-500"><?= e(av_cfg('base44_endpoint', 'BULAOJI_BASE44_ENDPOINT') ?: AV_BASE44_DEFAULT) ?></p><form method="post" class="mt-3"><?= csrf_field() ?><button name="action" value="ai_test" class="btn btn-dark" <?= $key ? '' : 'disabled' ?>>Test connection</button></form></div>
      <div class="rounded-xl border border-slate-200 p-4"><p class="font-extrabold text-ink">OCR (document text)</p><p class="mt-1"><?= $ocr ? '<span class="font-bold text-emerald-700">' . e($ocr === 'google' ? 'Google Cloud Vision' : 'OCR.space') . '</span>' : '<span class="font-bold text-rose-600">Not set up</span>' ?></p><p class="mt-1 text-xs text-slate-500">Runs only for technicians who allowed it. Without OCR, all other checks still run.</p></div>
      <div class="rounded-xl border border-slate-200 p-4"><p class="font-extrabold text-ink">Where keys go</p><p class="mt-1 text-xs text-slate-600">In <code>core/config.local.php</code> on the server (never in the database or code):<br><code>'base44_api_key' => '...'</code><br><code>'ocr_provider' => 'google'</code><br><code>'google_vision_key' => '...'</code></p></div>
    </div>
    <?php if ($test): ?>
      <div class="mt-4 rounded-xl <?= $test['ok'] ? 'bg-emerald-50' : 'bg-rose-50' ?> p-4 text-sm"><p class="font-extrabold"><?= $test['ok'] ? 'Base44 answered' : 'Base44 test failed' ?> · HTTP <?= (int)$test['code'] ?> · <?= e($test['at']) ?></p><p class="mt-1 whitespace-pre-line"><?= e($test['text']) ?></p><?php if ($test['raw'] !== ''): ?><details class="mt-2"><summary class="cursor-pointer text-xs font-bold">Raw reply</summary><pre class="mt-1 max-h-60 overflow-auto whitespace-pre-wrap text-xs"><?= e($test['raw']) ?></pre></details><?php endif; ?></div>
    <?php endif;
    admin_card_end();
    admin_card_start('Rules');
    echo nf_settings_form([
        'av_dhash_distance' => ['Similar image: max dHash distance (0-16)', 'int', 'Default 6 of 64 bits. Lower = only very close copies.'],
        'av_min_px' => ['Minimum document size (px, short side)', 'int', 'Default 480.'],
        'av_blur_min' => ['Blur limit (sharpness)', 'float', 'Default 60. Below this a document is flagged "may be blurry".'],
        'av_ip_limit' => ['Sign-ups from one network in 24 h', 'int', 'Default 4. Only a low note.'],
        'av_police_months' => ['Police certificate max age (months)', 'int', 'Default 12.'],
        'av_retention_days' => ['Keep OCR text after a decision (days)', 'int', 'Default 365, minimum 30.'],
        'av_audit_days' => ['Keep audit log (days)', 'int', 'Default 1095, minimum 365.'],
        'av_ai_on' => ['Use the Base44 agent for explanations', 'bool', ''],
        'av_notify_users' => ['Tell users when documents are missing', 'bool', ''],
    ]);
    admin_card_end();
    admin_footer();
    exit;
}

// overview
[$cityW, $cityP, $citySel] = fr_city_filter('c.city_id');
$fStatus = input('status');
$fType = input('type');
$fq = trim(input('q'));
$where = "WHERE $typeIn$cityW";
$p = $cityP;
if (isset(AV_STATUSES[$fStatus])) {
    $where .= ' AND c.status = ?';
    $p[] = $fStatus;
} elseif ($fStatus === 'queue') {
    $where .= " AND c.status IN ('duplicate','suspicious','manual_review')";
}
if (in_array($fType, $types, true)) {
    $where .= ' AND c.subject_type = ?';
    $p[] = $fType;
}
if ($fq !== '') {
    $where .= " AND ((c.subject_type = 'customer' AND c.subject_id IN (SELECT id FROM users WHERE name LIKE ? OR phone LIKE ?)) OR (c.subject_type = 'technician' AND c.subject_id IN (SELECT id FROM technicians WHERE name LIKE ? OR phone LIKE ?)) OR c.subject_id = ?)";
    array_push($p, '%' . $fq . '%', '%' . $fq . '%', '%' . $fq . '%', '%' . $fq . '%', (int)$fq);
}
$counts = [];
foreach (q("SELECT c.status, COUNT(*) n FROM av_checks c WHERE $typeIn$cityW GROUP BY c.status", $cityP)->fetchAll() as $r) {
    $counts[$r['status']] = (int)$r['n'];
}
$total = array_sum($counts);
$checked = (int)q_val("SELECT COUNT(*) FROM av_checks c WHERE $typeIn$cityW AND c.last_run_at IS NOT NULL", $cityP);
$docReports = (int)q_val("SELECT COUNT(DISTINCT CONCAT(f.subject_type, f.subject_id)) FROM av_files f JOIN av_checks c ON c.subject_type = f.subject_type AND c.subject_id = f.subject_id WHERE $typeIn$cityW", $cityP);
$openReq = (int)q_val("SELECT COUNT(*) FROM av_requests r JOIN av_checks c ON c.id = r.check_id WHERE r.status = 'open' AND $typeIn$cityW", $cityP);
$pg = paginate((int)q_val("SELECT COUNT(*) FROM av_checks c $where", $p), 30);
$rows = q("SELECT c.* FROM av_checks c $where ORDER BY FIELD(c.status, 'suspicious', 'duplicate', 'manual_review', 'docs_incomplete', 'official_pending', 'pending', 'basic_passed', 'approved', 'rejected'), c.id DESC LIMIT {$pg['limit']} OFFSET {$pg['offset']}", $p)->fetchAll();
$tiles = [
    ['Accounts checked', $checked, 'of ' . $total . ' accounts', 'bg-white', ''],
    ['Pending verification', ($counts['pending'] ?? 0) + ($counts['manual_review'] ?? 0) + ($counts['official_pending'] ?? 0) + ($counts['docs_incomplete'] ?? 0), 'waiting for checks or a person', 'bg-white', ''],
    ['Duplicate registrations', $counts['duplicate'] ?? 0, 'same phone / email / CNIC / file', ($counts['duplicate'] ?? 0) ? 'bg-rose-50' : 'bg-white', 'duplicate'],
    ['Suspicious accounts', $counts['suspicious'] ?? 0, 'match a blocked account', ($counts['suspicious'] ?? 0) ? 'bg-rose-600 text-white' : 'bg-white', 'suspicious'],
    ['Document reports', $docReports, 'accounts with checked files', 'bg-white', ''],
    ['Official check pending', $counts['official_pending'] ?? 0, 'CNIC / police by a reviewer', 'bg-white', 'official_pending'],
    ['Approved', $counts['approved'] ?? 0, 'by a reviewer', 'bg-white', 'approved'],
    ['Open corrections / appeals', $openReq, 'from users', $openReq ? 'bg-amber-50' : 'bg-white', ''],
];
?>
<div class="bj-stats mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
<?php foreach ($tiles as [$l, $n, $sub, $cls, $st]): ?>
  <a <?= $st ? 'href="' . e(url('admin/ai-verification.php?status=' . $st)) . '"' : ($l === 'Open corrections / appeals' ? 'href="' . e(url('admin/ai-verification.php?tab=requests')) . '"' : '') ?> class="rounded-2xl <?= $cls ?> p-5 shadow-sm"><p class="text-xs font-bold uppercase <?= strpos($cls, 'text-white') !== false ? 'text-rose-100' : 'text-slate-500' ?>"><?= e($l) ?></p><p class="mt-1 text-3xl font-extrabold"><?= number_format((int)$n) ?></p><p class="text-xs <?= strpos($cls, 'text-white') !== false ? 'text-rose-100' : 'text-slate-400' ?>"><?= e($sub) ?></p></a>
<?php endforeach; ?>
</div>
<?php
// city + franchise statistics
$cityRows = q("SELECT c.city_id, COUNT(*) total, SUM(c.status IN ('duplicate')) dup, SUM(c.status = 'suspicious') sus, SUM(c.status IN ('pending','manual_review','docs_incomplete','official_pending')) pend, SUM(c.status = 'approved') ok, SUM(c.status = 'rejected') rej FROM av_checks c WHERE $typeIn$cityW GROUP BY c.city_id ORDER BY total DESC", $cityP)->fetchAll();
$cities = fr_cities();
admin_card_start('City-wise and franchise-wise', $super ? '<form method="post" class="inline">' . csrf_field() . '<button name="action" value="run_all" class="btn btn-light !py-1.5 text-xs"><i class="fa-solid fa-rotate"></i> Run checks now</button></form>' : '');
?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>City</th><th>Franchise</th><th>Checked</th><th>Pending</th><th>Duplicates</th><th>Suspicious</th><th>Approved</th><th>Rejected</th></tr>
<?php foreach ($cityRows as $r): $c = $r['city_id'] ? ($cities[(int)$r['city_id']] ?? null) : null; $admins = $r['city_id'] ? (int)q_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active' AND city_id = ?", [$r['city_id']]) : 0; ?>
<tr><td class="font-bold"><a class="underline" href="<?= e(url('admin/ai-verification.php?city=' . ($r['city_id'] ? (int)$r['city_id'] : -1))) ?>"><?= e($c['name'] ?? ($r['city_id'] ? 'City #' . $r['city_id'] : 'No city')) ?></a></td>
<td class="text-sm"><?= $c ? e(($c['franchise_status'] ?? 'active') === 'active' ? ($admins ? 'Active · ' . $admins . ' admin(s)' : 'Head office') : 'Inactive') : '—' ?></td>
<td><?= (int)$r['total'] ?></td><td><?= (int)$r['pend'] ?></td><td class="<?= $r['dup'] ? 'font-bold text-rose-600' : '' ?>"><?= (int)$r['dup'] ?></td><td class="<?= $r['sus'] ? 'font-bold text-rose-600' : '' ?>"><?= (int)$r['sus'] ?></td><td><?= (int)$r['ok'] ?></td><td><?= (int)$r['rej'] ?></td></tr>
<?php endforeach; ?>
<?php if (!$cityRows): ?><tr><td colspan="8" class="text-slate-400">No accounts checked yet.</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); ?>
<?php admin_card_start('Accounts'); ?>
<form class="mb-4 flex flex-wrap gap-2">
  <select class="field !w-56 !py-2" name="status" onchange="this.form.submit()"><option value="">All statuses</option><option value="queue" <?= $fStatus === 'queue' ? 'selected' : '' ?>>Needs a person (queue)</option><?php foreach (AV_STATUSES as $k => [$l]): ?><option value="<?= $k ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
  <?php if (count($types) > 1): ?><select class="field !w-40 !py-2" name="type" onchange="this.form.submit()"><option value="">All accounts</option><option value="customer" <?= $fType === 'customer' ? 'selected' : '' ?>>Customers</option><option value="technician" <?= $fType === 'technician' ? 'selected' : '' ?>>Technicians</option></select><?php endif; ?>
  <?= fr_city_select($citySel) ?>
  <input class="field !w-56 !py-2" name="q" value="<?= e($fq) ?>" placeholder="Name, phone or #id"><button class="btn btn-dark !py-2">Search</button>
</form>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Account</th><th>City</th><th>Status</th><th>System says</th><th>Flags</th><th>Source</th><th>Checked</th></tr>
<?php foreach ($rows as $r): ?>
<tr><td><a class="font-bold underline" href="<?= e(url('admin/ai-verification.php?id=' . $r['id'])) ?>"><?= e(av_subject_name($r)) ?></a><br><span class="text-xs text-slate-500"><?= e(ucfirst($r['subject_type'])) ?> #<?= (int)$r['subject_id'] ?></span></td>
<td class="text-sm"><?= e(fr_city_name($r['city_id'] ? (int)$r['city_id'] : null) ?: '—') ?></td>
<td><?= av_check_badge($r) ?></td><td><?= av_verdict_pill($r['verdict'], $r['score']) ?></td>
<td><?= (int)$r['open_flags'] ?></td><td class="text-sm"><?= e($r['source']) ?></td><td class="text-xs text-slate-500"><?= $r['last_run_at'] ? e(time_ago($r['last_run_at'])) : 'waiting' ?></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="text-slate-400">Nothing here.</td></tr><?php endif; ?>
</table></div>
<?php if ($pg['pages'] > 1): ?><div class="mt-4 flex gap-2"><?php for ($i = 1; $i <= $pg['pages']; $i++): ?><a class="rounded-lg px-3 py-1 text-sm font-bold <?= $i === $pg['page'] ? 'bg-ink text-white' : 'bg-slate-100' ?>" href="<?= e(url('admin/ai-verification.php?' . http_build_query(array_filter(['status' => $fStatus, 'type' => $fType, 'q' => $fq, 'city' => $citySel ?: null, 'page' => $i])))) ?>"><?= $i ?></a><?php endfor; ?></div><?php endif; ?>
<?php admin_card_end();
admin_footer();
