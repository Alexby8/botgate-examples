<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || file_exists(__DIR__.'/lunch.sqlite')) {
    exit("Для запуска нужна новая локальная база lunch.sqlite.\n");
}
$db = new PDO('sqlite:'.__DIR__.'/lunch.sqlite');
$db->exec(file_get_contents(__DIR__.'/schema.sql'));
echo "Меню готово.\n";
