<?php
declare(strict_types=1);

function openJobs(): PDO
{
    $path = getenv('JOB_DB');
    if (!$path || !is_file($path)) {
        throw new RuntimeException('Проверьте JOB_DB');
    }
    $db = new PDO('sqlite:'.$path);
    $db->exec('PRAGMA busy_timeout=2000');
    return $db;
}

/** @param array<mixed> $update */
function queueDocument(PDO $db, array $update, int $allowedChat): string
{
    $message = $update['message'] ?? null;
    if (!is_array($message) || !is_int($update['update_id'] ?? null)) {
        return 'ignored';
    }
    $chat = $message['chat'] ?? null;
    $doc = $message['document'] ?? null;
    if (!is_array($chat) || ($chat['type'] ?? '') !== 'private'
        || ($chat['id'] ?? null) !== $allowedChat || !is_array($doc)
        || !is_string($doc['file_id'] ?? null) || $doc['file_id'] === ''
        || !is_int($doc['file_size'] ?? null) || $doc['file_size'] < 1
        || $doc['file_size'] > 150 * 1024 * 1024) {
        return 'ignored';
    }
    $add = $db->prepare('INSERT INTO jobs(update_id,chat,file_id,bytes)
        VALUES (?,?,?,?) ON CONFLICT(update_id) DO NOTHING');
    $add->execute([$update['update_id'], $allowedChat, $doc['file_id'], $doc['file_size']]);
    return $add->rowCount() === 1 ? 'queued' : 'duplicate';
}

function storeDocument(string $path, int $size, string $rootDir, string $orderDir): string
{
    $root = realpath($rootDir);
    $out = realpath($orderDir);
    $absolute = str_starts_with($path, '/')
        || (DIRECTORY_SEPARATOR === '\\' && substr($path, 1, 2) === ':\\');
    $src = $absolute ? realpath($path) : false;
    if (!$root || !$out || !$src || !is_dir($out) || !is_writable($out)
        || !str_starts_with($src, $root.DIRECTORY_SEPARATOR)
        || !is_file($src) || !is_readable($src) || filesize($src) !== $size) {
        throw new RuntimeException('Проверьте доступ, путь и размер');
    }
    $target = $out.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16)).'.bin';
    $tmp = $target.'.part';
    try {
        if (!copy($src, $tmp) || filesize($tmp) !== $size || !rename($tmp, $target)) {
            throw new RuntimeException('Не удалось сохранить файл');
        }
        return $target;
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

/** @param callable(string,array<string,mixed>):mixed $api */
function work(PDO $db, string $root, string $out, callable $api): string
{
    $q = $db->prepare("SELECT * FROM jobs WHERE state='queued' ORDER BY update_id LIMIT 1");
    $q->execute();
    /** @var array{update_id:int,chat:int,file_id:string,bytes:int}|false $job */
    $job = $q->fetch(PDO::FETCH_ASSOC);
    $q->closeCursor();
    if (!$job) {
        return 'idle';
    }
    $id = $job['update_id'];
    $take = $db->prepare("UPDATE jobs SET state='copying' WHERE update_id=? AND state='queued'");
    $take->execute([$id]);
    if ($take->rowCount() !== 1) {
        return 'idle';
    }
    $failure = 'copy_failed';
    try {
        $file = $api('getFile', ['file_id' => $job['file_id']]);
        if (!is_array($file) || !is_string($file['file_path'] ?? null)) {
            throw new RuntimeException('Нет file_path');
        }
        $target = storeDocument($file['file_path'], $job['bytes'], $root, $out);
        $db->prepare("UPDATE jobs SET stored=?, state='sending' WHERE update_id=?")
            ->execute([basename($target), $id]);
        $failure = 'unknown';
        $sent = $api('sendDocument', [
            'chat_id' => $job['chat'],
            'document' => 'file://'.$target,
            'caption' => 'Контрольная копия',
        ]);
        if (!is_array($sent) || !is_int($sent['message_id'] ?? null)) {
            throw new RuntimeException('Нет подтверждения отправки');
        }
        $db->prepare("UPDATE jobs SET state='sent', message_id=? WHERE update_id=?")
            ->execute([$sent['message_id'], $id]);
        return 'sent';
    } catch (Throwable $e) {
        $db->prepare('UPDATE jobs SET state=? WHERE update_id=?')->execute([$failure, $id]);
        throw $e;
    }
}
