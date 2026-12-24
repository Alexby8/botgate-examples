<?php
declare(strict_types=1);
require __DIR__.'/managed.php';

function database(): PDO
{
    $file = getenv('SALON_DB');
    if (!$file || !is_file($file)) {
        throw new RuntimeException('Проверьте SALON_DB');
    }
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA busy_timeout=2000');
    return $db;
}

function hookSecret(int $bot): string
{
    $secret = (string) getenv('HOOK_SECRET_'.$bot);
    if (!preg_match('/^[a-zA-Z0-9_-]{32,256}$/D', $secret)) {
        throw new RuntimeException('Нет секрета для указанного маршрута');
    }
    return $secret;
}
