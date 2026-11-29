<?php
/** Technician (partner) sign-up with CNIC + documents. Admin verifies, then an email is sent. */
require_once __DIR__ . '/../core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
$cats = q("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$errors = [];
$v = ['name' => '', 'phone' => '', 'email' => '', 'cnic' => '', 'city' => '', 'experience' => '', 'category_id' => 0, 'ref' => strtoupper(preg_replace('/[^A-Za-z0-9]/', '', input('ref')))];
$needOtp = setting('otp_signup_required', '0') === '1' && otp_channels('signup:technician');
if (is_post()) {
    csrf_check();
    foreach (['name', 'email', 'cnic', 'city', 'experience'] as $k) {
        $v[$k] = mb_substr(input($k), 0, 150);
    }
    $v['phone'] = normalize_phone(input('phone'));
    $v['email'] = strtolower($v['email']);
    $v['category_id'] = input_int('category_id');
    $v['cnic'] = preg_replace('/\D/', '', $v['cnic']);
    $password = (string)($_POST['password'] ?? '');
    if (mb_strlen($v['name']) < 3) $errors[] = 'Enter your full name as on your CNIC.';
    if (!valid_phone($v['phone'])) $errors[] = 'Enter a valid mobile number (03XXXXXXXXX).';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email (the verification email will come here).';
    if (strlen($v['cnic']) !== 13) $errors[] = 'CNIC must be 13 digits.';
    if (!q_val("SELECT id FROM categories WHERE id = ? AND status = 'active'", [$v['category_id']])) $errors[] = 'Choose your service.';
    if ($p = password_problem($password)) $errors[] = $p;
    if (!$errors && q_val('SELECT id FROM technicians WHERE phone = ?', [$v['phone']])) $errors[] = 'This number is already registered. Please log in.';
    if (!$errors && q_val('SELECT id FROM technicians WHERE cnic = ?', [$v['cnic']])) $errors[] = 'An account with this CNIC already exists.';
    $refBy = $v['ref'] !== '' ? referral_lookup('technicians', $v['ref']) : null;
    if (!$errors && $v['ref'] !== '' && !$refBy) $errors[] = 'Referral code is not valid (you can leave it empty).';
    if (!$errors && $needOtp && !otp_verify($v['phone'], 'signup:technician', input('otp'))) $errors[] = 'The phone code is wrong.';
    foreach (['cnic_front' => 'CNIC front', 'cnic_back' => 'CNIC back', 'selfie' => 'Selfie'] as $f => $label) {
        if (empty($_FILES[$f]['name'])) {
            $errors[] = $label . ' photo is required.';
        }
    }
    if (!$errors) {
        $saved = [];
        try {
            foreach (['cnic_front', 'cnic_back', 'selfie', 'certificate'] as $f) {
                $path = save_upload($f, 'private/docs', BJ_DOC_TYPES, 6);
                if ($path) {
                    $saved[$f] = $path;
                }
            }
        } catch (RuntimeException $e) {
            foreach ($saved as $p) {
                delete_upload($p);
            }
            $errors[] = $e->getMessage();
        }
        if (!$errors) {
            q("INSERT INTO technicians (name, phone, email, password, category_id, cnic, city, experience, status, avatar) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NULL)", [
                $v['name'], $v['phone'], $v['email'], password_hash($password, PASSWORD_DEFAULT), $v['category_id'], $v['cnic'], $v['city'], $v['experience'],
            ]);
            $tid = (int)db()->lastInsertId();
            q('UPDATE technicians SET referred_by = ? WHERE id = ?', [$refBy, $tid]);
            ensure_referral_code('technician', $tid);
            foreach ($saved as $type => $path) {
                q('INSERT INTO technician_documents (technician_id, doc_type, file_path) VALUES (?, ?, ?)', [$tid, $type, $path]);
            }
            notify_admins('New technician', $v['name'] . ' registered with documents. Please verify.', 'admin/technician.php?id=' . $tid);
            send_mail($v['email'], 'BulaoJi: application received', '<p>Assalam o Alaikum ' . e($v['name']) . ',</p><p>We have received your BulaoJi partner application. Our team will check your documents within 24 hours and let you know by email.</p>');
            login_as('technician', $tid, $v['name']);
            redirect('technician/index.php');
        }
    }
}
bj_head('Technician registration');
?>
<body class="bg-slate-100 text-slate-800 antialiased">
<div class="mx-auto min-h-[100dvh] max-w-[480px] bg-slate-50">
  <div class="bg-ink px-6 pb-14 pt-8 text-white">
    <a href="<?= e(url('login.php?as=technician')) ?>" class="grid h-10 w-10 place-items-center rounded-full bg-white/10" aria-label="Back"><i class="fa-solid fa-arrow-left"></i></a>
    <h1 class="mt-6 text-3xl font-extrabold">Become a BulaoJi Partner</h1>
    <p class="mt-2 text-slate-300">Work on your own time, earn daily. You will get an email when your documents are verified.</p>
  </div>
  <form method="post" enctype="multipart/form-data" class="-mt-8 space-y-5 rounded-t-[2rem] bg-slate-50 px-5 pb-12 pt-6">
    <?= csrf_field() ?>
    <?php foreach ($errors as $er): ?><div class="rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><?= e($er) ?></div><?php endforeach; ?>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">1</span>Your details</p>
      <div><label class="label">Full name (as on CNIC)</label><input class="field" name="name" value="<?= e($v['name']) ?>" required></div>
      <div><label class="label">Mobile number</label><input class="field" name="phone" inputmode="tel" placeholder="03XXXXXXXXX" value="<?= e($v['phone']) ?>" required></div>
      <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($v['email']) ?>" placeholder="the verification email will come here" required></div>
      <div><label class="label">Password</label><input class="field" type="password" name="password" minlength="6" required></div>
      <?php if ($needOtp): ?>
      <div><label class="label">Phone verify code</label><div class="flex gap-2"><input class="field text-center tracking-[.4em]" name="otp" inputmode="numeric" maxlength="6" required><button type="button" id="otpSend" class="btn btn-dark whitespace-nowrap !px-4">Send code</button></div><p id="otpMsg" class="mt-1 text-xs font-bold text-slate-500"></p></div>
      <?php endif; ?>
      <?php if (setting('referral_enabled', '1') === '1'): ?>
      <div><label class="label">Referral code (optional)</label><input class="field uppercase" name="ref" value="<?= e($v['ref']) ?>" maxlength="20" placeholder="Code of a technician friend"></div>
      <?php endif; ?>
    </div>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">2</span>Work</p>
      <div><label class="label">Your service</label>
        <select class="field" name="category_id" required><option value="">Choose…</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label">City</label><input class="field" name="city" value="<?= e($v['city']) ?>" placeholder="Karachi"></div>
        <div><label class="label">Tajurba</label><input class="field" name="experience" value="<?= e($v['experience']) ?>" placeholder="5 years"></div>
      </div>
    </div>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">3</span>Documents</p>
      <div><label class="label">CNIC number</label><input class="field" name="cnic" inputmode="numeric" placeholder="42101-1234567-1" value="<?= e($v['cnic']) ?>" required></div>
      <?php foreach (['cnic_front' => ['CNIC front photo', true], 'cnic_back' => ['CNIC back photo', true], 'selfie' => ['Selfie (face clearly visible)', true], 'certificate' => ['Certificate / license (optional)', false]] as $f => [$label, $req]): ?>
        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-slate-300 bg-white px-4 py-4">
          <span class="grid h-11 w-11 place-items-center rounded-xl bg-slate-100 text-ink"><i class="fa-solid <?= $f === 'selfie' ? 'fa-camera' : 'fa-id-card' ?>"></i></span>
          <span class="flex-1"><span class="block text-sm font-bold text-ink"><?= e($label) ?></span><span class="fname block text-xs text-slate-400">JPG, PNG or PDF · max 6 MB</span></span>
          <i class="fa-solid fa-upload text-slate-400"></i>
          <input type="file" name="<?= $f ?>" accept="image/*,application/pdf" class="hidden" <?= $req ? 'required' : '' ?> <?= $f === 'selfie' ? 'capture="user"' : '' ?> onchange="this.parentNode.querySelector('.fname').textContent=this.files[0]?'✓ '+this.files[0].name:''">
        </label>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-primary w-full text-lg">Send application <i class="fa-solid fa-paper-plane"></i></button>
    <p class="text-center text-xs text-slate-400">After approval, on every completed order <?= e(setting('commission_percent', 10)) ?>% platform fee will have to be paid every night.</p>
  </form>
</div>
<?php if ($needOtp): ?>
<script>
document.getElementById('otpSend').onclick = function () {
  var b = this, m = document.getElementById('otpMsg'), fd = new FormData();
  fd.append('action', 'send'); fd.append('purpose', 'signup'); fd.append('as', 'technician'); fd.append('phone', document.querySelector('input[name=phone]').value);
  b.disabled = true;
  fetch(<?= json_encode(url('api/otp.php')) ?>, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': <?= json_encode(csrf_token()) ?> } })
    .then(function (r) { return r.json(); }).catch(function () { return { ok: false, error: 'Check your internet.' }; })
    .then(function (r) { b.disabled = false; m.className = 'mt-1 text-xs font-bold ' + (r.ok ? 'text-emerald-600' : 'text-rose-600'); m.textContent = r.ok ? r.message + (r.test_code ? ' ' + r.test_code : '') : r.error; });
};
</script>
<?php endif; ?>
</body></html>
