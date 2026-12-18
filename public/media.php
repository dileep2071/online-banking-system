<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

$user = Auth::requireLogin();
$type = (string) ($_GET['type'] ?? '');
$filename = (string) ($_GET['file'] ?? '');
if ($type !== 'avatars' || !preg_match('/^user-[0-9]+-[a-f0-9]{16}\.(jpg|png|webp)$/', $filename)) {
    http_response_code(404);
    exit('Media not found.');
}
$owner = Database::fetchOne('SELECT id FROM users WHERE avatar = ?', [$filename]);
if (!$owner) { http_response_code(404); exit('Media not found.'); }
if ($user['role'] !== 'admin' && (int) $owner['id'] !== (int) $user['id']) {
    http_response_code(403);
    exit('Access denied.');
}
$directory = realpath(STORAGE_PATH . '/uploads/avatars');
$path = realpath($directory . '/' . $filename);
if (!$directory || !$path || dirname($path) !== $directory || !is_file($path)) {
    http_response_code(404);
    exit('Media not found.');
}
$mime = mime_content_type($path);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit('Unsupported media type.');
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile($path);
