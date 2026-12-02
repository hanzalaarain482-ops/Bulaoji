<?php
/**
 * v4 "New Features": 22 features, each with an on/off switch in Admin > New Features.
 * A feature that is OFF is hidden from customers and technicians and its rules do not run.
 * Admin pages always open (so admin can set things up before switching a feature on).
 *
 * Demo/sample rows that only exist so admin pages are not empty carry is_demo = 1: they are never
 * shown to customers or technicians and can be removed with one click (Admin > New Features).
 */

/** key => title, icon, desc, who, page (admin), setting, default, needs (integration needed for full use) */
function nf_list(): array
{
    return [
        'urdu' => ['title' => 'Languages (Urdu + 20 more)', 'icon' => 'fa-language', 'desc' => 'Language button in the header: customers and technicians pick their language (English, اردو and more).', 'who' => 'Customer + Technician', 'page' => 'admin/languages.php', 'setting' => 'urdu_enabled', 'default' => '1'],
        'voice' => ['title' => 'Request by voice', 'icon' => 'fa-microphone', 'desc' => 'Customer describes the problem by voice (voice note), technician can listen.', 'who' => 'Customer + Technician', 'page' => 'admin/nf-voice.php'],
        'amc' => ['title' => 'AMC / monthly packages', 'icon' => 'fa-file-contract', 'desc' => 'Monthly/yearly plans for AC service, plumbing etc.: visits and a discount on every visit.', 'who' => 'Customer', 'page' => 'admin/nf-amc.php'],
        'emergency' => ['title' => 'Emergency button (30 min)', 'icon' => 'fa-truck-medical', 'desc' => 'Urgent request with an extra charge: goes to all technicians at once, shown on top.', 'who' => 'Customer + Technician', 'page' => 'admin/nf-emergency.php'],
        'warranty' => ['title' => 'Warranty + free re-visit', 'icon' => 'fa-shield-halved', 'desc' => '7-day guarantee after the job, a free re-visit if the customer makes a claim.', 'who' => 'Customer + Technician', 'page' => 'admin/nf-warranty.php'],
        'parts' => ['title' => 'Spare parts shop', 'icon' => 'fa-gears', 'desc' => 'Technician orders parts from the app, admin delivers.', 'who' => 'Technician', 'page' => 'admin/nf-parts.php'],
        'levels' => ['title' => 'Levels and badges', 'icon' => 'fa-medal', 'desc' => 'Gold / Silver / Bronze: technicians with good ratings get requests first.', 'who' => 'Customer + Technician', 'page' => 'admin/nf-levels.php', 'setting' => 'levels_enabled', 'default' => '1'],
        'photos' => ['title' => 'Photos before and after', 'icon' => 'fa-camera', 'desc' => 'Photos before and after the job are required (proof of work).', 'who' => 'Technician', 'page' => 'admin/nf-photos.php', 'setting' => 'photos_required', 'default' => '1'],
        'festival' => ['title' => 'Coupons + festival offers', 'icon' => 'fa-moon', 'desc' => 'Eid, Ramadan, season offers: banner and code on the customer home.', 'who' => 'Customer', 'page' => 'admin/nf-festival.php'],
        'paylater' => ['title' => 'Pay later / installments', 'icon' => 'fa-calendar-days', 'desc' => 'Split a big bill into 2-3 installments. The technician gets the full amount in their wallet.', 'who' => 'Customer', 'page' => 'admin/nf-paylater.php'],
        'corporate' => ['title' => 'Corporate accounts', 'icon' => 'fa-building', 'desc' => 'Offices / shops: a monthly bill to the company for employees’ orders.', 'who' => 'Customer', 'page' => 'admin/nf-corporate.php'],
        'whatsapp' => ['title' => 'WhatsApp booking + updates', 'icon' => 'fa-whatsapp', 'brand' => true, 'desc' => 'Booking button on WhatsApp, order updates on WhatsApp, incoming messages in admin.', 'who' => 'Customer', 'page' => 'admin/nf-whatsapp.php', 'needs' => 'WhatsApp Cloud API or Twilio keys (Admin > Integrations) to send updates'],
        'training' => ['title' => 'Training videos + test', 'icon' => 'fa-graduation-cap', 'desc' => 'A new technician watches videos and passes a test before being verified.', 'who' => 'Technician', 'page' => 'admin/nf-training.php'],
        'sos' => ['title' => 'SOS / safety button', 'icon' => 'fa-triangle-exclamation', 'desc' => 'For both customer and technician: alert to admin + family.', 'who' => 'Customer + Technician', 'page' => 'admin/sos.php', 'setting' => 'sos_enabled', 'default' => '1'],
        'cities' => ['title' => 'City-based fares', 'icon' => 'fa-city', 'desc' => 'A separate fare for each city, a panel to add new cities.', 'who' => 'Customer', 'page' => 'admin/nf-cities.php'],
        'earnings' => ['title' => 'Live earning + daily target', 'icon' => 'fa-chart-line', 'desc' => 'Technician earnings for today/week/month and a daily target.', 'who' => 'Technician', 'page' => 'admin/nf-earnings.php'],
        'favourite' => ['title' => 'Favourite technician', 'icon' => 'fa-heart', 'desc' => 'The customer can call their favourite technician again (the request goes to them first).', 'who' => 'Customer + Technician', 'page' => 'admin/nf-favourites.php'],
        'heatmap' => ['title' => 'Orders heatmap', 'icon' => 'fa-fire', 'desc' => 'Which area has the most orders: on the map.', 'who' => 'Admin', 'page' => 'admin/nf-heatmap.php'],
        'daily_report' => ['title' => 'Daily report (email/WhatsApp)', 'icon' => 'fa-envelope-open-text', 'desc' => 'Every night, a summary of orders, earnings and technicians to admin.', 'who' => 'Admin', 'page' => 'admin/nf-daily-report.php', 'needs' => 'SMTP (config) for email, or WhatsApp keys'],
        'attendance' => ['title' => 'Attendance + online hours', 'icon' => 'fa-user-clock', 'desc' => 'How many hours a technician was online and how many days they worked.', 'who' => 'Technician', 'page' => 'admin/nf-attendance.php'],
        'loyalty' => ['title' => 'Loyalty points', 'icon' => 'fa-coins', 'desc' => 'Points on every order, turn points into wallet money.', 'who' => 'Customer', 'page' => 'admin/nf-loyalty.php'],
        'fraud' => ['title' => 'Fake order / fraud alert', 'icon' => 'fa-user-secret', 'desc' => 'Repeated cancels, very fast "complete", orders between the same pair: alert to admin.', 'who' => 'Admin', 'page' => 'admin/nf-fraud.php'],
        'tech_verify' => ['title' => 'Technician 3-step verification', 'icon' => 'fa-user-shield', 'desc' => 'Big online form (father’s name, caste, date of birth, CNIC, profile photo, police certificate, employer letter), then an office visit marked by the city admin, then final approval by the super admin. The technician app unlocks only after the final approval.', 'who' => 'Technician + Admin', 'page' => 'admin/verification.php'],
        'ai_verify' => ['title' => 'AI verification + fraud detection', 'icon' => 'fa-fingerprint', 'cat' => 'Safety & trust', 'desc' => 'Every new customer and technician is checked automatically: duplicate phone, email, CNIC and documents across all cities, same or near-copy photos, missing / unclear / expired documents (OCR), with a score and plain reasons. Clear accounts can be approved automatically, doubtful ones go to a person.', 'who' => 'Admin', 'page' => 'admin/ai-verification.php'],
        'franchise' => ['title' => 'City franchises (city admins)', 'icon' => 'fa-building-flag', 'desc' => 'Karachi, Hyderabad, Islamabad and more: each city gets its own admin who sees only that city’s orders, technicians and customers. Technician first approval by the city admin, final approval by the super admin.', 'who' => 'Admin', 'page' => 'admin/franchise.php'],
    ];
}

function nf_setting_key(string $key): string
{
    return nf_list()[$key]['setting'] ?? 'nf_' . $key;
}

function feature_on(string $key): bool
{
    $f = nf_list()[$key] ?? null;
    if (!$f) {
        return false;
    }
    return setting(nf_setting_key($key), $f['default'] ?? '0') === '1' && fr_feature_allowed($key);
}

function feature_set(string $key, bool $on): void
{
    if (isset(nf_list()[$key])) {
        set_setting(nf_setting_key($key), $on ? '1' : '0');
    }
}

/** Customer / technician pages of a feature: bounce home when the feature is off. */
function feature_require(string $key): void
{
    if (!feature_on($key)) {
        flash('error', 'This feature is off right now.');
        $me = auth();
        redirect(home_for($me['type'] ?? 'customer'));
    }
}

