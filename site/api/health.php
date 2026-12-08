<?php
// Public, minimal status check used by the deploy workflow. Reveals no data:
// only the storage mode and, if the database fails, the MySQL error number.
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';
$out = ['ok' => true, 'storage' => db() ? 'mysql' : (db_configured() ? 'files (database not reachable)' : 'files')];
if (!db() && db_configured()) {
    $code = (int)($GLOBALS['DB_ERROR_CODE'] ?? 0);
    $hints = [1045 => 'wrong user or password', 1044 => 'user has no access to this database', 1049 => 'unknown database name',
        2002 => 'cannot reach MySQL host', 2005 => 'unknown MySQL host', 1698 => 'access denied'];
    $out['db_error'] = $code;
    $out['hint'] = $hints[$code] ?? 'see admin settings';
}
json_out($out);
