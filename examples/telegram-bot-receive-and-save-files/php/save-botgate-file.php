<?php
declare(strict_types=1);
use BotGate\Client;
use BotGate\Config;

require __DIR__.'/vendor/autoload.php';
require __DIR__.'/attachment.php';
require __DIR__.'/private-file.php';
require __DIR__.'/botgate-download.php';

$bot = Client::fromConfig(new Config(
    apiKey: requiredEnv('BOTGATE_API_KEY'),
    timeout: 30,
    maxRetries: 0,
))->bot(requiredEnv('BOTGATE_BOT_ID'));
$attachment = attachmentFromUpdate(loadTestUpdate(), testUserId());
$result = $bot->call('getFile', ['file_id' => $attachment->fileId]);
$filePath = filePathFromResult($result->result);
$saved = saveBotGateFile($bot, $filePath, requiredEnv('TELEGRAM_FILES_DIR'));
echo 'Сохранено: '.basename($saved).PHP_EOL;
