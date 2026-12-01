<?php
/**
 * Two features, each with its own on/off switch in Admin > App Features (nf_list keys):
 *
 *  tech_verify  Technician registration in 3 steps:
 *               1. a big online form (father's name, caste, date of birth, CNIC, profile photo, CNIC front/back,
 *                  police certificate, employer letter, other documents). Admin picks which documents are required.
 *               2. physical verification at the office, marked done by the city admin.
 *               3. final approval by the super admin. Only then the technician app is unlocked.
 *
 *  franchise    Multi-city franchises (Karachi, Hyderabad, Islamabad ...). Every city can have its own admin
 *               (users.city_id set) who sees only that city's orders, technicians and customers.
 *               Admins without a city are super admins and see everything.
 *
 * Cities come from the nf_cities table (Admin > City-based fares), so one list of cities is used everywhere.
 * Schema changes run once on their own (setting fr_schema), separate from BJ_SCHEMA_VERSION.
 */

const FR_SCHEMA = 2;

/** Verification stages (technicians.verify_stage) while status = 'pending'. */
const TV_STAGES = [
    'review' => ['Document check', 'City admin checks the online form and documents'],
    'physical' => ['Office visit', 'Technician visits the office for physical verification'],
    'final' => ['Final approval', 'Super admin gives the final approval'],
];

function fr_migrate(): void
{
    $v = (int)setting('fr_schema', 0);
    if ($v >= FR_SCHEMA) {
        return;
    }
    if (!q_val("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nf_cities'")) {
        return; // core schema not ready yet
    }
    bj_add_column('users', 'city_id', 'INT UNSIGNED NULL');
    bj_add_column('technicians', 'city_id', 'INT UNSIGNED NULL');
    bj_add_column('technicians', 'father_name', 'VARCHAR(150) NULL');
    bj_add_column('technicians', 'last_name', 'VARCHAR(100) NULL');
    bj_add_column('technicians', 'caste', 'VARCHAR(100) NULL');
    bj_add_column('technicians', 'dob', 'DATE NULL');
    bj_add_column('technicians', 'address', 'VARCHAR(255) NULL');
    bj_add_column('technicians', 'verify_stage', 'VARCHAR(20) NULL');
    bj_add_column('technicians', 'docs_checked_at', 'DATETIME NULL');
    bj_add_column('technicians', 'docs_checked_by', 'INT UNSIGNED NULL');
    bj_add_column('technicians', 'physical_at', 'DATETIME NULL');
    bj_add_column('technicians', 'physical_by', 'INT UNSIGNED NULL');
    bj_add_column('technicians', 'physical_note', 'VARCHAR(255) NULL');
    bj_add_column('technicians', 'final_by', 'INT UNSIGNED NULL');
    bj_add_column('nf_cities', 'office_address', 'VARCHAR(255) NULL');
    bj_add_column('nf_cities', 'office_phone', 'VARCHAR(40) NULL');
    bj_add_column('nf_cities', 'office_hours', 'VARCHAR(120) NULL');
    bj_add_column('bookings', 'city_id', 'INT UNSIGNED NULL');
    foreach ([['users', 'idx_users_city', 'city_id'], ['technicians', 'idx_tech_city', 'city_id, status'], ['bookings', 'idx_bookings_city', 'city_id, created_at']] as [$t, $i, $c]) {
        if (!bj_has_index($t, $i)) {
            db()->exec("ALTER TABLE `$t` ADD KEY `$i` ($c)");
        }
    }
    // Pending technicians from before: they start at the document check.
    q("UPDATE technicians SET verify_stage = 'review' WHERE status = 'pending' AND verify_stage IS NULL");
    // Technicians typed their city as text: match it to a city of the list.
    q("UPDATE technicians t JOIN nf_cities c ON t.city IS NOT NULL AND t.city <> '' AND (c.name LIKE CONCAT(t.city, '%') OR t.city LIKE CONCAT(c.name, '%')) SET t.city_id = c.id WHERE t.city_id IS NULL");
    // Old orders: city from the location.
    foreach (q('SELECT id, customer_lat, customer_lng FROM bookings WHERE city_id IS NULL AND customer_lat IS NOT NULL ORDER BY id DESC LIMIT 5000')->fetchAll() as $b) {
        $c = fr_city_for((float)$b['customer_lat'], (float)$b['customer_lng']);
        if ($c) {
            q('UPDATE bookings SET city_id = ? WHERE id = ?', [$c['id'], $b['id']]);
        }
    }
    // Customers: city of their latest order.
    q("UPDATE users u SET u.city_id = (SELECT b.city_id FROM bookings b WHERE b.customer_id = u.id AND b.city_id IS NOT NULL ORDER BY b.id DESC LIMIT 1) WHERE u.role = 'customer' AND u.city_id IS NULL");
    fr_migrate_v2();
    set_setting('fr_schema', FR_SCHEMA);
}

