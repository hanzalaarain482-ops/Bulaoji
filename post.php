<?php
require_once __DIR__ . '/core/bootstrap.php';
$isAdmin = (auth()['type'] ?? '') === 'admin';
$post = q_one("SELECT * FROM blog_posts WHERE slug = ? AND (status = 'published' OR ? = 1)", [input('slug'), $isAdmin ? 1 : 0]);
if (!$post) {
    http_response_code(404);
    public_header('Post not found', 'blog');
    echo '<div class="mx-auto max-w-xl px-4 py-24 text-center"><h1 class="text-3xl font-extrabold text-ink">Post nahi mili</h1><a class="btn btn-primary mt-6" href="' . e(url('blog.php')) . '">Blog</a></div>';
    public_footer();
    exit;
}
public_header($post['title'], 'blog', ['description' => $post['excerpt']]);
?>
<article class="mx-auto max-w-3xl px-4 py-12">
  <a href="<?= e(url('blog.php')) ?>" class="text-sm font-bold text-slate-500"><i class="fa-solid fa-arrow-left"></i> Blog</a>
  <?php if ($post['status'] !== 'published'): ?><p class="mt-4 rounded-xl bg-amber-100 p-3 text-sm font-bold text-amber-800">Draft preview (sirf admin dekh sakta hai)</p><?php endif; ?>
  <h1 class="mt-4 text-4xl font-extrabold leading-tight text-ink"><?= e($post['title']) ?></h1>
  <p class="mt-3 text-sm font-semibold text-slate-400"><?= e(date('d M Y', strtotime($post['published_at'] ?: $post['created_at']))) ?></p>
  <?php if ($post['cover_image']): ?><img src="<?= e(upload_url($post['cover_image'])) ?>" alt="" class="mt-8 w-full rounded-3xl"><?php endif; ?>
  <div class="prose-bj mt-8 text-lg"><?= clean_html($post['content']) ?></div>
</article>
<?php public_footer();
