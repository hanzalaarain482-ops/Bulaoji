<?php
/** Rebuilds core/lang/catalog.json (English UI texts that can be translated). Run: php tools/i18n-catalog.php */
function isRoman($s, $re, $amb) {
    if (!preg_match_all($re, $s, $m)) return false;
    $words = array_map('strtolower', $m[1]);
    $strongHits = array_diff($words, $amb);
    if (count($strongHits) >= 1) return true;
    // weak-only: need 2 weak words that are Urdu-only
    $u = array_intersect($words, ['ki','ka','ke','ko','se','mein','ye','kar','ho']);
    return count($u) >= 2;
}
function looksJs($p) { return preg_match('/function\s*\(|\);|=>|BJ\.|document\.|\bvar\b|\+ \'|\' \+/', $p) === 1; }
function jsLits($p) {
    preg_match_all("/'((?:[^'\\\\\n]|\\\\.)*)'|\"((?:[^\"\\\\\n]|\\\\.)*)\"/", $p, $m, PREG_SET_ORDER);
    $o = [];
    foreach ($m as $x) { $v = $x[1] !== '' ? $x[1] : ($x[2] ?? ''); if (preg_match('/[A-Za-z]{2}/', $v)) $o[] = stripcslashes($v); }
    return $o;
}
function segs($text) {
    $res = [];
    // attribute-like values
    if (preg_match_all('/(?:placeholder|title|aria-label|value|alt|data-confirm)="([^"<>]*[A-Za-z][^"<>]*)"/', $text, $m)) foreach ($m[1] as $v) $res[] = $v;
    if (preg_match_all("/confirm\\(\\\\?'((?:[^'\\\\]|\\\\.)*)\\\\?'\\)/", $text, $m)) foreach ($m[1] as $v) $res[] = $v;
    if (preg_match_all('/confirm\(&quot;(.*?)&quot;\)/', $text, $m)) foreach ($m[1] as $v) $res[] = $v;
    $plain = preg_replace(['/<[^>]*>/', '/^[^<>]*>/', '/<[^>]*$/'], "\x01", $text);
    foreach (explode("\x01", $plain) as $p) {
        $p = trim($p);
        if ($p === '') continue;
        if (looksJs($p)) { foreach (jsLits($p) as $v) foreach (segs($v) as $x) $res[] = $x; continue; }
        $res[] = $p;
    }
    return $res;
}
$root = dirname(__DIR__);
$out = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    $path = $f->getPathname();
    if (substr($path, -4) !== '.php' || strpos($path, '/.git/') !== false || strpos($path, '/vendor/') !== false || strpos($path, '/tools/') !== false) continue;
    $rel = substr($path, strlen($root) + 1);
    if (in_array($rel, ['core/migrate.php'], true)) continue; // DB seed content, edited in CMS
    $toks = token_get_all(file_get_contents($path));
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if (!is_array($t)) continue;
        [$id, $txt] = $t;
        $frag = false;
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            $txt = substr($txt, 1, -1);
            $txt = str_replace("\\'", "'", $txt);
            // neighbours: concatenation dot?
            for ($j = $i - 1; $j >= 0 && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE; $j--);
            for ($k = $i + 1; $k < $n && is_array($toks[$k]) && $toks[$k][0] === T_WHITESPACE; $k++);
            $prev = $j >= 0 ? (is_array($toks[$j]) ? $toks[$j][1] : $toks[$j]) : '';
            $next = $k < $n ? (is_array($toks[$k]) ? $toks[$k][1] : $toks[$k]) : '';
            if ($prev === '.' || $next === '.') $frag = true;
            if (preg_match('/^(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|SHOW)\b/i', ltrim($txt))) continue;
        } elseif ($id !== T_INLINE_HTML && $id !== T_ENCAPSED_AND_WHITESPACE) continue;
        foreach (segs($txt) as $s) {
            $s = trim(html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
            if (!preg_match('/[A-Za-z]{2}/', $s) || strlen($s) > 600) continue;
            if (preg_match('/^[a-z0-9_\-\/\.]+$/', $s)) continue;            // keys, slugs, paths
            if (preg_match('/^(fa-|bg-|text-|btn|grid|flex|rounded|mt-|px-|py-|hidden|https?:|#|\$|\{)/', $s)) continue;
            if (preg_match('/[;{}=]\s*$|^\W*$/', $s)) continue;
            if (!isset($out[$s])) $out[$s] = ['f' => $frag, 'at' => $rel];
            elseif (!$frag) $out[$s]['f'] = false;
        }
    }
}
$admin = []; $user = [];
$noise = static function (string $s): bool {
    return preg_match('/^["\'+;,.()\]\[|&*?]|class=|=>|\$|\b(CREATE|INSERT|SELECT|UPDATE|DELETE|ALTER) |NOT NULL|DEFAULT |\.(json|php|js|css)\b|HTTP_|function|var |\);|\bh \+=|^[A-Z0-9_\-\/\.:]+$|^[a-z]+\/[a-z]|^[^ ]*[\/=][^ ]*$/', $s) === 1
        || preg_match('/[A-Za-z]/', $s) !== 1;
};
foreach ($out as $s => $m) {
    if ($m['f'] || $noise($s)) continue;
    if (strpos($m['at'], 'admin') === 0) $admin[] = $s; else $user[] = $s;
}
sort($user); sort($admin);
// app texts first (customers / technicians / website), then admin panel texts
$list = array_values(array_unique(array_merge($user, $admin)));
file_put_contents($root . '/core/lang/catalog.json', json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo count($list) . " texts (" . count($user) . " app, " . count(array_diff($admin, $user)) . " admin)\n";
