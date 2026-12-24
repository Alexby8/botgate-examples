<?php
declare(strict_types=1);

require_once __DIR__.'/../../examples/telegram-bot-step-by-step-form/php/telegram.php';

/**
 * @param list<string> $keys
 * @param list<string> $numbers
 */
function checkLocal(string $database, array $keys, array $numbers = [], bool $photos = false): void
{
    foreach (['pdo_sqlite', 'curl', 'mbstring', ...($photos ? ['fileinfo'] : [])] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("Missing PHP extension: $extension");
        }
    }
    echo "PHP extensions OK\n";
    foreach (['BOT_TOKEN', ...$keys, ...$numbers] as $key) {
        $value = getenv($key);
        if ($value === false || trim($value) === '' || preg_match('/[\r\n]/', $value)
            || (in_array($key, $numbers, true) && !preg_match('/^-?[1-9][0-9]*$/D', $value))) {
            throw new RuntimeException("Check $key");
        }
    }
    echo "Configuration OK\n";
    if (!is_writable(dirname($database)) || (is_file($database) && !is_writable($database))) {
        throw new RuntimeException('Check SQLite permissions');
    }
    $db = new PDO('sqlite:'.$database);
    $db->exec('BEGIN IMMEDIATE');
    $db->exec('CREATE TABLE check_write (id INTEGER)');
    $db->exec('ROLLBACK');
    echo "SQLite OK\n";
}

/** @param list<string> $chats */
function checkTelegram(array $chats = []): void
{
    telegram('getMe', []);
    echo "Telegram bot OK\n";
    foreach ($chats as $key) {
        telegram('getChat', ['chat_id' => getenv($key)]);
        echo "Telegram $key OK\n";
    }
}

/** @param list<string> $modes */
function diagnostic(string $mode, array $modes, Closure $run): void
{
    try {
        if (!in_array($mode, $modes, true)) {
            throw new RuntimeException('Choose '.implode(', ', $modes));
        }
        $run();
    } catch (Throwable $e) {
        $message = $e instanceof RuntimeException && !$e instanceof PDOException
            ? $e->getMessage() : 'Check configuration, SQLite or API response';
        fwrite(STDERR, "FAIL $message (".$e->getCode().")\n");
        exit(1);
    }
}
