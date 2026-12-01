<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $a = input('action');
    $id = input_int('id');
    if ($a === 'settings') {
        nf_save_settings(['nf_training_pass' => 'int', 'nf_training_questions' => 'int']);
    } elseif ($a === 'video') {
        $u = input('url');
        if (!preg_match('#^https://#', $u) || input('title') === '') {
            flash('error', 'Enter a title and an https:// video link (YouTube).');
        } elseif ($id) {
            q('UPDATE nf_training_videos SET title=?, url=?, minutes=?, sort_order=? WHERE id = ?', [mb_substr(input('title'), 0, 190), mb_substr($u, 0, 300), max(1, input_int('minutes', 5)), input_int('sort_order'), $id]);
        } else {
            q('INSERT INTO nf_training_videos (title, url, minutes, sort_order) VALUES (?, ?, ?, ?)', [mb_substr(input('title'), 0, 190), mb_substr($u, 0, 300), max(1, input_int('minutes', 5)), input_int('sort_order')]);
        }
    } elseif ($a === 'video_toggle') {
        q("UPDATE nf_training_videos SET status = IF(status = 'active', 'hidden', 'active') WHERE id = ?", [$id]);
    } elseif ($a === 'question') {
        $opts = array_values(array_filter(array_map('trim', [input('o1'), input('o2'), input('o3'), input('o4')]), 'strlen'));
        $correct = max(0, min(count($opts) - 1, input_int('correct', 1) - 1));
        if (input('question') === '' || count($opts) < 2) {
            flash('error', 'Enter a question and at least 2 answers.');
        } else {
            q('INSERT INTO nf_training_questions (question, options, correct) VALUES (?, ?, ?)', [mb_substr(input('question'), 0, 400), json_encode($opts, JSON_UNESCAPED_UNICODE), $correct]);
        }
    } elseif ($a === 'q_toggle') {
        q("UPDATE nf_training_questions SET status = IF(status = 'active', 'hidden', 'active') WHERE id = ?", [$id]);
    } elseif ($a === 'reset') {
        q('DELETE FROM nf_training WHERE technician_id = ?', [input_int('tech')]);
        flash('ok', 'Technician test reset.');
    }
    redirect('admin/nf-training.php');
}
$videos = q('SELECT * FROM nf_training_videos ORDER BY sort_order, id')->fetchAll();
$qs = q('SELECT * FROM nf_training_questions ORDER BY id')->fetchAll();
$res = q('SELECT tr.*, t.name, t.status tstatus, t.phone FROM nf_training tr JOIN technicians t ON t.id = tr.technician_id ORDER BY tr.updated_at DESC LIMIT 100')->fetchAll();
$pendingNo = (int)q_val("SELECT COUNT(*) FROM technicians t WHERE t.status = 'pending' AND NOT EXISTS (SELECT 1 FROM nf_training x WHERE x.technician_id = t.id AND x.passed = 1)");
$ev = input_int('edit_video') ? q_one('SELECT * FROM nf_training_videos WHERE id = ?', [input_int('edit_video')]) : null;
admin_header('Training videos + test', 'nf-training');
echo nf_admin_bar('training');
?>
<div class="mb-6 grid gap-4 sm:grid-cols-4">
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Videos</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= count($videos) ?></p></div>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Question</p><p class="mt-1 text-3xl font-extrabold text-ink"><?= count($qs) ?></p></div>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Pass</p><p class="mt-1 text-3xl font-extrabold text-emerald-600"><?= count(array_filter($res, fn($r) => (int)$r['passed'] === 1)) ?></p></div>
  <div class="rounded-2xl bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-500">Pending techs (test due)</p><p class="mt-1 text-3xl font-extrabold text-amber-600"><?= $pendingNo ?></p></div>
