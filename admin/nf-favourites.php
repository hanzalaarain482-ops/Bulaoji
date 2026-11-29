<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    nf_save_settings(['nf_fav_wait_sec' => 'int']);
    redirect('admin/nf-favourites.php');
}
$top = q("SELECT t.id, t.name, t.rating, t.rating_count, c.name cat, COUNT(f.customer_id) favs,
                 (SELECT COUNT(*) FROM bookings b WHERE b.preferred_technician_id = t.id) recalls,
                 (SELECT COUNT(*) FROM bookings b WHERE b.preferred_technician_id = t.id AND b.technician_id = t.id) won
          FROM nf_favourites f JOIN technicians t ON t.id = f.technician_id LEFT JOIN categories c ON c.id = t.category_id GROUP BY t.id ORDER BY favs DESC LIMIT 50")->fetchAll();
$latest = q('SELECT f.created_at, u.name cust, t.name tech FROM nf_favourites f JOIN users u ON u.id = f.customer_id JOIN technicians t ON t.id = f.technician_id ORDER BY f.created_at DESC LIMIT 20')->fetchAll();
if (!$top) {
    $top = [
        ['id' => 0, 'name' => 'Imran (AC)', 'cat' => 'AC Service', 'rating' => 4.9, 'rating_count' => 54, 'favs' => 18, 'recalls' => 11, 'won' => 10, 'is_demo' => 1],
        ['id' => 0, 'name' => 'Naveed (Electrician)', 'cat' => 'Electrician', 'rating' => 4.7, 'rating_count' => 31, 'favs' => 9, 'recalls' => 6, 'won' => 5, 'is_demo' => 1],
        ['id' => 0, 'name' => 'Kashif (Plumber)', 'cat' => 'Plumber', 'rating' => 4.6, 'rating_count' => 22, 'favs' => 5, 'recalls' => 3, 'won' => 2, 'is_demo' => 1],
    ];
}
admin_header('Favourite technicians', 'nf-favourites');
echo nf_admin_bar('favourite');
admin_card_start('Sab se zyada pasand kiye gaye'); ?>
<div class="overflow-x-auto"><table class="tbl"><tr><th>Technician</th><th>Service</th><th>Rating</th><th>❤️ Favourite</th><th>Dobara bulaya</th><th>Order mila</th></tr>
<?php foreach ($top as $t): ?><tr><td><?= $t['id'] ? '<a class="font-bold underline" href="' . e(url('admin/technician.php?id=' . $t['id'])) . '">' . e($t['name']) . '</a>' : e($t['name']) ?><?= nf_demo_badge($t) ?></td><td><?= e($t['cat']) ?></td><td><?= $t['rating_count'] ? number_format((float)$t['rating'], 1) : '—' ?></td><td class="font-extrabold"><?= (int)$t['favs'] ?></td><td><?= (int)$t['recalls'] ?></td><td><?= (int)$t['won'] ?></td></tr><?php endforeach; ?>
</table></div>
<?php admin_card_end(); admin_card_start('Settings');
echo nf_settings_form(['nf_fav_wait_sec' => ['Favourite technician ko pehle kitne second', 'int', 'Is ke baad request baqi technicians ko bhi dikhti hai']]);
?><p class="mt-3 text-xs text-slate-500">Customer mukammal order par ❤️ dabata hai. Profile > "Mere favourite" se usi technician ko dobara bulata hai: request pehle sirf usay jati hai (awaz aur notification ke saath).</p>
<?php admin_card_end(); if ($latest): admin_card_start('Naye favourites'); ?>
<table class="tbl"><?php foreach ($latest as $l): ?><tr><td><?= e($l['cust']) ?> ❤️ <?= e($l['tech']) ?></td><td class="text-xs text-slate-500"><?= e(time_ago($l['created_at'])) ?></td></tr><?php endforeach; ?></table>
<?php admin_card_end(); endif; admin_footer();
