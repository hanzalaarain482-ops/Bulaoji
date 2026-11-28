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
                q('UPDATE technicians SET email = ?, city = ?, experience = ? WHERE id = ?', [$email ?: null, mb_substr(input('city'), 0, 100), mb_substr(input('experience'), 0, 100), $me['id']]);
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
  <div class="flex-1"><p class="text-xl font-extrabold text-ink"><?= e($t['name']) ?></p><p class="text-sm text-slate-500"><?= e($t['phone']) ?> · <?= e($t['category_name']) ?></p><p class="text-sm text-amber-500"><i class="fa-solid fa-star"></i> <?= $t['rating_count'] ? number_format((float)$t['rating'], 1) . ' (' . (int)$t['rating_count'] . ')' : 'Abhi rating nahi' ?></p></div>
</div>
<form method="post" enctype="multipart/form-data" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="profile">
  <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($t['email']) ?>"></div>
  <div class="grid grid-cols-2 gap-3"><div><label class="label">Shehar</label><input class="field" name="city" value="<?= e($t['city']) ?>"></div><div><label class="label">Tajurba</label><input class="field" name="experience" value="<?= e($t['experience']) ?>"></div></div>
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
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('technician/documents.php')) ?>"><i class="fa-solid fa-id-card w-5 text-ink"></i>Documents & verification</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('technician/notifications.php')) ?>"><i class="fa-solid fa-bell w-5 text-ink"></i>Notifications</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('complaint.php')) ?>"><i class="fa-solid fa-headset w-5 text-ink"></i>Support / complaint</a>
  <a class="flex items-center gap-3 p-4 font-semibold text-rose-600" href="<?= e(url('logout.php')) ?>"><i class="fa-solid fa-right-from-bracket w-5"></i>Logout</a>
</div>
<?php app_footer('profile'); ?>
