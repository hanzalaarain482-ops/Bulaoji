<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$groups = [
    'General' => [
        'site_name' => ['Site name', 'text'], 'tagline' => ['Tagline', 'text'], 'footer_text' => ['Footer text', 'textarea'],
        'facebook_url' => ['Facebook URL', 'text'], 'instagram_url' => ['Instagram URL', 'text'],
    ],
    'Contact page' => [
        'contact_phone' => ['Phone', 'text'], 'contact_whatsapp' => ['WhatsApp (923001234567)', 'text'], 'contact_email' => ['Email', 'text'], 'contact_address' => ['Address', 'text'],
    ],
    'Booking & fares' => [
        'search_radius_km' => ['Search radius (km): itne door tak ke technicians ko request jayegi', 'number'],
        'min_offer_percent' => ['Customer suggested fare ka kam se kam kitna % offer kar sakta hai', 'number'],
        'request_expiry_minutes' => ['Request kitne minute baad expire ho', 'number'],
        'avg_speed_kmh' => ['Average speed (km/h) ETA ke liye', 'number'],
    ],
    'Platform fee' => [
        'commission_percent' => ['Commission % har mukammal order par', 'number'],
        'fee_check_hour' => ['Suspension check ka waqt (0-23). Pichle din ki fee is ghante tak approve na ho to suspend', 'number'],
        'fee_payment_accounts' => ['Fee kis account mein bhejein (technician wallet mein dikhta hai)', 'textarea'],
    ],
    'Donation page' => [
        'donation_text' => ['Donation page ka paigham', 'textarea'], 'donation_accounts' => ['Donation accounts', 'textarea'],
    ],
    'Online payment & wallet' => [
        'pay_online_enabled' => ['Online payment (Safepay / JazzCash / Easypaisa) chalu', 'bool'],
        'pay_wallet_enabled' => ['BulaoJi wallet se payment chalu', 'bool'],
        'payments_demo' => ['Demo payment button (sirf Testing mode mein, asli paisa nahi)', 'bool'],
        'min_topup' => ['Kam se kam wallet top-up (Rs)', 'number'],
        'min_payout' => ['Technician kam se kam kitna withdraw kare (Rs)', 'number'],
    ],
    'OTP login (SMS / WhatsApp)' => [
        'otp_login_enabled' => ['Login page par "OTP se login" dikhayein', 'bool'],
        'otp_signup_required' => ['Naye account par phone OTP se verify karna lazmi', 'bool'],
        'otp_channel' => ['OTP kahan bhejein', ['sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'both' => 'Dono (user chune)']],
    ],
    'Number masking' => [
        'mask_numbers' => ['Customer aur technician ke asal number chhupayein (sirf app call / masked call)', 'bool'],
    ],
    'Surge pricing' => [
        'surge_enabled' => ['Surge pricing chalu', 'bool'],
        'surge_night_start' => ['Raat surge shuru (ghanta 0-23)', 'number'], 'surge_night_end' => ['Raat surge khatam (ghanta 0-23)', 'number'],
        'surge_night_multiplier' => ['Raat multiplier (masalan 1.2)', 'number'],
        'surge_rain_on' => ['BARISH MODE abhi ON (manual)', 'bool'], 'surge_rain_multiplier' => ['Barish multiplier (masalan 1.5)', 'number'],
        'surge_rain_auto' => ['Barish khud detect karein (OpenWeatherMap key chahiye)', 'bool'], 'surge_max' => ['Zyada se zyada multiplier', 'number'],
    ],
    'Scheduled booking' => [
        'schedule_enabled' => ['"Baad mein" (scheduled) booking chalu', 'bool'],
        'schedule_max_days' => ['Kitne din aage tak book ho sakta hai', 'number'], 'schedule_min_minutes' => ['Kam se kam kitne minute baad', 'number'],
        'schedule_start_before_min' => ['Waqt se kitne minute pehle order live ho (technician rawana)', 'number'],
    ],
    'Before / after photos' => [
        'photos_required' => ['Technician ke liye kaam se pehle aur baad ki photo lazmi', 'bool'],
    ],
    'Technician levels' => [
        'levels_enabled' => ['Bronze / Silver / Gold levels chalu (behtar ko pehle request)', 'bool'],
        'level_silver_jobs' => ['Silver: kam se kam jobs', 'number'], 'level_silver_rating' => ['Silver: kam se kam rating', 'number'],
        'level_gold_jobs' => ['Gold: kam se kam jobs', 'number'], 'level_gold_rating' => ['Gold: kam se kam rating', 'number'],
        'level_delay_silver' => ['Silver ko request kitne second baad dikhe', 'number'], 'level_delay_bronze' => ['Bronze ko request kitne second baad dikhe', 'number'],
    ],
    'Auto-block' => [
        'autoblock_enabled' => ['Kam rating / zyada cancel par khud warning aur suspension', 'bool'],
        'autoblock_min_rating' => ['Is rating se kam par suspend', 'number'], 'autoblock_warn_rating' => ['Is rating se kam par warning', 'number'],
        'autoblock_min_reviews' => ['Kam se kam kitne reviews ke baad rating check ho', 'number'],
        'autoblock_cancel_limit' => ['Itne cancel par suspend', 'number'], 'autoblock_cancel_days' => ['... kitne din mein', 'number'],
    ],
    'Promo & referral' => [
        'referral_enabled' => ['Referral ("Dost ko bulao") chalu', 'bool'],
        'referral_bonus_referrer' => ['Customer referral: bulane wale ko bonus (Rs, wallet)', 'number'],
        'referral_bonus_new' => ['Naye customer ko welcome bonus (Rs, wallet)', 'number'],
        'tech_referral_bonus' => ['Technician referral bonus (Rs, fee mein se kam)', 'number'],
        'tech_referral_jobs' => ['Naya technician kitni jobs kare tab bonus mile', 'number'],
    ],
    'SOS' => [
        'sos_enabled' => ['SOS button chalu', 'bool'], 'sos_helpline' => ['Emergency number (police)', 'text'],
    ],
    'Language' => [
        'urdu_enabled' => ['Urdu interface ka button dikhayein', 'bool'],
    ],
];
if (is_post()) {
    csrf_check();
    foreach ($groups as $fields) {
        foreach ($fields as $key => [$label, $type]) {
            if ($type === 'bool') {
                set_setting($key, !empty($_POST[$key]) ? '1' : '0');
                continue;
            }
            if (is_array($type)) {
                if (isset($_POST[$key]) && isset($type[$_POST[$key]])) {
                    set_setting($key, (string)$_POST[$key]);
                }
                continue;
            }
            if (isset($_POST[$key])) {
                $v = trim((string)$_POST[$key]);
                if ($type === 'number') $v = (string)max(0, (float)$v);
                set_setting($key, mb_substr($v, 0, 3000));
            }
        }
    }
    set_setting('fee_check_hour', (string)min(23, (int)setting('fee_check_hour', 9)));
    set_setting('commission_percent', (string)min(100, (float)setting('commission_percent', 10)));
    flash('ok', 'Settings save ho gayi.');
    redirect('admin/settings.php');
}
admin_header('Settings', 'settings');
echo nf_admin_bar('urdu');
?>
<form method="post">
<?= csrf_field() ?>
<?php foreach ($groups as $title => $fields): ?>
  <?php admin_card_start($title); ?>
  <div id="<?= e(strtolower(strtok($title, ' '))) ?>" class="grid gap-4 md:grid-cols-2">
    <?php foreach ($fields as $key => [$label, $type]): ?>
      <div class="<?= $type === 'textarea' ? 'md:col-span-2' : '' ?>"><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label>
      <?php if ($type === 'bool'): ?><label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3"><input type="checkbox" class="h-5 w-5" name="<?= $key ?>" value="1" <?= setting($key, '0') === '1' ? 'checked' : '' ?>><span class="text-sm font-bold">ON</span></label>
      <?php elseif (is_array($type)): ?><select class="field" name="<?= $key ?>"><?php foreach ($type as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)setting($key) === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <?php elseif ($type === 'textarea'): ?><textarea class="field" name="<?= $key ?>" rows="3"><?= e(setting($key)) ?></textarea><?php else: ?><input class="field" name="<?= $key ?>" value="<?= e(setting($key)) ?>" <?= $type === 'number' ? 'inputmode="decimal"' : '' ?>><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <?php admin_card_end(); ?>
<?php endforeach; ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
</form>
<?php admin_card_start('Server keys'); ?>
<p class="mb-3 text-sm"><a class="font-bold underline" href="<?= e(url('admin/integrations.php')) ?>">Admin > Integrations</a> mein payment, SMS, WhatsApp, Twilio, Firebase aur Google Maps ki keys daalein.</p>
<ul class="space-y-2 text-sm">
  <li><b>Email (SMTP):</b> <?= config('smtp_host') ? '<span class="text-emerald-600">configured (' . e(config('smtp_host')) . ')</span>' : '<span class="text-amber-600">PHP mail() use ho raha hai. SMTP behtar hai.</span>' ?></li>
  <li><b>Firebase push:</b> <?= fcm_enabled() ? '<span class="text-emerald-600">ON</span>' : '<span class="text-amber-600">OFF (in-app notifications chal rahi hain)</span>' ?></li>
  <li><b>TURN server (calls):</b> <?= ikey('turn_url') ? '<span class="text-emerald-600">configured</span>' : '<span class="text-amber-600">Sirf STUN. Kuch mobile networks par call connect nahi hogi.</span>' ?></li>
  <li><b>HTTPS:</b> <?= strpos(BASE_URL, 'https://') === 0 ? '<span class="text-emerald-600">ON</span>' : '<span class="text-rose-600">OFF. Live location aur in-app call ke liye HTTPS zaroori hai.</span>' ?></li>
  <li><b>Cron URL:</b> <code class="break-all rounded bg-slate-100 px-2 py-1"><?= e(url('cron/nightly-fees.php?key=YOUR_CRON_KEY')) ?></code></li>
</ul>
<form method="post" action="<?= e(url('admin/test-email.php')) ?>" class="mt-4 flex gap-2"><?= csrf_field() ?><input class="field !w-72 !py-2" type="email" name="to" placeholder="Test email address" required><button class="btn btn-light !py-2">Test email bhejein</button></form>
<?php admin_card_end(); admin_footer();
