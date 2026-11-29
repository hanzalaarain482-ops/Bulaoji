<?php
/**
 * v3 business features: testing mode, surge pricing, promo codes, referrals, technician levels,
 * auto-block, subscription plans, scheduled bookings, SOS, before/after photos, language.
 */

// ------------------------------------------------------------------ testing / live mode
function bj_testing_mode(): bool
{
    return setting('app_mode', 'live') === 'testing';
}

// ------------------------------------------------------------------ surge pricing
/** @return array [multiplier, reason] reason is shown to customers, e.g. "Raat 1.2x" */
function surge_now(float $lat, float $lng): array
{
    if (setting('surge_enabled', '1') !== '1') {
        return [1.0, ''];
    }
    $m = 1.0;
    $reasons = [];
    $h = (int)date('G');
    $start = (int)setting('surge_night_start', 23);
    $end = (int)setting('surge_night_end', 6);
    $night = $start > $end ? ($h >= $start || $h < $end) : ($h >= $start && $h < $end);
    if ($night && (float)setting('surge_night_multiplier', 1.2) > 1) {
        $m = max($m, (float)setting('surge_night_multiplier', 1.2));
        $reasons[] = 'Raat';
    }
    if (setting('surge_rain_on', '0') === '1' || is_raining_at($lat, $lng)) {
        $rain = (float)setting('surge_rain_multiplier', 1.5);
        if ($rain > 1) {
            $m = $night ? $m + ($rain - 1) : max($m, $rain);
            $reasons[] = 'Barish';
        }
    }
    $m = min($m, max(1.0, (float)setting('surge_max', 1.5)));
    $m = round($m, 2);
    return [$m, $m > 1 ? implode(' + ', $reasons) . ' ' . rtrim(rtrim(number_format($m, 2), '0'), '.') . 'x' : ''];
}

// ------------------------------------------------------------------ promo codes
/**
 * Validates a promo for a customer and a price. Returns ['ok'=>true, 'promo'=>row, 'discount'=>int] or ['ok'=>false,'error'=>..]
 */
function promo_check(string $code, int $customerId, float $price, int $categoryId): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return ['ok' => false, 'error' => 'Promo code likhein.'];
    }
    $p = q_one("SELECT * FROM promo_codes WHERE code = ? AND status = 'active'", [$code]);
    if (!$p || (!empty($p['festival']) && !feature_on('festival'))) {
        return ['ok' => false, 'error' => 'Ye promo code sahi nahi.'];
    }
    if ($p['starts_at'] && strtotime($p['starts_at']) > time()) {
        return ['ok' => false, 'error' => 'Ye promo abhi shuru nahi hua.'];
    }
    if ($p['ends_at'] && strtotime($p['ends_at']) < time()) {
        return ['ok' => false, 'error' => 'Ye promo khatam ho chuka hai.'];
    }
    if ($p['usage_limit'] !== null && (int)$p['used_count'] >= (int)$p['usage_limit']) {
        return ['ok' => false, 'error' => 'Ye promo poora istemal ho chuka hai.'];
    }
    if ($p['category_id'] && (int)$p['category_id'] !== $categoryId) {
        return ['ok' => false, 'error' => 'Ye promo is service par nahi lagta.'];
    }
    if ($price < (float)$p['min_order']) {
        return ['ok' => false, 'error' => 'Ye promo kam se kam ' . money($p['min_order']) . ' ke order par lagta hai.'];
    }
    $used = (int)q_val('SELECT COUNT(*) FROM promo_redemptions WHERE promo_id = ? AND customer_id = ?', [$p['id'], $customerId]);
    if ($used >= max(1, (int)$p['per_user_limit'])) {
        return ['ok' => false, 'error' => 'Aap ye promo pehle istemal kar chuke hain.'];
    }
    if ((int)$p['new_users_only'] === 1 && q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'completed'", [$customerId]) > 0) {
        return ['ok' => false, 'error' => 'Ye promo sirf pehle order ke liye hai.'];
    }
    $d = $p['discount_type'] === 'percent' ? $price * (float)$p['discount_value'] / 100 : (float)$p['discount_value'];
    if ($p['max_discount'] !== null && (float)$p['max_discount'] > 0) {
        $d = min($d, (float)$p['max_discount']);
    }
    $d = (int)floor(min($d, $price * 0.9));
    if ($d <= 0) {
        return ['ok' => false, 'error' => 'Is order par discount nahi banta.'];
    }
    return ['ok' => true, 'promo' => $p, 'discount' => $d, 'label' => $p['title'] ?: $p['code']];
}

