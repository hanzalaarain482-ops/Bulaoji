<?php
require_once __DIR__ . '/core/bootstrap.php';
http_response_code(404);
public_header('Page not found');
echo '<div class="mx-auto max-w-xl px-4 py-24 text-center"><p class="text-7xl font-extrabold text-brand-400">404</p><h1 class="mt-4 text-3xl font-extrabold text-ink">Ye page nahi mila</h1><a class="btn btn-primary mt-8" href="' . e(url('index.php')) . '">Home</a></div>';
public_footer();
