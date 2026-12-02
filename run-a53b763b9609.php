<?php
// One-time BulaoJi updater: version 11 (responsive pass, simple App Features, AI reasons) + Versions page.
// 1) saves the files that are live now as version 10, 2) adds versions 1-9 and 11, 3) switches to 11
// (unless the owner already chose an older version), 4) deletes this folder.
// Never touches the database, uploads/, storage data, core/config.local.php or .htaccess.
$hash = '5b23f9c115deac2de2ad3d7698098e97e470cad0b35b82a1ac8a1ef652c22113';
header('Cache-Control: no-store, no-cache, private');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
header('Content-Type: text/plain; charset=utf-8');
@set_time_limit(300);
$src = __DIR__;
$dst = dirname(__DIR__);
if (!is_file($dst . '/core/ai-verify.php') || !is_file($dst . '/core/bootstrap.php')) { echo "Stopped: the live site is older than expected.\n"; exit; }
if (!class_exists('ZipArchive')) { echo "Stopped: PHP zip extension missing.\n"; exit; }
foreach (['core/versions.php', 'admin/versions.php'] as $rel) {
    if (!copy($src . '/mgr/' . $rel, $dst . '/' . $rel)) { echo "Stopped: could not copy $rel\n"; exit; }
}
require $dst . '/core/versions.php';
$names = [
    1 => ['BulaoJi v2 base', '2026-11-28', 'First PHP version', 'Old: no security fixes. Use only for a quick look.'],
    2 => ['v3: payments, wallet, SOS, promos, OTP, surge', '2026-11-28', '', 'Old: no security fixes. Use only for a quick look.'],
    3 => ['Account deletion + privacy policy', '2026-11-28', '', 'Old: no security fixes. Use only for a quick look.'],
    4 => ['22 new features (New Features switchboard)', '2026-11-29', '', 'Old: no security fixes. Use only for a quick look.'],
    5 => ['Security hardening + admin secret door', '2026-11-29', '', ''],
    6 => ['English UI, App Features, time pricing, technician verification, city franchise', '2026-11-29', '', ''],
    7 => ['Franchise panel v2 + fuller Urdu', '2026-12-01', '', ''],
    8 => ['Developer API + MCP server', '2026-12-01', '', ''],
    9 => ['UI polish (mobile admin, fares table)', '2026-12-01', '', ''],
    11 => ['Responsive site, simple App Features, AI reasons + auto decisions, Versions page', '2026-12-02', '', ''],
];
try {
    $s = bjv_state();
    if (!isset($s['versions'][10])) {
        $v = bjv_snapshot(10, 'AI verification + fraud detection', 'Exact files that were live before version 11');
        $s = bjv_state(); $s['active'] = 10; bjv_save_state($s);
        echo "Saved the live site as version 10 (" . $v['files'] . " files)\n";
    }
    foreach ($names as $n => [$name, $date, $note, $warn]) {
        if ($n === 11) continue;
        if (!isset(bjv_state()['versions'][$n])) { bjv_add_zip($n, $src . '/versions/v' . $n . '.zip', $name, $date, $note, $warn); echo "Added version $n\n"; }
    }
    [$ok, $msg] = bjv_install_update(11, $src . '/versions/v11.zip', $names[11][0], $names[11][1]);
    echo $msg . "\n";
    if (!$ok && strpos($msg, 'stays on') === false) { echo "Errors, updater kept for another try.\n"; exit; }
} catch (Throwable $e) { echo "Error: " . $e->getMessage() . "\nNothing more was changed.\n"; exit; }
$rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
$rm(__DIR__);
echo "Updater removed.\nDONE\n";
