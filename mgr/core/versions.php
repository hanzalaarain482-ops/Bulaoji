<?php
/**
 * Site versions: every update is kept as a version (storage/versions/vN.zip). The owner can switch the live
 * site to any kept version and back (Admin > Versions, admin/versions.php).
 *
 * - Only program files change. The database, uploads/, storage/, core/config.local.php (keys, passwords),
 *   the root .htaccess and this version manager itself are never touched.
 * - Sticky choice: when the owner switches to a version that is not the newest one, that choice is kept.
 *   A later update is then added to the list but NOT switched on; the owner switches to it when they want.
 * - Every switch first saves the files that are live right now, so nothing is lost.
 *
 * This file is loaded by admin/versions.php itself (not by bootstrap), so it works with every version.
 */

const BJV_DIR = 'storage/versions';
/** Never part of a version and never deleted by a switch. */
const BJV_KEEP = ['core/config.local.php', '.htaccess', 'core/versions.php', 'admin/versions.php'];
const BJV_SKIP_DIRS = ['uploads', 'storage', '.git', 'node_modules'];

function bjv_root(): string
{
    return dirname(__DIR__);
}

function bjv_dir(): string
{
    $d = bjv_root() . '/' . BJV_DIR;
    if (!is_dir($d)) {
        @mkdir($d, 0755, true);
    }
    if (!is_file($d . '/.htaccess')) {
        @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $d;
}

/** state: ['active' => int, 'pinned' => bool, 'versions' => [n => [n, name, date, note, files, warn]]] */
function bjv_state(): array
{
    $f = bjv_dir() . '/state.json';
    $s = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($s)) {
        $s = ['active' => 0, 'pinned' => false, 'versions' => []];
    }
    $s['versions'] = $s['versions'] ?? [];
    ksort($s['versions']);
    return $s;
}

function bjv_save_state(array $s): void
{
    file_put_contents(bjv_dir() . '/state.json', json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function bjv_latest(array $s): int
{
    return $s['versions'] ? (int)max(array_keys($s['versions'])) : 0;
}

/** Is this relative path part of the program (a version), or user data that must stay? */
function bjv_is_code(string $rel): bool
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || in_array($rel, BJV_KEEP, true)) {
        return false;
    }
    $top = explode('/', $rel)[0];
    if (in_array($top, BJV_SKIP_DIRS, true) || $top[0] === '_' || $top === 'cgi-bin' || $top === '.well-known') {
        return false;
    }
    return !preg_match('#(^|/)error_log$|\.zip$#', $rel);
}

/** All program files that are on the server right now (relative paths). */
function bjv_live_files(): array
{
    $root = bjv_root();
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function ($f) use ($root) {
            $rel = substr($f->getPathname(), strlen($root) + 1);
            if ($f->isLink()) {
                return false;
            }
            if ($f->isDir()) {
                $top = explode('/', str_replace('\\', '/', $rel))[0];
                return !in_array($top, BJV_SKIP_DIRS, true) && $top[0] !== '_' && $top !== 'cgi-bin' && $top !== '.well-known';
            }
            return true;
        }
    ));
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if (bjv_is_code($rel)) {
            $out[] = $rel;
        }
    }
    sort($out);
    return $out;
}

/** Saves the files that are live now as version $n (zip). */
function bjv_snapshot(int $n, string $name, string $note = '', string $warn = ''): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('The PHP zip extension is missing on the server.');
    }
    $files = bjv_live_files();
    $zipPath = bjv_dir() . '/v' . $n . '.zip';
    $z = new ZipArchive();
    if ($z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not write ' . $zipPath);
    }
    foreach ($files as $rel) {
        $z->addFile(bjv_root() . '/' . $rel, $rel);
    }
    $z->close();
    $s = bjv_state();
    $s['versions'][$n] = ['n' => $n, 'name' => $name, 'date' => date('Y-m-d H:i'), 'note' => $note, 'files' => count($files), 'warn' => $warn];
    bjv_save_state($s);
    return $s['versions'][$n];
}

/** Adds a ready zip as version $n (used by updaters). */
function bjv_add_zip(int $n, string $zipFile, string $name, string $date, string $note = '', string $warn = ''): void
{
    $to = bjv_dir() . '/v' . $n . '.zip';
    if (!copy($zipFile, $to)) {
        throw new RuntimeException('Could not save version ' . $n);
    }
    $z = new ZipArchive();
    $count = $z->open($to) === true ? $z->numFiles : 0;
    if ($count) {
        $z->close();
    }
    $s = bjv_state();
    $s['versions'][$n] = ['n' => $n, 'name' => $name, 'date' => $date, 'note' => $note, 'files' => $count, 'warn' => $warn];
    bjv_save_state($s);
}

