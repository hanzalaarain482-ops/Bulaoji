<?php
/** SOS: alerts admins (in-app + push), texts the emergency contact if SMS is set, returns share links. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician']);
session_write_close();
if (!is_post()) {
    json_fail('POST only', 405);
}
if (setting('sos_enabled', '1') !== '1') {
    json_fail('SOS band hai. Emergency mein 15 par call karein.');
}
$lat = input_float('lat');
$lng = input_float('lng');
$bookingId = input_int('booking_id');
$b = $bookingId ? booking_for($bookingId, $me) : null;
if (($lat === null || $lng === null) && $b) {
    $lat = $me['type'] === 'technician' ? (float)$b['tech_lat'] : (float)($b['customer_live_lat'] ?: $b['customer_lat']);
    $lng = $me['type'] === 'technician' ? (float)$b['tech_lng'] : (float)($b['customer_live_lng'] ?: $b['customer_lng']);
}
$recent = q_val("SELECT id FROM sos_alerts WHERE user_type = ? AND user_id = ? AND status = 'open' AND created_at > NOW() - INTERVAL 2 MINUTE", [$me['type'], $me['id']]);
if (!$recent) {
    q('INSERT INTO sos_alerts (user_type, user_id, booking_id, lat, lng, message) VALUES (?, ?, ?, ?, ?, ?)', [
        $me['type'], $me['id'], $b ? $b['id'] : null, $lat, $lng, mb_substr(input('message'), 0, 400) ?: null,
    ]);
    $who = $me['type'] === 'technician' ? q_one('SELECT name, phone, emergency_contact FROM technicians WHERE id = ?', [$me['id']]) : q_one('SELECT name, phone, emergency_contact FROM users WHERE id = ?', [$me['id']]);
    $mapLink = $lat !== null ? 'https://maps.google.com/?q=' . $lat . ',' . $lng : '';
    notify_admins('🚨 SOS: ' . $who['name'], ucfirst($me['type']) . ' ' . $who['phone'] . ($b ? ' · order #' . $b['id'] : '') . ($mapLink ? ' · ' . $mapLink : ''), 'admin/sos.php');
    if (!empty($who['emergency_contact']) && sms_available()) {
        sms_send($who['emergency_contact'], 'BulaoJi SOS: ' . $who['name'] . ' ko madad chahiye. Location: ' . ($mapLink ?: 'nahi mili') . '. Phone: ' . $who['phone']);
    }
}
$mapLink = $lat !== null ? 'https://maps.google.com/?q=' . $lat . ',' . $lng : '';
$text = 'SOS! Mujhe madad chahiye. Meri live location: ' . ($mapLink ?: '(location nahi mili)') . ($b ? ' · BulaoJi order #' . $b['id'] : '');
json_out([
    'ok' => true,
    'helpline' => setting('sos_helpline', '15'),
    'whatsapp' => 'https://wa.me/?text=' . rawurlencode($text),
    'sms' => 'sms:?&body=' . rawurlencode($text),
    'support' => preg_replace('/[^\d+]/', '', (string)setting('contact_phone')),
]);