/** Recalculates the promo discount after the final price is agreed (percent promos follow the price). */
function promo_reprice(int $bookingId): void
{
    $b = q_one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
    if (!$b || !$b['promo_id']) {
        return;
    }
    $p = q_one('SELECT * FROM promo_codes WHERE id = ?', [$b['promo_id']]);
    if (!$p) {
        return;
    }
    $price = (float)($b['final_price'] ?? $b['customer_price']);
    $d = $p['discount_type'] === 'percent' ? $price * (float)$p['discount_value'] / 100 : (float)$p['discount_value'];
    if ($p['max_discount'] !== null && (float)$p['max_discount'] > 0) {
        $d = min($d, (float)$p['max_discount']);
    }
    $d = (int)floor(min($d, $price * 0.9));
    q('UPDATE bookings SET discount = ? WHERE id = ?', [$d, $bookingId]);
    q('UPDATE promo_redemptions SET discount = ? WHERE booking_id = ?', [$d, $bookingId]);
}

// ------------------------------------------------------------------ referrals
function make_referral_code(string $table, string $name): string
{
    $base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'BJ', 0, 4));
    for ($i = 0; $i < 20; $i++) {
        $code = $base . random_int(100, 9999);
        if (!q_val("SELECT id FROM `$table` WHERE referral_code = ?", [$code])) {
            return $code;
        }
    }
    return 'BJ' . strtoupper(bin2hex(random_bytes(4)));
}

function ensure_referral_code(string $type, int $id): string
{
    $table = $type === 'technician' ? 'technicians' : 'users';
    $row = q_one("SELECT name, referral_code FROM `$table` WHERE id = ?", [$id]);
    if (!$row) {
        return '';
    }
    if ($row['referral_code']) {
        return $row['referral_code'];
    }
    $code = make_referral_code($table, (string)$row['name']);
    q("UPDATE `$table` SET referral_code = ? WHERE id = ?", [$code, $id]);
    return $code;
}

function referral_lookup(string $table, string $code): ?int
{
    $code = strtoupper(trim($code));
    if ($code === '' || setting('referral_enabled', '1') !== '1') {
        return null;
    }
    $id = q_val("SELECT id FROM `$table` WHERE referral_code = ?", [$code]);
    return $id ? (int)$id : null;
}

