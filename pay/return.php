<?php
/** Gateways send the customer back here. We verify the payment before giving any credit. */
require_once __DIR__ . '/../core/bootstrap.php';
$ref = preg_replace('/[^A-Z0-9]/', '', strtoupper(input('ref')));
$gw = input('gw');
$op = $ref !== '' ? q_one('SELECT * FROM online_payments WHERE ref = ?', [$ref]) : null;

// JazzCash posts back pp_BillReference instead of our ref in the URL on some setups
if (!$op && !empty($_POST['pp_BillReference'])) {
    $op = q_one('SELECT * FROM online_payments WHERE ref = ?', [preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$_POST['pp_BillReference']))]);
}
if (!$op || ($gw !== '' && $gw !== $op['gateway'])) {
    flash('error', 'Payment nahi mili.');
    redirect('index.php');
}
$raw = json_encode(['get' => $_GET, 'post' => $_POST], JSON_UNESCAPED_SLASHES);
$ok = false;
$msg = '';

switch ($op['gateway']) {
    case 'safepay':
        if (input('cancel')) {
            $msg = 'Payment cancel kar di gayi.';
            break;
        }
        $tracker = (string)($_POST['tracker'] ?? $_GET['tracker'] ?? '');
        $sig = (string)($_POST['sig'] ?? $_GET['sig'] ?? '');
        if ($tracker !== '' && $sig !== '' && hash_equals(hash_hmac('sha256', $tracker, ikey('safepay_secret_key')), $sig) && ($op['gateway_ref'] === null || $op['gateway_ref'] === $tracker)) {
            $ok = payment_mark_paid($op, $tracker, $raw) || q_val('SELECT status FROM online_payments WHERE id = ?', [$op['id']]) === 'paid';
        } else {
            $msg = 'Payment ki tasdeeq nahi ho saki.';
        }
        break;

    case 'jazzcash':
        $post = array_map('strval', $_POST);
        $hash = $post['pp_SecureHash'] ?? '';
        if ($hash !== '' && hash_equals(jazzcash_hash($post), strtoupper($hash)) && ($post['pp_TxnRefNo'] ?? '') === $op['gateway_ref']
            && (int)($post['pp_Amount'] ?? 0) === (int)round((float)$op['amount'] * 100)) {
            $code = $post['pp_ResponseCode'] ?? '';
            if (in_array($code, ['000', '121'], true)) {
                $ok = payment_mark_paid($op, $post['pp_RetreivalReferenceNo'] ?? $post['pp_TxnRefNo'], $raw) || q_val('SELECT status FROM online_payments WHERE id = ?', [$op['id']]) === 'paid';
            } elseif ($code === '124') {
                q("UPDATE online_payments SET status = 'review', message = 'Voucher / pending', raw = ? WHERE id = ? AND status = 'initiated'", [$raw, $op['id']]);
                $msg = 'Payment pending hai. Voucher ada hone par admin confirm karega.';
            } else {
                payment_mark_failed($op, ($post['pp_ResponseMessage'] ?? 'Failed') . ' (' . $code . ')', $raw);
                $msg = 'Payment nahi hui: ' . ($post['pp_ResponseMessage'] ?? $code);
            }
        } else {
            $msg = 'Payment ki tasdeeq nahi ho saki.';
        }
        break;

    case 'easypaisa':
        // step 1: Easypay sends an auth_token, we post it back to confirm
        if (input('step') === '1' && input('auth_token') !== '') {
            $prod = setting('easypaisa_env', 'sandbox') === 'production';
            $action = ($prod ? 'https://easypay.easypaisa.com.pk' : 'https://easypaystg.easypaisa.com.pk') . '/easypay/Confirm.jsf';
            ?><!DOCTYPE html><html><head><meta charset="utf-8"><title>Payment</title></head><body style="font-family:system-ui;text-align:center;padding:15vh 20px">
            <p>Payment confirm ho rahi hai…</p>
            <form id="f" method="post" action="<?= e($action) ?>"><input type="hidden" name="auth_token" value="<?= e(input('auth_token')) ?>"><input type="hidden" name="postBackURL" value="<?= e(url('pay/return.php?gw=easypaisa&step=2&ref=' . $op['ref'])) ?>"></form>
            <script>document.getElementById('f').submit();</script></body></html><?php
            exit;
        }
        $status = input('status');
        if ($status === '0000') {
            $paid = easypaisa_inquire($op['ref']);
            if ($paid === true) {
                $ok = payment_mark_paid($op, input('orderRefNumber') ?: $op['ref'], $raw) || q_val('SELECT status FROM online_payments WHERE id = ?', [$op['id']]) === 'paid';
            } elseif ($paid === null) {
                q("UPDATE online_payments SET status = 'review', message = 'Easypaisa: admin confirm kare', raw = ? WHERE id = ? AND status = 'initiated'", [$raw, $op['id']]);
                notify_admins('Easypaisa payment check karein', $op['ref'] . ' · ' . money($op['amount']) . '. Easypaisa portal mein dekh kar Admin > Payments mein confirm karein.', 'admin/payments.php');
                $msg = 'Payment mil gayi, confirm ho rahi hai. Thori der mein update ho jayega.';
            } else {
                $msg = 'Payment ki tasdeeq nahi ho saki.';
            }
        } else {
            payment_mark_failed($op, 'Easypaisa status ' . $status . ' ' . input('desc'), $raw);
            $msg = 'Payment nahi hui.';
        }
        break;

    case 'demo':
        if (gateway_ready('demo') && input('result') === 'paid' && csrf_ok()) {
            $ok = payment_mark_paid($op, 'DEMO-' . $op['ref'], $raw) || q_val('SELECT status FROM online_payments WHERE id = ?', [$op['id']]) === 'paid';
        } else {
            payment_mark_failed($op, 'Demo cancelled', $raw);
            $msg = 'Demo payment cancel.';
        }
        break;
}

// Gateways come back with a cross-site POST (no session cookie), so finish on a normal GET page.
$_SESSION['pay_msg'][$op['ref']] = $msg;
redirect('pay/done.php?ref=' . $op['ref'] . ($msg !== '' && !$ok ? '&m=' . rawurlencode(mb_substr($msg, 0, 120)) : ''));
