<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_role('admin');
if (is_post()) {
    csrf_check();
    $ok = send_mail(input('to'), 'BulaoJi test email', '<p>Mubarak ho, email settings kaam kar rahi hain!</p>');
    flash($ok ? 'ok' : 'error', $ok ? 'Test email bhej di gayi.' : 'Email nahi gayi. storage/logs/php-error.log dekhein aur SMTP settings check karein.');
}
redirect('admin/settings.php');
