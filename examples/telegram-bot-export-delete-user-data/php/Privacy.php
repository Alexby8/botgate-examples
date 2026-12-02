<?php

declare(strict_types=1);

final readonly class PrivateCommand
{
    private function __construct(public int $owner, public string $text)
    {
    }

    /** Parse an ordinary message after the webhook has authenticated Telegram. */
    public static function fromUpdate(stdClass $update): ?self
    {
        $message = $update->message ?? null;
        $owner = $message->from->id ?? null;
        if (!is_int($owner) || $owner <= 0 || ($message->chat->type ?? '') !== 'private'
            || ($message->chat->id ?? null) !== $owner || !is_string($message->text ?? null)
            || isset($message->business_connection_id) || isset($message->forward_origin)) {
            return null;
        }

        return new self($owner, trim($message->text));
    }
}

final readonly class Privacy
{
    public function __construct(private PDO $db, private string $privateDir)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec('PRAGMA busy_timeout = 5000');
    }

    /** @param Closure(int, string): void $sendDocument Receives owner and local ZIP path. */
    public function command(PrivateCommand $cmd, int $now, Closure $sendDocument): string
    {
        $owner = $cmd->owner;
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $name = $this->run('SELECT display_name FROM profiles WHERE owner = ?', [$owner])->fetchColumn();
            $reply = is_string($name)
                ? $this->forProfile($cmd, $name, $now, $sendDocument)
                : 'Сохранённого профиля нет.';
            $this->db->exec('COMMIT');
            return $reply;
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /** @param Closure(int, string): void $sendDocument */
    private function forProfile(PrivateCommand $cmd, string $name, int $now, Closure $sendDocument): string
    {
        $owner = $cmd->owner;
        if ($cmd->text === '/export') {
            $this->export($owner, $name, $sendDocument);
            return 'Архив отправлен в этот чат.';
        }
        if ($cmd->text === '/delete') {
            $token = bin2hex(random_bytes(12));
            $this->run('INSERT OR REPLACE INTO delete_requests VALUES (?, ?, ?)',
                [$owner, hash('sha256', $token), $now + 600]);
            return "Удалить профиль, файлы и напоминания? В течение 10 минут пришлите /confirm $token. Для отмены — /cancel.";
        }
        if ($cmd->text === '/cancel') {
            $this->run('DELETE FROM delete_requests WHERE owner = ?', [$owner]);
            return 'Удаление отменено.';
        }
        if (preg_match('/^\/confirm ([a-f0-9]{24})$/D', $cmd->text, $match) === 1) {
            $deleted = $this->run(
                'DELETE FROM profiles WHERE owner = ? AND EXISTS (
                    SELECT 1 FROM delete_requests WHERE owner = profiles.owner AND digest = ? AND expires_at > ?
                )', [$owner, hash('sha256', $match[1]), $now]
            );
            return $deleted->rowCount() === 1
                ? 'Профиль и вложения удалены. Запланированные напоминания отменены.'
                : 'Подтверждение недействительно. Начните с /delete.';
        }
        return 'Доступны /export, /delete и /cancel.';
    }

    /** @param Closure(int, string): void $sendDocument */
    private function export(int $owner, string $name, Closure $sendDocument): void
    {
        // privateDir is a dedicated writable directory outside the web root.
        $path = $this->privateDir . '/' . bin2hex(random_bytes(16)) . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Архив создать не удалось.');
        }
        try {
            try {
                $manifest = ['telegram_user_id' => $owner, 'display_name' => $name, 'attachments' => [],
                    'reminders_unix' => $this->run('SELECT due_at FROM reminders WHERE owner = ? ORDER BY id',
                        [$owner])->fetchAll(PDO::FETCH_COLUMN)];
                $files = $this->run('SELECT id, body FROM attachments WHERE owner = ? ORDER BY id', [$owner]);
                while ($row = $files->fetch(PDO::FETCH_ASSOC)) {
                    if (!is_array($row) || !is_int($row['id']) || !is_string($row['body'])) {
                        throw new RuntimeException('Не удалось прочитать вложение.');
                    }
                    $entry = 'attachments/' . $row['id'] . '.txt';
                    if (!$zip->addFromString($entry, $row['body'])) {
                        throw new RuntimeException('Ошибка записи вложения.');
                    }
                    $manifest['attachments'][] = $entry;
                }
                $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (!$zip->addFromString('profile.json', $json)) {
                    throw new RuntimeException('Ошибка записи профиля.');
                }
            } finally {
                if (!$zip->close()) {
                    throw new RuntimeException('Не удалось завершить ZIP.');
                }
            }
            $sendDocument($owner, $path);
        } finally {
            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException('Не удалось убрать временный ZIP.');
            }
        }
    }

    /** @param Closure(int): void $send Called by the reminder worker for one due job. */
    public function deliverReminder(int $id, int $now, Closure $send): bool
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $owner = $this->run('SELECT owner FROM reminders WHERE id = ? AND due_at <= ?', [$id, $now])->fetchColumn();
            if (is_int($owner)) {
                $send($owner);
                $this->run('DELETE FROM reminders WHERE id = ?', [$id]);
            }
            $this->db->exec('COMMIT');
            return is_int($owner);
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    /** @param list<int|string> $args */
    private function run(string $sql, array $args): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($args);
        return $statement;
    }
}
