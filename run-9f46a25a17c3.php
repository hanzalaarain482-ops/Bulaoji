<?php
// One-time BulaoJi updater: version 15 = everything staged: responsive admin + site, simplified App Features,
// website login hidden when app-only, app API for the Android apps, admin lock off in testing mode,
// CNIC card reader + duplicate NIC alert. Adds version 15 and switches to it (unless the owner chose an
// older version in Admin > Versions), removes the old step-14 updater folder, then deletes this folder.
// Never touches the database, uploads/, storage data, core/config.local.php or .htaccess.
$hash = '32c89246e5865bb5c387e5ac10c8c5ef40d97b9b64684e3f1c764bca73a65f94';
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
    if (isset(bjv_state()['versions'][15])) { echo "Version 15 is already there.\n"; }
    else {
        [$ok, $msg] = bjv_install_update(15, $src . '/versions/v15.zip', 'CNIC card reader, app API, responsive design, app-only login', '2026-12-02');
        echo $msg . "\n";
        if (!$ok && strpos($msg, 'stays on') === false) { echo "Errors, updater kept for another try.\n"; exit; }
    }
} catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\nNothing more was changed.\n"; exit; }
// the old step-14 updater folder is not needed any more (it would install older code)
$old = $dst . '/_v14testing';
if (is_dir($old)) {
    $rmx = function ($p) use (&$rmx) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rmx($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
    $rmx($old); echo "Removed the old step-14 folder.\n";
}
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
$rm(__DIR__);
echo "Updater removed.\nDONE\n";
