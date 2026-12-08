<?php
// Public, minimal status check used by the deploy workflow. Reveals no data.
declare(strict_types=1);
require __DIR__ . '/../inc/bootstrap.php';
json_out(['ok' => true, 'storage' => db() ? 'mysql' : (db_configured() ? 'files (database not reachable)' : 'files')]);
