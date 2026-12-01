<?php
/** Customer actions on a request: live state, accept/counter/reject offers, raise price, cancel, rate. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = api_auth(['customer']);
session_write_close();
$action = input('action', 'state');

try {
    if ($action === 'create') {
        if (!is_post()) {
            json_fail('POST only', 405);
        }
        $lat = input_float('lat');
        $lng = input_float('lng');
        $problem = mb_substr(input('problem'), 0, 1000);
        $address = mb_substr(input('address'), 0, 500);
        if ($lat === null || $lng === null) {
            json_fail('Choose your location on the map.');
        }
        if ($address === '') {
            $address = 'Pinned location (' . round($lat, 5) . ', ' . round($lng, 5) . ')';
        }
        $voice = feature_on('voice') ? save_upload('voice', 'public/voice', BJ_AUDIO_TYPES, 8) : null;
        if ($problem === '') {
            $problem = $voice ? '🎤 Problem described in a voice note' : 'The customer did not write details';
        }
        $image = save_upload('photo', 'public/bookings', BJ_IMAGE_TYPES, 6);
        $id = booking_create($me['id'], [
            'category_id' => input_int('category_id'), 'lat' => $lat, 'lng' => $lng, 'problem' => $problem,
            'address' => $address, 'price' => input_int('price'), 'image' => $image,
            'scheduled_at' => input('when') === 'later' ? input('scheduled_at') : '', 'promo' => input('promo'),
            'voice' => $voice, 'emergency' => input('emergency') === '1' && input('when') !== 'later', 'fav' => input_int('fav'),
        ]);
        json_out(['ok' => true, 'id' => $id, 'redirect' => url('customer/ride.php?id=' . $id)]);
    }
    if ($action === 'promo') {
        $r = promo_check(input('code'), $me['id'], (float)input_int('price'), input_int('category_id'));
        json_out($r['ok'] ? ['ok' => true, 'discount' => $r['discount'], 'label' => $r['label'], 'code' => $r['promo']['code']] : ['ok' => false, 'error' => $r['error']]);
    }

    $b = booking_for(input_int('booking_id'), $me);
    if (!$b) {
        json_fail('Order not found.', 404);
    }

    switch ($action) {
        case 'state':
            json_out(['ok' => true, 'state' => booking_state($b, $me)]);

        case 'accept':
            $r = booking_assign((int)$b['id'], input_int('offer_id'), 'customer');
            json_out(['ok' => true, 'price' => $r['price']]);

        case 'counter':
            if ($b['status'] !== 'searching') {
                json_fail('The request is no longer open.');
            }
            $price = input_int('price');
            $min = fare_round((float)$b['suggested_price'] * (int)setting('min_offer_percent', 70) / 100);
            if ($price < $min) {
                json_fail('Offer at least ' . money($min) . '.');
            }
            $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ? AND status IN ('pending','countered')", [input_int('offer_id'), $b['id']]);
            if (!$o) {
                json_fail('The offer is no longer available.');
            }
            if ($price >= (float)$o['tech_price']) {
                // customer agrees to (or beats) the technician's price: accept directly
                $r = booking_assign((int)$b['id'], (int)$o['id'], 'customer');
                json_out(['ok' => true, 'accepted' => true, 'price' => $r['price']]);
            }
            q("UPDATE booking_offers SET customer_counter = ?, last_by = 'customer', status = 'countered' WHERE id = ?", [$price, $o['id']]);
            notify('technician', (int)$o['technician_id'], 'Customer reply: ' . money($price), 'You asked for ' . money($o['tech_price']) . '. Accept or make a new offer.', 'technician/index.php', 'offer');
            json_out(['ok' => true]);

        case 'reject':
            $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ?", [input_int('offer_id'), $b['id']]);
            if ($o) {
                q("UPDATE booking_offers SET status = 'rejected' WHERE id = ?", [$o['id']]);
                notify('technician', (int)$o['technician_id'], 'Offer not accepted', 'The customer rejected your offer of ' . money($o['tech_price']) . '.', 'technician/index.php', 'offer');
            }
            json_out(['ok' => true]);

        case 'raise':
            if ($b['status'] !== 'searching') {
                json_fail('The request is no longer open.');
            }
            $price = input_int('price');
            if ($price <= (int)$b['customer_price'] || $price > (float)$b['suggested_price'] * 5) {
                json_fail('The new price must be higher than before.');
            }
            q("UPDATE bookings SET customer_price = ?, expires_at = NOW() + INTERVAL 20 MINUTE WHERE id = ?", [$price, $b['id']]);
            foreach (nearby_technicians((int)$b['category_id'], (float)$b['customer_lat'], (float)$b['customer_lng']) as $t) {
                notify('technician', (int)$t['id'], 'Price raised: ' . money($price), $b['category_name'] . ' request, ' . round((float)$t['distance'], 1) . ' km door', 'technician/index.php', 'request');
            }
            json_out(['ok' => true]);

        case 'cancel':
            booking_set_status($b, 'cancelled', $me, mb_substr(input('reason'), 0, 200));
            json_out(['ok' => true]);

        case 'pay_wallet':
            $used = booking_pay_from_wallet($b, $me['id']);
            json_out(['ok' => true, 'used' => $used]);

        case 'paylater':
            if (!paylater_allowed($b) || !in_array($b['status'], ['accepted', 'arrived', 'in_progress'], true)) {
                json_fail('Pay later is not possible for this order.');
            }
            $n = input_int('n');
            $n = $n === 0 ? 0 : max(2, min($n, (int)setting('nf_paylater_max_inst', 3)));
            q('UPDATE bookings SET paylater_requested = ? WHERE id = ?', [$n, $b['id']]);
            if ($n && $b['technician_id']) {
                notify('technician', (int)$b['technician_id'], 'Customer chose Pay later', 'Order #' . $b['id'] . ': do not take cash, the full amount will come to your wallet after the job.', 'technician/job.php?id=' . $b['id'], 'payment');
            }
            json_out(['ok' => true, 'n' => $n]);

        case 'favourite':
            if (!feature_on('favourite') || !$b['technician_id']) {
                json_fail('Not available');
            }
            if (q_val('SELECT 1 FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']])) {
                q('DELETE FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], $b['technician_id']]);
                json_out(['ok' => true, 'fav' => false]);
            }
            q('INSERT IGNORE INTO nf_favourites (customer_id, technician_id) VALUES (?, ?)', [$me['id'], $b['technician_id']]);
            json_out(['ok' => true, 'fav' => true]);

        case 'rate':
            booking_rate($b, input_int('rating', 5), input('comment'));
            json_out(['ok' => true]);
    }
    json_fail('Unknown action');
} catch (RuntimeException $e) {
    json_fail($e->getMessage());
} catch (Throwable $e) {
    error_log('BulaoJi customer api: ' . $e->getMessage());
    json_fail('Something went wrong, please try again.', 500);
}
