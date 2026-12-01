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
<div class="mb-4 flex flex-wrap items-center gap-3">
  <div class="min-w-0 flex-1">
    <p class="text-sm text-slate-500">Turn a feature on or off. Tap a feature for its settings and API keys.</p>
  </div>
  <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-extrabold text-emerald-700"><?= $onCount ?> on</span>
  <span class="rounded-full bg-slate-200 px-3 py-1 text-xs font-extrabold text-slate-600"><?= count($list) - $onCount ?> off</span>
</div>
<div class="mb-4 flex flex-col gap-2 lg:flex-row lg:items-center">
  <div class="bjf-tabs flex-1">
    <a class="bjf-tab !py-1.5 !text-xs <?= $cat === '' ? 'is-active' : '' ?>" href="<?= e(url('admin/app-features.php')) ?>">All · <?= count($list) ?></a>
    <?php foreach ($cats as $c => $n): ?><a class="bjf-tab !py-1.5 !text-xs <?= $cat === $c ? 'is-active' : '' ?>" href="<?= e(url('admin/app-features.php?cat=' . rawurlencode($c))) ?>"><?= e($c) ?> · <?= $n ?></a><?php endforeach; ?>
  </div>
  <input class="field !py-2 !text-sm lg:!w-64" type="search" placeholder="Search features…" oninput="bjfFilter(this.value)" aria-label="Search features">
</div>

<div class="bjc-grid" id="bjfGrid">
<?php foreach ($list as $k => $f): if ($cat !== '' && $f['cat'] !== $cat) { continue; } $isOn = app_feature_on($k); ?>
  <div class="bjc bjf-<?= e($f['color']) ?> <?= $isOn ? '' : 'is-off' ?>" data-q="<?= e(mb_strtolower($f['title'] . ' ' . $f['desc'] . ' ' . $f['cat'] . ' ' . $f['who'])) ?>" title="<?= e($f['desc']) ?>">
    <a href="<?= e(url($f['page'])) ?>" class="bjc-link">
      <span class="bjc-ico"><i class="fa-<?= $f['brand'] ? 'brands' : 'solid' ?> <?= e($f['icon']) ?>"></i></span>
      <span class="min-w-0 flex-1">
        <span class="bjc-title"><?= e($f['title']) ?><?php if (!empty($badges[$k])): ?> <span class="rounded-full bg-rose-500 px-1.5 text-[10px] text-white"><?= (int)$badges[$k] ?></span><?php endif; ?></span>
        <span class="bjc-sub"><?= e($f['who']) ?><?php if ($f['integrations']): ?> · API <?= count(array_filter($f['integrations'], 'bj_integration_ready')) ?>/<?= count($f['integrations']) ?><?php endif; ?></span>
      </span>
    </a>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="on" value="<?= $isOn ? '0' : '1' ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>">
      <button class="bjf-switch sm <?= $isOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $isOn ? 'true' : 'false' ?>" aria-label="<?= e(($isOn ? 'Turn off ' : 'Turn on ') . $f['title']) ?>"></button>
    </form>
  </div>
<?php endforeach; ?>
</div>
<p id="bjfEmpty" class="hidden py-16 text-center font-semibold text-slate-400">No feature matches your search.</p>
<script>
function bjfFilter(v) {
  v = (v || '').toLowerCase().trim();
  var shown = 0;
  document.querySelectorAll('#bjfGrid .bjc').forEach(function (c) { var ok = !v || c.dataset.q.indexOf(v) !== -1; c.style.display = ok ? '' : 'none'; if (ok) shown++; });
  document.getElementById('bjfEmpty').classList.toggle('hidden', shown > 0);
}
</script>
<?php admin_footer(); ?>
