<?php
/** Switches the interface language (cookie for 1 year) and goes back. */
require_once __DIR__ . '/core/bootstrap.php';
$l = input('l') === 'ur' ? 'ur' : 'roman';
setcookie('bj_lang', $l, ['expires' => time() + 31536000, 'path' => parse_url(BASE_URL, PHP_URL_PATH) ?: '/', 'secure' => strpos(BASE_URL, 'https://') === 0, 'httponly' => false, 'samesite' => 'Lax']);
if ($me = auth()) {
    try {
        if ($me['type'] === 'technician') {
            q('UPDATE technicians SET lang = ? WHERE id = ?', [$l, $me['id']]);
        } else {
            q('UPDATE users SET lang = ? WHERE id = ?', [$l, $me['id']]);
        }
    } catch (Throwable $e) {
    }
}
$back = input('back');
if ($back !== '' && $back[0] === '/' && strpos($back, '//') !== 0 && strpos($back, "\n") === false) {
    header('Location: ' . $back);
    exit;
}
redirect(auth() ? home_for(auth()['type']) : 'index.php');
