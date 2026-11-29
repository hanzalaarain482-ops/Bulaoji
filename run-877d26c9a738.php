<?php
// One-time BulaoJi updater (App Features + time-of-day pricing + auto messages):
// copies this folder over the live site (keeps core/config.local.php, the site's own .htaccess, uploads and storage data), then deletes this folder.
$hash = '3b35a5881324b5bb977c5528039e9cb441d92a81f981c3027c0731411bfa0a15';
header('Cache-Control: no-store, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
$src = __DIR__;
$dst = dirname(__DIR__);
$skip = ['core/config.local.php', '.htaccess', '.gitignore', basename(__FILE__)];
$n = 0; $err = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
    if (in_array($rel, $skip, true) || $rel === '.git' || strpos($rel, '.git/') === 0) continue;
    $to = $dst . '/' . $rel;
    if ($f->isDir()) { if (!is_dir($to) && !mkdir($to, 0755, true)) $err[] = 'mkdir ' . $rel; continue; }
    if (!copy($f->getPathname(), $to)) { $err[] = 'copy ' . $rel; } else { $n++; }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
