<?php
/**
 * Admin > App Features: one registry of every feature of the app with its on/off switch,
 * its settings and the API integrations it uses.
 *
 * - Core features (below) keep their settings in the `settings` table (same keys as App Settings).
 * - Every entry of nf_list() (New Features) is added automatically, so features that other
 *   modules register there show up here too.
 * - New in this module: automatic chat messages and time-of-day pricing.
 */

// ====================================================================== auto messages
const BJ_AUTO_MSG_DEFAULTS = [
    'en' => "I'm coming",
    'ur' => 'میں آ رہا ہوں',
];

function auto_messages_on(): bool
{
    return setting('auto_msg_enabled', '1') === '1';
}

/** The "I'm coming" text in the customer's language (Urdu when the customer uses the app in Urdu, else English). */
function auto_msg_coming_text(int $customerId): string
{
    $lang = (string)q_val('SELECT lang FROM users WHERE id = ?', [$customerId]);
    $code = $lang === 'ur' ? 'ur' : 'en';
    $txt = trim((string)setting('auto_msg_coming_' . $code, ''));
    return $txt !== '' ? $txt : BJ_AUTO_MSG_DEFAULTS[$code];
}

/**
 * Sends the technician's automatic "I'm coming" chat message to the customer, once per order.
 * Called when a technician gets an order (offer accepted) and when a scheduled order goes live.
 */
function auto_msg_on_the_way(int $bookingId): void
{
    if (!auto_messages_on()) {
        return;
    }
    try {
        $b = q_one('SELECT id, customer_id, technician_id FROM bookings WHERE id = ?', [$bookingId]);
        if (!$b || !$b['technician_id']) {
            return;
        }
        $techId = (int)$b['technician_id'];
        // only once per technician per order (a re-assigned order gets a new message from the new technician)
        $txt = auto_msg_coming_text((int)$b['customer_id']);
        $seen = (int)q_val("SELECT COUNT(*) FROM chat WHERE booking_id = ? AND sender_type = 'technician' AND sender_id = ? AND message IN (?, ?, ?)", [
            $bookingId, $techId, $txt, (string)setting('auto_msg_coming_en', BJ_AUTO_MSG_DEFAULTS['en']), (string)setting('auto_msg_coming_ur', BJ_AUTO_MSG_DEFAULTS['ur']),
        ]);
        if ($seen > 0) {
            return;
        }
        q("INSERT INTO chat (booking_id, sender_type, sender_id, receiver_type, receiver_id, message) VALUES (?, 'technician', ?, 'customer', ?, ?)", [
            $bookingId, $techId, $b['customer_id'], $txt,
        ]);
    } catch (Throwable $e) {
        // a chat message must never break the order flow
        error_log('auto_msg_on_the_way: ' . $e->getMessage());
    }
}

// ====================================================================== time-of-day pricing
/** slot key => [label, Urdu label, default start, default end, default value (%), icon] */
const BJ_TOD_SLOTS = [
    'morning' => ['Morning', 'صبح', '07:00', '08:00', 10, 'fa-mug-hot'],
    'office' => ['Office hours', 'دفتری اوقات', '09:00', '13:00', 0, 'fa-briefcase'],
    'afternoon' => ['Afternoon', 'دوپہر', '13:00', '17:00', 0, 'fa-sun'],
    'evening' => ['Evening rush', 'شام کا رش', '17:00', '20:00', 20, 'fa-car-side'],
    'night' => ['Late night', 'رات گئے', '23:00', '06:00', 30, 'fa-moon'],
];

function tod_on(): bool
{
    return setting('tod_enabled', '0') === '1';
}

/** All slots with their saved settings. */
function tod_slots(): array
{
    $out = [];
    foreach (BJ_TOD_SLOTS as $k => [$label, $ur, $start, $end, $val, $icon]) {
        $out[$k] = [
            'key' => $k,
            'label' => (string)setting("tod_{$k}_label", $label) ?: $label,
            'label_ur' => $ur,
            'icon' => $icon,
            'on' => setting("tod_{$k}_on", '1') === '1',
            'start' => tod_clean_time((string)setting("tod_{$k}_start", $start), $start),
            'end' => tod_clean_time((string)setting("tod_{$k}_end", $end), $end),
            'mode' => setting("tod_{$k}_mode", 'percent') === 'fixed' ? 'fixed' : 'percent',
            'value' => (float)setting("tod_{$k}_value", (string)$val),
        ];
    }
    return $out;
}

