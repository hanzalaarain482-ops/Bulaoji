<?php
/** Shared notifications list for customer and technician apps. Expects $me. */
if (is_post()) {
    csrf_check();
    q('UPDATE notifications SET is_read = 1 WHERE user_type = ? AND user_id = ?', [$me['type'], $me['id']]);
    redirect($me['type'] . '/notifications.php');
}
$items = q('SELECT * FROM notifications WHERE user_type = ? AND user_id = ? ORDER BY id DESC LIMIT 60', [$me['type'], $me['id']])->fetchAll();
$icons = ['chat' => 'fa-message', 'booking' => 'fa-route', 'offer' => 'fa-tags', 'request' => 'fa-bolt', 'fee' => 'fa-wallet', 'review' => 'fa-star', 'missed_call' => 'fa-phone-slash', 'account' => 'fa-user-check'];
app_header('Notifications', ['back' => home_for($me['type']), 'title_right' => '<form method="post">' . csrf_field() . '<button class="text-xs font-bold text-slate-500">Sab parh liye</button></form>']);
?>
<div class="card mb-4 flex items-center gap-3 p-4" id="pushBox">
  <span class="grid h-11 w-11 place-items-center rounded-2xl bg-brand-100 text-ink"><i class="fa-solid fa-bell"></i></span>
  <p class="flex-1 text-sm font-semibold text-slate-600">Messages, calls aur orders ki notifications phone par paayein</p>
  <button class="btn btn-dark !px-4 !py-2 text-sm" onclick="BJ.askNotifications().then(function(p){if(p==='granted')document.getElementById('pushBox').remove()})">On karein</button>
</div>
<script>if ('Notification' in window && Notification.permission === 'granted') document.getElementById('pushBox').remove();</script>
<?php if (!$items): ?><p class="py-16 text-center text-slate-400">Koi notification nahi</p><?php endif; ?>
<div class="space-y-2">
<?php foreach ($items as $n): ?>
  <a href="<?= e($n['link'] ? url($n['link']) : '#') ?>" class="flex gap-3 rounded-2xl p-4 <?= $n['is_read'] ? 'bg-white' : 'bg-brand-50 ring-1 ring-brand-200' ?>">
    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl bg-white text-ink shadow-sm"><i class="fa-solid <?= $icons[$n['type']] ?? 'fa-bell' ?>"></i></span>
    <span class="min-w-0 flex-1"><span class="block text-sm font-extrabold text-ink"><?= e($n['title']) ?></span><span class="block text-sm text-slate-600"><?= e($n['message']) ?></span><span class="mt-1 block text-[11px] font-semibold text-slate-400"><?= e(time_ago($n['created_at'])) ?></span></span>
  </a>
<?php endforeach; ?>
</div>
<?php app_footer('');
