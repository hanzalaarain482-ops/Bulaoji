<?php
/**
 * AI verification: the plain-words verdict and automatic decisions.
 *
 * av_verdict() turns the open flags of an account into:
 *  - a recommendation (approve / reject / review) with a score out of 100 and a confidence,
 *  - the reasons in plain words,
 *  - every check that was done, passed ones included, so the owner can see what was looked at.
 *
 * av_auto_decide() then approves or rejects by itself, but only when the result is certain
 * (setting av_auto_mode). Everything else stays for a person. Every automatic decision is in the
 * audit log, shows "automatic" in the report, and a reviewer can undo it with one tap.
 */

/** Auto modes shown in Settings. */
const AV_AUTO_MODES = [
    'off' => ['Off', 'A person decides every account. The system only recommends.'],
    'approve' => ['Approve clear accounts', 'Accounts that pass every check are approved by themselves. Problems always go to a person.'],
    'both' => ['Approve clear + reject clear fraud', 'Also rejects accounts that match a blocked account or copy another account\'s CNIC and documents. Everything else goes to a person.'],
];

function av_auto_mode(): string
{
    $m = (string)setting('av_auto_mode', 'approve');
    return isset(AV_AUTO_MODES[$m]) ? $m : 'approve';
}

/** Extra columns (schema 2). Called from av_migrate(). */
function av_verdict_migrate(): void
{
    bj_add_column('av_checks', 'decided_auto', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('av_checks', 'verdict', "VARCHAR(10) NULL");
    bj_add_column('av_checks', 'score', 'TINYINT UNSIGNED NULL');
    foreach (['av_auto_mode' => 'approve', 'av_auto_min_score' => '90', 'av_auto_activate_tech' => '0'] as $k => $v) {
        if (setting($k, '__none__') === '__none__') {
            set_setting($k, $v);
        }
    }
}

/**
 * The verdict for one account.
 * @return array{decision:string, score:int, confidence:string, headline:string, why:array, checks:array, ocr_ok:bool, blockers:array}
 *   checks: list of [state (pass|fail|warn|skip), title, detail]
 */
function av_verdict(array $check, array $open): array
{
    $isTech = $check['subject_type'] === 'technician';
    $by = [];
    foreach ($open as $f) {
        $by[$f['code']][] = $f;
    }
    $has = static fn(string $code, ?string $sev = null): bool => !empty(array_filter($by[$code] ?? [], static fn($f) => $sev === null || $f['severity'] === $sev));
    $first = static fn(string $code): string => isset($by[$code][0]) ? (string)$by[$code][0]['reason'] : '';

    $checks = [];
    $add = static function (string $state, string $title, string $detail = '') use (&$checks): void {
        $checks[] = [$state, $title, $detail];
    };

    // ---- identity
    foreach (['phone' => 'Phone number', 'email' => 'Email', 'cnic' => 'CNIC number'] as $k => $label) {
        if ($k === 'cnic' && !$isTech) {
            continue;
        }
        if ($has($k . '_reused', 'high')) {
            $add('fail', $label . ' is already used by another account', $first($k . '_reused'));
        } elseif ($has($k . '_reused')) {
            $add('warn', $label . ' is also on this person\'s other account', 'A customer and a technician account of the same person is normal.');
        } else {
            $add('pass', $label . ' is not used by any other account');
        }
    }
    if ($has('blocked_match')) {
        $add('fail', 'Linked to a blocked or suspended account', $first('blocked_match'));
    } else {
        $add('pass', 'Not linked to any blocked or suspended account');
    }
    if ($has('rejected_match')) {
        $add('warn', 'Linked to an application that was rejected before', $first('rejected_match'));
    } elseif ($isTech) {
        $add('pass', 'Not linked to an application rejected before');
    }
    if ($isTech) {
        if ($has('identity_match')) {
            $add('warn', 'Another technician has the same name, father\'s name and birth date', $first('identity_match'));
        } else {
            $add('pass', 'No other technician with the same name, father\'s name and birth date');
        }
    }
    // ---- files
    if ($has('file_reused', 'high')) {
        $add('fail', 'A document is exactly the same file as on another account', $first('file_reused'));
    } elseif ($has('image_similar', 'medium')) {
        $add('warn', 'A photo looks almost the same as on another account', $first('image_similar'));
    } else {
        $add('pass', 'Photos and documents are not copied from another account');
    }
    if ($isTech) {
        if ($has('doc_missing') || $has('doc_rejected')) {
            $add('fail', 'Required documents are missing or were rejected', $first('doc_missing') ?: $first('doc_rejected'));
        } else {
            $add('pass', 'All required documents are uploaded');
        }
        if ($has('low_resolution') || $has('blurry')) {
            $add('warn', 'A document photo is small or blurry', $first('low_resolution') ?: $first('blurry'));
        } else {
            $add('pass', 'Document photos are clear');
        }
        if ($has('edited_metadata')) {
            $add('warn', 'A file was saved by an editing app', $first('edited_metadata'));
        } else {
            $add('pass', 'No sign of photo editing apps in the files');
        }
        if ($has('doc_expired') || $has('doc_old')) {
            $add('fail', 'A document seems expired or too old', $first('doc_expired') ?: $first('doc_old'));
        }
        if ($has('card_cnic_reused')) {
            $add('fail', 'The uploaded CNIC card belongs to another account', $first('card_cnic_reused'));
        }
        $mismatch = $has('cnic_mismatch') || $has('name_mismatch') || $has('dob_mismatch') || $has('father_mismatch') || $has('card_dates');
        if ($mismatch) {
            $add('fail', 'Text on the CNIC does not match the form', $first('cnic_mismatch') ?: ($first('name_mismatch') ?: ($first('dob_mismatch') ?: ($first('father_mismatch') ?: $first('card_dates')))));
        } elseif ($has('ocr_unreadable')) {
            $add('warn', 'The CNIC text could not be read', $first('ocr_unreadable'));
        }
    }
    $ocrOk = false;
    if ($isTech) {
        $ocrOk = in_array($check['ocr_status'], ['done', 'partial'], true) && !($has('cnic_mismatch') || $has('name_mismatch') || $has('dob_mismatch') || $has('father_mismatch') || $has('card_dates') || $has('card_cnic_reused') || $has('ocr_unreadable'))
            && (int)q_val("SELECT COUNT(*) FROM av_files WHERE subject_type = 'technician' AND subject_id = ? AND doc_type = 'cnic_front' AND ocr_status = 'done'", [$check['subject_id']]) > 0;
        if ($ocrOk) {
            $add('pass', 'CNIC card was read by OCR: number, name, father\'s name and birth date match the form, and the issue / expiry dates are valid');
        } elseif (!$has('cnic_mismatch') && !$has('name_mismatch') && !$has('dob_mismatch') && !$has('father_mismatch') && !$has('card_dates') && !$has('card_cnic_reused') && !$has('ocr_unreadable')) {
            $add('skip', 'CNIC card text not checked by machine', ['no_key' => 'OCR is not set up yet, so the CNIC card text was not read.', 'no_consent' => 'The technician did not allow reading the documents.', 'error' => 'Reading failed. Try "Re-verify".'][$check['ocr_status']] ?? 'Not read yet.');
        }
    }
    if ($has('signup_burst')) {
        $add('warn', 'Many accounts were made from the same internet in one day', 'Shared Wi-Fi can cause this, so it is only a note.');
    }
    if ($isTech) {
        $add($check['official_status'] === 'confirmed' ? 'pass' : 'skip', $check['official_status'] === 'confirmed' ? 'Official CNIC / police check recorded' : 'Official CNIC / police check not recorded yet', $check['official_status'] === 'confirmed' ? (string)$check['official_ref'] : 'Only a person can do this (e.g. NADRA Verisys).');
    }

    // ---- score
    // a match only counts fully when the other account was there first (the newer one is the copy)
    $sid = (int)$check['subject_id'];
    $older = static fn(array $f): bool => $f['related_type'] !== $check['subject_type'] || !$f['related_id'] || (int)$f['related_id'] < $sid;
    $score = 100;
    foreach ($open as $f) {
        $cls = AV_FLAGS[$f['code']][1] ?? 'review';
        if (!$older($f)) {
            $score -= 5;
            continue;
        }
        $score -= ['high' => 40, 'medium' => 20, 'low' => $cls === 'document' ? 8 : 3][$f['severity']] ?? 5;
    }
    if ($isTech && !$ocrOk) {
        $score -= 8; // CNIC not read by machine: a little less sure
    }
    $score = max(0, min(100, $score));

    // ---- decision
    $hasOlder = static fn(string $code): bool => !empty(array_filter($by[$code] ?? [], static fn($f) => $f['severity'] === 'high' && $older($f)));
    $highDup = count(array_filter($open, static fn($f) => $f['severity'] === 'high' && $older($f) && in_array($f['code'], ['phone_reused', 'email_reused', 'cnic_reused', 'card_cnic_reused', 'file_reused'], true)));
    $serious = array_filter($open, static function ($f) {
        $cls = AV_FLAGS[$f['code']][1] ?? 'review';
        return $f['severity'] !== 'low' || $cls === 'document';
    });
    $why = [];
    $blockers = [];
    if ($has('blocked_match')) {
        $decision = 'reject';
        $confidence = 'high';
        $headline = 'Reject: this account uses the details of a blocked account.';
        $why[] = $first('blocked_match');
    } elseif ($hasOlder('cnic_reused') && $hasOlder('file_reused')) {
        $decision = 'reject';
        $confidence = 'high';
        $headline = 'Reject: the CNIC and the same document file already belong to an older technician account.';
        $why[] = $first('cnic_reused');
        $why[] = $first('file_reused');
    } elseif ($highDup >= 2) {
        $decision = 'reject';
        $confidence = 'medium';
        $headline = 'Probably reject: several details are already used by other accounts.';
        foreach ($open as $f) {
            if ($f['severity'] === 'high') {
                $why[] = $f['reason'];
            }
        }
    } elseif ($serious && !array_filter($serious, $older)) {
        $decision = 'review';
        $confidence = 'medium';
        $headline = 'Probably fine: a newer account copied this account\'s details. Check the newer account, not this one.';
        foreach ($serious as $f) {
            $why[] = $f['reason'];
        }
    } elseif (!$serious) {
        $decision = 'approve';
        $confidence = (!$isTech || $ocrOk) && $score >= 95 ? 'high' : 'medium';
        $headline = $isTech
            ? ($ocrOk ? 'Approve: every check passed and the CNIC card matches the form.' : 'Approve: every check passed. The CNIC card was not read by machine.')
            : 'Approve: phone and email are not used by anyone else and nothing is linked to a blocked account.';
        $why[] = 'No duplicate phone, email' . ($isTech ? ', CNIC or document' : '') . ' was found.';
        if ($isTech) {
            $why[] = 'All required documents are there and clear.';
        }
        if ($isTech && !$ocrOk) {
            $blockers[] = 'CNIC text not read by machine (set up OCR to make this automatic).';
        }
        if ($isTech && setting('av_require_official', '1') === '1' && $check['official_status'] !== 'confirmed') {
            $blockers[] = 'Settings say approval needs the official CNIC / police check, and it is not recorded yet.';
        }
    } else {
        $decision = 'review';
        $confidence = 'low';
        $hasDocs = (bool)array_filter($serious, static fn($f) => (AV_FLAGS[$f['code']][1] ?? '') === 'document');
        $onlyDocs = $hasDocs && !array_filter($serious, static fn($f) => (AV_FLAGS[$f['code']][1] ?? '') !== 'document');
        $headline = $onlyDocs ? 'Wait: documents are missing or unclear. The person has been asked to upload them.' : 'A person should look: something does not match, but it is not clear fraud.';
        foreach ($serious as $f) {
            $why[] = $f['reason'];
        }
    }
    return [
        'decision' => $decision, 'score' => $score, 'confidence' => $confidence, 'headline' => $headline,
        'why' => array_values(array_unique(array_filter($why))), 'checks' => $checks, 'ocr_ok' => $ocrOk, 'blockers' => $blockers,
    ];
}

/**
 * Approves or rejects by itself when the verdict is certain. Called by av_run() after every check.
 * Never changes a decision made by a person. Undoes its own approval when a new problem appears.
 */
function av_auto_decide(int $checkId, array $open): void
{
    $check = q_one('SELECT * FROM av_checks WHERE id = ?', [$checkId]);
    if (!$check) {
        return;
    }
    $v = av_verdict($check, $open);
    q('UPDATE av_checks SET verdict = ?, score = ? WHERE id = ?', [$v['decision'], $v['score'], $checkId]);
    $mode = av_auto_mode();
    $type = $check['subject_type'];
    $sys = ['type' => 'system', 'name' => 'Auto decision'];
    $decided = in_array($check['status'], ['approved', 'rejected'], true);

    // our own earlier decision no longer fits: give it back to a person
    if ($decided && (int)$check['decided_auto'] === 1 && $v['decision'] !== ($check['status'] === 'approved' ? 'approve' : 'reject')) {
        q('UPDATE av_checks SET status = auto_status, decided_auto = 0, decided_by = NULL, decided_at = NULL, decision_note = NULL WHERE id = ?', [$checkId]);
        av_audit('auto_undone', $check, 'Automatic ' . ($check['status'] === 'approved' ? 'approval' : 'rejection') . ' removed: the new check says "' . $v['headline'] . '"', $sys);
        fr_notify_city_admins($check['city_id'] ? (int)$check['city_id'] : null, 'Verification: please look again', ucfirst($type) . ' #' . (int)$check['subject_id'] . ': ' . $v['headline'], 'admin/ai-verification.php?id=' . $checkId);
        return;
    }
    // decided_auto = 2: a person removed a decision, so the system only recommends for this account
    if ($decided || $mode === 'off' || $check['status'] === 'pending' || (int)$check['decided_auto'] === 2) {
        return;
    }
    [$state] = av_account_state($type, (int)$check['subject_id']);
    if (in_array($state, ['blocked', 'rejected', 'deleted'], true)) {
        return; // the account is already closed by an admin
    }
    $minScore = max(50, min(100, (int)setting('av_auto_min_score', 90)));
    if ($v['decision'] === 'approve' && $v['confidence'] === 'high' && $v['score'] >= $minScore && !$v['blockers']) {
        $note = 'Automatic: ' . $v['headline'];
        q("UPDATE av_checks SET status = 'approved', decided_auto = 1, decided_by = NULL, decided_at = NOW(), decision_note = ? WHERE id = ?", [mb_substr($note, 0, 255), $checkId]);
        av_audit('auto_approved', $check, 'Approved automatically (score ' . $v['score'] . '/100). ' . $v['headline'], $sys);
        notify($type, (int)$check['subject_id'], 'Verification complete', 'Your account has been verified.', 'my-verification.php');
        if ($type === 'technician' && setting('av_auto_activate_tech', '0') === '1') {
            av_auto_activate_technician((int)$check['subject_id'], $check);
        }
        return;
    }
    if ($mode === 'both' && $v['decision'] === 'reject' && $v['confidence'] === 'high') {
        $note = 'Automatic: ' . $v['headline'];
        q("UPDATE av_checks SET status = 'rejected', decided_auto = 1, decided_by = NULL, decided_at = NOW(), decision_note = ? WHERE id = ?", [mb_substr($note, 0, 255), $checkId]);
        av_audit('auto_rejected', $check, 'Rejected automatically (score ' . $v['score'] . '/100). ' . implode(' ', $v['why']), $sys);
        fr_notify_city_admins($check['city_id'] ? (int)$check['city_id'] : null, 'Verification: rejected automatically', ucfirst($type) . ' #' . (int)$check['subject_id'] . ': ' . $v['headline'], 'admin/ai-verification.php?id=' . $checkId);
        notify($type, (int)$check['subject_id'], 'Verification not accepted', 'Some of your details are already used by another account. If this is a mistake, you can appeal in "My verification".', 'my-verification.php');
    }
}

/** Optional: the technician account itself is approved too (same as the Approve button on the technician page). */
function av_auto_activate_technician(int $techId, array $check): void
{
    $t = q_one('SELECT * FROM technicians WHERE id = ?', [$techId]);
    if (!$t || $t['status'] !== 'pending') {
        return;
    }
    if (tv_on() || (feature_on('training') && !training_passed($techId))) {
        av_audit('auto_activate_skipped', $check, 'Technician account not activated automatically: ' . (tv_on() ? '3-step verification is on (office visit needed).' : 'training test not passed yet.'), ['type' => 'system', 'name' => 'Auto decision']);
        return;
    }
    q("UPDATE technicians SET status = 'approved', verify_stage = NULL, verified_at = NOW(), admin_note = NULL WHERE id = ? AND status = 'pending'", [$techId]);
    q("UPDATE technician_documents SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$techId]);
    notify('technician', $techId, 'Congratulations! Account verified', 'Now go online and start working.', 'technician/index.php', 'account');
    av_audit('auto_activated', $check, 'Technician account approved automatically after all checks passed.', ['type' => 'system', 'name' => 'Auto decision']);
}

/** Small coloured pill for lists: "Approve 96", "Review 40" ... */
function av_verdict_pill(?string $decision, $score): string
{
    if (!$decision) {
        return '<span class="text-xs text-slate-400">—</span>';
    }
    [$label, $cls, $icon] = [
        'approve' => ['Approve', 'bg-emerald-100 text-emerald-800', 'fa-circle-check'],
        'reject' => ['Reject', 'bg-rose-100 text-rose-700', 'fa-circle-xmark'],
        'review' => ['Check', 'bg-amber-100 text-amber-800', 'fa-eye'],
    ][$decision] ?? ['—', 'bg-slate-100 text-slate-600', 'fa-minus'];
    return '<span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ' . $cls . '"><i class="fa-solid ' . $icon . '"></i> ' . $label . ($score !== null ? ' · ' . (int)$score : '') . '</span>';
}

/** Status badge that says "automatically" when the system made the decision. */
function av_check_badge(array $check): string
{
    if ((int)($check['decided_auto'] ?? 0) === 1 && in_array($check['status'], ['approved', 'rejected'], true)) {
        $cls = $check['status'] === 'approved' ? 'bg-emerald-600 text-white' : 'bg-slate-800 text-white';
        return '<span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ' . $cls . '"><i class="fa-solid fa-robot"></i> ' . ($check['status'] === 'approved' ? 'Approved automatically' : 'Rejected automatically') . '</span>';
    }
    return av_badge($check['status']);
}
