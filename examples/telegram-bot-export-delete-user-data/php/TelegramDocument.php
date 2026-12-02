<?php

declare(strict_types=1);

/** Upload one local archive to its owner's private chat. */
function sendPrivateDocument(int $owner, string $path, string $botToken): void
{
    $ch = curl_init('https://api.telegram.org/bot' . $botToken . '/sendDocument');
    if ($ch === false) {
        throw new RuntimeException('Не удалось открыть соединение.');
    }
    curl_setopt_array($ch, [
        CURLOPT_POSTFIELDS => [
            'chat_id' => (string) $owner,
            'document' => new CURLFile($path, 'application/zip', 'my-data.zip'),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $answer = is_string($raw) ? json_decode($raw) : null;
    if (curl_getinfo($ch, CURLINFO_RESPONSE_CODE) !== 200 || !$answer instanceof stdClass || ($answer->ok ?? false) !== true) {
        throw new RuntimeException('Отправка архива не подтверждена.');
    }
}
