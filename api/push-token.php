<?php
/** Saves the Firebase push token of this browser/phone. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician', 'admin']);
$token = input('token');
if ($token === '' || strlen($token) > 500) {
    json_fail('Invalid token');
}
q('INSERT INTO push_tokens (user_type, user_id, token) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE user_type = VALUES(user_type), user_id = VALUES(user_id)', [$me['type'], $me['id'], $token]);
json_out(['ok' => true]);
