<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';

$c = content_get();
$fields = [];
foreach (CONTENT_FIELDS as $k => $_) {
    $v = trim((string)($c['fields'][$k] ?? ''));
    if ($v !== '') $fields[$k] = $v;
}
$clients = [];
foreach ($c['clients'] as $cl) {
    if (!empty($cl['file']) && is_file(media_dir('clients') . '/' . basename($cl['file']))) {
        $clients[] = ['name' => (string)($cl['name'] ?? ''), 'url' => media_url('clients', $cl['file'])];
    }
}
$certs = [];
$customCerts = isset(json_read('content.json', [])['certificates']);
if ($customCerts) {
    foreach ($c['certificates'] as $ct) {
        $url = (!empty($ct['file']) && is_file(media_dir('certs') . '/' . basename($ct['file']))) ? media_url('certs', $ct['file']) : '';
        $certs[] = ['title' => (string)$ct['title'], 'desc_ar' => (string)($ct['desc_ar'] ?? ''), 'desc_en' => (string)($ct['desc_en'] ?? ''), 'url' => $url];
    }
}
$fleet = [];
if (isset(json_read('content.json', [])['fleet'])) {
    foreach ($c['fleet'] as $f) {
        if (trim((string)($f['ar'] ?? '')) === '') continue;
        $fleet[] = ['ar' => (string)$f['ar'], 'en' => (string)($f['en'] ?? ''), 'count' => (string)($f['count'] ?? ''),
            'note_ar' => (string)($f['note_ar'] ?? ''), 'note_en' => (string)($f['note_en'] ?? '')];
    }
}
$lines = [];
if (isset(json_read('content.json', [])['lines'])) {
    foreach ($c['lines'] as $l) {
        if (trim((string)($l['ar'] ?? '')) === '') continue;
        $lines[] = ['ar' => (string)$l['ar'], 'en' => (string)($l['en'] ?? ''), 'plants' => (string)($l['plants'] ?? ''),
            'capacity' => (string)($l['capacity'] ?? ''), 'lab' => !empty($l['lab'])];
    }
}
$documents = [];
$pinfo = profile_info();
if ($pinfo) {
    $documents[] = ['ar' => 'الملف التعريفي للشركة', 'en' => 'Company profile', 'url' => 'profile.php', 'ext' => 'pdf'];
}
foreach ($c['documents'] as $d) {
    $url = document_url($d);
    if ($url === '' || trim((string)($d['ar'] ?? '')) === '') continue;
    $documents[] = ['ar' => (string)$d['ar'], 'en' => (string)($d['en'] ?? ''), 'url' => $url,
        'ext' => strtolower(pathinfo(parse_url($url, PHP_URL_PATH) === 'media.php' ? (string)$d['file'] : $url, PATHINFO_EXTENSION))];
}
foreach ($certs as $ct) {
    if ($ct['url'] === '') continue;
    $documents[] = ['ar' => 'شهادة ' . $ct['title'], 'en' => $ct['title'] . ' certificate', 'url' => $ct['url'], 'ext' => 'cert'];
}
header('Cache-Control: public, max-age=60');
json_out(['content' => $fields, 'clients' => $clients, 'certificates' => $certs, 'fleet' => $fleet, 'lines' => $lines, 'linesSet' => isset(json_read('content.json', [])['lines']), 'documents' => $documents]);
