<?php
declare(strict_types=1);

require_once __DIR__.'/client.php';
require_once __DIR__.'/../../../shared/php/check.php';

$mode = $argv[1] ?? '--local';
diagnostic($mode, ['--local', '--telegram', '--wb'], static function () use ($mode): void {
    $chats = ['TEAM_CHAT', 'QUALITY_CHAT'];
    checkLocal(__DIR__.'/shop.sqlite', ['WB_TOKEN', 'SELLER_ID'], $chats);
    if ($mode === '--telegram') {
        checkTelegram($chats);
    }
    if ($mode === '--wb') {
        foreach (['feedbacks', 'questions'] as $kind) {
            $items = wbPage($kind, ['isAnswered' => 'false', 'take' => 3, 'skip' => 0, 'order' => 'dateDesc']);
            echo "$kind OK (".count($items).")\n";
        }
    }
});
