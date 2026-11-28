<?php
require_once __DIR__ . '/core/bootstrap.php';
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower(input('slug')));
if ($slug === 'about') {
    redirect('about.php');
}
$active = '';
require BJ_CORE . '/cms-page.php';
public_footer();
