<?php
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('sudais_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => dirname($_SERVER['SCRIPT_NAME']) . '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Invalid request. Reload the page and try again.');
    }
}

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'] = [$msg, $type];
}

function go(string $query = ''): void
{
    header('Location: ./' . ($query ? '?' . $query : ''));
    exit;
}

function fmt_time(string $iso): string
{
    try {
        $d = new DateTime($iso);
        $d->setTimezone(new DateTimeZone('Asia/Riyadh'));
        return $d->format('Y-m-d  H:i');
    } catch (Exception $e) {
        return $iso;
    }
}

function fmt_size(int $bytes): string
{
    return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : max(1, round($bytes / 1024)) . ' KB';
}

/**
 * Validate and store one uploaded file in uploads/<kind>/.
 * Returns [filename, null] on success or [null, error message].
 */
function store_upload(array $f, string $kind, array $exts, int $max): array
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return [null, 'لم يتم رفع الملف.'];
    }
    if ($f['size'] > $max) {
        return [null, 'الملف أكبر من ' . fmt_size($max) . '.'];
    }
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
    if ($ext === 'jpeg') $ext = 'jpg';
    if (!in_array($ext, $exts, true)) {
        return [null, 'نوع الملف غير مسموح (' . implode(', ', $exts) . ').'];
    }
    if ($ext === 'pdf') {
        if ((string)file_get_contents($f['tmp_name'], false, null, 0, 5) !== '%PDF-') return [null, 'ملف PDF غير صالح.'];
    } elseif (@getimagesize($f['tmp_name']) === false) {
        return [null, 'الصورة غير صالحة.'];
    }
    $name = $kind . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], media_dir($kind) . '/' . $name)) {
        return [null, 'تعذر حفظ الملف على السيرفر.'];
    }
    @chmod(media_dir($kind) . '/' . $name, 0640);
    return [$name, null];
}

