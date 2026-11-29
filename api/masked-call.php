<?php
/** Number masking: BulaoJi (Twilio) calls you first, then connects you to the other side. Nobody sees real numbers. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician']);
session_write_close();
if (!is_post()) {
    json_fail('POST only', 405);
}
$b = booking_for(input_int('booking_id'), $me);
if (!$b || booking_is_closed($b) || !$b['technician_id']) {
    json_fail('Calls only during an active order.');
}
$recent = (int)q_val("SELECT COUNT(*) FROM cache_kv WHERE k LIKE ? AND expires_at > UNIX_TIMESTAMP()", ['mcall:' . $me['type'] . $me['id'] . ':%']);
if ($recent >= 3) {
    json_fail('Try again in a little while.');
}
cache_set('mcall:' . $me['type'] . $me['id'] . ':' . microtime(true), 1, 300);
[$from, $to] = $me['type'] === 'customer' ? [$b['customer_phone'], $b['tech_phone']] : [$b['tech_phone'], $b['customer_phone']];
$r = masked_call_start((string)$from, (string)$to);
if (!$r['ok']) {
    json_fail($r['error']);
}
json_out(['ok' => true, 'message' => 'BulaoJi will call you now. Pick up, then you will be connected to the other side.']);
