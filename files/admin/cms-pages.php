<?php
/** CMS pages: About, Privacy, Terms and any custom page (shown at page.php?slug=...). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$quill = '<link href="' . e(asset('vendor/quill/quill.snow.css')) . '" rel="stylesheet"><script src="' . e(asset('vendor/quill/quill.js')) . '"></script>';
if (is_post()) {
    csrf_check();
    $id = input_int('id');
    if (input('action') === 'delete') {
        q("DELETE FROM cms_pages WHERE id = ? AND slug NOT IN ('about','privacy','terms')", [$id]);
        flash('ok', 'Page delete ho gaya.');
        redirect('admin/cms-pages.php');
    }
    $title = mb_substr(input('title'), 0, 190);
    $slug = slugify(input('slug') ?: $title);
    if ($title === '') {
        flash('error', 'Title likhein.');
        redirect('admin/cms-pages.php?edit=' . ($id ?: 'new'));
    }
    if (q_val('SELECT id FROM cms_pages WHERE slug = ? AND id <> ?', [$slug, $id])) {
        $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }
    $data = [$slug, $title, clean_html((string)($_POST['content'] ?? '')), mb_substr(input('meta_description'), 0, 300), input('status') === 'draft' ? 'draft' : 'published', input('show_in_menu') === '1' ? 1 : 0];
    if ($id) {
        $old = q_one('SELECT slug FROM cms_pages WHERE id = ?', [$id]);
        if ($old && in_array($old['slug'], ['about', 'privacy', 'terms'], true)) {
            $data[0] = $old['slug']; // keep system slugs
        }
        q('UPDATE cms_pages SET slug = ?, title = ?, content = ?, meta_description = ?, status = ?, show_in_menu = ? WHERE id = ?', array_merge($data, [$id]));
    } else {
        q('INSERT INTO cms_pages (slug, title, content, meta_description, status, show_in_menu) VALUES (?, ?, ?, ?, ?, ?)', $data);
        $id = (int)db()->lastInsertId();
    }
    flash('ok', 'Page save ho gaya.');
    redirect('admin/cms-pages.php?edit=' . $id);
}
$edit = input('edit');
admin_header('Pages', 'cms-pages', ['head' => $edit !== '' ? $quill : '']);
if ($edit !== '') {
    $p = $edit === 'new' ? ['id' => 0, 'slug' => '', 'title' => '', 'content' => '', 'meta_description' => '', 'status' => 'published', 'show_in_menu' => 0] : q_one('SELECT * FROM cms_pages WHERE id = ?', [(int)$edit]);
    if (!$p) { echo 'Not found'; admin_footer(); exit; }
    $viewUrl = $p['slug'] === 'about' ? url('about.php') : url('page.php?slug=' . urlencode($p['slug']));
    admin_card_start($p['id'] ? 'Edit: ' . $p['title'] : 'Naya page', $p['id'] ? '<a class="btn btn-light !py-2 text-sm" target="_blank" href="' . e($viewUrl) . '"><i class="fa-solid fa-eye"></i> Preview</a>' : '');
    ?>
    <form method="post" id="pgForm" class="space-y-4">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <div class="grid gap-4 md:grid-cols-2"><div><label class="label">Title</label><input class="field" name="title" value="<?= e($p['title']) ?>" required></div><div><label class="label">URL slug</label><input class="field" name="slug" value="<?= e($p['slug']) ?>" <?= in_array($p['slug'], ['about', 'privacy', 'terms'], true) ? 'readonly' : '' ?> placeholder="khud ban jayega"></div></div>
      <div><label class="label">Short description (SEO + page ke upar)</label><input class="field" name="meta_description" value="<?= e($p['meta_description']) ?>"></div>
      <div><label class="label">Content</label><div id="editor" class="min-h-[360px] bg-white text-base"><?= clean_html($p['content']) ?></div><textarea name="content" id="content" class="hidden"></textarea></div>
      <div class="flex flex-wrap items-center gap-6"><label class="flex items-center gap-2 font-semibold"><select class="field !w-40 !py-2" name="status"><option value="published" <?= $p['status'] === 'published' ? 'selected' : '' ?>>Published</option><option value="draft" <?= $p['status'] === 'draft' ? 'selected' : '' ?>>Draft</option></select></label><label class="flex items-center gap-2 font-semibold"><input type="checkbox" name="show_in_menu" value="1" <?= $p['show_in_menu'] ? 'checked' : '' ?>> Top menu mein dikhayein</label></div>
      <div class="flex gap-2"><button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button><a class="btn btn-light" href="<?= e(url('admin/cms-pages.php')) ?>">Wapas</a></div>
    </form>
    <script>var q = new Quill('#editor', { theme: 'snow', modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline', 'link'], [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'image'], ['clean']] } }); document.getElementById('pgForm').addEventListener('submit', function () { document.getElementById('content').value = q.root.innerHTML; });</script>
    <?php
    admin_card_end();
    admin_footer();
    exit;
}
$pages = q('SELECT * FROM cms_pages ORDER BY title')->fetchAll();
admin_card_start('Pages', '<a class="btn btn-primary !py-2" href="?edit=new"><i class="fa-solid fa-plus"></i> Naya page</a>');
?>
<table class="tbl"><tr><th>Title</th><th>URL</th><th>Status</th><th>Menu</th><th>Updated</th><th></th></tr>
<?php foreach ($pages as $p): $u = $p['slug'] === 'about' ? 'about.php' : 'page.php?slug=' . $p['slug']; ?><tr><td class="font-bold"><?= e($p['title']) ?></td><td><a class="text-blue-600 underline" target="_blank" href="<?= e(url($u)) ?>">/<?= e($u) ?></a></td><td><?= e($p['status']) ?></td><td><?= $p['show_in_menu'] ? '✓' : '' ?></td><td class="text-slate-500"><?= e($p['updated_at']) ?></td>
<td class="flex gap-2"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a><?php if (!in_array($p['slug'], ['about', 'privacy', 'terms'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="delete" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('Delete?')">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?>
</table>
<p class="mt-3 text-xs text-slate-500">Contact, Complaint aur Donate pages ki maloomat (phone, accounts, text) <a class="underline" href="<?= e(url('admin/settings.php')) ?>">Settings</a> se badlein. Home page <a class="underline" href="<?= e(url('admin/cms-home.php')) ?>">Home page editor</a> se.</p>
<?php admin_card_end(); admin_footer();
