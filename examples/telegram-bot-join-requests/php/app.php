<?php

declare(strict_types=1);

/** @param array<string, mixed> $request */
function registerRequest(PDO $db, int $update, array $request, int $target): void
{
    $chat = objectOrEmpty($request['chat'] ?? null);
    $from = objectOrEmpty($request['from'] ?? null);
    $user = $from['id'] ?? null;
    $date = $request['date'] ?? null;
    if (($chat['id'] ?? null) !== $target || !is_int($user) || $user <= 0 || !is_int($date) || $date <= 0) {
        return;
    }

    atomic($db, function () use ($db, $update, $user, $date, $target): void {
        $latest = row(sql($db, 'SELECT update_id, requested_at FROM requests WHERE chat_id=? AND user_id=?
            ORDER BY requested_at DESC, update_id DESC LIMIT 1', [$target,$user]));
        if ($latest !== null && [$date,$update] <= [(int) $latest['requested_at'],(int) $latest['update_id']]) {
            return;
        }
        sql($db, "UPDATE requests SET state='superseded' WHERE chat_id=? AND user_id=? AND state IN ('pending','queued')",
            [$target,$user]);
        sql($db, 'INSERT INTO requests(update_id,chat_id,user_id,requested_at) VALUES(?,?,?,?)', [$update,$target,$user,$date]);
    });
}

function isEnrolled(int $user): bool
{
    return in_array((string) $user, array_map('trim', explode(',', setting('ENROLLED_USER_IDS'))), true);
}

/** @param array<string, mixed> $callback */
function queueDecision(PDO $db, array $callback, int $admin, int $now): string
{
    $from = objectOrEmpty($callback['from'] ?? null);
    $message = objectOrEmpty($callback['message'] ?? null);
    $chat = objectOrEmpty($message['chat'] ?? null);
    $messageId = $message['message_id'] ?? null;
    $data = $callback['data'] ?? null;
    if (($from['id'] ?? null) !== $admin || ($chat['id'] ?? null) !== $admin
        || ($chat['type'] ?? null) !== 'private' || !is_int($messageId)
        || !is_string($data) || !preg_match('/^join:([0-9]+):(approve|decline)$/D', $data, $parts)) {
        return 'Карточка или полномочия не подтверждены.';
    }
    $changed = sql($db, "UPDATE requests SET state='queued', action=?, decided_by=?, decision_at=?
        WHERE id=? AND card_message=? AND state='pending'",
        [$parts[2],$admin,$now,(int) $parts[1],$messageId])->rowCount();
    return $changed === 1 ? 'Проверяем заявку.' : 'Заявка устарела или уже обработана.';
}

function claimDecision(PDO $db, int $id): bool
{
    // The webhook supersedes earlier pending or queued rows as soon as a newer request is stored.
    return sql($db, "UPDATE requests SET state='sending' WHERE id=? AND state='queued'", [$id])->rowCount() === 1;
}

/** @param callable(string,array<string,mixed>): array{http:int,body:array<string,mixed>} $call */
function processDecision(PDO $db, int $id, callable $call): string
{
    $row = row(sql($db, "SELECT * FROM requests WHERE id=? AND state='queued'", [$id]));
    if ($row === null) {
        return 'stale';
    }
    $admin = (int) $row['decided_by'];
    $target = (int) $row['chat_id'];
    $user = (int) $row['user_id'];
    $decision = $row['action'];
    try {
        $member = $call('getChatMember', ['chat_id'=>$target,'user_id'=>$admin]);
    } catch (Throwable) {
        return 'deferred';
    }
    if (!telegramOk($member)) {
        return 'deferred';
    }
    $role = objectOrEmpty($member['body']['result'] ?? null);
    $allowed = ($role['status'] ?? null) === 'creator' ||
        (($role['status'] ?? null) === 'administrator' && ($role['can_invite_users'] ?? null) === true);
    if (!$allowed || ($decision === 'approve' && !isEnrolled($user))) {
        sql($db, "UPDATE requests SET state='pending', action=NULL, decision_at=NULL, decided_by=NULL
            WHERE id=? AND state='queued'", [$id]);
        return 'denied';
    }
    if (!claimDecision($db, $id)) {
        return 'stale';
    }
    try {
        $reply = $call($decision === 'approve' ? 'approveChatJoinRequest' : 'declineChatJoinRequest',
            ['chat_id'=>$target,'user_id'=>$user]);
        $state = telegramOk($reply) && ($reply['body']['result'] ?? null) === true ? 'done'
            : ($reply['http'] >= 400 && $reply['http'] < 500 && ($reply['body']['ok'] ?? null) === false ? 'failed' : 'unknown');
    } catch (Throwable) {
        $state = 'unknown';
    }
    sql($db, 'UPDATE requests SET state=? WHERE id=?', [$state,$id]);
    return $state;
}

function sendRequestCards(PDO $db, int $admin): void
{
    $pending = rows(sql($db, "SELECT * FROM requests WHERE state='pending' AND card_state='pending' ORDER BY id LIMIT 20"));
    foreach ($pending as $request) {
        $id = (int) $request['id'];
        $changed = sql($db, "UPDATE requests SET card_state='sending' WHERE id=? AND state='pending' AND card_state='pending'", [$id])->rowCount();
        if ($changed !== 1) {
            continue;
        }
        $eligible = isEnrolled((int) $request['user_id']);
        $buttons = [['text'=>'Отклонить','callback_data'=>"join:$id:decline"]];
        if ($eligible) {
            array_unshift($buttons, ['text'=>'Одобрить','callback_data'=>"join:$id:approve"]);
        }
        $reply = telegram('sendMessage', ['chat_id'=>$admin,'text'=>"Заявка №$id · пользователь ".$request['user_id']
            ."\nВ списке курса: ".($eligible ? 'да' : 'нет'),
            'reply_markup'=>['inline_keyboard'=>[$buttons]]]);
        $messageId = objectOrEmpty($reply['body']['result'] ?? null)['message_id'] ?? null;
        $sent = telegramOk($reply) && is_int($messageId);
        sql($db, 'UPDATE requests SET card_state=?, card_message=? WHERE id=?',
            [$sent ? 'sent' : 'review', $sent ? $messageId : null, $id]);
    }
}
