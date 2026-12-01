<?php
/**
 * AI verification queue: checks new accounts, runs OCR and the Base44 explanation.
 * It also runs by itself every 10 minutes with the site's housekeeping, so this cron is optional.
 * cPanel / hPanel cron (every 5 min):  php /home/USER/public_html/cron/ai-verify.php
 * Or by URL:                              https://your-site/cron/ai-verify.php?key=YOUR_CRON_KEY
 */
require_once __DIR__ . '/../core/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    $key = (string)($_GET['key'] ?? '');
    if (config('cron_key') === 'change-this-cron-key' || !hash_equals((string)config('cron_key'), $key)) {
        http_response_code(403);
        exit('Forbidden');
    }
}
$result = av_tick(PHP_SAPI === 'cli' ? 25 : 10);
if (PHP_SAPI === 'cli') {
    echo date('c') . ' ' . json_encode($result) . PHP_EOL;
} else {
    json_out(['ok' => true] + $result);
}
