<?php

declare(strict_types=1);

function validSignature(string $raw, string $supplied, string $secret): bool
{
    return hash_equals(base64_encode(hash_hmac('sha256', $raw, $secret, true)), $supplied);
}

/** @param array<string,mixed> $order */
function enqueueOrder(PDO $db, array $order, string $deliveryId, int $now): bool
{
    $id = $order['id'] ?? null;
    $state = $order['status'] ?? null;
    $total = $order['total'] ?? null;
    $currency = $order['currency'] ?? null;
    if (!is_int($id) || $id <= 0 || !is_string($state) || !preg_match('/^[a-z][a-z0-9_-]{0,39}$/D',$state)
        || !is_string($total) || !preg_match('/^\d{1,12}(\.\d{1,6})?$/D',$total)
        || !is_string($currency) || !preg_match('/^[A-Z]{3}$/D',$currency)
        || !preg_match('/^[A-Za-z0-9_-]{1,100}$/D',$deliveryId)) {
        throw new InvalidArgumentException('Invalid order data');
    }

    $number = $order['number'] ?? null;
    $label = is_string($number) ? trim($number) : '';
    if ($label === '' || mb_strlen($label) > 100 || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $label)) {
        $label = (string) $id;
    }
    $message = "Создан заказ №$label\nСтатус: $state\nСумма: $total $currency";
    $items = $order['line_items'] ?? [];
    if (is_array($items)) {
        foreach (array_slice($items,0,3) as $entry) {
            $line = objectOrEmpty($entry);
            $name = $line['name'] ?? null;
            $qty = $line['quantity'] ?? null;
            if (is_string($name) && is_int($qty) && $qty > 0) {
                $name = preg_replace('/[\r\n\t]+/u',' ',$name) ?? '';
                $message .= "\n• ".mb_substr($name,0,80)." × $qty";
            }
        }
    }
    return sql($db, 'INSERT INTO notifications(order_id,delivery_id,message,created_at) VALUES(?,?,?,?)
        ON CONFLICT(order_id) DO NOTHING', [$id,$deliveryId,$message,$now])->rowCount() === 1;
}

/** @return array<string, int|string|null>|null */
function claimOrder(PDO $db, int $now): ?array
{
    return atomic($db, function () use ($db, $now): ?array {
        $item = row(sql($db, "SELECT * FROM notifications WHERE state='pending' AND due_at<=? ORDER BY order_id LIMIT 1", [$now]));
        if ($item !== null) {
            sql($db, "UPDATE notifications SET state='sending', attempts=attempts+1 WHERE order_id=?", [$item['order_id']]);
        }
        return $item;
    });
}

/** @param callable(string,array<string,mixed>): array{http:int,body:array<string,mixed>} $call */
function processOrder(PDO $db, int $chat, callable $call, int $now): bool
{
    $item = claimOrder($db, $now);
    if ($item === null) {
        return false;
    }
    try {
        $response = $call('sendMessage', ['chat_id'=>$chat, 'text'=>(string) $item['message']]);
    } catch (Throwable) {
        $response = ['http'=>0,'body'=>[]];
    }
    $data = $response['body'];
    $message = objectOrEmpty($data['result'] ?? null)['message_id'] ?? null;
    $retry = ($data['ok'] ?? null) === false && ($data['error_code'] ?? null) === 429 && (int) $item['attempts'] < 4;
    if (telegramOk($response) && is_int($message)) {
        sql($db, "UPDATE notifications SET state='sent', message_id=? WHERE order_id=?", [$message,$item['order_id']]);
    } elseif ($retry) {
        $delay = objectOrEmpty($data['parameters'] ?? null)['retry_after'] ?? null;
        sql($db, "UPDATE notifications SET state='pending', due_at=? WHERE order_id=?",
            [$now + (is_int($delay) ? max(1,$delay) : 60),$item['order_id']]);
    } else {
        $known = $response['http'] >= 400 && $response['http'] < 500 && ($data['ok'] ?? null) === false;
        sql($db, 'UPDATE notifications SET state=? WHERE order_id=?', [$known ? 'failed' : 'unknown',$item['order_id']]);
    }
    return true;
}
