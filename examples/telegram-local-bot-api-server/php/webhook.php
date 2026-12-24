<?php
declare(strict_types=1);
require __DIR__.'/api.php';
$url = getenv('WEBHOOK_URL') ?: throw new RuntimeException('Нет WEBHOOK_URL');
$secret = getenv('WEBHOOK_SECRET') ?: throw new RuntimeException('Нет WEBHOOK_SECRET');
botApi('setWebhook', [
    'url' => $url, 'secret_token' => $secret, 'allowed_updates' => ['message'],
]);
$info = botApi('getWebhookInfo');
if (!is_array($info) || ($info['url'] ?? null) !== $url || !is_int($info['pending_update_count'] ?? null)) {
    throw new RuntimeException('Проверьте адрес webhook');
}
echo 'Ожидают доставки: ', $info['pending_update_count'], PHP_EOL;
