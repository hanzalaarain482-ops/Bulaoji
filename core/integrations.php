<?php
/**
 * Third-party keys + helpers: SMS / WhatsApp (OTP), Twilio number masking, weather (rain surge),
 * road routing / ETA (Google Maps or free OSRM), small cache.
 * Keys are typed by the admin in Admin > Integrations (stored in the settings table, prefix "k_").
 * A value in core/config.local.php is used when the admin field is empty.
 * Every feature works without keys (graceful fallback), it just does less.
 */

/** key => [label, group, secret?, help] */
function integration_keys(): array
{
    return [
        // ---- payments
        'safepay_api_key' => ['Safepay API key (public / client key)', 'Safepay', false, 'Safepay dashboard > Developers > API keys'],
        'safepay_secret_key' => ['Safepay secret key', 'Safepay', true, 'To check the payment signature'],
        'safepay_webhook_secret' => ['Safepay webhook secret', 'Safepay', true, 'Developers > Webhooks (optional). URL: ' . url('pay/webhook.php?gw=safepay')],
        'jazzcash_merchant_id' => ['JazzCash Merchant ID', 'JazzCash', false, 'From the JazzCash sandbox/merchant portal'],
        'jazzcash_password' => ['JazzCash password', 'JazzCash', true, ''],
        'jazzcash_salt' => ['JazzCash integrity salt', 'JazzCash', true, ''],
        'easypaisa_store_id' => ['Easypaisa Store ID', 'Easypaisa', false, 'From the Easypaisa merchant portal (Easypay)'],
        'easypaisa_hash_key' => ['Easypaisa hash key', 'Easypaisa', true, ''],
        'easypaisa_username' => ['Easypaisa API username (transaction inquiry)', 'Easypaisa', false, 'Required to confirm payments'],
        'easypaisa_password' => ['Easypaisa API password', 'Easypaisa', true, ''],
        'easypaisa_account' => ['Easypaisa merchant account number', 'Easypaisa', false, ''],
        // ---- SMS / WhatsApp
        'twilio_sid' => ['Twilio Account SID', 'Twilio (SMS, WhatsApp, masked calls)', false, 'console.twilio.com'],
        'twilio_token' => ['Twilio Auth token', 'Twilio (SMS, WhatsApp, masked calls)', true, ''],
        'twilio_sms_from' => ['Twilio SMS number / sender (e.g. +1xxxxxxxxxx)', 'Twilio (SMS, WhatsApp, masked calls)', false, ''],
        'twilio_whatsapp_from' => ['Twilio WhatsApp number (e.g. +14155238886)', 'Twilio (SMS, WhatsApp, masked calls)', false, ''],
        'twilio_voice_number' => ['Twilio voice number for masked calls (+92 / +1 ...)', 'Twilio (SMS, WhatsApp, masked calls)', false, 'For number masking'],
        'wa_cloud_token' => ['WhatsApp Cloud API access token', 'WhatsApp Cloud API (Meta)', true, 'developers.facebook.com > WhatsApp'],
        'wa_cloud_phone_id' => ['WhatsApp phone number ID', 'WhatsApp Cloud API (Meta)', false, ''],
        'wa_cloud_template' => ['OTP template name (authentication template)', 'WhatsApp Cloud API (Meta)', false, 'The template must have {{1}} for the code'],
        'wa_cloud_lang' => ['Template language code (e.g. en, en_US, ur)', 'WhatsApp Cloud API (Meta)', false, ''],
        'wa_updates_template' => ['Order updates template name (optional, {{1}} = message)', 'WhatsApp Cloud API (Meta)', false, 'Meta-approved template for sending messages after 24 hours. Empty = plain text'],
        'wa_verify_token' => ['Webhook verify token (choose any word yourself)', 'WhatsApp Cloud API (Meta)', true, 'Meta > WhatsApp > Configuration > Webhook URL: ' . url('api/whatsapp.php')],
        'wa_app_secret' => ['Meta App secret (webhook signature check)', 'WhatsApp Cloud API (Meta)', true, 'App settings > Basic > App secret. This blocks fake messages'],
        'sms_http_url' => ['Local SMS API URL (use {phone} and {message})', 'Local SMS gateway (Pakistan)', true, 'e.g. https://api.provider.pk/send?key=XXX&to={phone}&msg={message}'],
        // ---- push
        'fcm_api_key' => ['Firebase Web API key', 'Firebase push', false, 'Firebase console > Project settings > Web app config'],
        'fcm_auth_domain' => ['Firebase authDomain', 'Firebase push', false, ''],
        'fcm_project_id' => ['Firebase projectId', 'Firebase push', false, ''],
        'fcm_sender_id' => ['Firebase messagingSenderId', 'Firebase push', false, ''],
        'fcm_app_id' => ['Firebase appId', 'Firebase push', false, ''],
        'fcm_vapid_key' => ['Web Push certificate (VAPID key)', 'Firebase push', false, 'Cloud Messaging > Web Push certificates'],
        'fcm_service_account_json' => ['Service account JSON (paste the whole file)', 'Firebase push', true, 'Project settings > Service accounts > Generate new private key'],
        // ---- maps / weather / calls
        'google_maps_key' => ['Google Maps API key (Directions + Distance Matrix)', 'Maps & weather', true, 'console.cloud.google.com, server key'],
        'openweather_key' => ['OpenWeatherMap API key (automatic rain surge)', 'Maps & weather', true, 'openweathermap.org (free)'],
        'turn_url' => ['TURN server URL (in-app call)', 'Maps & weather', false, 'e.g. turn:global.relay.metered.ca:80'],
        'turn_user' => ['TURN username', 'Maps & weather', false, ''],
        'turn_pass' => ['TURN password', 'Maps & weather', true, ''],
        // ---- translation
        'google_translate_key' => ['Google Cloud Translation API key', 'Translation', true, 'console.cloud.google.com > APIs > Cloud Translation API > Credentials. Used by App Settings > Languages > Auto-translate'],
    ];
}

