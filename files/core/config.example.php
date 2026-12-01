<?php
/**
 * BulaoJi configuration.
 *
 * Copy this file to core/config.local.php and fill in your real values.
 * config.local.php is never overwritten by updates and is blocked from the web.
 * Environment variables (BULAOJI_DB_HOST, BULAOJI_DB_NAME, BULAOJI_DB_USER, BULAOJI_DB_PASS)
 * are used when they are set, so you can also leave the DB values here empty.
 */
return [
    // ---- Database -------------------------------------------------------
    // XAMPP: host 127.0.0.1, user root, empty password, database bulaoji
    // Byethost: values from the control panel (e.g. sql201.byethost10.com, b10_12345678_bulaoji)
    'db_host' => '127.0.0.1',
    'db_name' => 'bulaoji',
    'db_user' => 'root',
    'db_pass' => '',

    // Full public URL of the app WITH trailing slash. Leave empty to detect automatically.
    // Example: 'https://bulaoji.byethost10.com/'
    'base_url' => '',

    // Secret used by cron/nightly-fees.php?key=... when you call the cron by URL.
    // Change it to a long random string.
    'cron_key' => 'change-this-cron-key',

    // ---- Email (SMTP) ---------------------------------------------------
    // Used for technician verification emails. Leave smtp_host empty to use PHP mail().
    // Gmail example: smtp.gmail.com, port 587, encryption tls, an App Password (not your normal password).
    'smtp_host' => '',
    'smtp_port' => 587,
    'smtp_encryption' => 'tls', // tls | ssl | none
    'smtp_user' => '',
    'smtp_pass' => '',
    'mail_from' => 'no-reply@example.com',
    'mail_from_name' => 'BulaoJi',

    // ---- Firebase Cloud Messaging (push notifications) -----------------
    // 1. Create a Firebase project, add a Web app, copy its config below.
    // 2. Project settings > Cloud Messaging > Web Push certificates > generate key pair, paste as fcm_vapid_key.
    // 3. Project settings > Service accounts > Generate new private key (JSON). Upload the JSON file to
    //    storage/firebase-service-account.json (storage/ is blocked from the web).
    // Leave fcm_api_key empty to disable push; in-app notifications still work.
    'fcm_api_key' => '',
    'fcm_auth_domain' => '',
    'fcm_project_id' => '',
    'fcm_sender_id' => '',
    'fcm_app_id' => '',
    'fcm_vapid_key' => '',
    'fcm_service_account' => __DIR__ . '/../storage/firebase-service-account.json',

    // ---- In-app calling (WebRTC) ----------------------------------------
    // Calls work peer to peer with free Google STUN. On some mobile networks a TURN server is needed
    // (e.g. Metered.ca, Twilio, or your own coturn). Fill these to enable it.
    'turn_url' => '',      // e.g. 'turn:global.relay.metered.ca:80'
    'turn_user' => '',
    'turn_pass' => '',

    // ---- Admin secret door (extra protection for the admin panel) ------
    // Jab dono bhar diye jayen, admin panel /admin se nahi khulega. Pehle is secret link par jana hoga:
    //     https://<your-site>/admin-gate.php?__gate=THE-SLUG-BELOW
    // Phir security code, phir admin phone + password. 3 ghalat koshishon par us IP ko 24 ghante block.
    // Dono khali chhor dein to gate band rehta hai (admin normal login.php se login karega).
    'admin_gate_slug' => '',   // e.g. 'g7-door-x92' (link ka secret hissa, URL mein aata hai)
    'admin_gate_code' => '',   // e.g. a long passphrase (screen par maanga jata hai, URL mein nahi)

    // Content-Security-Policy. Leave null for the safe built-in default. Set to '' to turn CSP off,
    // or a full policy string to customise it.
    'csp' => null,

    // Show detailed PHP errors (only on your own computer, never on the live site).
    'debug' => false,
];
