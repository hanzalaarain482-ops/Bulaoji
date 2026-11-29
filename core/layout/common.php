<?php
/**
 * Page layouts: public website, mobile app (customer + technician) and admin panel.
 */

function bj_head(string $title, array $opt = []): void
{
    $siteName = setting('site_name', 'BulaoJi');
    $desc = $opt['description'] ?? setting('tagline', 'Every service, one tap away');
    ?>
<!DOCTYPE html>
<?php $L = empty($opt['no_i18n']) ? bj_lang_info() : bj_lang_info('en'); ?>
<html lang="<?= e($L['code'] === 'roman' ? 'ur-Latn' : $L['code']) ?>" dir="<?= e($L['dir']) ?>" class="<?= $L['code'] !== 'en' ? 'lang-' . e($L['code']) : '' ?><?= $L['font'] ? ' font-' . e($L['font']) : '' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> | <?= e($siteName) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="theme-color" content="#1e1b4b">
<link rel="manifest" href="<?= e(url('manifest.php')) ?>">
<link rel="icon" href="<?= e(url('assets/img/icon-192.png')) ?>">
<link rel="apple-touch-icon" href="<?= e(url('assets/img/icon-192.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('vendor/fontawesome/css/all.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('tailwind.css')) ?>">
<?php if (!empty($opt['map'])): ?>
<link rel="stylesheet" href="<?= e(asset('vendor/leaflet/leaflet.css')) ?>">
<script src="<?= e(asset('vendor/leaflet/leaflet.js')) ?>"></script>
<?php endif; ?>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php if ($L['code'] !== 'en'): ?>
<?= bj_lang_font_link($L['font']) ?>
<script src="<?= e(url('i18n.php?l=' . $L['code'] . '&v=' . bj_lang_version($L['code']))) ?>"></script>
<script src="<?= e(asset('i18n.js')) ?>"></script>
<?php endif; ?>
<?= $opt['head'] ?? '' ?>
</head>
    <?php
}

