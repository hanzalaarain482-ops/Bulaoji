<?php
/**
 * Developer portal: request access, log in, and (after the super admin approves) create API keys
 * for the BulaoJi MCP server.
 */
require_once __DIR__ . '/../core/bootstrap.php';
dev_migrate();

$dev = dev_current();
$page = $dev ? 'home' : (input('p') === 'register' ? 'register' : 'login');
$error = '';
$old = ['name' => '', 'email' => '', 'company' => '', 'purpose' => ''];

if (is_post() && dev_api_on()) {
    csrf_check();
    $action = input('action');

    if ($action === 'register' && !$dev) {
        $page = 'register';
        foreach ($old as $k => $_) {
            $old[$k] = input($k);
        }
        $email = strtolower($old['email']);
        $pw = (string)($_POST['password'] ?? '');
        if ($spam = spam_blocked()) {
            $error = $spam;
        } elseif (mb_strlen($old['name']) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter your name and a valid email.';
        } elseif (mb_strlen($old['purpose']) < 10) {
            $error = 'Tell us in a sentence what you will build with the API.';
        } elseif ($p = password_problem($pw)) {
            $error = $p;
        } elseif (q_val('SELECT id FROM dev_accounts WHERE email = ?', [$email])) {
            $error = 'This email already has a developer account. Log in instead.';
        } else {
            q('INSERT INTO dev_accounts (name, email, company, purpose, password) VALUES (?, ?, ?, ?, ?)', [
                mb_substr($old['name'], 0, 150), mb_substr($email, 0, 190), mb_substr($old['company'], 0, 150) ?: null,
                mb_substr($old['purpose'], 0, 2000), password_hash($pw, PASSWORD_DEFAULT),
            ]);
            $id = (int)db()->lastInsertId();
            dev_notify_super_admins('New developer API request', $old['name'] . ' (' . $email . ') asked for API access.');
            dev_login($id);
            flash('ok', 'Request sent. The BulaoJi admin will review it. You can create an API key here once it is approved.');
            redirect('developer/');
        }
    }

    if ($action === 'login' && !$dev) {
        $email = strtolower(input('email'));
        $old['email'] = $email;
        $idKey = 'dev:' . $email;
        $d = q_one('SELECT * FROM dev_accounts WHERE email = ?', [$email]);
        if (login_blocked($idKey)) {
            $error = 'Too many wrong attempts. Try again after 15 minutes.';
        } elseif (!$d || !password_verify((string)($_POST['password'] ?? ''), (string)$d['password'])) {
            login_failed($idKey);
            $error = 'Email or password is wrong.';
        } elseif ($d['status'] === 'blocked') {
            $error = 'This developer account is blocked. Please contact BulaoJi.';
        } else {
            login_cleared($idKey);
            dev_login((int)$d['id']);
            redirect('developer/');
        }
    }

    if ($dev && $action === 'logout') {
        unset($_SESSION['dev_id']);
        redirect('developer/');
    }

    if ($dev && $action === 'create_key') {
        $key = dev_key_create((int)$dev['id'], input('label'));
        if ($key) {
            $_SESSION['dev_new_key'] = $key;
        } else {
            flash('error', $dev['status'] !== 'approved' ? 'Your access is not approved yet.' : 'You can have at most ' . DEV_MAX_KEYS . ' active keys. Revoke one first.');
        }
        redirect('developer/');
    }

    if ($dev && $action === 'revoke_key') {
        q("UPDATE dev_api_keys SET status = 'revoked' WHERE id = ? AND dev_id = ?", [input_int('id'), (int)$dev['id']]);
        flash('ok', 'Key revoked. It stops working right away.');
        redirect('developer/');
    }
}

$newKey = $_SESSION['dev_new_key'] ?? null;
unset($_SESSION['dev_new_key']);
$mcpUrl = url('mcp/');

bj_head('Developer API', ['no_i18n' => true]);
?>
<body class="min-h-[100dvh] bg-slate-100 text-slate-800 antialiased">
<header class="bg-ink text-white">
  <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-5 py-4">
    <a href="<?= e(url('index.php')) ?>"><?= bj_logo('text-xl', true) ?></a>
    <div class="flex items-center gap-3 text-sm font-bold">
      <span class="rounded-full bg-white/10 px-3 py-1"><i class="fa-solid fa-code"></i> Developers</span>
      <?php if ($dev): ?><form method="post"><?= csrf_field() ?><button name="action" value="logout" class="rounded-xl bg-white/10 px-3 py-1.5 hover:bg-white/20">Log out</button></form><?php endif; ?>
    </div>
  </div>
