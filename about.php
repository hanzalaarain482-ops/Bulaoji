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
  <div class="grid grid-cols-3 gap-4 rounded-[2rem] bg-brand-400 p-8 text-center">
    <div><p class="text-3xl font-extrabold text-ink"><?= number_format($techs) ?></p><p class="text-sm font-bold text-ink/70">Verified technicians</p></div>
    <div><p class="text-3xl font-extrabold text-ink"><?= number_format($orders) ?></p><p class="text-sm font-bold text-ink/70">Mukammal orders</p></div>
    <div><p class="text-3xl font-extrabold text-ink"><?= $cats ?></p><p class="text-sm font-bold text-ink/70">Services</p></div>
  </div>
  <div class="mt-8 flex flex-wrap justify-center gap-3"><a href="<?= e(url('customer/request.php')) ?>" class="btn btn-primary">Service mangwayein</a><a href="<?= e(url('technician/register.php')) ?>" class="btn btn-dark">Technician banein</a></div>
</section>
<?php public_footer();
