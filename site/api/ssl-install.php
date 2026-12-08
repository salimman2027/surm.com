<?php
/**
 * Installs a TLS certificate that the SSL workflow uploaded over FTP into inc/ssl-drop/.
 * Runs cPanel's local `uapi` tool as this account, so no API token is needed.
 * Protected by a one-time code that the workflow uploads together with the files;
 * the code and the files are deleted on every call.
 */
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';

$drop = dirname(__DIR__) . '/inc/ssl-drop';
$nonceFile = $drop . '/nonce.txt';

function ssl_cleanup(string $drop): void
{
    foreach (['cert.pem', 'privkey.pem', 'chain.pem', 'nonce.txt'] as $f) {
        @unlink($drop . '/' . $f);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_file($nonceFile)) {
    json_out(['ok' => false, 'error' => 'nothing to install'], 404);
}
$given = (string)($_SERVER['HTTP_X_INSTALL_CODE'] ?? '');
$expected = trim((string)file_get_contents($nonceFile));
@unlink($nonceFile); // one try only, right or wrong
if (strlen($expected) < 32 || !hash_equals($expected, $given)) {
    ssl_cleanup($drop);
    json_out(['ok' => false, 'error' => 'bad code'], 403);
}

$cert = (string)@file_get_contents($drop . '/cert.pem');
$key  = (string)@file_get_contents($drop . '/privkey.pem');
$ca   = (string)@file_get_contents($drop . '/chain.pem');
ssl_cleanup($drop);
if (strpos($cert, 'BEGIN CERTIFICATE') === false || strpos($key, 'PRIVATE KEY') === false) {
    json_out(['ok' => false, 'error' => 'certificate files missing'], 422);
}

$disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
if (!function_exists('proc_open') || in_array('proc_open', $disabled, true)) {
    json_out(['ok' => false, 'error' => 'proc_open is disabled on this hosting'], 500);
}
$uapi = '';
foreach (['/usr/local/cpanel/bin/uapi', '/usr/bin/uapi'] as $p) {
    if (@is_executable($p)) { $uapi = $p; break; }
}
if ($uapi === '') {
    json_out(['ok' => false, 'error' => 'uapi tool not found'], 500);
}

// Fixed command and arguments (no shell); only the certificate text is passed in.
$cmd = [$uapi, '--output=json', 'SSL', 'install_ssl',
    'domain=surmx.co', 'cert=' . $cert, 'key=' . $key, 'cabundle=' . $ca];
$proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($proc)) {
    json_out(['ok' => false, 'error' => 'could not start uapi'], 500);
}
$out = (string)stream_get_contents($pipes[1]);
$err = (string)stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
proc_close($proc);

$res = json_decode($out, true);
$data = $res['result'] ?? $res;
if (is_array($data) && (int)($data['status'] ?? 0) === 1) {
    json_out(['ok' => true]);
}
$errors = is_array($data) ? (array)($data['errors'] ?? []) : [];
json_out(['ok' => false, 'error' => $errors ? implode('; ', $errors) : trim(substr($err ?: $out, 0, 300))], 500);