</header>
<main class="mx-auto max-w-3xl px-5 py-8">
<?php bj_flashes(); ?>
<?php if ($error): ?><div class="mb-4 rounded-2xl bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700"><i class="fa-solid fa-circle-exclamation mr-1"></i><?= e($error) ?></div><?php endif; ?>

<?php if (!dev_api_on()): ?>
  <section class="rounded-2xl bg-white p-6 text-center shadow-sm">
    <p class="text-4xl">🔒</p>
    <h1 class="mt-3 text-2xl font-extrabold text-ink">The developer API is closed</h1>
    <p class="mt-2 text-slate-500">BulaoJi is not accepting API requests right now. Please check again later.</p>
  </section>

<?php elseif ($page === 'login'): ?>
  <h1 class="text-3xl font-extrabold text-ink">BulaoJi Developer API</h1>
  <p class="mt-2 text-slate-500">Connect your app or AI assistant to BulaoJi orders and technicians with our MCP server. Access is approved by the BulaoJi admin.</p>
  <section class="mt-6 rounded-2xl bg-white p-6 shadow-sm">
    <h2 class="mb-4 text-lg font-extrabold text-ink">Log in</h2>
    <form method="post" class="space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="login">
      <div><label class="label" for="email">Email</label><input id="email" class="field" type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" autocomplete="current-password" required></div>
      <button class="btn btn-primary w-full">Log in <i class="fa-solid fa-arrow-right"></i></button>
    </form>
    <p class="mt-5 text-center text-sm text-slate-500">New here? <a class="font-extrabold text-ink underline" href="?p=register">Request API access</a></p>
  </section>

<?php elseif ($page === 'register'): ?>
  <h1 class="text-3xl font-extrabold text-ink">Request API access</h1>
  <p class="mt-2 text-slate-500">Tell us who you are and what you will build. The BulaoJi admin reviews every request. After approval you can create your API key.</p>
  <section class="mt-6 rounded-2xl bg-white p-6 shadow-sm">
    <form method="post" class="space-y-4"><?= csrf_field() ?><?= spam_field() ?><input type="hidden" name="action" value="register">
      <div class="grid gap-4 md:grid-cols-2">
        <div><label class="label" for="name">Your name</label><input id="name" class="field" name="name" value="<?= e($old['name']) ?>" required></div>
        <div><label class="label" for="company">Company (optional)</label><input id="company" class="field" name="company" value="<?= e($old['company']) ?>"></div>
      </div>
      <div><label class="label" for="email">Email</label><input id="email" class="field" type="email" name="email" value="<?= e($old['email']) ?>" autocomplete="email" required></div>
      <div><label class="label" for="purpose">What will you build?</label><textarea id="purpose" class="field" name="purpose" rows="3" required placeholder="For example: a dashboard for our office that shows today's orders."><?= e($old['purpose']) ?></textarea></div>
      <div><label class="label" for="password">Password</label><input id="password" class="field" type="password" name="password" autocomplete="new-password" minlength="6" required></div>
      <button class="btn btn-primary w-full">Send request</button>
    </form>
    <p class="mt-5 text-center text-sm text-slate-500">Already have an account? <a class="font-extrabold text-ink underline" href="?p=login">Log in</a></p>
  </section>