/** v2: franchise on/off, city admin access, per-city feature switches, franchise share. */
function fr_migrate_v2(): void
{
    bj_add_column('nf_cities', 'franchise_status', "VARCHAR(20) NOT NULL DEFAULT 'active'");
    bj_add_column('nf_cities', 'admin_perms', 'VARCHAR(255) NULL');
    bj_add_column('nf_cities', 'franchise_share', 'DECIMAL(5,2) NOT NULL DEFAULT 0');
    bj_add_column('nf_cities', 'franchise_owner', 'VARCHAR(150) NULL');
    db()->exec("CREATE TABLE IF NOT EXISTS fr_city_features (
        city_id INT UNSIGNED NOT NULL, feature_key VARCHAR(60) NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (city_id, feature_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// ====================================================================== cities
// read the switch directly: feature_on() asks fr_feature_allowed(), which needs fr_on() (no loop)
function fr_on(): bool
{
    return setting(nf_setting_key('franchise'), '0') === '1';
}

function tv_on(): bool
{
    return setting(nf_setting_key('tech_verify'), '0') === '1';
}

/** All cities (any status) id => row, cached per request. */
function fr_cities(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q('SELECT * FROM nf_cities ORDER BY sort_order, name')->fetchAll() as $c) {
            $cache[(int)$c['id']] = $c;
        }
    }
    return $cache;
}

/** Cities a person can pick (active + coming soon). */
function fr_city_options(): array
{
    return array_filter(fr_cities(), static fn($c) => $c['status'] !== 'off');
}

function fr_city_name(?int $id): string
{
    return $id ? (string)(fr_cities()[$id]['name'] ?? '') : '';
}

/** The city a point falls in (nearest city whose radius covers it). Works even when "City-based fares" is off. */
function fr_city_for(float $lat, float $lng): ?array
{
    if (!$lat && !$lng) {
        return null;
    }
    $best = null;
    $bestD = INF;
    foreach (fr_cities() as $c) {
        if ($c['status'] === 'off') {
            continue;
        }
        $d = distance_km($lat, $lng, (float)$c['lat'], (float)$c['lng']);
        if ($d <= (float)$c['radius_km'] && $d < $bestD) {
            $best = $c;
            $bestD = $d;
        }
    }
    return $best;
}

/** Called right after a request is created: tag the order (and the customer, once) with a city. */
function fr_booking_created(int $bookingId, int $customerId, array $data): void
{
    $cid = (int)q_val('SELECT city_id FROM bookings WHERE id = ?', [$bookingId]);
    if (!$cid) {
        $c = fr_city_for((float)($data['lat'] ?? 0), (float)($data['lng'] ?? 0));
        $cid = $c ? (int)$c['id'] : (int)q_val('SELECT city_id FROM users WHERE id = ?', [$customerId]);
        if ($cid) {
            q('UPDATE bookings SET city_id = ? WHERE id = ?', [$cid, $bookingId]);
        }
    }
    if ($cid) {
        q('UPDATE users SET city_id = ? WHERE id = ? AND city_id IS NULL', [$cid, $customerId]);
    }
}

// ====================================================================== admins: super vs city
/**
 * City id of the logged-in admin; null = super admin (sees everything).
 * A city admin stays limited to their city even when the franchise switch is off, so turning the switch off
 * never turns a city admin into a full admin. Set them to "All cities" in City franchises for that.
 */
function fr_admin_city(): ?int
{
    static $cache = [];
    $me = auth();
    if (!$me || $me['type'] !== 'admin') {
        return null;
    }
    if (!array_key_exists($me['id'], $cache)) {
        $c = q_val("SELECT city_id FROM users WHERE id = ? AND role = 'admin'", [$me['id']]);
        $cache[$me['id']] = $c ? (int)$c : null;
    }
    return $cache[$me['id']];
}

function fr_is_super(): bool
{
    $me = auth();
    return $me && $me['type'] === 'admin' && fr_admin_city() === null;
}

/** What a city admin can be allowed to use: key => [label, admin pages]. The super admin ticks them per franchise. */
const FR_PERMS = [
    'orders' => ['Orders + live map', ['bookings.php', 'booking.php', 'live-map.php']],
    'technicians' => ['Technicians + verification', ['technicians.php', 'technician.php', 'file.php', 'verification.php', 'ai-verification.php']],
    'customers' => ['Customers', ['customers.php', 'ai-verification.php']],
];
/** Always open for a city admin. Everything else (settings, money, CMS, features ...) is for super admins. */
const FR_CITY_ADMIN_BASE = ['index.php', 'profile.php'];

/** Permission keys a city's admins have (all of them unless the super admin limited it). */
function fr_city_perms(?int $cityId): array
{
    $raw = $cityId ? (fr_cities()[$cityId]['admin_perms'] ?? null) : null;
    if ($raw === null || $raw === '') {
        return array_keys(FR_PERMS);
    }
    return array_values(array_intersect(array_keys(FR_PERMS), explode(',', (string)$raw)));
}

/** Admin pages the logged-in city admin may open. */
function fr_city_admin_pages(): array
{
    $pages = FR_CITY_ADMIN_BASE;
    foreach (fr_city_perms(fr_admin_city()) as $k) {
        $pages = array_merge($pages, FR_PERMS[$k][1]);
    }
    return $pages;
}

function fr_franchise_active(?int $cityId): bool
{
    return $cityId !== null && (fr_cities()[$cityId]['franchise_status'] ?? 'active') === 'active';
}

/** Called from require_role() for admins. */
function fr_admin_gate(): void
{
    $cid = fr_admin_city();
    if ($cid === null) {
        return;
    }
    if (!fr_franchise_active($cid)) {
        http_response_code(403);
        bj_head('Franchise inactive');
        echo '<body class="bg-slate-100"><div class="mx-auto mt-[15vh] max-w-sm rounded-2xl bg-white p-6 text-center shadow"><p class="text-4xl">⏸️</p><h1 class="mt-2 text-xl font-extrabold text-ink">' . e(fr_city_name($cid)) . ' franchise is inactive</h1><p class="mt-2 text-sm text-slate-600">The head office has paused this franchise. Please contact the head office.</p><a class="btn btn-light mt-4" href="' . e(url('logout.php')) . '">Log out</a></div></body></html>';
        exit;
    }
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!in_array($page, fr_city_admin_pages(), true)) {
        http_response_code(403);
        admin_header('Not allowed', '');
        admin_card_start('Super admin only');
        echo '<p class="text-sm text-slate-600">You are the <b>' . e(fr_city_name(fr_admin_city())) . '</b> city admin. This page is only for the super admin.</p><a class="btn btn-primary mt-4" href="' . e(url('admin/index.php')) . '">Go to dashboard</a>';
        admin_card_end();
        admin_footer();
        exit;
    }
}