function ikey(string $key): string
{
    $v = (string)setting('k_' . $key, '');
    if ($v !== '') {
        return $v;
    }
    return (string)config($key, '');
}

// ------------------------------------------------------------------ tiny cache (DB)
function cache_get(string $k)
{
    try {
        $row = q_one('SELECT v, expires_at FROM cache_kv WHERE k = ?', [$k]);
    } catch (Throwable $e) {
        return null;
    }
    if (!$row || (int)$row['expires_at'] < time()) {
        return null;
    }
    return json_decode((string)$row['v'], true);
}

function cache_set(string $k, $value, int $ttl): void
{
    try {
        q('INSERT INTO cache_kv (k, v, expires_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), expires_at = VALUES(expires_at)', [$k, json_encode($value), time() + $ttl]);
    } catch (Throwable $e) {
    }
}

function http_get(string $url, array $headers = [], &$status = null, int $timeout = 6): string
{
    $status = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => 'BulaoJi/3']);
        $res = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return is_string($res) ? $res : '';
    }
    $ctx = stream_context_create(['http' => ['header' => implode("\r\n", array_merge($headers, ['User-Agent: BulaoJi/3'])), 'timeout' => $timeout, 'ignore_errors' => true]]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : '';
}

/** 03001234567 -> +923001234567 */
function phone_e164(string $phone): string
{
    $d = preg_replace('/\D+/', '', $phone);
    if (strpos($d, '0') === 0 && strlen($d) === 11) {
        return '+92' . substr($d, 1);
    }
    if (strpos($d, '92') === 0) {
        return '+' . $d;
    }
    return '+' . $d;
}

// ------------------------------------------------------------------ SMS + WhatsApp
function twilio_ready(): bool
{
    return ikey('twilio_sid') !== '' && ikey('twilio_token') !== '';
}

function twilio_post(string $path, array $fields, &$code = null): array
{
    $sid = ikey('twilio_sid');
    $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/' . $path;
    $res = http_post($url, http_build_query($fields), ['Authorization: Basic ' . base64_encode($sid . ':' . ikey('twilio_token')), 'Content-Type: application/x-www-form-urlencoded'], $code);
    $j = json_decode($res, true);
    return is_array($j) ? $j : ['raw' => $res];
}

function sms_available(): bool
{
    $p = setting('sms_provider', 'none');
    return ($p === 'twilio' && twilio_ready() && ikey('twilio_sms_from') !== '') || ($p === 'http' && ikey('sms_http_url') !== '');
}

function whatsapp_available(): bool
{
    $p = setting('whatsapp_provider', 'none');
    return ($p === 'twilio' && twilio_ready() && ikey('twilio_whatsapp_from') !== '') || ($p === 'meta' && ikey('wa_cloud_token') !== '' && ikey('wa_cloud_phone_id') !== '');
}

