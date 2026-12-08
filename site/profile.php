<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$info = profile_info();

// Used by the home page to decide whether to show the profile links.
if (isset($_GET['check'])) {
    json_out(['available' => (bool)$info]);
}

if (!$info) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Profile</title><body style="font-family:sans-serif;text-align:center;padding:60px 20px">'
        . '<p>الملف التعريفي غير متاح حالياً.<br>The company profile is not available right now.</p>'
        . '<p><a href="./">← الرجوع للموقع / Back to the website</a></p></body>';
    exit;
}

$download = isset($_GET['download']);
$filename = 'Al-Sudais-Company-Profile.pdf';

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($info['path']));
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
header('Cache-Control: no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');
readfile($info['path']);
