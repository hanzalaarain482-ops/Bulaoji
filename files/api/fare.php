<?php
/** Suggested fare for a service at a location (based on the nearest online technician). */
require_once __DIR__ . '/../core/bootstrap.php';
api_auth(['customer', 'admin']);
session_write_close();
$lat = input_float('lat');
$lng = input_float('lng');
$cat = input_int('category_id');
if ($lat === null || $lng === null || $cat <= 0) {
    json_fail('Location aur service chunein.');
}
json_out(fare_estimate($cat, $lat, $lng));