<?php else: ?>
  <?php $keys = q('SELECT * FROM dev_api_keys WHERE dev_id = ? ORDER BY status = \'active\' DESC, id DESC', [(int)$dev['id']])->fetchAll(); ?>
  <h1 class="text-3xl font-extrabold text-ink">Hi <?= e(dev_first_name($dev['name'])) ?></h1>

  <?php if ($dev['status'] === 'pending'): ?>
    <section class="mt-6 rounded-2xl bg-amber-50 p-5 text-amber-900 ring-1 ring-amber-200">
      <p class="font-extrabold"><i class="fa-solid fa-hourglass-half"></i> Waiting for approval</p>
      <p class="mt-1 text-sm">Your request was sent on <?= e(date('d M Y', strtotime($dev['created_at']))) ?>. The BulaoJi admin will review it. Once approved, you can create your API key on this page.</p>
    </section>
  <?php elseif ($dev['status'] === 'rejected'): ?>
    <section class="mt-6 rounded-2xl bg-rose-50 p-5 text-rose-900 ring-1 ring-rose-200">
      <p class="font-extrabold"><i class="fa-solid fa-circle-xmark"></i> Request not approved</p>
      <p class="mt-1 text-sm"><?= $dev['admin_note'] ? e($dev['admin_note']) : 'The BulaoJi admin did not approve this request. Contact BulaoJi if you have questions.' ?></p>
    </section>
  <?php else: ?>
    <section class="mt-6 rounded-2xl bg-emerald-50 p-5 text-emerald-900 ring-1 ring-emerald-200">
      <p class="font-extrabold"><i class="fa-solid fa-circle-check"></i> Access approved</p>
      <p class="mt-1 text-sm">You can create up to <?= DEV_MAX_KEYS ?> API keys. Keep them secret: anyone with a key can read BulaoJi orders and technicians.</p>
    </section>

    <?php if ($newKey): ?>
      <section class="mt-6 rounded-2xl bg-ink p-5 text-white">
        <p class="font-extrabold"><i class="fa-solid fa-key"></i> Your new API key</p>
        <p class="mt-1 text-sm text-slate-300">Copy it now. For your safety it is shown only once.</p>
        <div class="mt-3 flex gap-2"><input id="newKey" class="field !py-2 font-mono text-sm" readonly value="<?= e($newKey) ?>"><button type="button" class="btn btn-primary !py-2" onclick="navigator.clipboard.writeText(document.getElementById('newKey').value);this.textContent='Copied'">Copy</button></div>
      </section>
    <?php endif; ?>

    <section class="mt-6 rounded-2xl bg-white p-5 shadow-sm">
      <h2 class="mb-3 text-lg font-extrabold text-ink">API keys</h2>
      <?php if (!$keys): ?><p class="text-sm text-slate-500">No keys yet.</p><?php endif; ?>
      <div class="space-y-2">
      <?php foreach ($keys as $k): ?>
        <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 px-4 py-3 <?= $k['status'] !== 'active' ? 'opacity-50' : '' ?>">
          <div class="min-w-0 flex-1">
            <p class="font-bold"><?= e($k['label']) ?> <code class="ml-1 rounded bg-slate-100 px-2 py-0.5 text-xs"><?= e($k['key_prefix']) ?>…</code></p>
            <p class="text-xs text-slate-500">Created <?= e(date('d M Y', strtotime($k['created_at']))) ?> · <?= $k['last_used_at'] ? 'last used ' . e(time_ago($k['last_used_at'])) : 'never used' ?><?= $k['status'] !== 'active' ? ' · revoked' : '' ?></p>
          </div>
          <?php if ($k['status'] === 'active'): ?><form method="post" onsubmit="return confirm('Revoke this key? Apps using it will stop working.')"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"><button name="action" value="revoke_key" class="btn btn-danger !px-3 !py-1.5 text-xs">Revoke</button></form><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
      <form method="post" class="mt-4 flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="action" value="create_key"><input class="field !w-64 !py-2" name="label" maxlength="80" placeholder="Key name, e.g. Office dashboard"><button class="btn btn-dark !py-2"><i class="fa-solid fa-plus"></i> Create API key</button></form>
    </section>

    <section class="mt-6 rounded-2xl bg-white p-5 shadow-sm">
      <h2 class="mb-3 text-lg font-extrabold text-ink">How to connect</h2>
      <p class="text-sm"><b>MCP server URL:</b> <code class="break-all rounded bg-slate-100 px-2 py-1"><?= e($mcpUrl) ?></code></p>
      <p class="mt-2 text-sm"><b>Header:</b> <code class="rounded bg-slate-100 px-2 py-1">Authorization: Bearer YOUR_KEY</code></p>
      <p class="mt-4 text-sm font-bold">Test with curl</p>
      <pre class="mt-1 overflow-x-auto rounded-xl bg-slate-900 p-3 text-xs text-slate-100">curl -s <?= e($mcpUrl) ?> \
  -H "Authorization: Bearer YOUR_KEY" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"list_orders","arguments":{"limit":5}}}'</pre>
      <p class="mt-4 text-sm font-bold">Add to an MCP client (Claude Code)</p>
      <pre class="mt-1 overflow-x-auto rounded-xl bg-slate-900 p-3 text-xs text-slate-100">claude mcp add --transport http bulaoji <?= e($mcpUrl) ?> --header "Authorization: Bearer YOUR_KEY"</pre>
      <p class="mt-4 text-sm font-bold">Tools (read-only)</p>
      <ul class="mt-1 space-y-1 text-sm">
        <?php foreach (dev_tools() as $name => [$title, $desc]): if (!dev_tool_on($name)) { continue; } ?>
          <li><code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-bold"><?= e($name) ?></code> <?= e($desc) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="mt-3 text-xs text-slate-500">Limit: <?= DEV_RATE_PER_MIN ?> tool calls a minute per key. Phone numbers, CNIC, addresses and live locations are never shared.</p>
    </section>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
