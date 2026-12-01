<?php
/** OTP over SMS / WhatsApp: send a code (login or sign up) and log in with it. */
require_once __DIR__ . '/../core/bootstrap.php';
if (!is_post()) {
    json_fail('POST only', 405);
}
if (!csrf_ok()) {
    json_fail('Session expired. Refresh the page.', 419);
}
$action = input('action');
$role = input('as') === 'technician' ? 'technician' : 'customer';
$phone = normalize_phone(input('phone'));
$purpose = input('purpose') === 'signup' ? 'signup' : 'login';

$findAccount = static function () use ($role, $phone): ?array {
    return $role === 'technician'
        ? q_one('SELECT id, name, status, password FROM technicians WHERE phone = ?', [$phone])
        : q_one('SELECT id, name, status, role FROM users WHERE phone = ?', [$phone]);
};

if ($action === 'send') {
    if ($purpose === 'login' && !otp_login_on()) {
        json_fail('OTP login is off.');
    }
    if (login_blocked('otp:' . $phone)) {
        json_fail('Too many attempts. Try again after 15 minutes.');
    }
    $acc = $findAccount();
    if ($purpose === 'login' && $acc && ($acc['role'] ?? '') === 'admin') {
        json_fail('Admin should log in with password.');
    }
    if ($purpose === 'login' && !$acc) {
        json_fail($role === 'technician' ? 'No partner account with this number. Please register first.' : 'No account with this number. Please sign up first.');
    }
    if ($purpose === 'signup' && $acc) {
        json_fail('This number is already registered. Please log in.');
    }
    $r = otp_send($phone, $purpose . ':' . $role, input('channel'));
    if (!$r['ok']) {
        json_fail($r['error']);
    }
    $out = ['ok' => true, 'channel' => $r['channel'], 'message' => ['sms' => 'Code sent by SMS.', 'whatsapp' => 'Code sent on WhatsApp.', 'screen' => 'Testing mode: the code is written below.'][$r['channel']]];
    if (!empty($r['test_code'])) {
        $out['test_code'] = $r['test_code'];
    }
    json_out($out);
}

if ($action === 'login') {
    if (!otp_login_on()) {
        json_fail('OTP login is off.');
    }
    $key = 'otp:' . $phone;
    if (login_blocked($key)) {
        json_fail('Too many attempts. Try again after 15 minutes.');
    }
    if (!otp_verify($phone, 'login:' . $role, input('code'))) {
        login_failed($key);
        json_fail('Code is wrong or expired.');
    }
    $acc = $findAccount();
    if (!$acc) {
        json_fail('Account not found.');
    }
    login_cleared($key);
    if ($role === 'technician') {
        if ($acc['status'] === 'blocked') {
            json_fail('Your partner account is disabled. Please contact support.');
        }
        if (!web_login_allowed('technician')) {
            json_fail('Technicians can log in only from the BulaoJi Partner app.');
        }
        login_as('technician', (int)$acc['id'], $acc['name']);
        json_out(['ok' => true, 'redirect' => url('technician/index.php')]);
    }
    if ($acc['role'] === 'admin') {
        json_fail('Admin should log in with password.');
    }
    if ($acc['status'] !== 'active') {
        json_fail('Your account is blocked. Please contact support.');
    }
    if ($acc['role'] !== 'admin' && !web_login_allowed('customer')) {
        json_fail('Customers can log in only from the BulaoJi app.');
    }
    q('UPDATE users SET phone_verified_at = COALESCE(phone_verified_at, NOW()) WHERE id = ?', [$acc['id']]);
    $type = $acc['role'] === 'admin' ? 'admin' : 'customer';
    login_as($type, (int)$acc['id'], $acc['name']);
    json_out(['ok' => true, 'redirect' => url(home_for($type))]);
}
json_fail('Unknown action');