/** Hides sidebar links a city admin cannot open. */
function fr_sidebar(array $groups): array
{
    if (fr_admin_city() === null) {
        return $groups;
    }
    foreach ($groups as $g => $items) {
        foreach ($items as $k => $it) {
            if (strpos((string)$it[2], 'admin/') !== 0 || !in_array(basename((string)$it[2]), fr_city_admin_pages(), true)) {
                unset($groups[$g][$k]);
            }
        }
        if (!$groups[$g]) {
            unset($groups[$g]);
        }
    }
    $hasLink = false;
    foreach ($groups as $items) {
        foreach ($items as $it) {
            $hasLink = $hasLink || basename((string)$it[2]) === 'verification.php';
        }
    }
    if (tv_on() && !$hasLink && in_array('verification.php', fr_city_admin_pages(), true)) {
        $groups['People']['verification'] = ['fa-user-shield', 'Technician verification', 'admin/verification.php', tv_queue_count()];
    }
    return $groups;
}

/**
 * SQL filter for the admin's city. $col is the city column, e.g. 'b.city_id'.
 * Returns ['', []] for super admins.
 */
function fr_scope(string $col): array
{
    $c = fr_admin_city();
    return $c === null ? ['', []] : [" AND $col = ?", [$c]];
}

/** Customer filter: home city, or any order in the city. */
function fr_scope_customer(string $alias = 'u'): array
{
    $c = fr_admin_city();
    return $c === null ? ['', []] : [" AND ($alias.city_id = ? OR EXISTS (SELECT 1 FROM bookings fb WHERE fb.customer_id = $alias.id AND fb.city_id = ?))", [$c, $c]];
}

