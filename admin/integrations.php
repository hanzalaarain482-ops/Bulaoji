<?php
/** Admin > Integrations: API keys for payments, SMS/WhatsApp, Twilio, Firebase, Google Maps, weather. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$keys = integration_keys();
$switches = [
    'Safepay' => ['safepay_enabled' => ['Safepay chalu', ['0' => 'Band', '1' => 'Chalu']], 'safepay_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'JazzCash' => ['jazzcash_enabled' => ['JazzCash chalu', ['0' => 'Band', '1' => 'Chalu']], 'jazzcash_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'Easypaisa' => ['easypaisa_enabled' => ['Easypaisa chalu', ['0' => 'Band', '1' => 'Chalu']], 'easypaisa_env' => ['Environment', ['sandbox' => 'Sandbox (test)', 'production' => 'Live']]],
    'Twilio (SMS, WhatsApp, masked calls)' => [],
    'Local SMS gateway (Pakistan)' => [],
    'WhatsApp Cloud API (Meta)' => [],
    'Firebase push' => [],
    'Maps & weather' => ['routing_provider' => ['Road route / ETA', ['osrm' => 'OSRM (free, no key)', 'google' => 'Google Maps (key chahiye)', 'none' => 'Seedhi line (band)']]],
];
$providers = [
    'sms_provider' => ['SMS kis se jaye', ['none' => 'Koi nahi', 'twilio' => 'Twilio', 'http' => 'Local SMS gateway (URL)']],
    'whatsapp_provider' => ['WhatsApp kis se jaye', ['none' => 'Koi nahi', 'meta' => 'WhatsApp Cloud API (Meta)', 'twilio' => 'Twilio WhatsApp']],
];

if (is_post()) {
    csrf_check();
    if (input('action') === 'test_sms') {
        $phone = normalize_phone(input('phone'));
        if (input('channel') === 'whatsapp') {
            [$ok, $err] = whatsapp_send_otp($phone, '123456');
        } else {
            [$ok, $err] = sms_send($phone, 'BulaoJi test SMS. Settings theek hain.');
        }
        flash($ok ? 'ok' : 'error', $ok ? 'Test message bhej diya: ' . $phone : 'Nahi gaya: ' . ($err ?: 'provider/keys check karein'));
        redirect('admin/integrations.php');
    }
    foreach ($keys as $k => [$label, $group, $secret]) {
        if (!isset($_POST[$k])) {
            continue;
        }
        $v = trim((string)$_POST[$k]);
        if ($secret && $v === '') {
            continue; // empty secret field = keep the saved value
        }
        if (!empty($_POST['clear'][$k])) {
            $v = '';
        }
        set_setting('k_' . $k, mb_substr($v, 0, 8000));
    }
    foreach ($_POST['clear'] ?? [] as $k => $on) {
        if (isset($keys[$k]) && $on) {
            set_setting('k_' . $k, '');
        }
    }
    foreach (array_merge(...array_values($switches)) + $providers as $k => [$label, $opts]) {
        if (isset($_POST[$k]) && isset($opts[$_POST[$k]])) {
            set_setting($k, (string)$_POST[$k]);
        }
    }
    flash('ok', 'Integrations save ho gayi.');
    redirect('admin/integrations.php');
}

$status = [
    'Safepay' => gateway_ready('safepay'), 'JazzCash' => gateway_ready('jazzcash'), 'Easypaisa' => gateway_ready('easypaisa'),
    'SMS' => sms_available(), 'WhatsApp' => whatsapp_available(), 'Masked calls' => masked_calls_ready(), 'Firebase push' => fcm_enabled(),
    'Google Maps' => ikey('google_maps_key') !== '', 'Weather (auto barish)' => ikey('openweather_key') !== '',
];
$grouped = [];
foreach ($keys as $k => $row) {
    $grouped[$row[1]][$k] = $row;
}
admin_header('Integrations (API keys)', 'integrations');
?>
<div class="mb-6 grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
  <?php foreach ($status as $label => $on): ?>
    <div class="rounded-2xl border <?= $on ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-white' ?> p-4"><p class="text-xs font-bold uppercase tracking-wider text-slate-500"><?= e($label) ?></p><p class="mt-1 font-extrabold <?= $on ? 'text-emerald-700' : 'text-slate-400' ?>"><?= $on ? '✓ Chalu' : 'Keys nahi / band' ?></p></div>
  <?php endforeach; ?>
</div>
<p class="mb-4 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900"><i class="fa-solid fa-circle-info mr-1"></i> Har key ke baghair bhi app chalti hai: payment na ho to cash, SMS na ho to password login, Firebase na ho to in-app notifications, Google na ho to free OSRM route. Secret keys save hone ke baad chhupa di jati hain. Khaali chhorein to purani key rehti hai.</p>
<form method="post" autocomplete="off">
<?= csrf_field() ?>
<?php foreach ($grouped as $group => $fields): ?>
  <?php admin_card_start($group); ?>
  <div class="grid gap-4 md:grid-cols-2">
    <?php foreach ($switches[$group] ?? [] as $k => [$label, $opts]): ?>
      <div><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label><select class="field" name="<?= e($k) ?>"><?php foreach ($opts as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)setting($k) === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endforeach; ?>
    <?php if ($group === 'Twilio (SMS, WhatsApp, masked calls)'): foreach ($providers as $k => [$label, $opts]): ?>
      <div><label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?></label><select class="field" name="<?= e($k) ?>"><?php foreach ($opts as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)setting($k, 'none') === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <?php endforeach; endif; ?>
    <?php foreach ($fields as $k => [$label, $g, $secret, $help]): $has = ikey($k) !== ''; ?>
      <div class="<?= $k === 'fcm_service_account_json' || $k === 'sms_http_url' ? 'md:col-span-2' : '' ?>">
        <label class="label !normal-case !tracking-normal !text-sm"><?= e($label) ?> <?php if ($has): ?><span class="ml-1 rounded-full bg-emerald-100 px-2 text-[10px] font-bold text-emerald-700">saved</span><?php endif; ?></label>
        <?php if ($k === 'fcm_service_account_json'): ?>
          <textarea class="field font-mono text-xs" name="<?= e($k) ?>" rows="3" placeholder="<?= $has ? '•••••• (saved, khaali chhorein to wahi rahegi)' : '{ &quot;type&quot;: &quot;service_account&quot;, ... }' ?>"></textarea>
        <?php else: ?>
          <input class="field" name="<?= e($k) ?>" value="<?= $secret ? '' : e(ikey($k)) ?>" placeholder="<?= $secret && $has ? '•••••• (saved)' : '' ?>" <?= $secret ? 'type="password" autocomplete="new-password"' : '' ?>>
        <?php endif; ?>
        <?php if ($help): ?><p class="mt-1 text-xs text-slate-500"><?= e($help) ?></p><?php endif; ?>
        <?php if ($secret && $has): ?><label class="mt-1 inline-flex items-center gap-1 text-xs text-rose-600"><input type="checkbox" name="clear[<?= e($k) ?>]" value="1"> hata dein</label><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (in_array($group, ['Safepay', 'JazzCash', 'Easypaisa'], true)): ?>
    <p class="mt-3 text-xs text-slate-500">Return URL: <code class="rounded bg-slate-100 px-1"><?= e(url('pay/return.php')) ?></code></p>
  <?php endif; ?>
  <?php admin_card_end(); ?>
<?php endforeach; ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save</button>
</form>
<?php admin_card_start('Test SMS / WhatsApp'); ?>
<form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="test_sms"><input class="field !w-56 !py-2" name="phone" placeholder="03XXXXXXXXX" required><select class="field !w-40 !py-2" name="channel"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select><button class="btn btn-dark !py-2">Bhejein</button></form>
<?php admin_card_end(); admin_footer();
