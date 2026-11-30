<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/bot.php';
require __DIR__.'/app.php';
require __DIR__.'/voice.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
processVoice(database(), transcribeVoice(...));
