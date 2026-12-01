<?php
/** Serves private uploads (CNIC, payment proofs, donation receipts) to admins only. */
require_once __DIR__ . '/../core/bootstrap.php';
require_role('admin');
$rel = (string)($_GET['path'] ?? '');
if (!preg_match('#^private/[a-z0-9_-]+/[A-Za-z0-9._-]+$#', $rel) || strpos($rel, '..') !== false) {
    http_response_code(400);
    exit('Bad path');
}
if (($frCity = fr_admin_city()) !== null && !q_val('SELECT d.id FROM technician_documents d JOIN technicians t ON t.id = d.technician_id WHERE d.file_path = ? AND t.city_id = ?', [$rel, $frCity])) {
    http_response_code(403);
    exit('This file belongs to another city.');
}
$file = BJ_ROOT . '/uploads/' . $rel;
if (!is_file($file)) {
    http_response_code(404);
    exit('Not found');
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, array_keys(BJ_DOC_TYPES), true)) {
    http_response_code(403);
    exit('Blocked');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Cache-Control: private, max-age=600');
header('Content-Disposition: inline; filename="' . basename($file) . '"');
readfile($file);
