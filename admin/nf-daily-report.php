<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'send') {
        $r = daily_report_send(preg_match('/^\d{4}-\d{2}-\d{2}$/', input('date')) ? input('date') : null);
        flash($r['email'] || $r['whatsapp'] ? 'ok' : 'error', 'Email: ' . ($r['email'] ? 'sent (' . $r['to_email'] . ')' : 'not sent') . ' · WhatsApp: ' . ($r['whatsapp'] ? 'sent' : ($r['to_wa'] ? 'not sent (check keys)' : 'number not set')));
    } else {
        nf_save_settings(['nf_report_hour' => 'int', 'nf_report_email' => 'email', 'nf_report_whatsapp' => 'phone']);
    }
    redirect('admin/nf-daily-report.php');
}
$date = preg_match('/^\d{4}-\d{2}-\d{2}$/', input('date')) ? input('date') : date('Y-m-d');
$r = daily_report_build($date);
$log = q('SELECT * FROM nf_daily_reports ORDER BY report_date DESC LIMIT 30')->fetchAll();
admin_header('Daily report', 'nf-daily-report');
echo nf_admin_bar('daily_report');
?>
<div class="grid gap-6 xl:grid-cols-[1.2fr_1fr]">
<?php admin_card_start('Report: ' . date('d M Y', strtotime($date)), '<form class="flex gap-2"><input type="date" class="field !py-1.5" name="date" value="' . e($date) . '"><button class="btn btn-light !py-1.5 text-sm">View</button></form>'); ?>
  <div class="grid gap-3 sm:grid-cols-2"><?php foreach ($r['stats'] as $k => $v): ?><div class="rounded-xl bg-slate-50 p-3"><p class="text-xs font-bold uppercase text-slate-500"><?= e($k) ?></p><p class="text-xl font-extrabold text-ink"><?= e($v) ?></p></div><?php endforeach; ?></div>
  <h3 class="mt-5 font-extrabold text-ink">Message preview</h3>
  <pre class="mt-2 whitespace-pre-wrap rounded-2xl bg-emerald-50 p-4 font-sans text-sm text-slate-800 ring-1 ring-emerald-200"><?= e($r['text']) ?></pre>
  <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><button name="action" value="send" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Send now</button></form>
<?php admin_card_end(); ?>
<div>
<?php admin_card_start('Settings');
echo nf_settings_form([
    'nf_report_hour' => ['At what hour every day (0-23)', 'int', 'For example 22 = 10 pm'],
    'nf_report_email' => ['Send by email', 'email', 'Empty = contact email from Settings'],
    'nf_report_whatsapp' => ['WhatsApp number', 'phone', 'WhatsApp API keys needed'],
]); ?>
<p class="mt-3 text-xs text-slate-500">When ON, it runs automatically every day after this time (when the site is used, or by cron). For email, set SMTP in <code>core/config.local.php</code>.</p>
<?php admin_card_end(); admin_card_start('Sent reports'); ?>
<table class="tbl"><tr><th>Date</th><th>Email</th><th>WhatsApp</th></tr>
<?php foreach ($log as $l): ?><tr><td><a class="underline" href="?date=<?= e($l['report_date']) ?>"><?= e(date('d M Y', strtotime($l['report_date']))) ?></a></td><td><?= $l['sent_email'] ? '✅' : '—' ?></td><td><?= $l['sent_whatsapp'] ? '✅' : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$log): ?><tr><td colspan="3" class="text-slate-400">No reports sent yet</td></tr><?php endif; ?>
</table>
<?php admin_card_end(); ?>
</div>
</div>
<?php admin_footer();
