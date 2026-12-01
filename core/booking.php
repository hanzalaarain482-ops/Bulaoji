<?php
/**
 * Booking (order) life cycle, inDrive style:
 * searching -> (technicians offer / customer counters) -> accepted -> arrived -> in_progress -> completed
 * Customer can cancel before work starts. If a technician cancels, the request goes back to "searching".
 * When an order is completed or cancelled the chat is locked forever and the order moves to history.
 */

function booking_load(int $id): ?array
{
    return q_one(
        'SELECT b.*, c.name AS category_name, c.icon AS category_icon,
                u.name AS customer_name, u.phone AS customer_phone,
                t.name AS tech_name, t.phone AS tech_phone, t.rating AS tech_rating, t.rating_count AS tech_rating_count,
                t.current_lat AS tech_lat, t.current_lng AS tech_lng, t.avatar AS tech_avatar, t.last_seen_at AS tech_seen, t.level AS tech_level
         FROM bookings b
         LEFT JOIN categories c ON c.id = b.category_id
         LEFT JOIN users u ON u.id = b.customer_id
         LEFT JOIN technicians t ON t.id = b.technician_id
         WHERE b.id = ?',
        [$id]
    );
}

/** Loads a booking only if $me takes part in it (admins can see everything). */
function booking_for(int $id, array $me): ?array
{
    $b = booking_load($id);
    if (!$b) {
        return null;
    }
    if ($me['type'] === 'admin'
        || ($me['type'] === 'customer' && (int)$b['customer_id'] === $me['id'])
        || ($me['type'] === 'technician' && (int)$b['technician_id'] === $me['id'])) {
        return $b;
    }
    return null;
}

function customer_open_booking(int $customerId): ?array
{
    return q_one("SELECT id, status FROM bookings WHERE customer_id = ? AND status IN ('searching','accepted','arrived','in_progress') ORDER BY id DESC LIMIT 1", [$customerId]);
}

function technician_active_job(int $techId): ?array
{
    return q_one("SELECT id, status FROM bookings WHERE technician_id = ? AND status IN ('accepted','arrived','in_progress') ORDER BY id DESC LIMIT 1", [$techId]);
}

