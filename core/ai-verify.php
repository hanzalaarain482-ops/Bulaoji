<?php
/**
 * AI Smart Verification & Fraud Detection (App Features key: ai_verify).
 *
 * What it does, for every customer and technician account:
 *  - duplicate checks against the real database: phone, email, CNIC, name + father's name + date of birth together,
 *    values an account used before, and blocked / suspended / rejected accounts (all cities)
 *  - file checks for every uploaded document: SHA-256 (exact same file) and a 64-bit difference hash (dHash) for
 *    visually similar images, image size and sharpness, and editing-software metadata
 *  - OCR (Google Cloud Vision or OCR.space, only when a key is set AND the person agreed) to compare the CNIC number,
 *    name and date of birth on the documents with the form, and to find expired documents
 *  - an optional explanation from the Base44 agent "bulao-ji-smart-ai". Base44 only gets a de-identified summary of the
 *    flags (no CNIC number, phone, email, name, photo or document)
 *
 * Rules that are never broken:
 *  - a matching name or address alone is never a flag
 *  - image similarity is "needs a human look", never proof of identity
 *  - nothing here marks a CNIC or police document as officially verified; only a reviewer can record an official check
 *  - only an authorized reviewer can set Approved or Rejected; the system never rejects an account by itself
 *
 * Keys live in core/config.local.php (or environment variables), never in the database or the code:
 *   'base44_api_key' (BULAOJI_BASE44_KEY), 'base44_endpoint', 'ocr_provider' (google|ocrspace),
 *   'google_vision_key' (BULAOJI_GOOGLE_VISION_KEY), 'ocrspace_key' (BULAOJI_OCRSPACE_KEY), 'av_secret' (BULAOJI_AV_SECRET)
 * Tables are created on first use (setting av_schema).
 */

const AV_SCHEMA = 2;
require_once __DIR__ . '/ai-verdict.php';

const AV_BASE44_DEFAULT = 'https://nexus-burrowing-core-ai.base44.app/api/v1/chat';
const AV_AGENT = 'bulao-ji-smart-ai';

/** status key => [label, tailwind badge classes, short meaning] */
const AV_STATUSES = [
    'pending' => ['Pending Verification', 'bg-slate-100 text-slate-700', 'Waiting for the automatic checks.'],
    'basic_passed' => ['Basic Checks Passed', 'bg-emerald-100 text-emerald-800', 'No duplicate or document problem was found by the automatic checks.'],
    'duplicate' => ['Duplicate Information Detected', 'bg-rose-100 text-rose-700', 'Some details or files are already used by another account.'],
    'suspicious' => ['Suspicious Activity', 'bg-rose-600 text-white', 'Matches a blocked or suspended account, or other strong warning signs.'],
    'docs_incomplete' => ['Documents Incomplete', 'bg-amber-100 text-amber-800', 'Required documents are missing or were rejected.'],
    'manual_review' => ['Manual Review Required', 'bg-orange-100 text-orange-800', 'Something does not match and a person must look at it.'],
    'official_pending' => ['Official Verification Pending', 'bg-sky-100 text-sky-800', 'Automatic checks passed. CNIC / police documents still need an official check by a reviewer.'],
    'approved' => ['Approved', 'bg-emerald-600 text-white', 'Approved by a reviewer, or automatically when every check passed.'],
    'rejected' => ['Rejected by Authorized Reviewer', 'bg-slate-800 text-white', 'Rejected by an authorized reviewer.'],
];

/** flag code => [title, class: duplicate|suspicious|document|review|info, user can fix it] */
const AV_FLAGS = [
    'phone_reused' => ['Phone number used by another account', 'duplicate', false],
    'email_reused' => ['Email used by another account', 'duplicate', false],
    'cnic_reused' => ['CNIC used by another account', 'duplicate', false],
    'identity_match' => ['Same name, father\'s name and date of birth as another account', 'review', false],
    'blocked_match' => ['Details match a blocked / suspended account', 'suspicious', false],
    'rejected_match' => ['Details match an application rejected before', 'review', false],
    'file_reused' => ['Exactly the same file is on another account', 'duplicate', false],
    'image_similar' => ['Very similar image on another account', 'review', false],
    'signup_burst' => ['Many sign-ups from the same network in 24 hours', 'info', false],
    'doc_missing' => ['Required document missing', 'document', true],
    'doc_rejected' => ['Document rejected by admin', 'document', true],
    'low_resolution' => ['Image resolution is low', 'document', true],
    'blurry' => ['Image may be blurry', 'document', true],
    'edited_metadata' => ['File metadata names an editing app', 'review', false],
    'doc_expired' => ['Document seems expired', 'document', true],
    'doc_old' => ['Police certificate may be too old', 'document', true],
    'cnic_mismatch' => ['CNIC number on the document differs from the form', 'review', true],
    'name_mismatch' => ['Name on the document does not match the form', 'review', true],
    'dob_mismatch' => ['Date of birth on the document differs from the form', 'review', true],
    'ocr_unreadable' => ['Document text could not be read', 'document', true],
    'father_mismatch' => ['Father\'s name on the CNIC does not match the form', 'review', true],
    'card_dates' => ['Dates on the CNIC card do not make sense', 'review', true],
    'card_cnic_reused' => ['The CNIC card belongs to another account', 'duplicate', false],
];

const AV_SEVERITY_ORDER = ['high' => 3, 'medium' => 2, 'low' => 1];

