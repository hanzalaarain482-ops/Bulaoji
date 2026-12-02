<?php
/**
 * Admin > Versions: every update of the site is kept. Switch the live site to any version and back.
 * Works with every version of the site (it only needs core/bootstrap.php and admin_header()).
 * Bookmark it: /admin/versions.php
 */
require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/versions.php';
$me = require_role('admin');
if (function_exists('fr_admin_city') && fr_admin_city() !== null) {
    http_response_code(403);
    exit('Only the main admin can change the site version.');
}

if (is_post()) {
    csrf_check();
    $n = (int)($_POST['n'] ?? 0);
    if (($_POST['action'] ?? '') === 'activate') {
        [$ok, $msg] = bjv_activate($n, (string)($me['name'] ?? 'admin'));
        flash($ok ? 'ok' : 'error', $msg);
    }
    redirect('admin/versions.php');
}

$s = bjv_state();
$latest = bjv_latest($s);
$active = (int)$s['active'];
admin_header('Versions', 'versions');
?>
<style>
.bjv-ver { display: flex; align-items: center; gap: .9rem; border-radius: 1.1rem; background: #fff; padding: .9rem 1rem; border: 1.5px solid #e2e8f0; }
.bjv-ver + .bjv-ver { margin-top: .6rem; }
.bjv-ver.is-live { border-color: #10b981; box-shadow: 0 0 0 4px rgba(16,185,129,.12); }
.bjv-num { display: grid; place-items: center; width: 3rem; height: 3rem; flex: none; border-radius: .9rem; background: #f1f5f9; font-weight: 800; color: #1e1b4b; }
.bjv-ver.is-live .bjv-num { background: #10b981; color: #fff; }
@media (max-width: 639px) { .bjv-ver { flex-wrap: wrap; } .bjv-ver form { width: 100%; } .bjv-ver form .btn { width: 100%; } }
</style>
<div class="mb-4 rounded-2xl bg-white p-5 shadow-sm">
  <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Live now</p>
  <p class="mt-1 text-2xl font-extrabold text-ink"><?= $active ? 'Version ' . $active : 'Not set' ?><?php if ($active && isset($s['versions'][$active])): ?> <span class="text-base font-bold text-slate-500">· <?= e($s['versions'][$active]['name']) ?></span><?php endif; ?></p>
  <?php if (!empty($s['pinned'])): ?>
    <p class="mt-2 rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-900"><i class="fa-solid fa-thumbtack"></i> You chose this version. New updates will be added to the list but will <b>not</b> go live until you switch to them here.</p>
  <?php else: ?>
    <p class="mt-2 text-sm text-slate-600">You are on the newest version. A new update goes live by itself. If you switch to an older version, the site stays on it until you switch back.</p>
  <?php endif; ?>
  <p class="mt-2 text-xs text-slate-500">Switching changes only program files. Your data (orders, users, technicians), uploads, keys and passwords stay as they are. Before every switch the current files are saved. Bookmark this page: <b><?= e(url('admin/versions.php')) ?></b></p>
</div>
<?php foreach (array_reverse($s['versions'], true) as $n => $v): $isLive = (int)$n === $active; ?>
  <div class="bjv-ver <?= $isLive ? 'is-live' : '' ?>">
    <span class="bjv-num">v<?= (int)$n ?></span>
    <div class="min-w-0 flex-1">
      <p class="font-extrabold text-ink"><?= e($v['name']) ?><?php if ((int)$n === $latest): ?> <span class="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-extrabold text-sky-700">NEWEST</span><?php endif; ?><?php if ($isLive): ?> <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-700">LIVE</span><?php endif; ?></p>
      <p class="text-xs text-slate-500"><?= e($v['date']) ?><?= $v['note'] ? ' · ' . e($v['note']) : '' ?></p>
      <?php if (!empty($v['warn'])): ?><p class="mt-1 text-xs font-bold text-rose-600"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($v['warn']) ?></p><?php endif; ?>
    </div>
    <?php if (!$isLive): ?>
      <form method="post" onsubmit="return confirm(<?= e(json_encode('Make version ' . $n . ' live now?' . (!empty($v['warn']) ? "\n\n" . $v['warn'] : ''))) ?>)"><?= csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="n" value="<?= (int)$n ?>">
        <button class="btn <?= (int)$n === $latest ? 'btn-primary' : 'btn-light' ?> !py-2 text-sm"><i class="fa-solid fa-rotate"></i> Make live</button>
      </form>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<?php if (!$s['versions']): ?><p class="py-10 text-center text-slate-400">No versions saved yet.</p><?php endif; ?>
<?php admin_footer(); ?>