function booking_create(int $customerId, array $data): int
{
    $scheduled = null;
    if (!empty($data['scheduled_at'])) {
        if (setting('schedule_enabled', '1') !== '1') {
            throw new RuntimeException('Scheduled booking is off right now.');
        }
        $ts = strtotime((string)$data['scheduled_at']);
        $minTs = time() + max(15, (int)setting('schedule_min_minutes', 60)) * 60 - 120;
        $maxTs = time() + max(1, (int)setting('schedule_max_days', 7)) * 86400;
        if (!$ts || $ts < $minTs) {
            throw new RuntimeException('Schedule at least ' . (int)setting('schedule_min_minutes', 60) . ' minutes from now.');
        }
        if ($ts > $maxTs) {
            throw new RuntimeException('Only ' . (int)setting('schedule_max_days', 7) . ' days ahead can be scheduled.');
        }
        if ((int)q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND scheduled_at IS NOT NULL AND status IN ('searching','booked')", [$customerId]) >= 3) {
            throw new RuntimeException('You already have 3 scheduled orders.');
        }
        $scheduled = date('Y-m-d H:i:s', $ts);
    } elseif (customer_open_booking($customerId)) {
        throw new RuntimeException('You already have an order in progress. Complete or cancel it first.');
    }
    $est = fare_estimate((int)$data['category_id'], (float)$data['lat'], (float)$data['lng']);
    if (!$est['ok']) {
        throw new RuntimeException($est['error']);
    }
    $price = (int)$data['price'];
    if ($price < $est['min_allowed']) {
        throw new RuntimeException('The price must be at least ' . money($est['min_allowed']) . '.');
    }
    if ($price > $est['suggested'] * 5) {
        throw new RuntimeException('The price is too high, please check again.');
    }
    $promo = null;
    if (!empty($data['promo'])) {
        $promo = promo_check((string)$data['promo'], $customerId, (float)$price, (int)$data['category_id']);
        if (!$promo['ok']) {
            throw new RuntimeException($promo['error']);
        }
    }
    $expiry = max(5, (int)setting('request_expiry_minutes', 30));
    $expiresSql = 'NOW() + INTERVAL ' . $expiry . ' MINUTE';
    $expiresParam = [];
    if ($scheduled) {
        // bargaining stays open until shortly before the scheduled time
        $expiresSql = 'GREATEST(NOW() + INTERVAL 30 MINUTE, ? - INTERVAL 20 MINUTE)';
        $expiresParam = [$scheduled];
    }
    q("INSERT INTO bookings (customer_id, category_id, problem_details, customer_address, customer_lat, customer_lng, customer_live_lat, customer_live_lng,
            customer_price, suggested_price, distance_km, customer_image_path, status, expires_at, scheduled_at, surge_multiplier, surge_reason, promo_id, discount)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'searching', $expiresSql, ?, ?, ?, ?, ?)", array_merge([
        $customerId, $data['category_id'], $data['problem'], $data['address'], $data['lat'], $data['lng'], $data['lat'], $data['lng'],
        $price, $est['suggested'], $est['nearest_km'], $data['image'] ?? null,
    ], $expiresParam, [$scheduled, $est['surge'], $est['surge_label'] !== '' ? mb_substr($est['surge_label'], 0, 60) : null, $promo ? $promo['promo']['id'] : null, $promo ? $promo['discount'] : 0]));
    $id = (int)db()->lastInsertId();
    if ($promo) {
        q('INSERT INTO promo_redemptions (promo_id, customer_id, booking_id, discount) VALUES (?, ?, ?, ?)', [$promo['promo']['id'], $customerId, $id, $promo['discount']]);
        q('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ?', [$promo['promo']['id']]);
    }
    nf_booking_created($id, $customerId, $data);
    fr_booking_created($id, $customerId, $data);
    $nb = q_one('SELECT customer_price, is_emergency, preferred_technician_id FROM bookings WHERE id = ?', [$id]);
    $price = (int)$nb['customer_price'];
    $cat = q_val('SELECT name FROM categories WHERE id = ?', [$data['category_id']]);
    $when = $scheduled ? ' · ' . schedule_label($scheduled) : '';
    foreach (nearby_technicians((int)$data['category_id'], (float)$data['lat'], (float)$data['lng']) as $t) {
        // the favourite technician gets it first; others see it in their feed a little later
        if ($nb['preferred_technician_id'] && (int)$nb['preferred_technician_id'] !== (int)$t['id']) {
            continue;
        }
        // better levels hear about it first (emergency requests go to everybody at once)
        if (!(int)$nb['is_emergency'] && level_delay_seconds($t['level'] ?? 'bronze') > 0) {
            continue;
        }
        if ((int)$t['id'] === (int)$nb['preferred_technician_id']) {
            continue; // already told by nf_booking_created()
        }
        notify('technician', (int)$t['id'], ((int)$nb['is_emergency'] ? '🚨 EMERGENCY request: ' : ($scheduled ? 'Scheduled request: ' : 'New request: ')) . $cat, round((float)$t['distance'], 1) . ' km door, customer offer ' . money($price) . $when, 'technician/index.php', 'request');
    }
    return $id;
}

/**
 * Final step of bargaining. $price is the agreed amount. Runs in a transaction so two
 * technicians can never get the same order.
 */
