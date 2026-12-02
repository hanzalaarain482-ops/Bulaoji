<?php
// One-time BulaoJi updater: AI verification + fraud detection (Admin > People > AI Verification Center, my-verification.php).
// Backs up every file it replaces to storage/backup-ai-verification-<time>/, copies ./files over the live site
// (never touches core/config.local.php, .htaccess, uploads or storage data), then deletes this folder.
$hash = 'b66f59b15aceef8a50c9712b4edfce7b718d2a55eb6876e2fb2cbf6bd7fa318c';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
$src = __DIR__ . '/files';
$dst = dirname(__DIR__);
if (!is_file($dst . '/core/developer-api.php') || !is_file($dst . '/core/franchise.php')) { echo "Stopped: the live site is older than expected.\n"; exit; }
// ai-verify.php first, then bootstrap.php (which loads it), then the files that call it.
$order = ['core/ai-verify.php', 'core/bootstrap.php', 'core/newfeatures.php', 'core/franchise.php', 'core/finance.php', 'core/account-delete.php', 'core/layout/common.php',
    'admin/ai-verification.php', 'admin/technician.php', 'my-verification.php', 'cron/ai-verify.php', 'register.php', 'technician/register.php', 'technician/documents.php',
    'customer/profile.php', 'docs/AI-VERIFICATION.md'];
$bk = $dst . '/storage/backup-ai-verification-' . date('Ymd-His');
$n = 0; $err = [];
foreach ($order as $rel) {
    $from = $src . '/' . $rel; $to = $dst . '/' . $rel;
    if (!is_file($from)) { $err[] = 'missing ' . $rel; continue; }
    if (is_file($to)) { @mkdir(dirname($bk . '/' . $rel), 0755, true); @copy($to, $bk . '/' . $rel); }
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) { $err[] = 'mkdir ' . dirname($rel); continue; }
    if (!copy($from, $to)) { $err[] = 'copy ' . $rel; } else { $n++; }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo "Backup of the old files: storage/" . basename($bk) . "\n";
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