/** @return array [bool ok, string error] */
function sms_send(string $phone, string $message): array
{
    $p = setting('sms_provider', 'none');
    try {
        if ($p === 'twilio' && twilio_ready()) {
            $r = twilio_post('Messages.json', ['To' => phone_e164($phone), 'From' => ikey('twilio_sms_from'), 'Body' => $message], $code);
            return [$code >= 200 && $code < 300, $r['message'] ?? ''];
        }
        if ($p === 'http' && ikey('sms_http_url') !== '') {
            $url = strtr(ikey('sms_http_url'), ['{phone}' => rawurlencode(normalize_phone($phone)), '{phone92}' => rawurlencode(ltrim(phone_e164($phone), '+')), '{message}' => rawurlencode($message)]);
            $res = http_get($url, [], $code, 8);
            return [$code >= 200 && $code < 300, $code >= 300 || $code === 0 ? 'HTTP ' . $code . ' ' . mb_substr($res, 0, 120) : ''];
        }
    } catch (Throwable $e) {
        return [false, $e->getMessage()];
    }
    return [false, 'SMS provider not set'];
}

/** Sends an OTP over WhatsApp (Meta template or Twilio). */
function whatsapp_send_otp(string $phone, string $code): array
{
    $p = setting('whatsapp_provider', 'none');
    try {
        if ($p === 'twilio' && twilio_ready()) {
            $r = twilio_post('Messages.json', ['To' => 'whatsapp:' . phone_e164($phone), 'From' => 'whatsapp:' . ikey('twilio_whatsapp_from'), 'Body' => 'BulaoJi code: ' . $code . '. Do not share this code with anyone.'], $st);
            return [$st >= 200 && $st < 300, $r['message'] ?? ''];
        }
        if ($p === 'meta' && ikey('wa_cloud_token') !== '') {
            $tpl = ikey('wa_cloud_template') ?: 'otp';
            $body = ['messaging_product' => 'whatsapp', 'to' => ltrim(phone_e164($phone), '+'), 'type' => 'template', 'template' => [
                'name' => $tpl, 'language' => ['code' => ikey('wa_cloud_lang') ?: 'en'],
                'components' => [
                    ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                ],
            ]];
            $res = http_post('https://graph.facebook.com/v20.0/' . rawurlencode(ikey('wa_cloud_phone_id')) . '/messages', json_encode($body), ['Content-Type: application/json', 'Authorization: Bearer ' . ikey('wa_cloud_token')], $st);
            if ($st >= 400 && strpos($res, 'button') !== false) {
                // template without a copy-code button
                array_pop($body['template']['components']);
                $res = http_post('https://graph.facebook.com/v20.0/' . rawurlencode(ikey('wa_cloud_phone_id')) . '/messages', json_encode($body), ['Content-Type: application/json', 'Authorization: Bearer ' . ikey('wa_cloud_token')], $st);
            }
            $j = json_decode($res, true);
            return [$st >= 200 && $st < 300, $j['error']['message'] ?? ''];
        }
    } catch (Throwable $e) {
        return [false, $e->getMessage()];
    }
    return [false, 'WhatsApp provider not set'];
}

// ------------------------------------------------------------------ OTP
function otp_login_on(): bool
{
    return setting('otp_login_enabled', '0') === '1';
}

/**
 * Channels the admin allowed AND that have working keys. In testing mode, sign-up codes can be shown
 * on screen when no SMS/WhatsApp is set (never for login: that would let anyone log in as anyone).
 */
function otp_channels(string $purpose = 'login'): array
{
    $wanted = setting('otp_channel', 'sms');
    $out = [];
    if (in_array($wanted, ['sms', 'both'], true) && sms_available()) {
        $out[] = 'sms';
    }
    if (in_array($wanted, ['whatsapp', 'both'], true) && whatsapp_available()) {
        $out[] = 'whatsapp';
    }
    if (!$out && bj_testing_mode() && strpos($purpose, 'signup') === 0) {
        $out[] = 'screen';
    }
    return $out;
}

/**
 * Creates and sends a 6 digit code. Returns ['ok'=>bool, 'error'=>..., 'channel'=>..., 'test_code'=>only in testing mode without provider]
 */
