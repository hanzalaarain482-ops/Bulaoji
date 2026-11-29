<?php
// One-time BulaoJi updater (v3 + new features): copies ./files over the live site (keeps core/config.local.php, uploads, storage data), then deletes this folder.
$hash = '7588c2aa34ed376aa2d673e4b97e71dccf83e63b69d096acf267e496a039a08d';
header('Cache-Control: no-store, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store, no-cache, private');
$src = __DIR__ . '/files';
$dst = dirname(__DIR__);
$skip = ['core/config.local.php'];
$n = 0; $err = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = substr($f->getPathname(), strlen($src) + 1);
    if (in_array($rel, $skip, true)) continue;
    $to = $dst . '/' . $rel;
    if ($f->isDir()) { if (!is_dir($to) && !mkdir($to, 0755, true)) $err[] = 'mkdir ' . $rel; continue; }
    if (!copy($f->getPathname(), $to)) { $err[] = 'copy ' . $rel; } else { $n++; }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
// remove this folder
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
