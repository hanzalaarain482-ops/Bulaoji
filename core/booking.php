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
                t.current_lat AS tech_lat, t.current_lng AS tech_lng, t.avatar AS tech_avatar, t.last_seen_at AS tech_seen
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
    if (customer_open_booking($customerId)) {
        throw new RuntimeException('Aap ka aik order pehle se chal raha hai. Pehle usay mukammal ya cancel karein.');
    }
    $est = fare_estimate((int)$data['category_id'], (float)$data['lat'], (float)$data['lng']);
    if (!$est['ok']) {
        throw new RuntimeException($est['error']);
    }
    $price = (int)$data['price'];
    if ($price < $est['min_allowed']) {
        throw new RuntimeException('Qeemat kam se kam ' . money($est['min_allowed']) . ' honi chahiye.');
    }
    if ($price > $est['suggested'] * 5) {
        throw new RuntimeException('Qeemat bahut zyada hai, dobara check karein.');
    }
    $expiry = max(5, (int)setting('request_expiry_minutes', 30));
    q("INSERT INTO bookings (customer_id, category_id, problem_details, customer_address, customer_lat, customer_lng, customer_live_lat, customer_live_lng,
            customer_price, suggested_price, distance_km, customer_image_path, status, expires_at)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'searching', NOW() + INTERVAL $expiry MINUTE)", [
        $customerId, $data['category_id'], $data['problem'], $data['address'], $data['lat'], $data['lng'], $data['lat'], $data['lng'],
        $price, $est['suggested'], $est['nearest_km'], $data['image'] ?? null,
    ]);
    $id = (int)db()->lastInsertId();
    $cat = q_val('SELECT name FROM categories WHERE id = ?', [$data['category_id']]);
    foreach (nearby_technicians((int)$data['category_id'], (float)$data['lat'], (float)$data['lng']) as $t) {
        notify('technician', (int)$t['id'], 'Naya request: ' . $cat, round((float)$t['distance'], 1) . ' km door, customer offer ' . money($price), 'technician/index.php', 'request');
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
            throw new RuntimeException('Ye request ab available nahi hai.');
        }
        $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ? FOR UPDATE", [$offerId, $bookingId]);
        if (!$o || !in_array($o['status'], ['pending', 'countered'], true)) {
            throw new RuntimeException('Ye offer ab valid nahi hai.');
        }
        if ($acceptedBy === 'customer' && $o['last_by'] !== 'technician') {
            throw new RuntimeException('Technician ke jawab ka intezar karein.');
        }
        if ($acceptedBy === 'technician' && $o['last_by'] !== 'customer') {
            throw new RuntimeException('Customer ke jawab ka intezar karein.');
        }
        $tech = q_one("SELECT id, status, fee_suspended FROM technicians WHERE id = ? FOR UPDATE", [$o['technician_id']]);
        if (!$tech || $tech['status'] !== 'approved' || (int)$tech['fee_suspended'] === 1) {
            throw new RuntimeException('Ye technician abhi available nahi.');
        }
        if (technician_active_job((int)$o['technician_id'])) {
            throw new RuntimeException('Technician kisi aur order par chala gaya.');
        }
        $price = $acceptedBy === 'customer' ? (float)$o['tech_price'] : (float)$o['customer_counter'];
        q("UPDATE bookings SET status = 'accepted', technician_id = ?, final_price = ?, technician_price = ?, accepted_at = NOW() WHERE id = ?", [
            $o['technician_id'], $price, $price, $bookingId,
        ]);
        q("UPDATE booking_offers SET status = 'accepted' WHERE id = ?", [$offerId]);
        q("UPDATE booking_offers SET status = 'rejected' WHERE booking_id = ? AND id <> ? AND status IN ('pending','countered')", [$bookingId, $offerId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    notify('technician', (int)$o['technician_id'], 'Order mil gaya! ' . money($price), 'Customer ki location par jayein. Order #' . $bookingId, 'technician/job.php?id=' . $bookingId, 'booking');
    notify('customer', (int)$b['customer_id'], 'Technician aa raha hai', 'Qeemat tay: ' . money($price) . '. Live location dekhein.', 'customer/ride.php?id=' . $bookingId, 'booking');
    return ['price' => $price];
}

function booking_set_status(array $b, string $status, array $me, string $reason = ''): void
{
    $id = (int)$b['id'];
    $allowed = [
        'technician' => ['accepted' => ['arrived', 'cancelled'], 'arrived' => ['in_progress', 'cancelled'], 'in_progress' => ['completed']],
        'customer' => ['searching' => ['cancelled'], 'accepted' => ['cancelled'], 'arrived' => ['cancelled']],
        'admin' => ['searching' => ['cancelled'], 'accepted' => ['cancelled', 'completed'], 'arrived' => ['cancelled', 'completed'], 'in_progress' => ['cancelled', 'completed']],
    ];
    if (!in_array($status, $allowed[$me['type']][$b['status']] ?? [], true)) {
        throw new RuntimeException('Ye step abhi possible nahi.');
    }
    $stamp = ['arrived' => 'arrived_at', 'in_progress' => 'started_at', 'completed' => 'completed_at', 'cancelled' => 'cancelled_at'][$status];

    // a technician cancelling sends the request back to the market (customer keeps waiting)
    if ($me['type'] === 'technician' && $status === 'cancelled') {
        q("UPDATE bookings SET status = 'searching', technician_id = NULL, final_price = NULL, accepted_at = NULL, arrived_at = NULL, expires_at = NOW() + INTERVAL 20 MINUTE WHERE id = ? AND status = ?", [$id, $b['status']]);
        q("UPDATE booking_offers SET status = 'withdrawn' WHERE booking_id = ? AND technician_id = ?", [$id, $me['id']]);
        q('INSERT IGNORE INTO booking_declines (booking_id, technician_id) VALUES (?, ?)', [$id, $me['id']]);
        q("UPDATE calls SET status = 'ended' WHERE booking_id = ? AND status IN ('ringing','accepted')", [$id]);
        notify('customer', (int)$b['customer_id'], 'Technician ne cancel kar diya', 'Fikar na karein, hum naya technician dhoond rahe hain.' . ($reason ? ' Wajah: ' . $reason : ''), 'customer/ride.php?id=' . $id, 'booking');
        return;
    }

    $lock = in_array($status, ['completed', 'cancelled'], true) ? ', chat_locked = 1' : '';
    $extra = $status === 'cancelled' ? ', cancelled_by = ' . db()->quote($me['type']) . ', cancel_reason = ' . db()->quote(mb_substr($reason, 0, 250)) : '';
    $st = q("UPDATE bookings SET status = ?, $stamp = NOW() $lock $extra WHERE id = ? AND status = ?", [$status, $id, $b['status']]);
    if ($st->rowCount() === 0) {
        throw new RuntimeException('Order update ho chuka hai, page refresh karein.');
    }
    if ($status === 'cancelled') {
        q("UPDATE booking_offers SET status = 'expired' WHERE booking_id = ? AND status IN ('pending','countered')", [$id]);
    }
    if (in_array($status, ['completed', 'cancelled'], true)) {
        q("UPDATE calls SET status = 'ended' WHERE booking_id = ? AND status IN ('ringing','accepted')", [$id]);
    }
    if ($status === 'completed') {
        finance_record_commission($id);
    }

    $msgs = [
        'arrived' => ['customer', 'Technician pohanch gaya', $b['tech_name'] . ' aap ki location par hai.'],
        'in_progress' => ['customer', 'Kaam shuru', 'Technician ne kaam shuru kar diya.'],
        'completed' => ['customer', 'Order mukammal', 'Shukriya! ' . money($b['final_price']) . ' ada karein aur rating dein.'],
    ];
    if (isset($msgs[$status])) {
        notify($msgs[$status][0], (int)$b['customer_id'], $msgs[$status][1], $msgs[$status][2], 'customer/ride.php?id=' . $id, 'booking');
    }
    if ($status === 'cancelled' && $b['technician_id'] && $me['type'] !== 'technician') {
        notify('technician', (int)$b['technician_id'], 'Order cancel ho gaya', 'Order #' . $id . ' cancel kar diya gaya.' . ($reason ? ' Wajah: ' . $reason : ''), 'technician/index.php', 'booking');
    }
    if ($status === 'cancelled' && $me['type'] === 'admin') {
        notify('customer', (int)$b['customer_id'], 'Order cancel', 'Admin ne order #' . $id . ' cancel kar diya.', 'customer/history.php', 'booking');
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
        'customer' => ['lat' => (float)($b['customer_live_lat'] ?: $b['customer_lat']), 'lng' => (float)($b['customer_live_lng'] ?: $b['customer_lng']), 'pickup_lat' => (float)$b['customer_lat'], 'pickup_lng' => (float)$b['customer_lng']],
        'unread_chat' => 0,
    ];
    if ($b['technician_id'] && !booking_is_closed($b)) {
        $state['tech'] = [
            'id' => (int)$b['technician_id'], 'name' => $b['tech_name'], 'rating' => (float)$b['tech_rating'], 'rating_count' => (int)$b['tech_rating_count'],
            'lat' => $b['tech_lat'] !== null ? (float)$b['tech_lat'] : null, 'lng' => $b['tech_lng'] !== null ? (float)$b['tech_lng'] : null,
        ];
        if ($b['tech_lat'] !== null && $b['customer_lat'] !== null) {
            $km = distance_km((float)$b['tech_lat'], (float)$b['tech_lng'], (float)$state['customer']['lat'], (float)$state['customer']['lng']);
            $state['tech']['km'] = round($km, 1);
            $state['tech']['eta'] = eta_minutes($km);
        }
        $state['unread_chat'] = (int)q_val('SELECT COUNT(*) FROM chat WHERE booking_id = ? AND receiver_type = ? AND receiver_id = ? AND is_read = 0', [$b['id'], $me['type'], $me['id']]);
    }
    if ($me['type'] === 'customer' && $b['status'] === 'searching') {
        $state['offers'] = array_map(static function ($o) {
            return [
                'id' => (int)$o['id'], 'tech_name' => $o['name'], 'rating' => (float)$o['rating'], 'rating_count' => (int)$o['rating_count'],
                'jobs' => (int)$o['jobs'], 'price' => (float)$o['tech_price'], 'counter' => $o['customer_counter'] !== null ? (float)$o['customer_counter'] : null,
                'last_by' => $o['last_by'], 'km' => $o['distance_km'] !== null ? (float)$o['distance_km'] : null, 'eta' => (int)$o['eta_min'],
            ];
        }, q("SELECT o.*, t.name, t.rating, t.rating_count,
                     (SELECT COUNT(*) FROM bookings x WHERE x.technician_id = t.id AND x.status = 'completed') AS jobs
              FROM booking_offers o JOIN technicians t ON t.id = o.technician_id
              WHERE o.booking_id = ? AND o.status IN ('pending','countered') AND o.updated_at > NOW() - INTERVAL 10 MINUTE
              ORDER BY o.tech_price ASC", [$b['id']])->fetchAll());
        $state['nearby'] = count(nearby_technicians((int)$b['category_id'], (float)$b['customer_lat'], (float)$b['customer_lng']));
    }
    if ($b['status'] === 'completed') {
        $state['rated'] = (bool)q_val('SELECT COUNT(*) FROM reviews WHERE booking_id = ?', [$b['id']]);
    }
    return $state;
}

function booking_rate(array $b, int $rating, string $comment): void
{
    if ($b['status'] !== 'completed' || !$b['technician_id']) {
        throw new RuntimeException('Rating sirf mukammal order par.');
    }
    $rating = max(1, min(5, $rating));
    q('INSERT IGNORE INTO reviews (booking_id, customer_id, technician_id, rating, comment) VALUES (?, ?, ?, ?, ?)', [
        $b['id'], $b['customer_id'], $b['technician_id'], $rating, mb_substr($comment, 0, 1000),
    ]);
    q('UPDATE technicians t SET rating = (SELECT ROUND(AVG(rating), 2) FROM reviews WHERE technician_id = t.id), rating_count = (SELECT COUNT(*) FROM reviews WHERE technician_id = t.id) WHERE id = ?', [$b['technician_id']]);
    notify('technician', (int)$b['technician_id'], 'Nayi rating: ' . $rating . '★', $comment !== '' ? mb_substr($comment, 0, 120) : 'Customer ne aap ko rating di.', 'technician/history.php', 'review');
}
