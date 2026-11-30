<?php
declare(strict_types=1);

const ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;

final readonly class TelegramAttachment
{
    public function __construct(
        public string $fileId,
        public string $fileUniqueId,
        public ?string $originalName,
    ) {}
}

function requiredEnv(string $name): string
{
    $value = getenv($name);
    if ($value === false || $value === '') {
        throw new RuntimeException('Не задана переменная '.$name);
    }
    return $value;
}

/** @param array<string, mixed> $update */
function attachmentFromUpdate(array $update, int $allowedUserId): TelegramAttachment
{
    $message = $update['message'] ?? null;
    $from = is_array($message) ? ($message['from'] ?? null) : null;
    $chat = is_array($message) ? ($message['chat'] ?? null) : null;
    if (!is_array($from) || !is_array($chat)
        || ($from['id'] ?? null) !== $allowedUserId
        || ($chat['type'] ?? null) !== 'private'
        || ($chat['id'] ?? null) !== $allowedUserId) {
        throw new RuntimeException('Вложение не из разрешённого личного чата.');
    }
    $file = $message['document'] ?? null;
    $name = is_array($file) && is_string($file['file_name'] ?? null)
        ? $file['file_name'] : null;
    if (!is_array($file)) {
        $photos = $message['photo'] ?? null;
        $file = null;
        $largest = 0;
        if (is_array($photos)) {
            foreach ($photos as $photo) {
                if (!is_array($photo) || !is_int($photo['width'] ?? null)
                    || !is_int($photo['height'] ?? null)
                    || $photo['width'] <= 0 || $photo['height'] <= 0) {
                    continue;
                }
                $area = $photo['width'] * $photo['height'];
                if ($area > $largest) {
                    $largest = $area;
                    $file = $photo;
                }
            }
        }
    }
    if (!is_array($file) || !is_string($file['file_id'] ?? null)
        || $file['file_id'] === '' || !is_string($file['file_unique_id'] ?? null)
        || $file['file_unique_id'] === '') {
        throw new RuntimeException('В обновлении нет поддерживаемого вложения.');
    }
    checkReportedSize($file);
    return new TelegramAttachment($file['file_id'], $file['file_unique_id'], $name);
}

/** @param array<string, mixed> $file */
function checkReportedSize(array $file): void
{
    $size = $file['file_size'] ?? null;
    if ($size !== null && (!is_int($size) || $size < 0 || $size > ATTACHMENT_MAX_BYTES)) {
        throw new RuntimeException('Размер вложения недопустим.');
    }
}

function filePathFromResult(mixed $result): string
{
    if (!is_array($result) || !is_string($result['file_path'] ?? null)
        || $result['file_path'] === '') {
        throw new RuntimeException('getFile не вернул file_path.');
    }
    checkReportedSize($result);
    foreach (explode('/', $result['file_path']) as $segment) {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$segment) || in_array($segment,['.','..'],true)) {
            throw new RuntimeException('Небезопасный file_path.');
        }
    }
    return $result['file_path'];
}

/** @return array<string, mixed> */
function loadTestUpdate(): array
{
    $raw = file_get_contents(__DIR__.'/update.json');
    if ($raw === false) {
        throw new RuntimeException('Не удалось прочитать update.json.');
    }
    $update = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
    if (!is_array($update) || array_is_list($update)) {
        throw new RuntimeException('Ожидается объект Update.');
    }
    $validated = [];
    foreach ($update as $key => $value) {
        if (!is_string($key)) {
            throw new RuntimeException('Неверный ключ в объекте Update.');
        }
        $validated[$key] = $value;
    }
    return $validated;
}

function testUserId(): int
{
    $id = filter_var(requiredEnv('TELEGRAM_TEST_USER_ID'), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
    if ($id === false) {
        throw new RuntimeException('Нужен числовой ID тестового пользователя.');
    }
    return $id;
}
