<?php
/**
 * Database schema for BulaoJi. Safe to run many times: it only creates what is missing
 * and keeps all existing data (users, technicians, bookings, chat ...).
 */

function bj_auto_migrate(bool $force = false): void
{
    if (!$force) {
        try {
            $v = (int)q_val("SELECT setting_value FROM settings WHERE setting_key = 'schema_version'");
            if ($v >= BJ_SCHEMA_VERSION) {
                return;
            }
        } catch (Throwable $e) {
            // settings table missing: fresh install, continue.
        }
    }
    $lock = @fopen(BJ_ROOT . '/storage/migrate.lock', 'c');
    if ($lock) {
        flock($lock, LOCK_EX);
    }
    try {
        bj_run_migrations();
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function bj_has_column(string $table, string $column): bool
{
    return (bool)q_val(
        'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    );
}

function bj_add_column(string $table, string $column, string $definition): void
{
    if (!bj_has_column($table, $column)) {
        db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function bj_has_index(string $table, string $index): bool
{
    return (bool)q_val(
        'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
        [$table, $index]
    );
}

function bj_run_migrations(): void
{
    $pdo = db();
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NULL
        ) $engine",
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(190) DEFAULT NULL,
            phone VARCHAR(30) NOT NULL,
            password VARCHAR(255) NOT NULL,
            role VARCHAR(30) NOT NULL DEFAULT 'customer',
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_users_phone (phone),
            UNIQUE KEY uq_users_email (email),
            KEY idx_users_role_status (role, status)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS categories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            icon VARCHAR(100) DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active',
            UNIQUE KEY uq_categories_name (name)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS technicians (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) NOT NULL,
            category_id INT UNSIGNED DEFAULT NULL,
            cnic VARCHAR(40) DEFAULT NULL,
            experience VARCHAR(100) DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'pending',
            is_online TINYINT(1) NOT NULL DEFAULT 0,
            current_lat DECIMAL(10,7) DEFAULT NULL,
            current_lng DECIMAL(10,7) DEFAULT NULL,
            total_earnings DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            rating DECIMAL(3,2) NOT NULL DEFAULT 0.00,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_technicians_phone (phone),
            KEY idx_technicians_category_status (category_id, status),
            KEY idx_technicians_online (is_online)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS bookings (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED DEFAULT NULL,
            category_id INT UNSIGNED NOT NULL,
            problem_details TEXT NOT NULL,
            customer_address VARCHAR(500) NOT NULL,
            customer_lat DECIMAL(10,7) DEFAULT NULL,
            customer_lng DECIMAL(10,7) DEFAULT NULL,
            customer_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            technician_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            status VARCHAR(30) NOT NULL DEFAULT 'searching',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            scheduled_at DATETIME DEFAULT NULL,
            customer_image_path VARCHAR(255) DEFAULT NULL,
            KEY idx_bookings_customer (customer_id, created_at),
            KEY idx_bookings_technician (technician_id, status),
            KEY idx_bookings_status_created (status, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS booking_offers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NOT NULL,
            tech_price DECIMAL(12,2) NOT NULL,
            customer_counter DECIMAL(12,2) DEFAULT NULL,
            last_by VARCHAR(20) NOT NULL DEFAULT 'technician',
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            distance_km DECIMAL(8,2) DEFAULT NULL,
            eta_min INT UNSIGNED DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_offer (booking_id, technician_id),
            KEY idx_offer_tech (technician_id, status)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS booking_declines (
            booking_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (booking_id, technician_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS reviews (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            customer_id INT UNSIGNED NOT NULL,
            technician_id INT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            comment TEXT DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_reviews_booking (booking_id),
            KEY idx_reviews_technician (technician_id, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS chat (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            sender_id INT UNSIGNED NOT NULL,
            receiver_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NOT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_chat_booking_created (booking_id, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS calls (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            caller_type VARCHAR(20) NOT NULL,
            caller_id INT UNSIGNED NOT NULL,
            callee_type VARCHAR(20) NOT NULL,
            callee_id INT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'ringing',
            offer_sdp MEDIUMTEXT NULL,
            answer_sdp MEDIUMTEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_calls_callee (callee_type, callee_id, status),
            KEY idx_calls_booking (booking_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS notifications (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            title VARCHAR(190) NOT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_notifications_user_read (user_id, is_read, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS push_tokens (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_type VARCHAR(20) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            token VARCHAR(512) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_push_token (token(255)),
            KEY idx_push_user (user_type, user_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS complaints (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NULL,
            user_role VARCHAR(30) NOT NULL DEFAULT 'guest',
            issue_type VARCHAR(120) NOT NULL,
            message TEXT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'open',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_complaints_status_created (status, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS contact_messages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            email VARCHAR(190) DEFAULT NULL,
            subject VARCHAR(190) DEFAULT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS donations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            email VARCHAR(190) DEFAULT NULL,
            amount DECIMAL(12,2) NOT NULL,
            method VARCHAR(60) NOT NULL,
            reference VARCHAR(120) DEFAULT NULL,
            proof_path VARCHAR(255) DEFAULT NULL,
            message TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_donations_status (status)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS cms_pages (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(120) NOT NULL,
            title VARCHAR(190) NOT NULL,
            content MEDIUMTEXT NULL,
            meta_description VARCHAR(300) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'published',
            show_in_menu TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_cms_slug (slug)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS blog_posts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(160) NOT NULL,
            title VARCHAR(190) NOT NULL,
            excerpt VARCHAR(400) DEFAULT NULL,
            content MEDIUMTEXT NULL,
            cover_image VARCHAR(255) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            published_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_blog_slug (slug),
            KEY idx_blog_status (status, published_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS home_sections (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(30) NOT NULL,
            title VARCHAR(190) DEFAULT NULL,
            subtitle VARCHAR(500) DEFAULT NULL,
            body MEDIUMTEXT NULL,
            image VARCHAR(255) DEFAULT NULL,
            button_text VARCHAR(80) DEFAULT NULL,
            button_link VARCHAR(255) DEFAULT NULL,
            items MEDIUMTEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $engine",
        "CREATE TABLE IF NOT EXISTS technician_documents (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            doc_type VARCHAR(40) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_docs_tech (technician_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS fee_ledger (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED DEFAULT NULL,
            payment_id INT UNSIGNED DEFAULT NULL,
            type VARCHAR(20) NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            ledger_date DATE NOT NULL,
            note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_ledger_booking (booking_id, type),
            KEY idx_ledger_tech_date (technician_id, ledger_date)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS fee_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            method VARCHAR(60) NOT NULL,
            reference VARCHAR(120) DEFAULT NULL,
            proof_path VARCHAR(255) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) DEFAULT NULL,
            reviewed_by INT UNSIGNED DEFAULT NULL,
            reviewed_at DATETIME DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_payments_status (status),
            KEY idx_payments_tech (technician_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(64) NOT NULL,
            identifier VARCHAR(120) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_attempts (ip, created_at),
            KEY idx_attempts_id (identifier, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS promotions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(190) NOT NULL,
            image VARCHAR(255) DEFAULT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'active'
        ) $engine",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }

    // ---- columns added in v2 (existing databases get them here) ----
    bj_add_column('users', 'avatar', 'VARCHAR(255) NULL');
    bj_add_column('categories', 'base_fare', 'DECIMAL(10,2) NOT NULL DEFAULT 300');
    bj_add_column('categories', 'per_km', 'DECIMAL(10,2) NOT NULL DEFAULT 40');
    bj_add_column('categories', 'min_fare', 'DECIMAL(10,2) NOT NULL DEFAULT 300');
    bj_add_column('categories', 'sort_order', 'INT NOT NULL DEFAULT 0');
    bj_add_column('categories', 'description', 'VARCHAR(255) NULL');

    bj_add_column('technicians', 'email', 'VARCHAR(190) NULL');
    bj_add_column('technicians', 'avatar', 'VARCHAR(255) NULL');
    bj_add_column('technicians', 'city', 'VARCHAR(100) NULL');
    bj_add_column('technicians', 'suspended_reason', 'VARCHAR(255) NULL');
    bj_add_column('technicians', 'fee_suspended', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('technicians', 'last_seen_at', 'DATETIME NULL');
    bj_add_column('technicians', 'rating_count', 'INT UNSIGNED NOT NULL DEFAULT 0');
    bj_add_column('technicians', 'verified_at', 'DATETIME NULL');
    bj_add_column('technicians', 'admin_note', 'VARCHAR(255) NULL');

    bj_add_column('bookings', 'suggested_price', 'DECIMAL(12,2) NULL');
    bj_add_column('bookings', 'final_price', 'DECIMAL(12,2) NULL');
    bj_add_column('bookings', 'commission', 'DECIMAL(12,2) NULL');
    bj_add_column('bookings', 'distance_km', 'DECIMAL(8,2) NULL');
    bj_add_column('bookings', 'customer_live_lat', 'DECIMAL(10,7) NULL');
    bj_add_column('bookings', 'customer_live_lng', 'DECIMAL(10,7) NULL');
    bj_add_column('bookings', 'accepted_at', 'DATETIME NULL');
    bj_add_column('bookings', 'arrived_at', 'DATETIME NULL');
    bj_add_column('bookings', 'started_at', 'DATETIME NULL');
    bj_add_column('bookings', 'completed_at', 'DATETIME NULL');
    bj_add_column('bookings', 'cancelled_at', 'DATETIME NULL');
    bj_add_column('bookings', 'cancelled_by', 'VARCHAR(20) NULL');
    bj_add_column('bookings', 'cancel_reason', 'VARCHAR(255) NULL');
    bj_add_column('bookings', 'chat_locked', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'expires_at', 'DATETIME NULL');
    bj_add_column('bookings', 'updated_at', 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

    bj_add_column('chat', 'sender_type', "VARCHAR(20) NOT NULL DEFAULT 'customer'");
    bj_add_column('chat', 'receiver_type', "VARCHAR(20) NOT NULL DEFAULT 'technician'");

    bj_add_column('notifications', 'user_type', "VARCHAR(20) NOT NULL DEFAULT 'customer'");
    bj_add_column('notifications', 'link', 'VARCHAR(255) NULL');
    bj_add_column('notifications', 'type', "VARCHAR(30) NOT NULL DEFAULT 'general'");
    if (!bj_has_index('notifications', 'idx_notif_owner')) {
        $pdo->exec('ALTER TABLE notifications ADD KEY idx_notif_owner (user_type, user_id, id)');
    }

    bj_add_column('complaints', 'name', 'VARCHAR(150) NULL');
    bj_add_column('complaints', 'phone', 'VARCHAR(30) NULL');
    bj_add_column('complaints', 'email', 'VARCHAR(190) NULL');
    bj_add_column('complaints', 'booking_id', 'INT UNSIGNED NULL');
    bj_add_column('complaints', 'admin_reply', 'TEXT NULL');
    // guests can file complaints now
    $pdo->exec("ALTER TABLE complaints MODIFY user_id INT UNSIGNED NULL");
    $pdo->exec("ALTER TABLE complaints MODIFY user_role VARCHAR(30) NOT NULL DEFAULT 'guest'");

    bj_migrate_v3($pdo, $engine);
    bj_seed();
    bj_seed_v3();
    bj_migrate_v4($pdo, $engine);
    bj_seed_v4();
    q("INSERT INTO settings (setting_key, setting_value) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)", [(string)BJ_SCHEMA_VERSION]);
}

function bj_seed(): void
{
    $defaults = [
        'site_name' => 'BulaoJi',
        'tagline' => 'Har service, aik tap par',
        'contact_phone' => '0300-0000000',
        'contact_whatsapp' => '923000000000',
        'contact_email' => 'support@bulaoji.com',
        'contact_address' => 'Karachi, Pakistan',
        'commission_percent' => '10',
        'search_radius_km' => '15',
        'min_offer_percent' => '70',
        'request_expiry_minutes' => '30',
        'fee_check_hour' => '9',
        'avg_speed_kmh' => '25',
        'fee_payment_accounts' => "JazzCash: 0300-0000000 (BulaoJi)\nEasypaisa: 0300-0000000 (BulaoJi)\nBank: Meezan Bank, A/C 0000000000, Title: BulaoJi",
        'donation_text' => 'Aap ki donation se hum mustahiq logon ke liye muft repair services aur technicians ki training karte hain.',
        'donation_accounts' => "JazzCash: 0300-0000000\nEasypaisa: 0300-0000000\nBank: Meezan Bank, A/C 0000000000, Title: BulaoJi Foundation",
        'footer_text' => 'BulaoJi: mechanic, electrician, plumber aur har service aap ke darwaze par.',
        'facebook_url' => '',
        'instagram_url' => '',
    ];
    $ins = db()->prepare('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $ins->execute([$k, $v]);
    }

    $cats = [
        ['Car Puncture & Tyre', 'fa-solid fa-car-burst', 300, 40, 300],
        ['Car Mechanic', 'fa-solid fa-car', 500, 50, 500],
        ['Bike Mechanic', 'fa-solid fa-motorcycle', 200, 30, 200],
        ['Electrician', 'fa-solid fa-bolt', 400, 40, 400],
        ['Plumber', 'fa-solid fa-wrench', 400, 40, 400],
        ['AC Service', 'fa-solid fa-snowflake', 1500, 50, 1500],
        ['Battery Jump Start', 'fa-solid fa-car-battery', 500, 40, 500],
        ['Cleaning', 'fa-solid fa-broom', 1000, 30, 1000],
    ];
    if ((int)q_val('SELECT COUNT(*) FROM categories') === 0) {
        $st = db()->prepare("INSERT INTO categories (name, icon, base_fare, per_km, min_fare, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
        foreach ($cats as $i => $c) {
            $st->execute([$c[0], $c[1], $c[2], $c[3], $c[4], $i]);
        }
    }

    if ((int)q_val('SELECT COUNT(*) FROM cms_pages') === 0) {
        $pages = [
            ['about', 'About BulaoJi', '<h2>Hum kaun hain?</h2><p>BulaoJi Pakistan ka aasaan service app hai. Gaari puncture ho, bijli ka masla ho ya pani ki leakage, BulaoJi par request daalein aur qareeb ka verified technician minton mein aap tak pohanch jata hai.</p><h2>Hamara mission</h2><p>Har ghar aur har gaari ke liye bharosemand, saste aur tez technician. Technicians ke liye izzat ki rozi aur barabar ka mauqa.</p><ul><li>Verified technicians (CNIC check)</li><li>Apni qeemat khud tay karein</li><li>Live tracking aur in-app chat/call</li></ul>', 1],
            ['privacy', 'Privacy Policy', '<p>Hum aap ka naam, phone number aur location sirf service dene ke liye istemal karte hain. Location sirf active order ke dauran share hoti hai. Hum aap ka data kisi teesri party ko nahi bechte.</p>', 0],
            ['terms', 'Terms & Conditions', '<p>BulaoJi customers aur technicians ko milata hai. Qeemat dono ki marzi se tay hoti hai. Technicians platform fee rozana ada karne ke paband hain, warna account suspend ho sakta hai.</p>', 0],
        ];
        $st = db()->prepare('INSERT INTO cms_pages (slug, title, content, show_in_menu) VALUES (?, ?, ?, ?)');
        foreach ($pages as $p) {
            $st->execute($p);
        }
    }

    if ((int)q_val('SELECT COUNT(*) FROM home_sections') === 0) {
        $sections = [
            ['hero', 'Gaari puncture? Bijli ka masla? BulaoJi!', 'Request daalein, apni qeemat batayein aur qareeb ka verified technician minton mein aap ke paas.', null, 'Service mangwayein', 'customer/request.php',
                json_encode([['title' => 'Technician banein', 'link' => 'technician/register.php']])],
            ['services', 'Hamari services', 'Jo chahiye, aik tap par', null, null, null, null],
            ['steps', 'Kaise kaam karta hai?', 'Sirf 3 aasaan steps', null, null, null, json_encode([
                ['icon' => 'fa-solid fa-location-dot', 'title' => 'Request daalein', 'text' => 'Service chunein, masla likhein, location confirm karein.'],
                ['icon' => 'fa-solid fa-handshake', 'title' => 'Qeemat tay karein', 'text' => 'System qeemat suggest karta hai, technician offer karte hain, aap behtareen chunein.'],
                ['icon' => 'fa-solid fa-route', 'title' => 'Live track karein', 'text' => 'Technician ko map par aata dekhein, chat ya call karein.'],
            ])],
            ['features', 'BulaoJi kyun?', null, null, null, null, json_encode([
                ['icon' => 'fa-solid fa-shield-halved', 'title' => 'Verified technicians', 'text' => 'Har technician ka CNIC aur documents check hote hain.'],
                ['icon' => 'fa-solid fa-tags', 'title' => 'Apni qeemat', 'text' => 'inDrive ki tarah bargain karein, koi chhupa charge nahi.'],
                ['icon' => 'fa-solid fa-bolt', 'title' => 'Tez service', 'text' => 'Qareeb ka technician, kam intezar.'],
                ['icon' => 'fa-solid fa-headset', 'title' => '24/7 support', 'text' => 'Koi masla ho to complaint ya call karein.'],
            ])],
            ['stats', null, null, null, null, null, json_encode([
                ['value' => '500+', 'label' => 'Technicians'],
                ['value' => '10k+', 'label' => 'Orders'],
                ['value' => '4.8★', 'label' => 'Rating'],
                ['value' => '15 min', 'label' => 'Avg. arrival'],
            ])],
            ['cta', 'Technician hain? BulaoJi ke saath kamayein', 'Apne waqt par kaam karein, rozana kamai. Documents upload karein aur 24 ghante mein approve ho jayein.', null, 'Abhi register karein', 'technician/register.php', null],
            ['testimonials', 'Customers kya kehte hain', null, null, null, null, json_encode([
                ['name' => 'Ahmed, Karachi', 'text' => 'Raat 11 baje gaari puncture hui, 15 minute mein technician aa gaya. Zabardast!'],
                ['name' => 'Sana, Lahore', 'text' => 'Electrician ne apni qeemat se bhi kam par kaam kiya. Bahut aasaan app.'],
            ])],
        ];
        $st = db()->prepare('INSERT INTO home_sections (type, title, subtitle, body, button_text, button_link, items, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($sections as $i => $s) {
            $st->execute([$s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], ($i + 1) * 10]);
        }
    }

    if ((int)q_val('SELECT COUNT(*) FROM blog_posts') === 0) {
        q("INSERT INTO blog_posts (slug, title, excerpt, content, status, published_at) VALUES (?, ?, ?, ?, 'published', NOW())", [
            'gaari-puncture-ho-jaye-to-kya-karein',
            'Gaari puncture ho jaye to kya karein?',
            'Sarak par puncture ho jaye to ghabrayein nahi. Ye 5 aasaan steps follow karein.',
            '<p>1. Gaari ko mehfooz jagah side par rokein aur hazard lights on karein.</p><p>2. BulaoJi app kholein aur <b>Car Puncture</b> chunein.</p><p>3. Apni location confirm karein aur qeemat batayein.</p><p>4. Technician ka offer accept karein aur map par usay aata dekhein.</p><p>5. Kaam ke baad rating zaroor dein.</p>',
        ]);
    }
}

/** v3: payments + wallets, promo/referral, OTP, SOS, plans, photos, levels, scheduling, surge, routing. */
function bj_migrate_v3(PDO $pdo, string $engine): void
{
    $tables = [
        // money moved through a payment gateway (Safepay / JazzCash / Easypaisa / demo)
        "CREATE TABLE IF NOT EXISTS online_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            ref VARCHAR(40) NOT NULL,
            purpose VARCHAR(20) NOT NULL,
            owner_type VARCHAR(20) NOT NULL,
            owner_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NULL,
            plan_id INT UNSIGNED NULL,
            amount DECIMAL(12,2) NOT NULL,
            gateway VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'initiated',
            gateway_ref VARCHAR(190) NULL,
            message VARCHAR(255) NULL,
            raw TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL,
            UNIQUE KEY uq_op_ref (ref),
            KEY idx_op_owner (owner_type, owner_id),
            KEY idx_op_status (status)
        ) $engine",
        // customer + technician wallets (credit positive, debit negative)
        "CREATE TABLE IF NOT EXISTS wallet_tx (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            owner_type VARCHAR(20) NOT NULL,
            owner_id INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            kind VARCHAR(30) NOT NULL,
            booking_id INT UNSIGNED NULL,
            payment_id INT UNSIGNED NULL,
            note VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_wallet_owner (owner_type, owner_id, id),
            UNIQUE KEY uq_wallet_once (owner_type, owner_id, kind, booking_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS payout_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            account VARCHAR(255) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reviewed_at DATETIME NULL,
            KEY idx_payout_status (status)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS promo_codes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) NOT NULL,
            title VARCHAR(150) NULL,
            discount_type VARCHAR(10) NOT NULL DEFAULT 'flat',
            discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
            max_discount DECIMAL(10,2) NULL,
            min_order DECIMAL(10,2) NOT NULL DEFAULT 0,
            category_id INT UNSIGNED NULL,
            new_users_only TINYINT(1) NOT NULL DEFAULT 0,
            usage_limit INT UNSIGNED NULL,
            per_user_limit INT UNSIGNED NOT NULL DEFAULT 1,
            used_count INT UNSIGNED NOT NULL DEFAULT 0,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_promo_code (code)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS promo_redemptions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            promo_id INT UNSIGNED NOT NULL,
            customer_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NOT NULL,
            discount DECIMAL(10,2) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_promo_booking (booking_id),
            KEY idx_promo_user (promo_id, customer_id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS otp_codes (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            phone VARCHAR(30) NOT NULL,
            purpose VARCHAR(20) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            channel VARCHAR(20) NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            used TINYINT(1) NOT NULL DEFAULT 0,
            ip VARCHAR(64) NULL,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_otp_phone (phone, purpose, id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS sos_alerts (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_type VARCHAR(20) NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NULL,
            lat DECIMAL(10,7) NULL,
            lng DECIMAL(10,7) NULL,
            message VARCHAR(500) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            admin_note VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            resolved_at DATETIME NULL,
            KEY idx_sos_status (status, id)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS plans (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            days INT UNSIGNED NOT NULL DEFAULT 30,
            commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
            description VARCHAR(500) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active'
        ) $engine",
        "CREATE TABLE IF NOT EXISTS tech_subscriptions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            plan_id INT UNSIGNED NOT NULL,
            starts_at DATETIME NOT NULL,
            ends_at DATETIME NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            commission_percent DECIMAL(5,2) NOT NULL,
            paid_via VARCHAR(30) NOT NULL,
            payment_id INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_sub_tech (technician_id, ends_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS booking_photos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            booking_id INT UNSIGNED NOT NULL,
            kind VARCHAR(10) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_photos_booking (booking_id, kind)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS tech_cancellations (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            technician_id INT UNSIGNED NOT NULL,
            booking_id INT UNSIGNED NOT NULL,
            reason VARCHAR(255) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_tc_tech (technician_id, created_at)
        ) $engine",
        "CREATE TABLE IF NOT EXISTS cache_kv (
            k VARCHAR(190) NOT NULL PRIMARY KEY,
            v MEDIUMTEXT NULL,
            expires_at INT UNSIGNED NOT NULL
        ) $engine",
    ];
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }

    bj_add_column('users', 'referral_code', 'VARCHAR(20) NULL');
    bj_add_column('users', 'referred_by', 'INT UNSIGNED NULL');
    bj_add_column('users', 'referral_rewarded', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('users', 'emergency_contact', 'VARCHAR(30) NULL');
    bj_add_column('users', 'lang', "VARCHAR(5) NOT NULL DEFAULT 'roman'");
    bj_add_column('users', 'phone_verified_at', 'DATETIME NULL');
    if (!bj_has_index('users', 'uq_users_ref')) {
        $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_ref (referral_code)');
    }

    bj_add_column('technicians', 'referral_code', 'VARCHAR(20) NULL');
    bj_add_column('technicians', 'referred_by', 'INT UNSIGNED NULL');
    bj_add_column('technicians', 'referral_rewarded', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('technicians', 'level', "VARCHAR(10) NOT NULL DEFAULT 'bronze'");
    bj_add_column('technicians', 'jobs_done', 'INT UNSIGNED NOT NULL DEFAULT 0');
    bj_add_column('technicians', 'warning_note', 'VARCHAR(255) NULL');
    bj_add_column('technicians', 'emergency_contact', 'VARCHAR(30) NULL');
    bj_add_column('technicians', 'lang', "VARCHAR(5) NOT NULL DEFAULT 'roman'");
    bj_add_column('technicians', 'payout_account', 'VARCHAR(255) NULL');
    if (!bj_has_index('technicians', 'uq_tech_ref')) {
        $pdo->exec('ALTER TABLE technicians ADD UNIQUE KEY uq_tech_ref (referral_code)');
    }

    bj_add_column('bookings', 'surge_multiplier', 'DECIMAL(4,2) NOT NULL DEFAULT 1.00');
    bj_add_column('bookings', 'surge_reason', 'VARCHAR(60) NULL');
    bj_add_column('bookings', 'promo_id', 'INT UNSIGNED NULL');
    bj_add_column('bookings', 'discount', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'wallet_used', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'online_paid', 'DECIMAL(12,2) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'payment_method', "VARCHAR(20) NOT NULL DEFAULT 'cash'");
    bj_add_column('bookings', 'settled', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'reminder_sent', 'TINYINT(1) NOT NULL DEFAULT 0');
    bj_add_column('bookings', 'route_km', 'DECIMAL(8,2) NULL');
    bj_add_column('bookings', 'route_eta_min', 'INT UNSIGNED NULL');
    bj_add_column('bookings', 'route_polyline', 'TEXT NULL');
    bj_add_column('bookings', 'route_checked_at', 'DATETIME NULL');
    if (!bj_has_index('bookings', 'idx_bookings_scheduled')) {
        $pdo->exec('ALTER TABLE bookings ADD KEY idx_bookings_scheduled (status, scheduled_at)');
    }
    bj_add_column('fee_payments', 'online_payment_id', 'INT UNSIGNED NULL');
}

function bj_seed_v3(): void
{
    $defaults = [
        // payments
        'pay_online_enabled' => '1', 'pay_wallet_enabled' => '1', 'payments_demo' => '0',
        'safepay_enabled' => '0', 'safepay_env' => 'sandbox',
        'jazzcash_enabled' => '0', 'jazzcash_env' => 'sandbox',
        'easypaisa_enabled' => '0', 'easypaisa_env' => 'sandbox',
        'min_topup' => '100', 'min_payout' => '500',
        // otp
        'otp_login_enabled' => '0', 'otp_signup_required' => '0', 'otp_channel' => 'sms', 'sms_provider' => 'none', 'whatsapp_provider' => 'none',
        // masking
        'mask_numbers' => '0',
        // surge
        'surge_enabled' => '1', 'surge_night_start' => '23', 'surge_night_end' => '6', 'surge_night_multiplier' => '1.2',
        'surge_rain_on' => '0', 'surge_rain_multiplier' => '1.5', 'surge_rain_auto' => '0', 'surge_max' => '1.5',
        // scheduling
        'schedule_enabled' => '1', 'schedule_max_days' => '7', 'schedule_min_minutes' => '60', 'schedule_start_before_min' => '45',
        // photos
        'photos_required' => '1',
        // levels + auto block
        'levels_enabled' => '1', 'level_silver_jobs' => '20', 'level_silver_rating' => '4.2', 'level_gold_jobs' => '75', 'level_gold_rating' => '4.6',
        'level_delay_silver' => '15', 'level_delay_bronze' => '30',
        'autoblock_enabled' => '1', 'autoblock_min_rating' => '3.5', 'autoblock_min_reviews' => '10', 'autoblock_warn_rating' => '3.9',
        'autoblock_cancel_limit' => '5', 'autoblock_cancel_days' => '7',
        // referral
        'referral_enabled' => '1', 'referral_bonus_referrer' => '100', 'referral_bonus_new' => '100', 'tech_referral_bonus' => '300', 'tech_referral_jobs' => '5',
        // maps
        'routing_provider' => 'osrm',
        // sos
        'sos_enabled' => '1', 'sos_helpline' => '15',
        // language
        'urdu_enabled' => '1',
    ];
    $ins = db()->prepare('INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $ins->execute([$k, $v]);
    }

    if ((int)q_val('SELECT COUNT(*) FROM plans') === 0) {
        $st = db()->prepare("INSERT INTO plans (name, price, days, commission_percent, description, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
        $st->execute(['Basic (no plan)', 0, 0, 10, 'Default: har order par normal commission.', 0]);
        q("UPDATE plans SET status = 'hidden' WHERE price = 0");
        $st->execute(['Silver Monthly', 1500, 30, 5, '30 din tak sirf 5% commission.', 1]);
        $st->execute(['Gold Monthly', 3000, 30, 0, '30 din tak 0% commission. Jitna kamayein, sab aap ka.', 2]);
    }

    $pages = [
        ['refund-policy', 'Refund Policy', '<h2>Refund policy</h2><p>BulaoJi customers aur technicians ko milane wala platform hai. Ye policy un payments par lagu hoti hai jo app ke andar <b>online</b> (Safepay, JazzCash, Easypaisa ya BulaoJi wallet) ki gayi hain.</p><h3>Kab refund milta hai?</h3><ul><li>Order shuru hone se pehle cancel ho jaye (customer, technician ya admin ki taraf se): poori online raqam refund.</li><li>Technician na aaye ya order admin ki taraf se cancel ho: poori raqam refund.</li><li>Kaam theek na hua ho aur complaint 7 din ke andar darj ki gayi ho: jaanch ke baad poora ya kuch hissa refund, ya muft dobara visit.</li><li>Ghalti se do dafa payment ho jaye: zyada wali raqam refund.</li></ul><h3>Refund kaise milta hai?</h3><p>Refund pehle aap ke <b>BulaoJi wallet</b> mein foran aa jata hai. Agar aap raqam apne bank / JazzCash / Easypaisa account mein wapas chahte hain to Complaint page se darkhwast karein. Ye refund <b>7 se 10 working days</b> mein usi tareeqe se wapas bheja jata hai jis se payment hui thi.</p><h3>Kab refund nahi milta?</h3><ul><li>Cash payment jo seedha technician ko di gayi (us ka faisla complaint ke zariye hota hai).</li><li>Kaam mukammal hone ke 7 din baad ki complaints.</li><li>Promo / referral bonus ki raqam cash mein wapas nahi hoti.</li></ul><h3>Rabta</h3><p>Refund ke liye Complaint page istemal karein ya support se rabta karein. Contact page par hamara phone aur email maujood hai.</p>', 0],
        ['cancellation-policy', 'Cancellation Policy', '<h2>Cancellation policy</h2><h3>Customer</h3><ul><li>Technician ke accept karne se pehle request kabhi bhi muft cancel ho sakti hai.</li><li>Technician ke accept karne ke baad, kaam shuru hone se pehle bhi cancel ho sakta hai. Online payment ho chuki ho to woh wallet mein wapas aa jati hai.</li><li>Kaam shuru hone ke baad order cancel nahi hota. Koi masla ho to Complaint darj karein.</li><li>Scheduled (pehle se book) order waqt se pehle kabhi bhi cancel ho sakta hai.</li></ul><h3>Technician</h3><ul><li>Technician order chhor de to request dobara doosre technicians ko chali jati hai.</li><li>Baar baar cancel karne par (masalan 7 din mein 5 dafa) account khud suspend ho sakta hai.</li></ul><h3>Refund</h3><p>Cancel hone par online payment ka refund hamari Refund Policy ke mutabiq hota hai.</p>', 0],
    ];
    $st = db()->prepare('INSERT IGNORE INTO cms_pages (slug, title, content, show_in_menu) VALUES (?, ?, ?, ?)');
    foreach ($pages as $p) {
        $st->execute($p);
    }
    // v13: privacy policy for Play Store (background location, account deletion)
    q("UPDATE cms_pages SET content = ? WHERE slug = 'privacy' AND content NOT LIKE '%delete-account.php%'", [
        '<h2>BulaoJi Privacy Policy</h2><p>Apps: BulaoJi, BulaoJi Partner. Website: bulaoji.hanzalaarain.online</p><h3>What we collect</h3><p>Name, phone number, optional email; job address and problem details; photos you upload (problem photos, before/after job photos, payment proof); for technicians, CNIC number, CNIC pictures, selfie, certificates and payout account; chat messages; ratings, reviews and complaints; wallet, payment and platform-fee records; an optional emergency contact; a notification token for your device.</p><h3>Location</h3><p>Customers: your location is used to find nearby technicians, and during an active order your live location is shared with the assigned technician, also when the app is in the background (for up to 3 hours, with a visible notification). Technicians: while you are Online, your location is collected continuously, also in the background, with a visible &quot;You are online&quot; notification, so nearby customers and your assigned customer can see you. Going Offline stops it. When you press SOS, your location is sent to our admin team and, if you added one, to your emergency contact.</p><h3>Camera and microphone</h3><p>Camera is used only when you choose to take a photo (CNIC, selfie, problem, job photos, payment proof). Microphone is used only during in-app calls; calls are not recorded.</p><h3>How we use it</h3><p>To match customers and technicians, show live tracking and routes, enable chat and calls, verify technicians, prevent fraud, handle complaints, payments, refunds and safety alerts, and send notifications.</p><h3>Sharing</h3><p>We do not sell your data. Your name, rating and live location are shown to the other person in your order; phone numbers can be hidden (masked). We use service providers only to run the service: payment gateways (Safepay, JazzCash, Easypaisa) for online payments, SMS/WhatsApp providers for login codes, Google/Firebase for maps and notifications. We share data with authorities only when required by law.</p><h3>Security and retention</h3><p>All data is sent over HTTPS. Identity documents are stored privately and visible only to our admin team. Chats are locked after an order ends. We keep data while your account is active.</p><h3>Delete your account</h3><p>In the app: Profile &rarr; Delete account. Or visit <a href="https://bulaoji.hanzalaarain.online/delete-account.php">bulaoji.hanzalaarain.online/delete-account.php</a>. Your account, profile, documents and location are deleted within 30 days; order and payment records may be kept up to 1 year for legal and fraud-prevention reasons.</p><h3>Children</h3><p>BulaoJi is not meant for anyone under 18.</p><h3>Contact</h3><p>Use the Contact page on our website.</p>',
    ]);
    // make the very short default terms page more complete (only if it was never edited)
    q("UPDATE cms_pages SET content = ? WHERE slug = 'terms' AND content LIKE '<p>BulaoJi customers aur technicians ko milata hai.%' AND CHAR_LENGTH(content) < 300", [
        '<h2>Terms &amp; Conditions</h2><p>BulaoJi ("platform") customers ko qareeb ke verified technicians se milata hai. App istemal kar ke aap in sharait se ittefaq karte hain.</p><h3>1. Services</h3><p>Kaam technician khud karta hai. Qeemat customer aur technician ki marzi se app mein tay hoti hai. BulaoJi suggested qeemat batata hai, raat ya barish mein qeemat thori zyada ho sakti hai (surge) aur ye request se pehle dikhaya jata hai.</p><h3>2. Payment</h3><p>Customer cash, BulaoJi wallet ya online (Safepay / JazzCash / Easypaisa) payment kar sakta hai. Online payment BulaoJi ke merchant account mein aati hai aur platform fee kaat kar technician ko di jati hai.</p><h3>3. Technicians</h3><p>Technicians CNIC aur documents ke saath verify hote hain. Har mukammal order par platform fee (commission) lagti hai jo rozana ada karni hoti hai, warna account suspend ho sakta hai. Kam rating ya zyada cancellations par account warning ya suspension mil sakti hai.</p><h3>4. Cancellation aur refund</h3><p>Cancellation Policy aur Refund Policy pages dekhein.</p><h3>5. Hifazat</h3><p>Har order mein SOS button hai. Kisi bhi khatre mein foran 15 par call karein. Ghalat istemal par account band ho sakta hai.</p><h3>6. Rabta</h3><p>Sawal ya shikayat ke liye Contact ya Complaint page istemal karein.</p>',
    ]);
}
