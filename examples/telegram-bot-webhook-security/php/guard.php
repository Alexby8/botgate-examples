<?php
declare(strict_types=1);

function checkHeader(string $expected, string $actual): int
{
    if (!preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $expected)) {
        return 503;
    }
    return hash_equals($expected, $actual) ? 200 : 403;
}

/** @return array{int,int}|null */
function reportActor(string $body): ?array
{
    $u = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($u) || !is_int($u['update_id'] ?? null)) {
        throw new InvalidArgumentException('update_id');
    }
    $m = $u['message'] ?? null;
    if (!is_array($m) || ($m['text'] ?? null) !== '/report'
        || !is_array($m['chat'] ?? null) || ($m['chat']['type'] ?? null) !== 'private') {
        return null;
    }
    if (!is_array($m['from'] ?? null)) {
        throw new InvalidArgumentException('from');
    }
    $actor = $m['from']['id'] ?? null;
    if (!is_int($actor) || $actor <= 0 || ($m['from']['is_bot'] ?? null) !== false
        || ($m['chat']['id'] ?? null) !== $actor || !is_int($m['message_id'] ?? null)) {
        throw new InvalidArgumentException('message');
    }
    return [$u['update_id'], $actor];
}

function enqueue(PDO $db, int $update, int $actor, int $now): string
{
    $minute = intdiv($now, 60);
    $db->beginTransaction();
    try {
        $add = $db->prepare("INSERT INTO reports VALUES (?, ?, ?, 'limited')
            ON CONFLICT(update_id) DO NOTHING");
        $add->execute([$update, $actor, $minute]);
        $result = 'duplicate';
        if ($add->rowCount() === 1) {
            $count = $db->prepare("SELECT COUNT(*), COUNT(CASE WHEN actor=? THEN 1 END)
                FROM reports WHERE minute=? AND state IN ('queued','running','done','failed')");
            $count->execute([$actor, $minute]);
            $row = $count->fetch(PDO::FETCH_NUM);
            if (!is_array($row) || !is_int($row[0]) || !is_int($row[1])) {
                throw new RuntimeException('Не удалось проверить квоту');
            }
            [$total, $personal] = $row;
            $result = 'limited';
            if ($personal < 2 && $total < 20) {
                $busy = $db->prepare("SELECT COUNT(*) FROM reports
                    WHERE state IN ('queued','running')");
                $busy->execute();
                $result = $busy->fetchColumn() >= 40 ? 'full' : 'queued';
                $db->prepare('UPDATE reports SET state=? WHERE update_id=?')
                    ->execute([$result, $update]);
            }
        }
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}

function pruneReports(PDO $db, int $now): int
{
    $delete = $db->prepare("DELETE FROM reports WHERE update_id IN (
        SELECT update_id FROM reports WHERE minute < ?
        AND state IN ('done','failed','limited','full')
        ORDER BY minute LIMIT 500
    )");
    $delete->execute([intdiv($now, 60) - 2880]);
    return $delete->rowCount();
}
