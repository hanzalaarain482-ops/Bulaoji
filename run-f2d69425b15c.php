<?php
// One-time BulaoJi updater: franchise panel v2 + Technician Features + app-only login + Urdu (includes the App Features update).
// Copies ./files over the live site (keeps core/config.local.php, the site's .htaccess, uploads and storage data), then deletes this folder.
$hash = 'df72735c1aa65cc40073e1245a09b0847ef190579b20371a84337fb0fa01edd5';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
$src = __DIR__ . '/files';
$dst = dirname(__DIR__);
$skip = ['core/config.local.php', '.htaccess', '.gitignore'];
$n = 0; $err = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
    if (in_array($rel, $skip, true)) continue;
    $to = $dst . '/' . $rel;
    if ($f->isDir()) { if (!is_dir($to) && !mkdir($to, 0755, true)) $err[] = 'mkdir ' . $rel; continue; }
    if (!copy($f->getPathname(), $to)) { $err[] = 'copy ' . $rel; } else { $n++; }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
if (is_dir($dst . '/_v6update')) echo "Note: the App Features update folder (_v6update) is still there. Do not open its link now; this update already includes it.\n";
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
