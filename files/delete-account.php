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
            $err = 'Bahut zyada koshishein. 15 minute baad try karein.';
        } elseif (!$row || !check_password((string)($_POST['password'] ?? ''), (string)$row['password'], $table, (int)$row['id'])) {
            login_failed('del:' . $me['type'] . $me['id']);
            $err = 'Password ghalat hai.';
        } elseif (input('sure') !== '1') {
            $err = 'Tasdeeq ka box tick karein.';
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
            $err = 'Naam aur account wala phone number likhein.';
        } else {
            q('INSERT INTO contact_messages (name, phone, email, subject, message) VALUES (?, ?, ?, ?, ?)', [
                $name, $phone, null, 'Account delete request',
                $type . ' account delete karne ki request. Note: ' . mb_substr(input('note'), 0, 1000),
            ]);
            notify_admins('Account delete request', $name . ' (' . $phone . ')', 'admin/messages.php');
            $sent = true;
        }
    }
}
public_header('Delete account', '');
$canDelete = $me && in_array($me['type'], ['customer', 'technician'], true);
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-4xl px-4 py-14"><h1 class="text-3xl font-extrabold md:text-4xl">BulaoJi account delete karein</h1><p class="mt-3 text-slate-300">Delete your BulaoJi or BulaoJi Partner account and personal data.</p></div></section>
<section class="mx-auto grid max-w-4xl gap-6 px-4 py-10">
  <?php if (input('done') === '1'): ?><p class="rounded-2xl bg-emerald-50 p-4 font-bold text-emerald-700"><i class="fa-solid fa-check mr-1"></i> Aap ka account delete ho gaya.</p><?php endif; ?>
  <?php if ($err): ?><p class="rounded-2xl bg-rose-50 p-4 text-sm font-bold text-rose-700"><?= e($err) ?></p><?php endif; ?>
  <div class="rounded-3xl bg-slate-50 p-6">
    <h2 class="text-xl font-extrabold text-ink">Tareeqa (steps)</h2>
    <ol class="mt-3 list-decimal space-y-1 pl-5 text-slate-700">
      <li>App ya website mein login karein (BulaoJi ya BulaoJi Partner).</li>
      <li><b>Profile</b> kholein aur neeche <b>Account delete karein</b> dabayein.</li>
      <li>Apna password likhein, tasdeeq karein. Account fauran delete ho jata hai.</li>
    </ol>
    <p class="mt-3 text-sm text-slate-600">In English: open the app, go to Profile → Delete account, enter your password and confirm. If you cannot log in, send the request form below and we will delete the account within 30 days after confirming the phone number.</p>
  </div>
  <div class="rounded-3xl bg-slate-50 p-6">
    <h2 class="text-xl font-extrabold text-ink">Kya delete hota hai, kya rehta hai</h2>
    <ul class="mt-3 list-disc space-y-1 pl-5 text-slate-700">
      <li><b>Delete:</b> naam, phone, email, CNIC aur documents, selfie, profile aur problem photos, location, chats, call record, emergency contact, payout account, notification token.</li>
      <li><b>Rakha jata hai (bina naam ke, 1 saal tak):</b> orders ki raqam, wallet aur platform-fee ka hisaab, qanooni aur fraud se bachao ke liye.</li>
      <li>Wallet mein bachi raqam delete ke baad wapas nahi milti, pehle withdraw kar lein.</li>
    </ul>
  </div>
  <?php if ($canDelete): ?>
    <div><?= account_delete_box() ?></div>
  <?php elseif ($sent): ?>
    <p class="rounded-2xl bg-emerald-50 p-4 font-bold text-emerald-700">Request mil gayi. Hum phone number confirm kar ke 30 din ke andar account delete kar denge.</p>
  <?php else: ?>
    <div class="rounded-3xl bg-white p-6 shadow-xl ring-1 ring-slate-100">
      <h2 class="text-xl font-extrabold text-ink">Login nahi ho raha? Request bhejein</h2>
      <p class="mt-1 text-sm text-slate-500">Ya <a class="underline" href="<?= e(url('login.php')) ?>">login kar ke</a> khud delete karein. Support: <?= e(setting('contact_phone')) ?> · <?= e(setting('contact_email')) ?></p>
      <form method="post" class="mt-4 space-y-3"><?= csrf_field() ?><?= spam_field() ?><input type="hidden" name="action" value="request">
        <div class="grid gap-3 sm:grid-cols-2"><div><label class="label">Naam</label><input class="field" name="name" required></div><div><label class="label">Account wala phone</label><input class="field" name="phone" type="tel" required></div></div>
        <div><label class="label">Account</label><select class="field" name="type"><option value="customer">Customer (BulaoJi)</option><option value="technician">Technician (BulaoJi Partner)</option></select></div>
        <div><label class="label">Note (optional)</label><textarea class="field" name="note" rows="2"></textarea></div>
        <button class="btn btn-dark">Delete request bhejein</button>
      </form>
    </div>
  <?php endif; ?>
</section>
<?php public_footer();
