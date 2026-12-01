<?php
require_once __DIR__ . '/core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
if (!web_login_allowed('customer')) {
    web_login_blocked_page('customer');
    exit;
}
$errors = [];
$name = $phone = $email = '';
$ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('ref')));
$needOtp = setting('otp_signup_required', '0') === '1' && otp_channels('signup:customer');
if (is_post()) {
    csrf_check();
    $name = mb_substr(input('name'), 0, 120);
    $phone = normalize_phone(input('phone'));
    $email = strtolower(input('email'));
    $password = (string)($_POST['password'] ?? '');
    if (mb_strlen($name) < 2) $errors[] = 'Enter your name.';
    if (!valid_phone($phone)) $errors[] = 'Enter a valid mobile number (03XXXXXXXXX).';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email is not valid.';
    if ($p = password_problem($password)) $errors[] = $p;
    if (!$errors && q_val('SELECT id FROM users WHERE phone = ?', [$phone])) $errors[] = 'This number is already registered. Please log in.';
    if (!$errors && $email !== '' && q_val('SELECT id FROM users WHERE email = ?', [$email])) $errors[] = 'This email is already registered.';
    $refBy = $ref !== '' ? referral_lookup('users', $ref) : null;
    if (!$errors && $ref !== '' && !$refBy) $errors[] = 'Referral code is not valid (you can leave it empty).';
    if (!$errors && $needOtp && !otp_verify($phone, 'signup:customer', input('otp'))) $errors[] = 'The phone code is wrong. Tap "Send code" and enter the code from SMS / WhatsApp.';
    if (!$errors) {
        q("INSERT INTO users (name, email, phone, password, role, status, referred_by, phone_verified_at) VALUES (?, ?, ?, ?, 'customer', 'active', ?, ?)", [
            $name, $email !== '' ? $email : null, $phone, password_hash($password, PASSWORD_DEFAULT), $refBy, $needOtp ? date('Y-m-d H:i:s') : null,
        ]);
        $uid = (int)db()->lastInsertId();
        ensure_referral_code('customer', $uid);
        av_on_account('customer', $uid, bj_is_app() ? 'app' : 'website');
        login_as('customer', $uid, $name);
        flash('ok', 'Welcome ' . $name . '! Now book a service.');
        redirect('customer/index.php');
    }
}
bj_head('Sign up');
?>
<body class="min-h-[100dvh] bg-ink text-slate-800 antialiased">
<div class="mx-auto flex min-h-[100dvh] max-w-[480px] flex-col">
  <div class="px-6 pb-16 pt-10 text-white">
    <a href="<?= e(url('login.php')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <h1 class="mt-8 text-3xl font-extrabold">Create account</h1>
    <p class="mt-2 text-slate-300">Only 30 seconds. Then services in one tap.</p>
  </div>
  <div class="-mt-8 flex-1 rounded-t-[2rem] bg-white px-6 pb-10 pt-8">
    <?php foreach ($errors as $er): ?><div class="mb-3 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?>
      <div><label class="label" for="name">Full name</label><input id="name" class="field" name="name" value="<?= e($name) ?>" placeholder="Ali Raza" autocomplete="name" required></div>
      <div><label class="label" for="phone">Mobile number</label><input id="phone" class="field" name="phone" inputmode="tel" value="<?= e($phone) ?>" placeholder="03XXXXXXXXX" autocomplete="tel" required></div>
      <?php if ($needOtp): ?>
      <div><div class="flex gap-2"><input id="otp" class="field text-center tracking-[.4em]" name="otp" inputmode="numeric" maxlength="6" placeholder="Code" autocomplete="one-time-code" required><button type="button" id="otpSend" class="btn btn-dark whitespace-nowrap !px-4">Send code</button></div><p id="otpMsg" class="mt-1 text-xs font-bold text-slate-500">Send a code to verify your phone.</p></div>
      <?php endif; ?>
      <div><label class="label" for="email">Email (optional)</label><input id="email" class="field" type="email" name="email" value="<?= e($email) ?>" placeholder="ali@example.com" autocomplete="email"></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" minlength="6" placeholder="At least 6 characters" autocomplete="new-password" required></div>
      <?php if (setting('referral_enabled', '1') === '1'): ?>
      <div><label class="label" for="ref">Referral code (optional)</label><input id="ref" class="field uppercase" name="ref" value="<?= e($ref) ?>" placeholder="Friend’s code" maxlength="20"><?php if ((float)setting('referral_bonus_new', 100) > 0): ?><p class="mt-1 text-xs font-bold text-emerald-600">Use a code and get <?= money(setting('referral_bonus_new', 100)) ?> bonus</p><?php endif; ?></div>
      <?php endif; ?>
      <button class="btn btn-primary w-full text-lg">Sign up <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-5 text-center text-xs text-slate-400"><?php if (av_on()): ?>New accounts are checked automatically for duplicates; a person reviews anything unusual. <?php endif; ?>By signing up you agree to our <a class="underline" href="<?= e(url('page.php?slug=terms')) ?>">Terms</a> and <a class="underline" href="<?= e(url('page.php?slug=privacy')) ?>">Privacy Policy</a>.</p>
    <p class="mt-5 text-center text-sm text-slate-500">Already have an account? <a class="font-extrabold text-ink underline" href="<?= e(url('login.php')) ?>">Login</a></p>
  </div>
</div>
<?php if ($needOtp): ?>
<script>
document.getElementById('otpSend').onclick = function () {
  var b = this, m = document.getElementById('otpMsg'), fd = new FormData();
  fd.append('action', 'send'); fd.append('purpose', 'signup'); fd.append('as', 'customer'); fd.append('phone', document.getElementById('phone').value);
  b.disabled = true;
  fetch(<?= json_encode(url('api/otp.php')) ?>, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': <?= json_encode(csrf_token()) ?> } })
    .then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: 'Check your internet.' }; })
    .then(function (r) { b.disabled = false; m.className = 'mt-1 text-xs font-bold ' + (r.ok ? 'text-emerald-600' : 'text-rose-600'); m.textContent = r.ok ? r.message + (r.test_code ? ' ' + r.test_code : '') : r.error; if (r.ok) b.textContent = 'Again'; });
};
</script>
<?php endif; ?>
</body></html>
