<?php
/** Serves a language dictionary as JavaScript (cached by the browser, version in the URL). */
require_once __DIR__ . '/core/bootstrap.php';
$code = preg_replace('/[^a-z]/', '', (string)($_GET['l'] ?? ''));
if (!isset(bj_languages()[$code]) || $code === 'en') {
    http_response_code(404);
    exit;
}
$d = bj_lang_dict($code);
$patterns = $d['__patterns'] ?? [];
unset($d['__patterns']);
header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: public, max-age=31536000, immutable');
echo 'window.BJ_I18N=' . json_encode(['lang' => $code, 'd' => (object)$d, 'p' => $patterns], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';';
