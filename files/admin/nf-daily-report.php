<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'send') {
        $r = daily_report_send(preg_match('/^\d{4}-\d{2}-\d{2}$/', input('date')) ? input('date') : null);
        flash($r['email'] || $r['whatsapp'] ? 'ok' : 'error', 'Email: ' . ($r['email'] ? 'chali gayi (' . $r['to_email'] . ')' : 'nahi gayi') . ' · WhatsApp: ' . ($r['whatsapp'] ? 'chala gaya' : ($r['to_wa'] ? 'nahi gaya (keys check karein)' : 'number set nahi')));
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
<?php admin_card_start('Report: ' . date('d M Y', strtotime($date)), '<form class="flex gap-2"><input type="date" class="field !py-1.5" name="date" value="' . e($date) . '"><button class="btn btn-light !py-1.5 text-sm">Dekhein</button></form>'); ?>
  <div class="grid gap-3 sm:grid-cols-2"><?php foreach ($r['stats'] as $k => $v): ?><div class="rounded-xl bg-slate-50 p-3"><p class="text-xs font-bold uppercase text-slate-500"><?= e($k) ?></p><p class="text-xl font-extrabold text-ink"><?= e($v) ?></p></div><?php endforeach; ?></div>
  <h3 class="mt-5 font-extrabold text-ink">Message aisa jayega</h3>
  <pre class="mt-2 whitespace-pre-wrap rounded-2xl bg-emerald-50 p-4 font-sans text-sm text-slate-800 ring-1 ring-emerald-200"><?= e($r['text']) ?></pre>
  <form method="post" class="mt-3"><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><button name="action" value="send" class="btn btn-primary"><i class="fa-solid fa-paper-plane"></i> Abhi bhejein</button></form>
<?php admin_card_end(); ?>
<div>
<?php admin_card_start('Settings');
echo nf_settings_form([
    'nf_report_hour' => ['Har roz kitne baje (0-23)', 'int', 'Masalan 22 = raat 10 baje'],
    'nf_report_email' => ['Email par bhejein', 'email', 'Khaali = Settings wala contact email'],
    'nf_report_whatsapp' => ['WhatsApp number', 'phone', 'WhatsApp API keys chahiye'],
]); ?>
<p class="mt-3 text-xs text-slate-500">ON ho to har roz is waqt ke baad khud chala jata hai (site ke chalne par, ya cron se). Email ke liye <code>core/config.local.php</code> mein SMTP set ho.</p>
<?php admin_card_end(); admin_card_start('Bheje gaye reports'); ?>
<table class="tbl"><tr><th>Tareekh</th><th>Email</th><th>WhatsApp</th></tr>
<?php foreach ($log as $l): ?><tr><td><a class="underline" href="?date=<?= e($l['report_date']) ?>"><?= e(date('d M Y', strtotime($l['report_date']))) ?></a></td><td><?= $l['sent_email'] ? '✅' : '—' ?></td><td><?= $l['sent_whatsapp'] ? '✅' : '—' ?></td></tr><?php endforeach; ?>
<?php if (!$log): ?><tr><td colspan="3" class="text-slate-400">Abhi koi report nahi gayi</td></tr><?php endif; ?>
</table>
<?php admin_card_end(); ?>
</div>
</div>
<?php admin_footer();