/** File list inside a version zip. */
function bjv_zip_files(string $zipPath): array
{
    $z = new ZipArchive();
    if ($z->open($zipPath) !== true) {
        return [];
    }
    $out = [];
    for ($i = 0; $i < $z->numFiles; $i++) {
        $name = (string)$z->getNameIndex($i);
        if (substr($name, -1) !== '/' && bjv_is_code($name) && strpos($name, '..') === false) {
            $out[] = $name;
        }
    }
    $z->close();
    return $out;
}

/**
 * Makes version $n the live site.
 * @return array [ok, message]
 */
function bjv_activate(int $n, string $by = 'admin'): array
{
    $s = bjv_state();
    if (!isset($s['versions'][$n])) {
        return [false, 'Version ' . $n . ' not found.'];
    }
    $zipPath = bjv_dir() . '/v' . $n . '.zip';
    $new = bjv_zip_files($zipPath);
    if (count($new) < 20 || !in_array('core/bootstrap.php', $new, true)) {
        return [false, 'Version ' . $n . ' looks incomplete, nothing was changed.'];
    }
    $lock = fopen(bjv_dir() . '/switch.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return [false, 'Another switch is running. Try again in a minute.'];
    }
    try {
        // 1. keep what is live right now (a switch can always be undone)
        $backup = bjv_dir() . '/before-switch.zip';
        $live = bjv_live_files();
        $z = new ZipArchive();
        if ($z->open($backup, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            foreach ($live as $rel) {
                $z->addFile(bjv_root() . '/' . $rel, $rel);
            }
            $z->close();
        }
        // 2. unpack into a temporary folder first, so a broken zip never leaves a half site
        $tmp = bjv_dir() . '/_tmp';
        bjv_rmdir($tmp);
        mkdir($tmp, 0755, true);
        $z = new ZipArchive();
        if ($z->open($zipPath) !== true) {
            return [false, 'Could not open version ' . $n . '.'];
        }
        foreach ($new as $rel) {
            $data = $z->getFromName($rel);
            if ($data === false) {
                $z->close();
                bjv_rmdir($tmp);
                return [false, 'Version ' . $n . ' is damaged (' . $rel . '). Nothing was changed.'];
            }
            @mkdir(dirname($tmp . '/' . $rel), 0755, true);
            file_put_contents($tmp . '/' . $rel, $data);
        }
        $z->close();
        // 3. copy over (bootstrap last, so pages never load a new bootstrap with old helpers), then remove files the version does not have
        $root = bjv_root();
        usort($new, static fn($a, $b) => ($a === 'core/bootstrap.php') <=> ($b === 'core/bootstrap.php'));
        $err = 0;
        foreach ($new as $rel) {
            if (!is_dir(dirname($root . '/' . $rel))) {
                @mkdir(dirname($root . '/' . $rel), 0755, true);
            }
            if (!@copy($tmp . '/' . $rel, $root . '/' . $rel)) {
                $err++;
            }
        }
        $keepSet = array_flip($new);
        $removed = 0;
        foreach ($live as $rel) {
            if (!isset($keepSet[$rel]) && bjv_is_code($rel) && @unlink($root . '/' . $rel)) {
                $removed++;
            }
        }
        bjv_rmdir($tmp);
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        $s = bjv_state();
        $s['active'] = $n;
        // sticky: choosing an older version keeps it, even when newer updates arrive later
        $s['pinned'] = $n !== bjv_latest($s);
        $s['log'][] = ['at' => date('Y-m-d H:i'), 'to' => $n, 'by' => $by, 'errors' => $err];
        $s['log'] = array_slice($s['log'], -30);
        bjv_save_state($s);
        return [$err === 0, 'Version ' . $n . ' is live now (' . count($new) . ' files, ' . $removed . ' old files removed' . ($err ? ', ' . $err . ' files could not be written' : '') . ').'];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/**
 * For updaters: adds a new version and switches to it only when the owner has not chosen an older one.
 * @return array [switched (bool), message]
 */
function bjv_install_update(int $n, string $zipFile, string $name, string $date, string $note = ''): array
{
    bjv_add_zip($n, $zipFile, $name, $date, $note);
    $s = bjv_state();
    if (!empty($s['pinned'])) {
        return [false, 'Version ' . $n . ' was added. The site stays on version ' . $s['active'] . ' because you chose it. Switch in Admin > Versions.'];
    }
    return bjv_activate($n, 'update');
}

function bjv_rmdir(string $p): void
{
    if (is_dir($p) && !is_link($p)) {
        foreach (scandir($p) as $x) {
            if ($x !== '.' && $x !== '..') {
                bjv_rmdir($p . '/' . $x);
            }
        }
        @rmdir($p);
    } elseif (is_file($p) || is_link($p)) {
        @unlink($p);
    }
}
