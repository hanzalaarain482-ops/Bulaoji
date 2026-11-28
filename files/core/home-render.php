<?php
/** Renders the CMS-driven home page sections (edited in Admin > Home page editor). */

function home_items(array $s): array
{
    $items = json_decode((string)$s['items'], true);
    return is_array($items) ? $items : [];
}

function home_link(?string $link): string
{
    $link = (string)$link;
    if ($link === '') return '#';
    if (preg_match('#^(https?:|mailto:|tel:|\#)#i', $link)) return $link;
    return url($link);
}

function render_home_section(array $s, bool $preview = false): void
{
    $attr = $preview ? ' data-section="' . (int)$s['id'] . '"' : '';
    $items = home_items($s);
    switch ($s['type']) {
        case 'hero':
            $img = $s['image'] ? upload_url($s['image']) : url('assets/img/banner-1.jpeg');
            ?>
<section<?= $attr ?> class="relative overflow-hidden bg-ink text-white">
  <div class="absolute -right-32 -top-32 h-96 w-96 rounded-full bg-brand-400/20 blur-3xl"></div>
  <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 py-16 md:grid-cols-2 md:py-24">
    <div>
      <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-1.5 text-xs font-bold text-brand-300"><i class="fa-solid fa-bolt"></i> <?= e(setting('tagline')) ?></span>
      <h1 class="mt-5 text-4xl font-extrabold leading-tight md:text-6xl"><?= e($s['title']) ?></h1>
      <p class="mt-5 max-w-lg text-lg text-slate-300"><?= e($s['subtitle']) ?></p>
      <div class="mt-8 flex flex-wrap gap-3">
        <?php if ($s['button_text']): ?><a href="<?= e(home_link($s['button_link'])) ?>" class="btn btn-primary text-lg"><?= e($s['button_text']) ?> <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
        <?php foreach ($items as $it): if (empty($it['title'])) continue; ?><a href="<?= e(home_link($it['link'] ?? '')) ?>" class="btn border border-white/20 bg-white/5 text-white hover:bg-white/10"><?= e($it['title']) ?></a><?php endforeach; ?>
      </div>
    </div>
    <div class="relative">
      <div class="absolute inset-0 -rotate-3 rounded-[2.5rem] bg-brand-400"></div>
      <img src="<?= e($img) ?>" alt="" class="relative aspect-[4/3] w-full rounded-[2.5rem] object-cover shadow-2xl">
    </div>
  </div>
</section>
            <?php
            break;
        case 'services':
            $cats = q("SELECT * FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
            ?>
<section<?= $attr ?> id="services" class="mx-auto max-w-6xl px-4 py-16">
  <div class="text-center"><h2 class="text-3xl font-extrabold text-ink md:text-4xl"><?= e($s['title']) ?></h2><p class="mt-2 text-slate-500"><?= e($s['subtitle']) ?></p></div>
  <div class="mt-10 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
    <?php foreach ($cats as $c): ?>
      <a href="<?= e(url('customer/request.php?cat=' . $c['id'])) ?>" class="group rounded-3xl border border-slate-100 bg-white p-6 shadow-sm transition hover:-translate-y-1 hover:shadow-xl">
        <span class="grid h-14 w-14 place-items-center rounded-2xl bg-brand-50 text-2xl text-ink ring-1 ring-brand-200 group-hover:bg-brand-400"><i class="<?= e($c['icon'] ?: 'fa-solid fa-toolbox') ?>"></i></span>
        <p class="mt-4 font-extrabold text-ink"><?= e($c['name']) ?></p>
        <p class="text-sm text-slate-500">Shuru <?= money($c['min_fare']) ?> se</p>
      </a>
    <?php endforeach; ?>
  </div>
</section>
            <?php
            break;
        case 'steps':
        case 'features':
            $dark = $s['type'] === 'steps';
            ?>
<section<?= $attr ?> class="<?= $dark ? 'bg-slate-50' : '' ?>">
  <div class="mx-auto max-w-6xl px-4 py-16">
    <div class="text-center"><h2 class="text-3xl font-extrabold text-ink md:text-4xl"><?= e($s['title']) ?></h2><?php if ($s['subtitle']): ?><p class="mt-2 text-slate-500"><?= e($s['subtitle']) ?></p><?php endif; ?></div>
    <div class="mt-10 grid gap-5 <?= count($items) >= 4 ? 'sm:grid-cols-2 lg:grid-cols-4' : 'md:grid-cols-3' ?>">
      <?php foreach ($items as $i => $it): ?>
        <div class="rounded-3xl bg-white p-6 shadow-sm ring-1 ring-slate-100">
          <div class="flex items-center gap-3"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-ink text-lg text-brand-400"><i class="<?= e($it['icon'] ?? 'fa-solid fa-check') ?>"></i></span><?php if ($dark): ?><span class="text-4xl font-extrabold text-slate-100"><?= $i + 1 ?></span><?php endif; ?></div>
          <h3 class="mt-4 text-lg font-extrabold text-ink"><?= e($it['title'] ?? '') ?></h3>
          <p class="mt-1 text-sm leading-6 text-slate-500"><?= e($it['text'] ?? '') ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
            <?php
            break;
        case 'stats':
            ?>
<section<?= $attr ?> class="mx-auto max-w-6xl px-4 py-8">
  <div class="grid grid-cols-2 gap-4 rounded-[2rem] bg-brand-400 p-8 md:grid-cols-4">
    <?php foreach ($items as $it): ?><div class="text-center"><p class="text-3xl font-extrabold text-ink md:text-4xl"><?= e($it['value'] ?? '') ?></p><p class="text-sm font-bold text-ink/70"><?= e($it['label'] ?? '') ?></p></div><?php endforeach; ?>
  </div>
</section>
            <?php
            break;
        case 'cta':
            ?>
<section<?= $attr ?> class="mx-auto max-w-6xl px-4 py-16">
  <div class="relative overflow-hidden rounded-[2.5rem] bg-ink p-10 text-white md:p-14">
    <div class="absolute -bottom-20 -right-20 h-72 w-72 rounded-full bg-brand-400/30 blur-3xl"></div>
    <div class="relative grid items-center gap-8 md:grid-cols-[1fr_auto]">
      <div><h2 class="text-3xl font-extrabold md:text-4xl"><?= e($s['title']) ?></h2><p class="mt-3 max-w-xl text-slate-300"><?= e($s['subtitle']) ?></p></div>
      <?php if ($s['button_text']): ?><a href="<?= e(home_link($s['button_link'])) ?>" class="btn btn-primary text-lg"><?= e($s['button_text']) ?> <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
    </div>
  </div>
</section>
            <?php
            break;
        case 'testimonials':
            ?>
<section<?= $attr ?> class="mx-auto max-w-6xl px-4 py-16">
  <h2 class="text-center text-3xl font-extrabold text-ink md:text-4xl"><?= e($s['title']) ?></h2>
  <div class="mt-10 grid gap-5 md:grid-cols-2">
    <?php foreach ($items as $it): ?>
      <figure class="rounded-3xl bg-slate-50 p-7"><i class="fa-solid fa-quote-left text-3xl text-brand-400"></i><blockquote class="mt-3 text-lg font-semibold text-slate-700"><?= e($it['text'] ?? '') ?></blockquote><figcaption class="mt-4 text-sm font-extrabold text-ink">— <?= e($it['name'] ?? '') ?></figcaption></figure>
    <?php endforeach; ?>
  </div>
</section>
            <?php
            break;
        case 'faq':
            ?>
<section<?= $attr ?> class="mx-auto max-w-3xl px-4 py-16">
  <h2 class="text-center text-3xl font-extrabold text-ink"><?= e($s['title']) ?></h2>
  <div class="mt-8 space-y-3">
    <?php foreach ($items as $it): ?><details class="rounded-2xl bg-slate-50 p-5"><summary class="cursor-pointer font-extrabold text-ink"><?= e($it['q'] ?? '') ?></summary><p class="mt-3 text-slate-600"><?= e($it['a'] ?? '') ?></p></details><?php endforeach; ?>
  </div>
</section>
            <?php
            break;
        case 'html':
        default:
            ?>
<section<?= $attr ?> class="mx-auto max-w-4xl px-4 py-12">
  <?php if ($s['title']): ?><h2 class="text-3xl font-extrabold text-ink"><?= e($s['title']) ?></h2><?php endif; ?>
  <?php if ($s['image']): ?><img src="<?= e(upload_url($s['image'])) ?>" alt="" class="mt-6 w-full rounded-3xl"><?php endif; ?>
  <div class="prose-bj mt-4"><?= clean_html($s['body']) ?></div>
</section>
            <?php
    }
}

/** Section types offered in the editor, with which fields they use. */
function home_section_types(): array
{
    return [
        'hero' => ['label' => 'Hero banner (top)', 'fields' => ['title', 'subtitle', 'image', 'button'], 'items' => ['title' => 'Extra button text', 'link' => 'Link']],
        'services' => ['label' => 'Services grid (auto from categories)', 'fields' => ['title', 'subtitle'], 'items' => null],
        'steps' => ['label' => 'How it works (steps)', 'fields' => ['title', 'subtitle'], 'items' => ['icon' => 'Icon (fa-solid fa-...)', 'title' => 'Title', 'text' => 'Text']],
        'features' => ['label' => 'Features / why us', 'fields' => ['title', 'subtitle'], 'items' => ['icon' => 'Icon (fa-solid fa-...)', 'title' => 'Title', 'text' => 'Text']],
        'stats' => ['label' => 'Numbers strip', 'fields' => [], 'items' => ['value' => 'Value', 'label' => 'Label']],
        'cta' => ['label' => 'Call to action box', 'fields' => ['title', 'subtitle', 'button'], 'items' => null],
        'testimonials' => ['label' => 'Testimonials', 'fields' => ['title'], 'items' => ['name' => 'Name', 'text' => 'Quote']],
        'faq' => ['label' => 'FAQ', 'fields' => ['title'], 'items' => ['q' => 'Question', 'a' => 'Answer']],
        'html' => ['label' => 'Free text / HTML block', 'fields' => ['title', 'image', 'body'], 'items' => null],
    ];
}