/** Stops a city admin from opening a row of another city (?id=... changed by hand). */
function fr_require_city(?int $rowCity, string $back): void
{
    $c = fr_admin_city();
    if ($c !== null && $rowCity !== $c) {
        flash('error', 'This belongs to another city.');
        redirect($back);
    }
}

/** Super admin picks a city filter (?city=) on list pages. Returns [sql, params, selected id]. */
function fr_city_filter(string $col): array
{
    $mine = fr_admin_city();
    if (!fr_on() && $mine === null) {
        return ['', [], 0];
    }
    if ($mine !== null) {
        return [" AND $col = ?", [$mine], $mine];
    }
    $sel = input_int('city');
    if ($sel === -1) {
        return [" AND $col IS NULL", [], -1];
    }
    return $sel > 0 ? [" AND $col = ?", [$sel], $sel] : ['', [], 0];
}

function fr_city_select(int $selected, string $name = 'city', bool $withNone = true): string
{
    if (!fr_on() || fr_admin_city() !== null) {
        return '';
    }
    $h = '<select class="field !w-44 !py-2" name="' . e($name) . '" onchange="this.form.submit()"><option value="0">All cities</option>';
    foreach (fr_cities() as $id => $c) {
        $h .= '<option value="' . $id . '"' . ($selected === $id ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    if ($withNone) {
        $h .= '<option value="-1"' . ($selected === -1 ? ' selected' : '') . '>No city</option>';
    }
    return $h . '</select>';
}

/** Admins to notify about a technician: that city's admins + super admins. */
function fr_notify_city_admins(?int $cityId, string $title, string $message, ?string $link, bool $superOnly = false): void
{
    if (!fr_on()) {
        notify_admins($title, $message, $link);
        return;
    }
    $sql = "SELECT id FROM users WHERE role = 'admin' AND status = 'active' AND (city_id IS NULL" . ($cityId && !$superOnly ? ' OR city_id = ?' : '') . ')';
    foreach (q($sql, $cityId && !$superOnly ? [$cityId] : [])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        notify('admin', (int)$id, $title, $message, $link, 'admin');
    }
}

// ====================================================================== technician verification
/** key => [label, icon, help, default requirement: required|optional|off] */
function tv_doc_types(): array
{
    return [
        'profile_photo' => ['Profile photo', 'fa-user', 'A clear photo of your face (customers will see it)', 'required'],
        'cnic_front' => ['CNIC front', 'fa-id-card', 'Front side of your CNIC', 'required'],
        'cnic_back' => ['CNIC back', 'fa-id-card', 'Back side of your CNIC', 'required'],
        'police_certificate' => ['Police character certificate', 'fa-building-shield', 'From your local police station', 'required'],
        'employer_letter' => ['Employer / reference letter', 'fa-envelope-open-text', 'From your current or last employer', 'optional'],
        'certificate' => ['Skill certificate / license', 'fa-award', 'Any training or trade certificate', 'optional'],
        'other' => ['Other documents', 'fa-folder-plus', 'Anything else (up to 3 files)', 'optional'],
    ];
}

/** Labels for every document type ever stored (old ones included). */
function tv_doc_labels(): array
{
    $l = ['selfie' => 'Selfie'];
    foreach (tv_doc_types() as $k => $d) {
        $l[$k] = $d[0];
    }
    return $l;
}

/** key => required|optional|off as set by the super admin. */
function tv_doc_rules(): array
{
    $saved = json_decode((string)setting('tv_doc_rules', ''), true) ?: [];
    $out = [];
    foreach (tv_doc_types() as $k => $d) {
        $r = $saved[$k] ?? $d[3];
        $out[$k] = in_array($r, ['required', 'optional', 'off'], true) ? $r : $d[3];
    }
    $out['cnic_front'] = $out['cnic_front'] === 'off' ? 'optional' : $out['cnic_front'];
    return $out;
}

/** Technicians waiting for the logged-in admin's action. */
function tv_queue_count(): int
{
    if (!tv_on()) {
        return 0;
    }
    [$w, $p] = fr_scope('city_id');
    if (fr_on() && fr_admin_city() !== null) {
        return (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'pending' AND verify_stage IN ('review','physical') $w", $p);
    }
    return (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'pending' $w", $p);
}

function tv_stage(array $t): string
{
    if ($t['status'] === 'approved') {
        return 'done';
    }
    return isset(TV_STAGES[$t['verify_stage'] ?? '']) ? $t['verify_stage'] : 'review';
}

/** Can the logged-in admin act on this stage? Final approval needs a super admin when franchises are on. */
function tv_can_act(array $t, string $stage): bool
{
    if ($stage === 'final') {
        return fr_is_super();
    }
    $c = fr_admin_city();
    return $c === null || (int)$t['city_id'] === $c;
}

/** Office details shown to a technician for the physical verification. */
function tv_office_text(?int $cityId): string
{
    $c = $cityId ? (fr_cities()[$cityId] ?? null) : null;
    $parts = [];
    if ($c && $c['office_address']) {
        $parts[] = $c['name'] . ' office: ' . $c['office_address'];
    }
    if ($c && $c['office_hours']) {
        $parts[] = 'Timing: ' . $c['office_hours'];
    }
    if ($c && $c['office_phone']) {
        $parts[] = 'Phone: ' . $c['office_phone'];
    }
    if (!$parts && setting('tv_office_default', '') !== '') {
        $parts[] = (string)setting('tv_office_default');
    }
    return $parts ? implode(' · ', $parts) : 'Our team will call you with the office address and time.';
}

/**
 * Moves a technician through the steps. $action: docs_ok | physical_done | final_approve.
 * Returns an error string, or null when done.
 */
function tv_advance(array $t, string $action, array $me, string $note = ''): ?string
{
    $stage = tv_stage($t);
    $id = (int)$t['id'];
    if ($t['status'] !== 'pending') {
        return 'Only pending applications can move to the next step.';
    }
    if ($action === 'docs_ok') {
        if ($stage !== 'review' || !tv_can_act($t, 'review')) {
            return 'Not allowed at this step.';
        }
        q("UPDATE technicians SET verify_stage = 'physical', docs_checked_at = NOW(), docs_checked_by = ?, admin_note = NULL WHERE id = ?", [$me['id'], $id]);
        q("UPDATE technician_documents SET status = 'approved' WHERE technician_id = ? AND status = 'pending'", [$id]);
        $office = tv_office_text($t['city_id'] ? (int)$t['city_id'] : null);
        notify('technician', $id, 'Step 1 done: documents OK ✅', 'Next step: visit our office for physical verification. Bring your original CNIC. ' . $office, 'technician/index.php', 'account');
        if ($t['email']) {
            send_mail($t['email'], 'BulaoJi: please visit our office (step 2 of 3)', '<p>Assalam o Alaikum ' . e($t['name']) . ',</p><p>Your online application and documents have been checked. <b>Step 2:</b> please visit our office for physical verification and bring your original CNIC and documents.</p><p>' . e($office) . '</p>');
        }
        return null;
    }
    if ($action === 'physical_done') {
        if ($stage !== 'physical' || !tv_can_act($t, 'physical')) {
            return 'Not allowed at this step.';
        }
        q("UPDATE technicians SET verify_stage = 'final', physical_at = NOW(), physical_by = ?, physical_note = ? WHERE id = ?", [$me['id'], $note ?: null, $id]);
        notify('technician', $id, 'Step 2 done: office verification ✅', 'Your application has gone to the head office for final approval.', 'technician/index.php', 'account');
        fr_notify_city_admins(null, 'Final approval needed', $t['name'] . ' (' . (fr_city_name($t['city_id'] ? (int)$t['city_id'] : null) ?: 'no city') . ') passed the office verification. Please give the final approval.', 'admin/technician.php?id=' . $id, true);
        return null;
    }
    if ($action === 'final_approve') {
        if ($stage !== 'final' || !tv_can_act($t, 'final')) {
            return fr_on() ? 'Only the super admin can give the final approval, after the office verification.' : 'The office verification must be marked done first.';
        }
        q("UPDATE technicians SET status = 'approved', verify_stage = NULL, verified_at = NOW(), final_by = ?, admin_note = NULL WHERE id = ?", [$me['id'], $id]);
        return null;
    }
    return 'Unknown step.';
}

/** Called from require_role() for technicians: before the final approval only the status pages open. */
function tv_technician_gate(int $techId): void
{
    if (!tv_on()) {
        return;
    }
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($page, ['index.php', 'documents.php', 'notifications.php', 'my-verification.php'], true)) {
        return;
    }
    if (q_val('SELECT status FROM technicians WHERE id = ?', [$techId]) !== 'approved') {
        redirect('technician/index.php');
    }
}

// ====================================================================== per-franchise feature switches
/**
 * Features a franchise can switch off for its own city (the feature must be ON for the whole app first).
 * Only features whose code checks feature_on() / app_feature_on() are listed, so the switch really works.
 */
function fr_city_feature_list(): array
{
    $out = [];
    foreach (nf_list() as $k => $f) {
        if (empty($f['setting']) && !in_array($k, ['franchise', 'tech_verify', 'heatmap', 'daily_report', 'fraud', 'cities', 'ai_verify'], true)) {
            $out[$k] = $f;
        }
    }
    return $out;
}

/** City of the logged-in customer / technician (null for admins and guests). */
function fr_user_city(): ?int
{
    static $cache = null;
    if ($cache !== null) {
        return $cache ?: null;
    }
    $me = auth();
    $cache = 0;
    if ($me && in_array($me['type'], ['customer', 'technician'], true)) {
        $cache = (int)q_val('SELECT city_id FROM ' . ($me['type'] === 'technician' ? 'technicians' : 'users') . ' WHERE id = ?', [$me['id']]);
    }
    return $cache ?: null;
}

/** False when the user's franchise switched this feature off. */
function fr_feature_allowed(string $key): bool
{
    static $rows = null;
    if (!fr_on()) {
        return true;
    }
    $city = fr_user_city();
    if (!$city) {
        return true;
    }
    if ($rows === null) {
        $rows = [];
        try {
            foreach (q('SELECT city_id, feature_key, enabled FROM fr_city_features WHERE enabled = 0')->fetchAll() as $r) {
                $rows[(int)$r['city_id']][$r['feature_key']] = true;
            }
        } catch (Throwable $e) {
        }
    }
    return empty($rows[$city][$key]);
}

// ====================================================================== website login for customers / technicians
/** True when the request comes from the BulaoJi Android app (its WebView and HTTP calls add "BulaoJiApp/" to the User-Agent). */
function bj_is_app(): bool
{
    return strpos((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'BulaoJiApp/') !== false;
}

/** Can this role log in on the website (not the app)? Admin > Technician Features / City franchises. */
function web_login_allowed(string $role): bool
{
    if ($role === 'admin' || bj_is_app()) {
        return true;
    }
    return setting('web_login_' . ($role === 'technician' ? 'technician' : 'customer'), '1') === '1';
}

/** Page shown instead of the website login when only the app may be used. */
function web_login_blocked_page(string $role): void
{
    $play = (string)setting($role === 'technician' ? 'play_url_partner' : 'play_url_customer', '');
    bj_head('Use the BulaoJi app');
    echo '<body class="bg-slate-100 text-slate-800"><div class="mx-auto mt-[12vh] max-w-sm rounded-2xl bg-white p-6 text-center shadow">'
        . '<p class="text-5xl">📱</p><h1 class="mt-3 text-xl font-extrabold text-ink">Please use the BulaoJi app</h1>'
        . '<p class="mt-2 text-sm text-slate-600">' . ($role === 'technician' ? 'Technicians' : 'Customers') . ' can log in only from the BulaoJi ' . ($role === 'technician' ? 'Partner ' : '') . 'app on their phone.</p>'
        . ($play !== '' ? '<a class="btn btn-primary mt-5 w-full" href="' . e($play) . '"><i class="fa-brands fa-google-play"></i> Get it on Google Play</a>' : '')
        . '<a class="mt-4 block text-sm font-bold text-ink underline" href="' . e(url('index.php')) . '">Back to the website</a></div></body></html>';
}