</div>
<?php admin_card_start('Settings');
echo nf_settings_form(['nf_training_pass' => ['Pass mark %', 'int', ''], 'nf_training_questions' => ['Number of questions in the test', 'int', 'Random from all active questions']]);
?><p class="mt-3 text-xs text-slate-500">When ON, a new technician watches videos in the app after sign up and takes a test. Admin cannot "Approve" without the test being passed (if needed, tick "without training" on the approve screen).</p>
<?php admin_card_end(); admin_card_start('Results'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Technician</th><th>Account</th><th>Videos watched</th><th>Score</th><th>Attempts</th><th>Natija</th><th></th></tr>
<?php foreach ($res as $r): ?><tr><td><a class="font-bold underline" href="<?= e(url('admin/technician.php?id=' . $r['technician_id'])) ?>"><?= e($r['name']) ?></a><br><span class="text-xs text-slate-500"><?= e($r['phone']) ?></span></td><td><?= e($r['tstatus']) ?></td><td><?= count(json_decode((string)$r['watched'], true) ?: []) ?> / <?= count($videos) ?></td><td><?= (int)$r['score'] ?>%</td><td><?= (int)$r['attempts'] ?></td><td><?= (int)$r['passed'] ? '<span class="font-bold text-emerald-600">Pass ' . e(date('d M', strtotime($r['passed_at']))) . '</span>' : '<span class="font-bold text-amber-600">Not now</span>' ?></td><td><form method="post"><?= csrf_field() ?><input type="hidden" name="tech" value="<?= (int)$r['technician_id'] ?>"><button name="action" value="reset" class="btn btn-light !px-3 !py-1.5 text-xs">Reset</button></form></td></tr><?php endforeach; ?>
<?php if (!$res): ?><tr><td colspan="7" class="text-slate-400">No technician has started training yet</td></tr><?php endif; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Videos'); ?>
<form method="post" class="mb-4 grid gap-3 md:grid-cols-6"><?= csrf_field() ?><input type="hidden" name="action" value="video"><input type="hidden" name="id" value="<?= (int)($ev['id'] ?? 0) ?>">
  <div class="md:col-span-2"><label class="label">Title</label><input class="field" name="title" value="<?= e($ev['title'] ?? '') ?>" required></div>
  <div class="md:col-span-2"><label class="label">YouTube link</label><input class="field" name="url" value="<?= e($ev['url'] ?? '') ?>" placeholder="https://www.youtube.com/watch?v=..." required></div>
  <div><label class="label">Minute</label><input class="field" name="minutes" value="<?= (int)($ev['minutes'] ?? 5) ?>"></div>
  <div class="flex items-end gap-2"><input type="hidden" name="sort_order" value="<?= (int)($ev['sort_order'] ?? count($videos) + 1) ?>"><button class="btn btn-primary"><?= $ev ? 'Update' : 'Add' ?></button></div>
</form>
<table class="tbl"><tr><th>#</th><th>Video</th><th>Minute</th><th>Status</th><th></th></tr>
<?php foreach ($videos as $vd): ?><tr><td><?= (int)$vd['sort_order'] ?></td><td><b><?= e($vd['title']) ?></b><br><a class="text-xs text-sky-700 underline" href="<?= e($vd['url']) ?>" target="_blank" rel="noopener"><?= e($vd['url']) ?></a></td><td><?= (int)$vd['minutes'] ?></td><td><?= $vd['status'] === 'active' ? '<span class="font-bold text-emerald-600">Active</span>' : '<span class="text-slate-400">Hidden</span>' ?></td><td class="whitespace-nowrap"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit_video=<?= (int)$vd['id'] ?>">Edit</a> <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$vd['id'] ?>"><button name="action" value="video_toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $vd['status'] === 'active' ? 'Hide' : 'Show' ?></button></form></td></tr><?php endforeach; ?>
</table>
<p class="mt-2 text-xs text-amber-700">The sample video links are only examples: add links to your own training videos (upload them to YouTube).</p>
<?php admin_card_end(); admin_card_start('Test questions'); ?>
<form method="post" class="mb-4 grid gap-3 md:grid-cols-4"><?= csrf_field() ?><input type="hidden" name="action" value="question">
  <div class="md:col-span-4"><label class="label">Question</label><input class="field" name="question" required></div>
  <?php for ($i = 1; $i <= 4; $i++): ?><div><label class="label">Answer <?= $i ?><?= $i > 2 ? ' (optional)' : '' ?></label><input class="field" name="o<?= $i ?>" <?= $i <= 2 ? 'required' : '' ?>></div><?php endfor; ?>
  <div><label class="label">Correct answer number</label><select class="field" name="correct"><option>1</option><option>2</option><option>3</option><option>4</option></select></div>
  <div class="flex items-end"><button class="btn btn-primary">Add question</button></div>
</form>
<div class="space-y-2">
<?php foreach ($qs as $i => $qq): $o = json_decode($qq['options'], true) ?: []; ?>
  <div class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 text-sm <?= $qq['status'] !== 'active' ? 'opacity-50' : '' ?>"><span class="font-bold text-slate-400"><?= $i + 1 ?>.</span><div class="flex-1"><p class="font-bold"><?= e($qq['question']) ?></p><p class="mt-1 text-xs text-slate-600"><?php foreach ($o as $k => $opt): ?><span class="mr-3 <?= $k === (int)$qq['correct'] ? 'font-extrabold text-emerald-700' : '' ?>"><?= $k === (int)$qq['correct'] ? '✓ ' : '' ?><?= e($opt) ?></span><?php endforeach; ?></p></div><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$qq['id'] ?>"><button name="action" value="q_toggle" class="btn btn-light !px-3 !py-1 text-xs"><?= $qq['status'] === 'active' ? 'Off' : 'On' ?></button></form></div>
<?php endforeach; ?>
</div>
<?php admin_card_end(); admin_footer();
