<?php
require_once __DIR__ . '/core/bootstrap.php';
$me = auth();
$done = false;
$err = '';
if (is_post()) {
    csrf_check();
    $name = mb_substr(input('name'), 0, 150);
    $amount = (float)input('amount');
    $method = mb_substr(input('method'), 0, 60);
    try {
        if ($blocked = spam_blocked()) throw new RuntimeException($blocked);
        if ($name === '') throw new RuntimeException('Naam likhein (ya "Anonymous").');
        if ($amount < 10) throw new RuntimeException('Raqam likhein.');
        $proof = save_upload('proof', 'private/donations', BJ_DOC_TYPES, 6);
        q('INSERT INTO donations (name, phone, email, amount, method, reference, proof_path, message) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            $name, mb_substr(input('phone'), 0, 30), mb_substr(input('email'), 0, 190) ?: null, $amount, $method, mb_substr(input('reference'), 0, 120), $proof, mb_substr(input('message'), 0, 1000),
        ]);
        notify_admins('Nayi donation', $name . ' ne ' . money($amount) . ' donate kiye (' . $method . ').', 'admin/donations.php');
        $done = true;
    } catch (RuntimeException $e) {
        $err = $e->getMessage();
    }
}
$raised = (float)q_val("SELECT COALESCE(SUM(amount),0) FROM donations WHERE status = 'verified'");
$donors = (int)q_val("SELECT COUNT(*) FROM donations WHERE status = 'verified'");
public_header('Donate', 'donate');
?>
<section class="relative overflow-hidden bg-ink text-white">
  <div class="absolute -left-24 -top-24 h-80 w-80 rounded-full bg-brand-400/20 blur-3xl"></div>
  <div class="relative mx-auto max-w-6xl px-4 py-16"><span class="text-4xl">🤲</span><h1 class="mt-3 text-4xl font-extrabold md:text-5xl">Kisi ki madad karein</h1><p class="mt-3 max-w-2xl text-lg text-slate-300"><?= e(setting('donation_text')) ?></p>
    <div class="mt-8 flex gap-6"><div><p class="text-3xl font-extrabold text-brand-400"><?= money($raised) ?></p><p class="text-sm text-slate-400">Jama hue</p></div><div><p class="text-3xl font-extrabold text-brand-400"><?= number_format($donors) ?></p><p class="text-sm text-slate-400">Donors</p></div></div>
  </div>
</section>
<section class="mx-auto grid max-w-6xl gap-8 px-4 py-12 md:grid-cols-2">
  <div>
    <h2 class="text-2xl font-extrabold text-ink">Donation kaise karein?</h2>
    <p class="mt-2 text-slate-500">Neeche diye gaye account mein raqam bhejein, phir form bhar dein taa ke hum aap ka shukriya ada kar sakein aur hisaab saaf rahe.</p>
    <pre class="mt-5 whitespace-pre-wrap rounded-3xl bg-brand-50 p-6 font-sans text-base font-bold text-ink ring-1 ring-brand-200"><?= e(setting('donation_accounts')) ?></pre>
    <div class="mt-6 grid grid-cols-3 gap-3 text-center text-sm">
      <div class="rounded-2xl bg-slate-50 p-4"><i class="fa-solid fa-screwdriver-wrench text-2xl text-ink"></i><p class="mt-2 font-bold">Muft repairs</p></div>
      <div class="rounded-2xl bg-slate-50 p-4"><i class="fa-solid fa-graduation-cap text-2xl text-ink"></i><p class="mt-2 font-bold">Training</p></div>
      <div class="rounded-2xl bg-slate-50 p-4"><i class="fa-solid fa-toolbox text-2xl text-ink"></i><p class="mt-2 font-bold">Tool kits</p></div>
    </div>
  </div>
  <div class="rounded-[2rem] bg-white p-6 shadow-xl ring-1 ring-slate-100 md:p-8">
    <?php if ($done): ?>
      <div class="py-12 text-center"><p class="text-6xl">💛</p><h2 class="mt-4 text-2xl font-extrabold text-ink">JazakAllah!</h2><p class="text-slate-500">Aap ki donation ki tafseel mil gayi. Tasdeeq ke baad aap ko bata diya jayega.</p></div>
    <?php else: ?>
      <h2 class="text-2xl font-extrabold text-ink">Donation form</h2>
      <?php if ($err): ?><p class="mt-4 rounded-2xl bg-rose-50 p-3 text-sm font-bold text-rose-700"><?= e($err) ?></p><?php endif; ?>
      <form method="post" enctype="multipart/form-data" class="mt-6 space-y-4">
        <?= csrf_field() ?><?= spam_field() ?>
        <div class="grid grid-cols-4 gap-2" id="amts"><?php foreach ([500, 1000, 2500, 5000] as $a): ?><button type="button" class="btn btn-light !px-2 !py-2.5 text-sm" onclick="document.getElementById('amount').value=<?= $a ?>"><?= money($a) ?></button><?php endforeach; ?></div>
        <div class="grid gap-4 sm:grid-cols-2"><div><label class="label">Raqam (Rs)</label><input id="amount" class="field" name="amount" inputmode="numeric" value="<?= e(input('amount', '1000')) ?>" required></div><div><label class="label">Tareeqa</label><select class="field" name="method"><option>JazzCash</option><option>Easypaisa</option><option>Bank transfer</option><option>Cash</option></select></div></div>
        <div class="grid gap-4 sm:grid-cols-2"><div><label class="label">Naam</label><input class="field" name="name" value="<?= e(input('name', $me['name'] ?? '')) ?>" required></div><div><label class="label">Phone</label><input class="field" name="phone" value="<?= e(input('phone')) ?>"></div></div>
        <div class="grid gap-4 sm:grid-cols-2"><div><label class="label">Email</label><input class="field" type="email" name="email" value="<?= e(input('email')) ?>"></div><div><label class="label">Transaction ID</label><input class="field" name="reference" value="<?= e(input('reference')) ?>"></div></div>
        <div><label class="label">Screenshot (optional)</label><input class="field" type="file" name="proof" accept="image/*,application/pdf"></div>
        <div><label class="label">Paigham (optional)</label><textarea class="field" name="message" rows="2"><?= e(input('message')) ?></textarea></div>
        <button class="btn btn-primary w-full">Donation submit karein 🤲</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php public_footer();
