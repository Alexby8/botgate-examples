<?php
declare(strict_types=1);
require __DIR__.'/guard.php';

$db = new PDO('sqlite::memory:');
$db->exec((string) file_get_contents(__DIR__.'/reports.sql'));
echo checkHeader('demo', 'wrong'), PHP_EOL;
foreach ([100, 100, 101, 102, 102, 103] as $i => $id) {
    $body = json_encode(['update_id' => $id, 'message' => [
        'message_id' => $id, 'text' => '/report',
        'chat' => ['type' => 'private', 'id' => 7],
        'from' => ['id' => 7, 'is_bot' => false],
    ]], JSON_THROW_ON_ERROR);
    $request = reportActor($body) ?? throw new RuntimeException('Команда не распознана');
    echo $id, ' ', enqueue($db, $request[0], $request[1], $i < 4 ? 120 : 180), PHP_EOL;
}

// Отдельный опыт с уже накопленной очередью за предыдущие минуты.
$db->exec('DELETE FROM reports');
for ($i = 0; $i < 40; ++$i) {
    enqueue($db, $i, $i + 1, 60 * intdiv($i, 20));
}
echo 'Очередь: ', enqueue($db, 200, 7, 180), PHP_EOL;
$db->exec("UPDATE reports SET state='done' WHERE update_id=0");
echo 'Повтор 200: ', enqueue($db, 200, 7, 181), PHP_EOL;
echo 'Новое 201: ', enqueue($db, 201, 7, 182), PHP_EOL;
echo 'Очистка через трое суток: ', pruneReports($db, 3 * 86400), PHP_EOL;
$pending = $db->prepare("SELECT COUNT(*) FROM reports WHERE state='queued'");
$pending->execute();
echo 'Осталось в очереди: ', $pending->fetchColumn(), PHP_EOL;
