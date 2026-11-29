<?php
/** Admin > App Settings > one section (?section=...). Without a section it opens the App Settings page. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$sections = bj_settings_sections();
$key = input('section');
if ($key !== 'server' && !isset($sections[$key])) {
    redirect('admin/app-settings.php');
}

if ($key === 'server') {
    admin_header('Server status & test email', 'settings');
    echo '<a class="mb-4 inline-flex items-center gap-2 text-sm font-bold text-slate-600 hover:text-ink" href="' . e(url('admin/app-settings.php')) . '"><i class="fa-solid fa-arrow-left"></i> App Settings</a>';
    admin_card_start('Server keys');
    ?>
<p class="mb-3 text-sm"><a class="font-bold underline" href="<?= e(url('admin/app-settings.php?q=api')) ?>">App Settings > Integrations & API keys</a>: add the keys for payments, SMS, WhatsApp, Twilio, Firebase, Google Maps and translation.</p>
<ul class="space-y-2 text-sm">
  <li><b>Email (SMTP):</b> <?= config('smtp_host') ? '<span class="text-emerald-600">configured (' . e(config('smtp_host')) . ')</span>' : '<span class="text-amber-600">PHP mail() is being used. SMTP is better.</span>' ?></li>
  <li><b>Firebase push:</b> <?= fcm_enabled() ? '<span class="text-emerald-600">ON</span>' : '<span class="text-amber-600">OFF (in-app notifications are working)</span>' ?></li>
  <li><b>TURN server (calls):</b> <?= ikey('turn_url') ? '<span class="text-emerald-600">configured</span>' : '<span class="text-amber-600">STUN only. Calls will not connect on some mobile networks.</span>' ?></li>
  <li><b>HTTPS:</b> <?= strpos(BASE_URL, 'https://') === 0 ? '<span class="text-emerald-600">ON</span>' : '<span class="text-rose-600">OFF. HTTPS is required for live location and in-app calls.</span>' ?></li>
  <li><b>Cron URL:</b> <code class="break-all rounded bg-slate-100 px-2 py-1"><?= e(url('cron/nightly-fees.php?key=YOUR_CRON_KEY')) ?></code></li>
</ul>
<form method="post" action="<?= e(url('admin/test-email.php')) ?>" class="mt-4 flex flex-wrap gap-2"><?= csrf_field() ?><input class="field !w-72 !py-2" type="email" name="to" placeholder="Test email address" required><button class="btn btn-light !py-2">Send test email</button></form>
    <?php
    admin_card_end();
    admin_footer();
    exit;
}

[$title, $icon, $desc, $fields] = $sections[$key];
if (is_post()) {
    csrf_check();
    foreach ($fields as $k => [$label, $type]) {
        if ($type === 'bool') {
            set_setting($k, !empty($_POST[$k]) ? '1' : '0');
            continue;
        }
        if (is_array($type)) {
            if (isset($_POST[$k]) && isset($type[$_POST[$k]])) {
                set_setting($k, (string)$_POST[$k]);
            }
            continue;
        }
        if (isset($_POST[$k])) {
            $v = trim((string)$_POST[$k]);
            if ($type === 'number') {
                $v = (string)max(0, (float)$v);
            }
            set_setting($k, mb_substr($v, 0, 3000));
        }
    }
    if ($key === 'fee') {
        set_setting('fee_check_hour', (string)min(23, (int)setting('fee_check_hour', 9)));
        set_setting('commission_percent', (string)min(100, (float)setting('commission_percent', 10)));
    }
    flash('ok', 'Settings saved.');
    redirect('admin/settings.php?section=' . $key);
}

admin_header($title, 'settings');
?>
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm font-bold text-slate-600">
  <a class="inline-flex items-center gap-2 hover:text-ink" href="<?= e(url('admin/app-settings.php')) ?>"><i class="fa-solid fa-arrow-left"></i> App Settings</a>
  <span class="text-slate-300">/</span><span class="text-ink"><?= e($title) ?></span>
</div>
<form method="post">
<?= csrf_field() ?>
<?php admin_card_start($title); ?>
  <p class="-mt-1 mb-4 flex items-center gap-2 text-sm text-slate-500"><i class="fa-solid <?= e($icon) ?>"></i><?= e($desc) ?></p>
  <div class="grid gap-4 md:grid-cols-2">
    <?php foreach ($fields as $k => [$label, $type]): ?>
      <div class="<?= $type === 'textarea' ? 'md:col-span-2' : '' ?>"><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label>
      <?php if ($type === 'bool'): ?><label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3"><input type="checkbox" class="h-5 w-5" name="<?= e($k) ?>" value="1" <?= setting($k, '0') === '1' ? 'checked' : '' ?>><span class="text-sm font-bold">ON</span></label>
      <?php elseif (is_array($type)): ?><select class="field" name="<?= e($k) ?>"><?php foreach ($type as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)setting($k) === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <?php elseif ($type === 'textarea'): ?><textarea class="field" name="<?= e($k) ?>" rows="3"><?= e(setting($k)) ?></textarea><?php else: ?><input class="field" name="<?= e($k) ?>" value="<?= e(setting($k)) ?>" <?= $type === 'number' ? 'inputmode="decimal"' : '' ?>><?php endif; ?></div>
    <?php endforeach; ?>
  </div>
<?php admin_card_end(); ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save</button>
</form>
<?php admin_footer();