function tod_clean_time(string $v, string $fallback): string
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $fallback;
}

function tod_minutes(string $hhmm): int
{
    [$h, $m] = array_map('intval', explode(':', $hhmm));
    return $h * 60 + $m;
}

/** Is $minute (0..1439) inside a slot? Slots may cross midnight (23:00 - 06:00). */
function tod_in_slot(array $slot, int $minute): bool
{
    $s = tod_minutes($slot['start']);
    $e = tod_minutes($slot['end']);
    if ($s === $e) {
        return false;
    }
    return $s < $e ? ($minute >= $s && $minute < $e) : ($minute >= $s || $minute < $e);
}

/** The slot that applies at a time (first match in list order), or null. */
function tod_current(?int $ts = null): ?array
{
    if (!tod_on()) {
        return null;
    }
    $ts = $ts ?? time();
    $minute = (int)date('G', $ts) * 60 + (int)date('i', $ts);
    foreach (tod_slots() as $slot) {
        if ($slot['on'] && tod_in_slot($slot, $minute)) {
            return $slot;
        }
    }
    return null;
}

/** Short text for an adjustment, e.g. "+20%", "-10%", "+Rs 50". */
function tod_adjust_text(array $slot): string
{
    $v = (float)$slot['value'];
    $n = rtrim(rtrim(number_format(abs($v), 2, '.', ''), '0'), '.');
    $sign = $v < 0 ? '-' : '+';
    return $slot['mode'] === 'fixed' ? $sign . 'Rs ' . $n : $sign . $n . '%';
}

/**
 * Applies the time-of-day price to a base fare.
 * @return array [price, label shown to customers ('' when no change), slot or null]
 */
function tod_apply(float $base, ?int $ts = null): array
{
    $slot = tod_current($ts);
    if (!$slot || (float)$slot['value'] == 0.0) {
        return [$base, '', $slot];
    }
    $v = (float)$slot['value'];
    $price = $slot['mode'] === 'fixed' ? $base + $v : $base * (1 + max(-90, min(500, $v)) / 100);
    $price = max($base * 0.1, $price); // a discount never takes the fare below 10%
    return [$price, $slot['label'] . ' ' . tod_adjust_text($slot), $slot];
}

// ====================================================================== the registry
/** Card colours (CSS classes in assets/app.css). */
const BJ_FEATURE_COLORS = ['emerald', 'blue', 'fuchsia', 'teal', 'indigo', 'green', 'orange', 'rose', 'cyan', 'violet', 'amber', 'sky'];

/** Integrations used by New Features entries (kept here so nf_list() stays untouched). */
const BJ_NF_EXTRA = [
    'urdu' => ['cat' => 'Website & language', 'integrations' => ['translation']],
    'voice' => ['cat' => 'Orders & chat'],
    'amc' => ['cat' => 'Customers'],
    'emergency' => ['cat' => 'Orders & chat', 'integrations' => ['firebase']],
    'warranty' => ['cat' => 'Customers'],
    'parts' => ['cat' => 'Technicians'],
    'levels' => ['cat' => 'Technicians'],
    'photos' => ['cat' => 'Safety & trust'],
    'festival' => ['cat' => 'Prices & money'],
    'paylater' => ['cat' => 'Prices & money'],
    'corporate' => ['cat' => 'Customers'],
    'whatsapp' => ['cat' => 'Orders & chat', 'integrations' => ['whatsapp', 'twilio']],
    'training' => ['cat' => 'Technicians'],
    'sos' => ['cat' => 'Safety & trust', 'integrations' => ['twilio', 'local-sms', 'firebase']],
    'cities' => ['cat' => 'Prices & money', 'integrations' => ['maps']],
    'earnings' => ['cat' => 'Technicians'],
    'favourite' => ['cat' => 'Customers'],
    'heatmap' => ['cat' => 'Admin tools', 'integrations' => ['maps']],
    'daily_report' => ['cat' => 'Admin tools', 'integrations' => ['whatsapp']],
    'attendance' => ['cat' => 'Technicians'],
    'loyalty' => ['cat' => 'Customers'],
    'fraud' => ['cat' => 'Admin tools'],
];

/** Order of the category tabs. */
const BJ_FEATURE_CATS = ['Orders & chat', 'Prices & money', 'Safety & trust', 'Technicians', 'Customers', 'Website & language', 'Admin tools', 'More'];

