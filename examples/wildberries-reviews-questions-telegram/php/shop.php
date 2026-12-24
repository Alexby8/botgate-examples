<?php
declare(strict_types=1);

require_once __DIR__.'/../../../shared/php/outbox.php';

/** @param array<mixed> $item */
function notice(PDO $db, string $seller, string $kind, array $item, string $normal, string $urgent): void
{
    $id = $item['id'] ?? null;
    if (!is_string($id) || $id === '') {
        throw new RuntimeException('Missing item ID');
    }
    $rating = $kind === 'feedbacks' ? ($item['productValuation'] ?? null) : null;
    $low = is_int($rating) && $rating >= 1 && $rating <= 3;
    $title = $kind === 'questions' ? 'Вопрос' : 'Отзыв · '.(is_int($rating) ? $rating.'/5' : 'без оценки');
    $product = $item['productDetails'] ?? null;
    $lines = [$title, "ID · $id"];
    if (is_string($item['createdDate'] ?? null)) {
        $lines[] = 'Дата · '.$item['createdDate'];
    }
    if (is_array($product)) {
        $nm = $product['nmId'] ?? null;
        if (is_int($nm)) {
            $lines[] = "Артикул · $nm";
            $lines[] = "https://www.wildberries.ru/catalog/$nm/detail.aspx";
        }
        if (is_string($product['productName'] ?? null)) {
            $lines[] = mb_substr($product['productName'], 0, 120);
        }
    }
    foreach (['text' => 'Текст', 'pros' => 'Плюсы', 'cons' => 'Минусы'] as $name => $label) {
        $value = $item[$name] ?? null;
        if (is_string($value) && trim($value) !== '') {
            $lines[] = $label.' · '.mb_substr(trim($value), 0, 480);
        }
    }
    $lines[] = $kind === 'questions' ? 'WB Partners → Вопросы' : 'WB Partners → Отзывы';
    $event = "$seller/$kind/$id";
    enqueue($db, $event, $low ? $urgent : $normal, implode("\n", $lines), $low);
}

/**
 * @param Closure(string, array<string,int|string>):list<mixed> $fetch
 * @return Generator<int,array<mixed>>
 */
function wbItems(Closure $fetch, string $kind, string $answered, int $from, int $to, int $take, int $limit = 10000): Generator
{
    if ($take < 1 || $take > min(5000, $limit)) {
        throw new InvalidArgumentException('Check page size');
    }
    for ($skip = 0; $skip + $take <= $limit; $skip += $take) {
        $items = $fetch($kind, [
            'dateFrom' => $from, 'dateTo' => $to, 'order' => 'dateAsc',
            'isAnswered' => $answered, 'take' => $take, 'skip' => $skip,
        ]);
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Invalid item');
            }
            yield $item;
        }
        if (count($items) < $take) {
            return;
        }
    }
    if ($from >= $to) {
        throw new RuntimeException("WB limit in one second: $kind, isAnswered=$answered, time=$from");
    }
    $mid = $from + intdiv($to - $from, 2);
    yield from wbItems($fetch, $kind, $answered, $from, $mid, $take, $limit);
    yield from wbItems($fetch, $kind, $answered, $mid + 1, $to, $take, $limit);
}

/** @param Closure(string, array<string,int|string>):list<mixed> $fetch */
function collectWildberries(PDO $db, string $seller, string $normal, string $urgent, Closure $fetch, int $now, int $take = 100): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS progress (seller TEXT PRIMARY KEY, since INTEGER, through INTEGER)');
    $db->prepare('INSERT OR IGNORE INTO progress VALUES (?, ?, ?)')->execute([$seller, $now - 300, $now - 300]);
    $select = $db->prepare('SELECT since, through FROM progress WHERE seller=?');
    $select->execute([$seller]);
    $row = $select->fetch(PDO::FETCH_NUM);
    $select->closeCursor();
    if (!is_array($row) || !is_int($row[0] ?? null) || !is_int($row[1] ?? null)) {
        throw new RuntimeException('Invalid progress');
    }
    [$start, $previous] = $row;
    $from = max($start, $previous - 600);
    $to = min($now, $previous + 3600);
    if ($to < $previous) {
        throw new RuntimeException('Check system clock');
    }
    foreach (['feedbacks', 'questions'] as $kind) {
        foreach (['false', 'true'] as $answered) {
            foreach (wbItems($fetch, $kind, $answered, $from, $to, $take) as $item) {
                notice($db, $seller, $kind, $item, $normal, $urgent);
            }
        }
    }
    $db->prepare('UPDATE progress SET through=? WHERE seller=?')->execute([$to, $seller]);
}