/** Turn $_FILES['x'] with multiple files into a simple list. */
function files_list(?array $f): array
{
    if (!$f || !isset($f['name'])) return [];
    if (!is_array($f['name'])) return [$f];
    $out = [];
    foreach ($f['name'] as $i => $_) {
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

$admin = json_read('admin.json', null);
$action = $_POST['action'] ?? '';
$ip = client_ip();

/* ---------- First-time setup ---------- */
if (!$admin) {
    $error = '';
    if ($action === 'setup') {
        check_csrf();
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $user = clean_text($_POST['user'] ?? '', 60);
        $pass = (string)($_POST['pass'] ?? '');
        $pass2 = (string)($_POST['pass2'] ?? '');
        if (!password_verify($code, SETUP_CODE_HASH)) {
            $error = 'كود الإعداد غير صحيح.';
            sleep(1);
        } elseif ($user === '' || mb_strlen($pass) < 10) {
            $error = 'اسم المستخدم مطلوب، وكلمة المرور ١٠ أحرف على الأقل.';
        } elseif ($pass !== $pass2) {
            $error = 'كلمتا المرور غير متطابقتين.';
        } else {
            json_update('admin.json', null, fn() => [
                'user' => $user,
                'hash' => password_hash($pass, PASSWORD_DEFAULT),
                'created' => gmdate('c'),
            ]);
            session_regenerate_id(true);
            $_SESSION['admin'] = $user;
            flash('تم إنشاء حساب الأدمن. أهلاً بك!');
            go();
        }
    }
    render_head('إعداد لوحة التحكم');
    ?>
    <main class="auth">
      <form method="post" class="card">
        <h1>إعداد لوحة التحكم</h1>
        <p class="muted">أول مرة فقط: أنشئ حساب الأدمن باستخدام كود الإعداد.</p>
        <?php if ($error): ?><p class="alert err"><?= h($error) ?></p><?php endif; ?>
        <input type="hidden" name="action" value="setup">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <label>كود الإعداد<input name="code" required autocomplete="off" dir="ltr" placeholder="XXXX-XXXX-XXXX"></label>
        <label>اسم المستخدم<input name="user" required autocomplete="username" dir="ltr" autocapitalize="none" autocorrect="off" spellcheck="false"></label>
        <label>كلمة المرور (١٠ أحرف على الأقل)<input type="password" name="pass" required minlength="10" autocomplete="new-password" dir="ltr"></label>
        <label>تأكيد كلمة المرور<input type="password" name="pass2" required minlength="10" autocomplete="new-password" dir="ltr"></label>
        <button class="btn">إنشاء الحساب</button>
      </form>
    </main>
    <?php
    render_foot();
    exit;
}

/* ---------- Login ---------- */
if ($action === 'logout') {
    check_csrf();
    $_SESSION = [];
    session_destroy();
    go();
}

if (empty($_SESSION['admin'])) {
    $error = '';
    $fails = json_read('login_fail.json', []);
    $key = hash('sha256', $ip);
    $recent = array_filter((array)($fails[$key] ?? []), fn($t) => $t > time() - 900);
    $locked = count($recent) >= 5;

    // Forgotten username/password: reset them with the one-time setup code.
    if ($action === 'reset') {
        check_csrf();
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        $user = clean_text($_POST['user'] ?? '', 60);
        $pass = (string)($_POST['pass'] ?? '');
        $pass2 = (string)($_POST['pass2'] ?? '');
        if ($locked) {
            $error = 'محاولات كثيرة. حاول مرة أخرى بعد ١٥ دقيقة.';
        } elseif (!password_verify($code, SETUP_CODE_HASH)) {
            json_update('login_fail.json', [], function ($f) use ($key) {
                $f = is_array($f) ? $f : [];
                $f[$key][] = time();
                return $f;
            });
            sleep(1);
            $error = 'كود الإعداد غير صحيح.';
        } elseif ($user === '' || mb_strlen($pass) < 10) {
            $error = 'اسم المستخدم مطلوب، وكلمة المرور ١٠ أحرف على الأقل.';
        } elseif ($pass !== $pass2) {
            $error = 'كلمتا المرور غير متطابقتين.';
        } else {
            json_update('admin.json', null, fn($a) => array_merge((array)$a, [
                'user' => $user,
                'hash' => password_hash($pass, PASSWORD_DEFAULT),
                'reset' => gmdate('c'),
            ]));
            json_update('login_fail.json', [], function ($f) use ($key) { unset($f[$key]); return $f; });
            session_regenerate_id(true);
            $_SESSION['admin'] = $user;
            flash('تم تعيين اسم المستخدم وكلمة المرور الجديدة.');
            go();
        }
    }

    if ($action === 'login') {
        check_csrf();
        if ($locked) {
            $error = 'محاولات كثيرة. حاول مرة أخرى بعد ١٥ دقيقة.';
        } else {
            $user = trim((string)($_POST['user'] ?? ''));
            $pass = (string)($_POST['pass'] ?? '');
            if (strcasecmp((string)$admin['user'], $user) === 0 && password_verify($pass, $admin['hash'])) {
                json_update('login_fail.json', [], function ($f) use ($key) { unset($f[$key]); return $f; });
                session_regenerate_id(true);
                $_SESSION['admin'] = $admin['user'];
                go();
            }
            json_update('login_fail.json', [], function ($f) use ($key) {
                $f = is_array($f) ? $f : [];
                $f[$key] = array_values(array_filter((array)($f[$key] ?? []), fn($t) => $t > time() - 900));
                $f[$key][] = time();
                return $f;
            });
            sleep(1);
            $error = 'اسم المستخدم أو كلمة المرور غير صحيحة.';
        }
    }
    $showReset = isset($_GET['reset']) || $action === 'reset';
    render_head('تسجيل الدخول');
    if ($showReset): ?>
    <main class="auth">
      <form method="post" class="card" action="./?reset=1">
        <h1>استعادة الدخول</h1>
        <p class="muted">اكتب كود الإعداد، ثم اختر اسم مستخدم وكلمة مرور جديدة.</p>
        <?php if ($error): ?><p class="alert err"><?= h($error) ?></p><?php endif; ?>
        <input type="hidden" name="action" value="reset">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <label>كود الإعداد<input name="code" required autocomplete="off" dir="ltr" placeholder="XXXX-XXXX-XXXX"></label>
        <label>اسم المستخدم الجديد<input name="user" required autocomplete="username" dir="ltr" autocapitalize="none"></label>
        <label>كلمة المرور الجديدة (١٠ أحرف على الأقل)<input type="password" name="pass" required minlength="10" autocomplete="new-password" dir="ltr"></label>
        <label>تأكيد كلمة المرور<input type="password" name="pass2" required minlength="10" autocomplete="new-password" dir="ltr"></label>
        <button class="btn">حفظ والدخول</button>
        <p class="muted" style="text-align:center;margin-top:14px"><a href="./">رجوع لتسجيل الدخول</a></p>
      </form>
    </main>
    <?php render_foot(); exit; endif; ?>
    <main class="auth">
      <form method="post" class="card">
        <h1>لوحة التحكم</h1>
        <?php if ($error): ?><p class="alert err"><?= h($error) ?></p><?php endif; ?>
        <input type="hidden" name="action" value="login">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <label>اسم المستخدم<input name="user" required autocomplete="username" dir="ltr" autocapitalize="none" autocorrect="off" spellcheck="false"></label>
        <label>كلمة المرور<input type="password" name="pass" required autocomplete="current-password" dir="ltr"></label>
        <button class="btn">دخول</button>
        <p class="muted" style="text-align:center;margin-top:14px"><a href="./?reset=1">نسيت اسم المستخدم أو كلمة المرور؟</a></p>
      </form>
    </main>
    <?php
    render_foot();
    exit;
}

/* ---------- Logged-in actions ---------- */
if ($action !== '') {
    check_csrf();

    if ($action === 'status' || $action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $to = ($_POST['to'] ?? '') === 'done' ? 'done' : 'new';
        if ($action === 'delete') inquiries_delete($id); else inquiries_set_status($id, $to);
        flash($action === 'delete' ? 'تم حذف الطلب.' : 'تم تحديث حالة الطلب.');
        go(http_build_query(['tab' => 'inquiries', 'f' => $_POST['f'] ?? 'all']));
    }

    /* ---- Web company profile (sections) ---- */
    if (in_array($action, ['psec_save', 'psec_add', 'psec_delete', 'psec_move', 'psec_reset'], true)) {
        $secs = profile_page_get();
        $id = (string)($_POST['id'] ?? '');
        $idx = null;
        foreach ($secs as $i => $sx) if ($sx['id'] === $id) $idx = $i;
        $back = 'tab=profile';

        if ($action === 'psec_reset') {
            profile_page_save(profile_defaults());
            flash('تمت استعادة البروفايل الافتراضي.');
            go($back);
        }
        if ($action === 'psec_add') {
            $type = in_array($_POST['type'] ?? '', ['text', 'cards', 'list'], true) ? $_POST['type'] : 'text';
            $tar = clean_text($_POST['title_ar'] ?? '', 80);
            if ($tar === '') { flash('اكتب عنوان القسم.', 'err'); go($back . '#add'); }
            $new = pp_sec('s' . bin2hex(random_bytes(4)), $type, $tar, clean_text($_POST['title_en'] ?? '', 80));
            $pos = (int)($_POST['pos'] ?? -1);
            if ($pos >= 0 && $pos < count($secs)) array_splice($secs, $pos + 1, 0, [$new]); else $secs[] = $new;
            profile_page_save($secs);
            flash('تمت إضافة القسم. اكتب محتواه ثم اضغط حفظ.');
            go($back . '&open=' . $new['id'] . '#' . $new['id']);
        }
        if ($idx === null) { flash('القسم غير موجود.', 'err'); go($back); }

        if ($action === 'psec_delete') {
            if ($secs[$idx]['type'] === 'cover') { flash('لا يمكن حذف الغلاف، يمكنك إخفاؤه.', 'err'); go($back); }
            if (!empty($secs[$idx]['image'])) @unlink(media_dir('profile') . '/' . basename($secs[$idx]['image']));
            array_splice($secs, $idx, 1);
            profile_page_save($secs);
            flash('تم حذف القسم.');
            go($back);
        }
        if ($action === 'psec_move') {
            $to = ($_POST['dir'] ?? '') === 'up' ? $idx - 1 : $idx + 1;
            if ($to >= 0 && $to < count($secs)) { [$secs[$idx], $secs[$to]] = [$secs[$to], $secs[$idx]]; profile_page_save($secs); }
            go($back . '#' . $id);
        }
        // psec_save
        $sx = $secs[$idx];
        $sx['visible'] = !empty($_POST['visible']);
        $sx['title_ar'] = clean_text($_POST['title_ar'] ?? '', 120) ?: $sx['title_ar'];
        $sx['title_en'] = clean_text($_POST['title_en'] ?? '', 120);
        $multi = fn($v) => trim(str_replace("\r\n", "\n", mb_substr((string)$v, 0, 6000)));
        $sx['intro_ar'] = $multi($_POST['intro_ar'] ?? '');
        $sx['intro_en'] = $multi($_POST['intro_en'] ?? '');
        if (in_array($sx['type'], PROFILE_ITEM_TYPES, true)) {
            $items = [];
            foreach ((array)($_POST['items'] ?? []) as $it) {
                $row = ['ar' => clean_text($it['ar'] ?? '', 120), 'en' => clean_text($it['en'] ?? '', 120),
                    'text_ar' => clean_text($it['text_ar'] ?? '', 600), 'text_en' => clean_text($it['text_en'] ?? '', 600)];
                if (implode('', $row) !== '') $items[] = $row;
            }
            $sx['items'] = $items;
        }
        if (!empty($_POST['remove_image']) && !empty($sx['image'])) {
            @unlink(media_dir('profile') . '/' . basename($sx['image']));
            $sx['image'] = '';
        }
        $img = $_FILES['image'] ?? null;
        if ($img && ($img['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$file, $err] = store_upload($img, 'profile', ['jpg', 'png', 'webp'], 6 * 1048576);
            if ($err) { flash('الصورة: ' . $err, 'err'); go($back . '&open=' . $id . '#' . $id); }
            if (!empty($sx['image'])) @unlink(media_dir('profile') . '/' . basename($sx['image']));
            $sx['image'] = $file;
        }
        $secs[$idx] = $sx;
        profile_page_save($secs);
        flash('تم حفظ قسم "' . $sx['title_ar'] . '".');
        go($back . '#' . $id);
    }

    if ($action === 'upload_profile') {
        $f = $_FILES['profile'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
            flash($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE
                ? 'الملف أكبر من الحد المسموح على الاستضافة.'
                : 'لم يتم رفع الملف. اختر ملف PDF وحاول مرة أخرى.', 'err');
            go('tab=profile');
        }
        if ($f['size'] > MAX_PROFILE_BYTES) {
            flash('الملف أكبر من ' . fmt_size(MAX_PROFILE_BYTES) . '.', 'err');
            go('tab=profile');
        }
        $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 5);
        $mime = function_exists('finfo_open') ? (string)finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']) : 'application/pdf';
        if ($head !== '%PDF-' || stripos($mime, 'pdf') === false) {
            flash('الملف لازم يكون PDF.', 'err');
            go('tab=profile');
        }
        $name = 'profile-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.pdf';
        $dest = data_dir() . '/uploads/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest)) {
            flash('تعذر حفظ الملف على السيرفر.', 'err');
            go('tab=profile');
        }
        @chmod($dest, 0640);
        $old = profile_info();
        json_update('profile.json', null, fn() => [
            'file' => $name,
            'original' => clean_text($f['name'] ?? '', 200),
            'size' => (int)$f['size'],
            'uploaded' => gmdate('c'),
            'by' => $_SESSION['admin'],
            'previous' => $old ? basename($old['file']) : null,
        ]);
        // Keep only the current and the previous version.
        $keep = [$name, $old ? basename($old['file']) : ''];
        foreach (glob(data_dir() . '/uploads/profile-*.pdf') ?: [] as $p) {
            if (!in_array(basename($p), $keep, true)) @unlink($p);
        }
        flash('تم رفع الملف التعريفي الجديد، وهو الآن متاح على الموقع.');
        go('tab=profile');
    }

    if ($action === 'restore_profile') {
        $info = json_read('profile.json', null);
        $prev = $info['previous'] ?? null;
        if ($prev && is_file(data_dir() . '/uploads/' . basename($prev))) {
            json_update('profile.json', null, fn() => [
                'file' => basename($prev),
                'original' => 'النسخة السابقة',
                'size' => filesize(data_dir() . '/uploads/' . basename($prev)),
                'uploaded' => gmdate('c'),
                'by' => $_SESSION['admin'],
                'previous' => $info['file'],
            ]);
            flash('تم الرجوع للنسخة السابقة.');
        }
        go('tab=profile');
    }

    if ($action === 'remove_profile') {
        json_update('profile.json', null, fn($i) => $i ? array_merge($i, ['file' => '', 'previous' => $i['file']]) : null);
        flash('تم إخفاء الملف التعريفي من الموقع. يمكنك استرجاعه من "النسخة السابقة".');
        go('tab=profile');
    }

    if ($action === 'content_fields') {
        $vals = [];
        foreach (CONTENT_FIELDS as $k => $_) {
            $vals[$k] = clean_text($_POST['c'][$k] ?? '', 200);
        }
        if ($vals['email'] !== '' && !filter_var($vals['email'], FILTER_VALIDATE_EMAIL)) {
            flash('البريد الإلكتروني غير صحيح.', 'err');
            go('tab=content');
        }
        json_update('content.json', [], function ($c) use ($vals) { $c = (array)$c; $c['fields'] = $vals; return $c; });
        flash('تم حفظ بيانات الموقع، وستظهر على الموقع خلال دقيقة.');
        go('tab=content#fields');
    }

    if ($action === 'lines_save') {
        $rows = [];
        foreach ((array)($_POST['lines'] ?? []) as $r) {
            $ar = clean_text($r['ar'] ?? '', 60);
            if ($ar === '') continue;
            $rows[] = ['ar' => $ar, 'en' => clean_text($r['en'] ?? '', 60), 'plants' => clean_text($r['plants'] ?? '', 12),
                'capacity' => clean_text($r['capacity'] ?? '', 12), 'lab' => !empty($r['lab'])];
        }
        json_update('content.json', [], function ($c) use ($rows) { $c = (array)$c; $c['lines'] = $rows; return $c; });
        flash('تم حفظ خطوط الإنتاج.');
        go('tab=content#lines');
    }

    if ($action === 'fleet_save') {
        $rows = [];
        foreach ((array)($_POST['fleet'] ?? []) as $r) {
            $ar = clean_text($r['ar'] ?? '', 60);
            if ($ar === '') continue;
            $rows[] = ['ar' => $ar, 'en' => clean_text($r['en'] ?? '', 60), 'count' => clean_text($r['count'] ?? '', 20),
                'note_ar' => clean_text($r['note_ar'] ?? '', 80), 'note_en' => clean_text($r['note_en'] ?? '', 80)];
        }
        json_update('content.json', [], function ($c) use ($rows) { $c = (array)$c; $c['fleet'] = $rows; return $c; });
        flash('تم حفظ جدول المعدات.');
        go('tab=content#fleet');
    }

    if ($action === 'client_add') {
        $added = 0; $errors = [];
        $label = clean_text($_POST['name'] ?? '', 100);
        foreach (files_list($_FILES['logos'] ?? null) as $f) {
            [$name, $err] = store_upload($f, 'clients', ['png', 'jpg', 'webp', 'gif'], 3 * 1024 * 1024);
            if ($err) { $errors[] = ($f['name'] ?? '') . ': ' . $err; continue; }
            json_update('content.json', [], function ($c) use ($name, $label) {
                $c = (array)$c; $c['clients'] = (array)($c['clients'] ?? []);
                $c['clients'][] = ['id' => bin2hex(random_bytes(5)), 'name' => $label, 'file' => $name];
                return $c;
            });
            $added++;
        }
        flash($errors ? implode(' — ', $errors) : "تمت إضافة $added شعار.", $errors ? 'err' : 'ok');
        go('tab=content#clients');
    }

    if ($action === 'client_delete') {
        $id = (string)($_POST['id'] ?? '');
        json_update('content.json', [], function ($c) use ($id) {
            $c = (array)$c; $keep = [];
            foreach ((array)($c['clients'] ?? []) as $cl) {
                if (($cl['id'] ?? '') === $id) { @unlink(media_dir('clients') . '/' . basename($cl['file'] ?? '')); continue; }
                $keep[] = $cl;
            }
            $c['clients'] = $keep; return $c;
        });
        flash('تم حذف الشعار.');
        go('tab=content#clients');
    }

    if ($action === 'client_move') {
        $id = (string)($_POST['id'] ?? ''); $dir = ($_POST['dir'] ?? '') === 'up' ? -1 : 1;
        json_update('content.json', [], function ($c) use ($id, $dir) {
            $c = (array)$c; $l = array_values((array)($c['clients'] ?? []));
            foreach ($l as $i => $cl) {
                if (($cl['id'] ?? '') === $id && isset($l[$i + $dir])) { [$l[$i], $l[$i + $dir]] = [$l[$i + $dir], $l[$i]]; break; }
            }
            $c['clients'] = $l; return $c;
        });
        go('tab=content#clients');
    }

    if (in_array($action, ['doc_save', 'doc_delete', 'doc_move'], true)) {
        $id = (string)($_POST['id'] ?? '');
        $file = null;
        if ($action === 'doc_save' && !empty($_FILES['file']['name'])) {
            [$file, $err] = store_upload($_FILES['file'], 'docs', ['pdf', 'png', 'jpg', 'webp'], 25 * 1024 * 1024);
            if ($err) { flash($err, 'err'); go('tab=content#docs'); }
        }
        $ar = clean_text($_POST['ar'] ?? '', 120);
        $en = clean_text($_POST['en'] ?? '', 120);
        if ($action === 'doc_save' && $ar === '') { flash('اسم المستند مطلوب.', 'err'); go('tab=content#docs'); }
        if ($action === 'doc_save' && $id === '' && !$file) { flash('اختر ملف المستند (PDF أو صورة).', 'err'); go('tab=content#docs'); }
        $current = content_get()['documents'];
        $dir = ($_POST['dir'] ?? '') === 'up' ? -1 : 1;
        json_update('content.json', [], function ($c) use ($current, $id, $action, $ar, $en, $file, $dir) {
            $c = (array)$c; $list = array_values($current); $found = false;
            foreach ($list as $i => $d) {
                if (($d['id'] ?? '') !== $id) continue;
                $found = true;
                if ($action === 'doc_delete') {
                    if (!empty($d['file'])) @unlink(media_dir('docs') . '/' . basename($d['file']));
                    $c['documents_removed'] = array_values(array_unique(array_merge((array)($c['documents_removed'] ?? []), [$id])));
                    array_splice($list, $i, 1);
                } elseif ($action === 'doc_move') {
                    if (isset($list[$i + $dir])) { [$list[$i], $list[$i + $dir]] = [$list[$i + $dir], $list[$i]]; }
                } else {
                    if ($file && !empty($d['file'])) @unlink(media_dir('docs') . '/' . basename($d['file']));
                    $list[$i]['ar'] = $ar; $list[$i]['en'] = $en;
                    if ($file) { $list[$i]['file'] = $file; $list[$i]['static'] = ''; }
                }
                break;
            }
            if (!$found && $action === 'doc_save') {
                $list[] = ['id' => bin2hex(random_bytes(5)), 'ar' => $ar, 'en' => $en, 'file' => $file, 'static' => ''];
            }
            $c['documents'] = $list; return $c;
        });
        flash($action === 'doc_delete' ? 'تم حذف المستند.' : ($action === 'doc_move' ? 'تم تغيير الترتيب.' : 'تم حفظ المستند.'));
        go('tab=content#docs');
    }

    if ($action === 'cert_save' || $action === 'cert_delete') {
        $id = (string)($_POST['id'] ?? '');
        $title = clean_text($_POST['title'] ?? '', 80);
        $file = null; $err = null;
        if ($action === 'cert_save' && !empty($_FILES['file']['name'])) {
            [$file, $err] = store_upload($_FILES['file'], 'certs', ['pdf', 'png', 'jpg', 'webp'], 15 * 1024 * 1024);
            if ($err) { flash($err, 'err'); go('tab=content#certs'); }
        }
        if ($action === 'cert_save' && $title === '') { flash('اسم الشهادة مطلوب.', 'err'); go('tab=content#certs'); }
        $current = content_get()['certificates'];
        $data = [
            'title' => $title,
            'desc_ar' => clean_text($_POST['desc_ar'] ?? '', 300),
            'desc_en' => clean_text($_POST['desc_en'] ?? '', 300),
        ];
        $removeFile = !empty($_POST['remove_file']);
        json_update('content.json', [], function ($c) use ($current, $id, $action, $data, $file, $removeFile) {
            $c = (array)$c; $list = []; $found = false;
            foreach ($current as $ct) {
                if (($ct['id'] ?? '') === $id) {
                    $found = true;
                    if ($action === 'cert_delete') { if (!empty($ct['file'])) @unlink(media_dir('certs') . '/' . basename($ct['file'])); continue; }
                    if (($file || $removeFile) && !empty($ct['file'])) @unlink(media_dir('certs') . '/' . basename($ct['file']));
                    $ct = array_merge($ct, $data);
                    if ($file) $ct['file'] = $file; elseif ($removeFile) $ct['file'] = '';
                }
                $list[] = $ct;
            }
            if (!$found && $action === 'cert_save') {
                $list[] = $data + ['id' => bin2hex(random_bytes(5)), 'file' => $file ?: ''];
            }
            $c['certificates'] = $list; return $c;
        });
        flash($action === 'cert_delete' ? 'تم حذف الشهادة.' : 'تم حفظ الشهادة.');
        go('tab=content#certs');
    }

    if ($action === 'settings') {
        $email = clean_text($_POST['notify_email'] ?? '', 160);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('البريد الإلكتروني غير صحيح.', 'err');
        } else {
            json_update('settings.json', [], fn($s) => array_merge((array)$s, ['notify_email' => $email]));
            flash('تم حفظ الإعدادات.');
        }
        go('tab=settings');
    }

    if ($action === 'password') {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $new2 = (string)($_POST['new2'] ?? '');
        if (!password_verify($cur, $admin['hash'])) {
            flash('كلمة المرور الحالية غير صحيحة.', 'err');
        } elseif (mb_strlen($new) < 10 || $new !== $new2) {
            flash('كلمة المرور الجديدة لازم تكون ١٠ أحرف على الأقل ومتطابقة.', 'err');
        } else {
            json_update('admin.json', null, fn($a) => array_merge((array)$a, ['hash' => password_hash($new, PASSWORD_DEFAULT)]));
            session_regenerate_id(true);
            flash('تم تغيير كلمة المرور.');
        }
        go('tab=settings');
    }

    go();
}

/* ---------- CSV export ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $rows = inquiries_all();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inquiries-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel shows Arabic correctly
    fputcsv($out, ['التاريخ', 'الحالة', 'الاسم', 'الجوال', 'البريد', 'الموقع', 'الكمية م3', 'الخدمة', 'تاريخ الصب', 'التفاصيل']);
    foreach ($rows as $r) {
        $cells = [fmt_time($r['created'] ?? ''), ($r['status'] ?? '') === 'done' ? 'تم' : 'جديد',
            $r['name'] ?? '', $r['phone'] ?? '', $r['email'] ?? '', $r['location'] ?? '', $r['qty'] ?? '',
            $r['service'] ?? '', $r['date'] ?? '', $r['notes'] ?? ''];
        // Stop spreadsheet formula injection.
        $cells = array_map(fn($c) => preg_match('/^[=+\-@]/', (string)$c) ? "'" . $c : $c, $cells);
        fputcsv($out, $cells);
    }
    fclose($out);
    exit;
}

/* ---------- Dashboard ---------- */
$tab = $_GET['tab'] ?? 'inquiries';
if (!in_array($tab, ['inquiries', 'profile', 'content', 'settings'], true)) $tab = 'inquiries';
$all = inquiries_all();
$newCount = count(array_filter($all, fn($r) => ($r['status'] ?? 'new') === 'new'));
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

render_head('لوحة التحكم');
?>
<header class="top">
  <div class="wrap top-in">
    <a href="./" class="brand">السديس · لوحة التحكم</a>
    <nav class="tabs">
      <a href="?tab=inquiries" class="<?= $tab === 'inquiries' ? 'on' : '' ?>">الطلبات<?php if ($newCount): ?> <span class="badge"><?= $newCount ?></span><?php endif; ?></a>
      <a href="?tab=profile" class="<?= $tab === 'profile' ? 'on' : '' ?>">الملف التعريفي</a>
      <a href="?tab=content" class="<?= $tab === 'content' ? 'on' : '' ?>">محتوى الموقع</a>
      <a href="?tab=settings" class="<?= $tab === 'settings' ? 'on' : '' ?>">الإعدادات</a>
    </nav>
    <form method="post" class="logout">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button name="action" value="logout" class="link">خروج</button>
    </form>
  </div>
</header>
<main class="wrap">
<?php if ($flash): ?><p class="alert <?= $flash[1] === 'err' ? 'err' : 'ok' ?>"><?= h($flash[0]) ?></p><?php endif; ?>

<?php if ($tab === 'inquiries'):
    $f = $_GET['f'] ?? 'all';
    $q = trim((string)($_GET['q'] ?? ''));
    $rows = array_values(array_filter($all, function ($r) use ($f, $q) {
        if ($f !== 'all' && ($r['status'] ?? 'new') !== $f) return false;
        if ($q !== '') {
            $hay = mb_strtolower(implode(' ', [$r['name'] ?? '', $r['phone'] ?? '', $r['email'] ?? '', $r['location'] ?? '', $r['notes'] ?? '']));
            if (mb_strpos($hay, mb_strtolower($q)) === false) return false;
        }
        return true;
    }));
?>
  <div class="bar">
    <h1>طلبات العملاء</h1>
    <a class="btn ghost" href="?export=csv">تنزيل Excel (CSV)</a>
  </div>
  <form class="filters" method="get">
    <input type="hidden" name="tab" value="inquiries">
    <div class="seg">
      <?php foreach (['all' => 'الكل (' . count($all) . ')', 'new' => 'جديدة (' . $newCount . ')', 'done' => 'تمت (' . (count($all) - $newCount) . ')'] as $k => $label): ?>
        <a href="?<?= h(http_build_query(['tab' => 'inquiries', 'f' => $k, 'q' => $q])) ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>
    <input type="hidden" name="f" value="<?= h($f) ?>">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="بحث بالاسم أو الجوال…">
  </form>

  <?php if (!$rows): ?>
    <p class="empty"><?= $all ? 'لا توجد طلبات مطابقة.' : 'لا توجد طلبات حتى الآن. ستظهر هنا أول ما يرسل عميل نموذج الطلب من الموقع.' ?></p>
  <?php endif; ?>

  <div class="list">
  <?php foreach ($rows as $r):
      $done = ($r['status'] ?? 'new') === 'done';
      $waNum = preg_replace('/\D/', '', $r['phone'] ?? '');
      if (strpos($waNum, '05') === 0) $waNum = '966' . substr($waNum, 1);
  ?>
    <article class="item <?= $done ? 'done' : '' ?>">
      <div class="item-head">
        <div>
          <span class="pill <?= $done ? 'pill-done' : 'pill-new' ?>"><?= $done ? 'تم' : 'جديد' ?></span>
          <strong><?= h($r['name'] ?? '') ?></strong>
        </div>
        <time><?= h(fmt_time($r['created'] ?? '')) ?></time>
      </div>
      <dl>
        <dt>الجوال</dt><dd dir="ltr"><a href="tel:<?= h($r['phone'] ?? '') ?>"><?= h($r['phone'] ?? '') ?></a>
          <?php if ($waNum): ?> · <a href="https://wa.me/<?= h($waNum) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></dd>
        <?php if (!empty($r['email'])): ?><dt>البريد</dt><dd dir="ltr"><a href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a></dd><?php endif; ?>
        <?php if (!empty($r['service'])): ?><dt>الخدمة</dt><dd><?= h($r['service']) ?></dd><?php endif; ?>
        <?php if (!empty($r['qty'])): ?><dt>الكمية</dt><dd><?= h($r['qty']) ?> م³</dd><?php endif; ?>
        <?php if (!empty($r['location'])): ?><dt>الموقع</dt><dd><?= h($r['location']) ?></dd><?php endif; ?>
        <?php if (!empty($r['date'])): ?><dt>تاريخ الصب</dt><dd><?= h($r['date']) ?></dd><?php endif; ?>
      </dl>
      <?php if (!empty($r['notes'])): ?><p class="notes"><?= nl2br(h($r['notes'])) ?></p><?php endif; ?>
      <form method="post" class="actions">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= h($r['id'] ?? '') ?>">
        <input type="hidden" name="f" value="<?= h($f) ?>">
        <input type="hidden" name="to" value="<?= $done ? 'new' : 'done' ?>">
        <button name="action" value="status" class="btn small<?= $done ? ' ghost' : '' ?>"><?= $done ? 'إرجاع كجديد' : 'تم التواصل ✓' ?></button>
        <button name="action" value="delete" class="btn small danger" onclick="return confirm('حذف هذا الطلب نهائياً؟')">حذف</button>
      </form>
    </article>
  <?php endforeach; ?>
  </div>

<?php elseif ($tab === 'profile'):
    $info = profile_info();
    $pinfo = json_read('profile.json', null);
    $hasPrev = $pinfo && !empty($pinfo['previous']) && is_file(data_dir() . '/uploads/' . basename($pinfo['previous']));
    $secs = profile_page_get();
    $openId = (string)($_GET['open'] ?? '');
?>
  <h1>الملف التعريفي</h1>
  <section class="card pp-head">
    <p>الملف التعريفي صفحة على الموقع، والزائر يقدر يحمّلها PDF من زرار <strong>"تحميل PDF"</strong> فيها. أي تعديل هنا بيظهر في الصفحة والـPDF على طول.</p>
    <p class="row"><a class="btn" href="../company-profile.php" target="_blank" rel="noopener">فتح صفحة الملف التعريفي</a></p>
    <p class="muted small">خطوط الإنتاج وجدول المعدات والشهادات والعملاء وبيانات التواصل بتتسحب من تاب <a href="?tab=content">محتوى الموقع</a>، فبتعدّلها من هناك مرة واحدة.</p>
  </section>

  <h2 class="pp-title">الأقسام (بالترتيب)</h2>
  <div class="pp-list">
  <?php foreach ($secs as $i => $sx):
      $hasItems = in_array($sx['type'], PROFILE_ITEM_TYPES, true);
      $isData = in_array($sx['type'], ['lines', 'fleet', 'iso', 'clients', 'contact'], true);
      $items = (array)($sx['items'] ?? []);
  ?>
    <details class="card psec<?= empty($sx['visible']) ? ' off' : '' ?>" id="<?= h($sx['id']) ?>"<?= $openId === $sx['id'] ? ' open' : '' ?>>
      <summary>
        <span class="pnum"><?= $i + 1 ?></span>
        <span class="pname"><?= h($sx['title_ar']) ?><small><?= h(PROFILE_TYPES[$sx['type']] ?? $sx['type']) ?><?= empty($sx['visible']) ? ' · مخفي' : '' ?></small></span>
        <span class="pedit">تعديل</span>
      </summary>
      <form method="post" enctype="multipart/form-data" class="pform">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="psec_save">
        <input type="hidden" name="id" value="<?= h($sx['id']) ?>">
        <label class="check"><input type="checkbox" name="visible" value="1"<?= !empty($sx['visible']) ? ' checked' : '' ?>> يظهر في الملف التعريفي</label>
        <div class="g2">
          <label><?= $sx['type'] === 'cover' ? 'العنوان الكبير (عربي)' : 'عنوان القسم (عربي)' ?><input name="title_ar" value="<?= h($sx['title_ar']) ?>" required></label>
          <label>Title (English)<input name="title_en" value="<?= h($sx['title_en']) ?>" dir="ltr"></label>
        </div>
        <?php $big = $sx['type'] === 'text'; ?>
        <div class="g2">
          <label><?= $big ? 'النص (عربي) — سطر فاضي بين كل فقرة' : ($sx['type'] === 'cover' ? 'الجملة التعريفية (عربي)' : 'مقدمة القسم (عربي، اختياري)') ?><textarea name="intro_ar" rows="<?= $big ? 9 : 3 ?>"><?= h($sx['intro_ar']) ?></textarea></label>
          <label><?= $big ? 'Text (English) — blank line between paragraphs' : 'Intro (English, optional)' ?><textarea name="intro_en" rows="<?= $big ? 9 : 3 ?>" dir="ltr"><?= h($sx['intro_en']) ?></textarea></label>
        </div>

        <?php if ($hasItems): ?>
          <h3 class="ph"><?= $sx['type'] === 'cover' ? 'الأرقام تحت الغلاف' : ($sx['type'] === 'list' ? 'النقاط' : 'الكروت') ?></h3>
          <div class="pitems" data-items>
          <?php foreach ($items as $j => $it): ?>
            <div class="pitem">
              <?php if ($sx['type'] === 'cover'): ?>
                <label>الرقم<input name="items[<?= $j ?>][ar]" value="<?= h($it['ar']) ?>" dir="ltr"></label>
                <label>الوصف (عربي)<input name="items[<?= $j ?>][text_ar]" value="<?= h($it['text_ar']) ?>"></label>
                <label>Label (English)<input name="items[<?= $j ?>][text_en]" value="<?= h($it['text_en']) ?>" dir="ltr"></label>
              <?php else: ?>
                <label>العنوان (عربي)<input name="items[<?= $j ?>][ar]" value="<?= h($it['ar']) ?>"></label>
                <label>Title (English)<input name="items[<?= $j ?>][en]" value="<?= h($it['en']) ?>" dir="ltr"></label>
                <label>الوصف (عربي)<textarea name="items[<?= $j ?>][text_ar]" rows="2"><?= h($it['text_ar']) ?></textarea></label>
                <label>Description (English)<textarea name="items[<?= $j ?>][text_en]" rows="2" dir="ltr"><?= h($it['text_en']) ?></textarea></label>
              <?php endif; ?>
              <div class="pbtns"><button type="button" class="btn small ghost" data-up>↑</button><button type="button" class="btn small ghost" data-down>↓</button><button type="button" class="btn small danger" data-del>حذف</button></div>
            </div>
          <?php endforeach; ?>
          </div>
          <template data-tpl>
            <div class="pitem">
              <?php if ($sx['type'] === 'cover'): ?>
                <label>الرقم<input name="items[__i__][ar]" dir="ltr"></label>
                <label>الوصف (عربي)<input name="items[__i__][text_ar]"></label>
                <label>Label (English)<input name="items[__i__][text_en]" dir="ltr"></label>
              <?php else: ?>
                <label>العنوان (عربي)<input name="items[__i__][ar]"></label>
                <label>Title (English)<input name="items[__i__][en]" dir="ltr"></label>
                <label>الوصف (عربي)<textarea name="items[__i__][text_ar]" rows="2"></textarea></label>
                <label>Description (English)<textarea name="items[__i__][text_en]" rows="2" dir="ltr"></textarea></label>
              <?php endif; ?>
              <div class="pbtns"><button type="button" class="btn small ghost" data-up>↑</button><button type="button" class="btn small ghost" data-down>↓</button><button type="button" class="btn small danger" data-del>حذف</button></div>
            </div>
          </template>
          <button type="button" class="btn ghost" data-add>+ <?= $sx['type'] === 'cover' ? 'إضافة رقم' : ($sx['type'] === 'list' ? 'إضافة نقطة' : 'إضافة كارت') ?></button>
        <?php elseif ($isData): ?>
          <p class="muted small">محتوى هذا القسم من تاب <a href="?tab=content">محتوى الموقع</a>. هنا تعدّل العنوان والمقدمة بس.</p>
        <?php endif; ?>

        <div class="pimg">
          <?php if (!empty($sx['image'])): ?>
            <img src="../<?= h(media_url('profile', $sx['image'])) ?>" alt="">
            <label class="check"><input type="checkbox" name="remove_image" value="1"> حذف الصورة</label>
          <?php endif; ?>
          <label><?= !empty($sx['image']) ? 'تغيير الصورة' : 'صورة للقسم (اختياري)' ?> — JPG/PNG/WEBP<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        </div>
        <div class="row"><button class="btn">حفظ القسم</button></div>
      </form>
      <form method="post" class="row pmove">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= h($sx['id']) ?>">
        <input type="hidden" name="action" value="psec_move">
        <button name="dir" value="up" class="btn small ghost"<?= $i === 0 ? ' disabled' : '' ?>>↑ لأعلى</button>
        <button name="dir" value="down" class="btn small ghost"<?= $i === count($secs) - 1 ? ' disabled' : '' ?>>↓ لأسفل</button>
        <?php if ($sx['type'] !== 'cover'): ?><button name="action" value="psec_delete" class="btn small danger" onclick="return confirm('حذف هذا القسم من الملف التعريفي؟')">حذف القسم</button><?php endif; ?>
      </form>
    </details>
  <?php endforeach; ?>
  </div>

  <section class="card add-box" id="add">
    <h3>+ إضافة قسم جديد</h3>
    <form method="post" class="pform">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="psec_add">
      <div class="g2">
        <label>عنوان القسم (عربي)<input name="title_ar" required placeholder="مثال: مشاريعنا"></label>
        <label>Title (English)<input name="title_en" dir="ltr" placeholder="e.g. Our projects"></label>
      </div>
      <div class="g2">
        <label>نوع القسم
          <select name="type"><option value="text">نص وفقرات</option><option value="cards">كروت (عنوان + وصف)</option><option value="list">قائمة نقاط</option></select></label>
        <label>مكانه
          <select name="pos"><option value="-1">في الآخر</option>
            <?php foreach ($secs as $i => $sx): ?><option value="<?= $i ?>">بعد: <?= h($sx['title_ar']) ?></option><?php endforeach; ?></select></label>
      </div>
      <div class="row"><button class="btn">إضافة القسم</button></div>
    </form>
  </section>

  <details class="card">
    <summary><strong>ملف PDF جاهز (اختياري)</strong> <span class="muted small">— لو عندك نسخة مصممة جاهزة</span></summary>
    <div style="margin-top:12px">
    <?php if ($info): ?>
      <p>مرفوع في <strong><?= h(fmt_time($info['uploaded'])) ?></strong> · <?= h(fmt_size((int)$info['size'])) ?>. بيظهر كرابط "النسخة المطبوعة الأصلية" أسفل صفحة الملف التعريفي.</p>
      <p class="row"><a class="btn ghost" href="../profile.php" target="_blank" rel="noopener">عرض الملف</a>
        <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= h($csrf) ?>">
          <button name="action" value="remove_profile" class="btn ghost danger" onclick="return confirm('إخفاء ملف الـPDF؟')">إخفاء</button></form></p>
    <?php else: ?>
      <p class="muted">لا يوجد ملف PDF مرفوع. ده مش ضروري، لأن الزائر بيحمّل الصفحة نفسها PDF.</p>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="upload">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="upload_profile">
      <input type="file" name="profile" accept="application/pdf,.pdf" required>
      <button class="btn">رفع</button>
    </form>
    <?php if ($hasPrev): ?>
      <form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <button name="action" value="restore_profile" class="btn ghost small">الرجوع للنسخة السابقة</button></form>
    <?php endif; ?>
    </div>
  </details>

  <form method="post" style="margin-top:18px">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <button name="action" value="psec_reset" class="btn ghost small danger" onclick="return confirm('استعادة كل الأقسام لنصوصها الأصلية؟ هتضيع تعديلاتك على الأقسام.')">استعادة النصوص الأصلية</button>
  </form>

  <script>
  (function () {
    var n = 1000;
    document.querySelectorAll('.pform').forEach(function (form) {
      var box = form.querySelector('[data-items]');
      if (!box) return;
      form.querySelector('[data-add]').addEventListener('click', function () {
        box.insertAdjacentHTML('beforeend', form.querySelector('[data-tpl]').innerHTML.replace(/__i__/g, String(n++)));
        box.lastElementChild.querySelector('input,textarea').focus();
      });
      box.addEventListener('click', function (e) {
        var it = e.target.closest('.pitem'); if (!it) return;
        if (e.target.matches('[data-del]')) it.remove();
        else if (e.target.matches('[data-up]') && it.previousElementSibling) box.insertBefore(it, it.previousElementSibling);
        else if (e.target.matches('[data-down]') && it.nextElementSibling) box.insertBefore(it.nextElementSibling, it);
      });
    });
    var h = location.hash.slice(1), d = h && document.getElementById(h);
    if (d && d.tagName === 'DETAILS') { d.scrollIntoView(); }
  })();
  </script>

<?php elseif ($tab === 'content'):
    $c = content_get();
    $groups = [];
    foreach (CONTENT_FIELDS as $k => [$label, $group, $ph]) $groups[$group][$k] = [$label, $ph];
?>
  <h1>محتوى الموقع</h1>
  <p class="muted">التغييرات تظهر على الموقع خلال دقيقة. الخانات الفارغة تبقى كما هي على الموقع.</p>
  <nav class="jump subtabs"><a href="#fields">البيانات</a><a href="#lines">خطوط الإنتاج</a><a href="#fleet">المعدات</a><a href="#docs">المستندات</a><a href="#certs">الشهادات</a><a href="#clients">العملاء</a></nav>

  <script>
  (function () {
    var ids = ['fields', 'lines', 'fleet', 'docs', 'certs', 'clients'];
    function show() {
      var cur = (location.hash || '').slice(1);
      if (ids.indexOf(cur) < 0) cur = 'fields';
      ids.forEach(function (id) {
        var sec = document.getElementById(id);
        if (sec) sec.hidden = id !== cur;
      });
      document.querySelectorAll('.subtabs a').forEach(function (a) {
        a.classList.toggle('on', a.getAttribute('href') === '#' + cur);
      });
    }
    document.addEventListener('DOMContentLoaded', function () {
      show();
      document.querySelectorAll('.subtabs a').forEach(function (a) {
        a.addEventListener('click', function (e) {
          e.preventDefault();
          history.replaceState(null, '', a.getAttribute('href'));
          show();
          window.scrollTo(0, 0);
        });
      });
    });
    window.addEventListener('hashchange', show);
  })();
  </script>

  <section class="card" id="fields">
    <h2>البيانات الأساسية</h2>
    <form method="post" class="fields">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="content_fields">
      <?php foreach ($groups as $gname => $items): ?>
        <fieldset><legend><?= h($gname) ?></legend>
          <div class="grid2">
          <?php foreach ($items as $k => [$label, $ph]):
              $ltr = in_array($k, ['phone', 'whatsapp', 'email', 'cr', 'year', 'capacity', 'line1_plants', 'line1_capacity', 'line2_plants', 'line2_capacity'], true) || substr($k, -3) === '_en'; ?>
            <label><?= h($label) ?><input name="c[<?= h($k) ?>]" value="<?= h(($c['fields'][$k] ?? '') !== '' ? $c['fields'][$k] : (CONTENT_DEFAULTS[$k] ?? '')) ?>" placeholder="<?= h('مثال: ' . $ph) ?>"<?= $ltr ? ' dir="ltr"' : '' ?>></label>
          <?php endforeach; ?>
          </div>
        </fieldset>
      <?php endforeach; ?>
      <button class="btn">حفظ البيانات</button>
    </form>
  </section>

  <section class="card" id="lines">
    <h2>خطوط الإنتاج</h2>
    <p class="muted small">أضف خطاً أو احذفه أو عدّل بياناته، ثم اضغط "حفظ الخطوط". الخانات الفارغة لا تظهر على الموقع.</p>
    <form method="post" class="fleet-form" id="linesForm">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="lines_save">
      <div id="linesRows">
      <?php foreach ($c['lines'] as $i => $l): ?>
        <div class="fleet-row line-row">
          <label>اسم الخط (عربي)<input name="lines[<?= $i ?>][ar]" value="<?= h($l['ar'] ?? '') ?>" required placeholder="مثال: المشاعل"></label>
          <label>Line name (English)<input name="lines[<?= $i ?>][en]" value="<?= h($l['en'] ?? '') ?>" dir="ltr" placeholder="e.g. Almashael"></label>
          <label class="cnt">محطات الخلط<input name="lines[<?= $i ?>][plants]" value="<?= h($l['plants'] ?? '') ?>" dir="ltr" inputmode="numeric"></label>
          <label class="cnt">الطاقة م³/ساعة<input name="lines[<?= $i ?>][capacity]" value="<?= h($l['capacity'] ?? '') ?>" dir="ltr" inputmode="numeric"></label>
          <label class="check"><input type="checkbox" name="lines[<?= $i ?>][lab]" value="1"<?= !empty($l['lab']) ? ' checked' : '' ?>> مختبر جودة</label>
          <button type="button" class="btn small danger del" onclick="this.closest('.fleet-row').remove()">حذف</button>
        </div>
      <?php endforeach; ?>
      </div>
      <template id="linesTpl">
        <div class="fleet-row line-row">
          <label>اسم الخط (عربي)<input name="lines[__i__][ar]" required placeholder="مثال: المشاعل"></label>
          <label>Line name (English)<input name="lines[__i__][en]" dir="ltr" placeholder="e.g. Almashael"></label>
          <label class="cnt">محطات الخلط<input name="lines[__i__][plants]" dir="ltr" inputmode="numeric"></label>
          <label class="cnt">الطاقة م³/ساعة<input name="lines[__i__][capacity]" dir="ltr" inputmode="numeric"></label>
          <label class="check"><input type="checkbox" name="lines[__i__][lab]" value="1" checked> مختبر جودة</label>
          <button type="button" class="btn small danger del" onclick="this.closest('.fleet-row').remove()">حذف</button>
        </div>
      </template>
      <div class="row">
        <button type="button" class="btn ghost" id="linesAdd">+ إضافة خط</button>
        <button class="btn">حفظ الخطوط</button>
      </div>
    </form>
    <script>
      (function () {
        var n = 1000;
        document.getElementById('linesAdd').addEventListener('click', function () {
          var html = document.getElementById('linesTpl').innerHTML.replace(/__i__/g, String(n++));
          var box = document.getElementById('linesRows');
          box.insertAdjacentHTML('beforeend', html);
          box.lastElementChild.querySelector('input').focus();
        });
      })();
    </script>
  </section>

  <section class="card" id="fleet">
    <h2>الإمكانيات والمعدات والأسطول (جدول)</h2>
    <p class="muted small">عدّل أي بند، أو احذفه بزر "حذف"، أو أضف بنداً جديداً، ثم اضغط "حفظ المعدات".</p>
    <form method="post" class="fleet-form" id="fleetForm">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="fleet_save">
      <div id="fleetRows">
      <?php foreach ($c['fleet'] as $i => $f): ?>
        <div class="fleet-row">
          <label>البند (عربي)<input name="fleet[<?= $i ?>][ar]" value="<?= h($f['ar'] ?? '') ?>" required></label>
          <label>Item (English)<input name="fleet[<?= $i ?>][en]" value="<?= h($f['en'] ?? '') ?>" dir="ltr"></label>
          <label class="cnt">العدد / الطاقة<input name="fleet[<?= $i ?>][count]" value="<?= h($f['count'] ?? '') ?>" dir="ltr"></label>
          <label class="note">ملاحظة (عربي، اختياري)<input name="fleet[<?= $i ?>][note_ar]" value="<?= h($f['note_ar'] ?? '') ?>" placeholder="مثال: طاقتها 480 م³/ساعة"></label>
          <label class="note">Note (English, optional)<input name="fleet[<?= $i ?>][note_en]" value="<?= h($f['note_en'] ?? '') ?>" dir="ltr" placeholder="e.g. 480 m³/h"></label>
          <button type="button" class="btn small danger del" onclick="this.closest('.fleet-row').remove()">حذف</button>
        </div>
      <?php endforeach; ?>
      </div>
      <template id="fleetTpl">
        <div class="fleet-row">
          <label>البند (عربي)<input name="fleet[__i__][ar]" required></label>
          <label>Item (English)<input name="fleet[__i__][en]" dir="ltr"></label>
          <label class="cnt">العدد / الطاقة<input name="fleet[__i__][count]" dir="ltr"></label>
          <label class="note">ملاحظة (عربي، اختياري)<input name="fleet[__i__][note_ar]" placeholder="مثال: طاقتها 480 م³/ساعة"></label>
          <label class="note">Note (English, optional)<input name="fleet[__i__][note_en]" dir="ltr" placeholder="e.g. 480 m³/h"></label>
          <button type="button" class="btn small danger del" onclick="this.closest('.fleet-row').remove()">حذف</button>
        </div>
      </template>
      <div class="row">
        <button type="button" class="btn ghost" id="fleetAdd">+ إضافة بند</button>
        <button class="btn">حفظ المعدات</button>
      </div>
      <p class="muted small">التعديلات (إضافة أو حذف) لا تظهر على الموقع إلا بعد الضغط على "حفظ المعدات".</p>
    </form>
    <script>
      (function () {
        var n = 1000;
        document.getElementById('fleetAdd').addEventListener('click', function () {
          var html = document.getElementById('fleetTpl').innerHTML.replace(/__i__/g, String(n++));
          var box = document.getElementById('fleetRows');
          box.insertAdjacentHTML('beforeend', html);
          box.lastElementChild.querySelector('input').focus();
        });
      })();
    </script>
    </form>
  </section>

  <section class="card" id="docs">
    <h2>مستندات الشركة</h2>
    <p class="muted small">تظهر في قسم "مستندات الشركة" على الموقع. الملف التعريفي وملفات الشهادات تُضاف للقسم تلقائياً. PDF أو صورة، حتى 25 MB.</p>
    <?php foreach ($c['documents'] as $i => $d): $url = document_url($d); ?>
      <form method="post" enctype="multipart/form-data" class="cert">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= h($d['id'] ?? '') ?>">
        <input type="hidden" name="dir" value="down">
        <div class="grid2">
          <label>اسم المستند (عربي)<input name="ar" value="<?= h($d['ar'] ?? '') ?>" required></label>
          <label>Document name (English)<input name="en" value="<?= h($d['en'] ?? '') ?>" dir="ltr"></label>
          <label>تغيير الملف (اختياري)<input type="file" name="file" accept=".pdf,image/png,image/jpeg,image/webp"></label>
        </div>
        <div class="row">
          <?php if ($url): ?><a href="../<?= h($url) ?>" target="_blank" rel="noopener">الملف الحالي</a><?php else: ?><span class="muted small">لا يوجد ملف — لن يظهر على الموقع</span><?php endif; ?>
          <button name="action" value="doc_save" class="btn small">حفظ</button>
          <?php if ($i > 0): ?><button name="action" value="doc_move" class="btn small ghost" formnovalidate onclick="this.form.dir.value='up'">↑ تقديم</button><?php endif; ?>
          <button name="action" value="doc_delete" class="btn small danger" formnovalidate onclick="return confirm('حذف هذا المستند من الموقع؟')">حذف</button>
        </div>
      </form>
    <?php endforeach; ?>
    <div class="add-box">
      <h3>+ إضافة مستند جديد</h3>
      <form method="post" enctype="multipart/form-data" class="cert">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="">
        <div class="grid2">
          <label>اسم المستند (عربي)<input name="ar" required placeholder="مثال: شهادة الغرفة التجارية"></label>
          <label>Document name (English)<input name="en" dir="ltr" placeholder="e.g. Chamber of Commerce certificate"></label>
          <label>الملف (PDF أو صورة)<input type="file" name="file" accept=".pdf,image/png,image/jpeg,image/webp" required></label>
        </div>
        <button name="action" value="doc_save" class="btn">رفع وإضافة</button>
      </form>
    </div>
  </section>

  <section class="card" id="certs">
    <h2>شهادات ISO والاعتمادات</h2>
    <p class="muted small">تقدر ترفع صورة أو PDF لكل شهادة، فيظهر زر "عرض الشهادة" على الموقع.</p>
    <?php foreach ($c['certificates'] as $ct): ?>
      <form method="post" enctype="multipart/form-data" class="cert">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="<?= h($ct['id'] ?? '') ?>">
        <div class="grid2">
          <label>اسم الشهادة<input name="title" value="<?= h($ct['title'] ?? '') ?>" dir="ltr" required></label>
          <label>ملف الشهادة (PDF أو صورة)<input type="file" name="file" accept=".pdf,image/png,image/jpeg,image/webp"></label>
          <label>الوصف (عربي)<input name="desc_ar" value="<?= h($ct['desc_ar'] ?? '') ?>"></label>
          <label>الوصف (English)<input name="desc_en" value="<?= h($ct['desc_en'] ?? '') ?>" dir="ltr"></label>
        </div>
        <div class="row">
          <?php if (!empty($ct['file'])): ?>
            <a href="../<?= h(media_url('certs', $ct['file'])) ?>" target="_blank" rel="noopener">الملف الحالي</a>
            <label class="check"><input type="checkbox" name="remove_file" value="1"> حذف الملف</label>
          <?php endif; ?>
          <button name="action" value="cert_save" class="btn small">حفظ</button>
          <button name="action" value="cert_delete" class="btn small danger" formnovalidate onclick="return confirm('حذف هذه الشهادة من الموقع؟')">حذف</button>
        </div>
      </form>
    <?php endforeach; ?>
    <div class="add-box">
      <h3>+ إضافة شهادة جديدة</h3>
      <form method="post" enctype="multipart/form-data" class="cert">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="id" value="">
        <div class="grid2">
          <label>اسم الشهادة<input name="title" dir="ltr" required placeholder="SASO / Quality Mark"></label>
          <label>ملف الشهادة (PDF أو صورة)<input type="file" name="file" accept=".pdf,image/png,image/jpeg,image/webp"></label>
          <label>الوصف (عربي)<input name="desc_ar"></label>
          <label>الوصف (English)<input name="desc_en" dir="ltr"></label>
        </div>
        <button name="action" value="cert_save" class="btn">رفع وإضافة الشهادة</button>
      </form>
    </div>
  </section>

  <section class="card" id="clients">
    <h2>شعارات العملاء</h2>
    <p class="muted small">PNG أو JPG أو WEBP، حتى 3 MB للصورة. القسم يظهر على الموقع أول ما تضيف شعار.</p>
    <?php if ($c['clients']): ?>
      <div class="logos">
      <?php foreach ($c['clients'] as $i => $cl): ?>
        <div class="logo-item">
          <img src="../<?= h(media_url('clients', $cl['file'] ?? '')) ?>" alt="<?= h($cl['name'] ?? '') ?>">
          <span class="small muted"><?= h($cl['name'] ?: '—') ?></span>
          <form method="post" class="row">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="id" value="<?= h($cl['id'] ?? '') ?>">
            <?php if ($i > 0): ?><button name="action" value="client_move" class="btn small ghost" onclick="this.form.dir.value='up'" aria-label="تقديم">→</button><?php endif; ?>
            <?php if ($i < count($c['clients']) - 1): ?><button name="action" value="client_move" class="btn small ghost" onclick="this.form.dir.value='down'" aria-label="تأخير">←</button><?php endif; ?>
            <input type="hidden" name="dir" value="down">
            <button name="action" value="client_delete" class="btn small danger" onclick="return confirm('حذف هذا الشعار؟')">حذف</button>
          </form>
        </div>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="upload">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="client_add">
      <input type="file" name="logos[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple required>
      <input name="name" placeholder="اسم العميل (اختياري)">
      <button class="btn">إضافة الشعار</button>
    </form>
  </section>

<?php else: $s = settings(); ?>
  <h1>الإعدادات</h1>
  <section class="card">
    <h2>التخزين</h2>
    <?php if (db()): $cnt = (int)db()->query('SELECT COUNT(*) FROM inquiries')->fetchColumn(); ?>
      <p><span class="pill pill-done">متصل</span> قاعدة بيانات <b>MySQL</b> — <?= $cnt ?> طلب محفوظ.</p>
    <?php elseif (db_configured()): ?>
      <p><span class="pill pill-new">غير متصل</span> قاعدة البيانات مضبوطة لكن الاتصال فشل، والموقع يعمل الآن بالملفات. تأكد من اسم قاعدة البيانات والمستخدم وكلمة المرور.</p>
      <?php if (!empty($GLOBALS['DB_ERROR'])): ?><p class="muted small" dir="ltr"><?= h(substr((string)$GLOBALS['DB_ERROR'], 0, 300)) ?></p><?php endif; ?>
    <?php else: ?>
      <p><span class="pill pill-new">ملفات</span> البيانات محفوظة في ملفات على السيرفر. أضف بيانات قاعدة البيانات في GitHub لتفعيل MySQL.</p>
    <?php endif; ?>
  </section>
  <section class="card">
    <h2>إشعار بالبريد عند وصول طلب جديد</h2>
    <form method="post" class="stack">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="settings">
      <label>البريد الإلكتروني (اختياري)<input type="email" name="notify_email" value="<?= h($s['notify_email'] ?? '') ?>" dir="ltr" placeholder="sales@surmx.co"></label>
      <p class="muted small">قد تصل الرسائل إلى مجلد Spam في البداية. الطلبات تُحفظ هنا دائماً حتى لو لم يصل البريد.</p>
      <button class="btn">حفظ</button>
    </form>
  </section>
  <section class="card">
    <h2>تغيير كلمة المرور</h2>
    <form method="post" class="stack">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="password">
      <label>كلمة المرور الحالية<input type="password" name="current" required autocomplete="current-password" dir="ltr"></label>
      <label>كلمة المرور الجديدة (١٠ أحرف على الأقل)<input type="password" name="new" required minlength="10" autocomplete="new-password" dir="ltr"></label>
      <label>تأكيد كلمة المرور الجديدة<input type="password" name="new2" required minlength="10" autocomplete="new-password" dir="ltr"></label>
      <button class="btn">تغيير</button>
    </form>
  </section>
<?php endif; ?>
</main>
<?php
render_foot();

/* ---------- Layout ---------- */
function render_head(string $title): void
{ ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · السديس</title>
<style>
:root{--green:#078428;--green-d:#055E1C;--orange:#F2A52A;--ink:#16201A;--paper:#F3F2EE;--muted:#5A625C;--line:#E2E2DC;--red:#B42318}
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:var(--paper);color:var(--ink);line-height:1.6}
a{color:var(--green)}
h1{font-size:24px;margin:0 0 16px}h2{font-size:17px;margin:0 0 10px}
.wrap{max-width:960px;margin:0 auto;padding:0 16px}
main.wrap{padding-top:20px;padding-bottom:60px}
.top{background:var(--ink);color:#fff;border-top:5px solid var(--green)}
.top-in{display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px;padding-top:12px;padding-bottom:12px}
.brand{color:#fff;text-decoration:none;font-weight:700}
.tabs{display:flex;gap:4px;flex:1;flex-wrap:wrap}
.tabs a{color:#C3CBC5;text-decoration:none;padding:8px 12px;border-radius:6px}
.tabs a.on{background:rgba(255,255,255,.12);color:#fff}
.badge{background:var(--orange);color:var(--ink);font-size:12px;font-weight:700;border-radius:10px;padding:1px 7px}
.logout{margin:0}.link{background:none;border:0;color:#C3CBC5;cursor:pointer;font:inherit;padding:8px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:20px;margin-bottom:16px}
.auth{min-height:100vh;display:grid;place-items:center;padding:20px}
.auth .card{width:100%;max-width:380px;display:flex;flex-direction:column;gap:12px;border-top:5px solid var(--green)}
label{display:flex;flex-direction:column;gap:4px;font-size:14px;color:var(--muted)}
input,select{font:inherit;padding:11px 12px;border:1px solid #C9CBC4;border-radius:8px;background:#fff;color:var(--ink);min-height:44px}
input:focus,button:focus-visible,a:focus-visible{outline:2px solid var(--orange);outline-offset:1px}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--green);color:#fff;border:0;border-radius:8px;padding:10px 18px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none;min-height:44px}
.btn:hover{background:var(--green-d);color:#fff}
.btn.ghost{background:#fff;color:var(--ink);border:1px solid #C9CBC4}
.btn.ghost:hover{background:var(--paper)}
.btn.danger{color:var(--red)}
.btn.small{padding:6px 12px;font-size:14px;min-height:38px}
.btn.small.danger{background:#fff;border:1px solid #F1C6C2}
.alert{padding:12px 14px;border-radius:8px;margin:0 0 16px}
.alert.ok{background:#E7F4EA;color:#0B5A20}.alert.err{background:#FDECEA;color:var(--red)}
.muted{color:var(--muted)}.small{font-size:13px}
.bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px}
.bar h1{margin:0}
.filters{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px}
.filters input[type=search]{flex:1;min-width:200px}
.seg{display:flex;background:#fff;border:1px solid var(--line);border-radius:8px;overflow:hidden}
.seg a{padding:10px 14px;text-decoration:none;color:var(--muted);font-size:14px}
.seg a.on{background:var(--ink);color:#fff}
.empty{background:#fff;border:1px dashed #C9CBC4;border-radius:10px;padding:30px;text-align:center;color:var(--muted)}
.list{display:flex;flex-direction:column;gap:12px}
.item{background:#fff;border:1px solid var(--line);border-inline-start:5px solid var(--orange);border-radius:10px;padding:16px}
.item.done{border-inline-start-color:#B9C4BC;opacity:.85}
.item-head{display:flex;flex-wrap:wrap;justify-content:space-between;gap:6px;margin-bottom:8px}
.item-head time{color:var(--muted);font-size:13px}
.pill{font-size:12px;font-weight:700;border-radius:20px;padding:2px 10px;margin-inline-end:6px}
.pill-new{background:#FFF1D6;color:#8A5A00}.pill-done{background:#E7F4EA;color:#0B5A20}
dl{display:grid;grid-template-columns:auto 1fr;gap:4px 14px;margin:0;font-size:15px}
dt{color:var(--muted)}dd{margin:0;text-align:start}
dd[dir=ltr]{text-align:right}
.notes{background:var(--paper);border-radius:8px;padding:10px 12px;margin:10px 0 0;font-size:15px;white-space:normal}
.actions{display:flex;gap:8px;margin-top:12px}
.row{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.inline{display:inline;margin:0}
.upload{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.upload input[type=file]{flex:1;min-width:220px}
.stack{display:flex;flex-direction:column;gap:12px;max-width:420px}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}
fieldset{border:1px solid var(--line);border-radius:8px;padding:14px;margin:0 0 14px}
legend{font-weight:700;padding:0 6px}
.cert{border:1px solid var(--line);border-radius:8px;padding:14px;margin-bottom:12px;display:flex;flex-direction:column;gap:10px}
.check{flex-direction:row;align-items:center;gap:6px;white-space:nowrap}.check input{min-height:auto}
details.add summary{cursor:pointer;color:var(--green);font-weight:600;padding:8px 0}
.logos{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin-bottom:16px}
.logo-item{border:1px solid var(--line);border-radius:8px;padding:10px;display:flex;flex-direction:column;gap:6px;align-items:center}
.logo-item img{width:100%;height:70px;object-fit:contain}
.subtabs{position:sticky;top:0;z-index:5;background:var(--paper);padding:8px 0}.subtabs a.on{background:var(--green);border-color:var(--green);color:#fff}section[hidden]{display:none!important}.jump{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}.jump a{background:#fff;border:1px solid var(--line);border-radius:20px;padding:6px 14px;text-decoration:none;font-size:14px;color:var(--ink)}
.add-box{border:2px dashed #BFD9C5;background:#F5FAF6;border-radius:10px;padding:14px;margin-top:6px}
.add-box h3{font-size:16px;margin:0 0 10px;color:var(--green)}
.add-box .cert{border:0;padding:0;margin:0}
.fleet-form{display:flex;flex-direction:column;gap:10px}
#fleetRows{display:flex;flex-direction:column;gap:10px}
.fleet-row{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1.4fr) 90px auto;gap:10px;align-items:end;border:1px solid var(--line);border-radius:8px;padding:12px}
.fleet-row input{min-width:0;width:100%;box-sizing:border-box;padding:9px 10px}
.fleet-row label{min-width:0}
.fleet-row .del{min-height:44px}
#fleetRows .fleet-row{grid-template-columns:minmax(0,1fr) minmax(0,1fr) 140px auto}
@media (max-width:640px){#fleetRows .fleet-row{grid-template-columns:minmax(0,1fr) auto}#fleetRows .fleet-row label.note{grid-column:1/-1}}
.line-row{grid-template-columns:minmax(0,1.3fr) minmax(0,1.3fr) 100px 110px auto auto}
@media (max-width:640px){.fleet-row,.line-row{grid-template-columns:minmax(0,1fr) auto}.line-row label.cnt{grid-column:1/-1}.fleet-row label:nth-child(1),.fleet-row label:nth-child(2){grid-column:1/-1}}
.pp-title{margin:22px 0 10px}
.pp-list{display:flex;flex-direction:column;gap:10px}
.psec{padding:0}
.psec>summary{display:flex;align-items:center;gap:12px;padding:14px 16px;cursor:pointer;list-style:none}
.psec>summary::-webkit-details-marker{display:none}
.psec .pnum{width:30px;height:30px;border-radius:50%;background:var(--green);color:#fff;display:grid;place-items:center;font-weight:700;flex:none;font-size:14px}
.psec.off .pnum{background:#9aa29c}
.psec .pname{flex:1;font-weight:600;min-width:0}.psec .pname small{display:block;font-weight:400;color:var(--muted);font-size:13px}
.psec .pedit{color:var(--green);font-size:14px}
.psec[open] .pedit{visibility:hidden}
.psec .pform,.psec .pmove{padding:0 16px 14px}
.psec .pmove{border-top:1px solid var(--line);padding-top:12px;gap:8px;flex-wrap:wrap}
.pform{display:flex;flex-direction:column;gap:12px}
.pform label{display:flex;flex-direction:column;gap:4px;font-size:14px;min-width:0}
.pform label.check{flex-direction:row;align-items:center;gap:8px}
.pform input:not([type=checkbox]):not([type=file]),.pform textarea,.pform select{width:100%;padding:9px 10px;border:1px solid var(--line);border-radius:8px;font:inherit;font-size:16px;background:#fff}
.g2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}
.ph{font-size:15px;margin:6px 0 0}
.pitems{display:flex;flex-direction:column;gap:10px}
.pitem{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px;border:1px solid var(--line);border-radius:8px;padding:12px;background:#FAFAF8}
.pitem .pbtns{grid-column:1/-1;display:flex;gap:8px;justify-content:flex-end}
.pimg{display:flex;flex-direction:column;gap:8px}.pimg img{max-width:220px;border-radius:8px;border:1px solid var(--line)}
@media (max-width:640px){.g2,.pitem{grid-template-columns:minmax(0,1fr)}}
@media (max-width:640px){.top-in{gap:8px}.brand{flex:1}.tabs{order:3;flex-basis:100%;flex-wrap:nowrap;overflow-x:auto}.tabs a{white-space:nowrap}}
</style>
</head>
<body>
<?php }

function render_foot(): void
{ ?>
</body>
</html>
<?php }
