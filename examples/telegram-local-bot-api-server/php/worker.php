<?php
declare(strict_types=1);
require __DIR__.'/api.php';
require __DIR__.'/jobs.php';

umask(0077);
$root = getenv('BOT_DATA') ?: throw new RuntimeException('Нет BOT_DATA');
$out = getenv('ORDER_DIR') ?: throw new RuntimeException('Нет ORDER_DIR');
if (!getenv('BOT_TOKEN')) {
    throw new RuntimeException('Нет BOT_TOKEN');
}
echo work(openJobs(), $root, $out, 'botApi'), PHP_EOL;
