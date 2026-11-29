<?php
/**
 * Admin secret door.
 * Only reachable at  https://<site>/admin-gate.php?__gate=<your-secret-slug>
 * (or a pretty URL if you add the optional .htaccess rewrite). Both the slug and the security
 * code are set by YOU in core/config.local.php — see docs/KEYS.md / the install notes.
 *
 * Flow:  secret link  ->  security code  ->  admin phone + password  ->  admin panel.
 * 3 wrong attempts (code or login) from one IP  =>  that IP is locked for 24 hours.
 */
require_once __DIR__ . '/core/bootstrap.php';

/* 1) Door must be enabled and reached with the correct secret slug, else the page does not exist. */
$slug = (string)config('admin_gate_slug', '');
$given = (string)($_GET['__gate'] ?? $_POST['__gate'] ?? '');
$doorOk = !empty($_SESSION['admin_gate_door']) || ($slug !== '' && hash_equals($slug, $given));
if (!admin_gate_enabled() || !$doorOk) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 Not Found</title><div style="font-family:system-ui;max-width:420px;margin:18vh auto;text-align:center"><h1 style="font-size:64px;margin:0">404</h1><p>The page you are looking for was not found.</p></div>');
}
$_SESSION['admin_gate_door'] = true;

/* Already through the gate and logged in? Go straight to the panel. */
if (!empty($_SESSION['admin_gate_ok']) && ($me = auth()) && $me['type'] === 'admin') {
    redirect('admin/index.php');
}

$locked = admin_gate_locked();
$error = '';
$step = empty($_SESSION['admin_gate_code_ok']) ? 'code' : 'login';

if (is_post() && !$locked) {
    csrf_check();
    $action = input('action');

    if ($action === 'code') {
        if (hash_equals((string)config('admin_gate_code', ''), (string)($_POST['code'] ?? ''))) {
            $_SESSION['admin_gate_code_ok'] = true;
            $step = 'login';
        } else {
            admin_gate_failed();
            $locked = admin_gate_locked();
            $error = 'Security code ghalat hai.';
        }
    } elseif ($action === 'login' && !empty($_SESSION['admin_gate_code_ok'])) {
        $phone = normalize_phone(input('phone'));
        $password = (string)($_POST['password'] ?? '');
        $u = q_one("SELECT * FROM users WHERE phone = ? AND role = 'admin'", [$phone]);
        if ($u && $u['status'] === 'active' && check_password($password, (string)$u['password'], 'users', (int)$u['id'])) {
            admin_gate_cleared();
            login_as('admin', (int)$u['id'], $u['name']);
            $_SESSION['admin_gate_ok'] = time();
            $_SESSION['admin_gate_door'] = true;
            if ($password === 'admin123') {
                $_SESSION['must_change_password'] = true;
            }
            redirect('admin/index.php');
        }
        admin_gate_failed();
        $locked = admin_gate_locked();
        $error = 'Login details ghalat hain.';
    }
}

bj_head('Secure Access');
?>
<body class="min-h-[100dvh] bg-ink text-slate-800 antialiased">
<div class="mx-auto flex min-h-[100dvh] max-w-[440px] flex-col justify-center px-6 py-10">
  <div class="rounded-3xl bg-white p-8 shadow-2xl">
    <div class="mb-6 grid h-12 w-12 place-items-center rounded-2xl bg-ink text-white"><i class="fa-solid fa-shield-halved"></i></div>
    <h1 class="text-2xl font-extrabold text-ink">Secure access</h1>
    <?php if ($locked): ?>
      <p class="mt-6 rounded-2xl bg-rose-50 px-4 py-4 text-sm font-bold text-rose-700"><i class="fa-solid fa-lock mr-1"></i> Bahut zyada ghalat koshishein. Ye access 24 ghante ke liye band kar diya gaya hai.</p>
    <?php else: ?>
      <p class="mt-1 text-sm text-slate-500"><?= $step === 'code' ? 'Pehle security code likhein.' : 'Ab apni admin login details likhein.' ?></p>
      <?php if ($error): ?><div class="mt-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i><?= e($error) ?></div><?php endif; ?>
      <?php if ($step === 'code'): ?>
      <form method="post" class="mt-6 space-y-4" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="__gate" value="<?= e($given) ?>">
        <input type="hidden" name="action" value="code">
        <div><label class="label" for="code">Security code</label><input id="code" class="field" type="password" name="code" autocomplete="off" required autofocus></div>
        <button class="btn btn-primary w-full text-lg">Aage barhein <i class="fa-solid fa-arrow-right"></i></button>
      </form>
      <?php else: ?>
      <form method="post" class="mt-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="__gate" value="<?= e($given) ?>">
        <input type="hidden" name="action" value="login">
        <div><label class="label" for="phone">Admin mobile number</label><input id="phone" class="field" name="phone" inputmode="tel" autocomplete="off" placeholder="03XXXXXXXXX" required autofocus></div>
        <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" autocomplete="off" placeholder="••••••" required></div>
        <button class="btn btn-primary w-full text-lg">Login <i class="fa-solid fa-arrow-right"></i></button>
      </form>
      <?php endif; ?>
      <p class="mt-6 text-center text-xs text-slate-400">3 ghalat koshishon ke baad 24 ghante ke liye block.</p>
    <?php endif; ?>
  </div>
</div>
</body></html>
