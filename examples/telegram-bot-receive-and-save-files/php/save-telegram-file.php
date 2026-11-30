<?php
declare(strict_types=1);
require __DIR__.'/attachment.php';
require __DIR__.'/private-file.php';
require __DIR__.'/telegram-download.php';

$attachment = attachmentFromUpdate(loadTestUpdate(), testUserId());
$token = requiredEnv('TELEGRAM_BOT_TOKEN');
$filePath = directFilePath($token, $attachment->fileId);
$saved = saveDirectFile($token, $filePath, requiredEnv('TELEGRAM_FILES_DIR'));
echo 'Сохранено: '.basename($saved).PHP_EOL;
