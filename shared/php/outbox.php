<?php
declare(strict_types=1);

require_once __DIR__.'/../../examples/telegram-bot-step-by-step-form/php/telegram.php';

function setting(string $key): string
{
    $value = getenv($key);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException("Set $key");
    }
    return $value;
}

function outbox(string $file): PDO
{
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA busy_timeout = 1500');
    $db->exec('CREATE TABLE IF NOT EXISTS notices (
        event TEXT PRIMARY KEY, destination TEXT NOT NULL, body TEXT NOT NULL,
        state TEXT NOT NULL DEFAULT "pending", retry_at INTEGER NOT NULL DEFAULT 0,
        priority INTEGER NOT NULL DEFAULT 0
    )');
    $columns = $db->prepare('PRAGMA table_info(notices)');
    $columns->execute();
    if (!in_array('priority', $columns->fetchAll(PDO::FETCH_COLUMN, 1), true)) {
        $db->exec('ALTER TABLE notices ADD COLUMN priority INTEGER NOT NULL DEFAULT 0');
    }
    return $db;
}

function enqueue(PDO $db, string $event, string $destination, string $text, bool $urgent = false): bool
{
    $insert = $db->prepare('INSERT INTO notices(event, destination, body, priority)
        VALUES (?, ?, ?, ?) ON CONFLICT(event) DO NOTHING');
    $insert->execute([$event, $destination, $text, (int) $urgent]);
    return $insert->rowCount() === 1;
}

// Run one sender per database. A crash during send leaves a row for review.
function deliver(PDO $db, Closure $send): void
{
    $query = $db->prepare("SELECT * FROM notices WHERE state='pending' AND priority=?
        AND NOT EXISTS (
            SELECT 1 FROM notices WHERE state='pending' AND retry_at > strftime('%s','now')
        ) ORDER BY rowid LIMIT 20");
    $query->execute([1]);
    $urgent = $query->fetchAll(PDO::FETCH_ASSOC);
    $query->execute([0]);
    $normal = $query->fetchAll(PDO::FETCH_ASSOC);
    // Four urgent messages, then one ordinary message. Fill spare slots from either queue.
    $rows = [];
    while (count($rows) < 20 && ($urgent || $normal)) {
        array_push($rows, ...array_splice($urgent, 0, 4));
        if ($normal) {
            $rows[] = array_shift($normal);
        }
    }
    $rows = array_slice($rows, 0, 20);
    $claim = $db->prepare("UPDATE notices SET state='review' WHERE event=? AND state='pending'");
    $done = $db->prepare("UPDATE notices SET state='sent', body='' WHERE event=?");
    $later = $db->prepare("UPDATE notices SET state='pending', retry_at=? WHERE event=?");
    foreach ($rows as $row) {
        $claim->execute([$row['event']]);
        if ($claim->rowCount() !== 1) {
            continue;
        }
        try {
            $send($row['destination'], $row['body']);
            $done->execute([$row['event']]);
        } catch (TelegramRejection $e) {
            if ($e->getCode() === 429) {
                $later->execute([time() + max(1, $e->retryAfter), $row['event']]);
            }
            throw $e;
        }
    }
}

function sendQueue(PDO $db): void
{
    setting('BOT_TOKEN');
    try {
        $first = true;
        deliver($db, static function (string $chat, string $text) use (&$first): void {
            if (!$first) {
                sleep(4);
            }
            $first = false;
            telegram('sendMessage', [
                'chat_id' => $chat, 'text' => $text,
                'link_preview_options' => ['is_disabled' => true],
            ]);
        });
    } catch (Throwable $e) {
        fwrite(STDERR, "Delivery stopped. Check notices and Telegram status ".$e->getCode()."\n");
        exit(1);
    }
}
