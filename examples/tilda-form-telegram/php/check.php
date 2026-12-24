<?php
declare(strict_types=1);

require_once __DIR__.'/lead.php';
require_once __DIR__.'/../../../shared/php/check.php';

$mode = $argv[1] ?? '--local';
diagnostic($mode, ['--local', '--telegram'], static function () use ($mode): void {
    $chats = ['SALES_CHAT', 'SERVICE_CHAT', 'DUTY_CHAT'];
    checkLocal(__DIR__.'/leads.sqlite', ['TILDA_KEY', 'SITE_ID', 'SALES_FORM', 'SERVICE_FORM'], $chats);
    if (setting('SALES_FORM') === setting('SERVICE_FORM')) {
        throw new RuntimeException('Use different form IDs');
    }
    if ($mode === '--telegram') {
        checkTelegram($chats);
    }
});
