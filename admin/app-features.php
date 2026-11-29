<?php
/** Admin > App Features: every feature of the app as a colourful card with its on/off switch. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$list = bj_app_features();

if (is_post()) {
    csrf_check();
    $key = input('key');
    if (isset($list[$key])) {
        $on = input('on') === '1';
        app_feature_set($key, $on);
        $f = $list[$key];
        $missing = [];
        foreach ($f['integrations'] as $slug) {
            if (!bj_integration_ready($slug)) {
                $missing[] = bj_integration_groups()[$slug][0] ?? $slug;
            }
        }
        $msg = $f['title'] . ($on ? ' is ON: customers and technicians can use it now.' : ' is OFF.');
        if ($on && $missing && count($missing) === count($f['integrations'])) {
            $msg .= ' Tip: add the API keys (' . implode(', ', $missing) . ') on its page for the full feature.';
        }
        flash('ok', $msg);
    }
    $cat = input('cat');
    redirect('admin/app-features.php' . ($cat !== '' ? '?cat=' . rawurlencode($cat) : ''));
}

$cats = [];
foreach ($list as $f) {
    $cats[$f['cat']] = ($cats[$f['cat']] ?? 0) + 1;
}
$catPos = static function (string $c): int {
    $i = array_search($c, BJ_FEATURE_CATS, true);
    return $i === false ? 99 : (int)$i;
};
uksort($cats, static fn($a, $b) => $catPos($a) <=> $catPos($b));
$cat = input('cat');
if ($cat !== '' && !isset($cats[$cat])) {
    $cat = '';
}
$onCount = count(array_filter(array_keys($list), 'app_feature_on'));
$badges = nf_badges();
admin_header('App Features', 'app-features');
?>
<nav class="mb-2 flex items-center gap-2 text-sm font-semibold text-slate-500"><a class="hover:text-ink" href="<?= e(url('admin/index.php')) ?>">Dashboard</a><i class="fa-solid fa-chevron-right text-[10px] text-slate-300"></i><span class="text-slate-400">App Features</span></nav>
<div class="mb-6 flex flex-wrap items-end gap-4">
  <div class="min-w-0 flex-1">
    <h2 class="text-2xl font-extrabold text-ink sm:text-3xl">App Features</h2>
    <p class="mt-1 text-slate-500">Every feature of BulaoJi in one place. Turn a feature on or off, or open it for its settings and API keys. Changes go live in the apps right away.</p>
  </div>
  <div class="flex gap-2">
    <div class="rounded-2xl bg-white px-4 py-2 text-center shadow-sm"><p class="text-2xl font-extrabold text-emerald-600"><?= $onCount ?></p><p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">On</p></div>
    <div class="rounded-2xl bg-white px-4 py-2 text-center shadow-sm"><p class="text-2xl font-extrabold text-slate-500"><?= count($list) - $onCount ?></p><p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Off</p></div>
  </div>
</div>

<div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-center">
  <div class="bjf-tabs flex-1">
    <a class="bjf-tab <?= $cat === '' ? 'is-active' : '' ?>" href="<?= e(url('admin/app-features.php')) ?>">All · <?= count($list) ?></a>
    <?php foreach ($cats as $c => $n): ?><a class="bjf-tab <?= $cat === $c ? 'is-active' : '' ?>" href="<?= e(url('admin/app-features.php?cat=' . rawurlencode($c))) ?>"><?= e($c) ?> · <?= $n ?></a><?php endforeach; ?>
  </div>
  <input class="field !py-2.5 lg:!w-72" type="search" placeholder="Search features…" oninput="bjfFilter(this.value)" aria-label="Search features">
</div>

<div class="bjf-grid" id="bjfGrid">
<?php foreach ($list as $k => $f): if ($cat !== '' && $f['cat'] !== $cat) { continue; } $isOn = app_feature_on($k); ?>
  <div class="bjf-card bjf-<?= e($f['color']) ?> <?= $isOn ? '' : 'is-off' ?>" data-q="<?= e(mb_strtolower($f['title'] . ' ' . $f['desc'] . ' ' . $f['cat'] . ' ' . $f['who'])) ?>">
    <a href="<?= e(url($f['page'])) ?>" class="bjf-card-top">
      <div class="flex items-start justify-between gap-2">
        <span class="bjf-icon"><i class="fa-<?= $f['brand'] ? 'brands' : 'solid' ?> <?= e($f['icon']) ?>"></i></span>
        <span class="flex flex-wrap justify-end gap-1">
          <?php if (!empty($badges[$k])): ?><span class="bjf-chip" style="background:#e11d48"><?= (int)$badges[$k] ?> new</span><?php endif; ?>
          <span class="bjf-chip <?= $isOn ? 'is-on' : '' ?>"><?= $isOn ? '● ON' : 'OFF' ?></span>
        </span>
      </div>
      <p class="bjf-title"><?= e($f['title']) ?></p>
      <p class="bjf-desc"><?= e($f['desc']) ?></p>
      <div class="mt-3 flex flex-wrap gap-1">
        <span class="bjf-chip"><i class="fa-solid fa-user-group"></i><?= e($f['who']) ?></span>
        <?php if ($f['integrations']): $ready = count(array_filter($f['integrations'], 'bj_integration_ready')); ?><span class="bjf-chip"><i class="fa-solid fa-plug"></i>API <?= $ready ?>/<?= count($f['integrations']) ?></span><?php endif; ?>
      </div>
    </a>
    <div class="bjf-foot">
      <a href="<?= e(url($f['page'])) ?>">Open settings <i class="fa-solid fa-chevron-right text-sm"></i></a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $isOn ? '0' : '1' ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>">
        <button class="bjf-switch <?= $isOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $isOn ? 'true' : 'false' ?>" aria-label="<?= e(($isOn ? 'Turn off ' : 'Turn on ') . $f['title']) ?>"></button>
      </form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<p id="bjfEmpty" class="hidden py-16 text-center font-semibold text-slate-400">No feature matches your search.</p>
<script>
function bjfFilter(v) {
  v = (v || '').toLowerCase().trim();
  var shown = 0;
  document.querySelectorAll('#bjfGrid .bjf-card').forEach(function (c) { var ok = !v || c.dataset.q.indexOf(v) !== -1; c.style.display = ok ? '' : 'none'; if (ok) shown++; });
  document.getElementById('bjfEmpty').classList.toggle('hidden', shown > 0);
}
</script>
<?php admin_footer(); ?>
