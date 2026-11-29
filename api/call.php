<?php
/**
 * WebRTC call signalling (audio). Peer to peer; the server only passes the offer/answer SDP.
 * Only possible while the order is active.
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer', 'technician']);
session_write_close();
$action = input('action', 'get');

function call_load(int $id, array $me): ?array
{
    $c = q_one('SELECT * FROM calls WHERE id = ?', [$id]);
    if (!$c) {
        return null;
    }
    $isCaller = $c['caller_type'] === $me['type'] && (int)$c['caller_id'] === $me['id'];
    $isCallee = $c['callee_type'] === $me['type'] && (int)$c['callee_id'] === $me['id'];
    if (!$isCaller && !$isCallee) {
        return null;
    }
    $c['me_role'] = $isCaller ? 'caller' : 'callee';
    return $c;
}

if ($action === 'start') {
    $b = booking_for(input_int('booking_id'), $me);
    if (!$b || !$b['technician_id'] || !in_array($b['status'], BJ_ACTIVE_STATUSES, true)) {
        json_fail('Calls are only possible during an active order.');
    }
    $sdp = (string)($_POST['sdp'] ?? '');
    if ($sdp === '' || strlen($sdp) > 60000) {
        json_fail('Invalid call data');
    }
    [$toType, $toId] = $me['type'] === 'customer' ? ['technician', (int)$b['technician_id']] : ['customer', (int)$b['customer_id']];
    q("UPDATE calls SET status = 'ended' WHERE booking_id = ? AND status IN ('ringing','accepted')", [$b['id']]);
    q("INSERT INTO calls (booking_id, caller_type, caller_id, callee_type, callee_id, status, offer_sdp) VALUES (?, ?, ?, ?, ?, 'ringing', ?)", [
        $b['id'], $me['type'], $me['id'], $toType, $toId, $sdp,
    ]);
    $id = (int)db()->lastInsertId();
    push_send($toType, $toId, 'Incoming call', $me['name'] . ' is calling on BulaoJi', url('call.php?id=' . $id), 'call');
    json_out(['ok' => true, 'call_id' => $id]);
}

$c = call_load(input_int('call_id'), $me);
if (!$c) {
    json_fail('Call not connected', 404);
}

switch ($action) {
    case 'get':
        json_out(['ok' => true, 'status' => $c['status'], 'role' => $c['me_role'],
            'offer' => $c['me_role'] === 'callee' ? $c['offer_sdp'] : null,
            'answer' => $c['me_role'] === 'caller' ? $c['answer_sdp'] : null]);
    case 'answer':
        $sdp = (string)($_POST['sdp'] ?? '');
        if ($c['me_role'] !== 'callee' || $c['status'] !== 'ringing' || $sdp === '' || strlen($sdp) > 60000) {
            json_fail('Call is no longer available.');
        }
        q("UPDATE calls SET status = 'accepted', answer_sdp = ? WHERE id = ?", [$sdp, $c['id']]);
        json_out(['ok' => true]);
    case 'end':
        $new = $c['status'] === 'ringing' ? ($c['me_role'] === 'callee' ? 'rejected' : 'missed') : 'ended';
        q("UPDATE calls SET status = ? WHERE id = ? AND status IN ('ringing','accepted')", [$new, $c['id']]);
        if ($new === 'missed') {
            $name = $me['name'];
            notify($c['callee_type'], (int)$c['callee_id'], 'Missed call', 'You missed a call from ' . $name . '.', ($c['callee_type'] === 'customer' ? 'customer/ride.php?id=' : 'technician/job.php?id=') . $c['booking_id'], 'missed_call');
        }
        json_out(['ok' => true]);
}
json_fail('Unknown action');
