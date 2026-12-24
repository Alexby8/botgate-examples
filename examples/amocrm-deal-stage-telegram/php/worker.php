<?php
declare(strict_types=1);
require __DIR__.'/delivery.php';

$path = getenv('STAGE_DB_PATH');
$base = getenv('AMO_BASE_URL');
if (!$path || !is_file($path) || !$base || !str_starts_with($base, 'https://') || !getenv('BOT_TOKEN')) {
    exit("Задайте STAGE_DB_PATH, AMO_BASE_URL и BOT_TOKEN для тестового бота.\n");
}
$db = new PDO('sqlite:'.$path);
$db->exec('PRAGMA busy_timeout=3000');
$notify = static function (int $chat, int $lead) use ($base): int {
    $url = rtrim($base, '/').'/leads/detail/'.$lead;
    $result = telegram('sendMessage', [
        'chat_id'=>$chat, 'text'=>'Сделка №'.$lead.' перешла на согласование.',
        'reply_markup'=>['inline_keyboard'=>[[['text'=>'Открыть сделку','url'=>$url]]]],
    ]);
    if (!is_array($result) || !is_int($result['message_id'] ?? null)) {
        throw new RuntimeException('Не получен номер сообщения');
    }
    return $result['message_id'];
};
echo sendNext($db, $notify, 'time'), PHP_EOL;
