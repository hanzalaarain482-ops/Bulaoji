<?php
/**
 * In-app chat for an active order. Once the order is completed/cancelled the chat is locked for ever:
 * no new messages, and customers/technicians can no longer open it (admins still can, for disputes).
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician', 'admin']);
session_write_close();

$b = booking_for(input_int('booking_id'), $me);
if (!$b || !$b['technician_id'] && $me['type'] !== 'admin') {
    json_fail('Chat available nahi.', 404);
}
$locked = booking_is_closed($b);
if ($locked && $me['type'] !== 'admin') {
    json_out(['ok' => false, 'locked' => true, 'error' => 'Ye order mukammal ho chuka hai. Chat band ho gayi hai.'], 410);
}
$techId = (int)$b['technician_id'];
$custId = (int)$b['customer_id'];

if (is_post()) {
    if ($me['type'] === 'admin') {
        json_fail('Admin is chat mein message nahi bhej sakta.', 403);
    }
    $msg = trim(input('message'));
    if ($msg === '' || mb_strlen($msg) > 1000) {
        json_fail('Message 1 se 1000 characters ka ho.');
    }
    $msg = mask_text_numbers($msg);
    [$toType, $toId] = $me['type'] === 'customer' ? ['technician', $techId] : ['customer', $custId];
    q('INSERT INTO chat (booking_id, sender_type, sender_id, receiver_type, receiver_id, message) VALUES (?, ?, ?, ?, ?, ?)', [
        $b['id'], $me['type'], $me['id'], $toType, $toId, $msg,
    ]);
    $link = $toType === 'customer' ? 'chat.php?booking=' . $b['id'] : 'chat.php?booking=' . $b['id'];
    notify($toType, $toId, 'Naya message: ' . $me['name'], mb_substr($msg, 0, 120), $link, 'chat');
    json_out(['ok' => true, 'id' => (int)db()->lastInsertId()]);
}

// GET: messages after a given id. Only messages between this customer and the CURRENT technician.
$after = max(0, input_int('after'));
$rows = q("SELECT id, sender_type, sender_id, message, created_at, is_read FROM chat
           WHERE booking_id = ? AND id > ?
             AND ((sender_type = 'technician' AND sender_id = ?) OR (receiver_type = 'technician' AND receiver_id = ?))
           ORDER BY id ASC LIMIT 200", [$b['id'], $after, $techId, $techId])->fetchAll();
if ($me['type'] !== 'admin') {
    q('UPDATE chat SET is_read = 1 WHERE booking_id = ? AND receiver_type = ? AND receiver_id = ? AND is_read = 0', [$b['id'], $me['type'], $me['id']]);
    q("UPDATE notifications SET is_read = 1 WHERE user_type = ? AND user_id = ? AND type = 'chat' AND link LIKE ? AND is_read = 0", [$me['type'], $me['id'], '%booking=' . $b['id']]);
}
$out = array_map(static fn($r) => [
    'id' => (int)$r['id'],
    'mine' => $r['sender_type'] === $me['type'] && (int)$r['sender_id'] === $me['id'],
    'from' => $r['sender_type'],
    'text' => $r['message'],
    'time' => date('h:i A', strtotime($r['created_at'])),
    'read' => (bool)$r['is_read'],
], $rows);
json_out(['ok' => true, 'messages' => $out, 'status' => $b['status'], 'locked' => $locked]);
