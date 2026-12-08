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
function file_json_read(string $name, $default)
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
function file_json_update(string $name, $default, callable $fn)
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

/* ---------- Storage: MySQL when configured, JSON files otherwise ---------- */

/**
 * The MySQL connection, or null when the site runs on JSON files.
 * inc/db-config.php is written by the deploy workflow from GitHub secrets
 * (DB_NAME, DB_USER, DB_PASS, optional DB_HOST) and is never in the repository.
 */
function db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }
    $pdo = null;
    $cfgFile = __DIR__ . '/db-config.php';
    if (!is_file($cfgFile)) {
        return null;
    }
    $cfg = include $cfgFile;
    if (!is_array($cfg) || empty($cfg['name']) || empty($cfg['user'])) {
        return null;
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . ($cfg['host'] ?: 'localhost') . ';dbname=' . $cfg['name'] . ';charset=utf8mb4',
            (string)$cfg['user'],
            (string)($cfg['pass'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        db_schema($pdo);
    } catch (Throwable $e) {
        error_log('[sudais] database unavailable, using files: ' . $e->getMessage());
        $GLOBALS['DB_ERROR'] = $e->getMessage();
        $GLOBALS['DB_ERROR_CODE'] = ($e instanceof PDOException && isset($e->errorInfo[1])) ? (int)$e->errorInfo[1] : (int)$e->getCode();
        $pdo = null;
    }
    return $pdo;
}

/** Is a database configured (even if it failed to connect)? */
function db_configured(): bool
{
    return is_file(__DIR__ . '/db-config.php');
}

function db_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS kv (
        k VARCHAR(64) NOT NULL PRIMARY KEY,
        v LONGTEXT NOT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS inquiries (
        id VARCHAR(24) NOT NULL PRIMARY KEY,
        created_at DATETIME NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'new',
        name VARCHAR(120) NOT NULL,
        phone VARCHAR(40) NOT NULL,
        email VARCHAR(160) NOT NULL DEFAULT '',
        location VARCHAR(200) NOT NULL DEFAULT '',
        qty VARCHAR(20) NOT NULL DEFAULT '',
        service VARCHAR(120) NOT NULL DEFAULT '',
        pour_date VARCHAR(20) NOT NULL DEFAULT '',
        notes TEXT NULL,
        lang CHAR(2) NOT NULL DEFAULT 'ar',
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_created (created_at),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // One-time import of inquiries saved while the site ran on files.
    $done = $pdo->query("SELECT 1 FROM kv WHERE k = '_inquiries_imported'")->fetchColumn();
    if (!$done) {
        $pdo->beginTransaction();
        $ins = $pdo->prepare('INSERT IGNORE INTO inquiries (id, created_at, status, name, phone, email, location, qty, service, pour_date, notes, lang)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ((array)file_json_read('inquiries.json', []) as $r) {
            if (empty($r['id'])) continue;
            $ins->execute([(string)$r['id'], gmdate('Y-m-d H:i:s', strtotime((string)($r['created'] ?? 'now')) ?: time()),
                ($r['status'] ?? 'new') === 'done' ? 'done' : 'new', (string)($r['name'] ?? ''), (string)($r['phone'] ?? ''),
                (string)($r['email'] ?? ''), (string)($r['location'] ?? ''), (string)($r['qty'] ?? ''), (string)($r['service'] ?? ''),
                (string)($r['date'] ?? ''), (string)($r['notes'] ?? ''), ($r['lang'] ?? 'ar') === 'en' ? 'en' : 'ar']);
        }
        $pdo->prepare("INSERT INTO kv (k, v) VALUES ('_inquiries_imported', ?)")->execute([gmdate('c')]);
        $pdo->commit();
    }
}

function kv_key(string $name): string
{
    return preg_replace('/\.json$/', '', basename($name));
}

/** Read a stored value (database key, or JSON file). */
function json_read(string $name, $default)
{
    $pdo = db();
    if (!$pdo) {
        return file_json_read($name, $default);
    }
    $st = $pdo->prepare('SELECT v FROM kv WHERE k = ?');
    $st->execute([kv_key($name)]);
    $raw = $st->fetchColumn();
    if ($raw === false) {
        // Not in the database yet: carry over the value saved in the file, if any.
        $val = file_json_read($name, null);
        if ($val === null) {
            return $default;
        }
        $pdo->prepare('INSERT IGNORE INTO kv (k, v) VALUES (?, ?)')->execute([kv_key($name), json_encode($val, JSON_UNESCAPED_UNICODE)]);
        return $val;
    }
    $val = json_decode((string)$raw, true);
    return $val === null ? $default : $val;
}

/** Read-modify-write a stored value under a lock. */
function json_update(string $name, $default, callable $fn)
{
    $pdo = db();
    if (!$pdo) {
        return file_json_update($name, $default, $fn);
    }
    $key = kv_key($name);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO kv (k, v) VALUES (?, ?)')->execute([$key, json_encode(file_json_read($name, $default), JSON_UNESCAPED_UNICODE)]);
        $st = $pdo->prepare('SELECT v FROM kv WHERE k = ? FOR UPDATE');
        $st->execute([$key]);
        $cur = json_decode((string)$st->fetchColumn(), true);
        if ($cur === null) {
            $cur = $default;
        }
        $new = $fn($cur);
        $pdo->prepare('UPDATE kv SET v = ? WHERE k = ?')->execute([json_encode($new, JSON_UNESCAPED_UNICODE), $key]);
        $pdo->commit();
        return $new;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ---------- Inquiries (customer requests) ---------- */

function inquiry_row(array $r): array
{
    return [
        'id' => (string)$r['id'],
        'created' => isset($r['created_at']) ? gmdate('c', strtotime($r['created_at'] . ' UTC')) : (string)($r['created'] ?? ''),
        'status' => (string)($r['status'] ?? 'new'),
        'name' => (string)($r['name'] ?? ''),
        'phone' => (string)($r['phone'] ?? ''),
        'email' => (string)($r['email'] ?? ''),
        'location' => (string)($r['location'] ?? ''),
        'qty' => (string)($r['qty'] ?? ''),
        'service' => (string)($r['service'] ?? ''),
        'date' => (string)($r['pour_date'] ?? $r['date'] ?? ''),
        'notes' => (string)($r['notes'] ?? ''),
        'lang' => (string)($r['lang'] ?? 'ar'),
    ];
}

/** All inquiries, newest first. */
function inquiries_all(int $limit = 5000): array
{
    $pdo = db();
    if (!$pdo) {
        return array_map('inquiry_row', array_slice((array)file_json_read('inquiries.json', []), 0, $limit));
    }
    $st = $pdo->prepare('SELECT * FROM inquiries ORDER BY created_at DESC LIMIT ' . max(1, $limit));
    $st->execute();
    return array_map('inquiry_row', $st->fetchAll());
}

function inquiries_add(array $e): void
{
    $pdo = db();
    if (!$pdo) {
        file_json_update('inquiries.json', [], function ($list) use ($e) {
            $list = is_array($list) ? $list : [];
            array_unshift($list, $e);
            return array_slice($list, 0, 5000);
        });
        return;
    }
    $pdo->prepare('INSERT INTO inquiries (id, created_at, status, name, phone, email, location, qty, service, pour_date, notes, lang)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
        $e['id'], gmdate('Y-m-d H:i:s', strtotime($e['created']) ?: time()), $e['status'], $e['name'], $e['phone'], $e['email'],
        $e['location'], $e['qty'], $e['service'], $e['date'], $e['notes'], $e['lang'],
    ]);
}

function inquiries_set_status(string $id, string $status): void
{
    $status = $status === 'done' ? 'done' : 'new';
    $pdo = db();
    if (!$pdo) {
        file_json_update('inquiries.json', [], function ($list) use ($id, $status) {
            foreach ((array)$list as $i => $r) if (($r['id'] ?? '') === $id) $list[$i]['status'] = $status;
            return $list;
        });
        return;
    }
    $pdo->prepare('UPDATE inquiries SET status = ? WHERE id = ?')->execute([$status, $id]);
}

function inquiries_delete(string $id): void
{
    $pdo = db();
    if (!$pdo) {
        file_json_update('inquiries.json', [], fn($list) => array_values(array_filter((array)$list, fn($r) => ($r['id'] ?? '') !== $id)));
        return;
    }
    $pdo->prepare('DELETE FROM inquiries WHERE id = ?')->execute([$id]);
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
    'year'           => ['سنة التأسيس', 'عام', '2014'],
    'capacity'       => ['الطاقة الإنتاجية الإجمالية (م³/ساعة)', 'عام', '480'],
    'phone'          => ['رقم الهاتف', 'تواصل', '+966 11 000 0000'],
    'whatsapp'       => ['رقم الواتساب', 'تواصل', '05XXXXXXXX'],
    'email'          => ['البريد الإلكتروني', 'تواصل', 'info@surmx.co'],
    'cr'             => ['رقم السجل التجاري', 'تواصل', '1010XXXXXX'],
    'plant1_ar'      => ['عنوان محطة المشاعل (عربي)', 'تواصل', 'حي المشاعل، الرياض'],
    'plant1_en'      => ['عنوان محطة المشاعل (English)', 'تواصل', 'Almashael district, Riyadh'],
    'plant2_ar'      => ['عنوان محطة الخير (عربي)', 'تواصل', 'حي الخير، الرياض'],
    'plant2_en'      => ['عنوان محطة الخير (English)', 'تواصل', 'Alkhair district, Riyadh'],
];

/** What the site shows when a field was never saved; the admin form starts from these. */
const CONTENT_DEFAULTS = [
    'year' => '2014', 'capacity' => '480',
    'plant1_ar' => 'حي المشاعل، الرياض', 'plant1_en' => 'Almashael district, Riyadh',
    'plant2_ar' => 'حي الخير، الرياض', 'plant2_en' => 'Alkhair district, Riyadh',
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

const CONTENT_VERSION = 2;

/**
 * One-time updates to saved content when the site ships new defaults.
 * v2: capabilities table (fleet) reset to the official sheet; sheet image removed from documents.
 */
function content_migrate(): void
{
    $c = json_read('content.json', []);
    if (!is_array($c) || (int)($c['v'] ?? 1) >= CONTENT_VERSION) {
        return;
    }
    json_update('content.json', [], function ($c) {
        $c = (array)$c;
        if ((int)($c['v'] ?? 1) < 2) {
            unset($c['fleet']);
            if (isset($c['documents']) && is_array($c['documents'])) {
                $c['documents'] = array_values(array_filter($c['documents'], fn($d) => ($d['id'] ?? '') !== 'capabilities-fleet'));
            }
        }
        $c['v'] = CONTENT_VERSION;
        return $c;
    });
}

function content_get(): array
{
    content_migrate();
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
    $d = data_dir() . '/uploads/' . (in_array($kind, ['certs', 'docs', 'profile'], true) ? $kind : 'clients');
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}

/** Public URL of an uploaded logo/certificate (relative to the site root). */
function media_url(string $kind, string $file): string
{
    return 'media.php?k=' . (in_array($kind, ['certs', 'docs', 'profile'], true) ? $kind : 'clients') . '&f=' . rawurlencode(basename($file));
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

require_once __DIR__ . '/profile-page.php';
