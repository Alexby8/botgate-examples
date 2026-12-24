<?php
declare(strict_types=1);

require_once __DIR__.'/employees.php';
require_once __DIR__.'/../../../shared/php/check.php';

$mode = $argv[1] ?? '--local';
diagnostic($mode, ['--local', '--telegram', '--tracker'], static function () use ($mode): void {
    checkLocal(__DIR__.'/bot.sqlite', ['TRACKER_TOKEN', 'ORG_ID', 'ANNA_ID', 'IVAN_ID'], ['EMPLOYEE_ID'], true);
    $users = employees();
    if ($mode === '--telegram') {
        checkTelegram();
        $info = telegram('getWebhookInfo', []);
        if (!is_array($info) || ($info['url'] ?? null) !== '') {
            throw new RuntimeException('Check webhook before polling');
        }
        echo "No webhook OK\n";
    }
    if ($mode === '--tracker') {
        $teams = reset($users);
        foreach ($teams ?: [] as $queue => $people) {
            tracker('queues/'.rawurlencode($queue), [], true);
            echo "$queue OK\n";
            foreach ($people as $person => $id) {
                tracker('users/'.rawurlencode($id), [], true);
                echo "$person OK\n";
            }
        }
    }
});
