<?php
require_once __DIR__ . '/core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
$tab = input('as') === 'technician' ? 'technician' : 'customer';
if ($tab === 'technician' && !is_post() && !web_login_allowed('technician')) {
    web_login_blocked_page('technician');
    exit;
}
$error = '';
$phone = '';

if (is_post()) {
    csrf_check();
    $tab = input('as') === 'technician' ? 'technician' : 'customer';
    $phone = normalize_phone(input('phone'));
    $password = (string)($_POST['password'] ?? '');
    $key = $tab . ':' . $phone;
    if (login_blocked($key)) {
        $error = 'Too many wrong attempts. Try again after 15 minutes.';
    } elseif ($tab === 'customer') {
        $u = q_one('SELECT * FROM users WHERE phone = ?', [$phone]);
        if ($u && check_password($password, (string)$u['password'], 'users', (int)$u['id'])) {
            if ($u['status'] !== 'active') {
                $error = 'Your account is blocked. Please contact support.';
            } elseif ($u['role'] === 'admin' && admin_gate_enabled()) {
                // Admins may only sign in through the secret door when the gate is enabled.
                login_failed($key);
                $error = 'Phone number or password is wrong.';
            } elseif ($u['role'] !== 'admin' && !web_login_allowed('customer')) {
                $error = 'Customers can log in only from the BulaoJi app.';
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
            $error = 'Phone number or password is wrong.';
        }
    } else {
        $t = q_one('SELECT * FROM technicians WHERE phone = ?', [$phone]);
        if ($t && check_password($password, (string)$t['password'], 'technicians', (int)$t['id'])) {
            if ($t['status'] === 'blocked') {
                $error = 'Your partner account has been disabled. Please contact support.';
            } elseif (!web_login_allowed('technician')) {
                $error = 'Technicians can log in only from the BulaoJi Partner app.';
            } else {
                login_cleared($key);
                login_as('technician', (int)$t['id'], $t['name']);
                redirect('technician/index.php');
            }
        } else {
            login_failed($key);
            $error = 'Phone number or password is wrong.';
        }
    }
}
$otpOn = otp_login_on() && otp_channels('login');
bj_head('Login');
?>
<body class="min-h-[100dvh] bg-ink text-slate-800 antialiased">
<div class="mx-auto flex min-h-[100dvh] max-w-[480px] flex-col">
  <div class="relative px-6 pb-16 pt-10 text-white">
    <a href="<?= e(url('index.php')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <div class="mt-8"><?= bj_logo('text-3xl', true) ?></div>
    <h1 class="mt-6 text-3xl font-extrabold leading-tight">Welcome! 👋</h1>
    <p class="mt-2 text-slate-300">Log in with your phone number.</p>
  </div>
  <div class="-mt-8 flex-1 rounded-t-[2rem] bg-white px-6 pb-10 pt-6">
    <div class="mb-6 grid grid-cols-2 rounded-2xl bg-slate-100 p-1">
      <a href="?as=customer" class="rounded-xl py-3 text-center text-sm font-extrabold <?= $tab === 'customer' ? 'bg-white text-ink shadow' : 'text-slate-500' ?>"><i class="fa-solid fa-user mr-1"></i> Customer</a>
      <a href="?as=technician" class="rounded-xl py-3 text-center text-sm font-extrabold <?= $tab === 'technician' ? 'bg-white text-ink shadow' : 'text-slate-500' ?>"><i class="fa-solid fa-screwdriver-wrench mr-1"></i> Technician</a>
    </div>
    <?php bj_flashes(); ?>
    <?php if ($error): ?><div class="mb-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i><?= e($error) ?></div><?php endif; ?>
    <?php if (input('registered')): ?><div class="mb-4 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700">Account created! Now log in.</div><?php endif; ?>
    <?php if ($otpOn): ?>
    <div class="mb-4 grid grid-cols-2 gap-2 text-sm font-extrabold">
      <button type="button" id="mPw" class="rounded-xl border-2 border-ink py-2 text-ink" onclick="loginMode('pw')"><i class="fa-solid fa-key"></i> Password</button>
      <button type="button" id="mOtp" class="rounded-xl border-2 border-slate-200 py-2 text-slate-500" onclick="loginMode('otp')"><i class="fa-solid fa-comment-sms"></i> OTP code</button>
    </div>
    <div id="otpBox" class="hidden space-y-4">
      <div><label class="label" for="ophone">Mobile number</label><input id="ophone" class="field" inputmode="tel" autocomplete="tel" placeholder="03XX XXXXXXX"></div>
      <?php if (count(otp_channels('login')) > 1): ?><div class="grid grid-cols-2 gap-2 text-sm font-bold"><label class="flex items-center gap-2 rounded-xl border px-3 py-2"><input type="radio" name="och" value="sms" checked> SMS</label><label class="flex items-center gap-2 rounded-xl border px-3 py-2"><input type="radio" name="och" value="whatsapp"> WhatsApp</label></div><?php endif; ?>
      <button type="button" id="otpSend" class="btn btn-dark w-full">Send code</button>
      <div id="otpStep2" class="hidden space-y-4">
        <p id="otpMsg" class="rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700"></p>
        <div><label class="label" for="ocode">6 digit code</label><input id="ocode" class="field text-center text-2xl tracking-[.5em]" inputmode="numeric" maxlength="6" autocomplete="one-time-code"></div>
        <button type="button" id="otpGo" class="btn btn-primary w-full text-lg">Login <i class="fa-solid fa-arrow-right"></i></button>
      </div>
    </div>
    <?php endif; ?>
    <form method="post" id="pwForm" class="space-y-4">
      <?= csrf_field() ?>
      <input type="hidden" name="as" value="<?= e($tab) ?>">
      <div><label class="label" for="phone">Mobile number</label><input id="phone" class="field" name="phone" inputmode="tel" autocomplete="tel" placeholder="03XX XXXXXXX" value="<?= e($phone) ?>" required></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" autocomplete="current-password" placeholder="••••••" required></div>
      <button class="btn btn-primary w-full text-lg">Login <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-6 text-center text-sm text-slate-500">
      <?php if ($tab === 'technician'): ?>
        New partner? <a class="font-extrabold text-ink underline" href="<?= e(url('technician/register.php')) ?>">Register as technician</a>
      <?php else: ?>
        Don’t have an account? <a class="font-extrabold text-ink underline" href="<?= e(url('register.php')) ?>">Sign up</a>
      <?php endif; ?>
    </p>
    <p class="mt-3 text-center text-xs text-slate-400"><?= $otpOn ? 'Forgot password? Log in with an "OTP code".' : 'Forgot password? Support: ' . e(setting('contact_phone')) ?></p>
  </div>
</div>
<?php if ($otpOn): ?>
<script>
window.BJ_CFG = { base: <?= json_encode(BASE_URL) ?>, csrf: <?= json_encode(csrf_token()) ?> };
function loginMode(m) {
  document.getElementById('otpBox').classList.toggle('hidden', m !== 'otp');
  document.getElementById('pwForm').classList.toggle('hidden', m === 'otp');
  document.getElementById('mOtp').className = 'rounded-xl border-2 py-2 ' + (m === 'otp' ? 'border-ink text-ink' : 'border-slate-200 text-slate-500');
  document.getElementById('mPw').className = 'rounded-xl border-2 py-2 ' + (m !== 'otp' ? 'border-ink text-ink' : 'border-slate-200 text-slate-500');
}
(function () {
  var as = <?= json_encode($tab) ?>;
  function post(data) {
    var fd = new FormData(); Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch(BJ_CFG.base + 'api/otp.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': BJ_CFG.csrf } }).then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: 'Check your internet.' }; });
  }
  document.getElementById('otpSend').onclick = function () {
    var b = this, ch = document.querySelector('input[name=och]:checked');
    b.disabled = true;
    post({ action: 'send', purpose: 'login', as: as, phone: document.getElementById('ophone').value, channel: ch ? ch.value : '' }).then(function (r) {
      b.disabled = false;
      var m = document.getElementById('otpMsg');
      document.getElementById('otpStep2').classList.remove('hidden');
      m.className = 'rounded-2xl px-4 py-3 text-sm font-bold ' + (r.ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700');
      if (!r.ok) { m.textContent = r.error; return; }
      m.textContent = r.message + (r.test_code ? ' ' + r.test_code : '');
      b.textContent = 'Send again';
      document.getElementById('ocode').focus();
    });
  };
  document.getElementById('otpGo').onclick = function () {
    var b = this; b.disabled = true;
    post({ action: 'login', as: as, phone: document.getElementById('ophone').value, code: document.getElementById('ocode').value }).then(function (r) {
      b.disabled = false;
      if (r.ok) { location.href = r.redirect; return; }
      var m = document.getElementById('otpMsg'); m.className = 'rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700'; m.textContent = r.error;
    });
  };
})();
</script>
<?php endif; ?>
</body></html>
