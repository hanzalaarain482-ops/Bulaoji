<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('technician');
feature_require('parts');
$t = current_technician();
$delivery = (int)setting('nf_parts_delivery', 150);
if (is_post()) {
    csrf_check();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = q_one("SELECT * FROM nf_parts WHERE id = ? AND status = 'active' FOR UPDATE", [input_int('part')]);
        $qty = max(1, min(50, input_int('qty', 1)));
        $addr = mb_substr(input('address'), 0, 300);
        if (!$p) {
            throw new RuntimeException('Part nahi mila.');
        }
        if ((int)$p['stock'] < $qty) {
            throw new RuntimeException('Stock mein sirf ' . (int)$p['stock'] . ' hain.');
        }
        if ($addr === '') {
            throw new RuntimeException('Delivery ka pata likhein.');
        }
        q('UPDATE nf_parts SET stock = stock - ? WHERE id = ?', [$qty, $p['id']]);
        q('INSERT INTO nf_part_orders (technician_id, part_id, qty, price, total, address, note) VALUES (?, ?, ?, ?, ?, ?, ?)', [$me['id'], $p['id'], $qty, $p['price'], $p['price'] * $qty + $delivery, $addr, mb_substr(input('note'), 0, 300) ?: null]);
        $pdo->commit();
        notify_admins('Parts order: ' . $qty . ' x ' . $p['name'], $t['name'] . ' · ' . $addr, 'admin/nf-parts.php');
        flash('ok', 'Order ho gaya! Delivery par ' . money($p['price'] * $qty + $delivery) . ' cash ada karein.');
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        flash('error', $e->getMessage());
    }
    redirect('technician/parts.php');
}
$parts = q("SELECT p.*, c.name cat FROM nf_parts p LEFT JOIN categories c ON c.id = p.category_id WHERE p.status = 'active' ORDER BY (p.category_id = ?) DESC, c.name, p.name", [(int)$t['category_id']])->fetchAll();
$orders = q('SELECT o.*, p.name FROM nf_part_orders o JOIN nf_parts p ON p.id = o.part_id WHERE o.technician_id = ? AND o.is_demo = 0 ORDER BY o.id DESC LIMIT 20', [$me['id']])->fetchAll();
app_header('Spare parts', ['back' => 'technician/profile.php']);
?>
<?php if ($orders): ?>
<div class="card mb-4 p-4"><p class="font-extrabold text-ink">Mere orders</p>
  <div class="mt-2 divide-y divide-slate-100"><?php foreach ($orders as $o): ?><div class="flex items-center justify-between py-2 text-sm"><span><b><?= (int)$o['qty'] ?> x <?= e($o['name']) ?></b><br><span class="text-xs text-slate-500">#<?= (int)$o['id'] ?> · <?= e(time_ago($o['created_at'])) ?></span></span><span class="text-right"><b><?= money($o['total']) ?></b><br><span class="text-xs font-bold <?= $o['status'] === 'delivered' ? 'text-emerald-600' : ($o['status'] === 'cancelled' ? 'text-slate-400' : 'text-amber-600') ?>"><?= e(['pending' => 'Tayyar ho raha', 'dispatched' => 'Raste mein 🚚', 'delivered' => 'Mil gaya ✅', 'cancelled' => 'Cancel'][$o['status']] ?? $o['status']) ?></span></span></div><?php endforeach; ?></div>
</div>
<?php endif; ?>
<p class="mb-3 text-sm text-slate-500">Kaam ke liye part chahiye? Yahan se order karein, BulaoJi aap tak pohanchayega. Cash on delivery · delivery <?= money($delivery) ?>.</p>
<div class="grid grid-cols-2 gap-3">
<?php foreach ($parts as $p): ?>
  <button type="button" class="card overflow-hidden text-left active:scale-[.99]" onclick="orderPart(<?= (int)$p['id'] ?>, <?= e(json_encode($p['name'])) ?>, <?= (float)$p['price'] ?>, <?= (int)$p['stock'] ?>)" <?= (int)$p['stock'] <= 0 ? 'disabled' : '' ?>>
    <?php if ($p['image']): ?><img src="<?= e(upload_url($p['image'])) ?>" class="h-24 w-full object-cover" alt=""><?php else: ?><div class="grid h-24 place-items-center bg-slate-100 text-3xl text-slate-300"><i class="fa-solid fa-gear"></i></div><?php endif; ?>
    <div class="p-3"><p class="text-sm font-extrabold leading-tight text-ink"><?= e($p['name']) ?></p><p class="mt-1 text-xs text-slate-500"><?= e($p['cat'] ?: 'Aam') ?></p><p class="mt-1 font-extrabold text-ink"><?= money($p['price']) ?> <span class="text-xs font-semibold text-slate-400">/ <?= e($p['unit']) ?></span></p><p class="text-[11px] font-bold <?= (int)$p['stock'] > 0 ? 'text-emerald-600' : 'text-rose-600' ?>"><?= (int)$p['stock'] > 0 ? 'Stock: ' . (int)$p['stock'] : 'Khatam' ?></p></div>
  </button>
<?php endforeach; ?>
</div>
<div id="pModal" class="fixed inset-0 z-50 hidden items-end justify-center bg-black/40">
  <form method="post" class="w-full max-w-[480px] rounded-t-[2rem] bg-white p-6 bj-in"><?= csrf_field() ?><input type="hidden" name="part" id="pId">
    <h3 id="pName" class="text-lg font-extrabold text-ink"></h3><p id="pPrice" class="text-sm text-slate-500"></p>
    <label class="label mt-4">Kitne</label><input class="field" type="number" name="qty" id="pQty" value="1" min="1" max="50">
    <label class="label mt-3">Delivery ka pata</label><input class="field" name="address" id="pAddr" required placeholder="Dukaan / ghar / job ki jagah">
    <label class="label mt-3">Note (optional)</label><input class="field" name="note" placeholder="Masalan: 2 baje se pehle">
    <p id="pTotal" class="mt-3 text-center font-extrabold text-ink"></p>
    <div class="mt-4 grid grid-cols-2 gap-3"><button type="button" class="btn btn-light" onclick="closeP()">Wapas</button><button class="btn btn-primary">Order karein</button></div>
  </form>
</div>
<?php ob_start(); ?>
<script>
var P = { price: 0, del: <?= $delivery ?> };
function closeP() { var m = document.getElementById('pModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
function paintT() { document.getElementById('pTotal').textContent = 'Kul: ' + BJ.money(P.price * (Number(document.getElementById('pQty').value) || 1) + P.del) + ' (delivery samait)'; }
function orderPart(id, name, price, stock) {
  P.price = price; document.getElementById('pId').value = id; document.getElementById('pName').textContent = name;
  document.getElementById('pPrice').textContent = BJ.money(price) + ' · stock ' + stock; document.getElementById('pQty').max = stock; paintT();
  var a = document.getElementById('pAddr'); if (!a.value) BJ.locateOnce().then(function (p) { BJ.reverseGeocode(p.lat, p.lng).then(function (x) { if (x && !a.value) a.value = x; }); }).catch(function () {});
  var m = document.getElementById('pModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
document.getElementById('pQty').addEventListener('input', paintT);
</script>
<?php app_footer('profile', ['scripts' => ob_get_clean()]);
