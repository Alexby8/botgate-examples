<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/app.php';
require __DIR__.'/remote.php';

$argv = $argv ?? [];
if (PHP_SAPI !== 'cli' || count($argv) !== 2) {
    exit("Usage: php reconcile.php REQUEST_ID\n");
}
try {
    echo reconcileExport(database(), $argv[1], remote()->find(...), time()).PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "Reconciliation did not finish. Check the request ID and provider access.\n");
    exit(1);
}
