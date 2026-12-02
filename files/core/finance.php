<?php
/**
 * Platform fee (commission) logic.
 *
 * - When an order is completed, commission = final price x commission % is added to the technician's fee ledger.
 * - The technician pays every night (JazzCash/Easypaisa/bank) and submits the payment in the app (Wallet).
 * - Admin approves the payment: it is credited to the ledger.
 * - Every day after "fee_check_hour" (default 9 AM), any technician who still owes commission from an earlier day
 *   is suspended with: "Suspended: you have not paid the platform fee". Paying (and admin approval) lifts it automatically.
 * Runs from cron/nightly-fees.php, and also automatically on normal page loads (every 10 minutes) for hosts without cron.
 */

const BJ_FEE_SUSPEND_MESSAGE = 'Suspended: You have not paid the platform fee.';

function commission_percent(): float
{
    return max(0.0, min(100.0, (float)setting('commission_percent', 10)));
}

function finance_record_commission(int $bookingId): void
{
    $b = q_one('SELECT id, technician_id, final_price, customer_price, completed_at FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b || !$b['technician_id']) {
        return;
    }
    $price = (float)($b['final_price'] ?? $b['customer_price']);
    $commission = round($price * tech_commission_percent((int)$b['technician_id']) / 100, 2);
    q('UPDATE bookings SET commission = ? WHERE id = ?', [$commission, $bookingId]);
    if ($commission > 0) {
        q("INSERT IGNORE INTO fee_ledger (technician_id, booking_id, type, amount, ledger_date, note) VALUES (?, ?, 'commission', ?, ?, ?)", [
            $b['technician_id'], $bookingId, $commission, date('Y-m-d', strtotime($b['completed_at'] ?: 'now')), 'Order #' . $bookingId,
        ]);
    }
    q('UPDATE technicians SET total_earnings = total_earnings + ? WHERE id = ?', [$price, $b['technician_id']]);
    try {
        booking_settle($bookingId);
        tech_refresh_level((int)$b['technician_id']);
        referral_after_completion(q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]));
    } catch (Throwable $e) {
        error_log('BulaoJi settle failed for #' . $bookingId . ': ' . $e->getMessage());
    }
}

/** Total the technician owes right now (commission - approved payments - waivers). */
function tech_fee_balance(int $techId): float
{
    return (float)q_val(
        "SELECT COALESCE(SUM(CASE WHEN type = 'commission' THEN amount ELSE -amount END), 0) FROM fee_ledger WHERE technician_id = ?",
        [$techId]
    );
}

/** Amount owed from orders completed BEFORE today (this is what causes suspension). */
function tech_fee_overdue(int $techId): float
{
    $old = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM fee_ledger WHERE technician_id = ? AND type = 'commission' AND ledger_date < CURDATE()", [$techId]);
    $credits = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM fee_ledger WHERE technician_id = ? AND type <> 'commission'", [$techId]);
    return round(max(0, $old - $credits), 2);
}

function tech_fee_today(int $techId): float
{
    return (float)q_val("SELECT COALESCE(SUM(amount),0) FROM fee_ledger WHERE technician_id = ? AND type = 'commission' AND ledger_date = CURDATE()", [$techId]);
}

/** Suspend or restore one technician based on the fee rule. */
function finance_enforce_one(int $techId, bool $checkTimeReached = true): void
{
    $t = q_one('SELECT id, status, fee_suspended FROM technicians WHERE id = ?', [$techId]);
    if (!$t || $t['status'] !== 'approved') {
        return;
    }
    $overdue = tech_fee_overdue($techId);
    if ((int)$t['fee_suspended'] === 0 && $overdue > 0 && $checkTimeReached) {
        q('UPDATE technicians SET fee_suspended = 1, is_online = 0, suspended_reason = ? WHERE id = ?', [BJ_FEE_SUSPEND_MESSAGE, $techId]);
        notify('technician', $techId, 'Account suspended', BJ_FEE_SUSPEND_MESSAGE . ' Due: ' . money($overdue) . '. Go to Wallet and pay the fee.', 'technician/wallet.php', 'fee');
    } elseif ((int)$t['fee_suspended'] === 1 && $overdue <= 0) {
        q('UPDATE technicians SET fee_suspended = 0, suspended_reason = NULL WHERE id = ?', [$techId]);
        notify('technician', $techId, 'Account active', 'Thank you! We received your fee. You can go online again now.', 'technician/index.php', 'fee');
    }
}

function finance_run(): array
{
    $hourReached = (int)date('G') >= (int)setting('fee_check_hour', 9);
    $ids = q("SELECT id FROM technicians WHERE status = 'approved'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        finance_enforce_one((int)$id, $hourReached);
    }
    // close requests nobody accepted
    $expiry = max(5, (int)setting('request_expiry_minutes', 30));
    $expired = q("SELECT id, customer_id FROM bookings WHERE status = 'searching' AND COALESCE(expires_at, created_at + INTERVAL $expiry MINUTE) < NOW()")->fetchAll();
    foreach ($expired as $b) {
        q("UPDATE bookings SET status = 'expired', chat_locked = 1 WHERE id = ? AND status = 'searching'", [$b['id']]);
        q("UPDATE booking_offers SET status = 'expired' WHERE booking_id = ? AND status IN ('pending','countered')", [$b['id']]);
        booking_refund_to_wallet((int)$b['id']);
        notify('customer', (int)$b['customer_id'], 'Request expired', 'No technician found. Raise the price and try again.', 'customer/request.php', 'booking');
    }
    schedule_run();
    nf_housekeeping();
    try {
        av_tick();
    } catch (Throwable $e) {
        error_log('BulaoJi AI verification tick failed: ' . $e->getMessage());
    }
    // mark stale technicians offline and end ringing calls
    q("UPDATE technicians SET is_online = 0 WHERE is_online = 1 AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 30 MINUTE)");
    q("UPDATE calls SET status = 'missed' WHERE status = 'ringing' AND created_at < NOW() - INTERVAL 1 MINUTE");
    set_setting('last_fee_run', (string)time());
    return ['technicians_checked' => count($ids), 'requests_expired' => count($expired), 'suspend_hour_reached' => $hourReached];
}

function finance_maybe_run(): void
{
    // scheduled orders need a finer clock than the fee check
    if (time() - (int)setting('last_schedule_run', 0) >= 60) {
        try {
            set_setting('last_schedule_run', (string)time());
            schedule_run();
        } catch (Throwable $e) {
            error_log('BulaoJi schedule run failed: ' . $e->getMessage());
        }
    }
    $last = (int)setting('last_fee_run', 0);
    if (time() - $last < 600) {
        return;
    }
    try {
        set_setting('last_fee_run', (string)time()); // claim first so parallel requests skip
        finance_run();
    } catch (Throwable $e) {
        error_log('BulaoJi finance run failed: ' . $e->getMessage());
    }
}
