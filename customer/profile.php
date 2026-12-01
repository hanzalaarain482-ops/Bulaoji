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
            flash('error', 'Enter a name.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Email is not valid.');
        } elseif ($email !== '' && q_val('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $me['id']])) {
            flash('error', 'This email is on another account.');
        } else {
            $ec = normalize_phone(input('emergency_contact'));
            q('UPDATE users SET name = ?, email = ?, emergency_contact = ? WHERE id = ?', [$name, $email ?: null, valid_phone($ec) ? $ec : null, $me['id']]);
            if (fr_on() && isset(fr_city_options()[input_int('city_id')])) {
                q('UPDATE users SET city_id = ? WHERE id = ?', [input_int('city_id'), $me['id']]);
            }
            $_SESSION['user_name'] = $name;
            flash('ok', 'Profile saved.');
        }
    } else {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        if (!check_password($cur, (string)$u['password'], 'users', (int)$u['id'])) {
            flash('error', 'Old password is wrong.');
        } elseif ($p = password_problem($new)) {
            flash('error', $p);
        } else {
            q('UPDATE users SET password = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $me['id']]);
            flash('ok', 'Password changed.');
        }
    }
    redirect('customer/profile.php');
}
$done = (int)q_val("SELECT COUNT(*) FROM bookings WHERE customer_id = ? AND status = 'completed'", [$me['id']]);
app_header('Profile');
?>
<div class="card flex items-center gap-4 p-5">
  <span class="grid h-16 w-16 place-items-center rounded-full bg-brand-400 text-2xl font-extrabold text-ink"><?= e(mb_substr($u['name'], 0, 1)) ?></span>
  <div class="flex-1"><p class="text-xl font-extrabold text-ink"><?= e($u['name']) ?></p><p class="text-sm text-slate-500"><?= e($u['phone']) ?></p><p class="text-xs font-bold text-slate-400"><?= $done ?> orders completed</p></div>
</div>
<form method="post" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="profile">
  <h3 class="font-extrabold text-ink">My details</h3>
  <div><label class="label">Name</label><input class="field" name="name" value="<?= e($u['name']) ?>" required></div>
  <div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e($u['email']) ?>"></div>
  <?php if (fr_on()): ?><div><label class="label">City</label><select class="field" name="city_id"><option value="0">Choose…</option><?php foreach (fr_city_options() as $cid => $c): ?><option value="<?= (int)$cid ?>" <?= (int)($u['city_id'] ?? 0) === (int)$cid ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div><label class="label">Emergency contact (SMS on SOS)</label><input class="field" name="emergency_contact" inputmode="tel" value="<?= e($u['emergency_contact']) ?>" placeholder="Family member’s number 03XXXXXXXXX"></div>
  <button class="btn btn-dark w-full">Save</button>
</form>
<form method="post" class="card mt-4 space-y-4 p-5">
  <?= csrf_field() ?><input type="hidden" name="form" value="password">
  <h3 class="font-extrabold text-ink">Change password</h3>
  <input class="field" type="password" name="current" placeholder="Old password" required>
  <input class="field" type="password" name="new" placeholder="New password" minlength="6" required>
  <button class="btn btn-light w-full">Password update</button>
</form>
<div class="card mt-4 divide-y divide-slate-100">
  <?php foreach (nf_app_links('customer') as [$ic, $lb, $hr]): ?><a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url($hr)) ?>"><i class="fa-solid <?= $ic ?> w-5 text-ink"></i><?= e($lb) ?><?= $hr === 'customer/loyalty.php' ? ' · <span class="bj-notr">' . number_format((int)$u['loyalty_points']) . '</span>' : '' ?></a><?php endforeach; ?>
  <?php if ($corp = corporate_for($me['id'])): ?><div class="flex items-center gap-3 p-4 font-semibold text-emerald-700"><i class="fa-solid fa-building w-5"></i>Company account: <?= e($corp['name']) ?></div><?php endif; ?>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('customer/notifications.php')) ?>"><i class="fa-solid fa-bell w-5 text-ink"></i>Notifications</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('customer/wallet.php')) ?>"><i class="fa-solid fa-wallet w-5 text-ink"></i>Wallet · <?= money(wallet_balance('customer', $me['id'])) ?></a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('customer/wallet.php')) ?>#invite"><i class="fa-solid fa-gift w-5 text-ink"></i>Invite a friend (code: <span class="bj-notr"><?= e(ensure_referral_code('customer', $me['id'])) ?></span>)</a>
  <?php if (bj_lang_picker_on()): ?><a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('language.php?back=' . rawurlencode($_SERVER['REQUEST_URI'] ?? ''))) ?>"><i class="fa-solid fa-language w-5 text-ink"></i>Language<span class="bj-notr ml-auto text-sm text-slate-500"><?= e(bj_lang_info()['native']) ?></span></a><?php endif; ?>
  <?php if (av_on()): ?><a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('my-verification.php')) ?>"><i class="fa-solid fa-fingerprint w-5 text-ink"></i>My verification</a><?php endif; ?>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('complaint.php')) ?>"><i class="fa-solid fa-flag w-5 text-ink"></i>Complaint / Help</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('page.php?slug=refund-policy')) ?>"><i class="fa-solid fa-rotate-left w-5 text-ink"></i>Refund & cancellation policy</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('donate.php')) ?>"><i class="fa-solid fa-hand-holding-heart w-5 text-ink"></i>Donate</a>
  <a class="flex items-center gap-3 p-4 font-semibold" href="<?= e(url('about.php')) ?>"><i class="fa-solid fa-circle-info w-5 text-ink"></i>About BulaoJi</a>
  <a class="flex items-center gap-3 p-4 font-semibold text-rose-600" href="<?= e(url('logout.php')) ?>"><i class="fa-solid fa-right-from-bracket w-5"></i>Logout</a>
</div>
<?= account_delete_box() ?>
<?php app_footer('profile'); ?>
