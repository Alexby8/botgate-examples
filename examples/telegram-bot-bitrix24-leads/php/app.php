<?php

declare(strict_types=1);

function saveLead(PDO $db, string $id, string $name, string $subject, int $now): void
{
    if (!preg_match('/^[a-zA-Z0-9_-]{3,56}$/D', $id) || trim($name) === '' || trim($subject) === ''
        || strlen($name) > 160 || strlen($subject) > 800) {
        throw new InvalidArgumentException('Check request ID, name and subject');
    }
    atomic($db, function () use ($db, $id, $name, $subject, $now): void {
        sql($db, 'INSERT INTO leads VALUES(?,?,?,?) ON CONFLICT(request_id) DO NOTHING', [$id,$name,$subject,gmdate('c',$now)]);
        $lead = row(sql($db, 'SELECT name, subject FROM leads WHERE request_id=?', [$id]));
        if ($lead === null || $lead['name'] !== $name || $lead['subject'] !== $subject) {
            throw new DomainException('Request ID already belongs to different data');
        }
        sql($db, 'INSERT INTO exports(request_id) VALUES(?) ON CONFLICT(request_id) DO NOTHING', [$id]);
    });
}

/** @return array{id:string, name:string, subject:string, created:string, attempts:int}|null */
function claimExport(PDO $db, int $now): ?array
{
    return atomic($db, function () use ($db, $now): ?array {
        $job = row(sql($db, "SELECT l.*,e.attempts FROM exports e JOIN leads l ON l.request_id=e.request_id
            WHERE e.state='pending' AND e.available_at<=? ORDER BY e.available_at,l.request_id LIMIT 1", [$now]));
        if ($job === null) {
            return null;
        }
        $attempts = (int) $job['attempts'] + 1;
        sql($db, "UPDATE exports SET state='sending', claimed_at=?, attempts=? WHERE request_id=?",
            [$now, $attempts, $job['request_id']]);
        return ['id'=>(string) $job['request_id'], 'name'=>(string) $job['name'],
            'subject'=>(string) $job['subject'], 'created'=>(string) $job['created_utc'], 'attempts'=>$attempts];
    });
}

/**
 * @param callable(array{id:string,name:string,subject:string,created:string,attempts:int}): array{state:string, remote:?string, error:?string, delay:int} $send
 */
function processExport(PDO $db, callable $send, int $now): bool
{
    $job = claimExport($db, $now);
    if ($job === null) {
        return false;
    }
    try {
        $result = $send($job);
    } catch (Throwable) {
        $result = ['state'=>'unknown','remote'=>null,'error'=>'transport_or_response','delay'=>0];
    }
    $state = $result['state'];
    if ($state === 'retry') {
        $state = $job['attempts'] < 5 ? 'pending' : 'failed';
    }
    sql($db, "UPDATE exports SET state=?, available_at=?, remote_id=?, error_code=? WHERE request_id=? AND state='sending'",
        [$state, $now + $result['delay'], $result['remote'], $result['error'], $job['id']]);
    return true;
}

/** @param callable(string): list<string> $find */
function reconcileExport(PDO $db, string $id, callable $find, int $now): string
{
    $saved = row(sql($db, 'SELECT state,claimed_at FROM exports WHERE request_id=?', [$id]));
    if ($saved === null) {
        throw new DomainException('Request not found');
    }
    if ($saved['state'] !== 'unknown' && ($saved['state'] !== 'sending' || (int) $saved['claimed_at'] > $now - 120)) {
        return (string) $saved['state'];
    }
    $matches = $find($id);
    if (count($matches) === 1) {
        sql($db, "UPDATE exports SET state='done', remote_id=?, error_code=NULL WHERE request_id=? AND state IN ('unknown','sending')",
            [$matches[0],$id]);
        return 'done';
    }
    sql($db, "UPDATE exports SET state='unknown', error_code=? WHERE request_id=? AND state IN ('unknown','sending')",
        [count($matches) > 1 ? 'multiple_matches' : 'not_found_yet',$id]);
    return 'unknown';
}
