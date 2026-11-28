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
];
if (is_post()) {
    csrf_check();
    foreach ($groups as $fields) {
        foreach ($fields as $key => [$label, $type]) {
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
?>
<form method="post">
<?= csrf_field() ?>
<?php foreach ($groups as $title => $fields): ?>
  <?php admin_card_start($title); ?>
  <div id="<?= e(strtolower(strtok($title, ' '))) ?>" class="grid gap-4 md:grid-cols-2">
    <?php foreach ($fields as $key => [$label, $type]): ?>
      <div class="<?= $type === 'textarea' ? 'md:col-span-2' : '' ?>"><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label>
      <?php if ($type === 'textarea'): ?><textarea class="field" name="<?= $key ?>" rows="3"><?= e(setting($key)) ?></textarea><?php else: ?><input class="field" name="<?= $key ?>" value="<?= e(setting($key)) ?>" <?= $type === 'number' ? 'inputmode="decimal"' : '' ?>><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
  <?php admin_card_end(); ?>
<?php endforeach; ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
</form>
<?php admin_card_start('Server keys (core/config.local.php)'); ?>
<ul class="space-y-2 text-sm">
  <li><b>Email (SMTP):</b> <?= config('smtp_host') ? '<span class="text-emerald-600">configured (' . e(config('smtp_host')) . ')</span>' : '<span class="text-amber-600">PHP mail() use ho raha hai. SMTP behtar hai.</span>' ?></li>
  <li><b>Firebase push:</b> <?= fcm_enabled() ? '<span class="text-emerald-600">ON</span>' : '<span class="text-amber-600">OFF (in-app notifications chal rahi hain)</span>' ?></li>
  <li><b>TURN server (calls):</b> <?= config('turn_url') ? '<span class="text-emerald-600">configured</span>' : '<span class="text-amber-600">Sirf STUN. Kuch mobile networks par call connect nahi hogi.</span>' ?></li>
  <li><b>HTTPS:</b> <?= strpos(BASE_URL, 'https://') === 0 ? '<span class="text-emerald-600">ON</span>' : '<span class="text-rose-600">OFF. Live location aur in-app call ke liye HTTPS zaroori hai.</span>' ?></li>
  <li><b>Cron URL:</b> <code class="break-all rounded bg-slate-100 px-2 py-1"><?= e(url('cron/nightly-fees.php?key=YOUR_CRON_KEY')) ?></code></li>
</ul>
<form method="post" action="<?= e(url('admin/test-email.php')) ?>" class="mt-4 flex gap-2"><?= csrf_field() ?><input class="field !w-72 !py-2" type="email" name="to" placeholder="Test email address" required><button class="btn btn-light !py-2">Test email bhejein</button></form>
<?php admin_card_end(); admin_footer();
