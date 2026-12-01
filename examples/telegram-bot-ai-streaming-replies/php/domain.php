<?php

declare(strict_types=1);
require_once __DIR__.'/common.php';
require_once __DIR__.'/outbox.php';
/** @param array<string,mixed> $u
 * @return array<string,mixed>
 */
function handle(PDO $db, array $u): array
{
    if (isset($u['stopped_message_generation'])) {
        $stop = objectValue($u['stopped_message_generation']);
        $chat = objectValue($stop['chat']);
        if (($chat['type'] ?? '') === 'private' && !isset($stop['message_thread_id'])) {
            run(
                $db,
                "UPDATE generations SET cancelled=1 WHERE id=? AND chat_id=? AND state IN ('queued','running')",
                [intValue($stop['draft_id']), intValue($chat['id'])]
            );
        }
        return [];
    }
    $m = objectValue($u['message'] ?? []);
    $chat = objectValue($m['chat'] ?? []);
    if (($chat['type'] ?? '') !== 'private' || isset($m['message_thread_id']) || !isset($m['text'])) {
        return [];
    }
    $user = intValue($chat['id']);
    if ($user !== intValue(objectValue($m['from'])['id'])) {
        return [];
    }
    // Для учебного бота разрешён один тестировщик: нет открытого расходования API.
    if ($user !== intValue(envRequired('ALLOWED_USER_ID'))) {
        return [];
    }
    run($db, "UPDATE generations SET state='done' WHERE state='ready' AND EXISTS(SELECT 1 FROM outbox WHERE event_key='final:'||generations.id AND state IN ('sent','failed','unknown'))");
    $text = trim(stringValue($m['text']));
    if ($text === '/start') {
        enqueue($db, 'welcome:'.intValue($u['update_id']), 'sendMessage', [
            'chat_id' => $user,
            'text' => 'Отправьте вопрос. Ответ появится по частям. Чтобы остановить его, отправьте /cancel.',
        ]);
        return [];
    }
    if ($text === '/cancel') {
        run($db, "UPDATE generations SET cancelled=1 WHERE chat_id=? AND state IN ('queued','running')", [$user]);
        return [];
    }
    $active = row($db, "SELECT id FROM generations WHERE chat_id=? AND state IN ('queued','running','ready')", [$user]);
    if ($active !== null) {
        enqueue($db, 'busy:'.intValue($u['update_id']), 'sendMessage', ['chat_id' => $user, 'text' => 'Предыдущий ответ ещё обрабатывается. Остановить: /cancel.']);
    } elseif ($text !== '' && mb_strlen($text) <= 3000) {
        run($db, "INSERT INTO generations(chat_id,prompt,state,created_at) VALUES(?,?,'queued',?)", [$user, $text, time()]);
    } else {
        enqueue($db, 'long:'.intValue($u['update_id']), 'sendMessage', ['chat_id' => $user, 'text' => 'Отправьте вопрос длиной от 1 до 3000 символов.']);
    }
    return [];
}
function cancelled(PDO $db, int $id): bool
{
    $job = row($db, 'SELECT cancelled FROM generations WHERE id=?', [$id]);
    return $job === null || intValue($job['cancelled']) === 1;
}
function finish(PDO $db, int $id, string $text, string $kind): void
{
    atomic($db, function () use ($db, $id, $text, $kind): void {
        $job = row($db, "SELECT * FROM generations WHERE id=? AND state='running'", [$id]);
        if ($job === null) {
            return;
        }
        if (intValue($job['cancelled']) === 1) {
            $kind = 'cancelled';
        }
        $suffix = match ($kind) {
            'complete' => '', 'cancelled' => "\n\nОстановлено. Это незавершённый ответ.",
            'limit' => "\n\nДостигнут лимит длины. Это незавершённый ответ.",
            default => "\n\nГенерация прервалась. Это незавершённый ответ.",
        };
        $final = ($text === '' ? 'Текст ответа не получен.' : $text).$suffix;
        enqueue($db, 'final:'.$id, 'sendMessage', ['chat_id' => intValue($job['chat_id']), 'text' => $final]);
        run($db, "UPDATE generations SET state='ready',partial=?,result_kind=? WHERE id=?", [$text, $kind, $id]);
    });
}
