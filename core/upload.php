<?php
/**
 * Safe file uploads. Files are renamed randomly, checked by their real content type,
 * and stored under uploads/public (images shown on the site) or uploads/private (CNIC, payment proofs).
 * uploads/private is blocked from the web and served only through admin/file.php.
 */

const BJ_IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const BJ_DOC_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

/**
 * @return string|null relative path like "public/blog/abc.jpg", null when no file was sent
 * @throws RuntimeException with a user friendly message
 */
function save_upload(string $field, string $folder, array $allowed = BJ_IMAGE_TYPES, int $maxMb = 5): ?string
{
    if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if (is_array($f['error'])) {
        throw new RuntimeException('Only one file is allowed.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed. File may be too large (max ' . $maxMb . ' MB).');
    }
    if ($f['size'] > $maxMb * 1024 * 1024) {
        throw new RuntimeException('File is too large. Max ' . $maxMb . ' MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if ($mime === 'application/octet-stream' && $allowed === BJ_AUDIO_TYPES) {
        $mime = 'audio/webm'; // some phones record webm/opus that finfo cannot name
    }
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('This file type is not allowed. Use ' . strtoupper(implode(', ', array_unique(array_values($allowed)))) . '.');
    }
    if (strpos($mime, 'image/') === 0 && @getimagesize($f['tmp_name']) === false) {
        throw new RuntimeException('The image file is damaged.');
    }
    $folder = trim(preg_replace('#[^a-z0-9/_-]#i', '', $folder), '/');
    $dir = BJ_ROOT . '/uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Upload folder is not writable.');
    }
    $name = date('Ymd') . '-' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Could not save the file.');
    }
    return $folder . '/' . $name;
}

function upload_url(?string $relative): string
{
    if (!$relative) {
        return '';
    }
    if (preg_match('#^https?://#', $relative)) {
        return $relative;
    }
    if (strpos($relative, 'assets/') === 0) {
        return url($relative);
    }
    return url('uploads/' . ltrim($relative, '/'));
}

function delete_upload(?string $relative): void
{
    if (!$relative || strpos($relative, '..') !== false || strpos($relative, 'assets/') === 0) {
        return;
    }
    $path = BJ_ROOT . '/uploads/' . ltrim($relative, '/');
    if (is_file($path)) {
        @unlink($path);
    }
}