/** After an order is completed: reward the customer's referrer once (first completed order). */
function referral_after_completion(array $b): void
{
    if (setting('referral_enabled', '1') !== '1') {
        return;
    }
    $u = q_one('SELECT id, name, referred_by, referral_rewarded FROM users WHERE id = ?', [$b['customer_id']]);
    if ($u && $u['referred_by'] && (int)$u['referral_rewarded'] === 0) {
        q('UPDATE users SET referral_rewarded = 1 WHERE id = ? AND referral_rewarded = 0', [$u['id']]);
        $bonus = (float)setting('referral_bonus_referrer', 100);
        if ($bonus > 0 && wallet_add('customer', (int)$u['referred_by'], $bonus, 'referral', (int)$u['id'], 'Dost ' . $u['name'] . ' ne pehla order kiya')) {
            notify('customer', (int)$u['referred_by'], 'Referral bonus ' . money($bonus) . '! 🎉', $u['name'] . ' ne BulaoJi par pehla order mukammal kiya. Bonus wallet mein.', 'customer/wallet.php', 'payment');
        }
        $welcome = (float)setting('referral_bonus_new', 100);
        if ($welcome > 0 && wallet_add('customer', (int)$u['id'], $welcome, 'signup_bonus', (int)$u['id'], 'Referral welcome bonus')) {
            notify('customer', (int)$u['id'], 'Welcome bonus ' . money($welcome) . '! 🎁', 'Pehla order mukammal karne ka shukriya. Bonus wallet mein, agle order par istemal karein.', 'customer/wallet.php', 'payment');
        }
    }
    if (!$b['technician_id']) {
        return;
    }
    $t = q_one('SELECT id, name, referred_by, referral_rewarded, jobs_done FROM technicians WHERE id = ?', [$b['technician_id']]);
    if ($t && $t['referred_by'] && (int)$t['referral_rewarded'] === 0 && (int)$t['jobs_done'] >= (int)setting('tech_referral_jobs', 5)) {
        q('UPDATE technicians SET referral_rewarded = 1 WHERE id = ? AND referral_rewarded = 0', [$t['id']]);
        $bonus = (float)setting('tech_referral_bonus', 300);
        if ($bonus > 0) {
            q("INSERT INTO fee_ledger (technician_id, type, amount, ledger_date, note) VALUES (?, 'adjustment', ?, CURDATE(), ?)", [$t['referred_by'], $bonus, 'Referral bonus: ' . $t['name']]);
            notify('technician', (int)$t['referred_by'], 'Referral bonus ' . money($bonus) . '! 🎉', $t['name'] . ' ne ' . (int)setting('tech_referral_jobs', 5) . ' jobs mukammal kar li. Bonus aap ki fee mein se kam kar diya gaya.', 'technician/wallet.php', 'fee');
        }
    }
}

// ------------------------------------------------------------------ technician levels + auto block
const BJ_LEVELS = ['gold' => ['Gold', '🥇', 'bg-amber-100 text-amber-800'], 'silver' => ['Silver', '🥈', 'bg-slate-200 text-slate-700'], 'bronze' => ['Bronze', '🥉', 'bg-orange-100 text-orange-800']];

function level_badge(?string $level): string
{
    if (setting('levels_enabled', '1') !== '1') {
        return '';
    }
    [$label, $emoji, $cls] = BJ_LEVELS[$level ?: 'bronze'] ?? BJ_LEVELS['bronze'];
    return '<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-extrabold ' . $cls . '">' . $emoji . ' ' . $label . '</span>';
}

function tech_refresh_level(int $techId): string
{
    $t = q_one("SELECT id, rating, rating_count, level, (SELECT COUNT(*) FROM bookings b WHERE b.technician_id = technicians.id AND b.status = 'completed') AS done FROM technicians WHERE id = ?", [$techId]);
    if (!$t) {
        return 'bronze';
    }
    $rating = (int)$t['rating_count'] > 0 ? (float)$t['rating'] : 0.0;
    $jobs = (int)$t['done'];
    $level = 'bronze';
    if ($jobs >= (int)setting('level_gold_jobs', 75) && $rating >= (float)setting('level_gold_rating', 4.6)) {
        $level = 'gold';
    } elseif ($jobs >= (int)setting('level_silver_jobs', 20) && $rating >= (float)setting('level_silver_rating', 4.2)) {
        $level = 'silver';
    }
    q('UPDATE technicians SET level = ?, jobs_done = ? WHERE id = ?', [$level, $jobs, $techId]);
    if ($level !== $t['level'] && array_search($level, array_keys(BJ_LEVELS)) < array_search($t['level'], array_keys(BJ_LEVELS))) {
        notify('technician', $techId, 'Mubarak! Aap ' . BJ_LEVELS[$level][0] . ' level par aa gaye ' . BJ_LEVELS[$level][1], 'Ab aap ko requests pehle milengi.', 'technician/profile.php', 'account');
    }
    return $level;
}

/** Seconds a request waits before a technician of this level sees it (better levels first). */
function level_delay_seconds(?string $level): int
{
    if (setting('levels_enabled', '1') !== '1' || bj_testing_mode()) {
        return 0;
    }
    if ($level === 'silver') {
        return max(0, (int)setting('level_delay_silver', 15));
    }
    if ($level === 'gold') {
        return 0;
    }
    return max(0, (int)setting('level_delay_bronze', 30));
}

