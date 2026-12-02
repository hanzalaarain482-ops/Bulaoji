<?php
// One-time BulaoJi updater: version 14. Turns the app to TESTING mode (the admin 24-hour lock is off in testing mode),
// adds version 14, then deletes this folder. Never touches the database rows other than the app mode setting,
// uploads/, storage data, core/config.local.php or .htaccess.
$hash = '651e9deb301485ba1bb0ba02fbd41393bd2c927c7124be5975066de8f150a777';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
@set_time_limit(300);
$src = __DIR__;
$dst = dirname(__DIR__);
if (!is_file($dst . '/core/versions.php') || !is_file($dst . '/core/bootstrap.php')) { echo "Stopped: the live site is older than expected.\n"; exit; }
if (!class_exists('ZipArchive')) { echo "Stopped: PHP zip extension missing.\n"; exit; }
require $dst . '/core/bootstrap.php';
require $dst . '/core/versions.php';
try {
    if (isset(bjv_state()['versions'][14])) { echo "Version 14 is already there.\n"; }
    else {
        [$ok, $msg] = bjv_install_update(14, $src . '/versions/v14.zip', 'Admin lock off in testing mode', '2026-12-02');
        echo $msg . "\n";
        if (!$ok && strpos($msg, 'stays on') === false) { echo "Errors, updater kept for another try.\n"; exit; }
    }
    set_setting('app_mode', 'testing');
    echo "App mode: testing.\n";
} catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\nNothing more was changed.\n"; exit; }
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
$rm(__DIR__);
echo "Updater removed.\nDONE\n";
