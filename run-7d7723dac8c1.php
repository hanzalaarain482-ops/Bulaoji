<?php
// One-time BulaoJi updater: technician 3-step verification + city franchises (25 files).
// Copies ./files over the live site in a safe order. If the App Features update (_v4update) is still
// waiting, the same files are also put into it, so whichever link is opened last the result is the same.
$hash = 'fef2bff5eeded100947ca391b948a2e3cd4adbabb62ae2c55760ae5102980663';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
$src = __DIR__ . '/files';
$dst = dirname(__DIR__);
$pending = is_dir($dst . '/_v4update') ? $dst . '/_v4update' : null;
$list = array_filter(array_map('trim', file(__DIR__ . '/order.txt')));
$n = 0; $err = [];
foreach ($list as $rel) {
    if (strpos($rel, '..') !== false || !is_file($src . '/' . $rel)) { $err[] = 'missing ' . $rel; continue; }
    foreach (array_filter([$pending, $dst]) as $root) {
        $to = $root . '/' . $rel;
        if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) { $err[] = 'mkdir ' . $to; continue; }
        if (!copy($src . '/' . $rel, $to)) { $err[] = 'copy ' . $to; } elseif ($root === $dst) { $n++; }
    }
}
if (function_exists('opcache_reset')) @opcache_reset();
echo "Copied: $n files\n";
echo $pending ? "Also updated the waiting App Features update.\n" : '';
echo $err ? "Errors:\n" . implode("\n", $err) . "\n" : "No errors\n";
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
if (!$err) { $rm(__DIR__); echo "Updater removed.\n"; }
echo "DONE\n";
