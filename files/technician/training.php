<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
feature_require('training');
$videos = q("SELECT * FROM nf_training_videos WHERE status = 'active' ORDER BY sort_order, id")->fetchAll();
$tr = training_row($me['id']);
$watched = array_map('intval', json_decode((string)$tr['watched'], true) ?: []);
$pass = max(1, min(100, (int)setting('nf_training_pass', 70)));
$allWatched = !array_diff(array_map(static fn($v) => (int)$v['id'], $videos), $watched);
if (is_post()) {
    csrf_check();
    $a = input('action');
    if ($a === 'watched') {
        $vid = input_int('video');
        if (!in_array($vid, $watched, true)) {
            $watched[] = $vid;
        }
        q('INSERT INTO nf_training (technician_id, watched) VALUES (?, ?) ON DUPLICATE KEY UPDATE watched = VALUES(watched)', [$me['id'], json_encode(array_values($watched))]);
        redirect('technician/training.php');
    }
    if ($a === 'submit' && !empty($_SESSION['nf_test']) && $allWatched) {
        $ids = array_map('intval', (array)$_SESSION['nf_test']);
        unset($_SESSION['nf_test']);
        $qs = q('SELECT id, correct FROM nf_training_questions WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll(PDO::FETCH_KEY_PAIR);
        $ok = 0;
        foreach ($ids as $qid) {
            $ans = $_POST['q' . $qid] ?? null;
            if ($ans !== null && isset($qs[$qid]) && (int)$ans === (int)$qs[$qid]) {
                $ok++;
            }
        }
        $score = (int)round($ok / max(1, count($ids)) * 100);
        $passed = $score >= $pass ? 1 : 0;
        q('INSERT INTO nf_training (technician_id, watched, score, passed, attempts, passed_at) VALUES (?, ?, ?, ?, 1, ?)
           ON DUPLICATE KEY UPDATE score = VALUES(score), passed = GREATEST(passed, VALUES(passed)), attempts = attempts + 1, passed_at = COALESCE(passed_at, VALUES(passed_at))',
            [$me['id'], json_encode(array_values($watched)), $score, $passed, $passed ? date('Y-m-d H:i:s') : null]);
        if ($passed) {
            notify_admins('Training pass: ' . ($me['name'] ?? ''), 'Score ' . $score . '%. Ab verify kar sakte hain.', 'admin/technician.php?id=' . $me['id']);
        }
        flash($passed ? 'ok' : 'error', $passed ? 'Mubarak! Aap ne ' . $ok . '/' . count($ids) . ' (' . $score . '%) se test pass kar liya ✅' : 'Score ' . $score . '% (' . $ok . '/' . count($ids) . '). Pass ke liye ' . $pass . '% chahiye. Videos dobara dekh kar phir koshish karein.');
        redirect('technician/training.php');
    }
    redirect('technician/training.php');
}
$test = null;
if ($allWatched && input('test') === '1' && !(int)$tr['passed']) {
    $n = max(1, (int)setting('nf_training_questions', 8));
    $test = q("SELECT * FROM nf_training_questions WHERE status = 'active' ORDER BY RAND() LIMIT $n")->fetchAll();
    $_SESSION['nf_test'] = array_map(static fn($q) => (int)$q['id'], $test);
}
function nf_youtube_id(string $url): ?string
{
    if (preg_match('#(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
        return $m[1];
    }
    return null;
}
app_header('Training', ['back' => 'technician/index.php']);
?>
<?php if ((int)$tr['passed']): ?>
  <div class="rounded-3xl bg-emerald-600 p-6 text-center text-white shadow-lg"><p class="text-5xl">🎓</p><p class="mt-2 text-xl font-extrabold">Training mukammal!</p><p class="text-sm text-emerald-100">Score <?= (int)$tr['score'] ?>% · <?= e(date('d M Y', strtotime($tr['passed_at']))) ?></p></div>
<?php else: ?>
  <div class="rounded-3xl bg-ink p-5 text-white"><p class="text-xs font-bold uppercase tracking-widest text-brand-300">BulaoJi Partner training</p><p class="mt-1 text-lg font-extrabold">1. Videos dekhein · 2. Test (<?= $pass ?>% pass)</p><div class="mt-3 h-2 overflow-hidden rounded-full bg-white/15"><div class="h-full rounded-full bg-brand-400" style="width: <?= round(count(array_intersect($watched, array_column($videos, 'id'))) / max(1, count($videos)) * 100) ?>%"></div></div><p class="mt-1 text-xs text-slate-300"><?= count(array_intersect($watched, array_map('intval', array_column($videos, 'id')))) ?> / <?= count($videos) ?> videos</p></div>
<?php endif; ?>

<?php if ($test): ?>
<form method="post" class="mt-4 space-y-3"><?= csrf_field() ?><input type="hidden" name="action" value="submit">
  <?php foreach ($test as $i => $qq): $o = json_decode($qq['options'], true) ?: []; ?>
    <div class="card p-4"><p class="font-extrabold text-ink"><?= $i + 1 ?>. <?= e($qq['question']) ?></p>
      <div class="mt-3 space-y-2"><?php foreach ($o as $k => $opt): ?><label class="flex cursor-pointer items-center gap-3 rounded-xl border-[1.5px] border-slate-200 p-3 text-sm font-semibold has-[:checked]:border-ink has-[:checked]:bg-brand-50"><input type="radio" name="q<?= (int)$qq['id'] ?>" value="<?= (int)$k ?>" required class="h-4 w-4 accent-ink"> <?= e($opt) ?></label><?php endforeach; ?></div>
    </div>
  <?php endforeach; ?>
  <button class="btn btn-primary w-full">Test jama karein</button>
</form>
<?php else: ?>
<div class="mt-4 space-y-3">
<?php foreach ($videos as $i => $v): $yt = nf_youtube_id($v['url']); $done = in_array((int)$v['id'], $watched, true); ?>
  <div class="card overflow-hidden <?= $done ? 'ring-2 ring-emerald-300' : '' ?>">
    <?php if ($yt): ?><div class="aspect-video w-full bg-black"><iframe class="h-full w-full" src="https://www.youtube-nocookie.com/embed/<?= e($yt) ?>" title="<?= e($v['title']) ?>" allow="encrypted-media; picture-in-picture" allowfullscreen loading="lazy"></iframe></div><?php endif; ?>
    <div class="flex items-center gap-3 p-4">
      <span class="grid h-10 w-10 place-items-center rounded-full <?= $done ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-ink' ?> font-extrabold"><?= $done ? '✓' : $i + 1 ?></span>
      <div class="flex-1"><p class="font-extrabold text-ink"><?= e($v['title']) ?></p><p class="text-xs text-slate-500"><?= (int)$v['minutes'] ?> minute</p></div>
    </div>
    <div class="grid grid-cols-2 gap-2 px-4 pb-4">
      <a href="<?= e($v['url']) ?>" target="_blank" rel="noopener" class="btn btn-light !py-2 text-sm"><i class="fa-brands fa-youtube text-rose-600"></i> Video kholein</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="watched"><input type="hidden" name="video" value="<?= (int)$v['id'] ?>"><button class="btn <?= $done ? 'btn-green' : 'btn-dark' ?> w-full !py-2 text-sm" <?= $done ? 'disabled' : '' ?>><?= $done ? 'Dekh li ✓' : 'Dekh li' ?></button></form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if (!(int)$tr['passed']): ?>
  <a href="?test=1" class="btn btn-primary mt-5 w-full <?= $allWatched ? '' : 'pointer-events-none opacity-50' ?>"><i class="fa-solid fa-clipboard-question"></i> <?= $allWatched ? 'Test shuru karein' : 'Pehle sab videos dekhein' ?></a>
  <?php if ($tr['attempts']): ?><p class="mt-2 text-center text-xs text-slate-500">Pichla score: <?= (int)$tr['score'] ?>% · <?= (int)$tr['attempts'] ?> koshish</p><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php app_footer('home');
