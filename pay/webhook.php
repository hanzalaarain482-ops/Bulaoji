<?php
/** Server-to-server notifications (Safepay webhook). Verifies the signature before marking anything paid. */
require_once __DIR__ . '/../core/bootstrap.php';
$body = (string)file_get_contents('php://input');
if (input('gw') === 'safepay') {
    $secret = ikey('safepay_webhook_secret');
    $sig = $_SERVER['HTTP_X_SFPY_SIGNATURE'] ?? '';
    if ($secret === '' || $sig === '' || (!hash_equals(hash_hmac('sha512', $body, $secret), $sig) && !hash_equals(hash_hmac('sha256', $body, $secret), $sig))) {
        json_fail('bad signature', 401);
    }
    $j = json_decode($body, true) ?: [];
    $data = $j['data'] ?? $j;
    $tracker = (string)($data['tracker'] ?? $data['token'] ?? ($data['notification']['tracker'] ?? ''));
    $state = strtoupper((string)($data['state'] ?? $data['notification']['state'] ?? ''));
    if ($tracker !== '') {
        $op = q_one("SELECT * FROM online_payments WHERE gateway = 'safepay' AND gateway_ref = ?", [$tracker]);
        if ($op && in_array($state, ['PAID', 'TRACKER_ENDED', 'PAYMENT_SUCCEEDED'], true)) {
            payment_mark_paid($op, $tracker, $body);
        }
    }
    json_out(['ok' => true]);
}
json_fail('unknown', 400);
