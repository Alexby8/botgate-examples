<?php
declare(strict_types=1);

require_once __DIR__.'/shop.php';

$db = outbox(':memory:');
/**
 * @param array<string,int|string> $query
 * @return list<array<string,mixed>>
 */
$fetch = static function (string $kind, array $query): array {
    $data = match ($kind.'/'.$query['isAnswered']) {
        'feedbacks/false' => [
            ['id' => 'A', 'productValuation' => 2, 'cons' => 'Сломана крышка', 'createdDate' => '2026-12-24T10:01:00Z',
                'productDetails' => ['nmId' => 715, 'productName' => 'Набор посуды']],
            ['id' => 'B', 'productValuation' => 5],
            ['id' => 'C', 'productValuation' => 4],
        ],
        'feedbacks/true' => [['id' => 'A', 'productValuation' => 2]],
        'questions/false' => [['id' => 'A', 'text' => 'Можно мыть в посудомойке?']],
        default => [],
    };
    return array_slice($data, (int) $query['skip'], (int) $query['take']);
};
foreach ([1800000000, 1800000300] as $now) {
    collectWildberries($db, 'shop', 'team', 'quality', $fetch, $now, 2);
    $count = $db->prepare('SELECT COUNT(*) FROM notices');
    $count->execute();
    echo 'Rows: '.$count->fetchColumn()."\n";
}
deliver($db, static function (string $chat, string $text): void {
    echo "[$chat] $text\n";
});
