<?php
/** Technician home while the 3-step verification is not finished (included by technician/index.php). */
$stage = tv_stage($t);
$rejected = $t['status'] === 'rejected';
$suspended = in_array($t['status'], ['suspended', 'blocked'], true);
$docCount = (int)q_val('SELECT COUNT(*) FROM technician_documents WHERE technician_id = ?', [$me['id']]);
$order = array_keys(TV_STAGES);
$pos = array_search($stage, $order, true);
$office = tv_office_text($t['city_id'] ? (int)$t['city_id'] : null);
app_header('Verification');
?>
<div class="card p-6 text-center">
  <div class="mx-auto grid h-20 w-20 place-items-center rounded-full <?= $rejected || $suspended ? 'bg-rose-100 text-rose-600' : 'bg-amber-100 text-amber-600' ?> text-4xl"><i class="fa-solid <?= $rejected || $suspended ? 'fa-circle-xmark' : ($stage === 'physical' ? 'fa-building' : 'fa-hourglass-half') ?>"></i></div>
  <h2 class="mt-4 text-xl font-extrabold text-ink"><?php
    if ($rejected) {
        echo 'Application not accepted';
    } elseif ($suspended) {
        echo 'Account suspended';
    } elseif ($stage === 'review') {
        echo 'Your form is being checked';
    } elseif ($stage === 'physical') {
        echo 'Please visit our office';
    } else {
        echo 'Waiting for final approval';
    }
  ?></h2>
  <p class="mt-2 text-sm text-slate-500"><?php
    if ($rejected || $suspended) {
        echo e($t['admin_note'] ?: 'Upload the documents again or contact support.');
    } elseif ($stage === 'review') {
        echo 'Our team is checking your online form and documents. You will get a notification for the next step.';
    } elseif ($stage === 'physical') {
        echo 'Bring your original CNIC and documents for the physical verification.';
    } else {
        echo 'Your office verification is done. The head office will give the final approval soon, then you can log in and start working.';
    }
  ?></p>
  <?php if ($stage === 'physical' && !$rejected && !$suspended): ?>
    <div class="mt-4 rounded-2xl bg-brand-50 p-4 text-left text-sm font-semibold text-ink ring-1 ring-brand-200"><i class="fa-solid fa-location-dot mr-1"></i> <?= e($office) ?></div>
  <?php endif; ?>
  <a href="<?= e(url('technician/documents.php')) ?>" class="btn <?= $rejected ? 'btn-primary' : 'btn-light' ?> mt-6 w-full"><i class="fa-solid fa-id-card"></i> View / upload documents</a>
</div>
<?php if (feature_on('training') && !$rejected): $tp = training_passed($me['id']); ?>
<a href="<?= e(url('technician/training.php')) ?>" class="card mt-4 flex items-center gap-4 p-5 <?= $tp ? 'ring-2 ring-emerald-300' : 'ring-2 ring-amber-300' ?>">
  <span class="grid h-12 w-12 place-items-center rounded-2xl <?= $tp ? 'bg-emerald-500 text-white' : 'bg-amber-400 text-ink' ?> text-xl"><i class="fa-solid fa-graduation-cap"></i></span>
  <span class="flex-1"><span class="block font-extrabold text-ink"><?= $tp ? 'Training test pass ✅' : 'Training videos + test (required)' ?></span><span class="block text-xs text-slate-500"><?= $tp ? 'Done.' : 'Watch the videos and pass a short test before the final approval.' ?></span></span>
  <i class="fa-solid fa-chevron-right text-slate-300"></i>
</a>
<?php endif; ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Steps</h3>
  <ol class="mt-3 space-y-3 text-sm">
    <li class="flex items-start gap-3"><i class="fa-solid fa-circle-check mt-0.5 text-emerald-500"></i><span><span>Account created</span> · <?= $docCount ?> <span>documents</span></span></li>
    <?php $n = 0; foreach (TV_STAGES as $k => [$label]): $n++; $i = array_search($k, $order, true); $done = !$rejected && $i < $pos; $cur = $i === $pos; ?>
      <li class="flex items-start gap-3">
        <i class="fa-solid mt-0.5 <?= $done ? 'fa-circle-check text-emerald-500' : ($cur ? ($rejected ? 'fa-circle-xmark text-rose-500' : 'fa-spinner fa-spin text-amber-500') : 'fa-circle text-slate-300') ?>"></i>
        <span><b>Step <?= $n ?>: <?= e($label) ?></b><br><span class="text-xs text-slate-500"><?= e(['review' => 'The city team checks your form and documents', 'physical' => 'Visit the office with your original CNIC', 'final' => 'The head office gives the final approval'][$k]) ?></span></span>
      </li>
    <?php endforeach; ?>
    <li class="flex items-start gap-3"><i class="fa-solid fa-circle mt-0.5 text-slate-300"></i><span>Go online and start working</span></li>
  </ol>
</div>
<?php if ($t['city_id'] && fr_on()): ?><p class="mt-4 text-center text-xs text-slate-400"><i class="fa-solid fa-building-flag"></i> <?= e(fr_city_name((int)$t['city_id'])) ?></p><?php endif; ?>
<?php app_footer('home');
