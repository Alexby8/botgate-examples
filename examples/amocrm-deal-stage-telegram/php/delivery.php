<?php
declare(strict_types=1);

require_once __DIR__.'/../../telegram-bot-step-by-step-form/php/telegram.php';

/** @param callable(int,int):int $notify Receives chat and lead IDs, returns a Telegram message ID.
 *  @param callable():int $clock Unix time in seconds.
 */
function sendNext(PDO $db, callable $notify, callable $clock): string
{
    $pick = $db->prepare("SELECT n.event_key, n.lead_id, n.attempts, m.chat_id
        FROM notices n JOIN managers m ON m.account_id=n.account_id AND m.user_id=n.user_id
        WHERE n.state='pending' AND n.next_at<=? ORDER BY n.next_at,n.rowid LIMIT 1");
    $pick->execute([$clock()]);
    /** @var array{event_key:string,lead_id:int,attempts:int,chat_id:int}|false $row */
    $row = $pick->fetch(PDO::FETCH_ASSOC);
    $pick->closeCursor();
    if (!$row) {
        return 'idle';
    }
    $key = $row['event_key'];
    $claim = $db->prepare("UPDATE notices SET state='sending',attempts=attempts+1
        WHERE event_key=? AND state='pending' AND attempts=? AND next_at<=?");
    $claim->execute([$key, $row['attempts'], $clock()]);
    if ($claim->rowCount() !== 1) {
        return 'idle';
    }

    $nextAt = 0;
    $messageId = null;
    try {
        $messageId = $notify($row['chat_id'], $row['lead_id']);
        $state = 'sent';
    } catch (TelegramRejection $e) {
        if ($e->getCode() === 429 && $e->retryAfter > 0 && $row['attempts'] + 1 < 3) {
            $state = 'pending';
            $nextAt = $clock() + $e->retryAfter;
        } else {
            $state = $e->getCode() >= 500 ? 'unknown' : 'failed';
        }
    } catch (Throwable) {
        $state = 'unknown';
    }

    $db->prepare("UPDATE notices SET state=?,next_at=?,message_id=?
        WHERE event_key=? AND state='sending'")
        ->execute([$state, $nextAt, $messageId, $key]);
    return $state;
}
