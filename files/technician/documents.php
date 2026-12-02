<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$t = current_technician();
$types = ['cnic_front' => 'CNIC front', 'cnic_back' => 'CNIC back', 'selfie' => 'Selfie', 'certificate' => 'Certificate / license', 'other' => 'Other document'];
if (tv_on()) {
    $types = [];
    foreach (tv_doc_rules() as $k => $r) {
        if ($r !== 'off') {
            $types[$k] = tv_doc_labels()[$k];
        }
    }
}
$labels = tv_doc_labels();
if (is_post()) {
    csrf_check();
    $type = input('doc_type');
    try {
        if (!isset($types[$type])) {
            throw new RuntimeException('Choose a document type.');
        }
        $path = $type === 'profile_photo' ? save_upload('file', 'public/avatars', BJ_IMAGE_TYPES, 6) : save_upload('file', 'private/docs', BJ_DOC_TYPES, 6);
        if (!$path) {
            throw new RuntimeException('Choose a file.');
        }
        q('INSERT INTO technician_documents (technician_id, doc_type, file_path) VALUES (?, ?, ?)', [$me['id'], $type, $path]);
        if ($type === 'profile_photo') {
            q('UPDATE technicians SET avatar = ? WHERE id = ?', [$path, $me['id']]);
        }
        if ($t['status'] === 'rejected') {
            q("UPDATE technicians SET status = 'pending', verify_stage = 'review' WHERE id = ?", [$me['id']]);
        }
        av_on_account('technician', (int)$me['id'], 'document');
        fr_notify_city_admins($t['city_id'] ? (int)$t['city_id'] : null, 'New document', $t['name'] . ' uploaded ' . $types[$type] . '.', 'admin/technician.php?id=' . $me['id']);
        flash('ok', 'Document uploaded. Admin will check it.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('technician/documents.php');
}
$docs = q('SELECT * FROM technician_documents WHERE technician_id = ? ORDER BY id DESC', [$me['id']])->fetchAll();
app_header('Documents', ['back' => 'technician/index.php']);
?>
<div class="card p-5">
  <p class="label !mb-1">Verification status</p>
  <p class="text-xl font-extrabold <?= $t['status'] === 'approved' ? 'text-emerald-600' : ($t['status'] === 'rejected' ? 'text-rose-600' : 'text-amber-600') ?>"><?= e(['approved' => 'Verified ✓', 'rejected' => 'Rejected', 'pending' => 'Under review', 'suspended' => 'Suspended'][$t['status']] ?? $t['status']) ?></p>
  <?php if ($t['admin_note']): ?><p class="mt-2 rounded-xl bg-slate-50 p-3 text-sm text-slate-600"><b>Admin:</b> <?= e($t['admin_note']) ?></p><?php endif; ?>
</div>
<?php if (av_on()): ?><a href="<?= e(url('my-verification.php')) ?>" class="card mt-4 flex items-center gap-3 p-4"><i class="fa-solid fa-fingerprint text-xl text-ink"></i><span class="flex-1"><span class="block font-bold">My verification</span><span class="block text-xs text-slate-500">What to fix, corrections and appeals</span></span><i class="fa-solid fa-chevron-right text-slate-400"></i></a><?php endif; ?>
<div class="card mt-4 divide-y divide-slate-100">
  <?php foreach ($docs as $d): $c = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800'][$d['status']] ?? 'bg-slate-100'; ?>
    <div class="flex items-center gap-3 p-4"><i class="fa-solid fa-file-shield text-xl text-ink"></i><div class="flex-1"><p class="font-bold"><?= e($labels[$d['doc_type']] ?? $d['doc_type']) ?></p><p class="text-xs text-slate-500"><?= e(date('d M Y', strtotime($d['created_at']))) ?><?= $d['note'] ? ' · ' . e($d['note']) : '' ?></p></div><span class="rounded-full px-2.5 py-1 text-xs font-bold <?= $c ?>"><?= e(ucfirst($d['status'])) ?></span></div>
  <?php endforeach; ?>
  <?php if (!$docs): ?><p class="p-6 text-center text-sm text-slate-400">No documents</p><?php endif; ?>
</div>
<form method="post" enctype="multipart/form-data" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?>
  <h3 class="font-extrabold text-ink">Upload new document</h3>
  <select class="field" name="doc_type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select>
  <input class="field" type="file" name="file" accept="image/*,application/pdf" required>
  <button class="btn btn-primary w-full">Upload</button>
</form>
<?php app_footer('profile'); ?>
