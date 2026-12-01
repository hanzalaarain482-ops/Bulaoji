<?php
/**
 * Daily platform-fee check + housekeeping.
 * cPanel cron (every 30 min is fine):  php /home/USER/public_html/cron/nightly-fees.php
 * Or by URL (e.g. cron-job.org):        https://your-site/cron/nightly-fees.php?key=YOUR_CRON_KEY
 * Without any cron it still runs automatically every 10 minutes when people use the site.
 */
require_once __DIR__ . '/../core/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    $key = (string)($_GET['key'] ?? '');
    if (config('cron_key') === 'change-this-cron-key' || !hash_equals((string)config('cron_key'), $key)) {
        http_response_code(403);
        exit('Forbidden');
    }
}
$result = finance_run();
if (PHP_SAPI === 'cli') {
    echo date('c') . ' ' . json_encode($result) . PHP_EOL;
} else {
    json_out(['ok' => true] + $result);
}
