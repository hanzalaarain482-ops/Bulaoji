<?php
/** Public home page. Every section comes from Admin > Home page editor. */
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$preview = input('preview') === '1' && $me && $me['type'] === 'admin';
$sections = q('SELECT * FROM home_sections WHERE ' . ($preview ? '1' : 'is_active = 1') . ' ORDER BY sort_order, id')->fetchAll();
public_header(setting('site_name', 'BulaoJi') . ' - ' . setting('tagline'), 'home', ['preview' => $preview]);
foreach ($sections as $s) {
    if ($preview && !(int)$s['is_active']) {
        echo '<div class="bg-slate-800 py-1 text-center text-xs font-bold text-white">Hidden section (only in preview)</div>';
    }
    render_home_section($s, $preview);
}
$posts = q("SELECT slug, title, excerpt, cover_image, published_at FROM blog_posts WHERE status = 'published' ORDER BY published_at DESC LIMIT 3")->fetchAll();
if ($posts): ?>
<section class="mx-auto max-w-6xl px-4 py-16">
  <div class="flex items-end justify-between"><h2 class="text-3xl font-extrabold text-ink">From the blog</h2><a href="<?= e(url('blog.php')) ?>" class="font-bold text-ink underline">Read all</a></div>
  <div class="mt-8 grid gap-5 md:grid-cols-3">
    <?php foreach ($posts as $p): ?>
      <a href="<?= e(url('post.php?slug=' . urlencode($p['slug']))) ?>" class="overflow-hidden rounded-3xl bg-white shadow-sm ring-1 ring-slate-100 transition hover:shadow-xl">
        <?php if ($p['cover_image']): ?><img src="<?= e(upload_url($p['cover_image'])) ?>" alt="" class="aspect-video w-full object-cover"><?php else: ?><div class="grid aspect-video place-items-center bg-brand-100 text-4xl text-ink"><i class="fa-solid fa-newspaper"></i></div><?php endif; ?>
        <div class="p-5"><p class="text-xs font-bold text-slate-400"><?= e(date('d M Y', strtotime($p['published_at']))) ?></p><h3 class="mt-1 font-extrabold text-ink"><?= e($p['title']) ?></h3><p class="mt-2 text-sm text-slate-500"><?= e($p['excerpt']) ?></p></div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif;
if ($preview): ?>
<script>
document.querySelectorAll('[data-section]').forEach(function (el) {
  el.addEventListener('click', function (e) { e.preventDefault(); window.parent.postMessage({ bjEditSection: el.dataset.section }, location.origin); });
});
</script>
<?php endif;
public_footer();
