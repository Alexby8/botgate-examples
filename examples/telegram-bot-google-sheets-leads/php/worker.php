<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/app.php';
require __DIR__.'/remote.php';

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$db = database();
$remote = remote();
for ($i = 0; $i < 20 && processExport($db, $remote->create(...), time()); $i++) {
}