/** Status strip shown on top of every admin feature page, with an on/off button. */
function nf_admin_bar(string $key): string
{
    $f = nf_list()[$key];
    $on = feature_on($key);
    $html = '<div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl border-2 ' . ($on ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-white') . ' p-4">'
        . '<span class="grid h-11 w-11 place-items-center rounded-xl ' . ($on ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-500') . '"><i class="fa-' . (!empty($f['brand']) ? 'brands' : 'solid') . ' ' . $f['icon'] . '"></i></span>'
        . '<div class="min-w-0 flex-1"><p class="font-extrabold text-ink">' . e($f['title']) . ' · ' . ($on ? '<span class="text-emerald-600">ON (live)</span>' : '<span class="text-slate-500">OFF</span>') . '</p>'
        . '<p class="text-sm text-slate-600">' . e($f['desc']) . ' <span class="text-xs font-bold text-slate-400">(' . e($f['who']) . ')</span></p>'
        . (!empty($f['needs']) ? '<p class="mt-1 text-xs font-bold text-amber-700"><i class="fa-solid fa-key"></i> ' . e($f['needs']) . '</p>' : '') . '</div>'
        . '<form method="post" action="' . e(url('admin/features.php')) . '">' . csrf_field() . '<input type="hidden" name="key" value="' . e($key) . '"><input type="hidden" name="on" value="' . ($on ? '0' : '1') . '"><input type="hidden" name="back" value="' . e($f['page']) . '">'
        . '<button class="btn ' . ($on ? 'btn-light' : 'btn-green') . ' !py-2">' . ($on ? 'Turn off' : 'Turn ON') . '</button></form></div>';
    return $html;
}

function nf_demo_badge($row): string
{
    return !empty($row['is_demo']) ? ' <span class="rounded bg-violet-100 px-1.5 py-0.5 text-[10px] font-extrabold text-violet-700">DEMO</span>' : '';
}

/** Tables that may hold demo rows. */
const NF_DEMO_TABLES = ['nf_amc_subs', 'nf_warranty_claims', 'nf_part_orders', 'nf_paylater', 'nf_corporate', 'nf_corporate_invoices', 'nf_wa_log', 'nf_tech_sessions', 'nf_loyalty_tx', 'nf_fraud_alerts'];

function nf_demo_count(): int
{
    $n = 0;
    foreach (NF_DEMO_TABLES as $t) {
        $n += (int)q_val("SELECT COUNT(*) FROM `$t` WHERE is_demo = 1");
    }
    return $n;
}

function nf_demo_clear(): void
{
    q('DELETE i FROM nf_paylater_inst i JOIN nf_paylater p ON p.id = i.plan_id WHERE p.is_demo = 1');
    foreach (NF_DEMO_TABLES as $t) {
        q("DELETE FROM `$t` WHERE is_demo = 1");
    }
    set_setting('nf_demo_cleared', '1');
}

/** Sidebar badges for the New Features group. */
function nf_badges(): array
{
    $b = [];
    try {
        $b['warranty'] = (int)q_val("SELECT COUNT(*) FROM nf_warranty_claims WHERE status = 'open'");
        $b['parts'] = (int)q_val("SELECT COUNT(*) FROM nf_part_orders WHERE status = 'pending'");
        $b['fraud'] = (int)q_val("SELECT COUNT(*) FROM nf_fraud_alerts WHERE status = 'open'");
        $b['whatsapp'] = (int)q_val("SELECT COUNT(*) FROM nf_wa_log WHERE direction = 'in' AND handled = 0");
        $b['amc'] = (int)q_val("SELECT COUNT(*) FROM nf_amc_subs WHERE status = 'pending'");
        $b['paylater'] = (int)q_val("SELECT COUNT(DISTINCT plan_id) FROM nf_paylater_inst WHERE paid_at IS NULL AND due_date < CURDATE()");
    } catch (Throwable $e) {
    }
    return $b;
}

// ====================================================================== schema
function bj_migrate_v4(PDO $pdo, string $engine): void
{
    $tables = [
        "CREATE TABLE IF NOT EXISTS nf_amc_plans (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, category_id INT UNSIGNED NULL,
            price DECIMAL(12,2) NOT NULL DEFAULT 0, months INT UNSIGNED NOT NULL DEFAULT 1, visits INT UNSIGNED NOT NULL DEFAULT 1,
            discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0, description TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active',
            sort_order INT NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_amc_subs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NOT NULL DEFAULT 0, plan_id INT UNSIGNED NOT NULL,
            starts_at DATETIME NULL, ends_at DATETIME NULL, visits_total INT UNSIGNED NOT NULL DEFAULT 0, visits_used INT UNSIGNED NOT NULL DEFAULT 0,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'pending', paid_via VARCHAR(30) NULL,
            is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_amc_cust (customer_id, status)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_warranty_claims (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, booking_id INT UNSIGNED NOT NULL DEFAULT 0, customer_id INT UNSIGNED NOT NULL DEFAULT 0,
            technician_id INT UNSIGNED NULL, note TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'open', admin_note VARCHAR(255) NULL, revisit_at DATETIME NULL,
            is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP, KEY idx_wc_booking (booking_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_parts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, category_id INT UNSIGNED NULL,
            price DECIMAL(12,2) NOT NULL DEFAULT 0, stock INT NOT NULL DEFAULT 0, unit VARCHAR(30) NOT NULL DEFAULT 'piece',
            image VARCHAR(255) NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_part_orders (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, technician_id INT UNSIGNED NOT NULL DEFAULT 0, part_id INT UNSIGNED NOT NULL,
            qty INT UNSIGNED NOT NULL DEFAULT 1, price DECIMAL(12,2) NOT NULL DEFAULT 0, total DECIMAL(12,2) NOT NULL DEFAULT 0,
            address VARCHAR(300) NULL, note VARCHAR(300) NULL, pay_mode VARCHAR(20) NOT NULL DEFAULT 'cod', status VARCHAR(20) NOT NULL DEFAULT 'pending',
            is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_po_tech (technician_id, id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_paylater (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, booking_id INT UNSIGNED NOT NULL DEFAULT 0, customer_id INT UNSIGNED NOT NULL DEFAULT 0,
            total DECIMAL(12,2) NOT NULL DEFAULT 0, installments INT UNSIGNED NOT NULL DEFAULT 2, status VARCHAR(20) NOT NULL DEFAULT 'active',
            is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_pl_cust (customer_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_paylater_inst (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, plan_id INT UNSIGNED NOT NULL, n INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL, due_date DATE NOT NULL, paid_at DATETIME NULL, paid_via VARCHAR(30) NULL,
            UNIQUE KEY uq_pl_inst (plan_id, n)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_corporate (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, contact_name VARCHAR(120) NULL, phone VARCHAR(30) NULL,
            email VARCHAR(190) NULL, address VARCHAR(300) NULL, credit_limit DECIMAL(12,2) NOT NULL DEFAULT 50000, status VARCHAR(20) NOT NULL DEFAULT 'active',
            is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_corporate_invoices (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, corporate_id INT UNSIGNED NOT NULL, month CHAR(7) NOT NULL,
            amount DECIMAL(12,2) NOT NULL DEFAULT 0, orders INT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'unpaid', paid_at DATETIME NULL,
            is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_ci (corporate_id, month)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_wa_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, direction VARCHAR(5) NOT NULL DEFAULT 'out', phone VARCHAR(30) NOT NULL, name VARCHAR(120) NULL,
            body TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'sent', error VARCHAR(255) NULL, booking_id INT UNSIGNED NULL, handled TINYINT(1) NOT NULL DEFAULT 0,
            is_demo TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_wa_dir (direction, handled, id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_training_videos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(190) NOT NULL, url VARCHAR(300) NOT NULL, category_id INT UNSIGNED NULL,
            minutes INT UNSIGNED NOT NULL DEFAULT 5, sort_order INT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'active'
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_training_questions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, question VARCHAR(400) NOT NULL, options TEXT NOT NULL, correct TINYINT UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active'
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_training (
            technician_id INT UNSIGNED NOT NULL PRIMARY KEY, watched TEXT NULL, score INT NOT NULL DEFAULT 0, passed TINYINT(1) NOT NULL DEFAULT 0,
            attempts INT UNSIGNED NOT NULL DEFAULT 0, passed_at DATETIME NULL, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_cities (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, lat DECIMAL(10,7) NOT NULL, lng DECIMAL(10,7) NOT NULL,
            radius_km DECIMAL(6,1) NOT NULL DEFAULT 30, multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00, status VARCHAR(20) NOT NULL DEFAULT 'active',
            sort_order INT NOT NULL DEFAULT 0, UNIQUE KEY uq_city_name (name)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_city_fares (
            city_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, base_fare DECIMAL(10,2) NULL, per_km DECIMAL(10,2) NULL, min_fare DECIMAL(10,2) NULL,
            PRIMARY KEY (city_id, category_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_favourites (
            customer_id INT UNSIGNED NOT NULL, technician_id INT UNSIGNED NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (customer_id, technician_id), KEY idx_fav_tech (technician_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_daily_reports (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, report_date DATE NOT NULL, body TEXT NULL, sent_email TINYINT(1) NOT NULL DEFAULT 0,
            sent_whatsapp TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_dr_date (report_date)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_tech_sessions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, technician_id INT UNSIGNED NOT NULL DEFAULT 0, started_at DATETIME NOT NULL,
            last_ping DATETIME NOT NULL, ended_at DATETIME NULL, is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL,
            KEY idx_ts_tech (technician_id, started_at), KEY idx_ts_open (ended_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_loyalty_tx (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NOT NULL DEFAULT 0, points INT NOT NULL, kind VARCHAR(20) NOT NULL,
            booking_id INT UNSIGNED NULL, note VARCHAR(255) NULL, is_demo TINYINT(1) NOT NULL DEFAULT 0, demo_name VARCHAR(120) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_lt_cust (customer_id, id), UNIQUE KEY uq_lt_once (customer_id, kind, booking_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS nf_fraud_alerts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, rule VARCHAR(40) NOT NULL, severity VARCHAR(10) NOT NULL DEFAULT 'medium',
            subject_type VARCHAR(20) NOT NULL, subject_id INT UNSIGNED NOT NULL DEFAULT 0, subject_name VARCHAR(150) NULL, booking_id INT UNSIGNED NULL,
            details VARCHAR(500) NULL, status VARCHAR(20) NOT NULL DEFAULT 'open', is_demo TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_fa_status (status, id), KEY idx_fa_rule (rule, subject_type, subject_id, created_at)
        ) $engine",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
    bj_add_column('bookings', 'voice_path', 'VARCHAR(255) NULL');
    bj_add_column('bookings', 'is_emergency', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'emergency_fee', 'DECIMAL(10,2) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'warranty_until', 'DATETIME NULL');
    bj_add_column('bookings', 'preferred_technician_id', 'INT UNSIGNED NULL');
    bj_add_column('bookings', 'city_id', 'INT UNSIGNED NULL');
    bj_add_column('bookings', 'amc_sub_id', 'INT UNSIGNED NULL');
    bj_add_column('bookings', 'paylater_requested', 'TINYINT UNSIGNED NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'billed_amount', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'billed_via', 'VARCHAR(20) NULL');
    bj_add_column('users', 'corporate_id', 'INT UNSIGNED NULL');
    bj_add_column('users', 'loyalty_points', 'INT NOT NULL DEFAULT 0');
    bj_add_column('technicians', 'daily_target', 'INT UNSIGNED NULL');
    bj_add_column('promo_codes', 'festival', 'VARCHAR(60) NULL');
    bj_add_column('promo_codes', 'banner_color', 'VARCHAR(20) NULL');
}

function nf_cat_id(string $name): ?int
{
    $id = q_val('SELECT id FROM categories WHERE name LIKE ? ORDER BY id LIMIT 1', ['%' . $name . '%']);
    return $id ? (int)$id : null;
}

/** Starter content (plans, parts, videos, cities...) and demo rows for empty admin pages. Runs once. */
function bj_seed_v4(): void
{
    $defaults = [
        'nf_voice' => '0', 'nf_voice_max_sec' => '60',
        'nf_amc' => '0',
        'nf_emergency' => '0', 'nf_emergency_fee' => '300', 'nf_emergency_minutes' => '30',
        'nf_warranty' => '0', 'nf_warranty_days' => '7',
        'nf_parts' => '0', 'nf_parts_delivery' => '150',
        'nf_festival' => '0',
        'nf_paylater' => '0', 'nf_paylater_min' => '3000', 'nf_paylater_max_inst' => '3',
        'nf_corporate' => '0',
        'nf_whatsapp' => '0', 'nf_whatsapp_updates' => '1',
        'nf_training' => '0', 'nf_training_pass' => '70', 'nf_training_questions' => '8',
        'nf_cities' => '0',
        'nf_earnings' => '0', 'nf_target_default' => '3000',
        'nf_favourite' => '0', 'nf_fav_wait_sec' => '60',
        'nf_heatmap' => '0',
        'nf_daily_report' => '0', 'nf_report_hour' => '22', 'nf_report_email' => '', 'nf_report_whatsapp' => '',
        'nf_attendance' => '0',
        'nf_loyalty' => '0', 'nf_points_per_100' => '5', 'nf_points_value' => '1', 'nf_points_min_redeem' => '200',
        'nf_fraud' => '0', 'nf_fraud_cancel_limit' => '3', 'nf_fraud_fast_minutes' => '5', 'nf_fraud_pair_limit' => '3', 'nf_fraud_requests_hour' => '5',
    ];
    $ins = db()->prepare('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $ins->execute([$k, $v]);
    }
    if (setting('nf_seeded', '0') === '1') {
        return;
    }

    // ---- AMC plans
    if ((int)q_val('SELECT COUNT(*) FROM nf_amc_plans') === 0) {
        $st = db()->prepare('INSERT INTO nf_amc_plans (name, category_id, price, months, visits, discount_percent, description, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute(['AC Care: Full year', nf_cat_id('AC'), 6000, 12, 4, 20, "4 AC service visits a year\n20% discount on every visit\nGas check and filter cleaning included", 1]);
        $st->execute(['AC Summer Pack (3 months)', nf_cat_id('AC'), 2500, 3, 2, 15, "3 summer months\n2 visits, 15% discount", 2]);
        $st->execute(['Plumbing Monthly', nf_cat_id('Plumb'), 1200, 1, 2, 25, "2 visits a month\n25% off on leakage and fitting", 3]);
        $st->execute(['Home Electric: 6 months', nf_cat_id('Electric'), 3000, 6, 3, 20, "3 electrician visits in 6 months\nWiring check, 20% off", 4]);
    }
    // ---- spare parts
    if ((int)q_val('SELECT COUNT(*) FROM nf_parts') === 0) {
        $st = db()->prepare('INSERT INTO nf_parts (name, category_id, price, stock, unit) VALUES (?, ?, ?, ?, ?)');
        foreach ([
            ['Tubeless puncture kit', 'Puncture', 650, 40, 'kit'], ['Tyre tube 17"', 'Puncture', 900, 25, 'piece'], ['Car battery 12V 45Ah', 'Battery', 18500, 6, 'piece'],
            ['Jumper cables', 'Battery', 2200, 10, 'set'], ['Spark plug (bike)', 'Bike', 350, 60, 'piece'], ['Engine oil 1L', 'Mechanic', 1800, 30, 'bottle'],
            ['AC gas R32 (1 kg)', 'AC', 4500, 12, 'cylinder'], ['AC capacitor 35uF', 'AC', 1200, 20, 'piece'], ['PVC pipe 1/2" (10 ft)', 'Plumb', 480, 50, 'length'],
            ['Mixer tap', 'Plumb', 3500, 8, 'piece'], ['Circuit breaker 32A', 'Electric', 950, 30, 'piece'], ['Copper wire 7/29 (90 m)', 'Electric', 14500, 5, 'coil'],
        ] as $p) {
            $st->execute([$p[0], nf_cat_id($p[1]), $p[2], $p[3], $p[4]]);
        }
    }
    // ---- training
    if ((int)q_val('SELECT COUNT(*) FROM nf_training_videos') === 0) {
        $st = db()->prepare('INSERT INTO nf_training_videos (title, url, minutes, sort_order) VALUES (?, ?, ?, ?)');
        $st->execute(['How to use the BulaoJi app (online, offer, job)', 'https://www.youtube.com/results?search_query=service+app+technician+guide+urdu', 6, 1]);
        $st->execute(['Good behaviour with customers and being on time', 'https://www.youtube.com/results?search_query=customer+service+skills+urdu', 5, 2]);
        $st->execute(['Safety: doing electrical and gas work safely', 'https://www.youtube.com/results?search_query=electrical+safety+tips+urdu', 8, 3]);
        $st->execute(['Before / after photos and how payment works', 'https://www.youtube.com/results?search_query=technician+job+photos+before+after', 4, 4]);
    }
    if ((int)q_val('SELECT COUNT(*) FROM nf_training_questions') === 0) {
        $st = db()->prepare('INSERT INTO nf_training_questions (question, options, correct) VALUES (?, ?, ?)');
        foreach ([
            ['What should you do first after reaching the customer’s home?', ['Tap "Arrived" in the app and greet the customer', 'Start the job right away', 'Call the customer and ask them to come outside'], 0],
            ['What does the app ask for before starting the job?', ['The customer’s CNIC', '"Before" photo', 'Nothing'], 1],
            ['What if the customer bargains on the price?', ['Get angry', 'Send your own price in the app (offer)', 'Leave the order and go away'], 1],
            ['When must the platform fee be paid?', ['At the end of the month', 'Every night', 'Never'], 1],
            ['What is most important when doing electrical work?', ['Turn off the main switch', 'Hurry', 'Not wearing gloves'], 0],
            ['What if there is danger during an order?', ['Tap the SOS button in the app', 'Do nothing', 'Close the app'], 0],
            ['Give the customer’s phone number to someone else?', ['OK', 'Absolutely not, respect privacy', 'Only to friends'], 1],
            ['What should you do in the app when the job is completed?', ['Add the "After" photo and tap "Complete"', 'Just leave', 'Tell the customer to complete it themselves'], 0],
            ['What if the customer makes a warranty claim?', ['Refuse', 'Do a free re-visit as instructed by admin', 'Ask for new money'], 1],
            ['What if you smell a gas leak?', ['Light a lighter to check', 'Open the windows, do not touch electrical switches', 'Keep working'], 1],
        ] as $q) {
            $st->execute([$q[0], json_encode($q[1], JSON_UNESCAPED_UNICODE), $q[2]]);
        }
    }
    // ---- cities
    if ((int)q_val('SELECT COUNT(*) FROM nf_cities') === 0) {
        $st = db()->prepare('INSERT INTO nf_cities (name, lat, lng, radius_km, multiplier, status, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ([
            ['Karachi', 24.8607, 67.0011, 45, 1.00, 'active'], ['Lahore', 31.5204, 74.3587, 35, 1.00, 'active'], ['Islamabad / Rawalpindi', 33.6844, 73.0479, 35, 1.15, 'active'],
            ['Hyderabad', 25.3960, 68.3578, 20, 0.85, 'active'], ['Faisalabad', 31.4504, 73.1350, 20, 0.90, 'active'], ['Multan', 30.1575, 71.5249, 20, 0.90, 'coming_soon'],
            ['Peshawar', 34.0151, 71.5249, 20, 0.90, 'coming_soon'],
        ] as $i => $c) {
            $st->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $i]);
        }
        $isb = q_val("SELECT id FROM nf_cities WHERE name LIKE 'Islamabad%'");
        $ac = nf_cat_id('AC');
        if ($isb && $ac) {
            q('INSERT IGNORE INTO nf_city_fares (city_id, category_id, base_fare, per_km, min_fare) VALUES (?, ?, 1800, 60, 1800)', [$isb, $ac]);
        }
    }
    // ---- festival offers (only valid while the festival feature is ON)
    $fest = db()->prepare("INSERT IGNORE INTO promo_codes (code, title, discount_type, discount_value, max_discount, min_order, per_user_limit, starts_at, ends_at, festival, banner_color, status) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, 'active')");
    $y = (int)date('Y');
    $fest->execute(['WINTER' . substr((string)$y, 2), 'Winter offer: 10% off (max Rs 300)', 'percent', 10, 300, 800, date('Y-m-d 00:00:00'), $y . '-12-31 23:59:59', 'Winter offer', 'sky']);
    $fest->execute(['RAMZAN27', 'Ramzan Kareem: 15% off (max Rs 400)', 'percent', 15, 400, 1000, '2027-02-08 00:00:00', '2027-03-09 23:59:59', 'Ramzan', 'emerald']);
    $fest->execute(['EID27', 'Eid Mubarak! Rs 250 off', 'flat', 250, null, 1200, '2027-03-09 00:00:00', '2027-03-15 23:59:59', 'Eid ul Fitr', 'amber']);
    $fest->execute(['AZADI27', 'Jashn-e-Azadi: Rs 140 off', 'flat', 140, null, 700, '2027-08-10 00:00:00', '2027-08-15 23:59:59', '14 August', 'emerald']);

    nf_seed_demo();
    set_setting('nf_seeded', '1');
}

/** Demo rows (is_demo = 1) so every admin page shows how it will look. */
function nf_seed_demo(): void
{
    $names = ['Ahmed Raza', 'Sana Khan', 'Bilal Hussain', 'Ayesha Siddiqui', 'Usman Tariq', 'Fatima Noor', 'Hamza Ali', 'Zainab Iqbal'];
    $techs = ['Imran (AC)', 'Kashif (Plumber)', 'Naveed (Electrician)', 'Rizwan (Mechanic)', 'Shahid (Tyre)'];
    $now = time();
    $plan = q_one('SELECT * FROM nf_amc_plans ORDER BY id LIMIT 1');
    if ($plan) {
        foreach ([[0, 'active', 1], [1, 'active', 3], [2, 'pending', 0]] as [$i, $status, $used]) {
            q('INSERT INTO nf_amc_subs (customer_id, plan_id, starts_at, ends_at, visits_total, visits_used, amount, status, paid_via, is_demo, demo_name) VALUES (0, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)', [
                $plan['id'], date('Y-m-d H:i:s', $now - 86400 * 20 * ($i + 1)), date('Y-m-d H:i:s', $now + 86400 * 300), $plan['visits'], $used, $plan['price'], $status, $status === 'pending' ? 'cash' : 'wallet', $names[$i],
            ]);
        }
    }
    foreach ([['open', 'AC is dripping water again, it was serviced 3 days ago'], ['approved', 'The tap is leaking again'], ['done', 'The switch board was sparking again']] as $i => [$st, $note]) {
        q('INSERT INTO nf_warranty_claims (booking_id, customer_id, note, status, is_demo, demo_name, created_at) VALUES (0, 0, ?, ?, 1, ?, ?)', [$note, $st, $names[$i + 3] . ' / ' . $techs[$i], date('Y-m-d H:i:s', $now - 3600 * (5 + $i * 30))]);
    }
    foreach (q('SELECT id, price FROM nf_parts ORDER BY id LIMIT 4')->fetchAll() as $i => $p) {
        $qty = $i + 1;
        q('INSERT INTO nf_part_orders (technician_id, part_id, qty, price, total, address, status, is_demo, demo_name, created_at) VALUES (0, ?, ?, ?, ?, ?, ?, 1, ?, ?)', [
            $p['id'], $qty, $p['price'], $p['price'] * $qty + 150, 'Gulshan-e-Iqbal Block ' . ($i + 2) . ', Karachi', ['pending', 'pending', 'dispatched', 'delivered'][$i], $techs[$i], date('Y-m-d H:i:s', $now - 3600 * ($i * 9 + 1)),
        ]);
    }
    foreach ([[4500, 3, 1], [6000, 2, 0], [3200, 2, 2]] as $i => [$total, $n, $paid]) {
        q('INSERT INTO nf_paylater (booking_id, customer_id, total, installments, status, is_demo, demo_name, created_at) VALUES (0, 0, ?, ?, ?, 1, ?, ?)', [$total, $n, $paid >= $n ? 'paid' : 'active', $names[$i + 1], date('Y-m-d H:i:s', $now - 86400 * (10 + $i * 12))]);
        $pid = (int)db()->lastInsertId();
        $per = round($total / $n, 2);
        for ($k = 1; $k <= $n; $k++) {
            $due = date('Y-m-d', $now - 86400 * (10 + $i * 12) + 86400 * 30 * ($k - 1));
            q('INSERT INTO nf_paylater_inst (plan_id, n, amount, due_date, paid_at, paid_via) VALUES (?, ?, ?, ?, ?, ?)', [$pid, $k, $per, $due, $k <= $paid ? $due . ' 12:00:00' : null, $k <= $paid ? 'wallet' : null]);
        }
    }
    foreach ([['Al-Habib Traders (Demo)', 'Kamran Sheikh', '03001234567', 'accounts@alhabib.pk', 'Saddar, Karachi', 100000], ['Sunrise Offices (Demo)', 'Nida Farooq', '03217654321', 'admin@sunrise.pk', 'Blue Area, Islamabad', 60000]] as $i => $c) {
        q('INSERT INTO nf_corporate (name, contact_name, phone, email, address, credit_limit, is_demo) VALUES (?, ?, ?, ?, ?, ?, 1)', $c);
        $cid = (int)db()->lastInsertId();
        q('INSERT IGNORE INTO nf_corporate_invoices (corporate_id, month, amount, orders, status, paid_at, is_demo) VALUES (?, ?, ?, ?, ?, ?, 1)', [$cid, date('Y-m', strtotime('first day of last month')), 18400 + $i * 7300, 9 + $i * 4, 'paid', date('Y-m-05 11:00:00')]);
        q('INSERT IGNORE INTO nf_corporate_invoices (corporate_id, month, amount, orders, status, is_demo) VALUES (?, ?, ?, ?, ?, 1)', [$cid, date('Y-m'), 9600 + $i * 2500, 5 + $i * 2, 'unpaid']);
    }
    foreach ([['in', '03001112233', 'Ali', 'Hello, I need AC service tomorrow morning, DHA phase 6', 0], ['in', '03214445566', 'Mariam', 'Water is leaking in the bathroom, please send a plumber', 0], ['out', '03001112233', 'Ali', 'BulaoJi: Technician is on the way. Agreed price: Rs 1,800. Live location: bulaoji link', 1], ['in', '03335556677', 'Faisal', 'Car battery is down, Gulberg', 1]] as $i => $w) {
        q('INSERT INTO nf_wa_log (direction, phone, name, body, status, handled, is_demo, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)', [$w[0], $w[1], $w[2], $w[3], $w[0] === 'out' ? 'sent' : 'received', $w[4], date('Y-m-d H:i:s', $now - 1800 * ($i + 1))]);
    }
    foreach ($techs as $i => $t) {
        for ($d = 0; $d < 6; $d++) {
            if (($i + $d) % 4 === 3) {
                continue;
            }
            $start = strtotime(date('Y-m-d', $now - 86400 * $d) . ' 0' . (8 + $i % 2) . ':' . (10 * $i) . ':00');
            $mins = 240 + ($i * 37 + $d * 53) % 300;
            $end = $start + $mins * 60;
            if ($d === 0 && $end > $now) {
                $end = $now - 600;
            }
            if ($end <= $start) {
                continue;
            }
            q('INSERT INTO nf_tech_sessions (technician_id, started_at, last_ping, ended_at, is_demo, demo_name) VALUES (0, ?, ?, ?, 1, ?)', [date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $end), $t]);
        }
    }
    foreach ([[120, 'earn', 'Points for order'], [85, 'earn', 'Points for order'], [-200, 'redeem', 'Rs 200 to wallet'], [60, 'earn', 'Points for order'], [50, 'admin', 'Eid bonus']] as $i => $l) {
        q('INSERT INTO nf_loyalty_tx (customer_id, points, kind, booking_id, note, is_demo, demo_name, created_at) VALUES (0, ?, ?, ?, ?, 1, ?, ?)', [$l[0], $l[1], 900000 + $i, $l[2], $names[$i % 4], date('Y-m-d H:i:s', $now - 7200 * ($i + 1))]);
    }
    foreach ([
        ['cancel_spree', 'high', 'customer', 'Usman Tariq', 'Cancelled 4 orders in 24 hours.'],
        ['fast_complete', 'medium', 'technician', 'Rizwan (Mechanic)', 'Marked "complete" 2 minutes after accepting the order.'],
        ['pair_repeat', 'high', 'technician', 'Shahid (Tyre)', '4 orders with the same customer (Hamza Ali) in 7 days, a promo on every order.'],
        ['far_arrived', 'medium', 'technician', 'Kashif (Plumber)', 'Tapped "Arrived" while 6.3 km away from the customer.'],
        ['request_flood', 'low', 'customer', 'Fatima Noor', '6 requests in 1 hour.'],
    ] as $i => $f) {
        q('INSERT INTO nf_fraud_alerts (rule, severity, subject_type, subject_name, details, status, is_demo, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?)', [$f[0], $f[1], $f[2], $f[3], $f[4], $i === 4 ? 'reviewed' : 'open', date('Y-m-d H:i:s', $now - 5400 * ($i + 1))]);
    }
}

// ====================================================================== 2. voice
const BJ_AUDIO_TYPES = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/3gpp' => '3gp', 'video/3gpp' => '3gp'];

// ====================================================================== 3. AMC
function amc_active_for(int $customerId, int $categoryId): ?array
{
    return q_one("SELECT s.*, p.name, p.discount_percent, p.category_id FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id
                  WHERE s.customer_id = ? AND s.is_demo = 0 AND s.status = 'active' AND s.ends_at > NOW() AND s.visits_used < s.visits_total
                    AND (p.category_id IS NULL OR p.category_id = ?) ORDER BY p.discount_percent DESC LIMIT 1", [$customerId, $categoryId]);
}

function amc_activate(int $subId, string $via): void
{
    $s = q_one('SELECT s.*, p.months, p.name FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id WHERE s.id = ?', [$subId]);
    if (!$s || $s['status'] === 'active') {
        return;
    }
    q("UPDATE nf_amc_subs SET status = 'active', paid_via = ?, starts_at = NOW(), ends_at = NOW() + INTERVAL ? MONTH WHERE id = ?", [$via, max(1, (int)$s['months']), $subId]);
    if ($s['customer_id']) {
        notify('customer', (int)$s['customer_id'], $s['name'] . ' active ✅', $s['visits_total'] . ' visits, a discount on every visit. It applies automatically when you post a request.', 'customer/amc.php', 'payment');
    }
}

// ====================================================================== 5. warranty
function warranty_days(): int
{
    return max(1, (int)setting('nf_warranty_days', 7));
}

// ====================================================================== 10/11. pay later + corporate (BulaoJi pays the technician, bills the customer/company)
function paylater_allowed(array $b): bool
{
    return feature_on('paylater') && booking_cash_due($b) >= (float)setting('nf_paylater_min', 3000) && !$b['billed_via'];
}

function corporate_for(int $customerId): ?array
{
    if (!feature_on('corporate')) {
        return null;
    }
    return q_one("SELECT c.* FROM users u JOIN nf_corporate c ON c.id = u.corporate_id WHERE u.id = ? AND c.status = 'active'", [$customerId]);
}

function corporate_month_total(int $corpId, ?string $month = null): array
{
    $month = $month ?: date('Y-m');
    $r = q_one("SELECT COUNT(*) n, COALESCE(SUM(billed_amount),0) amt FROM bookings b JOIN users u ON u.id = b.customer_id WHERE u.corporate_id = ? AND b.billed_via = 'corporate' AND DATE_FORMAT(b.completed_at, '%Y-%m') = ?", [$corpId, $month]);
    return ['orders' => (int)$r['n'], 'amount' => (float)$r['amt']];
}

/** Right before an order becomes "completed": move the cash part to company bill or installments. */
function nf_before_complete(int $bookingId): void
{
    $b = q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b || $b['billed_via']) {
        return;
    }
    $due = booking_cash_due($b);
    if ($due <= 0) {
        return;
    }
    $corp = corporate_for((int)$b['customer_id']);
    if ($corp) {
        $used = corporate_month_total((int)$corp['id']);
        if ($used['amount'] + $due <= (float)$corp['credit_limit']) {
            q("UPDATE bookings SET billed_amount = ?, billed_via = 'corporate' WHERE id = ?", [$due, $bookingId]);
            return;
        }
    }
    $n = (int)$b['paylater_requested'];
    if ($n >= 2 && paylater_allowed($b)) {
        $n = min($n, max(2, (int)setting('nf_paylater_max_inst', 3)));
        q("UPDATE bookings SET billed_amount = ?, billed_via = 'paylater' WHERE id = ?", [$due, $bookingId]);
        q('INSERT INTO nf_paylater (booking_id, customer_id, total, installments) VALUES (?, ?, ?, ?)', [$bookingId, $b['customer_id'], $due, $n]);
        $pid = (int)db()->lastInsertId();
        $per = floor($due / $n);
        for ($k = 1; $k <= $n; $k++) {
            $amt = $k === $n ? $due - $per * ($n - 1) : $per;
            q('INSERT INTO nf_paylater_inst (plan_id, n, amount, due_date) VALUES (?, ?, ?, ?)', [$pid, $k, $amt, date('Y-m-d', strtotime('+' . (($k - 1) * 30 + 3) . ' days'))]);
        }
        notify('customer', (int)$b['customer_id'], 'Pay later: ' . $n . ' installments', money($due) . ' split into ' . $n . ' installments. First installment due by ' . date('d M', strtotime('+3 days')) . '.', 'customer/paylater.php', 'payment');
    }
}

function paylater_pay_from_wallet(int $instId, int $customerId): float
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $i = q_one('SELECT i.*, p.customer_id, p.booking_id FROM nf_paylater_inst i JOIN nf_paylater p ON p.id = i.plan_id WHERE i.id = ? AND p.customer_id = ? AND p.is_demo = 0 FOR UPDATE', [$instId, $customerId]);
        if (!$i || $i['paid_at']) {
            throw new RuntimeException('This installment has already been paid.');
        }
        if (wallet_balance('customer', $customerId) < (float)$i['amount']) {
            throw new RuntimeException(money($i['amount']) . ' is not in your wallet. Top up your wallet first.');
        }
        q('INSERT INTO wallet_tx (owner_type, owner_id, amount, kind, booking_id, note) VALUES (?, ?, ?, ?, ?, ?)', ['customer', $customerId, -(float)$i['amount'], 'paylater_' . $i['n'], $i['booking_id'], 'Installment ' . $i['n'] . ' (order #' . $i['booking_id'] . ')']);
        q("UPDATE nf_paylater_inst SET paid_at = NOW(), paid_via = 'wallet' WHERE id = ?", [$instId]);
        paylater_refresh((int)$i['plan_id']);
        $pdo->commit();
        return (float)$i['amount'];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function paylater_refresh(int $planId): void
{
    $left = (int)q_val('SELECT COUNT(*) FROM nf_paylater_inst WHERE plan_id = ? AND paid_at IS NULL', [$planId]);
    $over = (int)q_val('SELECT COUNT(*) FROM nf_paylater_inst WHERE plan_id = ? AND paid_at IS NULL AND due_date < CURDATE()', [$planId]);
    q('UPDATE nf_paylater SET status = ? WHERE id = ? AND status <> ?', [$left === 0 ? 'paid' : ($over ? 'overdue' : 'active'), $planId, 'cancelled']);
}

// ====================================================================== 12. WhatsApp
function wa_text(string $phone, string $text, ?int $bookingId = null): bool
{
    $p = setting('whatsapp_provider', 'none');
    $ok = false;
    $err = '';
    try {
        if ($p === 'twilio' && twilio_ready() && ikey('twilio_whatsapp_from') !== '') {
            $r = twilio_post('Messages.json', ['To' => 'whatsapp:' . phone_e164($phone), 'From' => 'whatsapp:' . ikey('twilio_whatsapp_from'), 'Body' => $text], $st);
            $ok = $st >= 200 && $st < 300;
            $err = $r['message'] ?? '';
        } elseif ($p === 'meta' && ikey('wa_cloud_token') !== '' && ikey('wa_cloud_phone_id') !== '') {
            $body = ['messaging_product' => 'whatsapp', 'to' => ltrim(phone_e164($phone), '+'), 'type' => 'text', 'text' => ['body' => $text]];
            $tpl = ikey('wa_updates_template');
            if ($tpl !== '') {
                $body = ['messaging_product' => 'whatsapp', 'to' => ltrim(phone_e164($phone), '+'), 'type' => 'template', 'template' => ['name' => $tpl, 'language' => ['code' => ikey('wa_cloud_lang') ?: 'en'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr($text, 0, 900)]]]]]];
            }
            $res = http_post('https://graph.facebook.com/v20.0/' . rawurlencode(ikey('wa_cloud_phone_id')) . '/messages', json_encode($body), ['Content-Type: application/json', 'Authorization: Bearer ' . ikey('wa_cloud_token')], $st);
            $ok = $st >= 200 && $st < 300;
            $err = (string)(json_decode($res, true)['error']['message'] ?? '');
        } else {
            $err = 'WhatsApp keys are not set (App Settings > WhatsApp Cloud API)';
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
    try {
        q('INSERT INTO nf_wa_log (direction, phone, body, status, error, booking_id, handled) VALUES (?, ?, ?, ?, ?, ?, 1)', ['out', normalize_phone($phone), mb_substr($text, 0, 1000), $ok ? 'sent' : 'failed', $err !== '' ? mb_substr($err, 0, 250) : null, $bookingId]);
    } catch (Throwable $e) {
    }
    return $ok;
}

/** Called from notify(): order updates for customers also go to WhatsApp. */
function nf_notify_hook(string $userType, int $userId, string $title, string $message, ?string $link, string $kind): void
{
    if ($userType !== 'customer' || !in_array($kind, ['booking', 'offer', 'payment'], true) || !feature_on('whatsapp') || setting('nf_whatsapp_updates', '1') !== '1' || !whatsapp_available()) {
        return;
    }
    $phone = (string)q_val('SELECT phone FROM users WHERE id = ?', [$userId]);
    if ($phone === '') {
        return;
    }
    wa_text($phone, 'BulaoJi: ' . $title . "\n" . $message . ($link ? "\n" . url($link) : ''));
}

function wa_booking_link(string $text = ''): string
{
    $n = preg_replace('/\D/', '', (string)setting('contact_whatsapp', ''));
    return 'https://wa.me/' . $n . '?text=' . rawurlencode($text ?: 'Hello, I need a service from BulaoJi. Service: ___, Area: ___');
}

// ====================================================================== 13. training
function training_row(int $techId): array
{
    $r = q_one('SELECT * FROM nf_training WHERE technician_id = ?', [$techId]);
    return $r ?: ['technician_id' => $techId, 'watched' => '[]', 'score' => 0, 'passed' => 0, 'attempts' => 0, 'passed_at' => null];
}

function training_passed(int $techId): bool
{
    return (int)q_val('SELECT passed FROM nf_training WHERE technician_id = ?', [$techId]) === 1;
}

// ====================================================================== 15. cities
function city_for(float $lat, float $lng): ?array
{
    if (!feature_on('cities')) {
        return null;
    }
    $best = null;
    foreach (q("SELECT * FROM nf_cities WHERE status = 'active'")->fetchAll() as $c) {
        $km = distance_km($lat, $lng, (float)$c['lat'], (float)$c['lng']);
        if ($km <= (float)$c['radius_km'] && (!$best || $km < $best['_km'])) {
            $best = $c + ['_km' => $km];
        }
    }
    return $best;
}

/** City override of a category's base/per-km/min fare. */
function city_category(array $category, float $lat, float $lng): array
{
    $city = city_for($lat, $lng);
    if (!$city) {
        return $category;
    }
    $o = q_one('SELECT * FROM nf_city_fares WHERE city_id = ? AND category_id = ?', [$city['id'], $category['id']]);
    $m = max(0.1, (float)$city['multiplier']);
    foreach (['base_fare', 'per_km', 'min_fare'] as $k) {
        $category[$k] = $o && $o[$k] !== null ? (float)$o[$k] : round((float)$category[$k] * $m, 2);
    }
    $category['_city'] = $city['name'];
    $category['_city_id'] = (int)$city['id'];
    return $category;
}

// ====================================================================== 16. earnings
function tech_earnings(int $techId): array
{
    $row = static fn(string $where) => q_one("SELECT COUNT(*) jobs, COALESCE(SUM(final_price),0) gross, COALESCE(SUM(commission),0) fee FROM bookings WHERE technician_id = ? AND status = 'completed' AND $where", [$techId]);
    return [
        'today' => $row('DATE(completed_at) = CURDATE()'),
        'week' => $row('completed_at >= CURDATE() - INTERVAL 6 DAY'),
        'month' => $row("completed_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"),
    ];
}

function tech_target(array $t): int
{
    return (int)($t['daily_target'] ?: setting('nf_target_default', 3000));
}

// ====================================================================== 19. daily report
function daily_report_build(?string $date = null): array
{
    $d = $date ?: date('Y-m-d');
    $v = static fn(string $sql) => q_val($sql, [$d]) ?? 0;
    $stats = [
        'New orders' => (int)$v('SELECT COUNT(*) FROM bookings WHERE DATE(created_at) = ?'),
        'Completed' => (int)$v("SELECT COUNT(*) FROM bookings WHERE status = 'completed' AND DATE(completed_at) = ?"),
        'Cancel' => (int)$v("SELECT COUNT(*) FROM bookings WHERE status = 'cancelled' AND DATE(cancelled_at) = ?"),
        'Expired (no technician found)' => (int)$v("SELECT COUNT(*) FROM bookings WHERE status = 'expired' AND DATE(created_at) = ?"),
        'GMV' => money($v("SELECT COALESCE(SUM(final_price),0) FROM bookings WHERE status = 'completed' AND DATE(completed_at) = ?")),
        'Commission' => money($v("SELECT COALESCE(SUM(commission),0) FROM bookings WHERE status = 'completed' AND DATE(completed_at) = ?")),
        'New customers' => (int)$v("SELECT COUNT(*) FROM users WHERE role = 'customer' AND DATE(created_at) = ?"),
        'New technicians' => (int)$v('SELECT COUNT(*) FROM technicians WHERE DATE(created_at) = ?'),
        'Complaints' => (int)$v('SELECT COUNT(*) FROM complaints WHERE DATE(created_at) = ?'),
        'SOS alerts' => (int)$v('SELECT COUNT(*) FROM sos_alerts WHERE DATE(created_at) = ?'),
    ];
    $top = q("SELECT t.name, COUNT(*) n, SUM(b.final_price) s FROM bookings b JOIN technicians t ON t.id = b.technician_id WHERE b.status = 'completed' AND DATE(b.completed_at) = ? GROUP BY t.id ORDER BY s DESC LIMIT 3", [$d])->fetchAll();
    $text = '📊 BulaoJi daily report: ' . date('d M Y', strtotime($d)) . "\n";
    foreach ($stats as $k => $val) {
        $text .= '• ' . $k . ': ' . $val . "\n";
    }
    if ($top) {
        $text .= "🏆 Top technicians:\n";
        foreach ($top as $i => $t) {
            $text .= ($i + 1) . '. '. $t['name'] . ' (' . $t['n'] . ' jobs, ' . money($t['s']) . ")\n";
        }
    }
    return ['date' => $d, 'stats' => $stats, 'top' => $top, 'text' => $text];
}

function daily_report_send(?string $date = null): array
{
    $r = daily_report_build($date);
    $email = trim((string)setting('nf_report_email', '')) ?: (string)setting('contact_email', '');
    $wa = trim((string)setting('nf_report_whatsapp', ''));
    $sentE = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? send_mail($email, 'BulaoJi daily report ' . date('d M Y', strtotime($r['date'])), '<pre style="font-family:system-ui;font-size:14px">' . e($r['text']) . '</pre>') : false;
    $sentW = $wa !== '' && whatsapp_available() ? wa_text($wa, $r['text']) : false;
    q('INSERT INTO nf_daily_reports (report_date, body, sent_email, sent_whatsapp) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE body = VALUES(body), sent_email = GREATEST(sent_email, VALUES(sent_email)), sent_whatsapp = GREATEST(sent_whatsapp, VALUES(sent_whatsapp))', [$r['date'], $r['text'], $sentE ? 1 : 0, $sentW ? 1 : 0]);
    return ['email' => $sentE, 'whatsapp' => $sentW, 'to_email' => $email, 'to_wa' => $wa];
}

// ====================================================================== 20. attendance
function attendance_ping(int $techId, bool $online): void
{
    if (!feature_on('attendance')) {
        return;
    }
    $open = q_one('SELECT * FROM nf_tech_sessions WHERE technician_id = ? AND ended_at IS NULL AND is_demo = 0 ORDER BY id DESC LIMIT 1', [$techId]);
    if (!$online) {
        if ($open) {
            q('UPDATE nf_tech_sessions SET ended_at = NOW(), last_ping = NOW() WHERE id = ?', [$open['id']]);
        }
        return;
    }
    if ($open && strtotime($open['last_ping']) < time() - 900) {
        q('UPDATE nf_tech_sessions SET ended_at = last_ping WHERE id = ?', [$open['id']]);
        $open = null;
    }
    if ($open) {
        q('UPDATE nf_tech_sessions SET last_ping = NOW() WHERE id = ?', [$open['id']]);
    } else {
        q('INSERT INTO nf_tech_sessions (technician_id, started_at, last_ping) VALUES (?, NOW(), NOW())', [$techId]);
    }
}

/** Online minutes of a technician between two dates (open sessions count until last ping). */
function attendance_minutes(int $techId, string $from, string $to): int
{
    return (int)q_val('SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, GREATEST(started_at, ?), LEAST(COALESCE(ended_at, last_ping), ?))),0) FROM nf_tech_sessions WHERE technician_id = ? AND is_demo = 0 AND started_at < ? AND COALESCE(ended_at, last_ping) > ?', [$from, $to, $techId, $to, $from]);
}

function hours_label(int $min): string
{
    return intdiv($min, 60) . 'h ' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT) . 'm';
}

// ====================================================================== 21. loyalty
function loyalty_add(int $customerId, int $points, string $kind, ?int $bookingId, string $note): bool
{
    if ($points === 0) {
        return false;
    }
    $st = q('INSERT IGNORE INTO nf_loyalty_tx (customer_id, points, kind, booking_id, note) VALUES (?, ?, ?, ?, ?)', [$customerId, $points, $kind, $bookingId, mb_substr($note, 0, 250)]);
    if ($st->rowCount() > 0) {
        q('UPDATE users SET loyalty_points = GREATEST(0, loyalty_points + ?) WHERE id = ?', [$points, $customerId]);
        return true;
    }
    return false;
}

// ====================================================================== 22. fraud
function fraud_flag(string $rule, string $severity, string $subjectType, int $subjectId, ?int $bookingId, string $details): void
{
    if (!feature_on('fraud')) {
        return;
    }
    // one open alert per rule + person per day
    if (q_val("SELECT id FROM nf_fraud_alerts WHERE rule = ? AND subject_type = ? AND subject_id = ? AND created_at > NOW() - INTERVAL 1 DAY AND is_demo = 0", [$rule, $subjectType, $subjectId])) {
        return;
    }
    $name = (string)q_val($subjectType === 'technician' ? 'SELECT name FROM technicians WHERE id = ?' : 'SELECT name FROM users WHERE id = ?', [$subjectId]);
    q('INSERT INTO nf_fraud_alerts (rule, severity, subject_type, subject_id, subject_name, booking_id, details) VALUES (?, ?, ?, ?, ?, ?, ?)', [$rule, $severity, $subjectType, $subjectId, $name, $bookingId, mb_substr($details, 0, 500)]);
    notify_admins('Fraud alert: ' . $name, $details, 'admin/nf-fraud.php');
}

const NF_FRAUD_RULES = [
    'cancel_spree' => 'Repeated cancels', 'fast_complete' => 'Completed too fast', 'pair_repeat' => 'Same customer-technician pair',
    'far_arrived' => '"Arrived" from far away', 'request_flood' => 'Too many requests', 'new_high_price' => 'New account, very high price',
];

// ====================================================================== lifecycle hooks (called from core/booking.php)
/** Extra data on a fresh request: voice, emergency, favourite technician, city, AMC, fraud checks. */
function nf_booking_created(int $id, int $customerId, array $data): void
{
    $sets = [];
    $p = [];
    if (!empty($data['voice']) && feature_on('voice')) {
        $sets[] = 'voice_path = ?';
        $p[] = $data['voice'];
    }
    if (!empty($data['emergency']) && feature_on('emergency')) {
        $fee = max(0, (int)setting('nf_emergency_fee', 300));
        $sets[] = 'is_emergency = 1, emergency_fee = ?, customer_price = customer_price + ?';
        array_push($p, $fee, $fee);
    }
    if (!empty($data['fav']) && feature_on('favourite') && q_val('SELECT 1 FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$customerId, (int)$data['fav']])) {
        $sets[] = 'preferred_technician_id = ?';
        $p[] = (int)$data['fav'];
    }
    $city = city_for((float)$data['lat'], (float)$data['lng']);
    if ($city) {
        $sets[] = 'city_id = ?';
        $p[] = $city['id'];
    }
    if (feature_on('amc') && empty($data['promo']) && ($amc = amc_active_for($customerId, (int)$data['category_id']))) {
        $sets[] = 'amc_sub_id = ?';
        $p[] = $amc['id'];
    }
    if ($sets) {
        $p[] = $id;
        q('UPDATE bookings SET ' . implode(', ', $sets) . ' WHERE id = ?', $p);
    }
    if (!empty($data['fav']) && feature_on('favourite')) {
        $b = q_one('SELECT preferred_technician_id, customer_price FROM bookings WHERE id = ?', [$id]);
        if ($b && $b['preferred_technician_id']) {
            notify('technician', (int)$b['preferred_technician_id'], '❤️ Your customer called you again!', 'Request from a favourite customer, offer ' . money($b['customer_price']) . '. You got it first.', 'technician/index.php', 'request');
        }
    }
    if (feature_on('fraud')) {
        $n = (int)q_val('SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$customerId]);
        if ($n > (int)setting('nf_fraud_requests_hour', 5)) {
            fraud_flag('request_flood', 'low', 'customer', $customerId, $id, 'In 1 hour ' . $n . ' requests.');
        }
        $u = q_one('SELECT created_at FROM users WHERE id = ?', [$customerId]);
        $b = q_one('SELECT customer_price, suggested_price FROM bookings WHERE id = ?', [$id]);
        if ($u && strtotime($u['created_at']) > time() - 86400 && $b && (float)$b['suggested_price'] > 0 && (float)$b['customer_price'] > 3 * (float)$b['suggested_price']) {
            fraud_flag('new_high_price', 'medium', 'customer', $customerId, $id, 'Account made today, price ' . money($b['customer_price']) . ' (suggested ' . money($b['suggested_price']) . ', more than 3x).');
        }
    }
}

/** After a price is agreed: AMC discount. */
function nf_after_assign(int $bookingId): void
{
    $b = q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b || !$b['amc_sub_id'] || $b['promo_id'] || !feature_on('amc')) {
        return;
    }
    $s = q_one('SELECT s.*, p.discount_percent FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id WHERE s.id = ?', [$b['amc_sub_id']]);
    if (!$s) {
        return;
    }
    $price = (float)($b['final_price'] ?? $b['customer_price']);
    $d = (int)floor($price * (float)$s['discount_percent'] / 100);
    q('UPDATE bookings SET discount = ? WHERE id = ?', [$d, $bookingId]);
}

/** After any status change made through booking_set_status(). */
function nf_after_status(array $b, string $status, array $me): void
{
    $id = (int)$b['id'];
    try {
        if ($status === 'completed') {
            $fresh = q_one('SELECT * FROM bookings WHERE id = ?', [$id]);
            if (feature_on('warranty')) {
                q('UPDATE bookings SET warranty_until = NOW() + INTERVAL ? DAY WHERE id = ?', [warranty_days(), $id]);
            }
            if ($fresh['amc_sub_id']) {
                q('UPDATE nf_amc_subs SET visits_used = visits_used + 1 WHERE id = ?', [$fresh['amc_sub_id']]);
            }
            if (feature_on('loyalty')) {
                $pts = (int)floor((float)$fresh['final_price'] / 100) * max(0, (int)setting('nf_points_per_100', 5));
                if ($pts > 0 && loyalty_add((int)$fresh['customer_id'], $pts, 'earn', $id, 'Order #' . $id)) {
                    notify('customer', (int)$fresh['customer_id'], '+' . $pts . ' loyalty points 🪙', 'Order #' . $id . ': points received. Turn points into wallet money.', 'customer/loyalty.php', 'payment');
                }
            }
            if (feature_on('fraud') && $fresh['technician_id']) {
                $mins = $fresh['accepted_at'] ? (time() - strtotime($fresh['accepted_at'])) / 60 : 999;
                if ($mins < (int)setting('nf_fraud_fast_minutes', 5)) {
                    fraud_flag('fast_complete', 'medium', 'technician', (int)$fresh['technician_id'], $id, 'Completed ' . max(0, (int)round($mins)) . ' minutes after accepting the order.');
                }
                $pair = (int)q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND technician_id = ? AND status = 'completed' AND completed_at > NOW() - INTERVAL 7 DAY", [$fresh['customer_id'], $fresh['technician_id']]);
                if ($pair >= (int)setting('nf_fraud_pair_limit', 3) && !feature_on('favourite')) {
                    fraud_flag('pair_repeat', 'high', 'technician', (int)$fresh['technician_id'], $id, 'With the same customer in 7 days: ' . $pair . ' orders.');
                } elseif ($pair >= (int)setting('nf_fraud_pair_limit', 3) + 2) {
                    fraud_flag('pair_repeat', 'medium', 'technician', (int)$fresh['technician_id'], $id, 'With the same customer in 7 days: ' . $pair . ' (could be a favourite, please check).');
                }
            }
        }
        if ($status === 'cancelled' && $me['type'] === 'customer' && feature_on('fraud')) {
            $n = (int)q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'cancelled' AND cancelled_by = 'customer' AND cancelled_at > NOW() - INTERVAL 1 DAY", [$b['customer_id']]);
            if ($n >= (int)setting('nf_fraud_cancel_limit', 3)) {
                fraud_flag('cancel_spree', 'high', 'customer', (int)$b['customer_id'], $id, 'In 24 hours ' . $n . ' orders cancelled.');
            }
        }
        if ($status === 'arrived' && feature_on('fraud') && $b['tech_lat'] !== null && $b['customer_lat'] !== null) {
            $km = distance_km((float)$b['tech_lat'], (float)$b['tech_lng'], (float)$b['customer_lat'], (float)$b['customer_lng']);
            if ($km > 2) {
                fraud_flag('far_arrived', 'medium', 'technician', (int)$b['technician_id'], $id, 'Tapped "Arrived" while ' . round($km, 1) . ' km away from the customer.');
            }
        }
    } catch (Throwable $e) {
        error_log('BulaoJi nf_after_status: ' . $e->getMessage());
    }
}

/** Runs with the 10-minute housekeeping (finance_run). */
function nf_housekeeping(): void
{
    try {
        q('UPDATE nf_tech_sessions SET ended_at = last_ping WHERE ended_at IS NULL AND is_demo = 0 AND last_ping < NOW() - INTERVAL 15 MINUTE');
        q("UPDATE nf_amc_subs SET status = 'expired' WHERE status = 'active' AND ends_at < NOW() AND is_demo = 0");
        foreach (q("SELECT id FROM nf_paylater WHERE status IN ('active','overdue') AND is_demo = 0")->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            paylater_refresh((int)$pid);
        }
        if (feature_on('daily_report') && (int)date('G') >= (int)setting('nf_report_hour', 22) && setting('nf_report_last', '') !== date('Y-m-d')) {
            set_setting('nf_report_last', date('Y-m-d'));
            daily_report_send();
        }
    } catch (Throwable $e) {
        error_log('BulaoJi nf_housekeeping: ' . $e->getMessage());
    }
}

/** Admin sidebar: "All features" switchboard + one link per feature (dimmed when OFF). */
function nf_sidebar_items(): array
{
    $badges = nf_badges();
    $list = nf_list();
    $on = count(array_filter(array_keys($list), 'feature_on'));
    $items = ['features' => ['fa-toggle-on', 'All features (on/off) · ' . $on . '/' . count($list), 'admin/features.php', 0]];
    foreach ($list as $k => $f) {
        $items['nf-' . $k] = [!empty($f['brand']) ? 'fa-brands ' . $f['icon'] : $f['icon'], $f['title'], $f['page'], $badges[$k] ?? 0, !feature_on($k)];
    }
    return $items;
}

/** Saves posted numeric/text settings of a feature page. $keys: setting => 'int'|'float'|'text'|'email'|'phone'|'bool' */
function nf_save_settings(array $keys): void
{
    foreach ($keys as $k => $type) {
        $v = input($k);
        if ($type === 'bool') {
            $v = input($k) === '1' ? '1' : '0';
        } elseif ($type === 'int') {
            $v = (string)max(0, (int)$v);
        } elseif ($type === 'float') {
            $v = (string)max(0, (float)$v);
        } elseif ($type === 'email') {
            $v = filter_var($v, FILTER_VALIDATE_EMAIL) ? strtolower($v) : '';
        } elseif ($type === 'phone') {
            $v = normalize_phone($v);
        } else {
            $v = mb_substr($v, 0, 300);
        }
        set_setting($k, $v);
    }
    flash('ok', 'Settings saved.');
}

/** Small settings form used on feature pages. $fields: key => [label, type, hint] */
function nf_settings_form(array $fields): string
{
    $h = '<form method="post" class="grid gap-3 md:grid-cols-3">' . csrf_field() . '<input type="hidden" name="action" value="settings">';
    foreach ($fields as $k => [$label, $type, $hint]) {
        if ($type === 'bool') {
            $h .= '<label class="flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm font-bold"><input type="checkbox" name="' . e($k) . '" value="1" ' . (setting($k, '0') === '1' ? 'checked' : '') . '> ' . e($label) . '</label>';
            continue;
        }
        $h .= '<div><label class="label">' . e($label) . '</label><input class="field" name="' . e($k) . '" value="' . e(setting($k, '')) . '"' . ($type === 'email' ? ' type="email"' : '') . '>' . ($hint ? '<p class="mt-1 text-xs text-slate-500">' . e($hint) . '</p>' : '') . '</div>';
    }
    return $h . '<div class="flex items-end"><button class="btn btn-dark">Settings save</button></div></form>';
}

function nf_name($row, string $col = 'name'): string
{
    $n = $row[$col] ?? null;
    if (!$n && !empty($row['demo_name'])) {
        $n = $row['demo_name'];
    }
    return e($n ?: '—') . nf_demo_badge($row);
}

/** Live festival offers for the customer home banner. */
function festival_banners(): array
{
    if (!feature_on('festival')) {
        return [];
    }
    return q("SELECT code, title, festival, banner_color, ends_at FROM promo_codes WHERE festival IS NOT NULL AND status = 'active' AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) AND (usage_limit IS NULL OR used_count < usage_limit) ORDER BY ends_at LIMIT 3")->fetchAll();
}

/** Full class strings so the Tailwind build keeps them. */
const NF_BANNER_CLASSES = [
    'emerald' => 'from-emerald-600 to-emerald-800', 'amber' => 'from-amber-500 to-orange-600', 'sky' => 'from-sky-500 to-indigo-600',
    'rose' => 'from-rose-500 to-pink-700', 'violet' => 'from-violet-500 to-purple-700',
];

/** Quick links for the customer / technician app (only features that are ON). */
function nf_app_links(string $role): array
{
    $l = [];
    if ($role === 'customer') {
        if (feature_on('amc')) $l[] = ['fa-file-contract', 'Monthly packages', 'customer/amc.php'];
        if (feature_on('favourite')) $l[] = ['fa-heart', 'My favourites', 'customer/favourites.php'];
        if (feature_on('loyalty')) $l[] = ['fa-coins', 'Loyalty points', 'customer/loyalty.php'];
        if (feature_on('paylater')) $l[] = ['fa-calendar-days', 'My installments', 'customer/paylater.php'];
    } else {
        if (feature_on('earnings') || feature_on('attendance')) $l[] = ['fa-chart-line', 'My earnings', 'technician/earnings.php'];
        if (feature_on('parts')) $l[] = ['fa-gears', 'Spare parts', 'technician/parts.php'];
        if (feature_on('training')) $l[] = ['fa-graduation-cap', 'Training', 'technician/training.php'];
    }
    return $l;
}
