<?php

declare(strict_types=1);

/** Call inside the transaction that accepts the application. */
function writeLeadAndExport(PDO $db, string $id, string $name, string $subject, int $now): void
{
    $insert = $db->prepare('INSERT INTO leads(request_id, name, subject, created_utc) VALUES(?,?,?,?)
        ON CONFLICT(request_id) DO NOTHING');
    $insert->execute([$id, $name, $subject, gmdate('c', $now)]);

    $read = $db->prepare('SELECT name, subject FROM leads WHERE request_id=?');
    $read->execute([$id]);
    $saved = $read->fetch(PDO::FETCH_ASSOC);
    if (!is_array($saved) || $saved['name'] !== $name || $saved['subject'] !== $subject) {
        throw new DomainException('Request ID already belongs to different data');
    }

    $queue = $db->prepare('INSERT INTO exports(request_id) VALUES(?) ON CONFLICT(request_id) DO NOTHING');
    $queue->execute([$id]);
}
