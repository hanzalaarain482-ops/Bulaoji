<?php
/**
 * Admin > App Features: every feature in a few simple groups. Each group has one switch and a short list
 * of its features (closed until you open it). Tap a feature name for its settings and API keys.
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$list = bj_app_features();
$groups = bj_feature_groups();

if (is_post()) {
    csrf_check();
    $g = input('g');
    $on = input('on') === '1';
    if (input('action') === 'group' && isset($groups[$g])) {
        // one switch for the whole group
        $changed = [];
        $skipped = [];
        foreach ($groups[$g][4] as $k) {
            if ($on && (in_array($k, BJ_FEATURE_MANUAL_ON, true) || app_feature_missing_keys($k))) {
                if (!app_feature_on($k)) {
                    $skipped[] = $list[$k]['title'];
                }
                continue;
            }
            if (app_feature_on($k) !== $on) {
                app_feature_set($k, $on);
                $changed[] = $list[$k]['title'];
            }
        }
        $msg = $groups[$g][0] . ($on ? ': ' . count($changed) . ' feature(s) turned on.' : ': all features turned off.');
        if ($skipped) {
            $msg .= ' Not turned on (they need API keys or change how sign-up works, turn them on one by one): ' . implode(', ', $skipped) . '.';
        }
        flash('ok', $msg);
    } else {
        $key = input('key');
        if (isset($list[$key])) {
            app_feature_set($key, $on);
            $f = $list[$key];
            $msg = $f['title'] . ($on ? ' is ON.' : ' is OFF.');
            if ($on && app_feature_missing_keys($key)) {
                $msg .= ' It needs API keys to work: open it and add them.';
            }
            flash('ok', $msg);
        }
    }
    redirect('admin/app-features.php' . ($g !== '' ? '?g=' . rawurlencode($g) . '#g-' . rawurlencode($g) : ''));
}

$onCount = count(array_filter(array_keys($list), 'app_feature_on'));
$total = count($list);
$openGroup = input('g');
$badges = nf_badges();
admin_header('App Features', 'app-features');
?>
<div class="bjg-top">
  <div class="min-w-0 flex-1">
    <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Your app</p>
    <p class="mt-0.5 text-2xl font-extrabold text-ink"><?= $onCount ?> <span class="text-base font-bold text-slate-500">of <?= $total ?> features on</span></p>
    <div class="bjg-bar mt-2"><span style="width:<?= $total ? round($onCount / $total * 100) : 0 ?>%"></span></div>
  </div>
  <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
    <div class="bjg-seg" role="group" aria-label="Show">
      <button type="button" class="is-active" data-show="all">All</button><button type="button" data-show="on">On</button><button type="button" data-show="off">Off</button>
    </div>
    <input class="field !py-2 !text-sm sm:!w-60" type="search" placeholder="Search a feature…" oninput="bjgFilter()" id="bjgQ" aria-label="Search features">
  </div>
</div>
<p class="mb-4 mt-3 text-sm text-slate-500">Each group has <b>one switch</b>. Open a group to turn single features on or off. Tap a name for its settings.</p>

<div class="bjg-grid">
<?php foreach ($groups as $g => [$gTitle, $gIcon, $gColor, $gDesc, $keys]):
    $gOn = count(array_filter($keys, 'app_feature_on'));
    $gAll = count($keys);
    ?>
  <section class="bjg bjf-<?= e($gColor) ?> <?= $gOn ? '' : 'is-off' ?>" id="g-<?= e($g) ?>">
    <div class="bjg-head">
      <span class="bjg-ico"><i class="fa-solid <?= e($gIcon) ?>"></i></span>
      <div class="min-w-0 flex-1">
        <h2 class="bjg-title"><?= e($gTitle) ?></h2>
        <p class="bjg-desc"><?= e($gDesc) ?></p>
      </div>
      <form method="post" <?= $gOn ? 'onsubmit="return confirm(' . e(json_encode('Turn off all ' . $gAll . ' features in ' . $gTitle . '?')) . ')"' : '' ?>><?= csrf_field() ?>
        <input type="hidden" name="action" value="group"><input type="hidden" name="g" value="<?= e($g) ?>"><input type="hidden" name="on" value="<?= $gOn ? '0' : '1' ?>">
        <button class="bjf-switch <?= $gOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $gOn ? 'true' : 'false' ?>" aria-label="<?= e(($gOn ? 'Turn off ' : 'Turn on ') . $gTitle) ?>"></button>
      </form>
    </div>
    <div class="bjg-meter"><span class="bjg-count"><b><?= $gOn ?></b> of <?= $gAll ?> on</span><span class="bjg-bar"><span style="width:<?= $gAll ? round($gOn / $gAll * 100) : 0 ?>%"></span></span></div>
    <details class="bjg-list" <?= $openGroup === $g ? 'open' : '' ?>>
      <summary><span>Show <?= $gAll ?> features</span><i class="fa-solid fa-chevron-down"></i></summary>
      <ul>
      <?php foreach ($keys as $k): $f = $list[$k]; $isOn = app_feature_on($k); $needKeys = app_feature_missing_keys($k); ?>
        <li class="bjg-row <?= $isOn ? 'is-on' : '' ?>" data-on="<?= $isOn ? '1' : '0' ?>" data-q="<?= e(mb_strtolower($f['title'] . ' ' . $f['desc'] . ' ' . $gTitle)) ?>">
          <a href="<?= e(url($f['page'])) ?>" class="bjg-link">
            <span class="bjg-dot"><i class="fa-<?= $f['brand'] ? 'brands' : 'solid' ?> <?= e($f['icon']) ?>"></i></span>
            <span class="min-w-0 flex-1">
              <span class="bjg-name"><?= e($f['title']) ?><?php if (!empty($badges[$k])): ?> <span class="bjg-badge"><?= (int)$badges[$k] ?></span><?php endif; ?></span>
              <span class="bjg-sub"><?= e(BJ_FEATURE_SHORT[$k] ?? $f['desc']) ?></span>
              <?php if ($needKeys): ?><span class="bjg-chip"><i class="fa-solid fa-key"></i> Needs API key</span><?php endif; ?>
            </span>
          </a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="key" value="<?= e($k) ?>"><input type="hidden" name="g" value="<?= e($g) ?>"><input type="hidden" name="on" value="<?= $isOn ? '0' : '1' ?>">
            <button class="bjf-switch sm <?= $isOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $isOn ? 'true' : 'false' ?>" aria-label="<?= e(($isOn ? 'Turn off ' : 'Turn on ') . $f['title']) ?>"></button>
          </form>
        </li>
      <?php endforeach; ?>
      </ul>
    </details>
  </section>
<?php endforeach; ?>
</div>
<p id="bjgEmpty" class="hidden py-16 text-center font-semibold text-slate-400">No feature matches your search.</p>
<script>
(function () {
  var show = 'all';
  document.querySelectorAll('.bjg-seg button').forEach(function (b) {
    b.addEventListener('click', function () {
      show = b.dataset.show;
      document.querySelectorAll('.bjg-seg button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
      bjgFilter();
    });
  });
  window.bjgFilter = function () {
    var v = (document.getElementById('bjgQ').value || '').toLowerCase().trim();
    var filtering = v !== '' || show !== 'all';
    var total = 0;
    document.querySelectorAll('.bjg').forEach(function (g) {
      var n = 0;
      g.querySelectorAll('.bjg-row').forEach(function (r) {
        var ok = (!v || r.dataset.q.indexOf(v) !== -1) && (show === 'all' || (show === 'on') === (r.dataset.on === '1'));
        r.style.display = ok ? '' : 'none';
        if (ok) n++;
      });
      g.style.display = n ? '' : 'none';
      if (filtering && n) g.querySelector('details').open = true;
      total += n;
    });
    document.getElementById('bjgEmpty').classList.toggle('hidden', total > 0);
  };
})();
</script>
<?php admin_footer(); ?>
