<?php
declare(strict_types=1);
require __DIR__.'/managed.php';

$db = new PDO('sqlite::memory:');
$db->exec((string) file_get_contents(__DIR__.'/schema.sql'));
$db->exec("INSERT INTO accounts VALUES (41,7,'Лаванда · 9–18'),(42,8,'Ирис · 10–20')");
echo registerCandidate($db, 100, 7, 501), PHP_EOL;
echo registerCandidate($db, 100, 7, 501), PHP_EOL;
registerCandidate($db, 101, 8, 503);
if (claimBot($db, 42, 7, 501) || !claimBot($db, 41, 7, 501) || !claimBot($db, 42, 8, 503)) {
    throw new RuntimeException('Проверьте доступ');
}
/** @param array<string,mixed> $params */
$api = static function (string $token, string $method, array $params): mixed {
    return match ($method) {
        'getManagedBotToken' => $token === 'manager' && is_int($params['user_id']) ? 'child-'.(int) $params['user_id'] : false,
        'getMe' => ['id' => (int) substr($token, 6)],
        'setMyCommands' => str_starts_with($token, 'child-'),
        'setWebhook' => $params['url'] === 'https://salon.example/hook.php?bot='.substr($token, 6),
        default => throw new LogicException('Неизвестный метод'),
    };
};
foreach ([501, 503] as $bot) {
    activate($db, $bot, 'manager', 'https://salon.example', bin2hex(random_bytes(24)), $api);
    echo $bot, ' ', hoursReply($db, $bot, 11)['text'] ?? 'закрыто', PHP_EOL;
}
echo registerCandidate($db, 102, 8, 501), PHP_EOL;
registerCandidate($db, 103, 7, 502);
if (hoursReply($db, 501, 11) !== null || claimBot($db, 41, 7, 502)) {
    throw new RuntimeException('Нарушена блокировка review');
}
$db->exec("UPDATE bots SET state='disabled' WHERE bot=501 AND account=41");
echo registerCandidate($db, 104, 7, 501), PHP_EOL;
if (!claimBot($db, 41, 7, 502)) {
    throw new RuntimeException('Замена не удалась');
}
activate($db, 502, 'manager', 'https://salon.example', bin2hex(random_bytes(24)), $api);
foreach ([501, 502, 503] as $bot) {
    echo $bot, ' ', hoursReply($db, $bot, 11)['text'] ?? 'закрыто', PHP_EOL;
}
