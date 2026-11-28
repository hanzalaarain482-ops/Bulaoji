<?php
/**
 * BulaoJi installer / upgrader.
 * 1. Fill core/config.local.php (copy from core/config.example.php).
 * 2. Open https://your-site/install.php
 * Fresh install: creates all tables and asks you for the first admin account.
 * Upgrade from v1: adds the new tables/columns, keeps all data.
 * After it finishes, storage/installed.lock is created and this page stops working.
 */
define('BJ_NO_DB', true);
require_once __DIR__ . '/core/bootstrap.php';
$lock = BJ_ROOT . '/storage/installed.lock';
$error = '';
$done = false;
$writable = is_writable(BJ_ROOT . '/storage') && is_writable(BJ_ROOT . '/uploads');
// v1 files that have no login check: they must be deleted when upgrading
$oldFiles = [];
foreach (['config.php', 'db_test.php', 'admin/assignments.php', 'admin/technician-approvals.php', 'admin/technician-details.php', 'admin/dashboard.php', 'admin/users.php', 'admin/services.php', 'admin/reports.php', 'admin/promotions.php', 'admin/booking-details.php', 'admin-users', 'booking', 'reports', 'classes', 'middleware', 'includes', 'technicians', 'services', 'notifications', 'public', 'database', 'config', 'api/_bootstrap.php', 'api/auth.php', 'api/bookings.php', 'api/tracking.php', 'chat', 'customer/dashboard.php', 'customer/bookings.php', 'customer/chat.php', 'customer/complaints.php', 'customer/reviews.php', 'customer/tracking.php', 'customer/addresses.php', 'customer/booking-details.php', 'customer/dashboard.php', 'technician/dashboard.php', 'technician/registration.php'] as $old) {
    if (file_exists(BJ_ROOT . '/' . $old)) {
        $oldFiles[] = $old;
    }
}

if (is_file($lock)) {
    http_response_code(403);
    $error = 'BulaoJi pehle se install hai. Dobara install karne ke liye storage/installed.lock delete karein (sirf agar aap owner hain).';
} else {
    try {
        db();
        bj_auto_migrate(true);
        $hasAdmin = (bool)q_val("SELECT COUNT(*) FROM users WHERE role = 'admin'");
        if (is_post()) {
            csrf_check();
            if (!$hasAdmin) {
                $name = mb_substr(input('name'), 0, 120);
                $phone = normalize_phone(input('phone'));
                $pw = (string)($_POST['password'] ?? '');
                if (mb_strlen($name) < 2 || !valid_phone($phone)) {
                    throw new RuntimeException('Admin ka naam aur sahi phone (03XXXXXXXXX) likhein.');
                }
                if ($p = password_problem($pw)) {
                    throw new RuntimeException($p);
                }
                if ($pw === 'admin123') {
                    throw new RuntimeException('Mazboot password rakhein.');
                }
                q("INSERT INTO users (name, phone, email, password, role, status) VALUES (?, ?, ?, ?, 'admin', 'active')", [$name, $phone, input('email') ?: null, password_hash($pw, PASSWORD_DEFAULT)]);
            }
            if (!@file_put_contents($lock, date('c'))) {
                throw new RuntimeException('storage/ folder writable nahi hai. Permission 755 karein.');
            }
            $done = true;
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $hasAdmin = $hasAdmin ?? false;
    }
}
bj_head('Install');
?>
<body class="min-h-screen bg-slate-100 px-4 py-12">
<main class="mx-auto max-w-lg rounded-3xl bg-white p-8 shadow-xl">
  <?= bj_logo('text-2xl') ?>
  <h1 class="mt-6 text-2xl font-extrabold text-ink">Installer</h1>
  <?php if ($oldFiles): ?>
    <div class="mt-4 rounded-2xl bg-rose-50 p-4 text-sm text-rose-800"><p class="font-extrabold">⚠ Purane (v1) files abhi bhi server par hain. Inhein delete karein, in mein login check nahi hai:</p><p class="mt-2 font-mono text-xs"><?= e(implode(', ', $oldFiles)) ?></p></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <p class="mt-4 rounded-2xl bg-rose-50 p-4 text-sm font-semibold text-rose-700"><?= e($error) ?></p>
    <p class="mt-3 text-sm text-slate-500">Database settings: <code>core/config.local.php</code> (copy <code>core/config.example.php</code>).</p>
  <?php elseif ($done): ?>
    <p class="mt-4 rounded-2xl bg-emerald-50 p-4 font-semibold text-emerald-700">✓ Installation mukammal! Database tayyar hai.</p>
    <p class="mt-3 text-sm text-slate-600">Ab <b>install.php delete</b> kar dein (lock file ban chuki hai, phir bhi). Phir login karein aur Admin &gt; Settings mein commission, fee accounts aur contact details bharein.</p>
    <a class="btn btn-primary mt-6 w-full" href="<?= e(url('login.php')) ?>">Login</a>
  <?php else: ?>
    <ul class="mt-4 space-y-2 text-sm">
      <li class="text-emerald-700">✓ Database connected (<?= e(config('db_name')) ?>)</li>
      <li class="text-emerald-700">✓ Tables ready (schema v<?= BJ_SCHEMA_VERSION ?>, purana data mehfooz)</li>
      <li class="<?= $writable ? 'text-emerald-700' : 'text-rose-700' ?>"><?= $writable ? '✓' : '✗' ?> storage/ aur uploads/ writable</li>
      <li class="<?= strpos(BASE_URL, 'https://') === 0 ? 'text-emerald-700' : 'text-amber-700' ?>"><?= strpos(BASE_URL, 'https://') === 0 ? '✓ HTTPS' : '! HTTPS nahi: live location aur calls ke liye SSL lagayein' ?></li>
    </ul>
    <form method="post" class="mt-6 space-y-4">
      <?= csrf_field() ?>
      <?php if (!$hasAdmin): ?>
        <p class="font-extrabold text-ink">Pehla admin account</p>
        <input class="field" name="name" placeholder="Admin ka naam" required>
        <input class="field" name="phone" placeholder="Phone 03XXXXXXXXX (login ke liye)" required>
        <input class="field" type="email" name="email" placeholder="Email (optional)">
        <input class="field" type="password" name="password" placeholder="Mazboot password" minlength="6" required>
      <?php else: ?>
        <p class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">Purana admin account mil gaya (upgrade). Agar abhi bhi <b>admin123</b> password hai to login ke baad aap se badalwaya jayega.</p>
      <?php endif; ?>
      <button class="btn btn-primary w-full"><?= $hasAdmin ? 'Upgrade mukammal karein' : 'Install karein' ?></button>
    </form>
  <?php endif; ?>
</main>
</body></html>
