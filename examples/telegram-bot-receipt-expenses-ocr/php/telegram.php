<?php
declare(strict_types=1);

require_once __DIR__.'/ledger.php';

/** Call from the existing bot's authenticated private-message handler.
 * $call accepts a Telegram method and an array of parameters.
 */
function handleReceiptButton(PDO $db, array $callback, callable $call): void
{
    $message = $callback['message'] ?? [];
    $owner = $callback['from']['id'] ?? null;
    if (!is_int($owner) || ($message['chat']['type'] ?? '') !== 'private'
        || ($message['chat']['id'] ?? null) !== $owner) {
        return;
    }
    $call('answerCallbackQuery', ['callback_query_id'=>$callback['id']]);
    $card = press($db, $owner, $callback['data']);
    $call('editMessageText', ['chat_id'=>$owner,'message_id'=>$message['message_id']] + $card);
}

/** Send the draft once the photo worker has stored its recognized fields. */
function sendReceiptCard(PDO $db, int $owner, int $id, callable $call): void
{
    $call('sendMessage', ['chat_id'=>$owner] + card(receipt($db, $owner, $id)));
}
