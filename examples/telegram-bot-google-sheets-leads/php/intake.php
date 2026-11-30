<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/app.php';

$argv = $argv ?? [];
if (PHP_SAPI !== 'cli' || count($argv) !== 4) {
    exit("Usage: php intake.php REQUEST_ID NAME SUBJECT\n");
}
saveLead(database(), $argv[1], $argv[2], $argv[3], time());
echo 'Local request '.$argv[1]." saved; check the export separately.\n";
