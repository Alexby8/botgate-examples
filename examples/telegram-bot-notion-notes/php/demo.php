<?php
declare(strict_types=1);
require __DIR__.'/recovery.php';

$db = new PDO('sqlite::memory:');
$schema = file_get_contents(__DIR__.'/notes.sql');
if ($schema === false) {
    throw new RuntimeException('Не найден notes.sql');
}
$db->exec($schema);
$db->exec("INSERT INTO notes(id,owner,chat,msg,body) VALUES(17,7,7,10,'Проверить доставку')");
echo chooseProject($db, 7, 7, 17, 'shop')['text'], PHP_EOL;
$db->exec("UPDATE notes SET state='sending' WHERE id=17 AND state='ready'");

// Учебный Notion создал страницу. Ответ на POST потерялся.
$db->exec('CREATE TABLE mock_pages(source TEXT, id TEXT, url TEXT)');
$db->exec("INSERT INTO mock_pages VALUES('ideas-demo-17','page-17','https://notion.example/idea-17')");
echo chooseProject($db, 7, 7, 17, 'site')['text'], PHP_EOL;
$lookup = $db->prepare('SELECT id,url FROM mock_pages WHERE source=? LIMIT 2');
$lookup->execute(['ideas-demo-17']);
/** @var list<array{id:string,url:string}> $matches */
$matches = $lookup->fetchAll(PDO::FETCH_ASSOC);
if (!recoverNote($db, 17, $matches, false)) {
    throw new RuntimeException('Требуется ручная сверка');
}

// Пользователь не получил уведомление Telegram и снова нажал прежнюю кнопку.
$reply = chooseProject($db, 7, 7, 17, 'site');
echo $reply['text'], PHP_EOL;
echo $reply['reply_markup']['inline_keyboard'][0][0]['url'] ?? 'Ссылка отсутствует', PHP_EOL;
$count = $db->prepare('SELECT COUNT(*) FROM mock_pages');
$count->execute();
echo 'Страниц в учебном Notion: ', $count->fetchColumn(), PHP_EOL;
echo 'Другой пользователь: ', chooseProject($db, 8, 8, 17, 'shop')['text'], PHP_EOL;
