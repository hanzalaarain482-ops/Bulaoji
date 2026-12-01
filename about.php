<?php
require_once __DIR__ . '/core/bootstrap.php';
$slug = 'about';
$active = 'about';
require BJ_CORE . '/cms-page.php';
$techs = (int)q_val("SELECT COUNT(*) FROM technicians WHERE status = 'approved'");
$orders = (int)q_val("SELECT COUNT(*) FROM bookings WHERE status = 'completed'");
$cats = (int)q_val("SELECT COUNT(*) FROM categories WHERE status = 'active'");
?>
<section class="mx-auto max-w-4xl px-4 pb-8">
  <?php $stats = array_filter([['n' => $techs, 'l' => 'Verified technicians'], ['n' => $orders, 'l' => 'Completed orders'], ['n' => $cats, 'l' => 'Services']], fn($x) => $x['n'] > 0); ?>
  <?php if (count($stats) >= 2): ?>
  <div class="flex flex-wrap justify-center gap-10 rounded-[2rem] bg-brand-400 p-8 text-center">
    <?php foreach ($stats as $st): ?><div><p class="text-3xl font-extrabold text-ink"><?= number_format($st['n']) ?></p><p class="text-sm font-bold text-ink/70"><?= e($st['l']) ?></p></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="mt-8 flex flex-wrap justify-center gap-3"><a href="<?= e(url('customer/request.php')) ?>" class="btn btn-primary">Book a service</a><a href="<?= e(url('technician/register.php')) ?>" class="btn btn-dark">Become a technician</a></div>
</section>
<?php public_footer();
