<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/telegram.php';
require __DIR__.'/app.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$chat = filter_var(setting('TELEGRAM_CHAT_ID'), FILTER_VALIDATE_INT);
if ($chat === false || $chat === 0) {
    throw new InvalidArgumentException('Check TELEGRAM_CHAT_ID');
}
$db = database();
for ($i=0; $i<20 && processOrder($db,$chat,telegram(...),time()); $i++) {
}
