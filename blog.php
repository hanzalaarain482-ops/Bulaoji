<?php
require_once __DIR__ . '/core/bootstrap.php';
$total = (int)q_val("SELECT COUNT(*) FROM blog_posts WHERE status = 'published'");
$p = paginate($total, 9);
$posts = q("SELECT * FROM blog_posts WHERE status = 'published' ORDER BY published_at DESC LIMIT {$p['limit']} OFFSET {$p['offset']}")->fetchAll();
public_header('Blog', 'blog');
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-6xl px-4 py-16"><h1 class="text-4xl font-extrabold md:text-5xl">BulaoJi Blog</h1><p class="mt-3 text-lg text-slate-300">Tips, guides aur khabrein</p></div></section>
<section class="mx-auto max-w-6xl px-4 py-12">
  <?php if (!$posts): ?><p class="py-12 text-center text-slate-400">Abhi koi post nahi</p><?php endif; ?>
  <div class="grid gap-6 md:grid-cols-3">
    <?php foreach ($posts as $post): ?>
      <a href="<?= e(url('post.php?slug=' . urlencode($post['slug']))) ?>" class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-100 transition hover:-translate-y-1 hover:shadow-xl">
        <?php if ($post['cover_image']): ?><img src="<?= e(upload_url($post['cover_image'])) ?>" alt="" class="aspect-video w-full object-cover"><?php else: ?><div class="grid aspect-video place-items-center bg-brand-100 text-4xl text-ink"><i class="fa-solid fa-newspaper"></i></div><?php endif; ?>
        <div class="p-5"><p class="text-xs font-bold text-slate-400"><?= e(date('d M Y', strtotime($post['published_at']))) ?></p><h2 class="mt-1 text-lg font-extrabold text-ink"><?= e($post['title']) ?></h2><p class="mt-2 text-sm text-slate-500"><?= e($post['excerpt']) ?></p></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?= pagination_links($p) ?>
</section>
<?php public_footer();
