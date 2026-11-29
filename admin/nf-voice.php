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
echo nf_settings_form(['nf_voice_max_sec' => ['Voice note ki max lambai (second)', 'int', 'Customer itne second tak bol sakta hai']]);
admin_card_end();
admin_card_start('Voice wali requests (' . $total . ')');
?>
<p class="mb-3 text-sm text-slate-500">Request screen par mic ka button aata hai. Customer dabaye rakh kar ya tap kar ke bolta hai, voice note request ke saath technician ko jata hai (feed aur job screen par play hota hai).</p>
<div class="overflow-x-auto"><table class="tbl"><tr><th>#</th><th>Customer</th><th>Service</th><th>Voice note</th><th>Likha hua</th><th>Status</th><th>Waqt</th></tr>
<?php foreach ($rows as $r): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/booking.php?id=' . $r['id'])) ?>">#<?= (int)$r['id'] ?></a></td><td><?= e($r['cust']) ?></td><td><?= e($r['cat']) ?></td><td><audio controls preload="none" src="<?= e(upload_url($r['voice_path'])) ?>" class="h-9 w-56"></audio></td><td class="max-w-xs text-xs text-slate-600"><?= e(mb_substr($r['problem_details'], 0, 120)) ?></td><td><?= status_badge($r['status']) ?></td><td class="text-xs text-slate-500"><?= e(time_ago($r['created_at'])) ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td>—</td><td>Ahmed Raza <?= nf_demo_badge(['is_demo' => 1]) ?></td><td>AC Service</td><td><audio controls preload="none" src="<?= e(asset('demo-voice.wav')) ?>" class="h-9 w-56"></audio></td><td class="text-xs text-slate-600">🎤 Voice note mein masla bataya hai</td><td><?= status_badge('completed') ?></td><td class="text-xs text-slate-500">namoona</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
