<?php
declare(strict_types=1);
require __DIR__.'/runtime.php';

/** @param array<string,mixed> $params */
function callBot(string $token, string $method, array $params): mixed
{
    $ch = curl_init('https://api.telegram.org/bot'.$token.'/'.$method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode((object) $params, JSON_THROW_ON_ERROR),
    ]);
    $raw = curl_exec($ch);
    $reply = is_string($raw) ? json_decode($raw, true) : null;
    if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200 || !is_array($reply)
        || ($reply['ok'] ?? false) !== true) {
        throw new RuntimeException('Проверьте вызов '.$method);
    }
    return $reply['result'];
}

$manager = getenv('MANAGER_TOKEN') ?: throw new RuntimeException('Нет MANAGER_TOKEN');
$origin = (string) getenv('SALON_ORIGIN');
if (!preg_match('~^https://[a-z0-9.-]+$~iD', $origin)) {
    throw new RuntimeException('Нужен HTTPS-домен без пути');
}
if (($argv[1] ?? '') === 'manager') {
    $me = callBot($manager, 'getMe', []);
    if (!is_array($me) || ($me['can_manage_bots'] ?? false) !== true) {
        throw new RuntimeException('Включите Bot Management Mode');
    }
    callBot($manager, 'setWebhook', [
        'url' => $origin.'/hook.php?bot=0', 'secret_token' => hookSecret(0),
        'allowed_updates' => ['managed_bot'],
    ]);
    echo "Менеджер подключён\n";
    exit;
}
$bot = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT);
if (!is_int($bot) || $bot < 1) {
    throw new RuntimeException('Укажите manager или ID подтверждённого бота');
}
activate(database(), $bot, $manager, $origin, hookSecret($bot), 'callBot');
echo "Подключён бот $bot\n";
