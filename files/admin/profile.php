<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
$u = q_one('SELECT * FROM users WHERE id = ?', [$me['id']]);
if (is_post()) {
    csrf_check();
    $new = (string)($_POST['new'] ?? '');
    if (!check_password((string)($_POST['current'] ?? ''), (string)$u['password'], 'users', $me['id'])) {
        flash('error', 'Current password ghalat hai.');
    } elseif ($p = password_problem($new)) {
        flash('error', $p);
    } elseif ($new === 'admin123') {
        flash('error', 'Default password dobara nahi rakh sakte.');
    } else {
        q('UPDATE users SET password = ?, name = ?, email = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), mb_substr(input('name'), 0, 120) ?: $u['name'], input('email') ?: null, $me['id']]);
        unset($_SESSION['must_change_password']);
        $_SESSION['user_name'] = input('name') ?: $u['name'];
        flash('ok', 'Profile aur password update ho gaya.');
        redirect('admin/index.php');
    }
    redirect('admin/profile.php');
}
admin_header('Mera account', '');
admin_card_start('Profile & password');
?>
<form method="post" class="grid max-w-xl gap-4"><?= csrf_field() ?>
  <div><label class="label">Naam</label><input class="field" name="name" value="<?= e($u['name']) ?>"></div>
  <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($u['email']) ?>"></div>
  <div><label class="label">Phone (login)</label><input class="field" value="<?= e($u['phone']) ?>" disabled></div>
  <div><label class="label">Current password</label><input class="field" type="password" name="current" required></div>
  <div><label class="label">Naya password</label><input class="field" type="password" name="new" minlength="6" required></div>
  <button class="btn btn-primary">Save</button>
</form>
<?php admin_card_end(); admin_footer();