/** Checks rating and cancellations; warns or suspends automatically. */
function tech_autoblock_check(int $techId): void
{
    if (setting('autoblock_enabled', '1') !== '1') {
        return;
    }
    $t = q_one('SELECT id, name, status, rating, rating_count, warning_note FROM technicians WHERE id = ?', [$techId]);
    if (!$t || $t['status'] !== 'approved') {
        return;
    }
    $minReviews = max(1, (int)setting('autoblock_min_reviews', 10));
    $minRating = (float)setting('autoblock_min_rating', 3.5);
    $warnRating = (float)setting('autoblock_warn_rating', 3.9);
    $days = max(1, (int)setting('autoblock_cancel_days', 7));
    $limit = max(1, (int)setting('autoblock_cancel_limit', 5));
    $cancels = (int)q_val("SELECT COUNT(*) FROM tech_cancellations WHERE technician_id = ? AND created_at > NOW() - INTERVAL $days DAY", [$techId]);

    $reason = null;
    if ((int)$t['rating_count'] >= $minReviews && (float)$t['rating'] < $minRating) {
        $reason = 'Auto-suspended: rating ' . number_format((float)$t['rating'], 1) . ' (' . $minRating . ' se kam).';
    } elseif ($cancels >= $limit) {
        $reason = 'Auto-suspended: ' . $days . ' din mein ' . $cancels . ' orders cancel kiye.';
    }
    if ($reason) {
        q("UPDATE technicians SET status = 'suspended', is_online = 0, admin_note = ? WHERE id = ? AND status = 'approved'", [$reason, $techId]);
        notify('technician', $techId, 'Account suspend', $reason . ' Support se rabta karein.', 'technician/index.php', 'account');
        notify_admins('Technician auto-suspend', $t['name'] . ': ' . $reason, 'admin/technician.php?id=' . $techId);
        return;
    }
    $warn = null;
    if ((int)$t['rating_count'] >= max(3, (int)floor($minReviews / 2)) && (float)$t['rating'] < $warnRating) {
        $warn = 'Warning: aap ki rating ' . number_format((float)$t['rating'], 1) . ' hai. ' . $minRating . ' se kam hui to account suspend ho jayega.';
    } elseif ($cancels >= max(1, $limit - 2)) {
        $warn = 'Warning: ' . $days . ' din mein ' . $cancels . ' cancel. ' . $limit . ' par account suspend ho jayega.';
    }
    if ($warn !== $t['warning_note']) {
        q('UPDATE technicians SET warning_note = ? WHERE id = ?', [$warn, $techId]);
        if ($warn) {
            notify('technician', $techId, 'Warning ⚠️', $warn, 'technician/index.php', 'account');
        }
    }
}

// ------------------------------------------------------------------ subscription plans
function tech_active_plan(int $techId): ?array
{
    return q_one('SELECT s.*, p.name FROM tech_subscriptions s JOIN plans p ON p.id = s.plan_id WHERE s.technician_id = ? AND s.starts_at <= NOW() AND s.ends_at > NOW() ORDER BY s.commission_percent ASC, s.ends_at DESC LIMIT 1', [$techId]);
}

function tech_commission_percent(int $techId): float
{
    $plan = tech_active_plan($techId);
    if ($plan) {
        return max(0.0, min(100.0, (float)$plan['commission_percent']));
    }
    return commission_percent();
}

