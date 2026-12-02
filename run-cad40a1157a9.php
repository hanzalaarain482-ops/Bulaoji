<?php
// One-time BulaoJi updater: version 13 (app API for the Android apps, website login hidden when app-only).
// Adds version 13 and switches to it, unless the owner chose an older version in Admin > Versions. Then deletes this folder.
// Never touches the database, uploads/, storage data, core/config.local.php or .htaccess.
$hash = 'cc9c609f334b8c6ff690201828b205a68e2835f4f8345d0468533dbe0bca044c';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
@set_time_limit(300);
$src = __DIR__;
$dst = dirname(__DIR__);
if (!is_file($dst . '/core/versions.php') || !is_file($dst . '/core/bootstrap.php')) { echo "Stopped: the live site is older than expected.\n"; exit; }
if (!class_exists('ZipArchive')) { echo "Stopped: PHP zip extension missing.\n"; exit; }
require $dst . '/core/versions.php';
try {
    if (isset(bjv_state()['versions'][13])) { echo "Version 13 is already there.\n"; }
    else {
        [$ok, $msg] = bjv_install_update(13, $src . '/versions/v13.zip', 'App API for the Android apps + app-only login', '2026-12-02');
        echo $msg . "\n";
        if (!$ok && strpos($msg, 'stays on') === false) { echo "Errors, updater kept for another try.\n"; exit; }
    }
} catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\nNothing more was changed.\n"; exit; }
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
$rm(__DIR__);
echo "Updater removed.\nDONE\n";
