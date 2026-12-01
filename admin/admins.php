<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'add') {
        $phone = normalize_phone(input('phone'));
        $pw = (string)($_POST['password'] ?? '');
        if (!valid_phone($phone) || mb_strlen(input('name')) < 2) {
            flash('error', 'Enter a name and a valid phone.');
        } elseif ($p = password_problem($pw)) {
            flash('error', $p);
        } elseif (q_val('SELECT id FROM users WHERE phone = ?', [$phone])) {
            flash('error', 'This phone is already on an account.');
        } else {
            q("INSERT INTO users (name, phone, email, password, role, status) VALUES (?, ?, ?, ?, 'admin', 'active')", [mb_substr(input('name'), 0, 120), $phone, input('email') ?: null, password_hash($pw, PASSWORD_DEFAULT)]);
            flash('ok', 'Admin created.');
        }
    } elseif (input('action') === 'toggle' && input_int('id') !== $me['id']) {
        q("UPDATE users SET status = IF(status = 'active', 'blocked', 'active') WHERE id = ? AND role = 'admin'", [input_int('id')]);
        flash('ok', 'Status changed.');
    }
    redirect('admin/admins.php');
}
$admins = q("SELECT * FROM users WHERE role = 'admin' ORDER BY id")->fetchAll();
admin_header('Admin users', 'admins');
admin_card_start('Admins');
?>
<table class="tbl"><tr><th>Name</th><th>Phone</th><th>Email</th><?php if (fr_on()): ?><th>City</th><?php endif; ?><th>Status</th><th></th></tr>
<?php foreach ($admins as $a): ?><tr><td class="font-bold"><?= e($a['name']) ?><?= (int)$a['id'] === $me['id'] ? ' (you)' : '' ?></td><td><?= e($a['phone']) ?></td><td><?= e($a['email']) ?></td><?php if (fr_on()): ?><td><?= $a['city_id'] ? e(fr_city_name((int)$a['city_id'])) . ' admin' : 'Super admin' ?></td><?php endif; ?><td><?= e($a['status']) ?></td><td><?php if ((int)$a['id'] !== $me['id']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="action" value="toggle" class="btn btn-light !px-3 !py-1.5 text-xs"><?= $a['status'] === 'active' ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
</table>
<?php admin_card_end(); admin_card_start('New admin'); ?>
<form method="post" class="grid gap-3 md:grid-cols-5"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input class="field" name="name" placeholder="Name" required><input class="field" name="phone" placeholder="03XXXXXXXXX" required><input class="field" type="email" name="email" placeholder="Email"><input class="field" type="password" name="password" placeholder="Password" minlength="6" required><button class="btn btn-primary">Add admin</button></form>
<?php if (fr_on()): ?><p class="mt-2 text-xs text-slate-500">Admins added here are super admins. Add city admins in <a class="font-bold underline" href="<?= e(url('admin/franchise.php')) ?>">City franchises</a>.</p><?php endif; ?>
<p class="mt-2 text-xs text-slate-500">Logs in on the login page from the <b>Customer</b> tab with their own phone/password.</p>
<?php admin_card_end(); admin_footer();
