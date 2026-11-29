<?php
/** Technician actions: go online/offline, see nearby requests, make offers, accept counters, update job status. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['technician']);
session_write_close();
$action = input('action', 'feed');
$tech = q_one('SELECT * FROM technicians WHERE id = ?', [$me['id']]);
if (!$tech) {
    json_fail('Account nahi mila', 404);
}
$blocked = $tech['status'] !== 'approved' ? 'Aap ka account abhi approve nahi hua.' : ((int)$tech['fee_suspended'] === 1 ? BJ_FEE_SUSPEND_MESSAGE : null);

try {
    switch ($action) {
        case 'online':
            $on = input_int('online') === 1;
            if ($on && $blocked) {
                json_fail($blocked, 403);
            }
            $lat = input_float('lat');
            $lng = input_float('lng');
            if ($on && $lat !== null && $lng !== null) {
                q('UPDATE technicians SET is_online = 1, current_lat = ?, current_lng = ?, last_seen_at = NOW() WHERE id = ?', [$lat, $lng, $me['id']]);
            } else {
                q('UPDATE technicians SET is_online = ?, last_seen_at = NOW() WHERE id = ?', [$on ? 1 : 0, $me['id']]);
            }
            attendance_ping((int)$me['id'], $on);
            json_out(['ok' => true, 'online' => $on]);

        case 'feed':
            $job = technician_active_job($me['id']);
            if ($job) {
                json_out(['ok' => true, 'active_job' => (int)$job['id'], 'requests' => []]);
            }
            if ($blocked || !(int)$tech['is_online'] || $tech['current_lat'] === null) {
                json_out(['ok' => true, 'requests' => [], 'online' => (bool)$tech['is_online'], 'blocked' => $blocked]);
            }
            $testing = bj_testing_mode();
            $radius = (float)setting('search_radius_km', 15);
            $delay = level_delay_seconds($tech['level'] ?? 'bronze');
            $favWait = max(0, (int)setting('nf_fav_wait_sec', 60));
            $rows = q("SELECT b.id, b.problem_details, b.customer_address, b.customer_lat, b.customer_lng, b.customer_price, b.created_at, b.customer_image_path,
                              b.scheduled_at, b.surge_reason, b.is_emergency, b.emergency_fee, b.voice_path, b.preferred_technician_id, c.name AS category_name,
                              u.name AS customer_name, o.id AS offer_id, o.tech_price, o.customer_counter, o.last_by, o.status AS offer_status
                       FROM bookings b
                       JOIN users u ON u.id = b.customer_id
                       LEFT JOIN categories c ON c.id = b.category_id
                       LEFT JOIN booking_offers o ON o.booking_id = b.id AND o.technician_id = :tid
                       WHERE b.status = 'searching' AND (:testing = 1 OR b.category_id = :cat)
                         AND (o.id IS NOT NULL OR b.is_emergency = 1 OR b.preferred_technician_id = :tid3 OR b.created_at <= NOW() - INTERVAL $delay SECOND)
                         AND (b.preferred_technician_id IS NULL OR b.preferred_technician_id = :tid4 OR b.created_at <= NOW() - INTERVAL $favWait SECOND)
                         AND NOT EXISTS (SELECT 1 FROM booking_declines d WHERE d.booking_id = b.id AND d.technician_id = :tid2)
                         AND (o.id IS NULL OR o.status IN ('pending','countered'))
                       ORDER BY b.id DESC LIMIT 40", ['tid' => $me['id'], 'tid2' => $me['id'], 'tid3' => $me['id'], 'tid4' => $me['id'], 'cat' => $tech['category_id'], 'testing' => $testing ? 1 : 0])->fetchAll();
            $out = [];
            foreach ($rows as $r) {
                $km = distance_km((float)$tech['current_lat'], (float)$tech['current_lng'], (float)$r['customer_lat'], (float)$r['customer_lng']);
                if ($km > $radius && !$testing) {
                    continue;
                }
                $out[] = [
                    'id' => (int)$r['id'], 'customer' => $r['customer_name'], 'problem' => $r['problem_details'], 'address' => $r['customer_address'],
                    'price' => (float)$r['customer_price'], 'km' => round($km, 1), 'eta' => eta_minutes($km), 'ago' => time_ago($r['created_at']),
                    'photo' => $r['customer_image_path'] ? upload_url($r['customer_image_path']) : null,
                    'service' => $testing ? $r['category_name'] : null,
                    'scheduled' => $r['scheduled_at'] ? schedule_label($r['scheduled_at']) : null,
                    'surge' => $r['surge_reason'],
                    'emergency' => (int)$r['is_emergency'] === 1 ? (int)setting('nf_emergency_minutes', 30) : 0,
                    'voice' => $r['voice_path'] ? upload_url($r['voice_path']) : null,
                    'fav' => (int)$r['preferred_technician_id'] === (int)$me['id'],
                    'offer' => $r['offer_id'] ? ['id' => (int)$r['offer_id'], 'price' => (float)$r['tech_price'], 'counter' => $r['customer_counter'] !== null ? (float)$r['customer_counter'] : null, 'last_by' => $r['last_by']] : null,
                ];
            }
            usort($out, static fn($a, $b) => [$b['fav'], $b['emergency'] > 0, $a['km']] <=> [$a['fav'], $a['emergency'] > 0, $b['km']]);
            $upcoming = array_map(static fn($u) => ['id' => (int)$u['id'], 'when' => schedule_label($u['scheduled_at']), 'customer' => $u['name'], 'address' => $u['customer_address'], 'price' => (float)$u['final_price']],
                q("SELECT b.id, b.scheduled_at, b.customer_address, b.final_price, u.name FROM bookings b JOIN users u ON u.id = b.customer_id WHERE b.technician_id = ? AND b.status = 'booked' ORDER BY b.scheduled_at", [$me['id']])->fetchAll());
            json_out(['ok' => true, 'requests' => $out, 'online' => true, 'upcoming' => $upcoming, 'warning' => $tech['warning_note']]);

        case 'offer':
            if ($blocked) {
                json_fail($blocked, 403);
            }
            $b = bj_testing_mode()
                ? q_one("SELECT * FROM bookings WHERE id = ? AND status = 'searching'", [input_int('booking_id')])
                : q_one("SELECT * FROM bookings WHERE id = ? AND status = 'searching' AND category_id = ?", [input_int('booking_id'), $tech['category_id']]);
            if (!$b) {
                json_fail('Ye request ab available nahi.');
            }
            $laterJob = $b['scheduled_at'] && strtotime($b['scheduled_at']) > time() + 2 * 3600;
            if (!$laterJob && technician_active_job($me['id'])) {
                json_fail('Pehle apna current order mukammal karein.');
            }
            $price = input_int('price');
            if ($price < 50 || $price > max(1000, (float)$b['customer_price'] * 5)) {
                json_fail('Sahi qeemat likhein.');
            }
            $km = $tech['current_lat'] !== null ? distance_km((float)$tech['current_lat'], (float)$tech['current_lng'], (float)$b['customer_lat'], (float)$b['customer_lng']) : null;
            q("INSERT INTO booking_offers (booking_id, technician_id, tech_price, last_by, status, distance_km, eta_min)
               VALUES (?, ?, ?, 'technician', 'pending', ?, ?)
               ON DUPLICATE KEY UPDATE tech_price = VALUES(tech_price), last_by = 'technician', status = 'pending', distance_km = VALUES(distance_km), eta_min = VALUES(eta_min)", [
                $b['id'], $me['id'], $price, $km !== null ? round($km, 2) : null, $km !== null ? eta_minutes($km) : null,
            ]);
            notify('customer', (int)$b['customer_id'], 'Naya offer: ' . money($price), $tech['name'] . ($km !== null ? ' (' . round($km, 1) . ' km, ' . eta_minutes($km) . ' min)' : '') . ' aana chahta hai.', 'customer/ride.php?id=' . $b['id'], 'offer');
            json_out(['ok' => true]);

        case 'accept_counter':
            if ($blocked) {
                json_fail($blocked, 403);
            }
            $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND technician_id = ?", [input_int('offer_id'), $me['id']]);
            if (!$o) {
                json_fail('Offer nahi mila.');
            }
            booking_assign((int)$o['booking_id'], (int)$o['id'], 'technician');
            json_out(['ok' => true, 'redirect' => url('technician/job.php?id=' . $o['booking_id'])]);

        case 'decline':
            $bid = input_int('booking_id');
            q('INSERT IGNORE INTO booking_declines (booking_id, technician_id) VALUES (?, ?)', [$bid, $me['id']]);
            q("UPDATE booking_offers SET status = 'withdrawn' WHERE booking_id = ? AND technician_id = ? AND status IN ('pending','countered')", [$bid, $me['id']]);
            json_out(['ok' => true]);

        case 'job':
            $b = booking_for(input_int('booking_id'), $me);
            if (!$b) {
                json_fail('Order nahi mila', 404);
            }
            json_out(['ok' => true, 'state' => booking_state($b, $me)]);

        case 'photo':
            $b = booking_for(input_int('booking_id'), $me);
            if (!$b || !in_array($b['status'], ['accepted', 'arrived', 'in_progress'], true)) {
                json_fail('Photo sirf chalte order par lag sakti hai.');
            }
            $kind = input('kind') === 'after' ? 'after' : 'before';
            if ((int)q_val('SELECT COUNT(*) FROM booking_photos WHERE booking_id = ? AND kind = ?', [$b['id'], $kind]) >= 4) {
                json_fail('Zyada se zyada 4 photos.');
            }
            $path = save_upload('photo', 'public/jobs', BJ_IMAGE_TYPES, 8);
            if (!$path) {
                json_fail('Photo chunein.');
            }
            q('INSERT INTO booking_photos (booking_id, kind, file_path) VALUES (?, ?, ?)', [$b['id'], $kind, $path]);
            json_out(['ok' => true, 'url' => upload_url($path), 'photos' => booking_state($b, $me)['photos']]);

        case 'status':
            $b = booking_for(input_int('booking_id'), $me);
            if (!$b) {
                json_fail('Order nahi mila', 404);
            }
            booking_set_status($b, input('status'), $me, input('reason'));
            json_out(['ok' => true]);
    }
    json_fail('Unknown action');
} catch (RuntimeException $e) {
    json_fail($e->getMessage());
} catch (Throwable $e) {
    error_log('BulaoJi technician api: ' . $e->getMessage());
    json_fail('Kuch ghalat ho gaya, dobara try karein.', 500);
}
