<?php
require_once __DIR__ . '/core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
$errors = [];
$name = $phone = $email = '';
if (is_post()) {
    csrf_check();
    $name = mb_substr(input('name'), 0, 120);
    $phone = normalize_phone(input('phone'));
    $email = strtolower(input('email'));
    $password = (string)($_POST['password'] ?? '');
    if (mb_strlen($name) < 2) $errors[] = 'Apna naam likhein.';
    if (!valid_phone($phone)) $errors[] = 'Sahi mobile number likhein (03XXXXXXXXX).';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email sahi nahi.';
    if ($p = password_problem($password)) $errors[] = $p;
    if (!$errors && q_val('SELECT id FROM users WHERE phone = ?', [$phone])) $errors[] = 'Ye number pehle se registered hai. Login karein.';
    if (!$errors && $email !== '' && q_val('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'Ye email pehle se registered hai.';
    if (!$errors) {
        q("INSERT INTO users (name, email, phone, password, role, status) VALUES (?, ?, ?, ?, 'customer', 'active')", [
            $name, $email !== '' ? $email : null, $phone, password_hash($password, PASSWORD_DEFAULT),
        ]);
        login_as('customer', (int)db()->lastInsertId(), $name);
        flash('ok', 'Khush aamdeed ' . $name . '! Ab service mangwayein.');
        redirect('customer/index.php');
    }
}
bj_head('Sign up');
?>
<body class="min-h-[100dvh] bg-ink text-slate-800 antialiased">
<div class="mx-auto flex min-h-[100dvh] max-w-[480px] flex-col">
  <div class="px-6 pb-16 pt-10 text-white">
    <a href="<?= e(url('login.php')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <h1 class="mt-8 text-3xl font-extrabold">Account banayein</h1>
    <p class="mt-2 text-slate-300">Sirf 30 second. Phir aik tap mein service.</p>
  </div>
  <div class="-mt-8 flex-1 rounded-t-[2rem] bg-white px-6 pb-10 pt-8">
    <?php foreach ($errors as $er): ?><div class="mb-3 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <div><label class="label" for="name">Poora naam</label><input id="name" class="field" name="name" value="<?= e($name) ?>" placeholder="Ali Raza" autocomplete="name" required></div>
      <div><label class="label" for="phone">Mobile number</label><input id="phone" class="field" name="phone" inputmode="tel" value="<?= e($phone) ?>" placeholder="03XXXXXXXXX" autocomplete="tel" required></div>
      <div><label class="label" for="email">Email (optional)</label><input id="email" class="field" type="email" name="email" value="<?= e($email) ?>" placeholder="ali@example.com" autocomplete="email"></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" minlength="6" placeholder="Kam se kam 6 characters" autocomplete="new-password" required></div>
      <button class="btn btn-primary w-full text-lg">Sign up <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-5 text-center text-xs text-slate-400">Sign up kar ke aap hamari <a class="underline" href="<?= e(url('page.php?slug=terms')) ?>">Terms</a> aur <a class="underline" href="<?= e(url('page.php?slug=privacy')) ?>">Privacy Policy</a> se mutafiq hain.</p>
    <p class="mt-5 text-center text-sm text-slate-500">Pehle se account hai? <a class="font-extrabold text-ink underline" href="<?= e(url('login.php')) ?>">Login</a></p>
  </div>
</div>
</body></html>
