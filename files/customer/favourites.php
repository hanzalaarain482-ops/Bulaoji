<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('customer');
feature_require('favourite');
if (is_post()) {
    csrf_check();
    q('DELETE FROM nf_favourites WHERE customer_id = ? AND technician_id = ?', [$me['id'], input_int('tech')]);
    flash('ok', 'Favourite se hata diya.');
    redirect('customer/favourites.php');
}
$rows = q("SELECT t.id, t.name, t.rating, t.rating_count, t.level, t.is_online, t.last_seen_at, t.status, c.name cat, c.icon,
                  (SELECT COUNT(*) FROM bookings b WHERE b.customer_id = f.customer_id AND b.technician_id = t.id AND b.status = 'completed') jobs
           FROM nf_favourites f JOIN technicians t ON t.id = f.technician_id LEFT JOIN categories c ON c.id = t.category_id WHERE f.customer_id = ? ORDER BY f.created_at DESC", [$me['id']])->fetchAll();
app_header('Mere favourite', ['back' => 'customer/profile.php']);
?>
<p class="mb-4 text-sm text-slate-500">Pasandida technician ko dobara bulayein: request pehle sirf usay jati hai.</p>
<div class="space-y-3">
<?php foreach ($rows as $t): $on = (int)$t['is_online'] && strtotime((string)$t['last_seen_at']) > time() - 600; ?>
  <div class="card flex items-center gap-3 p-4">
    <span class="relative grid h-14 w-14 place-items-center rounded-full bg-brand-400 text-xl font-extrabold text-ink"><?= e(mb_substr($t['name'], 0, 1)) ?><span class="absolute bottom-0 right-0 h-3.5 w-3.5 rounded-full ring-2 ring-white <?= $on ? 'bg-emerald-500' : 'bg-slate-300' ?>"></span></span>
    <div class="min-w-0 flex-1"><p class="truncate font-extrabold text-ink bj-notr"><?= e($t['name']) ?></p><p class="text-xs font-semibold text-slate-500"><i class="<?= e($t['icon'] ?: 'fa-solid fa-toolbox') ?>"></i> <?= e($t['cat']) ?> · ⭐ <?= $t['rating_count'] ? number_format((float)$t['rating'], 1) : 'Naya' ?> · <?= (int)$t['jobs'] ?> dafa aaya</p><p class="text-xs font-bold <?= $on ? 'text-emerald-600' : 'text-slate-400' ?>"><?= $on ? 'Abhi online' : 'Abhi offline' ?></p></div>
    <div class="flex flex-col gap-1">
      <?php if ($t['status'] === 'approved'): ?><a class="btn btn-primary !px-3 !py-2 text-xs" href="<?= e(url('customer/request.php?fav=' . $t['id'])) ?>">Bulayein</a><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="tech" value="<?= (int)$t['id'] ?>"><button class="w-full text-[11px] font-bold text-slate-400">Hatayein</button></form>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$rows): ?><div class="card p-8 text-center text-slate-500"><p class="text-4xl">🤍</p><p class="mt-2 font-bold">Abhi koi favourite nahi</p><p class="text-sm">Order mukammal hone ke baad "Favourite banayein" dabayein.</p></div><?php endif; ?>
</div>
<?php app_footer('profile');
