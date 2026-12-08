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

/* ---------- Editable site content (admin → محتوى الموقع) ---------- */

const CONTENT_FIELDS = [
    // key => [label, group, placeholder]
    'year'           => ['سنة التأسيس', 'عام', '2005'],
    'capacity'       => ['الطاقة الإنتاجية الإجمالية (م³/ساعة)', 'عام', '240'],
    'phone'          => ['رقم الهاتف', 'تواصل', '+966 11 000 0000'],
    'whatsapp'       => ['رقم الواتساب', 'تواصل', '9665XXXXXXXX'],
    'email'          => ['البريد الإلكتروني', 'تواصل', 'info@surmx.co'],
    'cr'             => ['رقم السجل التجاري', 'تواصل', '1010XXXXXX'],
    'plant1_ar'      => ['عنوان المحطة 1 (عربي)', 'تواصل', 'حي المشاعل، الرياض'],
    'plant1_en'      => ['عنوان المحطة 1 (English)', 'تواصل', 'Almashael, Riyadh'],
    'plant2_ar'      => ['عنوان المحطة 2 (عربي)', 'تواصل', 'حي الخير، الرياض'],
    'plant2_en'      => ['عنوان المحطة 2 (English)', 'تواصل', 'Alkhair, Riyadh'],
];

const DEFAULT_CERTIFICATES = [
    ['title' => 'ISO 9001:2015', 'desc_ar' => 'إدارة الجودة — تلبية متطلبات العملاء والمتطلبات النظامية باستمرار.', 'desc_en' => 'Quality — consistently meeting customer and regulatory requirements.'],
    ['title' => 'ISO 14001:2015', 'desc_ar' => 'الإدارة البيئية — منع الآثار البيئية السلبية أو الحد منها.', 'desc_en' => 'Environment — preventing or reducing adverse environmental impacts.'],
    ['title' => 'ISO 45001:2018', 'desc_ar' => 'الصحة والسلامة المهنية — حماية موظفينا ومقاولينا وزوارنا.', 'desc_en' => 'OH&S — protecting our employees, contractors and visitors.'],
];

const DEFAULT_DOCUMENTS = [
    ['id' => 'quality-policy', 'ar' => 'سياسة الجودة', 'en' => 'Quality policy', 'file' => '', 'static' => 'assets/quality-policy.pdf'],
    ['id' => 'quality-manual', 'ar' => 'دليل الجودة المتكامل', 'en' => 'Integrated quality manual', 'file' => '', 'static' => 'assets/quality-manual.pdf'],
    ['id' => 'environmental-aspects', 'ar' => 'إجراء تحديد الجوانب والآثار البيئية', 'en' => 'Environmental aspects and impacts procedure', 'file' => '', 'static' => 'assets/environmental-aspects.pdf'],
    ['id' => 'competency-awareness', 'ar' => 'إجراء الكفاءة والتواصل والتوعية', 'en' => 'Competency, communication and awareness procedure', 'file' => '', 'static' => 'assets/competency-awareness.pdf'],
];

const DEFAULT_LINES = [
    ['ar' => 'المشاعل', 'en' => 'Almashael', 'plants' => '', 'capacity' => '', 'lab' => true],
    ['ar' => 'الخير', 'en' => 'Alkhair', 'plants' => '', 'capacity' => '', 'lab' => true],
];

const DEFAULT_FLEET = [
    ['ar' => 'سنة التأسيس', 'en' => 'Year established', 'count' => '2014', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'محطات خلط الخرسانة', 'en' => 'Batching plants', 'count' => '4', 'note_ar' => 'طاقتها 480 م³/ساعة', 'note_en' => '480 m³/h'],
    ['ar' => 'بلكر أسمنت', 'en' => 'Cement bulkers', 'count' => '30', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'قلابات لنقل المواد الخام (البحص)', 'en' => 'Dump trucks for aggregates', 'count' => '10', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'مضخات خرسانة', 'en' => 'Concrete pumps', 'count' => '5', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'خلاطات', 'en' => 'Transit mixers', 'count' => '50', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'شيول (لوادر)', 'en' => 'Wheel loaders', 'count' => '4', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'رافعات شوكية', 'en' => 'Forklifts', 'count' => '2', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'مصانع ثلج', 'en' => 'Ice plants', 'count' => '2', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'شيلر تبريد مياه', 'en' => 'Water chillers', 'count' => '4', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'محطة خلط مركزية لإنتاج البلوك', 'en' => 'Central mixing plant for blocks', 'count' => '1', 'note_ar' => '', 'note_en' => ''],
    ['ar' => 'تانكات لنقل المياه', 'en' => 'Water tankers', 'count' => '2', 'note_ar' => '', 'note_en' => ''],
];

function content_get(): array
{
    $c = json_read('content.json', []);
    $c = is_array($c) ? $c : [];
    $c['fields'] = is_array($c['fields'] ?? null) ? $c['fields'] : [];
    $c['clients'] = is_array($c['clients'] ?? null) ? $c['clients'] : [];
    if (!isset($c['certificates']) || !is_array($c['certificates'])) {
        $c['certificates'] = array_map(fn($x) => $x + ['id' => substr(md5($x['title']), 0, 10), 'file' => ''], DEFAULT_CERTIFICATES);
    }
    if (!isset($c['documents']) || !is_array($c['documents'])) {
        $c['documents'] = DEFAULT_DOCUMENTS;
    } else {
        // Documents shipped with a newer site version appear unless the admin deleted them.
        $have = array_column($c['documents'], 'id');
        $removed = (array)($c['documents_removed'] ?? []);
        foreach (DEFAULT_DOCUMENTS as $d) {
            if (!in_array($d['id'], $have, true) && !in_array($d['id'], $removed, true)) {
                $c['documents'][] = $d;
            }
        }
    }
    if (!isset($c['lines']) || !is_array($c['lines'])) {
        $c['lines'] = DEFAULT_LINES;
    }
    if (!isset($c['fleet']) || !is_array($c['fleet'])) {
        $c['fleet'] = DEFAULT_FLEET;
    }
    return $c;
}

function media_dir(string $kind): string
{
    $d = data_dir() . '/uploads/' . (in_array($kind, ['certs', 'docs'], true) ? $kind : 'clients');
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}

/** Public URL of an uploaded logo/certificate (relative to the site root). */
function media_url(string $kind, string $file): string
{
    return 'media.php?k=' . (in_array($kind, ['certs', 'docs'], true) ? $kind : 'clients') . '&f=' . rawurlencode(basename($file));
}

/** URL of a company document (uploaded file, or a file shipped with the site). */
function document_url(array $d): string
{
    if (!empty($d['file']) && is_file(media_dir('docs') . '/' . basename($d['file']))) {
        return media_url('docs', $d['file']);
    }
    if (!empty($d['static']) && preg_match('#^assets/[A-Za-z0-9._-]+$#', $d['static']) && is_file(dirname(__DIR__) . '/' . $d['static'])) {
        return $d['static'];
    }
    return '';
}
