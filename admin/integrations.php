<?php
/** Admin > App Settings > Integrations: API keys of one service (?group=safepay|jazzcash|...). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$keys = integration_keys();
$groupsMeta = bj_integration_groups();
$slug = input('group');
if (!isset($groupsMeta[$slug])) {
    redirect('admin/app-settings.php');
}
[$group, $icon, $desc] = $groupsMeta[$slug];
$switches = [
    'Safepay' => ['safepay_enabled' => ['Safepay on', ['0' => 'Off', '1' => 'On']], 'safepay_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'JazzCash' => ['jazzcash_enabled' => ['JazzCash on', ['0' => 'Off', '1' => 'On']], 'jazzcash_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'Easypaisa' => ['easypaisa_enabled' => ['Easypaisa on', ['0' => 'Off', '1' => 'On']], 'easypaisa_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'Maps & weather' => ['routing_provider' => ['Road route / ETA', ['osrm' => 'OSRM (free, no key)', 'google' => 'Google Maps (key needed)', 'none' => 'Straight line (off)']]],
];
$providers = [
    'sms_provider' => ['Send SMS with', ['none' => 'None', 'twilio' => 'Twilio', 'http' => 'Local SMS gateway (URL)']],
    'whatsapp_provider' => ['Send WhatsApp with', ['none' => 'None', 'meta' => 'WhatsApp Cloud API (Meta)', 'twilio' => 'Twilio WhatsApp']],
];
// the provider pickers are shown on the SMS / WhatsApp groups
$groupProviders = in_array($slug, ['twilio', 'local-sms', 'whatsapp'], true) ? $providers : [];
$fields = array_filter($keys, static fn($row) => $row[1] === $group);
$mySwitches = ($switches[$group] ?? []) + $groupProviders;

if (is_post()) {
    csrf_check();
    if (input('action') === 'test_sms') {
        $phone = normalize_phone(input('phone'));
        if (input('channel') === 'whatsapp') {
            [$ok, $err] = whatsapp_send_otp($phone, '123456');
        } else {
            [$ok, $err] = sms_send($phone, 'BulaoJi test SMS. Settings are correct.');
        }
        flash($ok ? 'ok' : 'error', $ok ? 'Test message sent: ' . $phone : 'Not sent: ' . ($err ?: 'check provider/keys'));
        redirect('admin/integrations.php?group=' . $slug);
    }
    foreach ($fields as $k => [$label, $g, $secret]) {
        if (!isset($_POST[$k])) {
            continue;
        }
        $v = trim((string)$_POST[$k]);
        if ($secret && $v === '') {
            continue; // empty secret field = keep the saved value
        }
        set_setting('k_' . $k, mb_substr($v, 0, 8000));
    }
    foreach ($_POST['clear'] ?? [] as $k => $on) {
        if (isset($fields[$k]) && $on) {
            set_setting('k_' . $k, '');
        }
    }
    foreach ($mySwitches as $k => [$label, $opts]) {
        if (isset($_POST[$k]) && isset($opts[$_POST[$k]])) {
            set_setting($k, (string)$_POST[$k]);
        }
    }
    flash('ok', 'Integrations saved.');
    redirect('admin/integrations.php?group=' . $slug);
}

$ready = bj_integration_ready($slug);
admin_header($group, 'integrations');
?>
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm font-bold text-slate-600">
  <a class="inline-flex items-center gap-2 hover:text-ink" href="<?= e(url('admin/app-settings.php')) ?>"><i class="fa-solid fa-arrow-left"></i> App Settings</a>
  <span class="text-slate-300">/</span><span>Integrations & API keys</span><span class="text-slate-300">/</span><span class="text-ink"><?= e($group) ?></span>
</div>
<div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl border-2 <?= $ready ? 'border-emerald-300 bg-emerald-50' : 'border-slate-200 bg-white' ?> p-4">
  <span class="grid h-11 w-11 place-items-center rounded-xl <?= $ready ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-500' ?>"><i class="<?= $icon === 'fa-whatsapp' ? 'fa-brands' : 'fa-solid' ?> <?= e($icon) ?>"></i></span>
  <div class="min-w-0 flex-1"><p class="font-extrabold text-ink"><?= e($group) ?> · <?= $ready ? '<span class="text-emerald-600">✓ On</span>' : '<span class="text-slate-500">No keys / off</span>' ?></p><p class="text-sm text-slate-600"><?= e($desc) ?></p></div>
  <a class="text-sm font-bold underline" href="<?= e(url('admin/app-settings.php?q=api')) ?>">Other integrations</a>
</div>
<p class="mb-4 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900"><i class="fa-solid fa-circle-info mr-1"></i> The app works even without any key: no payment keys = cash, no SMS = password login, no Firebase = in-app notifications, no Google = free OSRM route. Secret keys are hidden after saving. Leave a field empty to keep the old key.</p>
<form method="post" autocomplete="off">
<?= csrf_field() ?>
<?php admin_card_start($group); ?>
  <div class="grid gap-4 md:grid-cols-2">
    <?php foreach ($mySwitches as $k => [$label, $opts]): ?>
      <div><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label><select class="field" name="<?= e($k) ?>"><?php foreach ($opts as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)setting($k, isset($providers[$k]) ? 'none' : '') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endforeach; ?>
    <?php foreach ($fields as $k => [$label, $g, $secret, $help]): $has = ikey($k) !== ''; ?>
      <div class="<?= $k === 'fcm_service_account_json' || $k === 'sms_http_url' ? 'md:col-span-2' : '' ?>">
        <label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?> <?php if ($has): ?><span class="ml-1 rounded-full bg-emerald-100 px-2 text-[10px] font-bold text-emerald-700">saved</span><?php endif; ?></label>
        <?php if ($k === 'fcm_service_account_json'): ?>
          <textarea class="field font-mono text-xs" name="<?= e($k) ?>" rows="3" placeholder="<?= $has ? '•••••• (saved, leave empty to keep it)' : '{ &quot;type&quot;: &quot;service_account&quot;, ... }' ?>"></textarea>
        <?php else: ?>
          <input class="field" name="<?= e($k) ?>" value="<?= $secret ? '' : e(ikey($k)) ?>" placeholder="<?= $secret && $has ? '•••••• (saved)' : '' ?>" <?= $secret ? 'type="password" autocomplete="new-password"' : '' ?>>
        <?php endif; ?>
        <?php if ($help): ?><p class="mt-1 text-xs text-slate-500"><?= e($help) ?></p><?php endif; ?>
        <?php if ($secret && $has): ?><label class="mt-1 inline-flex items-center gap-1 text-xs text-rose-600"><input type="checkbox" name="clear[<?= e($k) ?>]" value="1"> remove</label><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (in_array($slug, ['safepay', 'jazzcash', 'easypaisa'], true)): ?>
    <p class="mt-3 text-xs text-slate-500">Return URL: <code class="rounded bg-slate-100 px-1"><?= e(url('pay/return.php')) ?></code></p>
  <?php endif; ?>
<?php admin_card_end(); ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save</button>
</form>
<?php if (in_array($slug, ['twilio', 'local-sms', 'whatsapp'], true)): ?>
<?php admin_card_start('Test SMS / WhatsApp'); ?>
<form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="test_sms"><input class="field !w-56 !py-2" name="phone" placeholder="03XXXXXXXXX" required><select class="field !w-40 !py-2" name="channel"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select><button class="btn btn-dark !py-2">Send</button></form>
<?php admin_card_end(); ?>
<?php endif; ?>
<?php admin_footer();
