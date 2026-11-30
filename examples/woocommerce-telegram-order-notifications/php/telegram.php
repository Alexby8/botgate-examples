<?php

declare(strict_types=1);

/**
 * @param array<string, mixed> $params
 * @return array{http:int, body:array<string,mixed>}
 */
function telegram(string $method, array $params): array
{
    $token = setting('BOT_TOKEN');
    if (!preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D', $token)) {
        throw new RuntimeException('Invalid BOT_TOKEN format');
    }
    $curl = curl_init('https://api.telegram.org/bot'.$token.'/'.$method);
    if ($curl === false) {
        throw new RuntimeException('Cannot initialize cURL');
    }
    curl_setopt_array($curl, [
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>json_encode($params, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($curl);
    return ['http'=>(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
        'body'=>objectOrEmpty(is_string($raw) ? json_decode($raw, true) : null)];
}

/** @param array{http:int, body:array<string,mixed>} $reply */
function telegramOk(array $reply): bool
{
    return $reply['http'] >= 200 && $reply['http'] < 300 && ($reply['body']['ok'] ?? null) === true;
}
