<?php
// One-time form: saves AI verification keys into core/config.local.php (never into the database or git), then deletes itself.
$hash = '66275cadd89d716bd7673404034a3823fe6737be926e17b52161739626cd249d';
header('Cache-Control: no-store, no-cache, private');
header('X-Robots-Tag: noindex');
if (!hash_equals($hash, hash('sha256', (string)($_GET['t'] ?? '')))) { http_response_code(404); exit; }
$cfg = dirname(__DIR__) . '/core/config.local.php';
$fields = ['base44_api_key' => 'Base44 API key (bulao-ji-smart-ai)', 'google_vision_key' => 'Google Cloud Vision API key (optional)', 'ocrspace_key' => 'OCR.space API key (optional)'];
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cur = is_file($cfg) ? (require $cfg) : [];
    if (!is_array($cur)) { $cur = []; }
    $set = []; $bad = [];
    foreach ($fields as $k => $l) {
        $raw = (string)($_POST[$k] ?? '');
        $v = preg_replace('/[^\x21-\x7E]/', '', $raw); // drop spaces, new lines and invisible characters from copy-paste
        if (preg_match('/^[A-Za-z0-9_\-\.:\/+=]{8,300}$/', $v)) { $cur[$k] = $v; $set[] = $k; }
        elseif ($raw !== '') { $bad[] = $l . ': received ' . strlen($v) . ' characters, starting "' . htmlspecialchars(substr($v, 0, 4)) . '"'; }
    }
    if (isset($cur['google_vision_key']) && $cur['google_vision_key'] !== '' && empty($cur['ocr_provider'])) { $cur['ocr_provider'] = 'google'; }
    elseif (isset($cur['ocrspace_key']) && $cur['ocrspace_key'] !== '' && empty($cur['ocr_provider'])) { $cur['ocr_provider'] = 'ocrspace'; }
    if (!$set) {
        $msg = $bad ? 'Nothing saved. ' . implode('; ', $bad) : 'Nothing saved: the boxes were empty. Paste the key and press Save keys.';
    } else {
        @copy($cfg, dirname(__DIR__) . '/storage/config.local.backup-' . date('Ymd-His') . '.php');
        $out = "<?php\n// BulaoJi local configuration (kept out of git and blocked from the web).\nreturn " . var_export($cur, true) . ";\n";
        if (file_put_contents($cfg, $out, LOCK_EX) === false) {
            $msg = 'Could not write core/config.local.php.';
        } else {
            if (function_exists('opcache_invalidate')) { @opcache_invalidate($cfg, true); }
            $rm = function ($p) use (&$rm) { if (is_dir($p) && !is_link($p)) { foreach (scandir($p) as $x) { if ($x !== '.' && $x !== '..') $rm($p . '/' . $x); } @rmdir($p); } else { @unlink($p); } };
            $rm(__DIR__);
            header('Content-Type: text/plain; charset=utf-8');
            echo "Saved: " . implode(', ', $set) . "\nThis page has been removed.\nNow open Admin > AI Verification Center > Settings and press Test connection.\nDONE\n";
            exit;
        }
    }
}
$have = is_file($cfg) ? (require $cfg) : [];
?><!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>BulaoJi keys</title>
<div style="font-family:system-ui;max-width:460px;margin:8vh auto;padding:20px">
<h2>AI verification keys</h2>
<p style="color:#555">Keys are saved only in <code>core/config.local.php</code> on this server. Leave a box empty to keep what is there.</p>
<?php if ($msg): ?><p style="color:#b00"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<form method="post">
<?php foreach ($fields as $k => $l): ?>
<label style="display:block;margin-top:14px;font-weight:600"><?= htmlspecialchars($l) ?> <?= !empty($have[$k]) ? '<span style="color:green">(already set)</span>' : '' ?></label>
<input name="<?= $k ?>" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" style="width:100%;padding:10px;font-size:16px;margin-top:4px">
<?php endforeach; ?>
<button style="margin-top:18px;padding:12px 18px;font-size:16px">Save keys</button>
</form></div>
