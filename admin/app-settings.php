<?php
/** Admin > App Settings: one button for every group of settings. Tap a button to open it. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$tiles = bj_app_settings_tiles();
$q = mb_strtolower(trim(input('q')));
admin_header('App Settings', 'app-settings');
?>
<div class="bjg-top">
  <div class="min-w-0 flex-1">
    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">App Settings</p>
    <p class="mt-0.5 text-sm text-slate-600">Prices, money, safety rules and API keys. Changes go live right away. Features are turned on or off in <a class="font-bold text-ink underline" href="<?= e(url('admin/app-features.php')) ?>">App Features</a>.</p>
  </div>
  <input class="field !py-2 !text-sm sm:!w-64" name="q" value="<?= e(input('q')) ?>" placeholder="Search settings…" oninput="bjFilterTiles(this.value)" aria-label="Search settings">
</div>
<div class="bjg-grid mt-4">
<?php $icons = ['Website & language' => 'fa-globe', 'Booking & prices' => 'fa-tags', 'Money' => 'fa-wallet', 'Safety & quality' => 'fa-shield-halved', 'Integrations & API keys' => 'fa-key', 'System' => 'fa-server'];
$colors = ['blue', 'emerald', 'amber', 'rose', 'violet', 'sky'];
$ci = 0; foreach ($tiles as $cat => $list): $color = $colors[$ci++ % count($colors)]; ?>
  <section class="bjg bj-tile-cat bjf-<?= e($color) ?>">
    <div class="bjg-head">
      <span class="bjg-ico"><i class="fa-solid <?= e($icons[$cat] ?? 'fa-sliders') ?>"></i></span>
      <div class="min-w-0 flex-1"><h2 class="bjg-title"><?= e($cat) ?></h2><p class="bjg-desc"><?= count($list) ?> settings</p></div>
    </div>
    <details class="bjg-list" <?= $q !== '' ? 'open' : '' ?>>
      <summary><span>Show settings</span><i class="fa-solid fa-chevron-down"></i></summary>
      <ul>
      <?php foreach ($list as [$title, $icon, $href, $desc, $status, $brand]): ?>
        <li class="bj-tile bjg-row <?= $status === true ? 'is-on' : '' ?>" data-q="<?= e(mb_strtolower($title . ' ' . $desc . ' ' . $cat)) ?>">
          <a href="<?= e(url($href)) ?>" class="bjg-link">
            <span class="bjg-dot"><i class="<?= $brand ? 'fa-brands' : 'fa-solid' ?> <?= e($icon) ?>"></i></span>
            <span class="min-w-0 flex-1"><span class="bjg-name"><?= e($title) ?></span><span class="bjg-sub"><?= e($desc) ?></span></span>
            <?php if ($status === true): ?><span class="bjc-pill on">ON</span><?php elseif ($status === false): ?><span class="bjc-pill off">OFF</span><?php endif; ?>
            <i class="fa-solid fa-chevron-right text-xs text-slate-300"></i>
          </a>
        </li>
      <?php endforeach; ?>
      </ul>
    </details>
  </section>
<?php endforeach; ?>
</div>
<script>
function bjFilterTiles(v) {
  v = (v || '').toLowerCase().trim();
  document.querySelectorAll('.bj-tile').forEach(function (t) { t.style.display = !v || t.dataset.q.indexOf(v) !== -1 ? '' : 'none'; });
  document.querySelectorAll('.bj-tile-cat').forEach(function (c) { var any = [].some.call(c.querySelectorAll('.bj-tile'), function (t) { return t.style.display !== 'none'; }); c.style.display = any ? '' : 'none'; if (v && any) c.querySelector('details').open = true; });
}
<?php if ($q !== ''): ?>bjFilterTiles(<?= json_encode($q) ?>);<?php endif; ?>
</script>
<?php admin_footer(); ?>
