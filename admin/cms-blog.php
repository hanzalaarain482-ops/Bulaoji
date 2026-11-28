<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$quill = '<link href="' . e(asset('vendor/quill/quill.snow.css')) . '" rel="stylesheet"><script src="' . e(asset('vendor/quill/quill.js')) . '"></script>';
if (is_post()) {
    csrf_check();
    $id = input_int('id');
    if (input('action') === 'delete') {
        $old = q_one('SELECT cover_image FROM blog_posts WHERE id = ?', [$id]);
        if ($old) { delete_upload($old['cover_image']); q('DELETE FROM blog_posts WHERE id = ?', [$id]); }
        flash('ok', 'Post delete ho gayi.');
        redirect('admin/cms-blog.php');
    }
    $title = mb_substr(input('title'), 0, 190);
    try {
        if ($title === '') throw new RuntimeException('Title likhein.');
        $slug = slugify(input('slug') ?: $title);
        if (q_val('SELECT id FROM blog_posts WHERE slug = ? AND id <> ?', [$slug, $id])) $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        $status = input('status') === 'published' ? 'published' : 'draft';
        $old = $id ? q_one('SELECT * FROM blog_posts WHERE id = ?', [$id]) : null;
        $cover = $old['cover_image'] ?? null;
        if (input('remove_cover') === '1') { delete_upload($cover); $cover = null; }
        if ($new = save_upload('cover', 'public/blog', BJ_IMAGE_TYPES, 5)) { delete_upload($cover); $cover = $new; }
        $published = $status === 'published' ? ($old['published_at'] ?? null ?: date('Y-m-d H:i:s')) : ($old['published_at'] ?? null);
        $data = [$slug, $title, mb_substr(input('excerpt'), 0, 400), clean_html((string)($_POST['content'] ?? '')), $cover, $status, $published];
        if ($old) {
            q('UPDATE blog_posts SET slug = ?, title = ?, excerpt = ?, content = ?, cover_image = ?, status = ?, published_at = ? WHERE id = ?', array_merge($data, [$id]));
        } else {
            q('INSERT INTO blog_posts (slug, title, excerpt, content, cover_image, status, published_at) VALUES (?, ?, ?, ?, ?, ?, ?)', $data);
            $id = (int)db()->lastInsertId();
        }
        flash('ok', 'Post save ho gayi.');
    } catch (RuntimeException $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/cms-blog.php?edit=' . ($id ?: 'new'));
}
$edit = input('edit');
admin_header('Blog', 'cms-blog', ['head' => $edit !== '' ? $quill : '']);
if ($edit !== '') {
    $p = $edit === 'new' ? ['id' => 0, 'slug' => '', 'title' => '', 'excerpt' => '', 'content' => '', 'cover_image' => null, 'status' => 'draft'] : q_one('SELECT * FROM blog_posts WHERE id = ?', [(int)$edit]);
    if (!$p) { echo 'Not found'; admin_footer(); exit; }
    admin_card_start($p['id'] ? 'Edit post' : 'Nayi post', $p['id'] ? '<a class="btn btn-light !py-2 text-sm" target="_blank" href="' . e(url('post.php?slug=' . urlencode($p['slug']))) . '"><i class="fa-solid fa-eye"></i> Preview</a>' : '');
    ?>
    <form method="post" enctype="multipart/form-data" id="pForm" class="space-y-4">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <div class="grid gap-4 md:grid-cols-2"><div><label class="label">Title</label><input class="field" name="title" value="<?= e($p['title']) ?>" required></div><div><label class="label">URL slug</label><input class="field" name="slug" value="<?= e($p['slug']) ?>" placeholder="khud ban jayega"></div></div>
      <div><label class="label">Excerpt (chhota khulasa)</label><textarea class="field" name="excerpt" rows="2"><?= e($p['excerpt']) ?></textarea></div>
      <div><label class="label">Cover image</label><?php if ($p['cover_image']): ?><img src="<?= e(upload_url($p['cover_image'])) ?>" class="mb-2 h-32 rounded-xl" alt=""><label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove_cover" value="1"> Hatayein</label><?php endif; ?><input class="field" type="file" name="cover" accept="image/*"></div>
      <div><label class="label">Content</label><div id="editor" class="min-h-[380px] bg-white text-base"><?= clean_html($p['content']) ?></div><textarea name="content" id="content" class="hidden"></textarea></div>
      <div class="flex items-center gap-3"><select class="field !w-44 !py-2" name="status"><option value="draft" <?= $p['status'] === 'draft' ? 'selected' : '' ?>>Draft</option><option value="published" <?= $p['status'] === 'published' ? 'selected' : '' ?>>Published</option></select><button class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button><a class="btn btn-light" href="<?= e(url('admin/cms-blog.php')) ?>">Wapas</a></div>
    </form>
    <script>var q = new Quill('#editor', { theme: 'snow', modules: { toolbar: [[{ header: [2, 3, false] }], ['bold', 'italic', 'underline', 'link'], [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'image'], ['clean']] } }); document.getElementById('pForm').addEventListener('submit', function () { document.getElementById('content').value = q.root.innerHTML; });</script>
    <?php
    admin_card_end();
    admin_footer();
    exit;
}
$posts = q('SELECT * FROM blog_posts ORDER BY id DESC')->fetchAll();
admin_card_start('Blog posts', '<a class="btn btn-primary !py-2" href="?edit=new"><i class="fa-solid fa-plus"></i> Nayi post</a>');
?>
<table class="tbl"><tr><th>Title</th><th>Status</th><th>Published</th><th></th></tr>
<?php foreach ($posts as $p): ?><tr><td class="font-bold"><?= e($p['title']) ?></td><td><?= e($p['status']) ?></td><td class="text-slate-500"><?= e($p['published_at']) ?></td><td class="flex gap-2"><a class="btn btn-light !px-3 !py-1.5 text-xs" href="?edit=<?= (int)$p['id'] ?>">Edit</a><a class="btn btn-light !px-3 !py-1.5 text-xs" target="_blank" href="<?= e(url('post.php?slug=' . urlencode($p['slug']))) ?>">View</a><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="delete" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('Delete?')">Delete</button></form></td></tr><?php endforeach; ?>
</table>
<?php admin_card_end(); admin_footer();
