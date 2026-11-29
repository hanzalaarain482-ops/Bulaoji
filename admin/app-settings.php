<?php
/** Admin > App Settings: one button for every group of settings. Tap a button to open it. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$tiles = bj_app_settings_tiles();
$q = mb_strtolower(trim(input('q')));
admin_header('App Settings', 'app-settings');
?>
<div class="mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-ink p-5 text-white">
  <div class="flex-1"><p class="text-xs font-bold uppercase tracking-widest text-brand-300">App Settings</p><p class="text-xl font-extrabold">All settings of BulaoJi in one place</p><p class="text-sm text-slate-300">Tap any button to open that setting. Changes go live in the customer and technician apps right away.</p></div>
  <form method="get" class="w-full sm:w-72"><input class="field !py-2 text-ink" name="q" value="<?= e(input('q')) ?>" placeholder="Search settings…" oninput="bjFilterTiles(this.value)"></form>
</div>
<?php foreach ($tiles as $cat => $list): ?>
  <section class="bj-tile-cat mb-8">
    <h2 class="mb-3 text-xs font-extrabold uppercase tracking-widest text-slate-500"><?= e($cat) ?></h2>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
      <?php foreach ($list as [$title, $icon, $href, $desc, $status, $brand]): ?>
        <a href="<?= e(url($href)) ?>" class="bj-tile group flex items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-400 hover:shadow-md" data-q="<?= e(mb_strtolower($title . ' ' . $desc . ' ' . $cat)) ?>">
          <span class="grid h-12 w-12 flex-none place-items-center rounded-xl <?= $status === true ? 'bg-emerald-500 text-white' : ($status === false ? 'bg-slate-100 text-slate-500' : 'bg-brand-400 text-ink') ?>"><i class="<?= $brand ? 'fa-brands' : 'fa-solid' ?> <?= e($icon) ?> text-lg"></i></span>
          <span class="min-w-0 flex-1">
            <span class="flex items-center gap-2"><span class="font-extrabold text-ink"><?= e($title) ?></span>
              <?php if ($status === true): ?><span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700">ON</span><?php elseif ($status === false): ?><span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-extrabold text-slate-500">OFF</span><?php endif; ?>
            </span>
            <span class="mt-0.5 block text-sm text-slate-500"><?= e($desc) ?></span>
          </span>
          <i class="fa-solid fa-chevron-right mt-1 text-slate-300 group-hover:text-ink"></i>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>
<script>
function bjFilterTiles(v) {
  v = (v || '').toLowerCase().trim();
  document.querySelectorAll('.bj-tile').forEach(function (t) { t.style.display = !v || t.dataset.q.indexOf(v) !== -1 ? '' : 'none'; });
  document.querySelectorAll('.bj-tile-cat').forEach(function (c) { c.style.display = [].some.call(c.querySelectorAll('.bj-tile'), function (t) { return t.style.display !== 'none'; }) ? '' : 'none'; });
}
<?php if ($q !== ''): ?>bjFilterTiles(<?= json_encode($q) ?>);<?php endif; ?>
</script>
<?php admin_footer(); ?>
