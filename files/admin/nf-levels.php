<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'refresh') {
        foreach (q("SELECT id FROM technicians WHERE status = 'approved'")->fetchAll(PDO::FETCH_COLUMN) as $tid) {
            tech_refresh_level((int)$tid);
        }
        flash('ok', 'Levels of all technicians recalculated.');
    } else {
        nf_save_settings(['level_silver_jobs' => 'int', 'level_silver_rating' => 'float', 'level_gold_jobs' => 'int', 'level_gold_rating' => 'float', 'level_delay_silver' => 'int', 'level_delay_bronze' => 'int']);
    }
    redirect('admin/nf-levels.php');
}
$counts = ['gold' => 0, 'silver' => 0, 'bronze' => 0];
foreach (q("SELECT level, COUNT(*) n FROM technicians WHERE status = 'approved' GROUP BY level")->fetchAll() as $r) {
    $counts[$r['level'] ?: 'bronze'] = (int)$r['n'];
}
$top = q("SELECT t.id, t.name, t.level, t.rating, t.rating_count, t.jobs_done, c.name cat FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.status = 'approved' ORDER BY FIELD(t.level, 'gold', 'silver', 'bronze'), t.rating DESC, t.jobs_done DESC LIMIT 50")->fetchAll();
admin_header('Levels and badges', 'nf-levels');
echo nf_admin_bar('levels');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-3">
<?php foreach (BJ_LEVELS as $k => [$label, $emoji, $cls]): ?>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500"><?= $emoji ?> <?= e($label) ?></p><p class="mt-1 text-3xl font-extrabold text-ink"><?= $counts[$k] ?></p><p class="text-xs text-slate-500"><?= $k === 'gold' ? 'Requests instantly' : ($k === 'silver' ? setting('level_delay_silver', 15) . ' sec later' : setting('level_delay_bronze', 30) . ' sec later') ?></p></div>
<?php endforeach; ?>
</div>
<?php admin_card_start('Level requirements', '<form method="post">' . csrf_field() . '<button name="action" value="refresh" class="btn btn-light !py-2 text-sm">Recalculate everyone’s levels</button></form>');
echo nf_settings_form([
    'level_silver_jobs' => ['Silver: minimum jobs', 'int', ''], 'level_silver_rating' => ['Silver: minimum rating', 'float', ''], 'level_delay_silver' => ['Silver sees request after how many sec', 'int', ''],
    'level_gold_jobs' => ['Gold: minimum jobs', 'int', ''], 'level_gold_rating' => ['Gold: minimum rating', 'float', ''], 'level_delay_bronze' => ['Bronze sees request after how many sec', 'int', ''],
]);
admin_card_end(); admin_card_start('Technicians'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Technician</th><th>Service</th><th>Level</th><th>Rating</th><th>Jobs</th></tr>
<?php foreach ($top as $t): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/technician.php?id=' . $t['id'])) ?>"><?= e($t['name']) ?></a></td><td><?= e($t['cat']) ?></td><td><?= level_badge($t['level']) ?: e($t['level']) ?></td><td><?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . ' (' . (int)$t['rating_count'] . ')' : 'New' ?></td><td><?= (int)$t['jobs_done'] ?></td></tr><?php endforeach; ?>
<?php if (!$top): ?><tr><td colspan="5" class="text-slate-400">No approved technicians yet</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_footer();
