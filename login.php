<?php
require_once __DIR__ . '/core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
$tab = input('as') === 'technician' ? 'technician' : 'customer';
$error = '';
$phone = '';

if (is_post()) {
    csrf_check();
    $tab = input('as') === 'technician' ? 'technician' : 'customer';
    $phone = normalize_phone(input('phone'));
    $password = (string)($_POST['password'] ?? '');
    $key = $tab . ':' . $phone;
    if (login_blocked($key)) {
        $error = 'Bahut zyada ghalat koshishein. 15 minute baad try karein.';
    } elseif ($tab === 'customer') {
        $u = q_one('SELECT * FROM users WHERE phone = ?', [$phone]);
        if ($u && check_password($password, (string)$u['password'], 'users', (int)$u['id'])) {
            if ($u['status'] !== 'active') {
                $error = 'Aap ka account block hai. Support se rabta karein.';
            } else {
                login_cleared($key);
                login_as($u['role'] === 'admin' ? 'admin' : 'customer', (int)$u['id'], $u['name']);
                if ($u['role'] === 'admin' && $password === 'admin123') {
                    $_SESSION['must_change_password'] = true;
                }
                $next = $_SESSION['after_login'] ?? '';
                unset($_SESSION['after_login']);
                if (is_string($next) && $next !== '' && $next[0] === '/' && strpos($next, '//') !== 0 && strpos($next, '/api/') === false) {
                    header('Location: ' . $next);
                    exit;
                }
                redirect(home_for($u['role'] === 'admin' ? 'admin' : 'customer'));
            }
        } else {
            login_failed($key);
            $error = 'Phone number ya password ghalat hai.';
        }
    } else {
        $t = q_one('SELECT * FROM technicians WHERE phone = ?', [$phone]);
        if ($t && check_password($password, (string)$t['password'], 'technicians', (int)$t['id'])) {
            if ($t['status'] === 'blocked') {
                $error = 'Aap ka partner account band kar diya gaya hai. Support se rabta karein.';
            } else {
                login_cleared($key);
                login_as('technician', (int)$t['id'], $t['name']);
                redirect('technician/index.php');
            }
        } else {
            login_failed($key);
            $error = 'Phone number ya password ghalat hai.';
        }
    }
}
bj_head('Login');
?>
<body class="min-h-[100dvh] bg-ink text-slate-800 antialiased">
<div class="mx-auto flex min-h-[100dvh] max-w-[480px] flex-col">
  <div class="relative px-6 pb-16 pt-10 text-white">
    <a href="<?= e(url('index.php')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <div class="mt-8"><?= bj_logo('text-3xl', true) ?></div>
    <h1 class="mt-6 text-3xl font-extrabold leading-tight">Khush aamdeed! 👋</h1>
    <p class="mt-2 text-slate-300">Apne phone number se login karein.</p>
  </div>
  <div class="-mt-8 flex-1 rounded-t-[2rem] bg-white px-6 pb-10 pt-6">
    <div class="mb-6 grid grid-cols-2 rounded-2xl bg-slate-100 p-1">
      <a href="?as=customer" class="rounded-xl py-3 text-center text-sm font-extrabold <?= $tab === 'customer' ? 'bg-white text-ink shadow' : 'text-slate-500' ?>"><i class="fa-solid fa-user mr-1"></i> Customer</a>
      <a href="?as=technician" class="rounded-xl py-3 text-center text-sm font-extrabold <?= $tab === 'technician' ? 'bg-white text-ink shadow' : 'text-slate-500' ?>"><i class="fa-solid fa-screwdriver-wrench mr-1"></i> Technician</a>
    </div>
    <?php bj_flashes(); ?>
    <?php if ($error): ?><div class="mb-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i><?= e($error) ?></div><?php endif; ?>
    <?php if (input('registered')): ?><div class="mb-4 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700">Account ban gaya! Ab login karein.</div><?php endif; ?>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="as" value="<?= e($tab) ?>">
      <div><label class="label" for="phone">Mobile number</label><input id="phone" class="field" name="phone" inputmode="tel" autocomplete="tel" placeholder="03XX XXXXXXX" value="<?= e($phone) ?>" required></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" autocomplete="current-password" placeholder="••••••" required></div>
      <button class="btn btn-primary w-full text-lg">Login <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-6 text-center text-sm text-slate-500">
      <?php if ($tab === 'technician'): ?>
        Naye partner hain? <a class="font-extrabold text-ink underline" href="<?= e(url('technician/register.php')) ?>">Technician register karein</a>
      <?php else: ?>
        Account nahi hai? <a class="font-extrabold text-ink underline" href="<?= e(url('register.php')) ?>">Sign up karein</a>
      <?php endif; ?>
    </p>
    <p class="mt-3 text-center text-xs text-slate-400">Password bhool gaye? Support: <?= e(setting('contact_phone')) ?></p>
  </div>
</div>
</body></html>
