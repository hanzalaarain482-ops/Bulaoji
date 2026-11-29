<?php
/**
 * Wallets + online payments (Safepay, JazzCash, Easypaisa, demo).
 *
 * Money flow for an order with agreed price P:
 *   discount D (promo, paid by BulaoJi), wallet W (customer wallet), online G (gateway) are held by BulaoJi,
 *   cash C = P - D - W - G is given by the customer to the technician.
 *   On completion: commission K is added to the technician's fee ledger (as before) and the technician's
 *   earnings wallet is credited D + W + G. Then the fee is paid automatically from that wallet
 *   (min(K, wallet)), so technicians who get paid online never have to send the fee by hand.
 *   The rest of the earnings wallet can be withdrawn (payout request -> admin pays).
 */

const BJ_GATEWAYS = ['safepay' => 'Safepay (card / bank / wallets)', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa', 'demo' => 'Demo payment (testing)'];

// ------------------------------------------------------------------ wallets
function wallet_balance(string $ownerType, int $ownerId): float
{
    return round((float)q_val('SELECT COALESCE(SUM(amount),0) FROM wallet_tx WHERE owner_type = ? AND owner_id = ?', [$ownerType, $ownerId]), 2);
}

/** Adds a wallet entry. Returns false when the same (kind, booking) entry already exists. */
function wallet_add(string $ownerType, int $ownerId, float $amount, string $kind, ?int $bookingId = null, ?string $note = null, ?int $paymentId = null): bool
{
    if (abs($amount) < 0.01) {
        return false;
    }
    $st = q('INSERT IGNORE INTO wallet_tx (owner_type, owner_id, amount, kind, booking_id, payment_id, note) VALUES (?, ?, ?, ?, ?, ?, ?)', [
        $ownerType, $ownerId, round($amount, 2), $kind, $bookingId, $paymentId, $note !== null ? mb_substr($note, 0, 250) : null,
    ]);
    return $st->rowCount() > 0;
}

function wallet_kind_label(string $kind): string
{
    return [
        'topup' => 'Wallet top-up', 'booking_pay' => 'Order payment', 'refund' => 'Refund', 'referral' => 'Referral bonus', 'signup_bonus' => 'Welcome bonus',
        'earning' => 'Online kamai', 'fee_auto' => 'Platform fee (auto)', 'payout' => 'Withdraw', 'payout_reversed' => 'Withdraw wapas', 'subscription' => 'Plan kharida',
        'admin' => 'Admin adjustment', 'fee_pay' => 'Platform fee ada', 'amc' => 'Package kharida', 'loyalty' => 'Loyalty points',
    ][$kind] ?? (strpos($kind, 'paylater_') === 0 ? 'Qist ' . substr($kind, 9) . ' ada' : ucfirst(str_replace('_', ' ', $kind)));
}

// ------------------------------------------------------------------ gateways
function gateway_ready(string $gw): bool
{
    switch ($gw) {
        case 'safepay':
            return setting('safepay_enabled', '0') === '1' && ikey('safepay_api_key') !== '' && ikey('safepay_secret_key') !== '';
        case 'jazzcash':
            return setting('jazzcash_enabled', '0') === '1' && ikey('jazzcash_merchant_id') !== '' && ikey('jazzcash_password') !== '' && ikey('jazzcash_salt') !== '';
        case 'easypaisa':
            return setting('easypaisa_enabled', '0') === '1' && ikey('easypaisa_store_id') !== '' && ikey('easypaisa_hash_key') !== '';
        case 'demo':
            return setting('payments_demo', '0') === '1' && bj_testing_mode();
    }
    return false;
}

/** Gateways the customer/technician can pick right now. */
function gateways_available(): array
{
    if (setting('pay_online_enabled', '1') !== '1') {
        return [];
    }
    $out = [];
    foreach (BJ_GATEWAYS as $gw => $label) {
        if (gateway_ready($gw)) {
            $out[$gw] = $label;
        }
    }
    return $out;
}

/** Creates a payment row and returns its id. purpose: topup | booking | tech_fee | subscription */
function payment_create(string $purpose, string $ownerType, int $ownerId, float $amount, string $gateway, ?int $bookingId = null, ?int $planId = null): array
{
    if (!gateway_ready($gateway)) {
        throw new RuntimeException('Ye payment tareeqa abhi available nahi.');
    }
    $amount = round($amount, 2);
    if ($amount < 1 || $amount > 500000) {
        throw new RuntimeException('Raqam sahi nahi.');
    }
    $ref = 'BJ' . date('ymdHis') . strtoupper(bin2hex(random_bytes(3)));
    q('INSERT INTO online_payments (ref, purpose, owner_type, owner_id, booking_id, plan_id, amount, gateway) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $ref, $purpose, $ownerType, $ownerId, $bookingId, $planId, $amount, $gateway,
    ]);
    return q_one('SELECT * FROM online_payments WHERE id = ?', [(int)db()->lastInsertId()]);
}

