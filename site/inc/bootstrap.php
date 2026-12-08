<?php
/**
 * Shared helpers for the Al Sudais site backend.
 * Data (inquiries, uploaded profile, admin account) is kept OUTSIDE the
 * web root when the host allows it, so it can never be downloaded directly.
 */

declare(strict_types=1);

const SITE_NAME = 'Al Sudais Ready-Mix';

// Hash of the one-time setup code used to create the first admin account.
// The code itself is NOT stored anywhere in the site files.
const SETUP_CODE_HASH = '$2y$10$GPpD7DeMbBM5iW0YRK3gou5WaFiMbABOK3KsulQ4XknjjZmnRs20K';

const MAX_PROFILE_BYTES = 25 * 1024 * 1024; // 25 MB

error_reporting(E_ALL);
ini_set('display_errors', '0');

function data_dir(): string
{
    static $dir = null;
    if ($dir !== null) {
        return $dir;
    }
    $webRoot = dirname(__DIR__);                // public_html
    $outside = dirname($webRoot) . '/sudais_data'; // home folder, not web-accessible
    $inside  = $webRoot . '/inc/data';          // fallback, protected by .htaccess

    foreach ([$outside, $inside] as $candidate) {
        if (is_dir($candidate) || @mkdir($candidate, 0750, true)) {
            if (is_writable($candidate)) {
                $dir = $candidate;
                break;
            }
        }
    }
    if ($dir === null) {
        http_response_code(500);
        exit('Storage folder is not writable.');
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    if (!is_dir($dir . '/uploads')) {
        @mkdir($dir . '/uploads', 0750, true);
    }
    return $dir;
}

/** Read a JSON file safely; returns $default when missing or invalid. */
function json_read(string $name, $default)
{
    $path = data_dir() . '/' . $name;
    if (!is_file($path)) {
        return $default;
    }
    $fp = fopen($path, 'rb');
    if (!$fp) {
        return $default;
    }
    flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    $val = json_decode((string)$raw, true);
    return $val === null ? $default : $val;
}

/**
 * Atomically read-modify-write a JSON file under an exclusive lock.
 * $fn receives the current value and returns the new one.
 */
function json_update(string $name, $default, callable $fn)
{
    $path = data_dir() . '/' . $name;
    $fp = fopen($path, 'c+b');
    if (!$fp) {
        throw new RuntimeException('Cannot open ' . $name);
    }
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $cur = $raw === '' ? $default : json_decode((string)$raw, true);
    if ($cur === null) {
        $cur = $default;
    }
    $new = $fn($cur);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($new, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $new;
}

function settings(): array
{
    return json_read('settings.json', ['notify_email' => '']);
}

function profile_info(): ?array
{
    $info = json_read('profile.json', null);
    if (!$info || empty($info['file'])) {
        return null;
    }
    $path = data_dir() . '/uploads/' . basename($info['file']);
    if (!is_file($path)) {
        return null;
    }
    $info['path'] = $path;
    return $info;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function clean_text($s, int $max): string
{
    $s = trim((string)$s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    return mb_substr($s, 0, $max);
}
