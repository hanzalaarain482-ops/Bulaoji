<?php
/** Services and fare formula: suggested fare = base fare + per km x distance of nearest technician (never below minimum). */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $id = input_int('id');
    if (input('action') === 'save') {
        $name = mb_substr(input('name'), 0, 120);
        if ($name === '') { flash('error', 'Enter a name.'); redirect('admin/categories.php'); }
        $vals = [$name, mb_substr(input('icon'), 0, 100) ?: 'fa-solid fa-toolbox', max(0, (float)input('base_fare')), max(0, (float)input('per_km')), max(0, (float)input('min_fare')), input_int('sort_order'), input('status') === 'inactive' ? 'inactive' : 'active'];
        try {
            if ($id) q('UPDATE categories SET name = ?, icon = ?, base_fare = ?, per_km = ?, min_fare = ?, sort_order = ?, status = ? WHERE id = ?', array_merge($vals, [$id]));
            else q('INSERT INTO categories (name, icon, base_fare, per_km, min_fare, sort_order, status) VALUES (?, ?, ?, ?, ?, ?, ?)', $vals);
            flash('ok', 'Service saved.');
        } catch (PDOException $e) {
            flash('error', 'This name already exists.');
        }
    }
    redirect('admin/categories.php');
}
$cats = q("SELECT c.*, (SELECT COUNT(*) FROM technicians t WHERE t.category_id = c.id AND t.status = 'approved') techs FROM categories c ORDER BY sort_order, name")->fetchAll();
admin_header('Services & fares', 'categories');
admin_card_start('Fare formula');
?>
<p class="text-sm text-slate-600">When a customer posts a request, the system calculates the distance to the <b>nearest online technician</b>: <code class="rounded bg-slate-100 px-2 py-1">Suggested = Base fare + (Per km × km)</code>, at least the <b>Minimum fare</b>. The customer can offer up to <?= (int)setting('min_offer_percent', 70) ?>% lower (change it in Settings). Then the technician can make a counter offer.</p>
<?php admin_card_end(); admin_card_start('Services'); ?>
<div class="overflow-x-auto"><table class="tbl bj-fares"><tr><th>Icon</th><th>Name</th><th>Base fare</th><th>Per km</th><th>Min fare</th><th>Order</th><th>Status</th><th>Techs</th><th>Example 3 km</th><th></th></tr>
<?php foreach (array_merge($cats, [['id' => 0, 'name' => '', 'icon' => 'fa-solid fa-toolbox', 'base_fare' => 300, 'per_km' => 40, 'min_fare' => 300, 'sort_order' => 99, 'status' => 'active', 'techs' => '']]) as $c): ?>
<tr><td colspan="10" class="!p-0"><form method="post" class="grid grid-cols-[50px_1.4fr_repeat(4,0.7fr)_0.9fr_0.5fr_0.8fr_auto] items-center gap-2 px-3 py-2"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
  <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-50 text-ink"><i class="<?= e($c['icon']) ?>"></i></span>
  <div><input class="field !py-2 text-sm" name="name" value="<?= e($c['name']) ?>" placeholder="<?= $c['id'] ? '' : '+ New service name' ?>"><input class="field mt-1 !py-1 text-xs" name="icon" value="<?= e($c['icon']) ?>" title="Font Awesome icon"></div>
  <input class="field !py-2 text-sm" name="base_fare" value="<?= e((float)$c['base_fare']) ?>"><input class="field !py-2 text-sm" name="per_km" value="<?= e((float)$c['per_km']) ?>"><input class="field !py-2 text-sm" name="min_fare" value="<?= e((float)$c['min_fare']) ?>"><input class="field !py-2 text-sm" name="sort_order" value="<?= (int)$c['sort_order'] ?>">
  <select class="field !py-2 text-sm" name="status"><option value="active" <?= $c['status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $c['status'] !== 'active' ? 'selected' : '' ?>>Hidden</option></select>
  <span class="text-sm"><?= e($c['techs']) ?></span><span class="text-sm font-bold"><?= $c['id'] ? money(fare_for_distance($c, 3)) : '' ?></span>
  <button class="btn <?= $c['id'] ? 'btn-dark' : 'btn-primary' ?> !px-3 !py-2 text-xs"><?= $c['id'] ? 'Save' : 'Add' ?></button></form></td></tr>
<?php endforeach; ?>
</table></div>
<p class="mt-2 text-xs text-slate-500">Columns: Icon · Name · Base fare · Per km · Min fare · Order · Status · Technicians · Price for 3 km</p>
<?php admin_card_end(); admin_footer();
