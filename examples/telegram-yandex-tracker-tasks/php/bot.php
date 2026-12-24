<?php
declare(strict_types=1);

require_once __DIR__.'/employees.php';

$users = employees();
configValue('TRACKER_TOKEN');
configValue('ORG_ID');
$lock = fopen(__DIR__.'/bot.lock.tmp', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Cannot lock bot\n");
}
$db = new PDO('sqlite:'.__DIR__.'/bot.sqlite');
$db->exec('CREATE TABLE IF NOT EXISTS session (id INTEGER PRIMARY KEY, data BLOB)');
$select = $db->prepare('SELECT data FROM session WHERE id=1');
$select->execute();
$raw = $select->fetchColumn();
$select->closeCursor();
$state = is_string($raw) ? unserialize($raw, ['allowed_classes' => [Dialogue::class, Draft::class]]) : [];
if ($state instanceof Dialogue) {
    // Upgrade the single-user example with its original EMPLOYEE_ID.
    $state = ['offset' => $state->offset, 'dialogs' => [(int) configValue('EMPLOYEE_ID') => $state]];
}
if (!is_array($state)) {
    throw new RuntimeException('Check session');
}
$offset = is_int($state['offset'] ?? null) ? $state['offset'] : 0;
/** @var array<int, Dialogue> $dialogs */
$dialogs = [];
foreach ($users as $id => $teams) {
    $old = is_array($state['dialogs'] ?? null) ? ($state['dialogs'][$id] ?? null) : null;
    $dialogs[$id] = $old instanceof Dialogue ? $old : new Dialogue();
}
$save = $db->prepare('REPLACE INTO session VALUES (1, ?)');
for (;;) {
    foreach ($dialogs as $id => $dialog) {
        if ($dialog->reply === '') {
            continue;
        }
        $keyboard = $dialog->keyboard($users[$id]);
        $payload = ['chat_id' => $id, 'text' => $dialog->reply];
        if ($keyboard !== []) {
            $payload['reply_markup'] = ['inline_keyboard' => $keyboard];
        }
        try {
            telegram('sendMessage', $payload);
        } catch (TelegramRejection $error) {
            if ($error->getCode() !== 403) {
                throw $error;
            }
            fwrite(STDERR, "Chat blocked bot. Use /last after restoring access.\n");
        }
        $dialog->reply = '';
        $save->execute([serialize(compact('dialogs', 'offset'))]);
    }
    $updates = telegram('getUpdates', [
        'offset' => $offset, 'limit' => 1, 'timeout' => 3, 'allowed_updates' => ['message', 'callback_query'],
    ]);
    $update = is_array($updates) ? ($updates[0] ?? null) : null;
    if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
        continue;
    }
    $callback = is_array($update['callback_query'] ?? null) ? $update['callback_query'] : null;
    $message = $callback !== null ? ($callback['message'] ?? null) : ($update['message'] ?? null);
    $from = $callback['from'] ?? (is_array($message) ? ($message['from'] ?? null) : null);
    $id = is_array($from) ? ($from['id'] ?? null) : null;
    $chat = is_array($message) ? ($message['chat'] ?? null) : null;
    if (is_int($id) && isset($dialogs[$id]) && is_array($chat)
        && ($chat['type'] ?? null) === 'private' && ($chat['id'] ?? null) === $id) {
        $dialog = $dialogs[$id];
        $file = null;
        if ($callback !== null) {
            $token = is_string($callback['data'] ?? null) ? $callback['data'] : '';
            $text = $dialog->choices[$token] ?? null;
            try {
                telegram('answerCallbackQuery', [
                    'callback_query_id' => $callback['id'],
                    'text' => $text === null ? 'Кнопка устарела. Откройте последнее сообщение.' : 'Принято',
                ]);
            } catch (TelegramRejection $error) {
                if ($error->getCode() !== 400) {
                    throw $error;
                }
                $text = null;
            }
        } else {
            $photos = $message['photo'] ?? null;
            $photo = is_array($photos) ? end($photos) : null;
            $file = is_array($photo) && is_string($photo['file_id'] ?? null) ? $photo['file_id'] : null;
            $value = $file === null ? ($message['text'] ?? '') : ($message['caption'] ?? '');
            $text = is_string($value) ? trim($value) : '';
        }
        if ($text !== null) {
            $dialog->reply = $dialog->handle($text, $file, $users[$id], createIssue(...));
        }
    }
    $offset = $update['update_id'] + 1;
    $save->execute([serialize(compact('dialogs', 'offset'))]);
}
