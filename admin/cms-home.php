<?php
/** Home page editor: add / edit / reorder / hide sections with a live preview. Click a section in the preview to edit it. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$types = home_section_types();
$editId = input_int('edit');

if (is_post()) {
    csrf_check();
    $action = input('action');
    $id = input_int('id');
    try {
        if ($action === 'add' && isset($types[input('type')])) {
            $order = (int)q_val('SELECT COALESCE(MAX(sort_order),0) + 10 FROM home_sections');
            q('INSERT INTO home_sections (type, title, sort_order, items) VALUES (?, ?, ?, ?)', [input('type'), 'New ' . $types[input('type')]['label'], $order, '[]']);
            $editId = (int)db()->lastInsertId();
            flash('ok', 'Section add ho gaya. Ab edit karein.');
        } elseif ($action === 'save' && ($s = q_one('SELECT * FROM home_sections WHERE id = ?', [$id]))) {
            $items = [];
            foreach ((array)($_POST['items'] ?? []) as $row) {
                if (!is_array($row)) continue;
                $row = array_map(static fn($v) => mb_substr(trim((string)$v), 0, 500), $row);
                if (implode('', $row) !== '') $items[] = $row;
            }
            $image = $s['image'];
            if (input('remove_image') === '1') { delete_upload($image); $image = null; }
            if ($new = save_upload('image', 'public/cms', BJ_IMAGE_TYPES, 5)) { delete_upload($image); $image = $new; }
            q('UPDATE home_sections SET title = ?, subtitle = ?, body = ?, image = ?, button_text = ?, button_link = ?, items = ?, is_active = ? WHERE id = ?', [
                mb_substr(input('title'), 0, 190) ?: null, mb_substr(input('subtitle'), 0, 500) ?: null, clean_html((string)($_POST['body'] ?? '')) ?: null, $image,
                mb_substr(input('button_text'), 0, 80) ?: null, mb_substr(input('button_link'), 0, 255) ?: null, json_encode($items, JSON_UNESCAPED_UNICODE), input('is_active') === '1' ? 1 : 0, $id,
            ]);
            $editId = $id;
            flash('ok', 'Section save ho gaya. Preview update ho gaya.');
        } elseif ($action === 'toggle') {
            q('UPDATE home_sections SET is_active = 1 - is_active WHERE id = ?', [$id]);
        } elseif ($action === 'delete') {
            $s = q_one('SELECT image FROM home_sections WHERE id = ?', [$id]);
            if ($s) { delete_upload($s['image']); q('DELETE FROM home_sections WHERE id = ?', [$id]); }
            flash('ok', 'Section delete ho gaya.');
        } elseif (in_array($action, ['up', 'down'], true)) {
            $all = q('SELECT id FROM home_sections ORDER BY sort_order, id')->fetchAll(PDO::FETCH_COLUMN);
            $i = array_search((string)$id, array_map('strval', $all), true);
            $j = $action === 'up' ? $i - 1 : $i + 1;
            if ($i !== false && isset($all[$j])) { [$all[$i], $all[$j]] = [$all[$j], $all[$i]]; }
            foreach ($all as $k => $sid) q('UPDATE home_sections SET sort_order = ? WHERE id = ?', [($k + 1) * 10, $sid]);
        }
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/cms-home.php' . ($editId ? '?edit=' . $editId : ''));
}
$sections = q('SELECT * FROM home_sections ORDER BY sort_order, id')->fetchAll();
$edit = $editId ? q_one('SELECT * FROM home_sections WHERE id = ?', [$editId]) : null;
admin_header('Home page editor', 'cms-home', ['head' => '<link href="' . e(asset('vendor/quill/quill.snow.css')) . '" rel="stylesheet"><script src="' . e(asset('vendor/quill/quill.js')) . '"></script>']);
?>
<div class="grid gap-6 2xl:grid-cols-[minmax(420px,1fr)_1.3fr]">
<div>
  <?php admin_card_start('Sections (upar se neeche)', '<form method="post" class="flex gap-2">' . csrf_field() . '<input type="hidden" name="action" value="add"><select name="type" class="field !w-56 !py-2">' . implode('', array_map(static fn($k, $t) => '<option value="' . e($k) . '">' . e($t['label']) . '</option>', array_keys($types), $types)) . '</select><button class="btn btn-primary !py-2"><i class="fa-solid fa-plus"></i> Add</button></form>'); ?>
    <div class="space-y-2">
    <?php foreach ($sections as $i => $s): ?>
      <div class="flex items-center gap-2 rounded-xl border <?= $edit && (int)$edit['id'] === (int)$s['id'] ? 'border-brand-400 bg-brand-50' : 'border-slate-200' ?> p-2.5 <?= $s['is_active'] ? '' : 'opacity-50' ?>">
        <form method="post" class="flex flex-col"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button name="action" value="up" class="px-1 text-slate-400 hover:text-ink" aria-label="Upar"><i class="fa-solid fa-chevron-up text-xs"></i></button><button name="action" value="down" class="px-1 text-slate-400 hover:text-ink" aria-label="Neeche"><i class="fa-solid fa-chevron-down text-xs"></i></button></form>
        <a href="?edit=<?= (int)$s['id'] ?>" class="min-w-0 flex-1"><span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400"><?= e($types[$s['type']]['label'] ?? $s['type']) ?></span><span class="block truncate font-bold text-ink"><?= e($s['title'] ?: '(no title)') ?></span></a>
        <form method="post" class="flex gap-1"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
          <button name="action" value="toggle" class="btn btn-light !px-2.5 !py-1.5 text-xs" title="Show/hide"><i class="fa-solid <?= $s['is_active'] ? 'fa-eye' : 'fa-eye-slash' ?>"></i></button>
          <a href="?edit=<?= (int)$s['id'] ?>" class="btn btn-light !px-2.5 !py-1.5 text-xs"><i class="fa-solid fa-pen"></i></a>
          <button name="action" value="delete" class="btn btn-danger !px-2.5 !py-1.5 text-xs" onclick="return confirm('Section delete karein?')"><i class="fa-solid fa-trash"></i></button></form>
      </div>
    <?php endforeach; ?>
    </div>
  <?php admin_card_end(); ?>

  <?php if ($edit): $cfg = $types[$edit['type']] ?? $types['html']; $items = home_items($edit); ?>
  <?php admin_card_start('Edit: ' . $cfg['label']); ?>
    <form method="post" enctype="multipart/form-data" class="space-y-4" id="secForm">
      <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
      <?php if (in_array('title', $cfg['fields'], true)): ?><div><label class="label">Heading</label><input class="field" name="title" value="<?= e($edit['title']) ?>"></div><?php endif; ?>
      <?php if (in_array('subtitle', $cfg['fields'], true)): ?><div><label class="label">Sub heading</label><textarea class="field" name="subtitle" rows="2"><?= e($edit['subtitle']) ?></textarea></div><?php endif; ?>
      <?php if (in_array('button', $cfg['fields'], true)): ?><div class="grid grid-cols-2 gap-3"><div><label class="label">Button text</label><input class="field" name="button_text" value="<?= e($edit['button_text']) ?>"></div><div><label class="label">Button link</label><input class="field" name="button_link" value="<?= e($edit['button_link']) ?>" placeholder="customer/request.php ya https://…"></div></div><?php endif; ?>
      <?php if (in_array('image', $cfg['fields'], true)): ?><div><label class="label">Image</label><?php if ($edit['image']): ?><img src="<?= e(upload_url($edit['image'])) ?>" class="mb-2 h-28 rounded-xl object-cover" alt=""><label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_image" value="1"> Image hatayein</label><?php endif; ?><input class="field" type="file" name="image" accept="image/*"></div><?php endif; ?>
      <?php if (in_array('body', $cfg['fields'], true)): ?><div><label class="label">Content</label><div id="editor" class="min-h-[200px] rounded-b-xl bg-white"><?= clean_html($edit['body']) ?></div><textarea name="body" id="body" class="hidden"></textarea></div><?php endif; ?>
      <?php if ($cfg['items']): ?>
        <div><label class="label">Items</label>
          <div id="items" class="space-y-2">
            <?php foreach (array_merge($items, $items ? [] : [[]]) as $n => $it): ?>
              <div class="item grid gap-2 rounded-xl bg-slate-50 p-3" style="grid-template-columns: repeat(<?= count($cfg['items']) ?>, minmax(0,1fr)) auto">
                <?php foreach ($cfg['items'] as $f => $lbl): ?><input class="field !py-2 text-sm" data-f="<?= e($f) ?>" name="items[<?= $n ?>][<?= e($f) ?>]" value="<?= e($it[$f] ?? '') ?>" placeholder="<?= e($lbl) ?>"><?php endforeach; ?>
                <button type="button" class="rm px-2 text-rose-500" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button>
              </div>
            <?php endforeach; ?>
          </div>
          <button type="button" id="addItem" class="btn btn-light mt-2 !py-2 text-sm"><i class="fa-solid fa-plus"></i> Item add karein</button>
          <?php if (isset($cfg['items']['icon'])): ?><p class="mt-1 text-xs text-slate-400">Icons: <a class="underline" href="https://fontawesome.com/search?o=r&m=free" target="_blank">fontawesome.com</a> se naam, masalan <code>fa-solid fa-bolt</code></p><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php if ($edit['type'] === 'services'): ?><p class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800">Services khud ba khud <a class="underline" href="<?= e(url('admin/categories.php')) ?>">Services & fares</a> se aati hain.</p><?php endif; ?>
      <label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="is_active" value="1" <?= $edit['is_active'] ? 'checked' : '' ?>> Home page par dikhayein</label>
      <button class="btn btn-primary w-full"><i class="fa-solid fa-floppy-disk"></i> Save & preview</button>
    </form>
  <?php admin_card_end(); ?>
  <?php else: ?>
    <p class="rounded-2xl bg-white p-6 text-center text-slate-500 ring-1 ring-slate-200"><i class="fa-solid fa-hand-pointer text-2xl"></i><br>Preview mein kisi bhi section par click karein ya list se <b>Edit</b> dabayein.</p>
  <?php endif; ?>
</div>
<div>
  <div class="sticky top-20 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5"><p class="text-sm font-extrabold text-ink"><i class="fa-solid fa-eye mr-1"></i> Live preview</p>
      <div class="flex gap-1"><button type="button" class="btn btn-light !px-3 !py-1.5 text-xs" onclick="pv.style.width='100%'"><i class="fa-solid fa-desktop"></i></button><button type="button" class="btn btn-light !px-3 !py-1.5 text-xs" onclick="pv.style.width='390px'"><i class="fa-solid fa-mobile-screen"></i></button><a class="btn btn-light !px-3 !py-1.5 text-xs" target="_blank" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-up-right-from-square"></i></a></div></div>
    <div class="flex justify-center bg-slate-100"><iframe id="pv" src="<?= e(url('index.php?preview=1')) ?><?= $edit ? '#' : '' ?>" class="h-[78vh] w-full bg-white transition-all" title="Home preview"></iframe></div>
  </div>
</div>
</div>
<?php ob_start(); ?>
<script>
var pv = document.getElementById('pv');
window.addEventListener('message', function (e) { if (e.origin === location.origin && e.data && e.data.bjEditSection) location.href = '?edit=' + encodeURIComponent(e.data.bjEditSection); });
<?php if ($edit): ?>
pv.addEventListener('load', function () { try { var el = pv.contentDocument.querySelector('[data-section="<?= (int)$edit['id'] ?>"]'); if (el) { pv.contentWindow.scrollTo(0, el.getBoundingClientRect().top + pv.contentWindow.scrollY - 70); el.style.outline = '3px solid #facc15'; } } catch (e) {} });
<?php endif; ?>
(function () {
  var box = document.getElementById('items'), add = document.getElementById('addItem');
  if (box && add) {
    var n = box.children.length + 100;
    add.onclick = function () { var row = box.firstElementChild.cloneNode(true); n++; row.querySelectorAll('input').forEach(function (i) { i.value = ''; i.name = 'items[' + n + '][' + i.dataset.f + ']'; }); box.appendChild(row); };
    box.addEventListener('click', function (e) { var b = e.target.closest('.rm'); if (b && box.children.length > 1) b.closest('.item').remove(); else if (b) b.closest('.item').querySelectorAll('input').forEach(function (i) { i.value = ''; }); });
  }
  if (document.getElementById('editor')) {
    var q = new Quill('#editor', { theme: 'snow', modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline', 'link'], [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'image'], ['clean']] } });
    document.getElementById('secForm').addEventListener('submit', function () { document.getElementById('body').value = q.root.innerHTML; });
  }
})();
</script>
<?php admin_footer(['scripts' => ob_get_clean()]);