function bj_flashes(): void
{
    foreach (take_flashes() as $f) {
        $cls = $f['type'] === 'error' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200';
        $icon = $f['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
        echo '<div class="flash mb-4 flex items-start gap-2 rounded-2xl border px-4 py-3 text-sm font-semibold ' . $cls . '"><i class="fa-solid ' . $icon . ' mt-0.5"></i><span>' . e($f['message']) . '</span></div>';
    }
}

function bj_js_config(array $extra = []): void
{
    $me = auth();
    $cfg = [
        'base' => BASE_URL,
        'csrf' => csrf_token(),
        'role' => $me['type'] ?? null,
        'uid' => $me['id'] ?? null,
        'fcm' => ikey('fcm_api_key') !== '' ? [
            'apiKey' => ikey('fcm_api_key'), 'authDomain' => ikey('fcm_auth_domain'), 'projectId' => ikey('fcm_project_id'),
            'messagingSenderId' => ikey('fcm_sender_id'), 'appId' => ikey('fcm_app_id'), 'vapidKey' => ikey('fcm_vapid_key'),
        ] : null,
    ] + $extra;
    echo '<script>window.BJ_CFG=' . json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>';
    echo '<script src="' . e(asset('app.js')) . '"></script>';
}

function bj_logo(string $size = 'text-2xl', bool $dark = false): string
{
    $name = e(setting('site_name', 'BulaoJi'));
    $color = $dark ? 'text-white' : 'text-ink';
    return '<span class="inline-flex items-center gap-2 font-extrabold tracking-tight ' . $size . ' ' . $color . '"><span class="grid h-9 w-9 place-items-center rounded-xl bg-brand-400 text-ink shadow-sm"><i class="fa-solid fa-bolt text-base"></i></span>' . $name . '</span>';
}

/** Language picker in headers (kept under the old name for older templates). */
function lang_toggle(string $cls = ''): string
{
    return lang_picker($cls);
}

/** Red floating SOS button for an active order. */
function sos_button(?int $bookingId, string $pos = 'right-4 bottom-28'): string
{
    if (setting('sos_enabled', '1') !== '1') {
        return '';
    }
    return '<button type="button" onclick="BJ.sos(' . (int)$bookingId . ')" class="fixed ' . $pos . ' z-[25] grid h-14 w-14 place-items-center rounded-full bg-rose-600 text-sm font-extrabold text-white shadow-xl ring-4 ring-rose-200 active:scale-95" aria-label="SOS emergency">SOS</button>';
}

function status_badge(string $status): string
{
    [$label, $cls] = booking_status_label($status);
    return '<span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-bold ' . $cls . '">' . e($label) . '</span>';
}

// =============================================================== PUBLIC WEBSITE
function public_header(string $title, string $active = '', array $opt = []): void
{
    bj_head($title, $opt);
    $me = auth();
    $menuPages = [];
    try {
        $menuPages = q("SELECT slug, title FROM cms_pages WHERE status = 'published' AND show_in_menu = 1 AND slug <> 'about' ORDER BY title LIMIT 4")->fetchAll();
    } catch (Throwable $e) {
    }
    $links = [
        'home' => ['Home', 'index.php'],
        'about' => ['About', 'about.php'],
        'blog' => ['Blog', 'blog.php'],
        'contact' => ['Contact', 'contact.php'],
        'complaint' => ['Complaint', 'complaint.php'],
        'donate' => ['Donate', 'donate.php'],
    ];
    ?>
<body class="bg-white text-slate-800 antialiased <?= !empty($opt['preview']) ? 'bj-preview' : '' ?>">
<header class="sticky top-0 z-40 border-b border-slate-100 bg-white/90 backdrop-blur">
  <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
    <a href="<?= e(url('index.php')) ?>"><?= bj_logo('text-xl') ?></a>
    <nav class="hidden items-center gap-1 lg:flex">
      <?php foreach ($links as $key => [$label, $href]): ?>
        <a href="<?= e(url($href)) ?>" class="rounded-full px-4 py-2 text-sm font-semibold <?= $active === $key ? 'bg-ink text-white' : 'text-slate-600 hover:bg-slate-100' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php foreach ($menuPages as $p): ?>
        <a href="<?= e(url('page.php?slug=' . urlencode($p['slug']))) ?>" class="rounded-full px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100"><?= e($p['title']) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="flex items-center gap-2">
      <?= lang_toggle() ?>
      <?php if ($me): ?>
        <a href="<?= e(url(home_for($me['type']))) ?>" class="rounded-full bg-brand-400 px-5 py-2.5 text-sm font-bold text-ink shadow-sm hover:bg-brand-300">Open app</a>
      <?php else: ?>
        <a href="<?= e(url('login.php')) ?>" class="hidden rounded-full px-4 py-2.5 text-sm font-bold text-ink hover:bg-slate-100 sm:inline-block">Login</a>
        <a href="<?= e(url('register.php')) ?>" class="rounded-full bg-brand-400 px-5 py-2.5 text-sm font-bold text-ink shadow-sm hover:bg-brand-300">Sign up</a>
      <?php endif; ?>
      <button type="button" class="grid h-10 w-10 place-items-center rounded-full hover:bg-slate-100 lg:hidden" onclick="document.getElementById('mnav').classList.toggle('hidden')" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    </div>
  </div>
  <nav id="mnav" class="hidden border-t border-slate-100 px-4 pb-4 lg:hidden">
    <?php foreach ($links as $key => [$label, $href]): ?>
      <a href="<?= e(url($href)) ?>" class="block rounded-xl px-3 py-3 font-semibold <?= $active === $key ? 'bg-slate-100 text-ink' : 'text-slate-600' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
    <?php if (!$me): ?><a href="<?= e(url('login.php')) ?>" class="block rounded-xl px-3 py-3 font-semibold text-slate-600">Login</a><?php endif; ?>
  </nav>
</header>
<main>
    <?php
}

function public_footer(): void
{
    $pages = [];
    try {
        $pages = q("SELECT slug, title FROM cms_pages WHERE status = 'published' AND slug <> 'about' ORDER BY title")->fetchAll();
    } catch (Throwable $e) {
    }
    ?>
</main>
<footer class="mt-16 bg-ink text-slate-300">
  <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 md:grid-cols-4">
    <div class="md:col-span-2">
      <?= bj_logo('text-xl', true) ?>
      <p class="mt-4 max-w-sm text-sm leading-6 text-slate-400"><?= e(setting('footer_text')) ?></p>
      <div class="mt-5 flex gap-3">
        <?php if (setting('facebook_url')): ?><a href="<?= e(setting('facebook_url')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10 hover:bg-white/20" aria-label="Facebook"><i class="fa-brands fa-facebook-f"></i></a><?php endif; ?>
        <?php if (setting('instagram_url')): ?><a href="<?= e(setting('instagram_url')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10 hover:bg-white/20" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a><?php endif; ?>
        <?php if (setting('contact_whatsapp')): ?><a href="https://wa.me/<?= e(preg_replace('/\D/', '', setting('contact_whatsapp'))) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10 hover:bg-white/20" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a><?php endif; ?>
      </div>
    </div>
    <div>
      <h4 class="mb-4 text-sm font-bold uppercase tracking-wider text-white">BulaoJi</h4>
      <ul class="space-y-2 text-sm">
        <li><a class="hover:text-brand-400" href="<?= e(url('about.php')) ?>">About</a></li>
        <li><a class="hover:text-brand-400" href="<?= e(url('blog.php')) ?>">Blog</a></li>
        <li><a class="hover:text-brand-400" href="<?= e(url('technician/register.php')) ?>">Become a technician</a></li>
        <li><a class="hover:text-brand-400" href="<?= e(url('donate.php')) ?>">Donate</a></li>
        <?php foreach ($pages as $p): ?><li><a class="hover:text-brand-400" href="<?= e(url('page.php?slug=' . urlencode($p['slug']))) ?>"><?= e($p['title']) ?></a></li><?php endforeach; ?>
        <li><a class="hover:text-brand-400" href="<?= e(url('delete-account.php')) ?>">Delete account</a></li>
      </ul>
    </div>
    <div>
      <h4 class="mb-4 text-sm font-bold uppercase tracking-wider text-white">Contact</h4>
      <ul class="space-y-3 text-sm">
        <li><i class="fa-solid fa-phone mr-2 text-brand-400"></i><?= e(setting('contact_phone')) ?></li>
        <li><i class="fa-solid fa-envelope mr-2 text-brand-400"></i><?= e(setting('contact_email')) ?></li>
        <li><i class="fa-solid fa-location-dot mr-2 text-brand-400"></i><?= e(setting('contact_address')) ?></li>
        <li><a class="hover:text-brand-400" href="<?= e(url('complaint.php')) ?>"><i class="fa-solid fa-flag mr-2 text-brand-400"></i>File a complaint</a></li>
      </ul>
    </div>
  </div>
  <div class="border-t border-white/10 py-5 text-center text-xs text-slate-500">&copy; <?= date('Y') ?> <?= e(setting('site_name', 'BulaoJi')) ?>. All rights reserved.</div>
</footer>
<?php if (feature_on('whatsapp') && setting('contact_whatsapp')): ?><a href="<?= e(wa_booking_link()) ?>" target="_blank" rel="noopener" class="fixed bottom-5 right-5 z-40 grid h-14 w-14 place-items-center rounded-full bg-emerald-500 text-3xl text-white shadow-xl" aria-label="Book on WhatsApp"><i class="fa-brands fa-whatsapp"></i></a><?php endif; ?>
<?php bj_js_config(); ?>
</body>
</html>
    <?php
}

// =============================================================== MOBILE APP (customer + technician)
/**
 * $opt: back => url, map => bool, bare => bool (no padding, full screen), title_right => html
 */
function app_header(string $title, array $opt = []): void
{
    bj_head($title, $opt);
    $bare = !empty($opt['bare']);
    ?>
<body class="bg-slate-200 text-slate-800 antialiased">
<div id="app" class="app-shell relative mx-auto flex min-h-[100dvh] max-w-[480px] flex-col bg-slate-50 shadow-2xl">
  <?php if (empty($opt['no_topbar'])): ?>
  <header class="sticky top-0 z-30 flex items-center gap-3 bg-white/95 px-4 pb-3 pt-[max(12px,env(safe-area-inset-top))] shadow-[0_1px_0_#eef2f7] backdrop-blur">
    <?php if (!empty($opt['back'])): ?>
      <a href="<?= e(url($opt['back'])) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-ink active:scale-95" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <?php else: ?>
      <a href="<?= e(url(home_for(auth()['type'] ?? 'customer'))) ?>"><?= bj_logo('text-lg') ?></a>
    <?php endif; ?>
    <h1 class="flex-1 truncate text-lg font-extrabold text-ink"><?= !empty($opt['back']) ? e($title) : '' ?></h1>
    <?= $opt['title_right'] ?? '' ?>
    <?= lang_toggle() ?>
    <a href="<?= e(url((auth()['type'] ?? 'customer') . '/notifications.php')) ?>" class="relative grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-ink" aria-label="Notifications">
      <i class="fa-solid fa-bell"></i><span id="bj-unread" class="absolute -right-0.5 -top-0.5 hidden min-w-[18px] rounded-full bg-rose-500 px-1 text-center text-[10px] font-bold leading-[18px] text-white"></span>
    </a>
  </header>
  <?php endif; ?>
  <main class="flex-1 <?= $bare ? '' : 'px-4 pb-28 pt-4' ?>">
  <?php if (!$bare) { bj_flashes(); } ?>
    <?php
}

function app_footer(string $active = '', array $opt = []): void
{
    $me = auth();
    $role = $me['type'] ?? 'customer';
    $tabs = $role === 'technician'
        ? ['home' => ['fa-house', 'Home', 'technician/index.php'], 'history' => ['fa-clock-rotate-left', 'Orders', 'technician/history.php'], 'wallet' => ['fa-wallet', 'Wallet', 'technician/wallet.php'], 'profile' => ['fa-user', 'Profile', 'technician/profile.php']]
        : ['home' => ['fa-house', 'Home', 'customer/index.php'], 'history' => ['fa-clock-rotate-left', 'History', 'customer/history.php'], 'wallet' => ['fa-wallet', 'Wallet', 'customer/wallet.php'], 'profile' => ['fa-user', 'Profile', 'customer/profile.php']];
    ?>
  </main>
  <?php if (empty($opt['no_nav'])): ?>
  <nav class="fixed bottom-0 left-1/2 z-30 grid w-full max-w-[480px] -translate-x-1/2 grid-cols-4 border-t border-slate-100 bg-white pb-[env(safe-area-inset-bottom)]">
    <?php foreach ($tabs as $key => [$icon, $label, $href]): ?>
      <a href="<?= e(url($href)) ?>" class="flex flex-col items-center gap-1 py-2.5 text-[11px] font-bold <?= $active === $key ? 'text-ink' : 'text-slate-400' ?>">
        <span class="grid h-8 w-12 place-items-center rounded-full <?= $active === $key ? 'bg-brand-400' : '' ?>"><i class="fa-solid <?= $icon ?> text-base"></i></span><?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <div id="bj-toasts" class="pointer-events-none fixed left-1/2 top-3 z-[60] w-full max-w-[460px] -translate-x-1/2 space-y-2 px-3"></div>
  <?php if ($me && setting('sos_enabled', '1') === '1'): ?>
  <div id="bj-sos" class="fixed inset-0 z-[65] hidden items-end justify-center bg-black/60" role="dialog" aria-label="SOS">
    <div class="w-full max-w-[480px] rounded-t-[2rem] bg-white p-6 bj-in">
      <div class="flex items-center gap-3"><span class="grid h-12 w-12 place-items-center rounded-full bg-rose-600 text-xl text-white bj-pulse"><i class="fa-solid fa-triangle-exclamation"></i></span><div class="flex-1"><h3 class="text-xl font-extrabold text-rose-700">SOS / Emergency</h3><p id="bj-sos-status" class="text-sm text-slate-600"></p></div></div>
      <a id="bj-sos-call" href="tel:<?= e(setting('sos_helpline', '15')) ?>" class="btn mt-5 w-full bg-rose-600 text-lg text-white"><i class="fa-solid fa-phone"></i> Call police <span id="bj-sos-call-label"><?= e(setting('sos_helpline', '15')) ?></span></a>
      <div class="mt-3 grid grid-cols-2 gap-3">
        <a id="bj-sos-wa" href="#" target="_blank" rel="noopener" class="btn btn-green"><i class="fa-brands fa-whatsapp"></i> WhatsApp family</a>
        <a id="bj-sos-sms" href="#" class="btn btn-light"><i class="fa-solid fa-comment-sms"></i> Send SMS</a>
      </div>
      <a id="bj-sos-support" href="tel:<?= e(preg_replace('/[^\d+]/', '', (string)setting('contact_phone'))) ?>" class="btn btn-light mt-3 w-full"><i class="fa-solid fa-headset"></i> Call BulaoJi support</a>
      <button type="button" class="mt-4 w-full py-2 text-sm font-bold text-slate-500" onclick="BJ.closeSos()">Turn off</button>
    </div>
  </div>
  <?php endif; ?>
  <div id="bj-call" class="fixed inset-0 z-[70] hidden flex-col items-center justify-between bg-gradient-to-b from-ink to-ink-900 p-8 text-white">
    <div class="mt-16 text-center">
      <div class="mx-auto grid h-28 w-28 place-items-center rounded-full bg-white/10 ring-8 ring-white/5 bj-pulse"><i class="fa-solid fa-user text-5xl text-brand-400"></i></div>
      <p class="mt-6 text-sm uppercase tracking-widest text-slate-300">BulaoJi call incoming</p>
      <h2 id="bj-call-name" class="mt-2 text-3xl font-extrabold"></h2>
    </div>
    <div class="mb-10 flex w-full max-w-xs justify-between">
      <button id="bj-call-reject" class="grid h-16 w-16 place-items-center rounded-full bg-rose-500 text-2xl shadow-lg active:scale-95" aria-label="Reject"><i class="fa-solid fa-phone-slash"></i></button>
      <button id="bj-call-accept" class="grid h-16 w-16 place-items-center rounded-full bg-emerald-500 text-2xl shadow-lg active:scale-95 bj-shake" aria-label="Accept"><i class="fa-solid fa-phone"></i></button>
    </div>
  </div>
</div>
<?php bj_js_config($opt['js'] ?? []); ?>
<?= $opt['scripts'] ?? '' ?>
</body>
</html>
    <?php
}

// =============================================================== ADMIN PANEL
function admin_header(string $title, string $active = '', array $opt = []): void
{
    bj_head($title . ' - Admin', $opt);
    $pendingTechs = (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'pending'");
    $pendingPay = (int)q_val("SELECT COUNT(*) FROM fee_payments WHERE status = 'pending'");
    $openComplaints = (int)q_val("SELECT COUNT(*) FROM complaints WHERE status = 'open'");
    $unreadMsgs = (int)q_val('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
    $pendingDon = (int)q_val("SELECT COUNT(*) FROM donations WHERE status = 'pending'");
    $openSos = (int)q_val("SELECT COUNT(*) FROM sos_alerts WHERE status = 'open'");
    $payReview = (int)q_val("SELECT COUNT(*) FROM online_payments WHERE status = 'review'") + (int)q_val("SELECT COUNT(*) FROM payout_requests WHERE status = 'pending'");
    $groups = [
        'Overview' => [
            'dashboard' => ['fa-gauge-high', 'Dashboard', 'admin/index.php', 0],
            'sos' => ['fa-triangle-exclamation', 'SOS alerts', 'admin/sos.php', $openSos],
            'live' => ['fa-map-location-dot', 'Live map', 'admin/live-map.php', 0],
            'bookings' => ['fa-list-check', 'Orders', 'admin/bookings.php', 0],
        ],
        'App Features' => app_features_sidebar_items(),
        'App Settings' => [
            'app-settings' => ['fa-gear', 'App Settings', 'admin/app-settings.php', 0],
        ],
        'People' => [
            'technicians' => ['fa-screwdriver-wrench', 'Technicians', 'admin/technicians.php', $pendingTechs],
            'customers' => ['fa-users', 'Customers', 'admin/customers.php', 0],
        ],
        'Money' => [
            'finance' => ['fa-sack-dollar', 'Finance & fees', 'admin/finance.php', $pendingPay],
            'payments' => ['fa-credit-card', 'Online payments & wallets', 'admin/payments.php', $payReview],
            'plans' => ['fa-crown', 'Technician plans', 'admin/plans.php', 0],
            'promos' => ['fa-ticket', 'Promo codes', 'admin/promos.php', 0],
            'donations' => ['fa-hand-holding-heart', 'Donations', 'admin/donations.php', $pendingDon],
        ],
        'Support' => [
            'complaints' => ['fa-flag', 'Complaints', 'admin/complaints.php', $openComplaints],
            'messages' => ['fa-envelope', 'Contact messages', 'admin/messages.php', $unreadMsgs],
            'reviews' => ['fa-star', 'Reviews', 'admin/reviews.php', 0],
        ],
        'Website CMS' => [
            'cms-home' => ['fa-house-laptop', 'Home page editor', 'admin/cms-home.php', 0],
            'cms-pages' => ['fa-file-lines', 'Pages', 'admin/cms-pages.php', 0],
            'cms-blog' => ['fa-newspaper', 'Blog', 'admin/cms-blog.php', 0],
            'banners' => ['fa-images', 'App banners', 'admin/banners.php', 0],
        ],
    ];
    ?>
<body class="bg-slate-100 text-slate-800 antialiased">
<div class="flex min-h-screen">
  <aside id="aside" class="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col overflow-y-auto bg-ink text-slate-300 lg:flex">
    <div class="flex items-center justify-between px-5 py-5"><a href="<?= e(url('admin/index.php')) ?>"><?= bj_logo('text-lg', true) ?></a><button class="lg:hidden" onclick="document.getElementById('aside').classList.add('hidden')" aria-label="Close menu"><i class="fa-solid fa-xmark"></i></button></div>
    <nav class="flex-1 space-y-5 px-3 pb-8">
      <?php foreach ($groups as $group => $items): ?>
        <?php if ($group === 'App Features'): bj_sidebar_app_features($items, $active); continue; endif; ?>
        <div>
          <p class="px-3 pb-1.5 text-[10px] font-bold uppercase tracking-widest text-slate-500"><?= e($group) ?></p>
          <?php foreach ($items as $key => $it): [$icon, $label, $href, $badge] = $it; $off = !empty($it[4]); $isActive = $active === $key || ($key === 'app-settings' && in_array($active, BJ_APP_SETTINGS_PAGES, true)); ?>
            <a href="<?= e(url($href)) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold <?= $isActive ? 'bg-brand-400 text-ink' : 'hover:bg-white/10 hover:text-white' ?> <?= $off && !$isActive ? 'opacity-50' : '' ?>">
              <i class="<?= strpos($icon, 'fa-brands') === 0 ? $icon : 'fa-solid ' . $icon ?> w-5 text-center"></i><span class="flex-1"><?= e($label) ?></span><?php if ($off): ?><span class="text-[9px] font-extrabold uppercase tracking-wider text-slate-500">off</span><?php endif; ?>
              <?php if ($badge > 0): ?><span class="rounded-full bg-rose-500 px-2 text-[11px] font-bold text-white"><?= $badge ?></span><?php endif; ?>
            </a>
            <?php if ($key === 'app-settings'): ?>
              <div class="mt-1 space-y-0.5 border-l border-white/10 pl-3 ml-5">
                <?php foreach (bj_app_settings_tiles() as $cat => $list): ?>
                  <?php $uri = $_SERVER['REQUEST_URI'] ?? ''; $catOpen = false; foreach ($list as $tile) { if (strpos($uri, '/' . $tile[2]) !== false) { $catOpen = true; } } ?>
                  <details class="group" <?= $catOpen ? 'open' : '' ?>>
                    <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-2 py-1.5 text-xs font-bold text-slate-400 hover:text-white"><?= e($cat) ?><i class="fa-solid fa-chevron-down text-[9px]"></i></summary>
                    <?php foreach ($list as $tile): $here = strpos($uri, '/' . $tile[2]) !== false && substr($uri, -strlen($tile[2])) === $tile[2]; ?><a href="<?= e(url($tile[2])) ?>" class="block truncate rounded-lg px-3 py-1.5 text-xs font-semibold <?= $here ? 'bg-white/10 text-white' : 'text-slate-400 hover:bg-white/10 hover:text-white' ?>"><?= e($tile[0]) ?></a><?php endforeach; ?>
                  </details>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
  </aside>
  <div class="flex min-w-0 flex-1 flex-col lg:ml-64">
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 lg:px-8">
      <button class="grid h-10 w-10 place-items-center rounded-xl bg-slate-100 lg:hidden" onclick="document.getElementById('aside').classList.remove('hidden');document.getElementById('aside').classList.add('flex')" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
      <h1 class="flex-1 truncate text-lg font-extrabold text-ink"><?= e($title) ?></h1>
      <a href="<?= e(url('index.php')) ?>" target="_blank" class="hidden rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 sm:block"><i class="fa-solid fa-arrow-up-right-from-square mr-1"></i>View site</a>
      <a href="<?= e(url('admin/profile.php')) ?>" class="rounded-xl px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100"><i class="fa-solid fa-user-shield mr-1"></i><?= e(auth()['name'] ?? 'Admin') ?></a>
      <a href="<?= e(url('logout.php')) ?>" class="rounded-xl bg-slate-100 px-3 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50"><i class="fa-solid fa-right-from-bracket"></i></a>
    </header>
    <main class="flex-1 p-4 lg:p-8">
      <?php bj_flashes(); ?>
    <?php
}

/** The big colourful "App Features" block of the admin sidebar. */
function bj_sidebar_app_features(array $items, string $active): void
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $all = array_shift($items);
    $features = bj_app_features();
    $openKey = null;
    foreach ($features as $k => $f) {
        $isHere = strpos($uri, 'app-feature.php?key=' . $k) !== false && preg_match('/key=' . preg_quote($k, '/') . '(&|$)/', $uri)
            || (!empty($f['manage']) && strpos($uri, '/' . explode('?', $f['manage'])[0]) !== false);
        if ($isHere) {
            $openKey = $k;
            break;
        }
    }
    $mainActive = $active === 'app-features' || $active === 'features';
    ?>
        <div class="bjf-side">
          <a href="<?= e(url($all[2])) ?>" class="bjf-side-main <?= $mainActive ? 'is-active' : '' ?>">
            <span class="bjf-side-ico"><i class="fa-solid <?= e($all[0]) ?>"></i></span>
            <span class="min-w-0 flex-1"><span class="block text-[15px] font-extrabold leading-tight text-white">App Features</span><span class="block truncate text-[11px] font-semibold text-white/80"><?= e(substr($all[1], strpos($all[1], '·') + 2)) ?></span></span>
            <i class="fa-solid fa-chevron-right text-xs text-white/70"></i>
          </a>
          <details class="mt-2" <?= $openKey || $mainActive ? 'open' : '' ?>>
            <summary class="flex cursor-pointer list-none items-center justify-between rounded-lg px-3 py-1.5 text-[10px] font-bold uppercase tracking-widest text-slate-500 hover:text-white">Every feature<i class="fa-solid fa-chevron-down text-[9px]"></i></summary>
            <div class="mt-1 space-y-0.5">
            <?php foreach ($items as $key => $it): [$icon, $label, $href, $badge, $off, $color] = $it; $k = substr($key, 3); ?>
              <a href="<?= e(url($href)) ?>" class="bjf-side-item <?= $openKey === $k ? 'is-active' : '' ?> <?= $off && $openKey !== $k ? 'is-off' : '' ?>">
                <span class="bjf-dot bjf-<?= e($color) ?>"><i class="<?= strpos($icon, 'fa-brands') === 0 ? $icon : 'fa-solid ' . $icon ?>"></i></span>
                <span class="min-w-0 flex-1 truncate"><?= e($label) ?></span>
                <?php if ($badge > 0): ?><span class="rounded-full bg-rose-500 px-2 text-[11px] font-bold text-white"><?= (int)$badge ?></span><?php endif; ?>
                <span class="bjf-led <?= $off ? '' : 'is-on' ?>" title="<?= $off ? 'Off' : 'On' ?>"></span>
              </a>
            <?php endforeach; ?>
            </div>
          </details>
        </div>
    <?php
}

function admin_footer(array $opt = []): void
{
    ?>
    </main>
  </div>
</div>
<div id="bj-toasts" class="pointer-events-none fixed right-4 top-4 z-[60] w-80 space-y-2"></div>
<?php bj_js_config(); ?>
<?= $opt['scripts'] ?? '' ?>
</body>
</html>
    <?php
}

function admin_card_start(string $title = '', string $right = ''): void
{
    echo '<section class="mb-6 rounded-2xl border border-slate-200 bg-white shadow-sm">';
    if ($title !== '') {
        echo '<div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"><h2 class="font-extrabold text-ink">' . e($title) . '</h2><div>' . $right . '</div></div>';
    }
    echo '<div class="p-5">';
}

function admin_card_end(): void
{
    echo '</div></section>';
}

function paginate(int $total, int $perPage = 25): array
{
    $page = max(1, input_int('page', 1));
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min($page, $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'limit' => $perPage];
}

function pagination_links(array $p): string
{
    if ($p['pages'] <= 1) {
        return '';
    }
    $params = $_GET;
    $html = '<div class="mt-4 flex flex-wrap gap-1">';
    for ($i = 1; $i <= $p['pages']; $i++) {
        $params['page'] = $i;
        $cls = $i === $p['page'] ? 'bg-ink text-white' : 'bg-white text-slate-600 hover:bg-slate-100';
        $html .= '<a class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-semibold ' . $cls . '" href="?' . e(http_build_query($params)) . '">' . $i . '</a>';
    }
    return $html . '</div>';
}
