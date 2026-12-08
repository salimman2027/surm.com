<?php
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'error' => 'method'], 405);
}

// Honeypot: real visitors never fill this hidden field.
if (!empty($_POST['website'])) {
    json_out(['ok' => true]);
}

$name     = clean_text($_POST['name'] ?? '', 120);
$phone    = clean_text($_POST['phone'] ?? '', 40);
$email    = clean_text($_POST['email'] ?? '', 160);
$location = clean_text($_POST['location'] ?? '', 200);
$qty      = clean_text($_POST['qty'] ?? '', 20);
$service  = clean_text($_POST['service'] ?? '', 120);
$date     = clean_text($_POST['date'] ?? '', 20);
$notes    = clean_text($_POST['notes'] ?? '', 3000);
$lang     = ($_POST['lang'] ?? 'ar') === 'en' ? 'en' : 'ar';

if ($name === '' || $phone === '') {
    json_out(['ok' => false, 'error' => 'required'], 422);
}
if (!preg_match('/^[0-9+\-\s()]{6,40}$/', $phone)) {
    json_out(['ok' => false, 'error' => 'phone'], 422);
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_out(['ok' => false, 'error' => 'email'], 422);
}

// Simple rate limit: at most 5 requests per IP every 10 minutes.
$ip = client_ip();
$now = time();
$limited = false;
json_update('rate.json', [], function ($rate) use ($ip, $now, &$limited) {
    $rate = is_array($rate) ? $rate : [];
    foreach ($rate as $k => $times) {
        $rate[$k] = array_values(array_filter((array)$times, fn($t) => $t > $now - 600));
        if (!$rate[$k]) unset($rate[$k]);
    }
    $key = hash('sha256', $ip);
    if (count($rate[$key] ?? []) >= 5) {
        $limited = true;
        return $rate;
    }
    $rate[$key][] = $now;
    return $rate;
});
if ($limited) {
    json_out(['ok' => false, 'error' => 'rate'], 429);
}

$id = bin2hex(random_bytes(6));
$entry = [
    'id'        => $id,
    'created'   => gmdate('c'),
    'status'    => 'new',
    'name'      => $name,
    'phone'     => $phone,
    'email'     => $email,
    'location'  => $location,
    'qty'       => $qty,
    'service'   => $service,
    'date'      => $date,
    'notes'     => $notes,
    'lang'      => $lang,
];

json_update('inquiries.json', [], function ($list) use ($entry) {
    $list = is_array($list) ? $list : [];
    array_unshift($list, $entry);
    return array_slice($list, 0, 5000);
});

// Optional e-mail notification (set the address in the admin page).
$to = settings()['notify_email'] ?? '';
if ($to && filter_var($to, FILTER_VALIDATE_EMAIL) && function_exists('mail')) {
    $host = preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'surmx.co');
    $body = "طلب جديد من الموقع / New website request\n\n"
        . "Name: $name\nPhone: $phone\nEmail: $email\nLocation: $location\n"
        . "Volume (m3): $qty\nService: $service\nPour date: $date\n\n$notes\n";
    $headers = "From: website@$host\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    if ($email !== '') {
        $headers .= "Reply-To: $email\r\n";
    }
    @mail($to, '=?UTF-8?B?' . base64_encode('طلب جديد – ' . $name) . '?=', $body, $headers);
}

json_out(['ok' => true, 'id' => $id]);
