<?php
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$sent = false;
$err = '';
if (is_post()) {
    csrf_check();
    $name = mb_substr(input('name'), 0, 150);
    $phone = mb_substr(input('phone'), 0, 30);
    $email = mb_substr(input('email'), 0, 190);
    $subject = mb_substr(input('subject'), 0, 190);
    $message = mb_substr(input('message'), 0, 3000);
    if ($blocked = spam_blocked()) {
        $err = $blocked;
    } elseif ($name === '' || $message === '' || ($phone === '' && $email === '')) {
        $err = 'Naam, message aur phone ya email zaroori hai.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Email sahi nahi.';
    } else {
        q('INSERT INTO contact_messages (name, phone, email, subject, message) VALUES (?, ?, ?, ?, ?)', [$name, $phone, $email ?: null, $subject, $message]);
        notify_admins('Naya contact message', $name . ': ' . mb_substr($message, 0, 100), 'admin/messages.php');
        $sent = true;
    }
}
public_header('Contact', 'contact');
$wa = preg_replace('/\D/', '', setting('contact_whatsapp'));
?>
<section class="bg-ink text-white"><div class="mx-auto max-w-6xl px-4 py-16"><h1 class="text-4xl font-extrabold md:text-5xl">Hum se rabta karein</h1><p class="mt-3 text-lg text-slate-300">Sawal, mashwara ya partnership, hum hazir hain.</p></div></section>
<section class="mx-auto grid max-w-6xl gap-8 px-4 py-12 md:grid-cols-[1fr_1.3fr]">
  <div class="space-y-4">
    <a href="tel:<?= e(preg_replace('/[^\d+]/', '', setting('contact_phone'))) ?>" class="flex items-center gap-4 rounded-3xl bg-slate-50 p-5"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand-400 text-ink"><i class="fa-solid fa-phone"></i></span><span><span class="block text-xs font-bold uppercase text-slate-400">Phone</span><span class="font-extrabold text-ink"><?= e(setting('contact_phone')) ?></span></span></a>
    <?php if ($wa): ?><a href="https://wa.me/<?= e($wa) ?>" class="flex items-center gap-4 rounded-3xl bg-slate-50 p-5"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-emerald-500 text-white"><i class="fa-brands fa-whatsapp text-xl"></i></span><span><span class="block text-xs font-bold uppercase text-slate-400">WhatsApp</span><span class="font-extrabold text-ink">Chat karein</span></span></a><?php endif; ?>
    <a href="mailto:<?= e(setting('contact_email')) ?>" class="flex items-center gap-4 rounded-3xl bg-slate-50 p-5"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-ink text-brand-400"><i class="fa-solid fa-envelope"></i></span><span><span class="block text-xs font-bold uppercase text-slate-400">Email</span><span class="font-extrabold text-ink"><?= e(setting('contact_email')) ?></span></span></a>
    <div class="flex items-center gap-4 rounded-3xl bg-slate-50 p-5"><span class="grid h-12 w-12 place-items-center rounded-2xl bg-rose-100 text-rose-600"><i class="fa-solid fa-location-dot"></i></span><span><span class="block text-xs font-bold uppercase text-slate-400">Address</span><span class="font-extrabold text-ink"><?= e(setting('contact_address')) ?></span></span></div>
    <a href="<?= e(url('complaint.php')) ?>" class="block rounded-3xl bg-rose-50 p-5 font-bold text-rose-700"><i class="fa-solid fa-flag mr-2"></i>Kisi order ka masla? Complaint darj karein →</a>
  </div>
  <div class="rounded-[2rem] bg-white p-6 shadow-xl ring-1 ring-slate-100 md:p-8">
    <?php if ($sent): ?>
      <div class="py-12 text-center"><div class="mx-auto grid h-20 w-20 place-items-center rounded-full bg-emerald-100 text-4xl text-emerald-600"><i class="fa-solid fa-check"></i></div><h2 class="mt-4 text-2xl font-extrabold text-ink">Shukriya!</h2><p class="text-slate-500">Aap ka message mil gaya. Hum jald rabta karenge.</p></div>
    <?php else: ?>
      <h2 class="text-2xl font-extrabold text-ink">Message bhejein</h2>
      <?php if ($err): ?><p class="mt-4 rounded-2xl bg-rose-50 p-3 text-sm font-bold text-rose-700"><?= e($err) ?></p><?php endif; ?>
      <form method="post" class="mt-6 space-y-4">
        <?= csrf_field() ?><?= spam_field() ?>
        <div class="grid gap-4 sm:grid-cols-2"><div><label class="label">Naam</label><input class="field" name="name" value="<?= e(input('name', $me['name'] ?? '')) ?>" required></div><div><label class="label">Phone</label><input class="field" name="phone" value="<?= e(input('phone')) ?>"></div></div>
        <div class="grid gap-4 sm:grid-cols-2"><div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e(input('email')) ?>"></div><div><label class="label">Mauzoo</label><input class="field" name="subject" value="<?= e(input('subject')) ?>"></div></div>
        <div><label class="label">Message</label><textarea class="field" name="message" rows="5" required><?= e(input('message')) ?></textarea></div>
        <button class="btn btn-primary w-full">Bhejein <i class="fa-solid fa-paper-plane"></i></button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php public_footer();