function otp_send(string $phone, string $purpose, string $channel = ''): array
{
    $phone = normalize_phone($phone);
    if (!valid_phone($phone)) {
        return ['ok' => false, 'error' => 'Enter a valid mobile number (03XXXXXXXXX).'];
    }
    $channels = otp_channels($purpose);
    if (!$channels) {
        return ['ok' => false, 'error' => 'OTP is not available right now. Log in with password.'];
    }
    $channel = in_array($channel, $channels, true) ? $channel : $channels[0];
    $last = q_one('SELECT created_at FROM otp_codes WHERE phone = ? ORDER BY id DESC LIMIT 1', [$phone]);
    if ($last && strtotime($last['created_at']) > time() - 45) {
        return ['ok' => false, 'error' => 'Code has been sent. Request again after 45 seconds.'];
    }
    $hour = (int)q_val('SELECT COUNT(*) FROM otp_codes WHERE (phone = ? OR ip = ?) AND created_at > NOW() - INTERVAL 1 HOUR', [$phone, client_ip()]);
    if ($hour >= 6) {
        return ['ok' => false, 'error' => 'Too many codes requested. Try again after 1 hour.'];
    }
    $code = (string)random_int(100000, 999999);
    q('INSERT INTO otp_codes (phone, purpose, code_hash, channel, ip, expires_at) VALUES (?, ?, ?, ?, ?, NOW() + INTERVAL 5 MINUTE)', [
        $phone, $purpose, password_hash($code, PASSWORD_DEFAULT), $channel, client_ip(),
    ]);
    if ($channel === 'screen') {
        return ['ok' => true, 'channel' => 'screen', 'test_code' => $code];
    }
    [$ok, $err] = $channel === 'whatsapp' ? whatsapp_send_otp($phone, $code) : sms_send($phone, 'BulaoJi code: ' . $code . '. Valid for 5 minutes. Do not share this code with anyone.');
    if (!$ok) {
        error_log('BulaoJi OTP send failed (' . $channel . '): ' . $err);
        // try the other channel once
        foreach ($channels as $alt) {
            if ($alt !== $channel && $alt !== 'screen') {
                [$ok, $err] = $alt === 'whatsapp' ? whatsapp_send_otp($phone, $code) : sms_send($phone, 'BulaoJi code: ' . $code);
                if ($ok) {
                    $channel = $alt;
                    break;
                }
            }
        }
    }
    if (!$ok) {
        return ['ok' => false, 'error' => 'Code could not be sent. Try again later or log in with password.'];
    }
    return ['ok' => true, 'channel' => $channel];
}

function otp_verify(string $phone, string $purpose, string $code): bool
{
    $phone = normalize_phone($phone);
    $row = q_one('SELECT * FROM otp_codes WHERE phone = ? AND purpose = ? AND used = 0 AND expires_at > NOW() ORDER BY id DESC LIMIT 1', [$phone, $purpose]);
    if (!$row || (int)$row['attempts'] >= 5) {
        return false;
    }
    if (!password_verify(preg_replace('/\D/', '', $code), $row['code_hash'])) {
        q('UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?', [$row['id']]);
        return false;
    }
    q('UPDATE otp_codes SET used = 1 WHERE id = ?', [$row['id']]);
    return true;
}

// ------------------------------------------------------------------ Number masking
function masking_on(): bool
{
    return setting('mask_numbers', '0') === '1';
}

function masked_calls_ready(): bool
{
    return twilio_ready() && ikey('twilio_voice_number') !== '';
}

/** Phone number shown to the other side: hidden when masking is on. */
function shown_phone(?string $phone): string
{
    if (!$phone) {
        return '';
    }
    return masking_on() ? substr($phone, 0, 4) . '*****' . substr($phone, -2) : $phone;
}

/** Hides phone numbers written inside chat messages when masking is on. */
function mask_text_numbers(string $text): string
{
    if (!masking_on()) {
        return $text;
    }
    return preg_replace('/(?:\+?92|0)[\s\-]?3\d{2}[\s\-]?\d{7}|\b\d{10,13}\b/', '[number hidden]', $text);
}

/**
 * Bridge call through Twilio: Twilio rings the caller first, then connects to the other person.
 * Both only see the BulaoJi Twilio number.
 */
function masked_call_start(string $fromPhone, string $toPhone): array
{
    if (!masked_calls_ready()) {
        return ['ok' => false, 'error' => 'Masked call is not set up. Use an app call.'];
    }
    $twiml = '<Response><Say language="en-IN">Connecting your BulaoJi call.</Say><Dial callerId="' . htmlspecialchars(ikey('twilio_voice_number'), ENT_XML1) . '" timeout="30"><Number>' . htmlspecialchars(phone_e164($toPhone), ENT_XML1) . '</Number></Dial></Response>';
    $r = twilio_post('Calls.json', ['To' => phone_e164($fromPhone), 'From' => ikey('twilio_voice_number'), 'Twiml' => $twiml], $code);
    if ($code >= 200 && $code < 300) {
        return ['ok' => true];
    }
    error_log('BulaoJi masked call failed: ' . json_encode($r));
    return ['ok' => false, 'error' => 'Call could not be connected. Try an app call.'];
}

