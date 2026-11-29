<?php
/** Admin > App Features > one feature (?key=...): on/off, its settings and its API integration. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$list = bj_app_features();
$key = input('key');
if (!isset($list[$key])) {
    redirect('admin/app-features.php');
}
$f = $list[$key];
$fields = app_feature_fields($f);
$groupsMeta = bj_integration_groups();
$self = 'admin/app-feature.php?key=' . $key;

if (is_post()) {
    csrf_check();
    $action = input('action');
    if ($action === 'toggle') {
        $on = input('on') === '1';
        app_feature_set($key, $on);
        flash('ok', $f['title'] . ($on ? ' is ON: customers and technicians can use it now.' : ' is OFF.'));
    } elseif ($action === 'save' && $fields) {
        app_feature_save_fields($fields);
        flash('ok', 'Settings saved.');
    } elseif ($action === 'save_tod' && ($f['custom'] ?? '') === 'time_pricing') {
        foreach (BJ_TOD_SLOTS as $k => [$label, $ur, $start, $end]) {
            $in = $_POST['slot'][$k] ?? [];
            set_setting("tod_{$k}_on", !empty($in['on']) ? '1' : '0');
            set_setting("tod_{$k}_label", mb_substr(trim((string)($in['label'] ?? '')) ?: $label, 0, 30));
            set_setting("tod_{$k}_start", tod_clean_time((string)($in['start'] ?? ''), $start));
            set_setting("tod_{$k}_end", tod_clean_time((string)($in['end'] ?? ''), $end));
            $mode = ($in['mode'] ?? '') === 'fixed' ? 'fixed' : 'percent';
            set_setting("tod_{$k}_mode", $mode);
            $v = (float)($in['value'] ?? 0);
            $v = $mode === 'percent' ? max(-90, min(500, $v)) : max(-5000, min(50000, $v));
            set_setting("tod_{$k}_value", (string)round($v, 2));
        }
        flash('ok', 'Time-of-day prices saved.');
    } elseif ($action === 'save_keys') {
        $slug = input('slug');
        if (in_array($slug, $f['integrations'], true)) {
            app_feature_save_integration($slug);
            flash('ok', ($groupsMeta[$slug][0] ?? 'API') . ' keys saved.');
        }
    }
    redirect($self);
}

$isOn = app_feature_on($key);
admin_header($f['title'], 'app-features');
$fieldDefault = static fn(string $k, array $row) => setting($k, $row[2] ?? '');
?>
<div class="bjf-<?= e($f['color']) ?>">
<nav class="mb-3 flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-500">
  <a class="hover:text-ink" href="<?= e(url('admin/index.php')) ?>">Dashboard</a><i class="fa-solid fa-chevron-right text-[10px] text-slate-300"></i>
  <a class="hover:text-ink" href="<?= e(url('admin/app-features.php')) ?>">App Features</a><i class="fa-solid fa-chevron-right text-[10px] text-slate-300"></i>
  <span class="text-slate-400"><?= e($f['title']) ?></span>
</nav>

<section class="bjf-hero mb-6">
  <div class="relative z-10 flex flex-col gap-5 sm:flex-row sm:items-center">
    <span class="bjf-icon flex-none"><i class="fa-<?= $f['brand'] ? 'brands' : 'solid' ?> <?= e($f['icon']) ?>"></i></span>
    <div class="min-w-0 flex-1">
      <p class="text-xs font-bold uppercase tracking-widest text-white/70"><?= e($f['cat']) ?></p>
      <h2 class="text-2xl font-extrabold sm:text-3xl"><?= e($f['title']) ?></h2>
      <p class="mt-1 max-w-3xl text-white/90"><?= e($f['desc']) ?></p>
      <p class="mt-2 flex flex-wrap gap-1"><span class="bjf-chip"><i class="fa-solid fa-user-group"></i><?= e($f['who']) ?></span><span class="bjf-chip <?= $isOn ? 'is-on' : '' ?>"><?= $isOn ? '● ON (live)' : 'OFF' ?></span></p>
    </div>
    <form method="post" class="flex items-center gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="on" value="<?= $isOn ? '0' : '1' ?>">
      <span class="text-sm font-extrabold"><?= $isOn ? 'ON' : 'OFF' ?></span>
      <button class="bjf-switch lg on-dark <?= $isOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $isOn ? 'true' : 'false' ?>" aria-label="<?= e(($isOn ? 'Turn off ' : 'Turn on ') . $f['title']) ?>"></button>
    </form>
  </div>
</section>

<div class="grid gap-6 xl:grid-cols-3">
<div class="min-w-0 xl:col-span-2">

<?php if (($f['custom'] ?? '') === 'time_pricing'): ?>
  <?php
  $slots = tod_slots();
  $nowSlot = null;
  $minute = (int)date('G') * 60 + (int)date('i');
  foreach ($slots as $s) {
      if ($s['on'] && tod_in_slot($s, $minute)) { $nowSlot = $s; break; }
  }
  $colors = ['morning' => '#f59e0b', 'office' => '#3b82f6', 'afternoon' => '#f97316', 'evening' => '#e11d48', 'night' => '#4338ca'];
  [$example] = tod_apply(500.0);
  ?>
  <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <h3 class="bjf-section-title"><i class="fa-solid fa-clock"></i>Right now (<?= date('h:i A') ?>)</h3>
      <?php if (!$isOn): ?><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-extrabold text-slate-500">Feature is OFF: normal prices everywhere</span>
      <?php elseif ($nowSlot && (float)$nowSlot['value'] != 0.0): ?><span class="rounded-full px-3 py-1 text-xs font-extrabold" style="background:var(--soft);color:var(--ink)"><?= e($nowSlot['label']) ?> <?= e(tod_adjust_text($nowSlot)) ?> · a Rs 500 job costs <?= e(money(fare_round($example))) ?></span>
      <?php else: ?><span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-extrabold text-emerald-700">Normal price right now</span><?php endif; ?>
    </div>
    <div class="bjf-timeline" aria-hidden="true">
      <?php foreach ($slots as $k => $s): if (!$s['on']) { continue; }
          $a = tod_minutes($s['start']); $b = tod_minutes($s['end']);
          $parts = $a < $b ? [[$a, $b]] : [[$a, 1440], [0, $b]];
          foreach ($parts as [$x, $y]): if ($y <= $x) { continue; } ?>
        <span style="left:<?= round($x / 14.4, 3) ?>%;width:<?= round(($y - $x) / 14.4, 3) ?>%;background:<?= $colors[$k] ?>" title="<?= e($s['label'] . ' ' . $s['start'] . '-' . $s['end'] . ' ' . tod_adjust_text($s)) ?>"><?= ($y - $x) >= 120 ? e($s['label']) : '' ?></span>
      <?php endforeach; endforeach; ?>
      <i class="bjf-now" style="left:calc(<?= round($minute / 14.4, 3) ?>% - 1px)"></i>
    </div>
    <div class="bjf-hours"><span>12 AM</span><span>6 AM</span><span>12 PM</span><span>6 PM</span><span>12 AM</span></div>
    <p class="mt-3 text-xs text-slate-500">The suggested fare = normal fare (base + per km) changed by the price of the time slot. A customer can still offer their own price. Gaps between slots use the normal price. If slots overlap, the one higher in this list wins. While the <b>Late night</b> slot is on, the night part of Surge pricing is skipped so night is not charged twice (rain surge still applies).</p>
  </section>

  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_tod">
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <h3 class="bjf-section-title mb-4"><i class="fa-solid fa-sliders"></i>Prices by time of day</h3>
      <div class="grid gap-4 lg:grid-cols-2">
      <?php foreach ($slots as $k => $s): $isNow = $nowSlot && $nowSlot['key'] === $k && $isOn; ?>
        <div class="bjf-slot <?= $isNow ? 'is-now' : '' ?> <?= $s['on'] ? '' : 'is-off' ?>">
          <div class="mb-3 flex items-center gap-3">
            <span class="grid h-10 w-10 flex-none place-items-center rounded-xl text-white" style="background:<?= $colors[$k] ?>"><i class="fa-solid <?= e($s['icon']) ?>"></i></span>
            <div class="min-w-0 flex-1"><input class="field !py-2 !text-base !font-extrabold" name="slot[<?= $k ?>][label]" value="<?= e($s['label']) ?>" maxlength="30" aria-label="Name"><p class="mt-0.5 text-xs text-slate-400" dir="rtl"><?= e($s['label_ur']) ?><?= $isNow ? ' · <b class="text-emerald-600">now</b>' : '' ?></p></div>
            <label class="flex cursor-pointer items-center gap-2 text-sm font-bold"><input type="checkbox" class="h-5 w-5" name="slot[<?= $k ?>][on]" value="1" <?= $s['on'] ? 'checked' : '' ?>>On</label>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div><label class="label">From</label><input class="field !py-2" type="time" name="slot[<?= $k ?>][start]" value="<?= e($s['start']) ?>" required></div>
            <div><label class="label">To</label><input class="field !py-2" type="time" name="slot[<?= $k ?>][end]" value="<?= e($s['end']) ?>" required></div>
            <div><label class="label">Change by</label><select class="field !py-2" name="slot[<?= $k ?>][mode]"><option value="percent" <?= $s['mode'] === 'percent' ? 'selected' : '' ?>>Percent (%)</option><option value="fixed" <?= $s['mode'] === 'fixed' ? 'selected' : '' ?>>Fixed amount (Rs)</option></select></div>
            <div><label class="label">Amount (+ / -)</label><input class="field !py-2" type="number" step="0.5" name="slot[<?= $k ?>][value]" value="<?= e(rtrim(rtrim(number_format($s['value'], 2, '.', ''), '0'), '.')) ?>"></div>
          </div>
          <p class="mt-2 text-xs text-slate-500">Example: a Rs 500 job costs <b><?php $v = $s['value']; $p = $s['mode'] === 'fixed' ? 500 + $v : 500 * (1 + $v / 100); echo e(money(fare_round(max(50, $p)))); ?></b>. Use a minus number for a discount.</p>
        </div>
      <?php endforeach; ?>
      </div>
    </section>
    <button class="btn btn-primary sticky bottom-4 z-10 mb-6 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save prices</button>
  </form>

<?php elseif ($fields): ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save">
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <h3 class="bjf-section-title mb-4"><i class="fa-solid fa-sliders"></i>Settings</h3>
      <div class="grid gap-4 md:grid-cols-2">
      <?php foreach ($fields as $k => $row): [$label, $type] = $row; $val = $fieldDefault($k, $row); ?>
        <div class="<?= $type === 'textarea' ? 'md:col-span-2' : '' ?>"><label class="label !text-sm !normal-case !tracking-normal"><?= e($label) ?></label>
        <?php if ($type === 'bool'): ?><label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-4 py-3"><input type="checkbox" class="h-5 w-5" name="<?= e($k) ?>" value="1" <?= $val === '1' ? 'checked' : '' ?>><span class="text-sm font-bold">ON</span></label>
        <?php elseif (is_array($type)): ?><select class="field" name="<?= e($k) ?>"><?php foreach ($type as $v => $l): ?><option value="<?= e($v) ?>" <?= (string)$val === (string)$v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <?php elseif ($type === 'textarea'): ?><textarea class="field" name="<?= e($k) ?>" rows="3"><?= e($val) ?></textarea>
        <?php else: ?><input class="field" name="<?= e($k) ?>" value="<?= e($val) ?>" <?= $type === 'number' ? 'inputmode="decimal"' : '' ?> <?= $type === 'text_rtl' ? 'dir="rtl" lang="ur"' : '' ?>><?php endif; ?></div>
      <?php endforeach; ?>
      </div>
    </section>
    <?php if ($key === 'auto_messages'): ?>
    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
      <h3 class="bjf-section-title mb-2"><i class="fa-solid fa-eye"></i>What the customer sees</h3>
      <p class="mb-4 text-sm text-slate-500">As soon as a technician gets the order (an offer is accepted, or a scheduled order starts), this message appears in the order chat from the technician. Customers using the app in Urdu get the Urdu text, everybody else gets English. It is sent once per order.</p>
      <div class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-2xl bg-slate-100 p-4"><p class="mb-2 text-xs font-bold uppercase tracking-wider text-slate-400">English customer</p><div class="inline-block rounded-2xl rounded-bl-md bg-white px-4 py-2.5 font-semibold text-ink shadow-sm"><?= e(setting('auto_msg_coming_en', BJ_AUTO_MSG_DEFAULTS['en']) ?: BJ_AUTO_MSG_DEFAULTS['en']) ?> <span class="ml-1 text-[10px] text-slate-400"><?= date('h:i A') ?></span></div></div>
        <div class="rounded-2xl bg-slate-100 p-4" dir="rtl"><p class="mb-2 text-xs font-bold text-slate-400">اردو کسٹمر</p><div class="inline-block rounded-2xl rounded-br-md bg-white px-4 py-2.5 font-semibold text-ink shadow-sm" lang="ur"><?= e(setting('auto_msg_coming_ur', BJ_AUTO_MSG_DEFAULTS['ur']) ?: BJ_AUTO_MSG_DEFAULTS['ur']) ?></div></div>
      </div>
    </section>
    <?php endif; ?>
    <button class="btn btn-primary sticky bottom-4 z-10 mb-6 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save settings</button>
  </form>
<?php endif; ?>

<?php if (!empty($f['manage'])): ?>
  <section class="mb-6 flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center">
    <span class="grid h-12 w-12 flex-none place-items-center rounded-xl" style="background:var(--soft);color:var(--ink)"><i class="fa-solid fa-table-list text-lg"></i></span>
    <div class="min-w-0 flex-1"><p class="font-extrabold text-ink"><?= $f['nf'] ? 'Settings, data and reports' : 'Manage' ?></p><p class="text-sm text-slate-500"><?= $f['nf'] ? 'All settings and records of this feature (lists, approvals, reports) are on its own page.' : 'Records and actions for this feature.' ?></p>
      <?php if (!empty($f['needs'])): ?><p class="mt-1 text-xs font-bold text-amber-700"><i class="fa-solid fa-key"></i> <?= e($f['needs']) ?></p><?php endif; ?></div>
    <a class="btn btn-dark !py-2.5" href="<?= e(url($f['manage'])) ?>">Open <i class="fa-solid fa-arrow-right"></i></a>
  </section>
<?php endif; ?>
</div>

<aside class="min-w-0">
  <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <h3 class="bjf-section-title mb-1"><i class="fa-solid fa-plug"></i>API integration</h3>
    <?php if (!$f['integrations']): ?>
      <p class="mt-2 text-sm text-slate-500">This feature works on its own. No API key is needed.</p>
    <?php else: ?>
      <p class="mb-4 text-sm text-slate-500">Services this feature uses. Add the keys here (they are saved in the same place as App Settings &gt; Integrations).</p>
      <div class="space-y-3">
      <?php foreach ($f['integrations'] as $slug): if (!isset($groupsMeta[$slug])) { continue; } [$gName, $gIcon, $gDesc] = $groupsMeta[$slug]; $ready = bj_integration_ready($slug); ?>
        <details class="group rounded-2xl border border-slate-200" <?= $ready ? '' : 'open' ?>>
          <summary class="flex cursor-pointer list-none items-center gap-3 p-3">
            <span class="grid h-10 w-10 flex-none place-items-center rounded-xl <?= $ready ? 'bg-emerald-500 text-white' : 'bg-slate-100 text-slate-500' ?>"><i class="<?= $gIcon === 'fa-whatsapp' ? 'fa-brands' : 'fa-solid' ?> <?= e($gIcon) ?>"></i></span>
            <span class="min-w-0 flex-1"><span class="block truncate font-extrabold text-ink"><?= e($gName) ?></span><span class="block text-xs <?= $ready ? 'font-bold text-emerald-600' : 'text-slate-500' ?>"><?= $ready ? 'Connected' : 'Not set up · ' . e($gDesc) ?></span></span>
            <i class="fa-solid fa-chevron-down text-xs text-slate-400 transition group-open:rotate-180"></i>
          </summary>
          <form method="post" class="space-y-3 border-t border-slate-100 p-3"><?= csrf_field() ?><input type="hidden" name="action" value="save_keys"><input type="hidden" name="slug" value="<?= e($slug) ?>">
            <?php foreach (app_feature_integration_fields($slug) as $ik => [$iLabel, $g, $secret, $help]): $has = ikey($ik) !== ''; ?>
              <div><label class="label !normal-case !tracking-normal !text-xs"><?= e($iLabel) ?></label>
              <?php if ($ik === 'fcm_service_account_json'): ?><textarea class="field !py-2 font-mono !text-xs" name="k[<?= e($ik) ?>]" rows="3" placeholder="<?= $has ? 'Saved. Paste again to replace' : '' ?>"></textarea>
              <?php else: ?><input class="field !py-2" name="k[<?= e($ik) ?>]" <?= $secret ? 'type="password" autocomplete="new-password" placeholder="' . ($has ? 'Saved •••••• (leave empty to keep)' : '') . '"' : 'value="' . e(ikey($ik)) . '"' ?>><?php endif; ?>
              <?php if ($help): ?><p class="mt-1 break-words text-[11px] text-slate-400"><?= e($help) ?></p><?php endif; ?></div>
            <?php endforeach; ?>
            <div class="flex flex-wrap items-center justify-between gap-2"><button class="btn btn-dark !py-2 text-sm"><i class="fa-solid fa-floppy-disk"></i> Save keys</button><a class="text-xs font-bold text-slate-500 underline" href="<?= e(url('admin/integrations.php?group=' . $slug)) ?>">More options &amp; test</a></div>
          </form>
        </details>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <a class="mb-6 inline-flex items-center gap-2 text-sm font-bold text-slate-600 hover:text-ink" href="<?= e(url('admin/app-features.php')) ?>"><i class="fa-solid fa-arrow-left"></i> All features</a>
</aside>
</div>
</div>
<?php admin_footer(); ?>
