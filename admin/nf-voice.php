<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    nf_save_settings(['nf_voice_max_sec' => 'int']);
    redirect('admin/nf-voice.php');
}
$rows = q("SELECT b.id, b.status, b.created_at, b.voice_path, b.problem_details, u.name cust, c.name cat FROM bookings b LEFT JOIN users u ON u.id = b.customer_id LEFT JOIN categories c ON c.id = b.category_id WHERE b.voice_path IS NOT NULL ORDER BY b.id DESC LIMIT 60")->fetchAll();
$total = (int)q_val('SELECT COUNT(*) FROM bookings WHERE voice_path IS NOT NULL');
admin_header('Voice requests', 'nf-voice');
echo nf_admin_bar('voice');
admin_card_start('Settings');
echo nf_settings_form(['nf_voice_max_sec' => ['Max voice note length (seconds)', 'int', 'Customer can speak for this many seconds']]);
admin_card_end();
admin_card_start('Requests with voice (' . $total . ')');
?>
<p class="mb-3 text-sm text-slate-500">A mic button shows on the request screen. The customer holds or taps it and speaks; the voice note goes to the technician with the request (it plays on the feed and job screen).</p>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Customer</th><th>Service</th><th>Voice note</th><th>Written</th><th>Status</th><th>Time</th></tr>
<?php foreach ($rows as $r): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/booking.php?id=' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td><?= e($r['cust']) ?></td><td><?= e($r['cat']) ?></td><td><audio controls preload="none" src="<?= e(upload_url($r['voice_path'])) ?>" class="h-9 w-56"></audio></td><td class="max-w-xs text-xs text-slate-600"><?= e(mb_substr($r['problem_details'], 0, 120)) ?></td><td><?= status_badge($r['status']) ?></td><td class="text-xs text-slate-500"><?= e(time_ago($r['created_at'])) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td>—</td><td>Ahmed Raza <?= nf_demo_badge(['is_demo' => 1]) ?></td><td>AC Service</td><td><audio controls preload="none" src="<?= e(asset('demo-voice.wav')) ?>" class="h-9 w-56"></audio></td><td class="text-xs text-slate-600">🎤 Problem described in a voice note</td><td><?= status_badge('completed') ?></td><td class="text-xs text-slate-500">sample</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
