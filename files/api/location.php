<?php
/** Live location: technicians send theirs all the time while online, customers during an active order. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician']);
session_write_close();
if (!is_post()) {
    json_fail('POST only', 405);
}
$lat = input_float('lat');
$lng = input_float('lng');
$valid = $lat !== null && $lng !== null && abs($lat) <= 90 && abs($lng) <= 180 && !($lat == 0 && $lng == 0);

if ($me['type'] === 'technician') {
    if ($valid) {
        q('UPDATE technicians SET current_lat = ?, current_lng = ?, last_seen_at = NOW() WHERE id = ?', [$lat, $lng, $me['id']]);
    } else {
        q('UPDATE technicians SET last_seen_at = NOW() WHERE id = ?', [$me['id']]);
    }
    if ((int)q_val('SELECT is_online FROM technicians WHERE id = ?', [$me['id']]) === 1) {
        attendance_ping((int)$me['id'], true);
    }
    json_out(['ok' => true]);
}

$bookingId = input_int('booking_id');
if ($valid && $bookingId > 0) {
    q("UPDATE bookings SET customer_live_lat = ?, customer_live_lng = ? WHERE id = ? AND customer_id = ? AND status IN ('searching','accepted','arrived','in_progress')", [$lat, $lng, $bookingId, $me['id']]);
}
json_out(['ok' => true]);
