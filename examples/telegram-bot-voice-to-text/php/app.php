<?php

declare(strict_types=1);

/** @param array<string,mixed> $update */
function handle(PDO $db, array $update, int $now): void
{
    $msg = objectOrEmpty($update['message'] ?? null);
    $chat = objectOrEmpty($msg['chat'] ?? null);
    $from = objectOrEmpty($msg['from'] ?? null);
    $user = $from['id'] ?? null;
    if (!is_int($user) || (string) $user !== setting('VOICE_CHAT_ID')
        || ($chat['id'] ?? null) !== $user || ($chat['type'] ?? null) !== 'private') {
        return;
    }
    $voice = objectOrEmpty($msg['voice'] ?? null);
    if ($voice !== []) {
        $fileId = $voice['file_id'] ?? null;
        $duration = $voice['duration'] ?? null;
        $bytes = $voice['file_size'] ?? null;
        $messageId = $msg['message_id'] ?? null;
        if (!is_int($messageId) || !is_string($fileId) || $fileId === '' || !is_int($duration) || $duration > 30
            || (is_int($bytes) && $bytes > MAX_VOICE_BYTES)) {
            say($db, $user, 'Пришлите короткое голосовое до 30 секунд и 1 МБ в Ogg Opus.');
            return;
        }
        $added = sql($db, 'INSERT INTO voices(chat_id,message_id,file_id,created_at) VALUES(?,?,?,?)
            ON CONFLICT(chat_id,message_id) DO NOTHING', [$user,$messageId,$fileId,$now])->rowCount();
        if ($added === 1) {
            say($db, $user, 'Голосовое принято. После распознавания появится черновик.');
        }
        return;
    }
    $text = $msg['text'] ?? null;
    if (is_string($text) && preg_match('~^/edit ([1-9][0-9]*)\s+(.+)$~suD', $text, $m)) {
        $draft = trim($m[2]);
        if ($draft === '' || mb_strlen($draft) > 1800) {
            say($db, $user, 'Исправление должно содержать от 1 до 1800 символов.');
            return;
        }
        $id = (int) $m[1];
        $changed = sql($db, "UPDATE voices SET transcript=? WHERE id=? AND chat_id=? AND state='review'",
            [$draft,$id,$user])->rowCount();
        say($db, $user, $changed === 1 ? "Черновик №$id обновлён:\n$draft\n\nПодтвердите /confirm $id." : 'Черновик недоступен.');
        return;
    }
    if (is_string($text) && preg_match('~^/confirm ([1-9][0-9]*)$~D', $text, $m)) {
        $id = (int) $m[1];
        sql($db, "UPDATE voices SET state='confirmed',confirmed_at=? WHERE id=? AND chat_id=? AND state='review'",
            [$now,$id,$user]);
        $row = row(sql($db, "SELECT transcript FROM voices WHERE id=? AND chat_id=? AND state='confirmed'", [$id,$user]));
        say($db, $user, $row === null ? 'Черновик недоступен.' : "Расшифровка №$id сохранена:\n".$row['transcript']);
        return;
    }
    if ($text === '/start') {
        say($db, $user, 'Пришлите голосовое до 30 секунд. Бот пришлёт черновик для правки.');
    }
}

const MAX_VOICE_BYTES = 1000000;

/** @param callable(string): string $transcribe */
function processVoice(PDO $db, callable $transcribe): bool
{
    $job = atomic($db, function () use ($db): ?array {
        $row = row(sql($db, "SELECT id,chat_id,file_id FROM voices WHERE state='pending' ORDER BY id LIMIT 1"));
        if ($row !== null) {
            sql($db, "UPDATE voices SET state='processing' WHERE id=?", [$row['id']]);
        }
        return $row;
    });
    if ($job === null) {
        return false;
    }
    $id = (int) $job['id'];
    $user = (int) $job['chat_id'];
    try {
        $text = trim($transcribe((string) $job['file_id']));
    } catch (Throwable) {
        $text = '';
    }
    atomic($db, function () use ($db,$id,$user,$text): void {
        if ($text === '' || mb_strlen($text) > 1800) {
            sql($db, "UPDATE voices SET state='failed' WHERE id=?", [$id]);
            say($db, $user, "Запись №$id не распознана. Проверьте звук и отправьте короткое голосовое заново.");
            return;
        }
        sql($db, "UPDATE voices SET state='review',transcript=? WHERE id=?", [$text,$id]);
        say($db,$user,"Черновик №$id:\n$text\n\n/edit $id ИСПРАВЛЕННЫЙ ТЕКСТ\n/confirm $id");
    });
    return true;
}
