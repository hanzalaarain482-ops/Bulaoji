<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
$u = q_one('SELECT * FROM users WHERE id = ?', [$me['id']]);
if (is_post()) {
    csrf_check();
    if (input('form') === 'profile') {
        $name = mb_substr(input('name'), 0, 120);
        $email = strtolower(input('email'));
        if (mb_strlen($name) < 2) {
            flash('error', 'Naam likhein.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Email sahi nahi.');
        } elseif ($email !== '' && q_val('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])) {
            flash('error', 'Ye email kisi aur account par hai.');
        } else {
            q('UPDATE users SET name = ?, email = ? WHERE id = ?', [$name, $email ?: null, $me['id']]);
            $_SESSION['user_name'] = $name;
            flash('ok', 'Profile save ho gayi.');
        }
    } else {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        if (!check_password($cur, (string)$u['password'], 'users', (int)$u['id'])) {
            flash('error', 'Purana password ghalat hai.');
        } elseif ($p = password_problem($new)) {
            flash('error', $p);
        } else {
            q('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            flash('ok', 'Password badal diya gaya.');
        }
    }
    redirect('customer/profile.php');
}
$done = (int)q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'completed'", [$me['id']]);
app_header('Profile');
?>
<div class="card flex items-center gap-4 p-5">
  <span class="grid h-16 w-16 place-items-center rounded-full bg-brand-400 text-2xl font-extrabold text-ink"><?= e(mb_substr($u['name'], 0, 1)) ?></span>
  <div class="flex-1"><p class="text-xl font-extrabold text-ink"><?= e($u['name']) ?></p><p class="text-sm text-slate-500"><?= e($u['phone']) ?></p><p class="text-xs font-bold text-slate-400"><?= $done ?> orders mukammal</p></div>
</div>
<form method="post" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="profile">
  <h3 class="font-extrabold text-ink">Meri maloomat</h3>
  <div><label class="label">Naam</label><input class="field" name="name" value="<?= e($u['name']) ?>" required></div>
  <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($u['email']) ?>"></div>
  <button class="btn btn-dark w-full">Save</button>
</form>
<form method="post" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="password">
  <h3 class="font-extrabold text-ink">Password badlein</h3>
  <input class="field" type="password" name="current" placeholder="Purana password" required>
  <input class="field" type="password" name="new" placeholder="Naya password" minlength="6" required>
  <button class="btn btn-light w-full">Password update</button>
</form>
<div class="card mt-4 divide-y divide-slate-100">
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('customer/notifications.php')) ?>"><i class="fa-solid fa-bell w-5 text-ink"></i>Notifications</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('complaint.php')) ?>"><i class="fa-solid fa-flag w-5 text-ink"></i>Complaint / Help</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('donate.php')) ?>"><i class="fa-solid fa-hand-holding-heart w-5 text-ink"></i>Donate</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('about.php')) ?>"><i class="fa-solid fa-circle-info w-5 text-ink"></i>About BulaoJi</a>
  <a class="flex items-center gap-3 p-4 font-semibold text-rose-600" href="<?= e(url('logout.php')) ?>"><i class="fa-solid fa-right-from-bracket w-5"></i>Logout</a>
</div>
<?php app_footer('profile'); ?>
