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
        $fleet[] = ['ar' => (string)$f['ar'], 'en' => (string)($f['en'] ?? ''), 'count' => (string)($f['count'] ?? '')];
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
header('Cache-Control: public, max-age=60');
json_out(['content' => $fields, 'clients' => $clients, 'certificates' => $certs, 'fleet' => $fleet, 'lines' => $lines, 'linesSet' => isset(json_read('content.json', [])['lines'])]);
