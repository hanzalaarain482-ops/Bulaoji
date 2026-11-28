<?php
/** Renders a CMS page by slug inside the public layout. Expects $slug and $active. */
$page = q_one("SELECT * FROM cms_pages WHERE slug = ? AND (status = 'published' OR ? = 1)", [$slug, (auth()['type'] ?? '') === 'admin' ? 1 : 0]);
if (!$page) {
    http_response_code(404);
    public_header('Page not found', $active);
    echo '<div class="mx-auto max-w-xl px-4 py-24 text-center"><h1 class="text-3xl font-extrabold text-ink">Page nahi mila</h1><a class="btn btn-primary mt-6" href="' . e(url('index.php')) . '">Home</a></div>';
    public_footer();
    exit;
}
public_header($page['title'], $active, ['description' => $page['meta_description'] ?: null]);
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-4xl px-4 py-16"><h1 class="text-4xl font-extrabold md:text-5xl"><?= e($page['title']) ?></h1><?php if ($page['meta_description']): ?><p class="mt-3 text-lg text-slate-300"><?= e($page['meta_description']) ?></p><?php endif; ?></div></section>
<article class="prose-bj mx-auto max-w-4xl px-4 py-12"><?= clean_html($page['content']) ?></article>
<?php