function payment_return_url(array $op): string
{
    return url('pay/return.php?gw=' . $op['gateway'] . '&ref=' . $op['ref']);
}

/**
 * What the browser should do to pay: ['redirect' => url] or ['form' => [action, fields]].
 */
function payment_checkout(array $op): array
{
    switch ($op['gateway']) {
        case 'demo':
            return ['redirect' => url('pay/demo.php?ref=' . $op['ref'])];

        case 'safepay':
            $env = setting('safepay_env', 'sandbox') === 'production' ? 'production' : 'sandbox';
            $base = $env === 'production' ? 'https://api.getsafepay.com' : 'https://sandbox.api.getsafepay.com';
            $res = http_post($base . '/order/v1/init', json_encode(['client' => ikey('safepay_api_key'), 'amount' => (float)$op['amount'], 'currency' => 'PKR', 'environment' => $env]), ['Content-Type: application/json'], $code);
            $j = json_decode($res, true);
            $token = $j['data']['token'] ?? '';
            if ($token === '') {
                error_log('BulaoJi Safepay init failed: HTTP ' . $code . ' ' . mb_substr($res, 0, 300));
                throw new RuntimeException('Safepay se rabta nahi ho saka. Thori der baad try karein.');
            }
            q('UPDATE online_payments SET gateway_ref = ? WHERE id = ?', [$token, $op['id']]);
            $ret = payment_return_url($op);
            return ['redirect' => $base . '/components?' . http_build_query([
                'beacon' => $token, 'env' => $env, 'source' => 'custom', 'order_id' => $op['ref'],
                'redirect_url' => $ret, 'cancel_url' => $ret . '&cancel=1',
            ])];

        case 'jazzcash':
            $prod = setting('jazzcash_env', 'sandbox') === 'production';
            $now = new DateTime('now', new DateTimeZone('Asia/Karachi'));
            $fields = [
                'pp_Version' => '1.1', 'pp_TxnType' => '', 'pp_Language' => 'EN',
                'pp_MerchantID' => ikey('jazzcash_merchant_id'), 'pp_SubMerchantID' => '', 'pp_Password' => ikey('jazzcash_password'),
                'pp_BankID' => '', 'pp_ProductID' => '', 'pp_TxnRefNo' => 'T' . substr($op['ref'], 2),
                'pp_Amount' => (string)(int)round((float)$op['amount'] * 100), 'pp_TxnCurrency' => 'PKR',
                'pp_TxnDateTime' => $now->format('YmdHis'), 'pp_BillReference' => $op['ref'], 'pp_Description' => 'BulaoJi ' . $op['purpose'],
                'pp_TxnExpiryDateTime' => (clone $now)->modify('+1 day')->format('YmdHis'),
                'pp_ReturnURL' => payment_return_url($op),
                'ppmpf_1' => $op['ref'], 'ppmpf_2' => '', 'ppmpf_3' => '', 'ppmpf_4' => '', 'ppmpf_5' => '',
            ];
            $fields['pp_SecureHash'] = jazzcash_hash($fields);
            q('UPDATE online_payments SET gateway_ref = ? WHERE id = ?', [$fields['pp_TxnRefNo'], $op['id']]);
            return ['form' => [$prod ? 'https://payments.jazzcash.com.pk/CustomerPortal/transactionmanagement/merchantform/' : 'https://sandbox.jazzcash.com.pk/CustomerPortal/transactionmanagement/merchantform/', $fields]];

        case 'easypaisa':
            $prod = setting('easypaisa_env', 'sandbox') === 'production';
            $fields = [
                'amount' => number_format((float)$op['amount'], 1, '.', ''), 'autoRedirect' => '1', 'emailAddr' => '', 'expiryDate' => date('Ymd His', time() + 86400),
                'mobileNum' => '', 'orderRefNum' => $op['ref'], 'paymentMethod' => 'MA_PAYMENT_METHOD',
                'postBackURL' => url('pay/return.php?gw=easypaisa&step=1&ref=' . $op['ref']), 'storeId' => ikey('easypaisa_store_id'),
            ];
            $fields['merchantHashedReq'] = easypaisa_hash($fields);
            return ['form' => [$prod ? 'https://easypay.easypaisa.com.pk/easypay/Index.jsf' : 'https://easypaystg.easypaisa.com.pk/easypay/Index.jsf', $fields]];
    }
    throw new RuntimeException('Unknown gateway');
}

