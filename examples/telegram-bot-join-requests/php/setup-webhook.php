<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/telegram.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$url = setting('WEBHOOK_URL');
$secret = setting('WEBHOOK_SECRET');
if (!str_starts_with($url, 'https://') || !filter_var($url, FILTER_VALIDATE_URL)
    || !preg_match('/^[a-zA-Z0-9_-]{1,256}$/D', $secret)) {
    throw new InvalidArgumentException('Check WEBHOOK_URL and WEBHOOK_SECRET');
}
$reply = telegram('setWebhook', ['url'=>$url,'secret_token'=>$secret,
    'allowed_updates'=>['chat_join_request','callback_query']]);
echo telegramOk($reply) ? "Webhook registered\n" : "Registration failed\n";
exit(telegramOk($reply) ? 0 : 1);
