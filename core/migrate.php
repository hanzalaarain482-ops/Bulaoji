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

    bj_seed();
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