/**
 * Every feature: key => [title, icon, brand, desc, who, cat, setting, default, integrations, section|fields|custom, manage, nf].
 */
function bj_app_features(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $core = [
        'auto_messages' => [
            'title' => 'Auto messages', 'icon' => 'fa-comment-dots', 'cat' => 'Orders & chat', 'who' => 'Customer + Technician',
            'desc' => 'When a technician gets an order, the customer automatically receives "I\'m coming" in chat, in their own language (English or Urdu).',
            'setting' => 'auto_msg_enabled', 'default' => '1', 'integrations' => ['firebase'],
            'fields' => [
                'auto_msg_coming_en' => ['"I\'m coming" message in English', 'text', BJ_AUTO_MSG_DEFAULTS['en']],
                'auto_msg_coming_ur' => ['"I\'m coming" message in Urdu', 'text_rtl', BJ_AUTO_MSG_DEFAULTS['ur']],
            ],
        ],
        'time_pricing' => [
            'title' => 'Time-of-day pricing', 'icon' => 'fa-clock', 'cat' => 'Prices & money', 'who' => 'Customer + Technician',
            'desc' => 'Different prices for morning, office hours, afternoon, evening rush and late night. The suggested fare changes automatically by time.',
            'setting' => 'tod_enabled', 'default' => '0', 'custom' => 'time_pricing',
        ],
        'surge' => [
            'title' => 'Surge pricing (night + rain)', 'icon' => 'fa-cloud-rain', 'cat' => 'Prices & money', 'who' => 'Customer',
            'desc' => 'Higher price at night and when it rains. Rain can be switched on by hand or detected automatically.',
            'setting' => 'surge_enabled', 'default' => '1', 'section' => 'surge', 'integrations' => ['maps'],
        ],
        'schedule' => [
            'title' => 'Scheduled booking', 'icon' => 'fa-calendar-check', 'cat' => 'Orders & chat', 'who' => 'Customer + Technician',
            'desc' => 'Customers can book for later. The order goes live shortly before its time and both get reminders.',
            'setting' => 'schedule_enabled', 'default' => '1', 'section' => 'schedule', 'integrations' => ['firebase'],
        ],
        'online_pay' => [
            'title' => 'Online payment', 'icon' => 'fa-credit-card', 'cat' => 'Prices & money', 'who' => 'Customer + Technician',
            'desc' => 'Pay by Safepay, JazzCash or Easypaisa, and from the BulaoJi wallet.',
            'setting' => 'pay_online_enabled', 'default' => '1', 'section' => 'payments', 'integrations' => ['safepay', 'jazzcash', 'easypaisa'],
        ],
        'referral' => [
            'title' => 'Invite a friend (referral)', 'icon' => 'fa-gift', 'cat' => 'Customers', 'who' => 'Customer + Technician',
            'desc' => 'Bonus to both people when an invited friend completes a first order.',
            'setting' => 'referral_enabled', 'default' => '1', 'section' => 'referral', 'manage' => 'admin/promos.php',
        ],
        'otp' => [
            'title' => 'OTP login (SMS / WhatsApp)', 'icon' => 'fa-mobile-screen-button', 'cat' => 'Safety & trust', 'who' => 'Customer + Technician',
            'desc' => 'Log in and sign up with a code sent to the phone.',
            'setting' => 'otp_login_enabled', 'default' => '0', 'section' => 'otp', 'integrations' => ['twilio', 'local-sms', 'whatsapp'],
        ],
        'masking' => [
            'title' => 'Number masking', 'icon' => 'fa-user-secret', 'cat' => 'Safety & trust', 'who' => 'Customer + Technician',
            'desc' => 'Hide real phone numbers. Calls go through the app or a masked number.',
            'setting' => 'mask_numbers', 'default' => '0', 'section' => 'masking', 'integrations' => ['twilio'],
        ],
        'autoblock' => [
            'title' => 'Auto-block', 'icon' => 'fa-ban', 'cat' => 'Safety & trust', 'who' => 'Technician',
            'desc' => 'Warn and suspend technicians with a low rating or too many cancels.',
            'setting' => 'autoblock_enabled', 'default' => '1', 'section' => 'autoblock', 'manage' => 'admin/technicians.php',
        ],
    ];
    $list = [];
    foreach ($core as $k => $f) {
        $list[$k] = $f + ['brand' => false, 'integrations' => [], 'nf' => false, 'page' => 'admin/app-feature.php?key=' . $k];
    }
    // New Features (and anything other modules add to nf_list())
    foreach (nf_list() as $k => $f) {
        if (isset($list[$k])) {
            continue;
        }
        $extra = BJ_NF_EXTRA[$k] ?? [];
        $list[$k] = [
            'title' => $f['title'], 'icon' => $f['icon'], 'brand' => !empty($f['brand']), 'desc' => $f['desc'], 'who' => $f['who'] ?? '',
            'cat' => $f['cat'] ?? ($extra['cat'] ?? 'More'),
            'setting' => nf_setting_key($k), 'default' => $f['default'] ?? '0',
            'integrations' => $f['integrations'] ?? ($extra['integrations'] ?? []),
            'needs' => $f['needs'] ?? '', 'manage' => $f['page'] ?? '', 'nf' => true,
            'page' => 'admin/app-feature.php?key=' . $k,
        ];
    }
    $i = 0;
    foreach ($list as $k => &$f) {
        $f['color'] = BJ_FEATURE_COLORS[$i++ % count(BJ_FEATURE_COLORS)];
    }
    unset($f);
    return $list;
}

