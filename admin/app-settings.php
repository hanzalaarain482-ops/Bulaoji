<?php
/** Admin > App Settings: one button for every group of settings. Tap a button to open it. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$tiles = bj_app_settings_tiles();
$q = mb_strtolower(trim(input('q')));
admin_header('App Settings', 'app-settings');
?>
<div class="mb-2 flex flex-col gap-2 sm:flex-row sm:items-center">
  <p class="flex-1 text-sm text-slate-500">Tap a setting to open it. Changes go live in the apps right away. Features are turned on or off in <a class="font-bold text-ink underline" href="<?= e(url('admin/app-features.php')) ?>">App Features</a>.</p>
  <input class="field !py-2 !text-sm sm:!w-64" name="q" value="<?= e(input('q')) ?>" placeholder="Search settings…" oninput="bjFilterTiles(this.value)" aria-label="Search settings">
</div>
<?php $ci = 0; foreach ($tiles as $cat => $list): $color = BJ_FEATURE_COLORS[($ci++ * 3) % count(BJ_FEATURE_COLORS)]; ?>
  <section class="bj-tile-cat">
    <h2 class="bjc-cat"><?= e($cat) ?></h2>
    <div class="bjc-grid">
      <?php foreach ($list as [$title, $icon, $href, $desc, $status, $brand]): ?>
        <a href="<?= e(url($href)) ?>" class="bj-tile bjc bjf-<?= e($color) ?>" data-q="<?= e(mb_strtolower($title . ' ' . $desc . ' ' . $cat)) ?>" title="<?= e($desc) ?>">
          <span class="bjc-ico"><i class="<?= $brand ? 'fa-brands' : 'fa-solid' ?> <?= e($icon) ?>"></i></span>
          <span class="min-w-0 flex-1"><span class="bjc-title"><?= e($title) ?></span><span class="bjc-sub"><?= e($desc) ?></span></span>
          <?php if ($status === true): ?><span class="bjc-pill on">ON</span><?php elseif ($status === false): ?><span class="bjc-pill off">OFF</span><?php endif; ?>
          <i class="fa-solid fa-chevron-right text-xs text-slate-300"></i>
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
