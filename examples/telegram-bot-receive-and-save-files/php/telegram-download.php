<?php
declare(strict_types=1);

function directFilePath(string $token, string $fileId): string
{
    if (!preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D',$token)) {
        throw new RuntimeException('Проверьте токен бота.');
    }
    $curl = curl_init('https://api.telegram.org/bot'.$token.'/getFile');
    if ($curl === false) {
        throw new RuntimeException('Не удалось создать запрос getFile.');
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['file_id' => $fileId], JSON_THROW_ON_ERROR),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!is_string($raw) || $status < 200 || $status >= 300) {
        throw new RuntimeException('Не получен успешный ответ getFile.');
    }
    $response = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($response) || ($response['ok'] ?? null) !== true) {
        throw new RuntimeException('Telegram отклонил getFile.');
    }
    return filePathFromResult($response['result'] ?? null);
}

function saveDirectFile(string $token, string $filePath, string $directory): string
{
    $encoded = implode('/', array_map('rawurlencode', explode('/', $filePath)));
    $url = 'https://api.telegram.org/file/bot'.$token.'/'.$encoded;
    return savePrivateFile($directory, static function (callable $append) use ($url): void {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new RuntimeException('Не удалось создать запрос скачивания.');
        }
        $writeError = null;
        curl_setopt_array($curl, [
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk)
                use ($append, &$writeError): int {
                try {
                    $append($chunk);
                    return strlen($chunk);
                } catch (Throwable $error) {
                    $writeError = $error;
                    return 0;
                }
            },
        ]);
        $success = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($writeError !== null) {
            throw $writeError;
        }
        if ($success === false || $status < 200 || $status >= 300) {
            throw new RuntimeException('Скачивание не завершилось успешно.');
        }
    });
}
