<?php
// One-time BulaoJi updater: Developer API + MCP server (Admin > Developers > API directory, /developer/, /mcp/).
// Copies ./files over the live site (keeps core/config.local.php, the site's .htaccess, uploads and storage data), then deletes this folder.
$hash = '19863b049a8ce6204def11873c37d56ffbb28df27c2bd25780c06b9c8263ec5b';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
$src = __DIR__ . '/files';
$dst = dirname(__DIR__);
$skip = ['core/config.local.php', '.htaccess', '.gitignore'];
$n = 0; $err = [];
// Safety: only update over the franchise version of the site (core/franchise.php must exist).
if (!is_file($dst . '/core/franchise.php')) { echo "Stopped: the live site is older than expected. Open the City franchises update first.\n"; exit; }
// New files first, core/bootstrap.php before core/layout/common.php, so the site never loads half an update.
$order = ['core/developer-api.php', 'mcp/index.php', 'mcp/.htaccess', 'developer/index.php', 'admin/api-directory.php', 'docs/DEVELOPER-API.md', 'docs/CHANGES.md', 'core/bootstrap.php', 'core/layout/common.php'];
foreach ($order as $rel) {
    $from = $src . '/' . $rel; $to = $dst . '/' . $rel;
    if (!is_file($from)) { $err[] = 'missing ' . $rel; continue; }
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) { $err[] = 'mkdir ' . dirname($rel); continue; }
    if (!copy($from, $to)) { $err[] = 'copy ' . $rel; } else { $n++; }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