// ------------------------------------------------------------------ Weather (auto rain surge)
function is_raining_at(float $lat, float $lng): bool
{
    if (setting('surge_rain_auto', '0') !== '1' || ikey('openweather_key') === '') {
        return false;
    }
    $k = 'wx:' . round($lat, 1) . ',' . round($lng, 1);
    $cached = cache_get($k);
    if ($cached !== null) {
        return (bool)$cached;
    }
    $res = http_get('https://api.openweathermap.org/data/2.5/weather?lat=' . $lat . '&lon=' . $lng . '&appid=' . rawurlencode(ikey('openweather_key')), [], $code, 4);
    $j = json_decode($res, true);
    $rain = false;
    if (is_array($j) && !empty($j['weather'])) {
        foreach ($j['weather'] as $w) {
            $id = (int)($w['id'] ?? 0);
            if ($id >= 200 && $id < 600) { // thunderstorm, drizzle, rain
                $rain = true;
            }
        }
    }
    cache_set($k, $rain, 900);
    return $rain;
}

// ------------------------------------------------------------------ Road routing + ETA
/**
 * Road distance / ETA / route line between two points.
 * Google Directions when a key is set, else free OSRM (if enabled), else straight line.
 * @return array ['km'=>float, 'min'=>int, 'polyline'=>?string (encoded, precision 5), 'source'=>google|osrm|line]
 */
function route_between(float $lat1, float $lng1, float $lat2, float $lng2): array
{
    $line = distance_km($lat1, $lng1, $lat2, $lng2);
    $fallback = ['km' => round($line, 1), 'min' => eta_minutes($line), 'polyline' => null, 'source' => 'line'];
    $provider = setting('routing_provider', 'osrm');
    $k = 'rt:' . $provider . ':' . round($lat1, 4) . ',' . round($lng1, 4) . ':' . round($lat2, 4) . ',' . round($lng2, 4);
    if (($c = cache_get($k)) !== null) {
        return $c;
    }
    $out = $fallback;
    try {
        if (ikey('google_maps_key') !== '' && $provider !== 'none') {
            $res = http_get('https://maps.googleapis.com/maps/api/directions/json?origin=' . $lat1 . ',' . $lng1 . '&destination=' . $lat2 . ',' . $lng2 . '&mode=driving&departure_time=now&key=' . rawurlencode(ikey('google_maps_key')), [], $code, 5);
            $j = json_decode($res, true);
            if (($j['status'] ?? '') === 'OK') {
                $leg = $j['routes'][0]['legs'][0];
                $sec = $leg['duration_in_traffic']['value'] ?? $leg['duration']['value'];
                $out = ['km' => round($leg['distance']['value'] / 1000, 1), 'min' => max(1, (int)ceil($sec / 60)), 'polyline' => $j['routes'][0]['overview_polyline']['points'] ?? null, 'source' => 'google'];
            } else {
                error_log('BulaoJi Google directions: ' . ($j['status'] ?? $code) . ' ' . ($j['error_message'] ?? ''));
            }
        } elseif ($provider === 'osrm') {
            $res = http_get('https://router.project-osrm.org/route/v1/driving/' . $lng1 . ',' . $lat1 . ';' . $lng2 . ',' . $lat2 . '?overview=simplified&geometries=polyline', [], $code, 4);
            $j = json_decode($res, true);
            if (($j['code'] ?? '') === 'Ok' && !empty($j['routes'][0])) {
                $r = $j['routes'][0];
                // OSRM car speeds are optimistic for Pakistani city traffic: add 30%
                $out = ['km' => round($r['distance'] / 1000, 1), 'min' => max(1, (int)ceil($r['duration'] / 60 * 1.3)), 'polyline' => $r['geometry'] ?? null, 'source' => 'osrm'];
            }
        }
    } catch (Throwable $e) {
        error_log('BulaoJi routing failed: ' . $e->getMessage());
    }
    cache_set($k, $out, $out['source'] === 'line' ? 60 : 120);
    return $out;
}
