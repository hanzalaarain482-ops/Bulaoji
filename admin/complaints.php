<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    $c = q_one('SELECT * FROM complaints WHERE id = ?', [input_int('id')]);
    if ($c) {
        $status = in_array(input('status'), ['open', 'in_progress', 'resolved', 'closed'], true) ? input('status') : $c['status'];
        $reply = mb_substr(input('reply'), 0, 3000);
        q('UPDATE complaints SET status = ?, admin_reply = ? WHERE id = ?', [$status, $reply ?: $c['admin_reply'], $c['id']]);
        if ($c['user_id'] && in_array($c['user_role'], ['customer', 'technician'], true) && ($reply !== '' || $status !== $c['status'])) {
            notify($c['user_role'], (int)$c['user_id'], 'Complaint #' . $c['id'] . ' update', $reply !== '' ? mb_substr($reply, 0, 140) : 'Status: ' . $status, 'complaint.php', 'general');
        }
        if ($reply !== '' && $c['email']) {
            send_mail($c['email'], 'BulaoJi complaint #' . $c['id'], '<p>' . nl2br(e($reply)) . '</p>');
        }
        flash('ok', 'Complaint update ho gayi.');
    }
    redirect('admin/complaints.php?status=' . urlencode(input('filter', 'open')));
}
$status = input('status', 'open');
$params = [];
$w = '1';
if ($status !== 'all') { $w = 'c.status = ?'; $params[] = $status; }
$rows = q("SELECT c.*, u.name uname, u.phone uphone, t.name tname, t.phone tphone FROM complaints c LEFT JOIN users u ON c.user_role IN ('customer','admin') AND u.id = c.user_id LEFT JOIN technicians t ON c.user_role = 'technician' AND t.id = c.user_id WHERE $w ORDER BY c.id DESC LIMIT 100", $params)->fetchAll();
admin_header('Complaints', 'complaints');
?>
<div class="mb-4 flex flex-wrap gap-2"><?php foreach (['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed', 'all' => 'Sab'] as $k => $l): ?><a href="?status=<?= $k ?>" class="rounded-full px-4 py-2 text-sm font-bold <?= $status === $k ? 'bg-ink text-white' : 'bg-white text-slate-600 ring-1 ring-slate-200' ?>"><?= $l ?></a><?php endforeach; ?></div>
<?php if (!$rows): ?><p class="text-slate-400">Koi complaint nahi.</p><?php endif; ?>
<div class="space-y-4">
<?php foreach ($rows as $c): $who = $c['tname'] ?: ($c['uname'] ?: $c['name']); $phone = $c['tphone'] ?: ($c['uphone'] ?: $c['phone']); ?>
  <div id="c<?= (int)$c['id'] ?>" class="rounded-2xl border <?= input_int('id') === (int)$c['id'] ? 'border-brand-400' : 'border-slate-200' ?> bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-extrabold text-ink">#<?= (int)$c['id'] ?> · <?= e($c['issue_type']) ?></p><span class="text-xs font-semibold text-slate-500"><?= e($c['created_at']) ?></span></div>
    <p class="mt-1 text-sm text-slate-500"><?= e(ucfirst($c['user_role'])) ?>: <b><?= e($who) ?></b> · <?= e($phone) ?> <?= $c['email'] ? '· ' . e($c['email']) : '' ?> <?= $c['booking_id'] ? '· Order <a class="underline" href="' . e(url('admin/booking.php?id=' . $c['booking_id'])) . '">#' . (int)$c['booking_id'] . '</a>' : '' ?></p>
    <p class="mt-3 whitespace-pre-wrap rounded-xl bg-slate-50 p-3 text-sm"><?= e($c['message']) ?></p>
    <form method="post" class="mt-3 grid gap-2 md:grid-cols-[1fr_auto_auto]"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="filter" value="<?= e($status) ?>">
      <textarea class="field !py-2 text-sm" name="reply" rows="2" placeholder="Jawab likhein (customer/technician ko notification jayegi)"><?= e($c['admin_reply']) ?></textarea>
      <select class="field !py-2" name="status"><?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $s): ?><option <?= $c['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
      <button class="btn btn-dark !py-2">Save</button></form>
  </div>
<?php endforeach; ?>
</div>
<?php admin_footer();
