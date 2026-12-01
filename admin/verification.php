<?php
/** Technician 3-step verification: queue for each step + (super admin) which documents the form asks for. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$super = fr_is_super();
if (is_post()) {
    csrf_check();
    if (input('action') === 'rules' && $super) {
        $rules = [];
        foreach (tv_doc_types() as $k => $d) {
            $r = (string)($_POST['rule'][$k] ?? $d[3]);
            $rules[$k] = in_array($r, ['required', 'optional', 'off'], true) ? $r : $d[3];
        }
        set_setting('tv_doc_rules', json_encode($rules));
        set_setting('tv_min_age', max(16, min(70, input_int('min_age', 18))));
        set_setting('tv_office_default', mb_substr(input('office_default'), 0, 250));
        set_setting('tv_form_note', mb_substr(input('form_note'), 0, 500));
        flash('ok', 'Registration form settings saved.');
    }
    redirect('admin/verification.php' . (input('tab') !== '' ? '?tab=' . urlencode(input('tab')) : ''));
}
$tabs = ['review' => TV_STAGES['review'][0], 'physical' => TV_STAGES['physical'][0], 'final' => TV_STAGES['final'][0], 'approved' => 'Approved', 'rejected' => 'Rejected'];
$tab = array_key_exists(input('tab'), $tabs) ? input('tab') : ($super && fr_on() ? 'final' : 'review');
[$frW, $frP, $frSel] = fr_city_filter('t.city_id');
$counts = [];
foreach (array_keys(TV_STAGES) as $k) {
    $counts[$k] = (int)q_val("SELECT COUNT(*) FROM technicians t WHERE t.status = 'pending' AND COALESCE(t.verify_stage, 'review') = ?$frW", array_merge([$k], $frP));
}
if (isset(TV_STAGES[$tab])) {
    $rows = q("SELECT t.*, c.name cat, (SELECT COUNT(*) FROM technician_documents d WHERE d.technician_id = t.id) docs FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.status = 'pending' AND COALESCE(t.verify_stage, 'review') = ?$frW ORDER BY t.id LIMIT 200", array_merge([$tab], $frP))->fetchAll();
} else {
    $rows = q("SELECT t.*, c.name cat, (SELECT COUNT(*) FROM technician_documents d WHERE d.technician_id = t.id) docs FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.status = ?$frW ORDER BY t.id DESC LIMIT 100", array_merge([$tab], $frP))->fetchAll();
}
admin_header('Technician verification', 'nf-tech_verify');
if ($super) {
    echo nf_admin_bar('tech_verify');
}
?>
<div class="mb-4 grid gap-3 sm:grid-cols-3">
  <?php $n = 0; foreach (TV_STAGES as $k => [$sl, $sd]): $n++; ?>
    <a href="?tab=<?= $k ?>&city=<?= (int)$frSel ?>" class="rounded-2xl border-2 p-4 <?= $tab === $k ? 'border-brand-400 bg-brand-50' : 'border-slate-200 bg-white' ?>">
      <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Step <?= $n ?><?= $k === 'final' ? ' · super admin' : (fr_on() ? ' · city admin' : '') ?></p>
      <p class="mt-1 flex items-center justify-between text-lg font-extrabold text-ink"><span><?= e($sl) ?></span><span class="rounded-full <?= $counts[$k] ? 'bg-rose-500 text-white' : 'bg-slate-100 text-slate-500' ?> px-2.5 text-sm"><?= $counts[$k] ?></span></p>
      <p class="text-xs text-slate-500"><?= e($sd) ?></p>
    </a>
  <?php endforeach; ?>
</div>
<?php admin_card_start($tabs[$tab] . ' (' . count($rows) . ')', '<form class="flex flex-wrap gap-2"><input type="hidden" name="tab" value="' . e($tab) . '">' . fr_city_select($frSel, 'city', false) . '</form>'); ?>
<div class="mb-3 flex flex-wrap gap-2"><?php foreach (['approved', 'rejected'] as $k): ?><a href="?tab=<?= $k ?>&city=<?= (int)$frSel ?>" class="rounded-full px-4 py-1.5 text-sm font-bold <?= $tab === $k ? 'bg-ink text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' ?>"><?= e($tabs[$k]) ?></a><?php endforeach; ?></div>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Name</th><th>Father’s name</th><th>CNIC</th><th>Service</th><?php if (fr_on()): ?><th>City</th><?php endif; ?><th>Docs</th><th>Applied</th><th></th></tr>
<?php foreach ($rows as $t): ?>
<tr><td class="font-bold"><?= e($t['name']) ?><br><span class="text-xs font-normal text-slate-400"><?= e($t['phone']) ?></span></td><td><?= e($t['father_name'] ?: '—') ?></td><td class="font-mono text-xs"><?= e($t['cnic']) ?></td><td><?= e($t['cat']) ?></td><?php if (fr_on()): ?><td class="text-xs"><?= e(fr_city_name($t['city_id'] ? (int)$t['city_id'] : null) ?: ($t['city'] ?: '—')) ?></td><?php endif; ?><td><?= (int)$t['docs'] ?></td><td class="whitespace-nowrap text-slate-500"><?= e(time_ago($t['created_at'])) ?></td>
<td><a class="btn <?= isset(TV_STAGES[$tab]) && tv_can_act($t, $tab) ? 'btn-primary' : 'btn-light' ?> !px-3 !py-1.5 text-xs" href="<?= e(url('admin/technician.php?id=' . $t['id'])) ?>"><?= isset(TV_STAGES[$tab]) && tv_can_act($t, $tab) ? 'Review' : 'Open' ?></a></td></tr>
<?php endforeach; ?>
</table></div>
<?php if (!$rows): ?><p class="py-4 text-sm text-slate-400">Nobody here.</p><?php endif; ?>
<?php admin_card_end(); ?>

<?php if ($super): $rules = tv_doc_rules(); ?>
<?php admin_card_start('Registration form: which documents are required'); ?>
<form method="post" class="space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="rules"><input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="overflow-x-auto"><table class="tbl"><tr><th>Document</th><th>Required</th><th>Optional</th><th>Hidden</th></tr>
  <?php foreach (tv_doc_types() as $k => [$label, $icon, $help]): ?>
    <tr><td><i class="fa-solid <?= $icon ?> w-5 text-slate-400"></i> <b><?= e($label) ?></b><br><span class="text-xs text-slate-500"><?= e($help) ?></span></td>
    <?php foreach (['required', 'optional', 'off'] as $r): ?><td><input type="radio" class="h-5 w-5" name="rule[<?= $k ?>]" value="<?= $r ?>" <?= $rules[$k] === $r ? 'checked' : '' ?> <?= $k === 'cnic_front' && $r === 'off' ? 'disabled' : '' ?> aria-label="<?= e($label . ' ' . $r) ?>"></td><?php endforeach; ?></tr>
  <?php endforeach; ?>
  </table></div>
  <p class="text-xs text-slate-500">Name, father’s name, date of birth and CNIC number are always required. Caste and last name are optional.</p>
  <div class="grid gap-3 md:grid-cols-2">
    <div><label class="label">Minimum age</label><input class="field" type="number" name="min_age" min="16" max="70" value="<?= (int)setting('tv_min_age', 18) ?>"></div>
    <div><label class="label">Office address for the visit (used when the city has no office address)</label><input class="field" name="office_default" value="<?= e(setting('tv_office_default', '')) ?>" placeholder="BulaoJi office, Shahrah-e-Faisal, Karachi · 10am-5pm"></div>
    <div class="md:col-span-2"><label class="label">Note on top of the registration form (optional)</label><textarea class="field" name="form_note" rows="2"><?= e(setting('tv_form_note', '')) ?></textarea></div>
  </div>
  <button class="btn btn-primary">Save</button>
  <?php if (fr_on()): ?><p class="text-xs text-slate-500">Each city’s office address is set in <a class="font-bold underline" href="<?= e(url('admin/franchise.php')) ?>">City franchises</a>.</p><?php endif; ?>
</form>
<?php admin_card_end(); ?>
<?php endif; ?>
<?php admin_footer();