function app_feature_on(string $key): bool
{
    $f = bj_app_features()[$key] ?? null;
    return $f ? setting($f['setting'], $f['default']) === '1' : false;
}

function app_feature_set(string $key, bool $on): void
{
    $f = bj_app_features()[$key] ?? null;
    if ($f) {
        set_setting($f['setting'], $on ? '1' : '0');
    }
}

/** Settings fields of a feature: key => [label, type, default]. Types: text|text_rtl|textarea|number|bool|[value => label]. */
function app_feature_fields(array $f): array
{
    if (!empty($f['fields'])) {
        return $f['fields'];
    }
    if (!empty($f['section'])) {
        $sections = bj_settings_sections();
        $out = [];
        foreach ($sections[$f['section']][3] ?? [] as $k => [$label, $type]) {
            if ($k === $f['setting']) {
                continue; // the big switch on top of the page
            }
            $out[$k] = [$label, $type, ''];
        }
        return $out;
    }
    return [];
}

/** Saves posted fields (same rules as Admin > App Settings). */
function app_feature_save_fields(array $fields): void
{
    foreach ($fields as $k => $row) {
        $type = $row[1];
        if ($type === 'bool') {
            set_setting($k, !empty($_POST[$k]) ? '1' : '0');
        } elseif (is_array($type)) {
            if (isset($_POST[$k]) && isset($type[$_POST[$k]])) {
                set_setting($k, (string)$_POST[$k]);
            }
        } elseif (isset($_POST[$k])) {
            $v = trim((string)$_POST[$k]);
            if ($type === 'number') {
                $v = (string)max(0, (float)$v);
            }
            set_setting($k, mb_substr($v, 0, 3000));
        }
    }
}

/** API key fields of one integration (from integration_keys()). */
function app_feature_integration_fields(string $slug): array
{
    $g = bj_integration_groups()[$slug] ?? null;
    if (!$g) {
        return [];
    }
    return array_filter(integration_keys(), static fn($row) => $row[1] === $g[0]);
}

/** Saves posted API keys of one integration. An empty secret field keeps the saved value. */
function app_feature_save_integration(string $slug): void
{
    foreach (app_feature_integration_fields($slug) as $k => [$label, $group, $secret]) {
        if (!isset($_POST['k'][$k])) {
            continue;
        }
        $v = trim((string)$_POST['k'][$k]);
        if ($secret && $v === '') {
            continue;
        }
        set_setting('k_' . $k, mb_substr($v, 0, 8000));
    }
}

/** Sidebar group "App Features": the big colourful entry plus every feature with its on/off dot. */
function app_features_sidebar_items(): array
{
    $list = bj_app_features();
    $on = count(array_filter(array_keys($list), 'app_feature_on'));
    $items = ['app-features' => ['fa-wand-magic-sparkles', 'All features · ' . $on . '/' . count($list) . ' on', 'admin/app-features.php', 0]];
    $badges = nf_badges();
    foreach ($list as $k => $f) {
        $items['af-' . $k] = [($f['brand'] ? 'fa-brands ' : '') . $f['icon'], $f['title'], $f['page'], $badges[$k] ?? 0, !app_feature_on($k), $f['color']];
    }
    return $items;
}
