<?php
/** OTP over SMS / WhatsApp: send a code (login or sign up) and log in with it. */
require_once __DIR__ . '/../core/bootstrap.php';
if (!is_post()) {
    json_fail('POST only', 405);
}
if (!csrf_ok()) {
    json_fail('Session expired. Page refresh karein.', 419);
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
        json_fail('OTP login band hai.');
    }
    if (login_blocked('otp:' . $phone)) {
        json_fail('Bahut zyada koshishein. 15 minute baad try karein.');
    }
    $acc = $findAccount();
    if ($purpose === 'login' && $acc && ($acc['role'] ?? '') === 'admin') {
        json_fail('Admin password se login kare.');
    }
    if ($purpose === 'login' && !$acc) {
        json_fail($role === 'technician' ? 'Is number par partner account nahi. Pehle register karein.' : 'Is number par account nahi. Pehle sign up karein.');
    }
    if ($purpose === 'signup' && $acc) {
        json_fail('Ye number pehle se registered hai. Login karein.');
    }
    $r = otp_send($phone, $purpose . ':' . $role, input('channel'));
    if (!$r['ok']) {
        json_fail($r['error']);
    }
    $out = ['ok' => true, 'channel' => $r['channel'], 'message' => ['sms' => 'Code SMS par bhej diya gaya.', 'whatsapp' => 'Code WhatsApp par bhej diya gaya.', 'screen' => 'Testing mode: code neeche likha hai.'][$r['channel']]];
    if (!empty($r['test_code'])) {
        $out['test_code'] = $r['test_code'];
    }
    json_out($out);
}

if ($action === 'login') {
    if (!otp_login_on()) {
        json_fail('OTP login band hai.');
    }
    $key = 'otp:' . $phone;
    if (login_blocked($key)) {
        json_fail('Bahut zyada koshishein. 15 minute baad try karein.');
    }
    if (!otp_verify($phone, 'login:' . $role, input('code'))) {
        login_failed($key);
        json_fail('Code ghalat ya purana hai.');
    }
    $acc = $findAccount();
    if (!$acc) {
        json_fail('Account nahi mila.');
    }
    login_cleared($key);
    if ($role === 'technician') {
        if ($acc['status'] === 'blocked') {
            json_fail('Aap ka partner account band hai. Support se rabta karein.');
        }
        login_as('technician', (int)$acc['id'], $acc['name']);
        json_out(['ok' => true, 'redirect' => url('technician/index.php')]);
    }
    if ($acc['role'] === 'admin') {
        json_fail('Admin password se login kare.');
    }
    if ($acc['status'] !== 'active') {
        json_fail('Aap ka account block hai. Support se rabta karein.');
    }
    q('UPDATE users SET phone_verified_at = COALESCE(phone_verified_at, NOW()) WHERE id = ?', [$acc['id']]);
    $type = $acc['role'] === 'admin' ? 'admin' : 'customer';
    login_as($type, (int)$acc['id'], $acc['name']);
    json_out(['ok' => true, 'redirect' => url(home_for($type))]);
}
json_fail('Unknown action');