// ====================================================================== setup
function av_migrate(): void
{
    static $done = false;
    if ($done || (int)setting('av_schema', '0') >= AV_SCHEMA) {
        $done = true;
        return;
    }
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS av_checks (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        subject_type VARCHAR(20) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        city_id INT UNSIGNED NULL,
        source VARCHAR(20) NOT NULL DEFAULT 'website',
        status VARCHAR(30) NOT NULL DEFAULT 'pending',
        auto_status VARCHAR(30) NOT NULL DEFAULT 'pending',
        risk VARCHAR(10) NOT NULL DEFAULT 'none',
        open_flags SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        next_action VARCHAR(255) NULL,
        ai_status VARCHAR(20) NOT NULL DEFAULT 'off',
        ai_report TEXT NULL,
        ocr_status VARCHAR(20) NOT NULL DEFAULT 'off',
        official_status VARCHAR(20) NOT NULL DEFAULT 'not_needed',
        official_ref VARCHAR(255) NULL,
        official_by INT UNSIGNED NULL,
        official_at DATETIME NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        decision_note VARCHAR(255) NULL,
        signup_ip_hash CHAR(64) NULL,
        consent_at DATETIME NULL,
        needs_run TINYINT(1) NOT NULL DEFAULT 1,
        needs_network TINYINT(1) NOT NULL DEFAULT 1,
        run_count INT UNSIGNED NOT NULL DEFAULT 0,
        last_run_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_av_subject (subject_type, subject_id),
        KEY idx_av_status (status, city_id),
        KEY idx_av_run (needs_run, needs_network),
        KEY idx_av_ip (signup_ip_hash, created_at)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS av_flags (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        check_id INT UNSIGNED NOT NULL,
        code VARCHAR(40) NOT NULL,
        severity VARCHAR(10) NOT NULL,
        reason VARCHAR(500) NOT NULL,
        related_type VARCHAR(20) NULL,
        related_id INT UNSIGNED NULL,
        file_id INT UNSIGNED NULL,
        fingerprint CHAR(40) NOT NULL,
        state VARCHAR(20) NOT NULL DEFAULT 'open',
        state_by INT UNSIGNED NULL,
        state_note VARCHAR(255) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_av_flag (check_id, fingerprint),
        KEY idx_av_flag_code (code, state)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS av_files (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        subject_type VARCHAR(20) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        source_table VARCHAR(40) NOT NULL,
        source_id INT UNSIGNED NOT NULL,
        doc_type VARCHAR(40) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        sha256 CHAR(64) NOT NULL,
        dhash BIGINT UNSIGNED NULL,
        width INT UNSIGNED NULL,
        height INT UNSIGNED NULL,
        sharpness DECIMAL(10,2) NULL,
        editor VARCHAR(80) NULL,
        ocr_status VARCHAR(20) NOT NULL DEFAULT 'off',
        ocr_enc MEDIUMTEXT NULL,
        ocr_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_av_file_src (source_table, source_id, file_path),
        KEY idx_av_file_sha (sha256),
        KEY idx_av_file_dhash (dhash),
        KEY idx_av_file_subject (subject_type, subject_id)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS av_identity (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        subject_type VARCHAR(20) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        kind VARCHAR(20) NOT NULL,
        value_hash CHAR(64) NOT NULL,
        last_seen_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_av_identity (subject_type, subject_id, kind, value_hash),
        KEY idx_av_identity_hash (kind, value_hash)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS av_audit (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        actor_type VARCHAR(20) NOT NULL,
        actor_id INT UNSIGNED NULL,
        actor_name VARCHAR(150) NULL,
        action VARCHAR(40) NOT NULL,
        check_id INT UNSIGNED NULL,
        subject_type VARCHAR(20) NULL,
        subject_id INT UNSIGNED NULL,
        city_id INT UNSIGNED NULL,
        details VARCHAR(500) NULL,
        ip_hash CHAR(64) NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_av_audit_check (check_id, id),
        KEY idx_av_audit_created (created_at)
    ) $engine");
    db()->exec("CREATE TABLE IF NOT EXISTS av_requests (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        check_id INT UNSIGNED NOT NULL,
        subject_type VARCHAR(20) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        kind VARCHAR(20) NOT NULL,
        message TEXT NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'open',
        reply VARCHAR(500) NULL,
        replied_by INT UNSIGNED NULL,
        replied_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_av_req_check (check_id),
        KEY idx_av_req_status (status)
    ) $engine");
    foreach (['av_ai_on' => '1', 'av_notify_users' => '1', 'av_require_official' => '1', 'av_dhash_distance' => '6', 'av_min_px' => '480', 'av_blur_min' => '60', 'av_ip_limit' => '4', 'av_police_months' => '12', 'av_retention_days' => '365', 'av_audit_days' => '1095'] as $k => $v) {
        if (setting($k, '__none__') === '__none__') {
            set_setting($k, $v);
        }
    }
    av_verdict_migrate();
    set_setting('av_schema', (string)AV_SCHEMA);
    $done = true;
}

function av_on(): bool
{
    return feature_on('ai_verify');
}

/** Config value, environment variable first. */
function av_cfg(string $key, string $env = ''): string
{
    if ($env !== '') {
        $v = getenv($env);
        if (is_string($v) && $v !== '') {
            return $v;
        }
    }
    return trim((string)config($key, ''));
}

/**
 * Secret for hashing identifiers and encrypting OCR text. From config / environment, otherwise generated once and kept
 * in storage/ (blocked from the web, never in git).
 */
function av_secret(): string
{
    static $s = null;
    if ($s !== null) {
        return $s;
    }
    $s = av_cfg('av_secret', 'BULAOJI_AV_SECRET');
    if ($s === '') {
        $file = BJ_ROOT . '/storage/av-secret.php';
        if (is_file($file)) {
            $s = (string)(require $file);
        }
        if (strlen($s) < 32) {
            $s = bin2hex(random_bytes(32));
            @mkdir(dirname($file), 0755, true);
            file_put_contents($file, "<?php return '" . $s . "';\n", LOCK_EX);
            @chmod($file, 0600);
        }
    }
    // a new secret makes the old hashes useless: rebuild the index from the live tables
    $fp = substr(hash('sha256', 'fp|' . $s), 0, 16);
    if (setting('av_secret_fp', '') !== $fp) {
        if (setting('av_secret_fp', '') !== '') {
            q('DELETE FROM av_identity');
            q('UPDATE av_checks SET needs_run = 1');
        }
        set_setting('av_secret_fp', $fp);
    }
    return $s;
}

function av_hash(string $kind, string $value): string
{
    return hash_hmac('sha256', $kind . '|' . $value, av_secret());
}

function av_encrypt(string $plain): string
{
    $key = hash('sha256', 'enc|' . av_secret(), true);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
}

function av_decrypt(?string $enc): ?string
{
    if (!$enc || strpos($enc, 'v1:') !== 0) {
        return null;
    }
    $raw = base64_decode(substr($enc, 3), true);
    if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
        return null;
    }
    $key = hash('sha256', 'enc|' . av_secret(), true);
    $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
    return $plain === false ? null : $plain;
}

function av_norm_name(?string $s): string
{
    $s = mb_strtolower(trim((string)$s));
    $s = preg_replace('/[^\p{L}\s]/u', ' ', $s);
    return trim(preg_replace('/\s+/u', ' ', $s));
}

function av_label(string $status): string
{
    return AV_STATUSES[$status][0] ?? $status;
}

function av_badge(string $status): string
{
    $s = AV_STATUSES[$status] ?? [$status, 'bg-slate-100 text-slate-700'];
    return '<span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ' . $s[1] . '">' . e($s[0]) . '</span>';
}

function av_ocr_provider(): string
{
    $p = av_cfg('ocr_provider', 'BULAOJI_OCR_PROVIDER');
    if ($p === 'google' && av_cfg('google_vision_key', 'BULAOJI_GOOGLE_VISION_KEY') !== '') {
        return 'google';
    }
    if ($p === 'ocrspace' && av_cfg('ocrspace_key', 'BULAOJI_OCRSPACE_KEY') !== '') {
        return 'ocrspace';
    }
    if ($p === '' && av_cfg('google_vision_key', 'BULAOJI_GOOGLE_VISION_KEY') !== '') {
        return 'google';
    }
    return '';
}

function av_ai_ready(): bool
{
    return setting('av_ai_on', '1') === '1' && av_cfg('base44_api_key', 'BULAOJI_BASE44_KEY') !== '';
}

// ====================================================================== audit
function av_audit(string $action, ?array $check, string $details = '', ?array $actor = null): void
{
    try {
        $me = $actor ?? auth();
        q('INSERT INTO av_audit (actor_type, actor_id, actor_name, action, check_id, subject_type, subject_id, city_id, details, ip_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $me['type'] ?? 'system', isset($me['id']) ? (int)$me['id'] : null, $me['name'] ?? 'System', $action,
            $check['id'] ?? null, $check['subject_type'] ?? null, $check['subject_id'] ?? null, $check['city_id'] ?? null,
            mb_substr($details, 0, 500), PHP_SAPI === 'cli' ? null : av_hash('ip', client_ip()),
        ]);
    } catch (Throwable $e) {
        error_log('BulaoJi av audit failed: ' . $e->getMessage());
    }
}

// ====================================================================== entry points
/**
 * Call after an account is created or changed (signup, document upload, profile change).
 * Runs the fast local checks right away; OCR and Base44 run in the background tick.
 * Never throws: a verification problem must never break a sign-up.
 */
function av_on_account(string $type, int $id, string $source, bool $consent = false): void
{
    if (!av_on() || !in_array($type, ['customer', 'technician'], true) || $id <= 0) {
        return;
    }
    try {
        av_migrate();
        $check = av_ensure_check($type, $id, $source);
        $set = ['needs_run = 1', 'needs_network = 1'];
        $p = [];
        if ($consent && !$check['consent_at']) {
            $set[] = 'consent_at = NOW()';
        }
        if (in_array($source, ['website', 'app'], true) && !$check['signup_ip_hash'] && PHP_SAPI !== 'cli') {
            $set[] = 'signup_ip_hash = ?';
            $p[] = av_hash('ip', client_ip());
        }
        $p[] = $check['id'];
        q('UPDATE av_checks SET ' . implode(', ', $set) . ' WHERE id = ?', $p);
        av_run((int)$check['id'], false);
    } catch (Throwable $e) {
        error_log('BulaoJi av_on_account failed: ' . $e->getMessage());
    }
}

function av_ensure_check(string $type, int $id, string $source): array
{
    $row = q_one('SELECT * FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
    if ($row) {
        return $row;
    }
    $subject = av_subject($type, $id);
    q('INSERT IGNORE INTO av_checks (subject_type, subject_id, city_id, source, official_status) VALUES (?, ?, ?, ?, ?)', [
        $type, $id, $subject['city_id'] ?? null, $source, $type === 'technician' ? 'pending' : 'not_needed',
    ]);
    $row = q_one('SELECT * FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
    av_audit('created', $row, 'Verification started (' . $source . ').', ['type' => 'system', 'name' => 'System']);
    return $row;
}

function av_subject(string $type, int $id): ?array
{
    if ($type === 'customer') {
        return q_one("SELECT id, name, phone, email, status, city_id, avatar, created_at FROM users WHERE id = ? AND role = 'customer'", [$id]);
    }
    return q_one('SELECT * FROM technicians WHERE id = ?', [$id]);
}

/** Housekeeping tick: from finance_run() every 10 minutes and from cron/ai-verify.php. */
function av_tick(int $limit = 5): array
{
    if (!av_on()) {
        return ['skipped' => 'off'];
    }
    av_migrate();
    $done = 0;
    // accounts that never had a check (made before this feature, or by another path such as the app or admin)
    $new = 0;
    foreach (q("SELECT u.id FROM users u LEFT JOIN av_checks c ON c.subject_type = 'customer' AND c.subject_id = u.id WHERE u.role = 'customer' AND u.status <> 'deleted' AND c.id IS NULL ORDER BY u.id DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        av_ensure_check('customer', (int)$id, 'backfill');
        $new++;
    }
    foreach (q("SELECT t.id FROM technicians t LEFT JOIN av_checks c ON c.subject_type = 'technician' AND c.subject_id = t.id WHERE t.status <> 'deleted' AND c.id IS NULL ORDER BY t.id DESC LIMIT 20")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        av_ensure_check('technician', (int)$id, 'backfill');
        $new++;
    }
    foreach (q('SELECT id FROM av_checks WHERE needs_run = 1 OR needs_network = 1 ORDER BY needs_run DESC, id DESC LIMIT ' . max(1, $limit))->fetchAll(PDO::FETCH_COLUMN) as $cid) {
        try {
            av_run((int)$cid, true);
            $done++;
        } catch (Throwable $e) {
            error_log('BulaoJi av_run ' . $cid . ' failed: ' . $e->getMessage());
            q('UPDATE av_checks SET needs_run = 0, needs_network = 0 WHERE id = ?', [$cid]);
        }
    }
    $purged = av_retention();
    return ['new_checks' => $new, 'checked' => $done, 'purged' => $purged];
}

// ====================================================================== the check
/**
 * Runs every check for one account and stores the report. $network = also OCR + Base44.
 */
function av_run(int $checkId, bool $network): ?array
{
    $check = q_one('SELECT * FROM av_checks WHERE id = ?', [$checkId]);
    if (!$check) {
        return null;
    }
    $type = $check['subject_type'];
    $s = av_subject($type, (int)$check['subject_id']);
    if (!$s || $s['status'] === 'deleted') {
        q('UPDATE av_checks SET needs_run = 0, needs_network = 0 WHERE id = ?', [$checkId]);
        return $check;
    }
    $flags = [];
    $add = static function (string $code, string $sev, string $reason, ?string $rt = null, ?int $rid = null, ?int $fileId = null, string $key = '') use (&$flags): void {
        $fp = sha1($code . '|' . $rt . '|' . $rid . '|' . $fileId . '|' . $key);
        $flags[$fp] = compact('code', 'sev', 'reason', 'rt', 'rid', 'fileId', 'fp');
    };

    av_index_identity($type, $s);
    av_check_identity($type, $s, $check, $add);
    $files = av_scan_files($type, $s);
    av_check_files($type, $s, $files, $add);
    if ($type === 'technician') {
        av_check_required_docs($s, $add);
    }
    $ocr = 'off';
    if ($type === 'technician' && $files) {
        $ocr = av_check_ocr($s, $check, $files, $network, $add);
    }

    // store flags: new ones are added, ones that no longer apply are closed, cleared ones stay cleared
    $existing = [];
    foreach (q('SELECT * FROM av_flags WHERE check_id = ?', [$checkId])->fetchAll() as $f) {
        $existing[$f['fingerprint']] = $f;
    }
    foreach ($flags as $fp => $f) {
        if (isset($existing[$fp])) {
            if ($existing[$fp]['state'] === 'resolved') {
                q("UPDATE av_flags SET state = 'open', reason = ?, severity = ? WHERE id = ?", [mb_substr($f['reason'], 0, 500), $f['sev'], $existing[$fp]['id']]);
            } else {
                q('UPDATE av_flags SET reason = ?, severity = ? WHERE id = ?', [mb_substr($f['reason'], 0, 500), $f['sev'], $existing[$fp]['id']]);
            }
        } else {
            q('INSERT INTO av_flags (check_id, code, severity, reason, related_type, related_id, file_id, fingerprint) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
                $checkId, $f['code'], $f['sev'], mb_substr($f['reason'], 0, 500), $f['rt'], $f['rid'], $f['fileId'], $fp,
            ]);
            // a CNIC already registered on another account: tell the admins right away, not only when the status changes
            if (in_array($f['code'], ['cnic_reused', 'card_cnic_reused'], true) && $f['sev'] === 'high') {
                fr_notify_city_admins($s['city_id'] ? (int)$s['city_id'] : null, 'Same CNIC already registered', ucfirst($type) . ' #' . (int)$s['id'] . ': ' . mb_substr($f['reason'], 0, 180), 'admin/ai-verification.php?id=' . $checkId);
            }
            // the other account was checked before this one existed: check it again so it sees the link too
            if ($f['rt'] && $f['rid']) {
                q('UPDATE av_checks SET needs_run = 1 WHERE subject_type = ? AND subject_id = ? AND needs_run = 0', [$f['rt'], $f['rid']]);
            }
        }
    }
    foreach ($existing as $fp => $f) {
        if (!isset($flags[$fp]) && $f['state'] === 'open') {
            q("UPDATE av_flags SET state = 'resolved', state_note = 'No longer found on re-check' WHERE id = ?", [$f['id']]);
        }
    }
    $open = q("SELECT * FROM av_flags WHERE check_id = ? AND state = 'open'", [$checkId])->fetchAll();
    [$auto, $risk, $next] = av_decide($type, $open, $check);
    $status = in_array($check['status'], ['approved', 'rejected'], true) ? $check['status'] : $auto;

    $ai = $check['ai_status'];
    $report = $check['ai_report'];
    $flagSig = sha1(json_encode(array_map(static fn($f) => [$f['code'], $f['severity'], $f['state']], $open)) . $auto);
    if ($network) {
        if (!av_ai_ready()) {
            $ai = av_cfg('base44_api_key', 'BULAOJI_BASE44_KEY') === '' ? 'no_key' : 'off';
        } elseif ($ai !== 'ok' || setting('av_ai_sig_' . $checkId, '') !== $flagSig) {
            [$ok, $text] = av_base44_report($type, $check, $open, $auto, $s);
            $ai = $ok ? 'ok' : 'error';
            $report = $ok ? $text : $report;
            if ($ok) {
                set_setting('av_ai_sig_' . $checkId, $flagSig);
            } else {
                error_log('BulaoJi Base44: ' . $text);
            }
        }
    }
    q('UPDATE av_checks SET city_id = ?, status = ?, auto_status = ?, risk = ?, open_flags = ?, next_action = ?, ai_status = ?, ai_report = ?, ocr_status = ?, needs_run = 0, needs_network = ?, run_count = run_count + 1, last_run_at = NOW() WHERE id = ?', [
        $s['city_id'] ?? null, $status, $auto, $risk, count($open), mb_substr($next, 0, 255), $ai, $report, $ocr, $network ? 0 : 1, $checkId,
    ]);
    av_audit('auto_check', $check, 'Automatic check: ' . av_label($auto) . ', ' . count($open) . ' open flag(s)' . ($network ? ', OCR ' . $ocr . ', AI ' . $ai : '') . '.', ['type' => 'system', 'name' => 'System']);
    av_after_status($check, $s, $auto, $open);
    av_auto_decide($checkId, $open);
    return q_one('SELECT * FROM av_checks WHERE id = ?', [$checkId]);
}

/** [automatic status, risk level, recommended next action] from the open flags. Only rules, never a guess. */
function av_decide(string $type, array $open, array $check): array
{
    $byClass = ['duplicate' => 0, 'suspicious' => 0, 'document' => 0, 'review' => 0, 'info' => 0];
    $max = 0;
    foreach ($open as $f) {
        $cls = AV_FLAGS[$f['code']][1] ?? 'review';
        // low flags are notes; they only change the status when they are about the person's own documents
        if ($f['severity'] !== 'low' || $cls === 'document') {
            $byClass[$cls]++;
        }
        $max = max($max, AV_SEVERITY_ORDER[$f['severity']] ?? 1);
    }
    $risk = [0 => 'none', 1 => 'low', 2 => 'medium', 3 => 'high'][$max];
    if ($byClass['suspicious']) {
        return ['suspicious', $risk, 'A senior reviewer should compare this account with the matching blocked account before any approval.'];
    }
    if ($byClass['duplicate']) {
        return ['duplicate', $risk, 'Open both accounts, check whether it is the same person (e.g. a second account) and decide. Do not reject on the match alone.'];
    }
    if ($byClass['document']) {
        return ['docs_incomplete', $risk, 'Ask the person to upload the missing or clearer documents (use "Ask for documents").'];
    }
    if ($byClass['review']) {
        return ['manual_review', $risk, 'Look at the flagged documents and the form side by side, then approve or ask for a correction.'];
    }
    if ($type === 'technician' && $check['official_status'] !== 'confirmed') {
        return ['official_pending', $risk, 'Check the CNIC (e.g. NADRA Verisys) and the police certificate with the official source, then record the reference.'];
    }
    return ['basic_passed', $risk, $type === 'technician' ? 'A reviewer can now give the final approval.' : 'Nothing to do.'];
}

/** Notifications when the automatic status changes. */
function av_after_status(array $before, array $s, string $auto, array $open): void
{
    if ($before['auto_status'] === $auto) {
        return;
    }
    $type = $before['subject_type'];
    $link = 'admin/ai-verification.php?id=' . (int)$before['id'];
    $who = ($type === 'technician' ? 'Technician' : 'Customer') . ' #' . (int)$s['id'];
    if (in_array($auto, ['duplicate', 'suspicious', 'manual_review'], true)) {
        $codes = array_unique(array_map(static fn($f) => AV_FLAGS[$f['code']][0] ?? $f['code'], $open));
        fr_notify_city_admins($s['city_id'] ? (int)$s['city_id'] : null, 'Verification: ' . av_label($auto), $who . ': ' . implode(', ', array_slice($codes, 0, 3)) . '.', $link);
    }
    if ($auto === 'docs_incomplete' && setting('av_notify_users', '1') === '1') {
        notify($type, (int)$s['id'], 'Documents needed', 'Some documents are missing or unclear. Please open "My verification" to see what to upload.', 'my-verification.php', 'general');
    }
}

// ---------------------------------------------------------------------- identity
/** Remembers hashed identifiers so a later account can be matched even after this one changes its details. */
function av_index_identity(string $type, array $s): void
{
    $vals = ['phone' => normalize_phone((string)$s['phone'])];
    if (!empty($s['email'])) {
        $vals['email'] = strtolower(trim((string)$s['email']));
    }
    if ($type === 'technician' && !empty($s['cnic'])) {
        $vals['cnic'] = preg_replace('/\D/', '', (string)$s['cnic']);
    }
    foreach ($vals as $kind => $v) {
        if ($v === '') {
            continue;
        }
        q('INSERT INTO av_identity (subject_type, subject_id, kind, value_hash) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE last_seen_at = NOW()', [$type, $s['id'], $kind, av_hash($kind, $v)]);
    }
}

/** "blocked" | "rejected" | "active" for another account. */
function av_account_state(string $type, int $id): array
{
    if ($type === 'customer') {
        $r = q_one("SELECT id, status, city_id FROM users WHERE id = ? AND role = 'customer'", [$id]);
        $st = $r['status'] ?? 'missing';
        return [in_array($st, ['blocked'], true) ? 'blocked' : ($st === 'deleted' ? 'deleted' : 'active'), $r];
    }
    $r = q_one('SELECT id, status, city_id FROM technicians WHERE id = ?', [$id]);
    $st = $r['status'] ?? 'missing';
    $state = $st === 'suspended' ? 'blocked' : ($st === 'rejected' ? 'rejected' : ($st === 'deleted' ? 'deleted' : 'active'));
    // a reviewer rejection in this module counts too
    if (q_val("SELECT id FROM av_checks WHERE subject_type = 'technician' AND subject_id = ? AND status = 'rejected'", [$id])) {
        $state = 'rejected';
    }
    return [$state, $r];
}

function av_check_identity(string $type, array $s, array $check, callable $add): void
{
    $me = $type . ':' . $s['id'];
    $kinds = ['phone' => normalize_phone((string)$s['phone']), 'email' => strtolower(trim((string)($s['email'] ?? '')))];
    if ($type === 'technician') {
        $kinds['cnic'] = preg_replace('/\D/', '', (string)($s['cnic'] ?? ''));
    }
    $titles = ['phone' => 'phone number', 'email' => 'email', 'cnic' => 'CNIC number'];
    foreach ($kinds as $kind => $v) {
        if ($v === '') {
            continue;
        }
        $others = [];
        foreach (q('SELECT subject_type, subject_id FROM av_identity WHERE kind = ? AND value_hash = ?', [$kind, av_hash($kind, $v)])->fetchAll() as $r) {
            $others[$r['subject_type'] . ':' . $r['subject_id']] = [$r['subject_type'], (int)$r['subject_id'], true];
        }
        // live tables too (covers accounts the background job has not indexed yet)
        if ($kind === 'cnic') {
            foreach (q('SELECT id FROM technicians WHERE cnic = ? AND id <> ?', [$v, $s['id']])->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $others['technician:' . $oid] = ['technician', (int)$oid, false];
            }
        } else {
            foreach (q("SELECT id FROM users WHERE role = 'customer' AND $kind = ?", [$v])->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $others['customer:' . $oid] = ['customer', (int)$oid, false];
            }
            foreach (q("SELECT id FROM technicians WHERE $kind = ?", [$v])->fetchAll(PDO::FETCH_COLUMN) as $oid) {
                $others['technician:' . $oid] = ['technician', (int)$oid, false];
            }
        }
        unset($others[$me]);
        foreach ($others as [$ot, $oid, $historic]) {
            [$state] = av_account_state($ot, $oid);
            $label = ($ot === 'technician' ? 'technician' : 'customer') . ' account #' . $oid;
            $when = $historic ? ' (a value that account used)' : '';
            if ($state === 'blocked') {
                $add('blocked_match', 'high', 'The ' . $titles[$kind] . ' matches ' . $label . $when . ', which is blocked / suspended.', $ot, $oid);
            } elseif ($state === 'rejected') {
                $add('rejected_match', 'medium', 'The ' . $titles[$kind] . ' matches ' . $label . $when . ', which was rejected before.', $ot, $oid);
            } elseif ($ot !== $type && $kind !== 'cnic') {
                // the same person being both a customer and a technician is normal: note only
                $add($kind . '_reused', 'low', 'The ' . $titles[$kind] . ' is also on ' . $label . '. One person can have a customer and a technician account, so this is only a note.', $ot, $oid);
            } elseif ($state !== 'deleted') {
                $add($kind . '_reused', 'high', 'The ' . $titles[$kind] . ' is already used by ' . $label . $when . '.', $ot, $oid);
            }
        }
    }
    // name + father's name + date of birth together (never the name alone)
    if ($type === 'technician' && !empty($s['father_name']) && !empty($s['dob'])) {
        $n = av_norm_name($s['name']);
        $f = av_norm_name($s['father_name']);
        foreach (q('SELECT id, name, father_name, cnic FROM technicians WHERE dob = ? AND id <> ? AND status <> ?', [$s['dob'], $s['id'], 'deleted'])->fetchAll() as $o) {
            if (av_norm_name($o['name']) === $n && av_norm_name($o['father_name']) === $f) {
                $diff = preg_replace('/\D/', '', (string)$o['cnic']) !== preg_replace('/\D/', '', (string)$s['cnic']);
                $add('identity_match', 'medium', 'Technician account #' . $o['id'] . ' has the same name, father\'s name and date of birth' . ($diff ? ' but a different CNIC number' : '') . '. Different people can share these details, so a reviewer must check.', 'technician', (int)$o['id']);
            }
        }
    }
    // many sign-ups from one network (shared Wi-Fi and mobile data are common, so only a low note)
    if ($check['signup_ip_hash']) {
        $limit = max(2, (int)setting('av_ip_limit', 4));
        $n = (int)q_val('SELECT COUNT(*) FROM av_checks WHERE signup_ip_hash = ? AND created_at > NOW() - INTERVAL 1 DAY', [$check['signup_ip_hash']]);
        if ($n >= $limit) {
            $add('signup_burst', 'low', $n . ' accounts were created from the same network in 24 hours (limit ' . $limit . '). Shared Wi-Fi or mobile data can cause this.');
        }
    }
}

// ---------------------------------------------------------------------- files
/** All files of an account, hashed and measured once. Returns av_files rows. */
function av_scan_files(string $type, array $s): array
{
    $list = [];
    if ($type === 'technician') {
        foreach (q('SELECT id, doc_type, file_path, status FROM technician_documents WHERE technician_id = ?', [$s['id']])->fetchAll() as $d) {
            $list[] = ['technician_documents', (int)$d['id'], $d['doc_type'], $d['file_path']];
        }
        if (!empty($s['avatar'])) {
            $list[] = ['technicians', (int)$s['id'], 'profile_photo', $s['avatar']];
        }
    } elseif (!empty($s['avatar'])) {
        $list[] = ['users', (int)$s['id'], 'profile_photo', $s['avatar']];
    }
    $rows = [];
    foreach ($list as [$table, $sid, $docType, $path]) {
        $path = (string)$path;
        if ($path === '' || strpos($path, '..') !== false || preg_match('#^https?://#', $path)) {
            continue;
        }
        $abs = BJ_ROOT . '/uploads/' . ltrim($path, '/');
        $row = q_one('SELECT * FROM av_files WHERE source_table = ? AND source_id = ? AND file_path = ?', [$table, $sid, $path]);
        if (!$row && is_file($abs)) {
            $m = av_measure($abs);
            q('INSERT IGNORE INTO av_files (subject_type, subject_id, source_table, source_id, doc_type, file_path, sha256, dhash, width, height, sharpness, editor) VALUES (?, ?, ?, ?, ?, ?, ?, ' . ($m['dhash'] !== null ? 'CAST(CONV(?, 16, 10) AS UNSIGNED)' : '?') . ', ?, ?, ?, ?)', [
                $type, $s['id'], $table, $sid, $docType, $path, $m['sha256'], $m['dhash'], $m['width'], $m['height'], $m['sharpness'], $m['editor'],
            ]);
            $row = q_one('SELECT * FROM av_files WHERE source_table = ? AND source_id = ? AND file_path = ?', [$table, $sid, $path]);
        }
        if ($row) {
            $row['doc_status'] = $table === 'technician_documents' ? (string)q_val('SELECT status FROM technician_documents WHERE id = ?', [$sid]) : 'approved';
            $rows[(int)$row['id']] = $row;
        }
    }
    // forget files the account no longer has
    $ids = array_keys($rows);
    q('DELETE FROM av_files WHERE subject_type = ? AND subject_id = ?' . ($ids ? ' AND id NOT IN (' . implode(',', array_map('intval', $ids)) . ')' : ''), [$type, $s['id']]);
    return array_values($rows);
}

/** SHA-256, dHash, size, sharpness and editing software of one file. */
function av_measure(string $abs): array
{
    $out = ['sha256' => hash_file('sha256', $abs), 'dhash' => null, 'width' => null, 'height' => null, 'sharpness' => null, 'editor' => null];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($abs);
    $head = (string)file_get_contents($abs, false, null, 0, 262144);
    if (preg_match('/(Adobe Photoshop|GIMP|Canva|PicsArt|Snapseed|Pixlr|Fotor|Photopea|Lightroom|Paint\.NET|Affinity Photo|Remini|Photo Editor)/i', $head, $m)) {
        $out['editor'] = mb_substr($m[1], 0, 80);
    }
    if (strpos((string)$mime, 'image/') !== 0 || !function_exists('imagecreatefromstring')) {
        return $out;
    }
    $img = @imagecreatefromstring((string)file_get_contents($abs));
    if (!$img) {
        return $out;
    }
    $out['width'] = imagesx($img);
    $out['height'] = imagesy($img);
    $out['dhash'] = av_dhash($img);
    $out['sharpness'] = av_sharpness($img);
    imagedestroy($img);
    return $out;
}

/**
 * Difference hash (dHash, N. Krawetz): 9x8 grayscale, one bit per neighbouring pixel pair. Two images with a Hamming
 * distance of a few bits are near copies (resized, re-compressed, slightly cropped). It says nothing about whether two
 * different photos show the same person.
 */
function av_dhash($img): string
{
    $small = imagecreatetruecolor(9, 8);
    imagecopyresampled($small, $img, 0, 0, 0, 0, 9, 8, imagesx($img), imagesy($img));
    $bits = '';
    for ($y = 0; $y < 8; $y++) {
        $prev = null;
        for ($x = 0; $x < 9; $x++) {
            $c = imagecolorat($small, $x, $y);
            $g = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
            if ($prev !== null) {
                $bits .= $g > $prev ? '1' : '0';
            }
            $prev = $g;
        }
    }
    imagedestroy($small);
    $hex = '';
    foreach (str_split($bits, 4) as $nib) {
        $hex .= dechex(bindec($nib));
    }
    return $hex;
}

/** Variance of the Laplacian on a 400 px wide grayscale copy (higher = sharper). */
function av_sharpness($img): float
{
    $w = imagesx($img);
    $h = imagesy($img);
    $nw = min(400, $w);
    $nh = max(3, (int)round($h * $nw / max(1, $w)));
    $g = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($g, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $px = [];
    for ($y = 0; $y < $nh; $y++) {
        for ($x = 0; $x < $nw; $x++) {
            $c = imagecolorat($g, $x, $y);
            $px[$y][$x] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
        }
    }
    imagedestroy($g);
    $sum = $sq = 0.0;
    $n = 0;
    for ($y = 1; $y < $nh - 1; $y++) {
        for ($x = 1; $x < $nw - 1; $x++) {
            $l = $px[$y - 1][$x] + $px[$y + 1][$x] + $px[$y][$x - 1] + $px[$y][$x + 1] - 4 * $px[$y][$x];
            $sum += $l;
            $sq += $l * $l;
            $n++;
        }
    }
    if (!$n) {
        return 0.0;
    }
    $mean = $sum / $n;
    return round($sq / $n - $mean * $mean, 2);
}

function av_doc_label(string $docType): string
{
    return tv_doc_labels()[$docType] ?? ucfirst(str_replace('_', ' ', $docType));
}

function av_check_files(string $type, array $s, array $files, callable $add): void
{
    $maxDist = max(0, min(16, (int)setting('av_dhash_distance', 6)));
    $minPx = max(100, (int)setting('av_min_px', 480));
    $blurMin = (float)setting('av_blur_min', 60);
    foreach ($files as $f) {
        $label = av_doc_label($f['doc_type']);
        foreach (q('SELECT id, subject_type, subject_id, doc_type FROM av_files WHERE sha256 = ? AND NOT (subject_type = ? AND subject_id = ?)', [$f['sha256'], $type, $s['id']])->fetchAll() as $o) {
            $cross = $o['subject_type'] !== $type;
            $add('file_reused', $cross ? 'low' : 'high', $label . ': exactly the same file (SHA-256 match) is on ' . $o['subject_type'] . ' account #' . $o['subject_id'] . ' as "' . av_doc_label($o['doc_type']) . '".' . ($cross ? ' One person can have a customer and a technician account, so this is only a note.' : ''), $o['subject_type'], (int)$o['subject_id'], (int)$f['id']);
        }
        if ($f['dhash'] !== null && $f['dhash'] !== '') {
            $similar = q('SELECT id, subject_type, subject_id, doc_type, BIT_COUNT(dhash ^ CAST(? AS UNSIGNED)) AS dist FROM av_files WHERE dhash IS NOT NULL AND sha256 <> ? AND NOT (subject_type = ? AND subject_id = ?) HAVING dist <= ? ORDER BY dist LIMIT 5', [
                (string)$f['dhash'], $f['sha256'], $type, $s['id'], $maxDist,
            ])->fetchAll();
            foreach ($similar as $o) {
                $add('image_similar', $o['subject_type'] !== $type ? 'low' : 'medium', $label . ' looks like a near copy of "' . av_doc_label($o['doc_type']) . '" on ' . $o['subject_type'] . ' account #' . $o['subject_id'] . ' (dHash distance ' . (int)$o['dist'] . ' of 64 bits, limit ' . $maxDist . '). This is not proof that it is the same person.', $o['subject_type'], (int)$o['subject_id'], (int)$f['id']);
            }
        }
        if ($f['width'] !== null && min((int)$f['width'], (int)$f['height']) < $minPx && $f['doc_type'] !== 'profile_photo') {
            $add('low_resolution', 'low', $label . ' is only ' . (int)$f['width'] . ' x ' . (int)$f['height'] . ' px (minimum ' . $minPx . ' px on the short side).', null, null, (int)$f['id']);
        }
        if ($f['sharpness'] !== null && (float)$f['sharpness'] < $blurMin) {
            $add('blurry', 'low', $label . ' may be blurry (sharpness ' . number_format((float)$f['sharpness'], 1) . ', limit ' . $blurMin . '). Please check by eye.', null, null, (int)$f['id']);
        }
        if ($f['editor']) {
            $add('edited_metadata', 'medium', $label . ': the file\'s metadata names "' . $f['editor'] . '". Editing apps are also used for normal cropping, so a person must look at it.', null, null, (int)$f['id']);
        }
        if (($f['doc_status'] ?? '') === 'rejected') {
            $add('doc_rejected', 'medium', $label . ' was rejected by an admin. A new file is needed.', null, null, (int)$f['id']);
        }
    }
}

function av_check_required_docs(array $s, callable $add): void
{
    $have = [];
    foreach (q("SELECT doc_type FROM technician_documents WHERE technician_id = ? AND status <> 'rejected'", [$s['id']])->fetchAll(PDO::FETCH_COLUMN) as $d) {
        $have[$d] = true;
    }
    if (!empty($s['avatar'])) {
        $have['profile_photo'] = true;
    }
    $rules = tv_on() ? tv_doc_rules() : ['cnic_front' => 'required', 'cnic_back' => 'required', 'selfie' => 'required'];
    foreach ($rules as $k => $r) {
        if ($r === 'required' && empty($have[$k]) && !($k === 'selfie' && !empty($have['profile_photo'])) && !($k === 'profile_photo' && !empty($have['selfie']))) {
            $add('doc_missing', 'medium', av_doc_label($k) . ' is required but not uploaded.', null, null, null, $k);
        }
    }
}

// ---------------------------------------------------------------------- OCR
/** Returns the OCR status of the account: off | no_key | no_consent | done | partial | error */
function av_check_ocr(array $s, array $check, array $files, bool $network, callable $add): string
{
    $provider = av_ocr_provider();
    if ($provider === '') {
        return 'no_key';
    }
    if (!$check['consent_at']) {
        return 'no_consent';
    }
    $status = 'done';
    $formCnic = preg_replace('/\D/', '', (string)$s['cnic']);
    foreach ($files as $f) {
        if (!in_array($f['doc_type'], ['cnic_front', 'cnic_back', 'police_certificate', 'certificate', 'employer_letter', 'other'], true)) {
            continue;
        }
        $text = av_decrypt($f['ocr_enc']);
        if ($text === null && $network && $f['ocr_status'] !== 'error') {
            [$ok, $res] = av_ocr_file(BJ_ROOT . '/uploads/' . ltrim($f['file_path'], '/'), $provider);
            if ($ok) {
                $text = $res;
                q("UPDATE av_files SET ocr_status = 'done', ocr_enc = ?, ocr_at = NOW() WHERE id = ?", [av_encrypt($text), $f['id']]);
            } else {
                q("UPDATE av_files SET ocr_status = 'error', ocr_at = NOW() WHERE id = ?", [$f['id']]);
                error_log('BulaoJi OCR failed for file ' . $f['id'] . ': ' . $res);
                $status = 'partial';
                continue;
            }
        }
        if ($text === null) {
            $status = $network ? 'partial' : $status;
            continue;
        }
        av_compare_text($s, $f, $text, $formCnic, $add);
    }
    return $status;
}

/** [ok, text or error] */
function av_ocr_file(string $abs, string $provider): array
{
    if (!is_file($abs)) {
        return [false, 'file missing'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($abs);
    $b64 = base64_encode((string)file_get_contents($abs));
    if ($provider === 'google') {
        $key = av_cfg('google_vision_key', 'BULAOJI_GOOGLE_VISION_KEY');
        if ($mime === 'application/pdf') {
            $body = ['requests' => [['inputConfig' => ['content' => $b64, 'mimeType' => 'application/pdf'], 'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']], 'pages' => [1, 2]]]];
            [$code, $res] = av_http('https://vision.googleapis.com/v1/files:annotate?key=' . rawurlencode($key), json_encode($body), ['Content-Type: application/json'], 40);
            $j = json_decode($res, true);
            if ($code !== 200 || !is_array($j)) {
                return [false, 'Google Vision HTTP ' . $code . ' ' . mb_substr($res, 0, 200)];
            }
            $t = '';
            foreach ($j['responses'][0]['responses'] ?? [] as $p) {
                $t .= ($p['fullTextAnnotation']['text'] ?? '') . "\n";
            }
            return [true, trim($t)];
        }
        $body = ['requests' => [['image' => ['content' => $b64], 'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']], 'imageContext' => ['languageHints' => ['en', 'ur']]]]];
        [$code, $res] = av_http('https://vision.googleapis.com/v1/images:annotate?key=' . rawurlencode($key), json_encode($body), ['Content-Type: application/json'], 40);
        $j = json_decode($res, true);
        if ($code !== 200 || !is_array($j) || isset($j['responses'][0]['error'])) {
            return [false, 'Google Vision HTTP ' . $code . ' ' . mb_substr($res, 0, 200)];
        }
        return [true, (string)($j['responses'][0]['fullTextAnnotation']['text'] ?? '')];
    }
    // OCR.space
    $fields = [
        'apikey' => av_cfg('ocrspace_key', 'BULAOJI_OCRSPACE_KEY'), 'OCREngine' => '2', 'scale' => 'true', 'isTable' => 'false',
        'base64Image' => 'data:' . $mime . ';base64,' . $b64, 'filetype' => $mime === 'application/pdf' ? 'PDF' : strtoupper(substr((string)strrchr($abs, '.'), 1)),
    ];
    [$code, $res] = av_http('https://api.ocr.space/parse/image', http_build_query($fields), ['Content-Type: application/x-www-form-urlencoded'], 60);
    $j = json_decode($res, true);
    if ($code !== 200 || !is_array($j) || !empty($j['IsErroredOnProcessing'])) {
        return [false, 'OCR.space HTTP ' . $code . ' ' . mb_substr(is_array($j) ? json_encode($j['ErrorMessage'] ?? '') : $res, 0, 200)];
    }
    $t = '';
    foreach ($j['ParsedResults'] ?? [] as $p) {
        $t .= ($p['ParsedText'] ?? '') . "\n";
    }
    return [true, trim($t)];
}

/** Dates found next to a label ("Date of Expiry 12.03.2031"). Returns Y-m-d or null. */
function av_date_near(string $text, string $labelRegex): ?string
{
    $lines = preg_split('/\R/u', $text);
    foreach ($lines as $i => $line) {
        if (preg_match('/' . $labelRegex . '/i', $line)) {
            foreach ([$line, $lines[$i + 1] ?? '', $lines[$i + 2] ?? ''] as $l) {
                if ($d = av_parse_date($l)) {
                    return $d;
                }
            }
        }
    }
    return null;
}

function av_parse_date(string $s): ?string
{
    if (preg_match('/\b(\d{1,2})[.\/\-](\d{1,2})[.\/\-](\d{4})\b/', $s, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }
    if (preg_match('/\b(\d{4})[.\/\-](\d{1,2})[.\/\-](\d{1,2})\b/', $s, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    }
    return null;
}

function av_all_dates(string $text): array
{
    $out = [];
    if (preg_match_all('/\b\d{1,2}[.\/\-]\d{1,2}[.\/\-]\d{4}\b|\b\d{4}[.\/\-]\d{1,2}[.\/\-]\d{1,2}\b/', $text, $m)) {
        foreach ($m[0] as $d) {
            if ($p = av_parse_date($d)) {
                $out[] = $p;
            }
        }
    }
    return $out;
}

/** Share of the form's name words (3+ letters) that appear in the OCR text. */
function av_name_found(string $name, string $text): ?float
{
    $words = array_filter(explode(' ', av_norm_name($name)), static fn($w) => mb_strlen($w) >= 3);
    if (!$words) {
        return null;
    }
    $hay = ' ' . av_norm_name($text) . ' ';
    $hit = 0;
    foreach ($words as $w) {
        $hit += mb_strpos($hay, ' ' . $w . ' ') !== false ? 1 : 0;
    }
    return $hit / count($words);
}

function av_compare_text(array $s, array $f, string $text, string $formCnic, callable $add): void
{
    $label = av_doc_label($f['doc_type']);
    $fid = (int)$f['id'];
    if (mb_strlen(trim($text)) < 15) {
        $add('ocr_unreadable', 'low', $label . ': almost no text could be read. The photo may be unclear or the wrong document.', null, null, $fid);
        return;
    }
    // CNIC number on the document
    if (preg_match_all('/\b(\d{5})\s?[-–]?\s?(\d{7})\s?[-–]?\s?(\d)\b/u', $text, $m, PREG_SET_ORDER) && $formCnic !== '') {
        $found = array_unique(array_map(static fn($x) => $x[1] . $x[2] . $x[3], $m));
        if (!in_array($formCnic, $found, true)) {
            $add('cnic_mismatch', 'medium', $label . ': the CNIC number read from the document ends in ' . substr((string)reset($found), -4) . ', the form ends in ' . substr($formCnic, -4) . '.', null, null, $fid);
        }
    }
    // name (only on documents that should carry it)
    if (in_array($f['doc_type'], ['cnic_front', 'police_certificate'], true)) {
        $share = av_name_found((string)$s['name'], $text);
        if ($share !== null && $share < 0.5) {
            $add('name_mismatch', 'medium', $label . ': only ' . (int)round($share * 100) . '% of the name on the form was found in the document text. Spelling (e.g. Muhammad / Mohammad) can cause this.', null, null, $fid);
        }
    }
    // the printed CNIC card: father's name, issue / expiry dates, and whose card it is
    if (in_array($f['doc_type'], ['cnic_front', 'cnic_back'], true)) {
        av_check_card(av_cnic_fields($text), $s, $f, $add);
    }
    // date of birth on the CNIC
    if ($f['doc_type'] === 'cnic_front' && !empty($s['dob'])) {
        $dob = av_cnic_fields($text)['dob'] ?? av_date_near($text, 'birth');
        if ($dob && $dob !== $s['dob']) {
            $add('dob_mismatch', 'medium', $label . ': date of birth on the card is ' . date('d.m.Y', strtotime($dob)) . ', the form says ' . date('d.m.Y', strtotime($s['dob'])) . '.', null, null, $fid);
        }
    }
    // expiry
    $exp = in_array($f['doc_type'], ['cnic_front', 'cnic_back'], true)
        ? (av_cnic_fields($text)['expiry'] ?? null)
        : av_date_near($text, 'expir|valid\s*(till|until|upto|up to)');
    if ($exp && $exp < date('Y-m-d')) {
        $add('doc_expired', 'medium', $label . ': expiry date read as ' . date('d.m.Y', strtotime($exp)) . ', which has passed.', null, null, $fid);
    }
    // police certificate age
    if ($f['doc_type'] === 'police_certificate' && !$exp) {
        $months = max(1, (int)setting('av_police_months', 12));
        $dates = array_filter(av_all_dates($text), static fn($d) => $d <= date('Y-m-d') && $d > '1990-01-01' && $d !== ($s['dob'] ?? ''));
        if ($dates && max($dates) < date('Y-m-d', strtotime('-' . $months . ' months'))) {
            $add('doc_old', 'low', $label . ': the newest date on it is ' . date('d.m.Y', strtotime(max($dates))) . ', older than ' . $months . ' months.', null, null, $fid);
        }
    }
}

// ---------------------------------------------------------------------- Base44
/** [http code, body] */
function av_http(string $url, string $body, array $headers, int $timeout = 25): array
{
    if (!function_exists('curl_init')) {
        return [0, 'curl is not installed'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, is_string($res) ? $res : 'curl error: ' . $err];
}

/** Sends a prompt to the Base44 agent. [ok, text or error, http code, raw body] */
function av_base44(string $prompt): array
{
    $key = av_cfg('base44_api_key', 'BULAOJI_BASE44_KEY');
    if ($key === '') {
        return [false, 'No Base44 API key in core/config.local.php', 0, ''];
    }
    $endpoint = av_cfg('base44_endpoint', 'BULAOJI_BASE44_ENDPOINT') ?: AV_BASE44_DEFAULT;
    if (strpos($endpoint, 'https://') !== 0 && !(config('debug') && strpos($endpoint, 'http://127.0.0.1') === 0)) {
        return [false, 'The Base44 endpoint must start with https://', 0, ''];
    }
    $body = json_encode([
        'agent_name' => AV_AGENT, 'agent' => AV_AGENT,
        'message' => $prompt, 'messages' => [['role' => 'user', 'content' => $prompt]],
    ], JSON_UNESCAPED_UNICODE);
    [$code, $res] = av_http($endpoint, $body, ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer ' . $key], 45);
    if ($code < 200 || $code >= 300) {
        return [false, 'Base44 HTTP ' . $code . ': ' . mb_substr(strip_tags($res), 0, 300), $code, $res];
    }
    $j = json_decode($res, true);
    $text = null;
    if (is_array($j)) {
        foreach ([['reply'], ['response'], ['message'], ['content'], ['text'], ['output'], ['answer'], ['data', 'reply'], ['data', 'response'], ['data', 'message'], ['choices', 0, 'message', 'content'], ['message', 'content']] as $path) {
            $v = $j;
            foreach ($path as $p) {
                $v = is_array($v) && array_key_exists($p, $v) ? $v[$p] : null;
            }
            if (is_string($v) && trim($v) !== '') {
                $text = $v;
                break;
            }
        }
    } elseif (trim($res) !== '') {
        $text = $res;
    }
    if ($text === null) {
        return [false, 'Base44 answered, but no text field was found in the reply.', $code, $res];
    }
    return [true, mb_substr(trim($text), 0, 4000), $code, $res];
}

/** De-identified summary for Base44: no names, numbers, emails, CNIC, photos or documents. */
function av_base44_report(string $type, array $check, array $open, string $auto, array $s): array
{
    $lines = [];
    foreach ($open as $f) {
        $lines[] = '- [' . $f['severity'] . '] ' . (AV_FLAGS[$f['code']][0] ?? $f['code']);
    }
    $docs = $type === 'technician' ? implode(', ', array_map('av_doc_label', q('SELECT DISTINCT doc_type FROM technician_documents WHERE technician_id = ?', [$s['id']])->fetchAll(PDO::FETCH_COLUMN))) : 'none';
    $prompt = "You are helping a human reviewer at BulaoJi, a home-services app in Pakistan. Write a short verification note (max 120 words, plain English).\n"
        . "Rules: do not say the account is verified, approved, rejected or fraudulent; do not claim any CNIC or police document is officially verified; "
        . "a matching name or image similarity is not proof of identity; recommend what the reviewer should check next.\n\n"
        . "Account type: $type\nSign-up source: {$check['source']}\nAutomatic status: " . av_label($auto) . "\n"
        . 'Documents on file: ' . ($docs ?: 'none') . "\nOfficial CNIC/police check recorded: " . ($check['official_status'] === 'confirmed' ? 'yes' : 'no') . "\n"
        . "Open flags:\n" . ($lines ? implode("\n", $lines) : '- none');
    [$ok, $text] = av_base44($prompt);
    return [$ok, $text];
}

// ====================================================================== reviewer actions
function av_can_see(array $check): bool
{
    $c = fr_admin_city();
    if ($c === null) {
        return true;
    }
    if ((int)$check['city_id'] !== $c) {
        return false;
    }
    $perms = fr_city_perms($c);
    return in_array($check['subject_type'] === 'technician' ? 'technicians' : 'customers', $perms, true);
}

/** Subject types the logged-in admin may see. */
function av_visible_types(): array
{
    $c = fr_admin_city();
    if ($c === null) {
        return ['customer', 'technician'];
    }
    $perms = fr_city_perms($c);
    $out = [];
    if (in_array('customers', $perms, true)) {
        $out[] = 'customer';
    }
    if (in_array('technicians', $perms, true)) {
        $out[] = 'technician';
    }
    return $out;
}

function av_subject_name(array $check): string
{
    $s = av_subject($check['subject_type'], (int)$check['subject_id']);
    return $s ? (string)$s['name'] : ('#' . $check['subject_id']);
}

function av_subject_link(array $check): string
{
    return $check['subject_type'] === 'technician' ? 'admin/technician.php?id=' . (int)$check['subject_id'] : 'admin/customers.php?q=' . urlencode((string)(av_subject('customer', (int)$check['subject_id'])['phone'] ?? ''));
}

/** Badge count for the sidebar: checks waiting for a person. */
function av_queue_count(): int
{
    if (setting('av_schema', '') === '') {
        return 0;
    }
    [$w, $p] = fr_scope('city_id');
    return (int)q_val("SELECT COUNT(*) FROM av_checks WHERE status IN ('duplicate','suspicious','manual_review')$w", $p);
}

/** Deletes old personal data. Keeps hashes of blocked / rejected accounts so the same details are caught again. */
function av_retention(): int
{
    if (time() - (int)setting('av_last_retention', 0) < 86400) {
        return 0;
    }
    set_setting('av_last_retention', (string)time());
    $days = max(30, (int)setting('av_retention_days', 365));
    $n = 0;
    // OCR text of decided accounts
    $n += q("UPDATE av_files f JOIN av_checks c ON c.subject_type = f.subject_type AND c.subject_id = f.subject_id SET f.ocr_enc = NULL, f.ocr_status = 'purged' WHERE f.ocr_enc IS NOT NULL AND c.decided_at IS NOT NULL AND c.decided_at < NOW() - INTERVAL $days DAY")->rowCount();
    // identifiers of deleted accounts that were never blocked or rejected
    foreach (q("SELECT i.id, i.subject_type, i.subject_id FROM av_identity i WHERE i.last_seen_at < NOW() - INTERVAL $days DAY LIMIT 500")->fetchAll() as $r) {
        [$state] = av_account_state($r['subject_type'], (int)$r['subject_id']);
        if ($state === 'deleted' || $state === 'active' && !av_subject($r['subject_type'], (int)$r['subject_id'])) {
            q('DELETE FROM av_identity WHERE id = ?', [$r['id']]);
            $n++;
        }
    }
    $auditDays = max(365, (int)setting('av_audit_days', 1095));
    $n += q("DELETE FROM av_audit WHERE created_at < NOW() - INTERVAL $auditDays DAY")->rowCount();
    return $n;
}

/** Called from account_delete(): removes the report, files and OCR text. Hashes of a blocked account stay. */
function av_forget(string $type, int $id): void
{
    if (setting('av_schema', '') === '') {
        return;
    }
    try {
        [$state] = av_account_state($type, $id);
        $check = q_one('SELECT * FROM av_checks WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
        q('DELETE FROM av_files WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
        if (!in_array($state, ['blocked', 'rejected'], true)) {
            q('DELETE FROM av_identity WHERE subject_type = ? AND subject_id = ?', [$type, $id]);
        }
        if ($check) {
            q('DELETE FROM av_flags WHERE check_id = ?', [$check['id']]);
            q('DELETE FROM av_requests WHERE check_id = ?', [$check['id']]);
            q('DELETE FROM av_checks WHERE id = ?', [$check['id']]);
            av_audit('deleted', $check, 'Account deleted: verification data removed.', ['type' => 'system', 'name' => 'System']);
        }
    } catch (Throwable $e) {
        error_log('BulaoJi av_forget failed: ' . $e->getMessage());
    }
}

/** User-facing list of what to fix (never shows other accounts). */
function av_user_todo(array $check): array
{
    $out = [];
    foreach (q("SELECT code, reason FROM av_flags WHERE check_id = ? AND state = 'open'", [$check['id']])->fetchAll() as $f) {
        if (!empty(AV_FLAGS[$f['code']][2])) {
            $out[] = $f['reason'];
        }
    }
    return array_values(array_unique($out));
}

// ---------------------------------------------------------------------- CNIC card reader (Pakistan NADRA card)
/**
 * Reads the printed details from the OCR text of a Pakistani CNIC / Smart NIC: identity number, name, father's (or
 * husband's) name, gender, date of birth, date of issue and date of expiry. A value the text does not show is null.
 * Only the printed card is read. This is not a NADRA lookup: NADRA has no public check, only Verisys for registered
 * organisations, which a reviewer records separately.
 */
function av_cnic_fields(string $text): array
{
    $out = ['number' => null, 'name' => null, 'father' => null, 'gender' => null, 'dob' => null, 'issue' => null, 'expiry' => null];
    if (preg_match('/\b(\d{5})\s?[-–]?\s?(\d{7})\s?[-–]?\s?(\d)\b/u', $text, $m)) {
        $out['number'] = $m[1] . $m[2] . $m[3];
    }
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), static fn($l) => $l !== ''));
    $isLabel = static fn(string $l): bool => (bool)preg_match('/^(name|father|husband|gender|country|identity|date|holder|signature|pakistan|islamic|national|republic)/i', $l);
    $valueAfter = static function (string $labelRe) use ($lines, $isLabel): ?string {
        foreach ($lines as $i => $l) {
            if (!preg_match('/^(?:' . $labelRe . ')\b\s*[:\-]?\s*(?<rest>.*)$/iu', $l, $m)) {
                continue;
            }
            $rest = trim($m['rest']);
            if ($rest !== '' && preg_match('/\p{L}{2,}/u', $rest) && !$isLabel($rest)) {
                return $rest;
            }
            for ($j = $i + 1; $j <= $i + 2 && isset($lines[$j]); $j++) {
                if (!$isLabel($lines[$j]) && preg_match('/^[\p{L} .\'-]{3,60}$/u', $lines[$j])) {
                    return $lines[$j];
                }
            }
        }
        return null;
    };
    $out['name'] = $valueAfter('name');
    $out['father'] = $valueAfter('(?:father|husband)(?:\'?s)?\s*name');
    if (preg_match('/\bgender\b\W*\b(M|F|X|male|female)\b/i', $text, $m)) {
        $out['gender'] = strtoupper($m[1][0]);
    }
    $out['dob'] = av_date_near($text, 'birth|\bdob\b');
    $out['issue'] = av_date_near($text, 'issue');
    $out['expiry'] = av_date_near($text, 'expir');
    // labels printed in a row above the dates ("Date of Birth  Date of Issue  Date of Expiry"): three dates in order
    $dates = array_values(array_unique(av_all_dates($text)));
    if (count($dates) === 3 && (!$out['dob'] || !$out['issue'] || !$out['expiry'] || count(array_unique([$out['dob'], $out['issue'], $out['expiry']])) < 3)) {
        sort($dates);
        [$out['dob'], $out['issue'], $out['expiry']] = $dates;
    }
    return $out;
}

/** True when the card's name has at least half of the form's name words (Muhammad / Mohammad spelling aside). */
function av_names_match(?string $card, ?string $form): ?bool
{
    if (!$card || !$form) {
        return null;
    }
    $share = av_name_found($form, $card);
    return $share === null ? null : $share >= 0.5;
}

/** Card details vs the form. Rows: [label, card value, form value, match|mismatch|none|ok|bad]. */
function av_cnic_compare(array $c, array $s): array
{
    $formCnic = preg_replace('/\D/', '', (string)($s['cnic'] ?? ''));
    $fmt = static fn(?string $d): ?string => $d ? date('d.m.Y', strtotime($d)) : null;
    $nic = static fn(?string $n): ?string => $n && strlen($n) === 13 ? substr($n, 0, 5) . '-' . substr($n, 5, 7) . '-' . substr($n, 12) : $n;
    $state = static fn($ok): string => $ok === null ? 'none' : ($ok ? 'match' : 'mismatch');
    $rows = [];
    $rows[] = ['CNIC number', $nic($c['number']), $nic($formCnic ?: null), $state($c['number'] && $formCnic !== '' ? $c['number'] === $formCnic : null)];
    $rows[] = ['Name', $c['name'], $s['name'] ?? null, $state(av_names_match($c['name'], $s['name'] ?? null))];
    $rows[] = ['Father / husband name', $c['father'], $s['father_name'] ?? null, $state(av_names_match($c['father'], $s['father_name'] ?? null))];
    $rows[] = ['Date of birth', $fmt($c['dob']), $fmt($s['dob'] ?? null), $state($c['dob'] && !empty($s['dob']) ? $c['dob'] === $s['dob'] : null)];
    $issueOk = $c['issue'] ? ($c['issue'] <= date('Y-m-d') && (!$c['dob'] || $c['issue'] > $c['dob']) && (!$c['expiry'] || $c['expiry'] > $c['issue'])) : null;
    $rows[] = ['Date of issue', $fmt($c['issue']), null, $issueOk === null ? 'none' : ($issueOk ? 'ok' : 'bad')];
    $rows[] = ['Date of expiry', $fmt($c['expiry']), null, $c['expiry'] ? ($c['expiry'] >= date('Y-m-d') ? 'ok' : 'bad') : 'none'];
    return $rows;
}

/** True when the card's number, name and date of birth were all read and all match the form. */
function av_card_matches(array $c, array $s): bool
{
    $formCnic = preg_replace('/\D/', '', (string)($s['cnic'] ?? ''));
    return $c['number'] && $c['number'] === $formCnic && $c['dob'] && $c['dob'] === ($s['dob'] ?? '') && av_names_match($c['name'], $s['name'] ?? null) === true;
}

/** Flags from the printed card: father's name, impossible dates, and a card that belongs to another account. */
function av_check_card(array $c, array $s, array $f, callable $add): void
{
    $label = av_doc_label($f['doc_type']);
    $fid = (int)$f['id'];
    if ($f['doc_type'] === 'cnic_front' && av_names_match($c['father'], $s['father_name'] ?? null) === false) {
        $add('father_mismatch', 'medium', $label . ': father\'s / husband\'s name on the card reads "' . mb_substr((string)$c['father'], 0, 60) . '", the form says "' . mb_substr((string)$s['father_name'], 0, 60) . '".', null, null, $fid);
    }
    $bad = [];
    if ($c['issue'] && $c['issue'] > date('Y-m-d')) {
        $bad[] = 'the issue date ' . date('d.m.Y', strtotime($c['issue'])) . ' is in the future';
    }
    if ($c['issue'] && $c['dob'] && $c['issue'] <= $c['dob']) {
        $bad[] = 'the issue date is before the date of birth';
    }
    if ($c['issue'] && $c['expiry'] && $c['expiry'] <= $c['issue']) {
        $bad[] = 'the expiry date is not after the issue date';
    }
    if ($bad) {
        $add('card_dates', 'medium', $label . ': ' . implode(', ', $bad) . '. The card may be misread or altered.', null, null, $fid);
    }
    // someone uploaded a card whose number is registered to a different account
    $formCnic = preg_replace('/\D/', '', (string)($s['cnic'] ?? ''));
    if ($c['number'] && $c['number'] !== $formCnic) {
        $others = [];
        foreach (q('SELECT id FROM technicians WHERE cnic = ? AND id <> ?', [$c['number'], $s['id']])->fetchAll(PDO::FETCH_COLUMN) as $oid) {
            $others[(int)$oid] = true;
        }
        foreach (q("SELECT subject_id FROM av_identity WHERE kind = 'cnic' AND value_hash = ? AND subject_type = 'technician' AND subject_id <> ?", [av_hash('cnic', $c['number']), $s['id']])->fetchAll(PDO::FETCH_COLUMN) as $oid) {
            $others[(int)$oid] = true;
        }
        foreach (array_keys($others) as $oid) {
            $add('card_cnic_reused', 'high', $label . ': the CNIC number printed on the uploaded card is registered to technician account #' . $oid . ', not to this account.', 'technician', $oid, $fid);
        }
    }
}