function booking_assign(int $bookingId, int $offerId, string $acceptedBy): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $b = q_one("SELECT * FROM bookings WHERE id = ? FOR UPDATE", [$bookingId]);
        if (!$b || $b['status'] !== 'searching') {
            throw new RuntimeException('This request is no longer available.');
        }
        $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ? FOR UPDATE", [$offerId, $bookingId]);
        if (!$o || !in_array($o['status'], ['pending', 'countered'], true)) {
            throw new RuntimeException('This offer is no longer valid.');
        }
        if ($acceptedBy === 'customer' && $o['last_by'] !== 'technician') {
            throw new RuntimeException('Wait for the technician’s reply.');
        }
        if ($acceptedBy === 'technician' && $o['last_by'] !== 'customer') {
            throw new RuntimeException('Wait for the customer’s reply.');
        }
        $tech = q_one("SELECT id, status, fee_suspended FROM technicians WHERE id = ? FOR UPDATE", [$o['technician_id']]);
        if (!$tech || $tech['status'] !== 'approved' || (int)$tech['fee_suspended'] === 1) {
            throw new RuntimeException('This technician is not available right now.');
        }
        $future = $b['scheduled_at'] && strtotime($b['scheduled_at']) > time() + max(10, (int)setting('schedule_start_before_min', 45)) * 60;
        if (!$future && technician_active_job((int)$o['technician_id'])) {
            throw new RuntimeException('The technician went to another order.');
        }
        if ($future && q_val("SELECT COUNT(*) FROM bookings WHERE technician_id = ? AND status = 'booked' AND ABS(TIMESTAMPDIFF(MINUTE, scheduled_at, ?)) < 120", [$o['technician_id'], $b['scheduled_at']])) {
            throw new RuntimeException('The technician has another scheduled order at that time.');
        }
        $price = $acceptedBy === 'customer' ? (float)$o['tech_price'] : (float)$o['customer_counter'];
        q("UPDATE bookings SET status = ?, technician_id = ?, final_price = ?, technician_price = ?, accepted_at = NOW() WHERE id = ?", [
            $future ? 'booked' : 'accepted', $o['technician_id'], $price, $price, $bookingId,
        ]);
        q("UPDATE booking_offers SET status = 'accepted' WHERE id = ?", [$offerId]);
        q("UPDATE booking_offers SET status = 'rejected' WHERE booking_id = ? AND id <> ? AND status IN ('pending','countered')", [$bookingId, $offerId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    promo_reprice($bookingId);
    nf_after_assign($bookingId);
    if (!$future) {
        auto_msg_on_the_way($bookingId); // "I'm coming" in the customer's language
    }
    if ($future) {
        $when = schedule_label($b['scheduled_at']);
        notify('technician', (int)$o['technician_id'], 'Scheduled order confirm! ' . money($price), $when . ' · Order #' . $bookingId . '. You will be reminded before the time.', 'technician/index.php', 'booking');
        notify('customer', (int)$b['customer_id'], 'Booking confirm ✅', $when . ' the technician will come. Agreed price: ' . money($price) . '.', 'customer/ride.php?id=' . $bookingId, 'booking');
    } else {
        notify('technician', (int)$o['technician_id'], 'Got the order! ' . money($price), 'Go to the customer location. Order #' . $bookingId, 'technician/job.php?id=' . $bookingId, 'booking');
        notify('customer', (int)$b['customer_id'], 'Technician is on the way', 'Agreed price: ' . money($price) . '. See live location.', 'customer/ride.php?id=' . $bookingId, 'booking');
    }
    return ['price' => $price, 'booked' => $future];
}

function booking_set_status(array $b, string $status, array $me, string $reason = ''): void
{
    $id = (int)$b['id'];
    $allowed = [
        'technician' => ['booked' => ['cancelled'], 'accepted' => ['arrived', 'cancelled'], 'arrived' => ['in_progress', 'cancelled'], 'in_progress' => ['completed']],
        'customer' => ['searching' => ['cancelled'], 'booked' => ['cancelled'], 'accepted' => ['cancelled'], 'arrived' => ['cancelled']],
        'admin' => ['searching' => ['cancelled'], 'booked' => ['cancelled'], 'accepted' => ['cancelled', 'completed'], 'arrived' => ['cancelled', 'completed'], 'in_progress' => ['cancelled', 'completed']],
    ];
    if (!in_array($status, $allowed[$me['type']][$b['status']] ?? [], true)) {
        throw new RuntimeException('This step is not possible right now.');
    }
    if ($me['type'] === 'technician' && photos_required()) {
        $photos = booking_photos($id);
        if ($status === 'in_progress' && !$photos['before']) {
            throw new RuntimeException('Add the "Before" photo before starting the job.');
        }
        if ($status === 'completed' && !$photos['after']) {
            throw new RuntimeException('Add the "After" photo before completing the job.');
        }
    }
    $stamp = ['arrived' => 'arrived_at', 'in_progress' => 'started_at', 'completed' => 'completed_at', 'cancelled' => 'cancelled_at'][$status];

    // a technician cancelling sends the request back to the market (customer keeps waiting)
    if ($me['type'] === 'technician' && $status === 'cancelled') {
        $exp = $b['scheduled_at'] && strtotime($b['scheduled_at']) > time() + 3600 ? date('Y-m-d H:i:s', strtotime($b['scheduled_at']) - 1200) : date('Y-m-d H:i:s', time() + 1200);
        q("UPDATE bookings SET status = 'searching', technician_id = NULL, final_price = NULL, accepted_at = NULL, arrived_at = NULL, expires_at = ? WHERE id = ? AND status = ?", [$exp, $id, $b['status']]);
        q('INSERT INTO tech_cancellations (technician_id, booking_id, reason) VALUES (?, ?, ?)', [$me['id'], $id, mb_substr($reason, 0, 250) ?: null]);
        tech_autoblock_check((int)$me['id']);
        q("UPDATE booking_offers SET status = 'withdrawn' WHERE booking_id = ? AND technician_id = ?", [$id, $me['id']]);
        q('INSERT IGNORE INTO booking_declines (booking_id, technician_id) VALUES (?, ?)', [$id, $me['id']]);
        q("UPDATE calls SET status = 'ended' WHERE booking_id = ? AND status IN ('ringing','accepted')", [$id]);
        notify('customer', (int)$b['customer_id'], 'Technician cancelled', 'Don’t worry, we are looking for a new technician.' . ($reason ? ' Reason: ' . $reason : ''), 'customer/ride.php?id=' . $id, 'booking');
        return;
    }

    if ($status === 'completed') {
        nf_before_complete($id);
    }
    $lock = in_array($status, ['completed', 'cancelled'], true) ? ', chat_locked = 1' : '';
    $extra = $status === 'cancelled' ? ', cancelled_by = ' . db()->quote($me['type']) . ', cancel_reason = ' . db()->quote(mb_substr($reason, 0, 250)) : '';
    $st = q("UPDATE bookings SET status = ?, $stamp = NOW() $lock $extra WHERE id = ? AND status = ?", [$status, $id, $b['status']]);
    if ($st->rowCount() === 0) {
        throw new RuntimeException('The order has been updated, refresh the page.');
    }
    if ($status === 'cancelled') {
        q("UPDATE booking_offers SET status = 'expired' WHERE booking_id = ? AND status IN ('pending','countered')", [$id]);
        booking_refund_to_wallet($id);
    }
    if (in_array($status, ['completed', 'cancelled'], true)) {
        q("UPDATE calls SET status = 'ended' WHERE booking_id = ? AND status IN ('ringing','accepted')", [$id]);
    }
    if ($status === 'completed') {
        finance_record_commission($id);
        $b = array_merge($b, q_one('SELECT * FROM bookings WHERE id = ?', [$id]) ?: []);
    }
    nf_after_status($b, $status, $me);

    $msgs = [
        'arrived' => ['customer', 'Technician has arrived', $b['tech_name'] . ' is at your location.'],
        'in_progress' => ['customer', 'Job started', 'The technician has started the job.'],
        'completed' => ['customer', 'Order completed', 'Thank you! ' . (booking_cash_due($b) > 0 ? money(booking_cash_due($b)) . ' is due. Please pay and give a rating.' : 'Payment done. Please give a rating.')],
    ];
    if (isset($msgs[$status])) {
        notify($msgs[$status][0], (int)$b['customer_id'], $msgs[$status][1], $msgs[$status][2], 'customer/ride.php?id=' . $id, 'booking');
    }
    if ($status === 'cancelled' && $b['technician_id'] && $me['type'] !== 'technician') {
        notify('technician', (int)$b['technician_id'], 'Order cancelled', 'Order #' . $id . ' has been cancelled.' . ($reason ? ' Reason: ' . $reason : ''), 'technician/index.php', 'booking');
    }
    if ($status === 'cancelled' && $me['type'] === 'admin') {
        notify('customer', (int)$b['customer_id'], 'Order cancel', 'Admin cancelled order #' . $id . '.', 'customer/history.php', 'booking');
    }
}

/** Data the customer screen and technician screen poll every few seconds. */
function booking_state(array $b, array $me): array
{
    $state = [
        'id' => (int)$b['id'],
        'status' => $b['status'],
        'status_label' => booking_status_label($b['status'])[0],
        'price' => (float)$b['customer_price'],
        'final_price' => $b['final_price'] !== null ? (float)$b['final_price'] : null,
        'closed' => booking_is_closed($b),
        'scheduled_at' => $b['scheduled_at'],
        'scheduled_label' => $b['scheduled_at'] ? schedule_label($b['scheduled_at']) : null,
        'surge' => (float)$b['surge_multiplier'],
        'surge_label' => $b['surge_reason'],
        'discount' => (float)$b['discount'],
        'wallet_used' => (float)$b['wallet_used'],
        'online_paid' => (float)$b['online_paid'],
        'cash_due' => booking_cash_due($b),
        'emergency' => (int)($b['is_emergency'] ?? 0) === 1,
        'emergency_fee' => (float)($b['emergency_fee'] ?? 0),
        'voice' => !empty($b['voice_path']) ? upload_url($b['voice_path']) : null,
        'billed' => (float)($b['billed_amount'] ?? 0),
        'billed_via' => $b['billed_via'] ?? null,
        'paylater' => (int)($b['paylater_requested'] ?? 0),
        'paylater_ok' => $me['type'] === 'customer' && in_array($b['status'], ['accepted', 'arrived', 'in_progress'], true) && paylater_allowed($b),
        'company' => corporate_for((int)$b['customer_id'])['name'] ?? null,
        'amc' => !empty($b['amc_sub_id']) ? (string)q_val('SELECT p.name FROM nf_amc_subs s JOIN nf_amc_plans p ON p.id = s.plan_id WHERE s.id = ?', [$b['amc_sub_id']]) : null,
        'favourite' => !empty($b['preferred_technician_id']),
        'customer' => ['lat' => (float)($b['customer_live_lat'] ?: $b['customer_lat']), 'lng' => (float)($b['customer_live_lng'] ?: $b['customer_lng']), 'pickup_lat' => (float)$b['customer_lat'], 'pickup_lng' => (float)$b['customer_lng']],
        'unread_chat' => 0,
    ];
    if ($b['technician_id'] && !booking_is_closed($b)) {
        $state['tech'] = [
            'id' => (int)$b['technician_id'], 'name' => $b['tech_name'], 'rating' => (float)$b['tech_rating'], 'rating_count' => (int)$b['tech_rating_count'],
            'level' => $b['tech_level'] ?? 'bronze',
            'lat' => $b['tech_lat'] !== null ? (float)$b['tech_lat'] : null, 'lng' => $b['tech_lng'] !== null ? (float)$b['tech_lng'] : null,
        ];
        if ($b['tech_lat'] !== null && $b['customer_lat'] !== null) {
            $km = distance_km((float)$b['tech_lat'], (float)$b['tech_lng'], (float)$state['customer']['lat'], (float)$state['customer']['lng']);
            $state['tech']['km'] = round($km, 1);
            $state['tech']['eta'] = eta_minutes($km);
            if ($b['status'] === 'accepted') {
                $r = booking_route($b);
                if ($r) {
                    $state['tech']['km'] = $r['km'];
                    $state['tech']['eta'] = $r['min'];
                    $state['route'] = ['polyline' => $r['polyline'], 'source' => $r['source']];
                }
            }
        }
        $state['unread_chat'] = (int)q_val('SELECT COUNT(*) FROM chat WHERE booking_id = ? AND receiver_type = ? AND receiver_id = ? AND is_read = 0', [$b['id'], $me['type'], $me['id']]);
    }
    if ($me['type'] === 'customer' && $b['status'] === 'searching') {
        $state['offers'] = array_map(static function ($o) {
            return [
                'id' => (int)$o['id'], 'tech_name' => $o['name'], 'rating' => (float)$o['rating'], 'rating_count' => (int)$o['rating_count'],
                'jobs' => (int)$o['jobs'], 'price' => (float)$o['tech_price'], 'counter' => $o['customer_counter'] !== null ? (float)$o['customer_counter'] : null,
                'last_by' => $o['last_by'], 'km' => $o['distance_km'] !== null ? (float)$o['distance_km'] : null, 'eta' => (int)$o['eta_min'],
                'level' => $o['level'],
            ];
        }, q("SELECT o.*, t.name, t.rating, t.rating_count, t.level,
                     (SELECT COUNT(*) FROM bookings x WHERE x.technician_id = t.id AND x.status = 'completed') AS jobs
              FROM booking_offers o JOIN technicians t ON t.id = o.technician_id
              WHERE o.booking_id = ? AND o.status IN ('pending','countered') AND o.updated_at > NOW() - INTERVAL 10 MINUTE
              ORDER BY o.tech_price ASC", [$b['id']])->fetchAll());
        $state['nearby'] = count(nearby_technicians((int)$b['category_id'], (float)$b['customer_lat'], (float)$b['customer_lng']));
    }
    if ($b['status'] === 'completed') {
        $state['rated'] = (bool)q_val('SELECT COUNT(*) FROM reviews WHERE booking_id = ?', [$b['id']]);
    }
    $ph = booking_photos((int)$b['id']);
    $state['photos'] = ['before' => array_map(static fn($p) => upload_url($p['file_path']), $ph['before']), 'after' => array_map(static fn($p) => upload_url($p['file_path']), $ph['after'])];
    return $state;
}

function booking_rate(array $b, int $rating, string $comment): void
{
    if ($b['status'] !== 'completed' || !$b['technician_id']) {
        throw new RuntimeException('Rating only on completed orders.');
    }
    $rating = max(1, min(5, $rating));
    q('INSERT IGNORE INTO reviews (booking_id, customer_id, technician_id, rating, comment) VALUES (?, ?, ?, ?, ?)', [
        $b['id'], $b['customer_id'], $b['technician_id'], $rating, mb_substr($comment, 0, 1000),
    ]);
    q('UPDATE technicians t SET rating = (SELECT ROUND(AVG(rating), 2) FROM reviews WHERE technician_id = t.id), rating_count = (SELECT COUNT(*) FROM reviews WHERE technician_id = t.id) WHERE id = ?', [$b['technician_id']]);
    tech_refresh_level((int)$b['technician_id']);
    tech_autoblock_check((int)$b['technician_id']);
    notify('technician', (int)$b['technician_id'], 'New rating: ' . $rating . '★', $comment !== '' ? mb_substr($comment, 0, 120) : 'A customer rated you.', 'technician/history.php', 'review');
}

/** Road route for an order where the technician is on the way (cached on the booking for 60 s). */
function booking_route(array $b): ?array
{
    if ($b['tech_lat'] === null || $b['customer_lat'] === null) {
        return null;
    }
    if ($b['route_checked_at'] && strtotime($b['route_checked_at']) > time() - 60 && $b['route_km'] !== null) {
        return ['km' => (float)$b['route_km'], 'min' => (int)$b['route_eta_min'], 'polyline' => $b['route_polyline'], 'source' => 'cache'];
    }
    $lat = (float)($b['customer_live_lat'] ?: $b['customer_lat']);
    $lng = (float)($b['customer_live_lng'] ?: $b['customer_lng']);
    $r = route_between((float)$b['tech_lat'], (float)$b['tech_lng'], $lat, $lng);
    q('UPDATE bookings SET route_km = ?, route_eta_min = ?, route_polyline = ?, route_checked_at = NOW() WHERE id = ?', [$r['km'], $r['min'], $r['polyline'], $b['id']]);
    return $r;
}
