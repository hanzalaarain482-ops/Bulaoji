<?php
/** Starts an online payment and sends the browser to the gateway. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role(['customer', 'technician']);
if (!is_post()) {
    redirect(home_for($me['type']));
}
csrf_check();
$purpose = input('purpose');
$gateway = input('gateway');
$back = $me['type'] . '/wallet.php';
try {
    switch ($purpose) {
        case 'topup':
            $amount = (float)input_int('amount');
            if ($amount < (float)setting('min_topup', 100)) {
                throw new RuntimeException('Kam se kam ' . money(setting('min_topup', 100)) . ' top-up karein.');
            }
            if ($me['type'] !== 'customer') {
                throw new RuntimeException('Top-up sirf customers ke liye.');
            }
            $op = payment_create('topup', 'customer', $me['id'], $amount, $gateway);
            break;
        case 'booking':
            $b = booking_for(input_int('booking_id'), $me);
            if (!$b || $me['type'] !== 'customer' || !in_array($b['status'], ['accepted', 'arrived', 'in_progress', 'booked'], true)) {
                throw new RuntimeException('Is order ki payment abhi nahi ho sakti.');
            }
            $back = 'customer/ride.php?id=' . $b['id'];
            $due = booking_cash_due($b);
            if ($due < 1) {
                throw new RuntimeException('Is order ki payment ho chuki hai.');
            }
            $op = payment_create('booking', 'customer', $me['id'], $due, $gateway, (int)$b['id']);
            break;
        case 'tech_fee':
            if ($me['type'] !== 'technician') {
                throw new RuntimeException('Not allowed');
            }
            $due = tech_fee_balance($me['id']);
            $amount = min((float)input_int('amount'), $due);
            if ($amount < 1) {
                throw new RuntimeException('Koi fee baqi nahi.');
            }
            $op = payment_create('tech_fee', 'technician', $me['id'], $amount, $gateway);
            break;
        case 'subscription':
            if ($me['type'] !== 'technician') {
                throw new RuntimeException('Not allowed');
            }
            $back = 'technician/plans.php';
            $plan = q_one("SELECT * FROM plans WHERE id = ? AND status = 'active' AND price > 0", [input_int('plan_id')]);
            if (!$plan) {
                throw new RuntimeException('Plan nahi mila.');
            }
            $op = payment_create('subscription', 'technician', $me['id'], (float)$plan['price'], $gateway, null, (int)$plan['id']);
            break;
        default:
            throw new RuntimeException('Unknown payment');
    }
    $_SESSION['pay_back'][$op['ref']] = $back;
    $go = payment_checkout($op);
} catch (RuntimeException $e) {
    flash('error', $e->getMessage());
    redirect($back);
}
if (isset($go['redirect'])) {
    header('Location: ' . $go['redirect']);
    exit;
}
[$action, $fields] = $go['form'];
?><!DOCTYPE html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Payment</title></head>
<body style="font-family:system-ui;text-align:center;padding:15vh 20px;color:#1e1b4b">
<p style="font-size:18px;font-weight:700">Payment page khul raha hai…</p>
<form id="f" method="post" action="<?= e($action) ?>">
<?php foreach ($fields as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
<noscript><button>Aage barhein</button></noscript>
</form>
<script>document.getElementById('f').submit();</script>
</body></html>
