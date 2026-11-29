<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'settings') {
        nf_save_settings(['nf_whatsapp_updates' => 'bool']);
    } elseif ($a === 'handled') {
        q('UPDATE nf_wa_log SET handled = 1 WHERE id = ?', [input_int('id')]);
    } elseif ($a === 'reply') {
        $phone = normalize_phone(input('phone'));
        $text = mb_substr(input('text'), 0, 1000);
        if ($phone && $text !== '') {
            $ok = wa_text($phone, $text);
            q("UPDATE nf_wa_log SET handled = 1 WHERE direction = 'in' AND phone = ?", [$phone]);
            flash($ok ? 'ok' : 'error', $ok ? 'Reply sent.' : 'Not sent by WhatsApp (check the keys). Send it yourself with "Open WhatsApp" below.');
        }
    } elseif ($a === 'test') {
        $phone = normalize_phone(input('phone'));
        $ok = $phone && wa_text($phone, 'BulaoJi test message ✅ ' . date('d M h:i A'));
        flash($ok ? 'ok' : 'error', $ok ? 'Test message sent.' : 'Not sent. Check the WhatsApp keys in Integrations and the WhatsApp provider in Settings.');
    }
    redirect('admin/nf-whatsapp.php');
}
$inbox = q("SELECT * FROM nf_wa_log WHERE direction = 'in' ORDER BY handled, id DESC LIMIT 60")->fetchAll();
$out = q("SELECT * FROM nf_wa_log WHERE direction = 'out' ORDER BY id DESC LIMIT 40")->fetchAll();
$ready = whatsapp_available();
admin_header('WhatsApp booking + updates', 'nf-whatsapp');
echo nf_admin_bar('whatsapp');
?>
<div class="mb-6 grid gap-4 lg:grid-cols-3">
  <div class="rounded-2xl border-2 <?= $ready ? 'border-emerald-300 bg-emerald-50' : 'border-amber-300 bg-amber-50' ?> p-5 lg:col-span-2">
    <p class="font-extrabold text-ink"><?= $ready ? '✅ WhatsApp API connected (' . e(setting('whatsapp_provider')) . ')' : '⚠️ WhatsApp API is not connected yet' ?></p>
    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-slate-700">
      <li><b>WhatsApp booking button</b> (customer home + website): works even without keys, opens a chat directly with your number <b><?= e(setting('contact_whatsapp')) ?></b> (change the number in Settings).</li>
      <li><b>Order updates</b> (technician on the way, arrived, completed, payment) to the customer on WhatsApp: API keys needed.</li>
      <li><b>Incoming messages</b> here in the inbox: set the Meta webhook URL <code class="rounded bg-white px-1"><?= e(url('api/whatsapp.php')) ?></code> (Twilio: use the same URL in "When a message comes in").</li>
    </ul>
    <p class="mt-3 text-sm"><a class="font-bold underline" href="<?= e(url('admin/integrations.php?group=whatsapp')) ?>">App Settings > WhatsApp Cloud API</a>: add the token, phone ID, verify token and app secret (or use <a class="font-bold underline" href="<?= e(url('admin/integrations.php?group=twilio')) ?>">Twilio</a>), then choose the WhatsApp provider on the same page.</p>
  </div>
  <div class="rounded-2xl bg-white p-5 shadow-sm">
    <?= nf_settings_form(['nf_whatsapp_updates' => ['Send order updates on WhatsApp', 'bool', '']]) ?>
    <form method="post" class="mt-4 flex gap-2"><?= csrf_field() ?><input class="field !py-2" name="phone" placeholder="03XXXXXXXXX"><button name="action" value="test" class="btn btn-light !py-2 whitespace-nowrap">Send test</button></form>
  </div>
</div>
<?php admin_card_start('Inbox: customer messages'); ?>
<div class="space-y-3">
<?php foreach ($inbox as $m): $wa = 'https://wa.me/' . ltrim(phone_e164($m['phone']), '+'); ?>
  <div class="rounded-2xl border <?= $m['handled'] ? 'border-slate-200 opacity-70' : 'border-emerald-300' ?> p-4">
    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-extrabold text-ink"><i class="fa-brands fa-whatsapp text-emerald-500"></i> <?= e($m['name'] ?: 'Customer') ?> <span class="text-sm font-semibold text-slate-500"><?= e($m['phone']) ?></span><?= nf_demo_badge($m) ?></p><span class="text-xs text-slate-400"><?= e(time_ago($m['created_at'])) ?></span></div>
    <p class="mt-2 whitespace-pre-line text-sm text-slate-700"><?= e($m['body']) ?></p>
    <?php if (!$m['handled']): ?>
    <form method="post" class="mt-3 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="phone" value="<?= e($m['phone']) ?>"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
      <input class="field !py-2 min-w-[240px] flex-1" name="text" value="<?= e('Assalam o alaikum! Book in 1 minute with the BulaoJi app: ' . url('register.php')) ?>">
      <button name="action" value="reply" class="btn btn-green !py-2">API response</button>
      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-light !py-2">Open WhatsApp</a>
      <button name="action" value="handled" class="btn btn-light !py-2">Done</button>
    </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php if (!$inbox): ?><p class="text-slate-400">No messages yet</p><?php endif; ?>
</div>
<?php admin_card_end(); admin_card_start('Sent messages'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Number</th><th>Message</th><th>Status</th><th>Time</th></tr>
<?php foreach ($out as $m): ?><tr><td><?= e($m['phone']) ?><?= nf_demo_badge($m) ?></td><td class="max-w-md whitespace-pre-line text-xs"><?= e(mb_substr($m['body'], 0, 200)) ?></td><td class="font-bold <?= $m['status'] === 'sent' ? 'text-emerald-600' : 'text-rose-600' ?>"><?= e($m['status']) ?><?= $m['error'] ? '<br><span class="text-xs font-normal text-slate-500">' . e($m['error']) . '</span>' : '' ?></td><td class="text-xs text-slate-500"><?= e(time_ago($m['created_at'])) ?></td></tr><?php endforeach; ?>
<?php if (!$out): ?><tr><td colspan="4" class="text-slate-400">None yet</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
