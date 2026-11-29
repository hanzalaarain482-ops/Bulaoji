<?php
/** Delete account: public steps page (Google Play), in-app delete (with password), and a request form for logged-out users. */
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$err = '';
$sent = false;
if (is_post()) {
    csrf_check();
    if (input('action') === 'delete' && $me && in_array($me['type'], ['customer', 'technician'], true)) {
        $row = $me['type'] === 'technician'
            ? q_one('SELECT id, password FROM technicians WHERE id = ?', [$me['id']])
            : q_one('SELECT id, password FROM users WHERE id = ?', [$me['id']]);
        $table = $me['type'] === 'technician' ? 'technicians' : 'users';
        if (login_blocked('del:' . $me['type'] . $me['id'])) {
            $err = 'Too many attempts. Try again after 15 minutes.';
        } elseif (!$row || !check_password((string)($_POST['password'] ?? ''), (string)$row['password'], $table, (int)$row['id'])) {
            login_failed('del:' . $me['type'] . $me['id']);
            $err = 'Password is wrong.';
        } elseif (input('sure') !== '1') {
            $err = 'Tick the confirmation box.';
        } elseif ($b = account_delete_blocker($me['type'], $me['id'])) {
            $err = $b;
        } else {
            account_delete($me['type'], $me['id']);
            logout_now();
            redirect('delete-account.php?done=1');
        }
    } elseif (input('action') === 'request') {
        $name = mb_substr(input('name'), 0, 150);
        $phone = normalize_phone(input('phone'));
        $type = input('type') === 'technician' ? 'Technician (Partner app)' : 'Customer';
        if ($blocked = spam_blocked()) {
            $err = $blocked;
        } elseif ($name === '' || !valid_phone($phone)) {
            $err = 'Enter the name and the account phone number.';
        } else {
            q('INSERT INTO contact_messages (name, phone, email, subject, message) VALUES (?, ?, ?, ?, ?)', [
                $name, $phone, null, 'Account delete request',
                $type . ' account delete request. Note: ' . mb_substr(input('note'), 0, 1000),
            ]);
            notify_admins('Account delete request', $name . ' (' . $phone . ')', 'admin/messages.php');
            $sent = true;
        }
    }
}
public_header('Delete account', '');
$canDelete = $me && in_array($me['type'], ['customer', 'technician'], true);
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-4xl px-4 py-14"><h1 class="text-3xl font-extrabold md:text-4xl">Delete BulaoJi account</h1><p class="mt-3 text-slate-300">Delete your BulaoJi or BulaoJi Partner account and personal data.</p></div></section>
<section class="mx-auto grid max-w-4xl gap-6 px-4 py-10">
  <?php if (input('done') === '1'): ?><p class="rounded-2xl bg-emerald-50 p-4 font-bold text-emerald-700"><i class="fa-solid fa-check mr-1"></i> Your account has been deleted.</p><?php endif; ?>
  <?php if ($err): ?><p class="rounded-2xl bg-rose-50 p-4 text-sm font-bold text-rose-700"><?= e($err) ?></p><?php endif; ?>
  <div class="rounded-3xl bg-slate-50 p-6">
    <h2 class="text-xl font-extrabold text-ink">Method (steps)</h2>
    <ol class="mt-3 list-decimal space-y-1 pl-5 text-slate-700">
      <li>Log in to the app or website (BulaoJi or BulaoJi Partner).</li>
      <li>Open <b>Profile</b> and at the bottom tap <b>Delete account</b>.</li>
      <li>Enter your password to confirm. The account is deleted right away.</li>
    </ol>
    <p class="mt-3 text-sm text-slate-600">If you cannot log in, send the request form below and we will delete the account within 30 days after confirming the phone number.</p>
  </div>
  <div class="rounded-3xl bg-slate-50 p-6">
    <h2 class="text-xl font-extrabold text-ink">What is deleted, what is kept</h2>
    <ul class="mt-3 list-disc space-y-1 pl-5 text-slate-700">
      <li><b>Delete:</b> name, phone, email, CNIC and documents, selfie, profile and problem photos, location, chats, call records, emergency contact, payout account, notification token.</li>
      <li><b>Kept (without name, for 1 year):</b> order amounts, wallet and platform fee records, for legal reasons and fraud protection.</li>
      <li>Money left in the wallet is not returned after deletion, withdraw it first.</li>
    </ul>
  </div>
  <?php if ($canDelete): ?>
    <div><?= account_delete_box() ?></div>
  <?php elseif ($sent): ?>
    <p class="rounded-2xl bg-emerald-50 p-4 font-bold text-emerald-700">Request received. We will confirm the phone number and delete the account within 30 days.</p>
  <?php else: ?>
    <div class="rounded-3xl bg-white p-6 shadow-xl ring-1 ring-slate-100">
      <h2 class="text-xl font-extrabold text-ink">Can’t log in? Send a request</h2>
      <p class="mt-1 text-sm text-slate-500">Or <a class="underline" href="<?= e(url('login.php')) ?>">log in</a> and delete it yourself. Support: <?= e(setting('contact_phone')) ?> · <?= e(setting('contact_email')) ?></p>
      <form method="post" class="mt-4 space-y-3"><?= csrf_field() ?><?= spam_field() ?><input type="hidden" name="action" value="request">
        <div class="grid gap-3 sm:grid-cols-2"><div><label class="label">Name</label><input class="field" name="name" required></div><div><label class="label">Phone number of the account</label><input class="field" name="phone" type="tel" required></div></div>
        <div><label class="label">Account</label><select class="field" name="type"><option value="customer">Customer (BulaoJi)</option><option value="technician">Technician (BulaoJi Partner)</option></select></div>
        <div><label class="label">Note (optional)</label><textarea class="field" name="note" rows="2"></textarea></div>
        <button class="btn btn-dark">Send delete request</button>
      </form>
    </div>
  <?php endif; ?>
</section>
<?php public_footer();
