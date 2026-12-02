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
 * Admin > App Features groups: a few big on/off groups instead of 34 separate cards.
 * key => [title, icon, colour, one-line plain description, feature keys]. Features not listed go to the last group.
 */
const BJ_FEATURE_GROUPS = [
    'orders' => ['Booking & chat', 'fa-bolt', 'blue', 'How customers book a technician and talk to them.', ['auto_messages', 'schedule', 'emergency', 'voice', 'favourite', 'whatsapp']],
    'money' => ['Prices & payments', 'fa-wallet', 'emerald', 'Fares, discounts, offers and how people pay.', ['online_pay', 'surge', 'time_pricing', 'cities', 'festival', 'paylater', 'referral', 'loyalty']],
    'safety' => ['Safety & verification', 'fa-shield-halved', 'rose', 'Keep fake accounts and bad behaviour out of the app.', ['ai_verify', 'tech_verify', 'otp', 'masking', 'sos', 'photos', 'autoblock', 'fraud']],
    'tech' => ['Technician tools', 'fa-screwdriver-wrench', 'amber', 'Help technicians learn, earn more and stay active.', ['levels', 'training', 'earnings', 'attendance', 'parts', 'warranty']],
    'business' => ['Business & admin', 'fa-briefcase', 'violet', 'Packages for offices, city admins, reports and languages.', ['amc', 'corporate', 'franchise', 'urdu', 'daily_report', 'heatmap']],
];

/** Features that only work with API keys: a group switch never turns them on without keys. */
const BJ_FEATURE_NEEDS_KEYS = ['otp', 'masking', 'whatsapp'];

/** Features that change how sign-up or approval works: a group switch never turns them on, only their own switch. */
const BJ_FEATURE_MANUAL_ON = ['tech_verify', 'franchise', 'ai_verify', 'paylater', 'corporate', 'emergency'];

/** Short, plain one-line descriptions for the grouped list (the long text stays on the feature page). */
const BJ_FEATURE_SHORT = [
    'auto_messages' => 'Customer gets "I\'m coming" in chat when a technician accepts.',
    'schedule' => 'Customers can book for a later time.',
    'emergency' => 'Urgent request with extra charge, sent to everyone at once.',
    'voice' => 'Customer can describe the problem with a voice note.',
    'favourite' => 'Customer can call the same technician again.',
    'whatsapp' => 'Book and get order updates on WhatsApp.',
    'online_pay' => 'Pay by Safepay, JazzCash, Easypaisa or wallet.',
    'surge' => 'Higher price at night and in rain.',
    'time_pricing' => 'Different prices for morning, evening and night.',
    'cities' => 'A separate fare for each city.',
    'festival' => 'Eid and season offers with a coupon code.',
    'paylater' => 'Split a big bill into 2-3 payments.',
    'referral' => 'Bonus when a friend joins and orders.',
    'loyalty' => 'Points on every order, turn them into wallet money.',
    'ai_verify' => 'Checks every new account for fake or copied details.',
    'tech_verify' => 'Full form, office visit, then final approval.',
    'otp' => 'Log in with a code sent to the phone.',
    'masking' => 'Hide real phone numbers on calls.',
    'sos' => 'Safety alert to admin and family.',
    'photos' => 'Photos before and after every job.',
    'autoblock' => 'Warn and stop technicians with bad ratings or many cancels.',
    'fraud' => 'Alert on fake orders and strange cancels.',
    'levels' => 'Gold, Silver, Bronze: good technicians get jobs first.',
    'training' => 'New technicians watch videos and pass a test.',
    'earnings' => 'Today, week and month earnings with a daily target.',
    'attendance' => 'Online hours and working days of each technician.',
    'parts' => 'Technicians order spare parts in the app.',
    'warranty' => '7-day guarantee with a free re-visit.',
    'amc' => 'Monthly or yearly service packages.',
    'corporate' => 'Monthly bill for offices and shops.',
    'franchise' => 'Each city gets its own admin.',
    'urdu' => 'Language button: English, Urdu and more.',
    'daily_report' => 'Nightly summary of orders and earnings.',
    'heatmap' => 'Map of where most orders come from.',
];

/** Groups with their features: [key => [title, icon, color, desc, [feature keys that exist]]]. */
function bj_feature_groups(): array
{
    $all = bj_app_features();
    $out = [];
    $used = [];
    foreach (BJ_FEATURE_GROUPS as $g => [$title, $icon, $color, $desc, $keys]) {
        $keys = array_values(array_filter($keys, static fn($k) => isset($all[$k])));
        $used = array_merge($used, $keys);
        $out[$g] = [$title, $icon, $color, $desc, $keys];
    }
    $rest = array_values(array_diff(array_keys($all), $used));
    if ($rest) {
        $last = array_key_last($out);
        $out[$last][4] = array_merge($out[$last][4], $rest);
    }
    return $out;
}

/** True when a feature needs API keys that are not set yet. */
function app_feature_missing_keys(string $key): bool
{
    $f = bj_app_features()[$key] ?? null;
    if (!$f || !in_array($key, BJ_FEATURE_NEEDS_KEYS, true) || !$f['integrations']) {
        return false;
    }
    return !array_filter($f['integrations'], 'bj_integration_ready');
}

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
    return $f ? setting($f['setting'], $f['default']) === '1' && fr_feature_allowed($key) : false;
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