function jazzcash_hash(array $fields): string
{
    ksort($fields);
    $parts = [];
    foreach ($fields as $k => $v) {
        if ($k === 'pp_SecureHash' || (strpos($k, 'pp_') !== 0 && strpos($k, 'ppmpf_') !== 0)) {
            continue;
        }
        if ((string)$v !== '') {
            $parts[] = (string)$v;
        }
    }
    $salt = ikey('jazzcash_salt');
    return strtoupper(hash_hmac('sha256', $salt . '&' . implode('&', $parts), $salt));
}

function easypaisa_hash(array $fields): string
{
    ksort($fields);
    $parts = [];
    foreach ($fields as $k => $v) {
        if ($k !== 'merchantHashedReq' && (string)$v !== '') {
            $parts[] = $k . '=' . $v;
        }
    }
    $enc = openssl_encrypt(implode('&', $parts), 'AES-128-ECB', substr(str_pad(ikey('easypaisa_hash_key'), 16, "\0"), 0, 16), OPENSSL_RAW_DATA);
    return base64_encode((string)$enc);
}

/** Asks Easypaisa if the order was really paid (needs API username/password). null = cannot check. */
function easypaisa_inquire(string $ref): ?bool
{
    if (ikey('easypaisa_username') === '' || ikey('easypaisa_password') === '') {
        return null;
    }
    $prod = setting('easypaisa_env', 'sandbox') === 'production';
    $url = ($prod ? 'https://easypay.easypaisa.com.pk' : 'https://easypaystg.easypaisa.com.pk') . '/easypay-service/rest/v4/inquire-transaction';
    $res = http_post($url, json_encode(['orderId' => $ref, 'storeId' => ikey('easypaisa_store_id'), 'accountNum' => ikey('easypaisa_account')]), [
        'Content-Type: application/json', 'Credentials: ' . base64_encode(ikey('easypaisa_username') . ':' . ikey('easypaisa_password')),
    ], $code);
    $j = json_decode($res, true);
    if (!is_array($j)) {
        return null;
    }
    return strtoupper((string)($j['transactionStatus'] ?? '')) === 'PAID';
}

