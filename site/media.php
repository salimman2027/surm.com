<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$kind = in_array($_GET['k'] ?? '', ['certs', 'docs', 'profile'], true) ? $_GET['k'] : 'clients';
$file = basename((string)($_GET['f'] ?? ''));
$types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$path = media_dir($kind) . '/' . $file;

if ($file === '' || !isset($types[$ext]) || !is_file($path)) {
    http_response_code(404);
    exit('Not found');
}
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . $file . '"');
readfile($path);
