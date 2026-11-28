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
            json_fail('Map par apni location chunein.');
        }
        if ($address === '') {
            $address = 'Pinned location (' . round($lat, 5) . ', ' . round($lng, 5) . ')';
        }
        if ($problem === '') {
            $problem = 'Customer ne detail nahi likhi';
        }
        $image = save_upload('photo', 'public/bookings', BJ_IMAGE_TYPES, 6);
        $id = booking_create($me['id'], [
            'category_id' => input_int('category_id'), 'lat' => $lat, 'lng' => $lng, 'problem' => $problem,
            'address' => $address, 'price' => input_int('price'), 'image' => $image,
            'scheduled_at' => input('when') === 'later' ? input('scheduled_at') : '', 'promo' => input('promo'),
        ]);
        json_out(['ok' => true, 'id' => $id, 'redirect' => url('customer/ride.php?id=' . $id)]);
    }
    if ($action === 'promo') {
        $r = promo_check(input('code'), $me['id'], (float)input_int('price'), input_int('category_id'));
        json_out($r['ok'] ? ['ok' => true, 'discount' => $r['discount'], 'label' => $r['label'], 'code' => $r['promo']['code']] : ['ok' => false, 'error' => $r['error']]);
    }

    $b = booking_for(input_int('booking_id'), $me);
    if (!$b) {
        json_fail('Order nahi mila.', 404);
    }

    switch ($action) {
        case 'state':
            json_out(['ok' => true, 'state' => booking_state($b, $me)]);

        case 'accept':
            $r = booking_assign((int)$b['id'], input_int('offer_id'), 'customer');
            json_out(['ok' => true, 'price' => $r['price']]);

        case 'counter':
            if ($b['status'] !== 'searching') {
                json_fail('Request ab open nahi.');
            }
            $price = input_int('price');
            $min = fare_round((float)$b['suggested_price'] * (int)setting('min_offer_percent', 70) / 100);
            if ($price < $min) {
                json_fail('Kam se kam ' . money($min) . ' offer karein.');
            }
            $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ? AND status IN ('pending','countered')", [input_int('offer_id'), $b['id']]);
            if (!$o) {
                json_fail('Offer ab available nahi.');
            }
            if ($price >= (float)$o['tech_price']) {
                // customer agrees to (or beats) the technician's price: accept directly
                $r = booking_assign((int)$b['id'], (int)$o['id'], 'customer');
                json_out(['ok' => true, 'accepted' => true, 'price' => $r['price']]);
            }
            q("UPDATE booking_offers SET customer_counter = ?, last_by = 'customer', status = 'countered' WHERE id = ?", [$price, $o['id']]);
            notify('technician', (int)$o['technician_id'], 'Customer ka jawab: ' . money($price), 'Aap ne ' . money($o['tech_price']) . ' kaha tha. Accept ya naya offer dein.', 'technician/index.php', 'offer');
            json_out(['ok' => true]);

        case 'reject':
            $o = q_one("SELECT * FROM booking_offers WHERE id = ? AND booking_id = ?", [input_int('offer_id'), $b['id']]);
            if ($o) {
                q("UPDATE booking_offers SET status = 'rejected' WHERE id = ?", [$o['id']]);
                notify('technician', (int)$o['technician_id'], 'Offer qubool nahi hua', 'Customer ne aap ka ' . money($o['tech_price']) . ' wala offer reject kar diya.', 'technician/index.php', 'offer');
            }
            json_out(['ok' => true]);

        case 'raise':
            if ($b['status'] !== 'searching') {
                json_fail('Request ab open nahi.');
            }
            $price = input_int('price');
            if ($price <= (int)$b['customer_price'] || $price > (float)$b['suggested_price'] * 5) {
                json_fail('Nayi qeemat pehle se zyada honi chahiye.');
            }
            q("UPDATE bookings SET customer_price = ?, expires_at = NOW() + INTERVAL 20 MINUTE WHERE id = ?", [$price, $b['id']]);
            foreach (nearby_technicians((int)$b['category_id'], (float)$b['customer_lat'], (float)$b['customer_lng']) as $t) {
                notify('technician', (int)$t['id'], 'Qeemat barh gayi: ' . money($price), $b['category_name'] . ' request, ' . round((float)$t['distance'], 1) . ' km door', 'technician/index.php', 'request');
            }
            json_out(['ok' => true]);

        case 'cancel':
            booking_set_status($b, 'cancelled', $me, mb_substr(input('reason'), 0, 200));
            json_out(['ok' => true]);

        case 'pay_wallet':
            $used = booking_pay_from_wallet($b, $me['id']);
            json_out(['ok' => true, 'used' => $used]);

        case 'rate':
            booking_rate($b, input_int('rating', 5), input('comment'));
            json_out(['ok' => true]);
    }
    json_fail('Unknown action');
} catch (RuntimeException $e) {
    json_fail($e->getMessage());
} catch (Throwable $e) {
    error_log('BulaoJi customer api: ' . $e->getMessage());
    json_fail('Kuch ghalat ho gaya, dobara try karein.', 500);
}
