<?php
/** Technician (partner) sign-up with CNIC + documents. Admin verifies, then an email is sent. */
require_once __DIR__ . '/../core/bootstrap.php';
if ($me = auth()) {
    redirect(home_for($me['type']));
}
$cats = q("SELECT id, name FROM categories WHERE status = 'active' ORDER BY sort_order, name")->fetchAll();
$errors = [];
$v = ['name' => '', 'phone' => '', 'email' => '', 'cnic' => '', 'city' => '', 'experience' => '', 'category_id' => 0];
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
    if (mb_strlen($v['name']) < 3) $errors[] = 'CNIC wala poora naam likhein.';
    if (!valid_phone($v['phone'])) $errors[] = 'Sahi mobile number likhein (03XXXXXXXXX).';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Sahi email likhein (verification email isi par aayegi).';
    if (strlen($v['cnic']) !== 13) $errors[] = 'CNIC 13 digits ka hona chahiye.';
    if (!q_val("SELECT id FROM categories WHERE id = ? AND status = 'active'", [$v['category_id']])) $errors[] = 'Apni service chunein.';
    if ($p = password_problem($password)) $errors[] = $p;
    if (!$errors && q_val('SELECT id FROM technicians WHERE phone = ?', [$v['phone']])) $errors[] = 'Ye number pehle se registered hai. Login karein.';
    if (!$errors && q_val('SELECT id FROM technicians WHERE cnic = ?', [$v['cnic']])) $errors[] = 'Is CNIC se pehle hi account bana hua hai.';
    foreach (['cnic_front' => 'CNIC front', 'cnic_back' => 'CNIC back', 'selfie' => 'Selfie'] as $f => $label) {
        if (empty($_FILES[$f]['name'])) {
            $errors[] = $label . ' ki photo zaroori hai.';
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
            foreach ($saved as $type => $path) {
                q('INSERT INTO technician_documents (technician_id, doc_type, file_path) VALUES (?, ?, ?)', [$tid, $type, $path]);
            }
            notify_admins('Naya technician', $v['name'] . ' ne documents ke saath register kiya. Verify karein.', 'admin/technician.php?id=' . $tid);
            send_mail($v['email'], 'BulaoJi: application mil gayi', '<p>Assalam o Alaikum ' . e($v['name']) . ',</p><p>Aap ki BulaoJi partner application mil gayi hai. Hamari team aap ke documents 24 ghante mein check karegi aur aap ko email par bata diya jayega.</p>');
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
    <h1 class="mt-6 text-3xl font-extrabold">BulaoJi Partner banein</h1>
    <p class="mt-2 text-slate-300">Apne waqt par kaam, rozana kamai. Documents verify hone par email aayegi.</p>
  </div>
  <form method="post" enctype="multipart/form-data" class="-mt-8 space-y-5 rounded-t-[2rem] bg-slate-50 px-5 pb-12 pt-6">
    <?= csrf_field() ?>
    <?php foreach ($errors as $er): ?><div class="rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><?= e($er) ?></div><?php endforeach; ?>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">1</span>Aap ki maloomat</p>
      <div><label class="label">Poora naam (CNIC wala)</label><input class="field" name="name" value="<?= e($v['name']) ?>" required></div>
      <div><label class="label">Mobile number</label><input class="field" name="phone" inputmode="tel" placeholder="03XXXXXXXXX" value="<?= e($v['phone']) ?>" required></div>
      <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($v['email']) ?>" placeholder="verification email yahan aayegi" required></div>
      <div><label class="label">Password</label><input class="field" type="password" name="password" minlength="6" required></div>
    </div>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">2</span>Kaam</p>
      <div><label class="label">Aap ki service</label>
        <select class="field" name="category_id" required><option value="">Chunein…</option>
          <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $v['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Shehar</label><input class="field" name="city" value="<?= e($v['city']) ?>" placeholder="Karachi"></div>
        <div><label class="label">Tajurba</label><input class="field" name="experience" value="<?= e($v['experience']) ?>" placeholder="5 saal"></div>
      </div>
    </div>
    <div class="card space-y-4 p-5">
      <p class="font-extrabold text-ink"><span class="mr-2 inline-grid h-6 w-6 place-items-center rounded-full bg-brand-400 text-xs">3</span>Documents</p>
      <div><label class="label">CNIC number</label><input class="field" name="cnic" inputmode="numeric" placeholder="42101-1234567-1" value="<?= e($v['cnic']) ?>" required></div>
      <?php foreach (['cnic_front' => ['CNIC front photo', true], 'cnic_back' => ['CNIC back photo', true], 'selfie' => ['Selfie (chehra saaf ho)', true], 'certificate' => ['Certificate / license (optional)', false]] as $f => [$label, $req]): ?>
        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-[1.5px] border-dashed border-slate-300 bg-white px-4 py-4">
          <span class="grid h-11 w-11 place-items-center rounded-xl bg-slate-100 text-ink"><i class="fa-solid <?= $f === 'selfie' ? 'fa-camera' : 'fa-id-card' ?>"></i></span>
          <span class="flex-1"><span class="block text-sm font-bold text-ink"><?= e($label) ?></span><span class="fname block text-xs text-slate-400">JPG, PNG ya PDF · max 6 MB</span></span>
          <i class="fa-solid fa-upload text-slate-400"></i>
          <input type="file" name="<?= $f ?>" accept="image/*,application/pdf" class="hidden" <?= $req ? 'required' : '' ?> <?= $f === 'selfie' ? 'capture="user"' : '' ?> onchange="this.parentNode.querySelector('.fname').textContent=this.files[0]?'✓ '+this.files[0].name:''">
        </label>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-primary w-full text-lg">Application bhejein <i class="fa-solid fa-paper-plane"></i></button>
    <p class="text-center text-xs text-slate-400">Approve hone ke baad har mukammal order par <?= e(setting('commission_percent', 10)) ?>% platform fee rozana raat ada karni hogi.</p>
  </form>
</div>
</body></html>