/** Marks a payment paid (once) and applies it. Safe to call many times. */
function payment_mark_paid(array $op, ?string $gatewayRef = null, string $raw = ''): bool
{
    $st = q("UPDATE online_payments SET status = 'paid', paid_at = NOW(), gateway_ref = COALESCE(?, gateway_ref), raw = ? WHERE id = ? AND status <> 'paid'", [
        $gatewayRef, mb_substr($raw, 0, 4000), $op['id'],
    ]);
    if ($st->rowCount() === 0) {
        return false; // already applied
    }
    $op = q_one('SELECT * FROM online_payments WHERE id = ?', [$op['id']]);
    $amount = (float)$op['amount'];
    switch ($op['purpose']) {
        case 'topup':
            wallet_add($op['owner_type'], (int)$op['owner_id'], $amount, 'topup', null, BJ_GATEWAYS[$op['gateway']] ?? $op['gateway'], (int)$op['id']);
            notify($op['owner_type'], (int)$op['owner_id'], 'Wallet mein ' . money($amount) . ' aa gaye', 'Top-up kamyab. Ref ' . $op['ref'], $op['owner_type'] . '/wallet.php', 'payment');
            break;
        case 'booking':
            $b = q_one('SELECT * FROM bookings WHERE id = ?', [$op['booking_id']]);
            if ($b && !in_array($b['status'], ['cancelled', 'expired', 'completed'], true)) {
                q("UPDATE bookings SET online_paid = online_paid + ?, payment_method = 'online' WHERE id = ?", [$amount, $b['id']]);
                if ($b['technician_id']) {
                    notify('technician', (int)$b['technician_id'], 'Customer ne online pay kar diya', money($amount) . ' online mil gaye (order #' . $b['id'] . '). Cash mein itna kam lein.', 'technician/job.php?id=' . $b['id'], 'payment');
                }
            } else {
                // order no longer open: keep the money safe in the customer's wallet
                wallet_add('customer', (int)$op['owner_id'], $amount, 'refund', null, 'Order #' . $op['booking_id'] . ' band tha, payment wallet mein', (int)$op['id']);
            }
            break;
        case 'tech_fee':
            tech_fee_paid_online((int)$op['owner_id'], $amount, $op);
            break;
        case 'subscription':
            plan_activate((int)$op['owner_id'], (int)$op['plan_id'], 'online', (int)$op['id']);
            break;
    }
    return true;
}

function payment_mark_failed(array $op, string $message, string $raw = ''): void
{
    q("UPDATE online_payments SET status = 'failed', message = ?, raw = ? WHERE id = ? AND status IN ('initiated','review')", [mb_substr($message, 0, 250), mb_substr($raw, 0, 4000), $op['id']]);
}

function tech_fee_paid_online(int $techId, float $amount, ?array $op = null, string $method = 'Online'): void
{
    $method = $op ? (BJ_GATEWAYS[$op['gateway']] ?? $op['gateway']) : $method;
    q("INSERT INTO fee_payments (technician_id, amount, method, reference, status, admin_note, reviewed_at, online_payment_id) VALUES (?, ?, ?, ?, 'approved', 'Auto (online)', NOW(), ?)", [
        $techId, $amount, $method, $op['ref'] ?? 'wallet', $op['id'] ?? null,
    ]);
    $pid = (int)db()->lastInsertId();
    q("INSERT INTO fee_ledger (technician_id, payment_id, type, amount, ledger_date, note) VALUES (?, ?, 'payment', ?, CURDATE(), ?)", [$techId, $pid, $amount, $method . ' ' . ($op['ref'] ?? '')]);
    finance_enforce_one($techId, fee_hour_reached());
    notify('technician', $techId, 'Fee ada ho gayi', money($amount) . ' platform fee jama. Shukriya!', 'technician/wallet.php', 'fee');
}

// ------------------------------------------------------------------ booking money
/** What the customer still has to pay in cash. */
function booking_cash_due(array $b): float
{
    $p = (float)($b['final_price'] ?? $b['customer_price']);
    return max(0, round($p - (float)$b['discount'] - (float)$b['wallet_used'] - (float)$b['online_paid'] - (float)($b['billed_amount'] ?? 0), 2));
}

