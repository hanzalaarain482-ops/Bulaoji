<?php
/**
 * Admin > App Settings > Languages
 * Turn languages on/off, choose the default, edit any translated text, auto-translate missing texts,
 * download / upload a language file.
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$all = bj_languages();
$catalog = bj_lang_catalog();

// download a language file (shipped texts + admin edits)
if (input('download') !== '' && isset($all[input('download')]) && input('download') !== 'en') {
    $code = input('download');
    $d = bj_lang_dict($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="bulaoji-' . $code . '.json"');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

if (is_post()) {
    csrf_check();
    $action = input('action');
    if ($action === 'save') {
        $on = array_values(array_intersect(array_keys($all), (array)($_POST['on'] ?? [])));
        $def = isset($all[input('default')]) ? input('default') : 'en';
        if (!in_array($def, $on, true)) {
            $on[] = $def;
        }
        set_setting('lang_enabled', implode(',', $on));
        set_setting('lang_default', $def);
        set_setting('urdu_enabled', input('picker') === '1' ? '1' : '0');
        flash('ok', 'Languages saved.');
        redirect('admin/languages.php');
    }
    $code = input('code');
    if (!isset($all[$code]) || $code === 'en') {
        redirect('admin/languages.php');
    }
    if ($action === 'autotranslate') {
        [$n, $err] = bj_lang_autotranslate($code, 600);
        flash($err === '' ? 'ok' : 'error', $err === '' ? ($n ? $n . ' texts translated into ' . $all[$code][0] . '. Check them in “Edit texts”.' : 'Nothing missing: every text is translated.') : ($n ? $n . ' texts translated, then: ' . $err : $err));
        redirect('admin/languages.php');
    }
    if ($action === 'strings') {
        $over = bj_lang_overrides($code);
        $shipped = is_file(bj_lang_file($code)) ? (json_decode((string)file_get_contents(bj_lang_file($code)), true) ?: []) : [];
        $src = $_POST['src'] ?? [];
        $val = $_POST['val'] ?? [];
        foreach ($src as $i => $s) {
            if (!is_string($s) || !in_array($s, $catalog, true)) {
                continue;
            }
            $v = trim((string)($val[$i] ?? ''));
            if ($v === '' || $v === ($shipped[$s] ?? null)) {
                unset($over[$s]);
            } else {
                $over[$s] = mb_substr($v, 0, 2000);
            }
        }
        $ok = bj_lang_save_overrides($code, $over);
        flash($ok ? 'ok' : 'error', $ok ? 'Translations saved.' : 'Could not write storage/lang. Check folder permissions.');
        redirect('admin/languages.php?edit=' . $code . '&q=' . rawurlencode(input('q')) . '&f=' . rawurlencode(input('f')) . '&page=' . input_int('page', 1));
    }
    if ($action === 'upload' && !empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
        $j = json_decode((string)file_get_contents($_FILES['file']['tmp_name']), true);
        if (!is_array($j)) {
            flash('error', 'That is not a valid JSON language file.');
        } else {
            $over = bj_lang_overrides($code);
            $n = 0;
            foreach ($j as $s => $v) {
                if (is_string($s) && is_string($v) && $v !== '' && in_array($s, $catalog, true)) {
                    $over[$s] = mb_substr($v, 0, 2000);
                    $n++;
                }
            }
            bj_lang_save_overrides($code, $over);
            flash('ok', $n . ' texts imported into ' . $all[$code][0] . '.');
        }
        redirect('admin/languages.php');
    }
    if ($action === 'reset') {
        bj_lang_save_overrides($code, []);
        flash('ok', 'Your edits of ' . $all[$code][0] . ' were removed. The shipped translation is used again.');
        redirect('admin/languages.php');
    }
}

$edit = input('edit');
if ($edit !== '' && isset($all[$edit]) && $edit !== 'en') {
    // ---------------------------------------------------------------- edit texts of one language
    $L = bj_lang_info($edit);
    $dict = bj_lang_dict($edit);
    $q = mb_strtolower(input('q'));
    $f = input('f'); // '' all, 'missing', 'done'
    $rows = [];
    foreach ($catalog as $s) {
        $has = isset($dict[$s]) && $dict[$s] !== '';
        if ($f === 'missing' && $has) continue;
        if ($f === 'done' && !$has) continue;
        if ($q !== '' && mb_strpos(mb_strtolower($s), $q) === false && mb_strpos(mb_strtolower((string)($dict[$s] ?? '')), $q) === false) continue;
        $rows[] = $s;
    }
    $p = paginate(count($rows), 40);
    $pageRows = array_slice($rows, $p['offset'], $p['limit']);
    [$done, $total] = bj_lang_coverage($edit);
    admin_header('Languages · ' . $L['name'], 'languages');
    ?>
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm font-bold text-slate-600">
  <a class="inline-flex items-center gap-2 hover:text-ink" href="<?= e(url('admin/app-settings.php')) ?>"><i class="fa-solid fa-arrow-left"></i> App Settings</a><span class="text-slate-300">/</span>
  <a class="hover:text-ink" href="<?= e(url('admin/languages.php')) ?>">Languages</a><span class="text-slate-300">/</span><span class="text-ink"><?= e($L['name']) ?></span>
</div>
<?php admin_card_start('Edit texts · ' . $L['name'] . ' (' . $done . ' / ' . $total . ' translated)'); ?>
<form method="get" class="mb-4 flex flex-wrap gap-2"><input type="hidden" name="edit" value="<?= e($edit) ?>">
  <input class="field !w-72 !py-2" name="q" value="<?= e(input('q')) ?>" placeholder="Search English or translated text">
  <select class="field !w-44 !py-2" name="f"><option value="">All texts</option><option value="missing" <?= $f === 'missing' ? 'selected' : '' ?>>Not translated</option><option value="done" <?= $f === 'done' ? 'selected' : '' ?>>Translated</option></select>
  <button class="btn btn-dark !py-2">Search</button>
</form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="strings"><input type="hidden" name="code" value="<?= e($edit) ?>"><input type="hidden" name="q" value="<?= e(input('q')) ?>"><input type="hidden" name="f" value="<?= e($f) ?>"><input type="hidden" name="page" value="<?= (int)$p['page'] ?>">
<div class="overflow-x-auto"><table class="tbl bj-notr"><tr><th class="w-1/2">English</th><th><?= e($L['name']) ?></th></tr>
<?php foreach ($pageRows as $i => $s): ?>
  <tr><td class="align-top text-sm text-slate-700"><?= e($s) ?><input type="hidden" name="src[<?= $i ?>]" value="<?= e($s) ?>"></td>
  <td><textarea class="field !py-2 text-sm" rows="<?= mb_strlen($s) > 70 ? 3 : 1 ?>" name="val[<?= $i ?>]" dir="<?= e($L['dir']) ?>" lang="<?= e($edit) ?>"><?= e($dict[$s] ?? '') ?></textarea></td></tr>
<?php endforeach; ?>
<?php if (!$pageRows): ?><tr><td colspan="2" class="text-slate-500">Nothing found.</td></tr><?php endif; ?>
</table></div>
<?= pagination_links($p) ?>
<button class="btn btn-primary sticky bottom-4 mt-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save this page</button>
</form>
<?php admin_card_end(); admin_footer();
    exit;
}

// -------------------------------------------------------------------- list of languages
$on = bj_lang_enabled();
$def = bj_lang_default();
$hasKey = ikey('google_translate_key') !== '';
admin_header('Languages', 'languages');
echo nf_admin_bar('urdu');
?>
<div class="mb-4 flex flex-wrap items-center gap-2 text-sm font-bold text-slate-600">
  <a class="inline-flex items-center gap-2 hover:text-ink" href="<?= e(url('admin/app-settings.php')) ?>"><i class="fa-solid fa-arrow-left"></i> App Settings</a><span class="text-slate-300">/</span><span class="text-ink">Languages</span>
</div>
<p class="mb-4 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900"><i class="fa-solid fa-circle-info mr-1"></i> Tick the languages people can choose, pick the default, and save. Customers and technicians change the language from the <b><i class="fa-solid fa-language"></i></b> button in the header or in Profile > Language. A text that is not translated yet shows in English. <?= $hasKey ? '' : 'To fill missing texts automatically, add a key in <a class="font-bold underline" href="' . e(url('admin/integrations.php?group=translation')) . '">App Settings > Translation</a>.' ?></p>
<form method="post">
<?= csrf_field() ?><input type="hidden" name="action" value="save">
<?php admin_card_start('Languages (' . count($on) . ' of ' . count($all) . ' on)', '<label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" class="h-5 w-5" name="picker" value="1" ' . (setting('urdu_enabled', '1') === '1' ? 'checked' : '') . '> Show the language button to users</label>'); ?>
<div class="overflow-x-auto"><table class="tbl bj-notr">
  <tr><th>On</th><th>Default</th><th>Language</th><th>Translated</th><th></th></tr>
  <?php foreach ($all as $code => [$name, $native, $dir]): [$done, $total] = bj_lang_coverage($code); $pct = $total ? (int)round($done / $total * 100) : 0; ?>
    <tr>
      <td><input type="checkbox" class="h-5 w-5" name="on[]" value="<?= e($code) ?>" <?= in_array($code, $on, true) ? 'checked' : '' ?>></td>
      <td><input type="radio" class="h-5 w-5" name="default" value="<?= e($code) ?>" <?= $code === $def ? 'checked' : '' ?>></td>
      <td><span class="font-extrabold text-ink" dir="<?= e($dir) ?>" lang="<?= e($code) ?>"><?= e($native) ?></span> <span class="text-xs text-slate-500"><?= e($name) ?> · <?= e($code) ?></span></td>
      <td class="w-48"><div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-2 rounded-full <?= $pct >= 90 ? 'bg-emerald-500' : ($pct >= 30 ? 'bg-amber-500' : 'bg-rose-400') ?>" style="width: <?= $pct ?>%"></div></div><p class="mt-1 text-xs font-bold text-slate-500"><?= $pct ?>% · <?= $done ?> / <?= $total ?></p></td>
      <td class="whitespace-nowrap text-sm"><?php if ($code !== 'en'): ?>
        <a class="font-bold underline" href="<?= e(url('admin/languages.php?edit=' . $code)) ?>">Edit texts</a>
        · <a class="font-bold underline" href="<?= e(url('admin/languages.php?download=' . $code)) ?>">Download</a>
      <?php else: ?><span class="text-xs text-slate-400">Main language of the app</span><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
</table></div>
<?php admin_card_end(); ?>
<button class="btn btn-primary sticky bottom-4 w-full shadow-xl md:w-auto"><i class="fa-solid fa-floppy-disk"></i> Save languages</button>
</form>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
<?php admin_card_start('Auto-translate missing texts'); ?>
  <p class="mb-3 text-sm text-slate-600">Uses Google Cloud Translation (free for the first 500,000 characters each month, then paid). Up to 600 texts per click; click again to continue. You can correct any text afterwards in “Edit texts”.</p>
  <form method="post" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="autotranslate">
    <select class="field !w-56 !py-2" name="code"><?php foreach ($all as $code => [$name]): if ($code === 'en' || $code === 'roman') continue; ?><option value="<?= e($code) ?>"><?= e($name) ?></option><?php endforeach; ?></select>
    <button class="btn btn-dark !py-2" <?= $hasKey ? '' : 'disabled title="Add the Translation API key first"' ?>><i class="fa-solid fa-wand-magic-sparkles"></i> Translate</button>
  </form>
  <?php if (!$hasKey): ?><p class="mt-2 text-xs font-bold text-amber-700"><i class="fa-solid fa-key"></i> Needs a key: <a class="underline" href="<?= e(url('admin/integrations.php?group=translation')) ?>">App Settings > Translation</a></p><?php endif; ?>
<?php admin_card_end(); ?>
<?php admin_card_start('Upload a language file'); ?>
  <p class="mb-3 text-sm text-slate-600">A JSON file of <code>{"English text": "translation"}</code>, for example one you downloaded and corrected.</p>
  <form method="post" enctype="multipart/form-data" class="flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <select class="field !w-44 !py-2" name="code"><?php foreach ($all as $code => [$name]): if ($code === 'en') continue; ?><option value="<?= e($code) ?>"><?= e($name) ?></option><?php endforeach; ?></select>
    <input class="field !w-60 !py-2" type="file" name="file" accept=".json,application/json" required>
    <button class="btn btn-light !py-2">Upload</button>
  </form>
  <form method="post" class="mt-4 flex flex-wrap gap-2" onsubmit="return confirm('Remove your edits of this language?')"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
    <select class="field !w-44 !py-2" name="code"><?php foreach ($all as $code => [$name]): if ($code === 'en') continue; ?><option value="<?= e($code) ?>"><?= e($name) ?></option><?php endforeach; ?></select>
    <button class="btn btn-light !py-2 text-rose-600">Undo my edits</button>
  </form>
<?php admin_card_end(); ?>
</div>
<?php admin_footer();
