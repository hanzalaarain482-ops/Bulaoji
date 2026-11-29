<?php
/**
 * Fare suggestion and nearby technician search.
 * Suggested fare = base fare of the service + (per km rate x distance of the nearest online technician),
 * never below the service's minimum fare, rounded to the nearest Rs 10.
 */

const BJ_ONLINE_WINDOW_MIN = 10; // technician counts as online if the app pinged in the last N minutes

function nearby_technicians(int $categoryId, float $lat, float $lng, ?float $radiusKm = null, int $limit = 30): array
{
    if (bj_testing_mode()) {
        // Testing mode: every online technician gets every request (any city, any service)
        return q("SELECT t.id, t.name, t.rating, t.rating_count, t.level, t.current_lat, t.current_lng,
                       (6371 * ACOS(LEAST(1, COS(RADIANS(:lat1)) * COS(RADIANS(t.current_lat)) * COS(RADIANS(t.current_lng) - RADIANS(:lng1))
                        + SIN(RADIANS(:lat2)) * SIN(RADIANS(t.current_lat))))) AS distance
                FROM technicians t
                WHERE t.status = 'approved' AND t.fee_suspended = 0 AND t.is_online = 1 AND t.current_lat IS NOT NULL
                  AND t.last_seen_at >= (NOW() - INTERVAL " . BJ_ONLINE_WINDOW_MIN . " MINUTE)
                  AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.technician_id = t.id AND b.status IN ('accepted','arrived','in_progress'))
                ORDER BY distance ASC LIMIT " . (int)$limit, ['lat1' => $lat, 'lng1' => $lng, 'lat2' => $lat])->fetchAll();
    }
    $radiusKm = $radiusKm ?? (float)setting('search_radius_km', 15);
    $latDelta = $radiusKm / 111.0;
    $lngDelta = $radiusKm / max(0.01, 111.0 * cos(deg2rad($lat)));
    $sql = "SELECT t.id, t.name, t.rating, t.rating_count, t.level, t.current_lat, t.current_lng,
                   (6371 * ACOS(LEAST(1, COS(RADIANS(:lat1)) * COS(RADIANS(t.current_lat)) * COS(RADIANS(t.current_lng) - RADIANS(:lng1))
                    + SIN(RADIANS(:lat2)) * SIN(RADIANS(t.current_lat))))) AS distance
            FROM technicians t
            WHERE t.category_id = :cat AND t.status = 'approved' AND t.fee_suspended = 0 AND t.is_online = 1
              AND t.last_seen_at >= (NOW() - INTERVAL " . BJ_ONLINE_WINDOW_MIN . " MINUTE)
              AND t.current_lat BETWEEN :minLat AND :maxLat AND t.current_lng BETWEEN :minLng AND :maxLng
              AND NOT EXISTS (SELECT 1 FROM bookings b WHERE b.technician_id = t.id AND b.status IN ('accepted','arrived','in_progress'))
            HAVING distance <= :radius
            ORDER BY distance ASC
            LIMIT " . (int)$limit;
    return q($sql, [
        'lat1' => $lat, 'lng1' => $lng, 'lat2' => $lat, 'cat' => $categoryId,
        'minLat' => $lat - $latDelta, 'maxLat' => $lat + $latDelta,
        'minLng' => $lng - $lngDelta, 'maxLng' => $lng + $lngDelta,
        'radius' => $radiusKm,
    ])->fetchAll();
}

function fare_round(float $amount): int
{
    return (int)(round($amount / 10) * 10);
}

function fare_for_distance(array $category, float $km): int
{
    $fare = (float)$category['base_fare'] + (float)$category['per_km'] * $km;
    return fare_round(max((float)$category['min_fare'], $fare));
}

function fare_estimate(int $categoryId, float $lat, float $lng): array
{
    $category = q_one("SELECT * FROM categories WHERE id = ? AND status = 'active'", [$categoryId]);
    if (!$category) {
        return ['ok' => false, 'error' => 'Service not found.'];
    }
    $category = city_category($category, $lat, $lng);
    $techs = nearby_technicians($categoryId, $lat, $lng);
    $nearestKm = $techs ? (float)$techs[0]['distance'] : 3.0; // assume 3 km when nobody is online yet
    if (bj_testing_mode()) {
        $nearestKm = min($nearestKm, 3.0); // testing: technician may be in another city, keep the fare normal
    }
    $base = fare_for_distance($category, $nearestKm);
    // time-of-day price (morning, office hours, evening rush, late night...) then surge (night / rain)
    [$todBase, $todLabel] = tod_apply((float)$base);
    [$surgeOnly, $surgeOnlyLabel] = surge_now($lat, $lng);
    $suggested = fare_round($todBase * $surgeOnly);
    $surge = $base > 0 ? round($suggested / $base, 2) : $surgeOnly;
    $surgeLabel = implode(' + ', array_filter([$todLabel, $surgeOnlyLabel]));
    $minPercent = max(10, min(100, (int)setting('min_offer_percent', 70)));
    return [
        'ok' => true,
        'suggested' => $suggested,
        'base_suggested' => $base,
        'surge' => $surge,
        'surge_label' => $surgeLabel,
        'time_label' => $todLabel,
        'min_allowed' => fare_round($suggested * $minPercent / 100),
        'nearest_km' => round($nearestKm, 1),
        'eta_min' => eta_minutes($nearestKm),
        'tech_count' => count($techs),
        'base_fare' => (float)$category['base_fare'],
        'per_km' => (float)$category['per_km'],
        'city' => $category['_city'] ?? null,
        'emergency_fee' => feature_on('emergency') ? (int)setting('nf_emergency_fee', 300) : 0,
        'markers' => array_map(static fn($t) => ['lat' => (float)$t['current_lat'], 'lng' => (float)$t['current_lng']], array_slice($techs, 0, 15)),
    ];
}

function eta_minutes(float $km): int
{
    $speed = max(5, (float)setting('avg_speed_kmh', 25));
    return max(2, (int)ceil($km / $speed * 60) + 2);
}

/** Labels and colours for booking statuses (old statuses from v1 are mapped too). */
function booking_status_label(string $status): array
{
    $map = [
        'searching' => ['Looking for technicians', 'bg-amber-100 text-amber-800'],
        'booked' => ['Scheduled (confirm)', 'bg-sky-100 text-sky-800'],
        'pending' => ['Pending', 'bg-amber-100 text-amber-800'],
        'accepted' => ['Technician is on the way', 'bg-blue-100 text-blue-800'],
        'arrived' => ['Technician has arrived', 'bg-indigo-100 text-indigo-800'],
        'in_progress' => ['Work in progress', 'bg-violet-100 text-violet-800'],
        'completed' => ['Completed', 'bg-emerald-100 text-emerald-800'],
        'cancelled' => ['Cancelled', 'bg-rose-100 text-rose-800'],
        'expired' => ['No technician found', 'bg-slate-200 text-slate-700'],
    ];
    return $map[$status] ?? [ucfirst(str_replace('_', ' ', $status)), 'bg-slate-100 text-slate-700'];
}

const BJ_ACTIVE_STATUSES = ['accepted', 'arrived', 'in_progress'];
const BJ_CLOSED_STATUSES = ['completed', 'cancelled', 'expired', 'rejected'];

function booking_is_closed(array $b): bool
{
    return in_array($b['status'], BJ_CLOSED_STATUSES, true) || (int)($b['chat_locked'] ?? 0) === 1;
}
