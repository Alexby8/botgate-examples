<?php
declare(strict_types=1);

require_once __DIR__.'/shop.php';

$db = outbox(':memory:');
foreach (range(1, 20) as $id) {
    notice($db, 'shop', 'feedbacks', ['id' => (string) $id, 'productValuation' => 5], 'team', 'quality');
}
notice($db, 'shop', 'feedbacks', ['id' => 'late', 'productValuation' => 1], 'team', 'quality');
$batch = [];
deliver($db, static function (string $chat) use (&$batch): void {
    $batch[] = $chat;
});
if (count($batch) !== 20 || $batch[0] !== 'quality') {
    throw new RuntimeException('Urgent item did not overtake backlog');
}
$db = outbox(':memory:');
foreach (range(1, 25) as $id) {
    foreach ([5, 1] as $score) {
        notice($db, 'shop', 'feedbacks', ['id' => "$id-$score", 'productValuation' => $score], 'team', 'quality');
    }
}
$sent = [];
deliver($db, static function (string $chat) use (&$sent): void {
    $sent[] = $chat;
});
if ($sent !== array_merge(...array_fill(0, 4, ['quality', 'quality', 'quality', 'quality', 'team']))) {
    throw new RuntimeException('Check weighted queue');
}
echo "Priority 16 + 4 OK\n";

$db = outbox(':memory:');
/**
 * @param array<string,int|string> $query
 * @return list<array{id:string}>
 */
$source = static function (string $kind, array $query): array {
    $range = range((int) $query['dateFrom'], (int) $query['dateTo']);
    $ids = array_slice($range, (int) $query['skip'], (int) $query['take']);
    return array_map(static fn(int $id): array => ['id' => (string) $id], $ids);
};
foreach (wbItems($source, 'questions', 'false', 10, 18, 2, 4) as $item) {
    notice($db, 'shop', 'questions', $item, 'team', 'quality');
}
$count = $db->prepare('SELECT count(*) FROM notices');
$count->execute();
if ($count->fetchColumn() !== 9) {
    throw new RuntimeException('Check split and deduplication');
}
try {
    iterator_to_array(wbItems(static fn() => [['id' => 'A']], 'feedbacks', 'true', 42, 42, 1, 1));
    throw new RuntimeException('Expected one-second limit');
} catch (RuntimeException $error) {
    if (!str_contains($error->getMessage(), 'one second')) {
        throw $error;
    }
}
echo "Split + duplicates OK\n";

$broken = static function (string $kind, array $query) use ($source): array {
    if ($query['skip'] > 0) {
        throw new RuntimeException('Page 2');
    }
    return $source($kind, $query);
};
try {
    collectWildberries($db, 'shop', 'team', 'quality', $broken, 9000);
    throw new RuntimeException('Expected page failure');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Page 2') {
        throw $error;
    }
}
$cursor = $db->prepare('SELECT through FROM progress');
$cursor->execute();
if ($cursor->fetchColumn() !== 8700) {
    throw new RuntimeException('Advanced past failure');
}
$cursor->closeCursor();
collectWildberries($db, 'shop', 'team', 'quality', $source, 9300);
$after = $db->prepare('SELECT through FROM progress');
$after->execute();
if ($after->fetchColumn() !== 9300) {
    throw new RuntimeException('Recovery failed');
}
echo "Page failure and recovery OK\n";
