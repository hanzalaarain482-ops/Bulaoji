<?php
// One-time BulaoJi updater: version 12 (new admin design). Adds version 12 and switches to it,
// unless the owner chose an older version in Admin > Versions. Then deletes this folder.
// Never touches the database, uploads/, storage data, core/config.local.php or .htaccess.
$hash = '1d16f301fecf3bba58aeb542696e7c2baa476cce8e280059e36ccac3e62d5821';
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
    if (isset(bjv_state()['versions'][12])) { echo "Version 12 is already there.\n"; }
    else {
        [$ok, $msg] = bjv_install_update(12, $src . '/versions/v12.zip', 'New admin design (sidebar groups, dashboard, phone menu)', '2026-12-02');
        echo $msg . "\n";
        if (!$ok && strpos($msg, 'stays on') === false) { echo "Errors, updater kept for another try.\n"; exit; }
    }
} catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\nNothing more was changed.\n"; exit; }
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
$rm(__DIR__);
echo "Updater removed.\nDONE\n";