/** Customer pays (part of) the order from the BulaoJi wallet. */
function booking_pay_from_wallet(array $b, int $customerId): float
{
    if (setting('pay_wallet_enabled', '1') !== '1') {
        throw new RuntimeException('Wallet payment abhi band hai.');
    }
    if (!in_array($b['status'], ['accepted', 'arrived', 'in_progress', 'booked'], true)) {
        throw new RuntimeException('Technician milne ke baad payment karein.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('SELECT id FROM users WHERE id = ? FOR UPDATE', [$customerId]);
        $b = q_one('SELECT * FROM bookings WHERE id = ? FOR UPDATE', [$b['id']]);
        $due = booking_cash_due($b);
        $bal = wallet_balance('customer', $customerId);
        $use = round(min($due, $bal), 2);
        if ($use <= 0) {
            throw new RuntimeException($due <= 0 ? 'Is order ki payment pehle hi ho chuki hai.' : 'Wallet mein balance nahi.');
        }
        q('INSERT INTO wallet_tx (owner_type, owner_id, amount, kind, booking_id, note) VALUES (?, ?, ?, ?, ?, ?)', ['customer', $customerId, -$use, 'booking_pay', $b['id'], 'Order #' . $b['id']]);
        q('UPDATE bookings SET wallet_used = wallet_used + ? WHERE id = ?', [$use, $b['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        if (strpos($e->getMessage(), 'Duplicate') !== false) {
            throw new RuntimeException('Wallet se payment pehle hi ho chuki hai.');
        }
        throw $e;
    }
    if ($b['technician_id']) {
        notify('technician', (int)$b['technician_id'], 'Customer ne wallet se pay kiya', money($use) . ' (order #' . $b['id'] . '). Cash mein sirf ' . money(booking_cash_due(q_one('SELECT * FROM bookings WHERE id = ?', [$b['id']]))) . ' lein.', 'technician/job.php?id=' . $b['id'], 'payment');
    }
    return $use;
}

/** Called when an order is cancelled/expired: wallet + online money goes back to the customer wallet. */
function booking_refund_to_wallet(int $bookingId): float
{
    $b = q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b) {
        return 0.0;
    }
    $amount = round((float)$b['wallet_used'] + (float)$b['online_paid'], 2);
    if ($amount > 0 && wallet_add('customer', (int)$b['customer_id'], $amount, 'refund', $bookingId, 'Order #' . $bookingId . ' cancel')) {
        q('UPDATE bookings SET wallet_used = 0, online_paid = 0 WHERE id = ?', [$bookingId]);
        notify('customer', (int)$b['customer_id'], 'Refund: ' . money($amount), 'Order #' . $bookingId . ' ki raqam aap ke BulaoJi wallet mein wapas aa gayi.', 'customer/wallet.php', 'payment');
    }
    if ($b['promo_id']) {
        q('DELETE FROM promo_redemptions WHERE booking_id = ?', [$bookingId]);
        q('UPDATE promo_codes SET used_count = GREATEST(used_count - 1, 0) WHERE id = ?', [$b['promo_id']]);
    }
    return $amount;
}

/** Runs once when an order is completed (after commission). */
function booking_settle(int $bookingId): void
{
    $b = q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b || !$b['technician_id'] || (int)$b['settled'] === 1) {
        return;
    }
    q('UPDATE bookings SET settled = 1 WHERE id = ? AND settled = 0', [$bookingId]);
    $tid = (int)$b['technician_id'];
    $held = round((float)$b['discount'] + (float)$b['wallet_used'] + (float)$b['online_paid'] + (float)$b['billed_amount'], 2);
    if ($held > 0) {
        wallet_add('technician', $tid, $held, 'earning', $bookingId, 'Order #' . $bookingId . ' (online/wallet/promo' . ($b['billed_via'] ? '/' . $b['billed_via'] : '') . ')');
    }
    // pay the platform fee automatically from the earnings wallet
    $due = max(0, tech_fee_balance($tid));
    $bal = wallet_balance('technician', $tid);
    $auto = round(min($due, $bal), 2);
    if ($auto > 0 && wallet_add('technician', $tid, -$auto, 'fee_auto', $bookingId, 'Platform fee order #' . $bookingId)) {
        q("INSERT INTO fee_ledger (technician_id, type, amount, ledger_date, note) VALUES (?, 'payment', ?, CURDATE(), ?)", [$tid, $auto, 'Auto: online kamai se (order #' . $bookingId . ')']);
        finance_enforce_one($tid, fee_hour_reached());
    }
}
