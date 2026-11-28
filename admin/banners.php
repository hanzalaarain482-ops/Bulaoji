<?php
/** Promo banners shown on the customer app home screen. */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    try {
        if (input('action') === 'add') {
            $img = save_upload('image', 'public/banners', BJ_IMAGE_TYPES, 5);
            if (!$img) throw new RuntimeException('Image chunein.');
            q("INSERT INTO promotions (title, image, status) VALUES (?, ?, 'active')", [mb_substr(input('title'), 0, 190) ?: 'Banner', $img]);
            flash('ok', 'Banner add ho gaya.');
        } elseif (input('action') === 'toggle') {
            q("UPDATE promotions SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?", [input_int('id')]);
        } elseif (input('action') === 'delete') {
            $p = q_one('SELECT image FROM promotions WHERE id = ?', [input_int('id')]);
            if ($p) { delete_upload($p['image']); q('DELETE FROM promotions WHERE id = ?', [input_int('id')]); }
        }
    } catch (RuntimeException $e) { flash('error', $e->getMessage()); }
    redirect('admin/banners.php');
}
$rows = q('SELECT * FROM promotions ORDER BY id DESC')->fetchAll();
admin_header('App banners', 'banners');
admin_card_start('Customer app home ke banners');
?>
<form method="post" enctype="multipart/form-data" class="mb-6 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input class="field !w-64 !py-2" name="title" placeholder="Title (masalan: 20% off AC service)"><input class="field !w-72 !py-2" type="file" name="image" accept="image/*" required><button class="btn btn-primary !py-2">Upload</button></form>
<p class="mb-4 text-xs text-slate-500">Behtareen size: 1200 × 450 px.</p>
<div class="grid gap-4 md:grid-cols-3">
<?php foreach ($rows as $p): ?><div class="rounded-2xl border border-slate-200 p-3 <?= $p['status'] === 'active' ? '' : 'opacity-50' ?>"><img src="<?= e(upload_url($p['image'])) ?>" class="h-32 w-full rounded-xl object-cover" alt=""><p class="mt-2 font-bold"><?= e($p['title']) ?></p><form method="post" class="mt-2 flex gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button name="action" value="toggle" class="btn btn-light !py-1.5 text-xs"><?= $p['status'] === 'active' ? 'Hide' : 'Show' ?></button><button name="action" value="delete" class="btn btn-danger !py-1.5 text-xs" onclick="return confirm('Delete?')">Delete</button></form></div><?php endforeach; ?>
</div>
<?php admin_card_end(); admin_footer();
