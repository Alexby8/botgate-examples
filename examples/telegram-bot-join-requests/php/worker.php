<?php

declare(strict_types=1);

require __DIR__.'/common.php';
require __DIR__.'/telegram.php';
require __DIR__.'/app.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$admin = positiveId(setting('ADMIN_ID'));
$db = database();
$lock = fopen(setting('BOT_DB_PATH').'.worker.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(1);
}
sendRequestCards($db, $admin);
$queued = rows(sql($db, "SELECT id FROM requests WHERE state='queued' ORDER BY id LIMIT 20"));
foreach ($queued as $request) {
    $id = (int) $request['id'];
    $state = processDecision($db, $id, telegram(...));
    printf("Request %d: %s\n", $id, $state);
    if (in_array($state, ['done','denied','failed','unknown'], true)) {
        telegram('sendMessage', ['chat_id'=>$admin,'text'=>"Заявка №$id. Итог обработки: $state."]);
    }
}
