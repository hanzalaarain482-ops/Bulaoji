<?php
/** Polled every few seconds by every app screen: unread count, new notifications, incoming call. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician', 'admin']);
session_write_close();

$since = max(0, input_int('since'));
if ($since === 0) {
    // first load: just remember where we are, don't replay old notifications
    $since = (int)q_val('SELECT COALESCE(MAX(id),0) FROM notifications WHERE user_type = ? AND user_id = ?', [$me['type'], $me['id']]);
    $items = [['id' => $since, 'title' => '', 'message' => '', 'link' => null, 'type' => 'call']];
} else {
    $items = q('SELECT id, title, message, link, type FROM notifications WHERE user_type = ? AND user_id = ? AND id > ? ORDER BY id ASC LIMIT 10', [$me['type'], $me['id'], $since])->fetchAll();
}
$unread = (int)q_val('SELECT COUNT(*) FROM notifications WHERE user_type = ? AND user_id = ? AND is_read = 0', [$me['type'], $me['id']]);

$call = null;
if ($me['type'] !== 'admin') {
    $c = q_one("SELECT id, booking_id, caller_type, caller_id FROM calls WHERE callee_type = ? AND callee_id = ? AND status = 'ringing' AND created_at > NOW() - INTERVAL 45 SECOND ORDER BY id DESC LIMIT 1", [$me['type'], $me['id']]);
    if ($c) {
        $name = $c['caller_type'] === 'technician'
            ? q_val('SELECT name FROM technicians WHERE id = ?', [$c['caller_id']])
            : q_val('SELECT name FROM users WHERE id = ?', [$c['caller_id']]);
        $call = ['id' => (int)$c['id'], 'booking_id' => (int)$c['booking_id'], 'name' => (string)$name];
    }
}
if ($me['type'] === 'technician') {
    q('UPDATE technicians SET last_seen_at = NOW() WHERE id = ?', [$me['id']]);
}
json_out(['ok' => true, 'unread' => $unread, 'items' => $items, 'call' => $call]);
