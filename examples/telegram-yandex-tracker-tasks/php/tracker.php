<?php
declare(strict_types=1);

require_once __DIR__.'/draft.php';
require_once __DIR__.'/../../telegram-bot-step-by-step-form/php/telegram.php';

function configValue(string $key): string
{
    $value = getenv($key);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException("Set $key");
    }
    return $value;
}

/**
 * @param array<string,mixed> $fields
 * @return array<mixed>
 */
function tracker(string $resource, array $fields, bool $read = false): array
{
    $headers = ['Authorization: OAuth '.configValue('TRACKER_TOKEN'), 'X-Org-ID: '.configValue('ORG_ID')];
    if ($resource === 'issues') {
        $headers[] = 'Content-Type: application/json';
        $body = json_encode($fields, JSON_THROW_ON_ERROR);
    } else {
        $body = $fields;
    }
    $curl = curl_init('https://api.tracker.yandex.net/v3/'.$resource);
    if (!$read) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt_array($curl, [
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 25, CURLOPT_RETURNTRANSFER => true,
    ]);
    $raw = curl_exec($curl);
    $code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    if (!is_string($raw) || $code !== ($read ? 200 : 201)) {
        throw new RuntimeException("Tracker $resource HTTP $code");
    }
    $data = json_decode($raw, true);
    if (is_array($data) && array_is_list($data)) {
        $data = $data[0] ?? null;
    }
    if (!is_array($data)) {
        throw new RuntimeException('Проверьте ответ API');
    }
    return $data;
}

function uploadPhoto(string $fileId): string
{
    $file = telegram('getFile', ['file_id' => $fileId]);
    $path = is_array($file) ? ($file['file_path'] ?? null) : null;
    $limit = 8 * 1024 * 1024;
    if (!is_string($path) || !preg_match('~^[a-zA-Z0-9_/-]+\.jpg$~iD', $path)) {
        throw new RuntimeException('Нужно фото JPEG');
    }
    $temp = tmpfile();
    if (!$temp) {
        throw new RuntimeException('Нет временного файла');
    }
    try {
        $url = 'https://api.telegram.org/file/bot'.configValue('BOT_TOKEN').'/'.$path;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $curl, string $chunk) use ($temp, $limit): int {
                if (ftell($temp) + strlen($chunk) > $limit) {
                    return 0;
                }
                return fwrite($temp, $chunk) ?: 0;
            },
        ]);
        if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200 || !fflush($temp)) {
            throw new RuntimeException('Проверьте доступ и размер фото до 8 МиБ');
        }
        $local = stream_get_meta_data($temp)['uri'] ?? throw new RuntimeException('Нет пути к фото');
        if ((new finfo(FILEINFO_MIME_TYPE))->file($local) !== 'image/jpeg') {
            throw new RuntimeException('Нужен JPEG');
        }
        $result = tracker('attachments', ['file' => new CURLFile($local, 'image/jpeg', 'photo.jpg')]);
        $id = $result['id'] ?? null;
        if ((!is_string($id) && !is_int($id)) || $id === '') {
            throw new RuntimeException('Нет ID вложения');
        }
        return (string) $id;
    } finally {
        fclose($temp);
    }
}

function createIssue(Draft $draft): string
{
    $files = array_map(uploadPhoto(...), $draft->photos);
    $issue = tracker('issues', $draft->payload($files));
    $key = $issue['key'] ?? null;
    if (!is_string($key) || !str_starts_with($key, $draft->queue.'-')) {
        throw new RuntimeException('Нет ключа задачи');
    }
    return 'https://tracker.yandex.ru/'.rawurlencode($key);
}
