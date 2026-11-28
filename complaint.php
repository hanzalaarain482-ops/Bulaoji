<?php
/** Complaint form for customers, technicians and guests. Logged-in users also see their earlier complaints and replies. */
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$types = ['Technician ka rawayya', 'Qeemat / payment ka masla', 'Kaam theek nahi hua', 'Technician nahi aaya', 'App ka masla', 'Customer ka rawayya', 'Account / suspension', 'Other'];
$done = false;
$err = '';
$bookingId = input_int('booking');
if (is_post()) {
    csrf_check();
    $type = in_array(input('issue_type'), $types, true) ? input('issue_type') : 'Other';
    $msg = mb_substr(input('message'), 0, 3000);
    $name = mb_substr(input('name', $me['name'] ?? ''), 0, 150);
    $phone = mb_substr(input('phone'), 0, 30);
    $email = mb_substr(input('email'), 0, 190);
    $bookingId = input_int('booking_id');
    if ($blocked = spam_blocked()) {
        $err = $blocked;
    } elseif (mb_strlen($msg) < 10) {
        $err = 'Masla thori tafseel se likhein.';
    } elseif (!$me && ($name === '' || $phone === '')) {
        $err = 'Naam aur phone number likhein taa ke hum rabta kar sakein.';
    } else {
        if ($me && $me['type'] !== 'admin' && $phone === '') {
            $phone = (string)($me['type'] === 'technician' ? q_val('SELECT phone FROM technicians WHERE id = ?', [$me['id']]) : q_val('SELECT phone FROM users WHERE id = ?', [$me['id']]));
        }
        q('INSERT INTO complaints (user_id, user_role, issue_type, message, name, phone, email, booking_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            $me['id'] ?? null, $me['type'] ?? 'guest', $type, $msg, $name, $phone, $email ?: null, $bookingId ?: null,
        ]);
        $cid = (int)db()->lastInsertId();
        notify_admins('Nayi complaint #' . $cid, $type . ': ' . mb_substr($msg, 0, 90), 'admin/complaints.php?id=' . $cid);
        $done = $cid;
    }
}
$mine = $me && $me['type'] !== 'admin' ? q('SELECT * FROM complaints WHERE user_id = ? AND user_role = ? ORDER BY id DESC LIMIT 10', [$me['id'], $me['type']])->fetchAll() : [];
public_header('Complaint', 'complaint');
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-4xl px-4 py-16"><h1 class="text-4xl font-extrabold md:text-5xl">Complaint darj karein</h1><p class="mt-3 text-lg text-slate-300">Aap ka masla hamari tarjeeh hai. Har complaint 24 ghante mein dekhi jati hai.</p></div></section>
<section class="mx-auto max-w-4xl px-4 py-12">
  <div class="rounded-[2rem] bg-white p-6 shadow-xl ring-1 ring-slate-100 md:p-8">
  <?php if ($done): ?>
    <div class="py-10 text-center"><div class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-emerald-100 text-4xl text-emerald-600"><i class="fa-solid fa-check"></i></div><h2 class="mt-4 text-2xl font-extrabold text-ink">Complaint #<?= (int)$done ?> darj ho gayi</h2><p class="text-slate-500">Hamari team jald aap se rabta karegi.</p><a href="<?= e(url($me ? home_for($me['type']) : 'index.php')) ?>" class="btn btn-primary mt-6">Wapas</a></div>
  <?php else: ?>
    <?php if ($err): ?><p class="mb-4 rounded-2xl bg-rose-50 p-3 text-sm font-bold text-rose-700"><?= e($err) ?></p><?php endif; ?>
    <form method="post" class="space-y-4">
      <?= csrf_field() ?><?= spam_field() ?>
      <?php if (!$me): ?>
        <div class="grid gap-4 sm:grid-cols-3"><div><label class="label">Naam</label><input class="field" name="name" value="<?= e(input('name')) ?>" required></div><div><label class="label">Phone</label><input class="field" name="phone" value="<?= e(input('phone')) ?>" required></div><div><label class="label">Email (optional)</label><input class="field" type="email" name="email" value="<?= e(input('email')) ?>"></div></div>
      <?php endif; ?>
      <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="label">Masle ki qisam</label><select class="field" name="issue_type"><?php foreach ($types as $t): ?><option <?= input('issue_type') === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div><label class="label">Order number (agar hai)</label><input class="field" name="booking_id" inputmode="numeric" value="<?= $bookingId ?: '' ?>" placeholder="Masalan 125"></div>
      </div>
      <div><label class="label">Tafseel</label><textarea class="field" name="message" rows="5" required placeholder="Kya hua? Kab hua?"><?= e(input('message')) ?></textarea></div>
      <button class="btn btn-primary w-full">Complaint bhejein</button>
    </form>
  <?php endif; ?>
  </div>
  <?php if ($mine): ?>
    <h2 class="mt-10 text-xl font-extrabold text-ink">Meri complaints</h2>
    <div class="mt-4 space-y-3">
      <?php foreach ($mine as $c): ?>
        <div class="rounded-3xl bg-slate-50 p-5"><div class="flex items-center justify-between"><p class="font-extrabold text-ink">#<?= (int)$c['id'] ?> · <?= e($c['issue_type']) ?></p><span class="rounded-full px-2.5 py-1 text-xs font-bold <?= $c['status'] === 'resolved' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>"><?= e(ucfirst($c['status'])) ?></span></div><p class="mt-2 text-sm text-slate-600"><?= e($c['message']) ?></p><?php if ($c['admin_reply']): ?><p class="mt-3 rounded-2xl bg-white p-3 text-sm"><b class="text-ink">BulaoJi team:</b> <?= e($c['admin_reply']) ?></p><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php public_footer();
