<?php
/** Final landing page after a payment (normal GET, so the login session is available again). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role(['customer', 'technician']);
$op = q_one('SELECT * FROM online_payments WHERE ref = ? AND owner_type = ? AND owner_id = ?', [input('ref'), $me['type'], $me['id']]);
if (!$op) {
    redirect(home_for($me['type']));
}
$back = $_SESSION['pay_back'][$op['ref']] ?? ($me['type'] . '/wallet.php');
if ($op['purpose'] === 'booking' && $op['booking_id']) {
    $back = 'customer/ride.php?id=' . (int)$op['booking_id'];
} elseif ($op['purpose'] === 'subscription') {
    $back = 'technician/plans.php';
}
unset($_SESSION['pay_back'][$op['ref']]);
if ($op['status'] === 'paid') {
    flash('ok', 'Payment kamyab! ' . money($op['amount']) . ' (Ref ' . $op['ref'] . ')');
} elseif ($op['status'] === 'review') {
    flash('ok', 'Payment received, being confirmed (Ref ' . $op['ref'] . '). It will update shortly.');
} else {
    flash('error', input('m') ?: 'Payment failed. Please try again.');
}
redirect($back);
