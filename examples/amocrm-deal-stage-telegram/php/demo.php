<?php
declare(strict_types=1);
require __DIR__.'/delivery.php';

$db = new PDO('sqlite::memory:');
$schema = file_get_contents(__DIR__.'/schema.sql');
if ($schema === false) {
    throw new RuntimeException('Не найден schema.sql');
}
$db->exec($schema);
$db->exec("INSERT INTO notices(event_key, account_id, user_id, lead_id)
    VALUES ('first',17,7,501),('second',17,8,502)");
$clock = 100;
$now = static function () use (&$clock): int { return $clock; };
$calls = 0;
$notify = static function (int $chat, int $lead) use (&$calls): int {
    ++$calls;
    echo "  → чат $chat, сделка №$lead\n";
    if ($lead === 502) {
        throw new RuntimeException('Ответ потерян');
    }
    if ($calls === 1) {
        throw new TelegramRejection(429, 5);
    }
    return 40;
};
foreach ([100, 101, 104, 105, 106] as $clock) {
    $state = sendNext($db, $notify, $now);
    echo "t=$clock: $state\n";
}
foreach ($db->query('SELECT lead_id,state,attempts,message_id FROM notices ORDER BY lead_id', PDO::FETCH_ASSOC) ?: [] as $row) {
    echo json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
}
