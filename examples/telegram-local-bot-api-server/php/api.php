<?php
declare(strict_types=1);

/** @param array<string,mixed> $params */
function botApi(string $method, array $params = [], bool $cloud = false): mixed
{
    $base = $cloud ? 'https://api.telegram.org' : 'http://127.0.0.1:8081';
    $token = getenv('BOT_TOKEN') ?: throw new RuntimeException('Нет BOT_TOKEN');
    $ch = curl_init($base.'/bot'.$token.'/'.$method);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 300,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode((object) $params, JSON_THROW_ON_ERROR),
    ]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $reply = is_string($raw) ? json_decode($raw, true) : null;
    if ($status !== 200 || !is_array($reply) || ($reply['ok'] ?? false) !== true) {
        $error = is_array($reply) ? ($reply['error_code'] ?? null) : null;
        throw new RuntimeException($method.' HTTP '.$status.' API '.(is_int($error) ? $error : '?'));
    }
    return $reply['result'];
}
