<?php
/**
 * Admin > App Settings: every setting of the app in one place. Each section is its own button
 * on the App Settings page and opens on its own (admin/settings.php?section=..., admin/integrations.php?group=...).
 */

/** section key => [title, icon, short description, fields]. Field: key => [label, type] (text|textarea|number|bool|[value => label]) */
function bj_settings_sections(): array
{
    return [
        'general' => ['General', 'fa-sliders', 'Site name, tagline, footer and social links', [
            'site_name' => ['Site name', 'text'], 'tagline' => ['Tagline', 'text'], 'footer_text' => ['Footer text', 'textarea'],
            'facebook_url' => ['Facebook URL', 'text'], 'instagram_url' => ['Instagram URL', 'text'],
        ]],
        'contact' => ['Contact page', 'fa-address-book', 'Phone, WhatsApp, email and address', [
            'contact_phone' => ['Phone', 'text'], 'contact_whatsapp' => ['WhatsApp (923001234567)', 'text'], 'contact_email' => ['Email', 'text'], 'contact_address' => ['Address', 'text'],
        ]],
        'donation' => ['Donation page', 'fa-hand-holding-heart', 'Message and accounts on the Donate page', [
            'donation_text' => ['Donation page message', 'textarea'], 'donation_accounts' => ['Donation accounts', 'textarea'],
        ]],
        'booking' => ['Booking & fares', 'fa-route', 'Search radius, offers, request expiry, ETA', [
            'search_radius_km' => ['Search radius (km): requests go to technicians within this distance', 'number'],
            'min_offer_percent' => ['Minimum % of the suggested fare a customer can offer', 'number'],
            'request_expiry_minutes' => ['After how many minutes a request expires', 'number'],
            'avg_speed_kmh' => ['Average speed (km/h) for ETA', 'number'],
        ]],
        'surge' => ['Surge pricing', 'fa-cloud-rain', 'Night and rain prices', [
            'surge_enabled' => ['Surge pricing on', 'bool'],
            'surge_night_start' => ['Night surge starts (hour 0-23)', 'number'], 'surge_night_end' => ['Night surge ends (hour 0-23)', 'number'],
            'surge_night_multiplier' => ['Night multiplier (e.g. 1.2)', 'number'],
            'surge_rain_on' => ['RAIN MODE ON now (manual)', 'bool'], 'surge_rain_multiplier' => ['Rain multiplier (e.g. 1.5)', 'number'],
            'surge_rain_auto' => ['Detect rain automatically (needs OpenWeatherMap key)', 'bool'], 'surge_max' => ['Maximum multiplier', 'number'],
        ]],
        'schedule' => ['Scheduled booking', 'fa-calendar-check', 'Book for later', [
            'schedule_enabled' => ['"Later" (scheduled) booking on', 'bool'],
            'schedule_max_days' => ['How many days ahead a booking can be made', 'number'], 'schedule_min_minutes' => ['At least how many minutes later', 'number'],
            'schedule_start_before_min' => ['How many minutes before the time the order goes live (technician leaves)', 'number'],
        ]],
        'fee' => ['Platform fee', 'fa-percent', 'Commission and daily fee check', [
            'commission_percent' => ['Commission % on every completed order', 'number'],
            'fee_check_hour' => ['Suspension check time (0-23). If the previous day’s fee is not approved by this hour, suspend', 'number'],
            'fee_payment_accounts' => ['Which account the fee is sent to (shown in the technician wallet)', 'textarea'],
        ]],
        'payments' => ['Online payment & wallet', 'fa-credit-card', 'Online payments, wallet, top-up and withdraw limits', [
            'pay_online_enabled' => ['Online payment (Safepay / JazzCash / Easypaisa) on', 'bool'],
            'pay_wallet_enabled' => ['Payment from BulaoJi wallet on', 'bool'],
            'payments_demo' => ['Demo payment button (only in Testing mode, no real money)', 'bool'],
            'min_topup' => ['Minimum wallet top-up (Rs)', 'number'],
            'min_payout' => ['Minimum a technician can withdraw (Rs)', 'number'],
        ]],
        'referral' => ['Promo & referral', 'fa-gift', 'Invite-a-friend bonuses', [
            'referral_enabled' => ['Referral ("Invite a friend") on', 'bool'],
            'referral_bonus_referrer' => ['Customer referral: bonus to the one who invites (Rs, wallet)', 'number'],
            'referral_bonus_new' => ['Welcome bonus for a new customer (Rs, wallet)', 'number'],
            'tech_referral_bonus' => ['Technician referral bonus (Rs, deducted from fee)', 'number'],
            'tech_referral_jobs' => ['Jobs a new technician must do before the bonus', 'number'],
        ]],
        'otp' => ['OTP login (SMS / WhatsApp)', 'fa-mobile-screen-button', 'Login and sign-up with a phone code', [
            'otp_login_enabled' => ['Show "Login with OTP" on the login page', 'bool'],
            'otp_signup_required' => ['New accounts must verify their phone with OTP', 'bool'],
            'otp_channel' => ['Where to send the OTP', ['sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'both' => 'Both (user chooses)']],
        ]],
        'masking' => ['Number masking', 'fa-user-secret', 'Hide real phone numbers', [
            'mask_numbers' => ['Hide the real numbers of customer and technician (app call / masked call only)', 'bool'],
        ]],
        'photos' => ['Before / after photos', 'fa-camera', 'Proof of work photos', [
            'photos_required' => ['Photos before and after the job are required for technicians', 'bool'],
        ]],
        'levels' => ['Technician levels', 'fa-medal', 'Bronze / Silver / Gold rules', [
            'levels_enabled' => ['Bronze / Silver / Gold levels on (better ones get requests first)', 'bool'],
            'level_silver_jobs' => ['Silver: minimum jobs', 'number'], 'level_silver_rating' => ['Silver: minimum rating', 'number'],
            'level_gold_jobs' => ['Gold: minimum jobs', 'number'], 'level_gold_rating' => ['Gold: minimum rating', 'number'],
            'level_delay_silver' => ['After how many seconds Silver sees the request', 'number'], 'level_delay_bronze' => ['After how many seconds Bronze sees the request', 'number'],
        ]],
        'autoblock' => ['Auto-block', 'fa-ban', 'Warnings and suspension for low rating / cancels', [
            'autoblock_enabled' => ['Automatic warning and suspension for low rating / too many cancels', 'bool'],
            'autoblock_min_rating' => ['Suspend below this rating', 'number'], 'autoblock_warn_rating' => ['Warn below this rating', 'number'],
            'autoblock_min_reviews' => ['Minimum number of reviews before the rating is checked', 'number'],
            'autoblock_cancel_limit' => ['Suspend after this many cancels', 'number'], 'autoblock_cancel_days' => ['... within how many days', 'number'],
        ]],
        'sos' => ['SOS', 'fa-triangle-exclamation', 'Emergency button and helpline', [
            'sos_enabled' => ['SOS button on', 'bool'], 'sos_helpline' => ['Emergency number (police)', 'text'],
        ]],
    ];
}

/** Integrations: slug => [group name used in integration_keys(), icon, short description] */
function bj_integration_groups(): array
{
    return [
        'safepay' => ['Safepay', 'fa-credit-card', 'Card / online payments'],
        'jazzcash' => ['JazzCash', 'fa-mobile-screen', 'JazzCash mobile wallet payments'],
        'easypaisa' => ['Easypaisa', 'fa-wallet', 'Easypaisa mobile wallet payments'],
        'twilio' => ['Twilio (SMS, WhatsApp, masked calls)', 'fa-comment-sms', 'SMS, WhatsApp and masked calls'],
        'local-sms' => ['Local SMS gateway (Pakistan)', 'fa-tower-cell', 'Any Pakistani SMS API by URL'],
        'whatsapp' => ['WhatsApp Cloud API (Meta)', 'fa-whatsapp', 'WhatsApp OTP and order updates'],
        'firebase' => ['Firebase push', 'fa-bell', 'Push notifications on phones'],
        'maps' => ['Maps & weather', 'fa-map-location-dot', 'Road routes, rain detection, call relay (TURN)'],
        'translation' => ['Translation', 'fa-language', 'Auto-translate the app into other languages'],
    ];
}

function bj_integration_slug(string $group): string
{
    foreach (bj_integration_groups() as $slug => $g) {
        if ($g[0] === $group) {
            return $slug;
        }
    }
    return '';
}

/** Is an integration group set up? */
function bj_integration_ready(string $slug): bool
{
    switch ($slug) {
        case 'safepay': case 'jazzcash': case 'easypaisa':
            return function_exists('gateway_ready') && gateway_ready($slug);
        case 'twilio':
            return ikey('twilio_sid') !== '' && ikey('twilio_token') !== '';
        case 'local-sms':
            return ikey('sms_http_url') !== '';
        case 'whatsapp':
            return ikey('wa_cloud_token') !== '' && ikey('wa_cloud_phone_id') !== '';
        case 'firebase':
            return fcm_enabled();
        case 'maps':
            return ikey('google_maps_key') !== '' || ikey('openweather_key') !== '' || ikey('turn_url') !== '';
        case 'translation':
            return ikey('google_translate_key') !== '';
    }
    return false;
}

/** Short ON / OFF text of a settings section, from its first on/off switch. */
function bj_section_status(array $fields): ?bool
{
    foreach ($fields as $k => [$label, $type]) {
        if ($type === 'bool') {
            return setting($k, '0') === '1';
        }
    }
    return null;
}

/** The App Settings page: category => list of tiles [title, icon, url, description, status true|false|null, brand icon] */
function bj_app_settings_tiles(): array
{
    $s = bj_settings_sections();
    $tile = static function (string $key) use ($s): array {
        [$title, $icon, $desc, $fields] = $s[$key];
        return [$title, $icon, 'admin/settings.php?section=' . $key, $desc, bj_section_status($fields), false];
    };
    $langs = count(bj_lang_enabled());
    $integrations = [];
    foreach (bj_integration_groups() as $slug => [$group, $icon, $desc]) {
        $integrations[] = [$group, $icon, 'admin/integrations.php?group=' . $slug, $desc, bj_integration_ready($slug), $icon === 'fa-whatsapp'];
    }
    return [
        'Website & language' => [
            $tile('general'), $tile('contact'), $tile('donation'),
            ['Languages', 'fa-language', 'admin/languages.php', $langs . ' of ' . count(bj_languages()) . ' languages on · default ' . bj_lang_info(bj_lang_default())['name'], bj_lang_picker_on(), false],
        ],
        'Booking & prices' => [
            ['Services & fares', 'fa-tags', 'admin/categories.php', 'Services, base fare, per km and minimum fare', null, false],
            $tile('booking'), $tile('surge'), $tile('schedule'),
        ],
        'Money' => [$tile('fee'), $tile('payments'), $tile('referral')],
        'Safety & quality' => [$tile('otp'), $tile('masking'), $tile('photos'), $tile('levels'), $tile('autoblock'), $tile('sos')],
        'Integrations & API keys' => $integrations,
        'System' => [
            ['App Features', 'fa-wand-magic-sparkles', 'admin/app-features.php', count(array_filter(array_keys(bj_app_features()), 'app_feature_on')) . ' of ' . count(bj_app_features()) . ' features on', null, false],
            ['Admin users', 'fa-user-shield', 'admin/admins.php', 'Who can open the admin panel', null, false],
            ['Server status & test email', 'fa-server', 'admin/settings.php?section=server', 'SMTP, push, call relay, HTTPS, cron', null, false],
        ],
    ];
}

/** Page keys that belong to App Settings (sidebar highlight). */
const BJ_APP_SETTINGS_PAGES = ['app-settings', 'settings', 'integrations', 'languages', 'categories', 'admins', 'features'];
