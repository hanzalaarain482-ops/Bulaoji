<?php
define('BJ_NO_DB', true);
require_once __DIR__ . '/core/bootstrap.php';
header('Content-Type: application/manifest+json');
echo json_encode([
    'name' => 'BulaoJi', 'short_name' => 'BulaoJi', 'start_url' => url('login.php'), 'scope' => BASE_URL,
    'display' => 'standalone', 'background_color' => '#1e1b4b', 'theme_color' => '#1e1b4b',
    'icons' => [['src' => url('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'], ['src' => url('assets/img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png']],
], JSON_UNESCAPED_SLASHES);
