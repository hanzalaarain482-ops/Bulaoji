<?php
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
if (is_post()) {
    csrf_check();
    if (input('action') === 'delete') q('DELETE FROM contact_messages WHERE id = ?', [input_int('id')]);
    else q('UPDATE contact_messages SET is_read = 1 WHERE id = ?', [input_int('id')]);
    redirect('admin/messages.php');
}
$rows = q('SELECT * FROM contact_messages ORDER BY is_read, id DESC LIMIT 100')->fetchAll();
admin_header('Contact messages', 'messages');
?>
<div class="space-y-3">
<?php if (!$rows): ?><p class="text-slate-400">Koi message nahi.</p><?php endif; ?>
<?php foreach ($rows as $m): ?>
  <div class="rounded-2xl border <?= $m['is_read'] ? 'border-slate-200 bg-white' : 'border-brand-300 bg-brand-50' ?> p-5">
    <div class="flex flex-wrap items-center justify-between gap-2"><p class="font-extrabold text-ink"><?= e($m['name']) ?> <span class="font-semibold text-slate-500">· <?= e($m['subject']) ?></span></p><span class="text-xs text-slate-500"><?= e($m['created_at']) ?></span></div>
    <p class="text-sm text-slate-500"><?= $m['phone'] ? '<a class="underline" href="tel:' . e($m['phone']) . '">' . e($m['phone']) . '</a>' : '' ?> <?= $m['email'] ? '· <a class="underline" href="mailto:' . e($m['email']) . '">' . e($m['email']) . '</a>' : '' ?></p>
    <p class="mt-2 whitespace-pre-wrap text-sm"><?= e($m['message']) ?></p>
    <form method="post" class="mt-3 flex gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><?php if (!$m['is_read']): ?><button name="action" value="read" class="btn btn-light !py-1.5 text-xs">Parh liya</button><?php endif; ?><button name="action" value="delete" class="btn btn-danger !py-1.5 text-xs" onclick="return confirm('Delete?')">Delete</button></form>
  </div>
<?php endforeach; ?>
</div>
<?php admin_footer();