/** Starts (or extends) a plan for a technician. */
function plan_activate(int $techId, int $planId, string $via, ?int $paymentId = null): void
{
    $p = q_one('SELECT * FROM plans WHERE id = ?', [$planId]);
    if (!$p) {
        return;
    }
    $cur = q_one('SELECT MAX(ends_at) e FROM tech_subscriptions WHERE technician_id = ? AND plan_id = ? AND ends_at > NOW()', [$techId, $planId]);
    $start = $cur && $cur['e'] ? $cur['e'] : date('Y-m-d H:i:s');
    $end = date('Y-m-d H:i:s', strtotime($start) + max(1, (int)$p['days']) * 86400);
    q('INSERT INTO tech_subscriptions (technician_id, plan_id, starts_at, ends_at, amount, commission_percent, paid_via, payment_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
        $techId, $planId, $start, $end, $p['price'], $p['commission_percent'], $via, $paymentId,
    ]);
    notify('technician', $techId, $p['name'] . ' plan active ✅', 'Ab ' . date('d M Y', strtotime($end)) . ' tak sirf ' . rtrim(rtrim((string)$p['commission_percent'], '0'), '.') . '% commission.', 'technician/plans.php', 'account');
}

// ------------------------------------------------------------------ scheduled bookings
/** Turns confirmed scheduled orders into live jobs shortly before their time, and sends reminders. */
function schedule_run(): void
{
    $before = max(10, (int)setting('schedule_start_before_min', 45));
    foreach (q("SELECT id, customer_id, technician_id, scheduled_at FROM bookings WHERE status = 'booked' AND scheduled_at <= NOW() + INTERVAL $before MINUTE")->fetchAll() as $b) {
        if (technician_active_job((int)$b['technician_id'])) {
            continue; // finishing another job; try again on the next run
        }
        q("UPDATE bookings SET status = 'accepted', accepted_at = NOW() WHERE id = ? AND status = 'booked'", [$b['id']]);
        notify('technician', (int)$b['technician_id'], 'Scheduled order ka waqt ho gaya', 'Order #' . $b['id'] . ' (' . date('h:i A', strtotime($b['scheduled_at'])) . '). Customer ki taraf rawana ho jayein.', 'technician/job.php?id=' . $b['id'], 'booking');
        notify('customer', (int)$b['customer_id'], 'Technician aa raha hai', 'Aap ka scheduled order #' . $b['id'] . ' shuru ho gaya. Live location dekhein.', 'customer/ride.php?id=' . $b['id'], 'booking');
    }
    foreach (q("SELECT id, customer_id, technician_id, scheduled_at FROM bookings WHERE status = 'booked' AND reminder_sent = 0 AND scheduled_at <= NOW() + INTERVAL 3 HOUR")->fetchAll() as $b) {
        q('UPDATE bookings SET reminder_sent = 1 WHERE id = ?', [$b['id']]);
        $when = date('h:i A', strtotime($b['scheduled_at']));
        notify('customer', (int)$b['customer_id'], 'Yaad dahani: aaj ' . $when, 'Aap ka scheduled order #' . $b['id'] . ' aaj ' . $when . ' baje hai.', 'customer/ride.php?id=' . $b['id'], 'booking');
        notify('technician', (int)$b['technician_id'], 'Yaad dahani: aaj ' . $when, 'Scheduled order #' . $b['id'] . ' aaj ' . $when . ' baje hai.', 'technician/index.php', 'booking');
    }
}

function schedule_label(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    $ts = strtotime($dt);
    $day = date('Y-m-d', $ts) === date('Y-m-d') ? 'Aaj' : (date('Y-m-d', $ts) === date('Y-m-d', strtotime('+1 day')) ? 'Kal' : date('D d M', $ts));
    return $day . ', ' . date('h:i A', $ts);
}

// ------------------------------------------------------------------ before / after photos
function booking_photos(int $bookingId): array
{
    $out = ['before' => [], 'after' => []];
    foreach (q('SELECT * FROM booking_photos WHERE booking_id = ? ORDER BY id', [$bookingId])->fetchAll() as $p) {
        $out[$p['kind']][] = $p;
    }
    return $out;
}

function photos_required(): bool
{
    return setting('photos_required', '1') === '1';
}

// ------------------------------------------------------------------ language
function bj_lang(): string
{
    if (setting('urdu_enabled', '1') !== '1') {
        return 'roman';
    }
    $l = $_COOKIE['bj_lang'] ?? '';
    return $l === 'ur' ? 'ur' : 'roman';
}
