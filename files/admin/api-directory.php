<?php
/**
 * Admin > API directory: the developer API master switch, a switch per MCP tool, developer access
 * requests (approve / reject / block) and their API keys. Super admin only.
 */
require_once __DIR__ . '/../core/bootstrap.php';
$me = require_role('admin');
dev_migrate();
$super = dev_is_super_admin($me);

if (is_post() && $super) {
    csrf_check();
    $action = input('action');
    $id = input_int('id');
    if ($action === 'api_switch') {
        set_setting('dev_api_on', input('on') === '1' ? '1' : '0');
        flash('ok', input('on') === '1' ? 'Developer API is ON. Approved developers can use their keys.' : 'Developer API is OFF. All keys stop working until you turn it on again.');
    } elseif ($action === 'tool_switch' && isset(dev_tools()[input('tool')])) {
        set_setting('dev_tool_off_' . input('tool'), input('on') === '1' ? '0' : '1');
        flash('ok', input('tool') . (input('on') === '1' ? ' is ON.' : ' is OFF.'));
    } elseif (in_array($action, ['approve', 'reject', 'block'], true) && $id) {
        $status = ['approve' => 'approved', 'reject' => 'rejected', 'block' => 'blocked'][$action];
        q('UPDATE dev_accounts SET status = ?, admin_note = ?, decided_by = ?, decided_at = NOW() WHERE id = ?', [$status, mb_substr(input('note'), 0, 255) ?: null, $me['id'], $id]);
        if ($status !== 'approved') {
            q("UPDATE dev_api_keys SET status = 'revoked' WHERE dev_id = ? AND status = 'active'", [$id]);
        }
        flash('ok', ['approved' => 'Approved. The developer can now create an API key.', 'rejected' => 'Request rejected.', 'blocked' => 'Developer blocked. Their keys were revoked.'][$status]);
    } elseif ($action === 'revoke_key' && $id) {
        q("UPDATE dev_api_keys SET status = 'revoked' WHERE id = ?", [$id]);
        flash('ok', 'Key revoked.');
    }
    redirect('admin/api-directory.php');
}

admin_header('API directory', 'api-directory');
if (!$super) {
    admin_card_start('API directory');
    echo '<p class="text-slate-600"><i class="fa-solid fa-lock"></i> Super admin only. Ask the super admin to approve developers and API keys.</p>';
    admin_card_end();
    admin_footer();
    exit;
}

