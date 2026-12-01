<?php
/** New Features switchboard: every feature with its on/off switch. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$list = nf_list();
if (is_post()) {
    csrf_check();
    $action = input('action');
    if ($action === 'all_on' || $action === 'all_off') {
        foreach (array_keys($list) as $k) {
            feature_set($k, $action === 'all_on');
        }
        flash('ok', $action === 'all_on' ? 'All features turned ON.' : 'All features turned OFF.');
    } elseif ($action === 'clear_demo') {
        nf_demo_clear();
        flash('ok', 'Demo data removed. Only real data will be shown now.');
    } else {
        $key = input('key');
        if (isset($list[$key])) {
            $on = input('on') === '1';
            feature_set($key, $on);
            flash('ok', $list[$key]['title'] . ($on ? ' turned ON: customers/technicians can see it now.' : ' turned OFF.'));
        }
    }
    $back = input('back');
    redirect($back !== '' && preg_match('#^admin/[a-z0-9\-]+\.php$#', $back) ? $back : 'admin/app-features.php');
}
// the switchboard moved to Admin > App Features (colourful cards); old links still work
redirect('admin/app-features.php');
$on = array_filter(array_keys($list), 'feature_on');
$demo = nf_demo_count();
$badges = nf_badges();
admin_header('New Features', 'features');
?>
<div class="mb-5 flex flex-wrap items-center gap-3 rounded-2xl bg-ink p-5 text-white">
  <div class="flex-1"><p class="text-xs font-bold uppercase tracking-widest text-brand-300">New Features</p><p class="text-2xl font-extrabold"><?= count($on) ?> / <?= count($list) ?> ON</p><p class="text-sm text-slate-300">Any feature you turn ON goes live in the customer and technician app right away (no app update needed).</p></div>
  <form method="post" class="flex gap-2"><?= csrf_field() ?><button name="action" value="all_on" class="btn btn-primary !py-2" onclick="return confirm('Turn all features ON?')">All ON</button><button name="action" value="all_off" class="btn btn-light !py-2" onclick="return confirm('Turn all features OFF?')">All OFF</button></form>
</div>
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
<?php $i = 0; foreach ($list as $k => $f): $i++; $isOn = feature_on($k); ?>
  <div class="flex flex-col rounded-2xl border-2 <?= $isOn ? 'border-emerald-300 bg-white' : 'border-slate-200 bg-white' ?> p-4 shadow-sm">
    <div class="flex items-start gap-3">
      <span class="grid h-11 w-11 flex-none place-items-center rounded-xl <?= $isOn ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-500' ?>"><i class="fa-<?= !empty($f['brand']) ? 'brands' : 'solid' ?> <?= $f['icon'] ?>"></i></span>
      <div class="min-w-0 flex-1">
        <p class="font-extrabold text-ink"><span class="text-slate-400"><?= $i ?>.</span> <?= e($f['title']) ?><?php if (!empty($badges[$k])): ?> <span class="rounded-full bg-rose-500 px-2 text-[11px] font-bold text-white"><?= (int)$badges[$k] ?></span><?php endif; ?></p>
        <p class="mt-0.5 text-sm text-slate-600"><?= e($f['desc']) ?></p>
        <p class="mt-1 text-xs font-bold text-slate-400"><?= e($f['who']) ?></p>
        <?php if (!empty($f['needs'])): ?><p class="mt-1 text-xs font-bold text-amber-700"><i class="fa-solid fa-key"></i> <?= e($f['needs']) ?></p><?php endif; ?>
      </div>
    </div>
    <div class="mt-auto flex items-center justify-between gap-2 pt-4">
      <a href="<?= e(url($f['page'])) ?>" class="text-sm font-bold text-ink underline">Open / settings</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $isOn ? '0' : '1' ?>">
        <button role="switch" aria-checked="<?= $isOn ? 'true' : 'false' ?>" aria-label="<?= e($f['title']) ?>" class="relative h-8 w-16 rounded-full transition <?= $isOn ? 'bg-emerald-500' : 'bg-slate-300' ?>"><span class="absolute top-1 h-6 w-6 rounded-full bg-white shadow transition-all <?= $isOn ? 'left-9' : 'left-1' ?>"></span></button>
      </form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php admin_card_start('Demo data'); ?>
<p class="text-sm text-slate-600">Every feature’s admin page has some <b>demo (sample) data</b> so the pages do not look empty. It is only visible to admin (with the<span class="rounded bg-violet-100 px-1.5 py-0.5 text-[10px] font-extrabold text-violet-700">DEMO</span> mark), never to customers and technicians. There are <b><?= $demo ?></b> demo rows now.</p>
<?php if ($demo): ?><form method="post" class="mt-3"><?= csrf_field() ?><button name="action" value="clear_demo" class="btn btn-danger !py-2" onclick="return confirm('Remove all demo data? Real data will not be touched.')"><i class="fa-solid fa-broom"></i> Remove demo data</button></form><?php endif; ?>
<p class="mt-3 text-xs text-slate-500">Plans, spare parts, training videos/questions, cities and festival codes have been added as samples: edit or delete them as you like.</p>
<?php admin_card_end(); admin_footer();
