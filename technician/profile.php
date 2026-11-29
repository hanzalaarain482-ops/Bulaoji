<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
$t = current_technician();
if (is_post()) {
    csrf_check();
    if (input('form') === 'password') {
        $row = q_one('SELECT password FROM technicians WHERE id = ?', [$me['id']]);
        if (!check_password((string)($_POST['current'] ?? ''), (string)$row['password'], 'technicians', $me['id'])) {
            flash('error', 'Purana password ghalat hai.');
        } elseif ($p = password_problem((string)($_POST['new'] ?? ''))) {
            flash('error', $p);
        } else {
            q('UPDATE technicians SET password = ? WHERE id = ?', [password_hash((string)$_POST['new'], PASSWORD_DEFAULT), $me['id']]);
            flash('ok', 'Password badal diya gaya.');
        }
    } else {
        $email = strtolower(input('email'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Email sahi nahi.');
        } else {
            try {
                $avatar = save_upload('avatar', 'public/avatars', BJ_IMAGE_TYPES, 3);
                if ($avatar) {
                    delete_upload($t['avatar']);
                    q('UPDATE technicians SET avatar = ? WHERE id = ?', [$avatar, $me['id']]);
                }
                $ec = normalize_phone(input('emergency_contact'));
                q('UPDATE technicians SET email = ?, city = ?, experience = ?, emergency_contact = ?, payout_account = ? WHERE id = ?', [$email ?: null, mb_substr(input('city'), 0, 100), mb_substr(input('experience'), 0, 100), valid_phone($ec) ? $ec : null, mb_substr(input('payout_account'), 0, 250) ?: null, $me['id']]);
                flash('ok', 'Profile save ho gayi.');
            } catch (RuntimeException $e) {
                flash('error', $e->getMessage());
            }
        }
    }
    redirect('technician/profile.php');
}
app_header('Profile');
?>
<div class="card flex items-center gap-4 p-5">
  <?php if ($t['avatar']): ?><img src="<?= e(upload_url($t['avatar'])) ?>" alt="" class="h-16 w-16 rounded-full object-cover"><?php else: ?><span class="grid h-16 w-16 place-items-center rounded-full bg-brand-400 text-2xl font-extrabold text-ink"><?= e(mb_substr($t['name'], 0, 1)) ?></span><?php endif; ?>
  <div class="flex-1"><p class="text-xl font-extrabold text-ink"><?= e($t['name']) ?></p><p class="text-sm text-slate-500"><?= e($t['phone']) ?> · <?= e($t['category_name']) ?></p><p class="text-sm text-amber-500"><i class="fa-solid fa-star"></i> <?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . ' (' . (int)$t['rating_count'] . ')' : 'Abhi rating nahi' ?> <?= level_badge($t['level']) ?></p></div>
</div>
<?php if (setting('levels_enabled', '1') === '1'): $next = $t['level'] === 'gold' ? null : ($t['level'] === 'silver' ? ['Gold', (int)setting('level_gold_jobs', 75), setting('level_gold_rating', 4.6)] : ['Silver', (int)setting('level_silver_jobs', 20), setting('level_silver_rating', 4.2)]); ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Aap ka level: <?= level_badge($t['level']) ?></h3>
  <?php if ($next): ?>
    <p class="mt-1 text-sm text-slate-500"><?= e($next[0]) ?> ke liye: <?= $next[1] ?> jobs aur <?= e($next[2]) ?>★ rating. Abhi: <?= (int)$t['jobs_done'] ?> jobs, <?= $t['rating_count'] ? number_format((float)$t['rating'], 1) : '—' ?>★</p>
    <div class="mt-3 h-2 rounded-full bg-slate-100"><div class="h-2 rounded-full bg-brand-400" style="width: <?= min(100, (int)round((int)$t['jobs_done'] / max(1, $next[1]) * 100)) ?>%"></div></div>
  <?php else: ?><p class="mt-1 text-sm text-slate-500">Zabardast! Aap ko requests sab se pehle milti hain.</p><?php endif; ?>
  <p class="mt-3 text-xs text-slate-400">Gold ko request sab se pehle, phir Silver, phir Bronze ko jati hai.</p>
</div>
<?php endif; ?>
<?php if (setting('referral_enabled', '1') === '1'): $rc = ensure_referral_code('technician', $me['id']); ?>
<div class="card mt-4 p-5">
  <h3 class="font-extrabold text-ink">Technician dost ko bulao 🎁</h3>
  <p class="mt-1 text-sm text-slate-500">Aap ka code istemal kar ke koi technician join kare aur <?= (int)setting('tech_referral_jobs', 5) ?> jobs kare, to aap ki fee mein se <?= money(setting('tech_referral_bonus', 300)) ?> maaf.</p>
  <div class="mt-3 rounded-2xl border-2 border-dashed border-brand-400 bg-brand-50 px-4 py-3 text-center font-mono text-2xl font-extrabold tracking-widest text-ink bj-notr"><?= e($rc) ?></div>
  <a class="btn btn-green mt-3 w-full" target="_blank" rel="noopener" href="https://wa.me/?text=<?= e(rawurlencode('BulaoJi Partner banein aur rozana kamayein! Mera code ' . $rc . ' lagayein: ' . url('technician/register.php?ref=' . $rc))) ?>"><i class="fa-brands fa-whatsapp"></i> WhatsApp par bhejein</a>
</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="profile">
  <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($t['email']) ?>"></div>
  <div class="grid grid-cols-2 gap-3"><div><label class="label">Shehar</label><input class="field" name="city" value="<?= e($t['city']) ?>"></div><div><label class="label">Tajurba</label><input class="field" name="experience" value="<?= e($t['experience']) ?>"></div></div>
  <div><label class="label">Emergency contact (SOS par SMS)</label><input class="field" name="emergency_contact" inputmode="tel" value="<?= e($t['emergency_contact']) ?>" placeholder="03XXXXXXXXX"></div>
  <div><label class="label">Withdraw account (JazzCash / Easypaisa / IBAN)</label><input class="field" name="payout_account" value="<?= e($t['payout_account']) ?>" placeholder="JazzCash 03XXXXXXXXX, Ali Raza"></div>
  <div><label class="label">Profile photo</label><input class="field" type="file" name="avatar" accept="image/*"></div>
  <button class="btn btn-dark w-full">Save</button>
</form>
<form method="post" class="card mt-4 space-y-3 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="password">
  <h3 class="font-extrabold text-ink">Password badlein</h3>
  <input class="field" type="password" name="current" placeholder="Purana password" required>
  <input class="field" type="password" name="new" placeholder="Naya password" minlength="6" required>
  <button class="btn btn-light w-full">Update</button>
</form>
<div class="card mt-4 divide-y divide-slate-100">
  <?php foreach (nf_app_links('technician') as [$ic, $lb, $hr]): ?><a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url($hr)) ?>"><i class="fa-solid <?= $ic ?> w-5 text-ink"></i><?= e($lb) ?></a><?php endforeach; ?>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('technician/plans.php')) ?>"><i class="fa-solid fa-crown w-5 text-ink"></i>Monthly plan (kam commission)</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('lang.php?l=' . (bj_lang() === 'ur' ? 'roman' : 'ur') . '&back=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''))) ?>"><i class="fa-solid fa-language w-5 text-ink"></i>Zaban: <?= bj_lang() === 'ur' ? 'English / Roman' : 'اردو (Urdu)' ?></a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('technician/documents.php')) ?>"><i class="fa-solid fa-id-card w-5 text-ink"></i>Documents & verification</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('technician/notifications.php')) ?>"><i class="fa-solid fa-bell w-5 text-ink"></i>Notifications</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('complaint.php')) ?>"><i class="fa-solid fa-headset w-5 text-ink"></i>Support / complaint</a>
  <a class="flex items-center gap-3 p-4 font-semibold text-rose-600" href="<?= e(url('logout.php')) ?>"><i class="fa-solid fa-right-from-bracket w-5"></i>Logout</a>
</div>
<?= account_delete_box() ?>
<?php app_footer('profile'); ?>