$on = dev_api_on();
$devs = q('SELECT d.*, (SELECT COUNT(*) FROM dev_api_keys k WHERE k.dev_id = d.id AND k.status = \'active\') AS active_keys
    FROM dev_accounts d ORDER BY FIELD(d.status, \'pending\', \'approved\', \'rejected\', \'blocked\'), d.id DESC')->fetchAll();
$pending = array_filter($devs, static fn($d) => $d['status'] === 'pending');
$keys = q('SELECT k.*, d.name AS dev_name, (SELECT COUNT(*) FROM dev_api_log l WHERE l.key_id = k.id AND l.created_at > NOW() - INTERVAL 1 DAY) AS calls_today
    FROM dev_api_keys k JOIN dev_accounts d ON d.id = k.dev_id WHERE k.status = \'active\' ORDER BY k.id DESC')->fetchAll();
$usage = [];
foreach (q('SELECT tool, COUNT(*) n FROM dev_api_log WHERE created_at > NOW() - INTERVAL 7 DAY GROUP BY tool')->fetchAll() as $r) {
    $usage[$r['tool']] = (int)$r['n'];
}
$statusCls = ['pending' => 'bg-amber-100 text-amber-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800', 'blocked' => 'bg-slate-200 text-slate-700'];
?>
<div class="mb-6 flex flex-wrap items-center gap-4 rounded-2xl bg-white p-5 shadow-sm">
  <div class="min-w-0 flex-1">
    <h2 class="text-xl font-extrabold text-ink">Developer API &amp; MCP server</h2>
    <p class="mt-1 text-sm text-slate-500">Lets approved developers and AI assistants read orders and technicians. Read-only: no phone numbers, CNIC, addresses or live locations are shared.</p>
    <p class="mt-2 text-sm"><b>MCP URL:</b> <code class="break-all rounded bg-slate-100 px-2 py-1"><?= e(url('mcp/')) ?></code> · <b>Developer page:</b> <a class="font-bold underline" target="_blank" href="<?= e(url('developer/')) ?>"><?= e(url('developer/')) ?></a></p>
  </div>
  <form method="post" class="flex items-center gap-3"><?= csrf_field() ?><input type="hidden" name="action" value="api_switch"><input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
    <span class="text-sm font-extrabold <?= $on ? 'text-emerald-600' : 'text-slate-500' ?>"><?= $on ? 'ON' : 'OFF' ?></span>
    <button class="bjf-switch lg <?= $on ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $on ? 'true' : 'false' ?>" aria-label="<?= $on ? 'Turn off the developer API' : 'Turn on the developer API' ?>"></button>
  </form>
</div>

<?php admin_card_start('Access requests' . ($pending ? ' (' . count($pending) . ' waiting)' : '')); ?>
<?php if (!$devs): ?><p class="text-sm text-slate-500">No developers yet. Share the developer page link with anyone who should get access.</p><?php endif; ?>
<div class="space-y-3">
<?php foreach ($devs as $d): ?>
  <div class="rounded-xl border border-slate-200 p-4">
    <div class="flex flex-wrap items-start gap-3">
      <div class="min-w-0 flex-1">
        <p class="font-bold"><?= e($d['name']) ?><?= $d['company'] ? ' · ' . e($d['company']) : '' ?> <span class="ml-1 inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold <?= $statusCls[$d['status']] ?? '' ?>"><?= e(ucfirst($d['status'])) ?></span></p>
        <p class="text-sm text-slate-500"><?= e($d['email']) ?> · asked <?= e(time_ago($d['created_at'])) ?><?= $d['status'] === 'approved' ? ' · ' . (int)$d['active_keys'] . ' active key(s)' : '' ?></p>
        <p class="mt-2 text-sm text-slate-700"><?= nl2br(e($d['purpose'])) ?></p>
        <?php if ($d['admin_note']): ?><p class="mt-1 text-xs text-slate-500">Note: <?= e($d['admin_note']) ?></p><?php endif; ?>
      </div>
      <form method="post" class="flex flex-wrap items-center gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
        <?php if ($d['status'] !== 'approved'): ?><button name="action" value="approve" class="btn btn-green !px-3 !py-1.5 text-xs"><i class="fa-solid fa-check"></i> Approve</button><?php endif; ?>
        <?php if ($d['status'] === 'pending'): ?><input class="field !w-48 !py-1.5 text-xs" name="note" maxlength="255" placeholder="Reason (if rejecting)"><button name="action" value="reject" class="btn btn-light !px-3 !py-1.5 text-xs">Reject</button><?php endif; ?>
        <?php if ($d['status'] === 'approved'): ?><button name="action" value="block" class="btn btn-danger !px-3 !py-1.5 text-xs" onclick="return confirm('Block this developer? All their keys stop working.')">Block</button><?php endif; ?>
      </form>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php admin_card_end(); ?>

<?php admin_card_start('Active API keys'); ?>
<?php if (!$keys): ?><p class="text-sm text-slate-500">No active keys. Approved developers create their own keys on the developer page.</p><?php else: ?>
<table class="tbl"><tr><th>Developer</th><th>Key</th><th>Created</th><th>Last used</th><th>Calls (24 h)</th><th></th></tr>
<?php foreach ($keys as $k): ?><tr><td class="font-bold"><?= e($k['dev_name']) ?></td><td><?= e($k['label']) ?> <code class="rounded bg-slate-100 px-1.5 text-xs"><?= e($k['key_prefix']) ?>…</code></td><td><?= e(date('d M Y', strtotime($k['created_at']))) ?></td><td><?= $k['last_used_at'] ? e(time_ago($k['last_used_at'])) : 'never' ?></td><td><?= (int)$k['calls_today'] ?></td><td><form method="post" onsubmit="return confirm('Revoke this key?')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><button name="action" value="revoke_key" class="btn btn-danger !px-3 !py-1.5 text-xs">Revoke</button></form></td></tr><?php endforeach; ?>
</table>
<?php endif; ?>
<?php admin_card_end(); ?>

<?php admin_card_start('Tools in the MCP server'); ?>
<p class="mb-3 text-sm text-slate-500">Turn a tool off to hide it from every developer. Calls are counted for the last 7 days.</p>
<div class="grid gap-3 md:grid-cols-2">
<?php foreach (dev_tools() as $name => [$title, $desc]): $tOn = dev_tool_on($name); ?>
  <div class="flex items-center gap-3 rounded-xl border border-slate-200 p-4 <?= $tOn ? '' : 'opacity-60' ?>">
    <div class="min-w-0 flex-1">
      <p class="font-bold"><?= e($title) ?> <code class="ml-1 rounded bg-slate-100 px-1.5 text-xs"><?= e($name) ?></code></p>
      <p class="text-xs text-slate-500"><?= e($desc) ?></p>
      <p class="mt-1 text-xs font-bold text-slate-400"><?= $usage[$name] ?? 0 ?> calls</p>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="tool_switch"><input type="hidden" name="tool" value="<?= e($name) ?>"><input type="hidden" name="on" value="<?= $tOn ? '0' : '1' ?>">
      <button class="bjf-switch <?= $tOn ? 'is-on' : '' ?>" role="switch" aria-checked="<?= $tOn ? 'true' : 'false' ?>" aria-label="<?= e(($tOn ? 'Turn off ' : 'Turn on ') . $title) ?>"></button>
    </form>
  </div>
<?php endforeach; ?>
</div>
<?php admin_card_end(); admin_footer();
