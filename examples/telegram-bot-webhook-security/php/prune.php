<?php
declare(strict_types=1);
require __DIR__.'/guard.php';

$path = getenv('REPORT_DB');
if (!$path || !is_file($path)) {
    throw new RuntimeException('Укажите REPORT_DB');
}
$db = new PDO('sqlite:'.$path);
$db->exec('PRAGMA busy_timeout=1000');
echo 'Удалено: ', pruneReports($db, time()), PHP_EOL;
