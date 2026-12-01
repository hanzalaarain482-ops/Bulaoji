<?php
require_once __DIR__ . '/../core/bootstrap.php';
require_role('admin');
if (is_post()) {
    csrf_check();
    $ok = send_mail(input('to'), 'BulaoJi test email', '<p>Congratulations, the email settings are working!</p>');
    flash($ok ? 'ok' : 'error', $ok ? 'Test email sent.' : 'Email was not sent. See storage/logs/php-error.log and check the SMTP settings.');
}
redirect('admin/settings.php?section=server');
