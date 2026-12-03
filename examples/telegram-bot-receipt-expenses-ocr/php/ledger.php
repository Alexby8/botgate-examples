<?php
declare(strict_types=1);

require_once __DIR__.'/parse.php';

const CATEGORIES = ['food'=>'Продукты','transport'=>'Транспорт','other'=>'Другое'];

function statement(PDO $db, string $sql, array $params): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($params);
    return $statement;
}

function draft(PDO $db, int $owner, string $file, string $hash, callable $recognize): int
{
    $find = static fn () => statement($db, 'SELECT id FROM receipts
        WHERE owner=? AND (file_unique_id=? OR sha256=?)', [$owner,$file,$hash])->fetchColumn();
    $existing = $find();
    if ($existing !== false) {
        return (int) $existing;
    }
    $fields = receiptFields($recognize());
    statement($db, 'INSERT INTO receipts(owner,file_unique_id,sha256,kopecks,day)
        VALUES(?,?,?,?,?) ON CONFLICT DO NOTHING', [$owner,$file,$hash,$fields['kopecks'],$fields['day']]);
    return (int) $find();
}

function receipt(PDO $db, int $owner, int $id): array
{
    $row = statement($db, 'SELECT * FROM receipts WHERE owner=? AND id=?', [$owner,$id])->fetch(PDO::FETCH_ASSOC);
    return $row ?: throw new DomainException('Чек не найден');
}

function rubles(int $kopecks): string
{
    return number_format($kopecks / 100, 2, ',', ' ').' ₽';
}

function card(array $row): array
{
    $id = $row['id'];
    $rev = $row['revision'];
    $amount = $row['kopecks'] === null ? 'Нужна сумма' : rubles((int) $row['kopecks']);
    $text = ($row['day'] ?? 'Нужна дата').' · '.$amount.' · '.(CATEGORIES[$row['category'] ?? ''] ?? 'Выберите категорию');
    $buttons = [];
    if ($row['status'] === 'review') {
        foreach (CATEGORIES as $key=>$name) {
            $buttons[] = [['text'=>$name,'callback_data'=>"cat:$id:$rev:$key"]];
        }
        if ($row['kopecks'] && $row['day'] && $row['category']) {
            $buttons[] = [['text'=>'Записать '.$amount,'callback_data'=>"save:$id:$rev"]];
        }
    } else {
        $text = 'Записано · '.$text;
    }
    return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$buttons]];
}

function press(PDO $db, int $owner, string $data): array
{
    $parts = explode(':', $data);
    if (!ctype_digit($parts[1] ?? '') || !ctype_digit($parts[2] ?? '')) {
        throw new DomainException('Кнопка устарела');
    }
    [, $id, $revision] = $parts;
    if ($parts[0] === 'cat' && isset(CATEGORIES[$parts[3] ?? ''])) {
        statement($db, "UPDATE receipts SET category=?,revision=revision+1
            WHERE id=? AND owner=? AND revision=? AND status='review'", [$parts[3],$id,$owner,$revision]);
    } elseif ($parts[0] === 'save') {
        statement($db, "UPDATE receipts SET status='confirmed',revision=revision+1
            WHERE id=? AND owner=? AND revision=? AND status='review'
            AND kopecks>0 AND day IS NOT NULL AND category IN ('food','transport','other')",
            [$id,$owner,$revision]);
    } else {
        throw new DomainException('Неизвестная кнопка');
    }
    return card(receipt($db, $owner, (int) $id));
}

function correct(PDO $db, int $owner, int $id, int $revision, string $amount, string $date): void
{
    if (!preg_match('/^(\d{1,8})(?:[.,](\d{2}))?$/D', $amount, $m)) {
        throw new DomainException('Введите рубли и копейки, например 1248,50');
    }
    $kopecks = 100 * (int) $m[1] + (int) ($m[2] ?? 0);
    $parsed = DateTimeImmutable::createFromFormat('!d.m.Y', $date);
    if ($kopecks <= 0 || !$parsed || $parsed->format('d.m.Y') !== $date) {
        throw new DomainException('Проверьте сумму и дату ДД.ММ.ГГГГ');
    }
    statement($db, "UPDATE receipts SET kopecks=?,day=?,revision=revision+1
        WHERE owner=? AND id=? AND revision=? AND status='review'",
        [$kopecks,$parsed->format('Y-m-d'),$owner,$id,$revision]);
}

function expenseReport(PDO $db, int $owner): array
{
    return statement($db, "SELECT day,category,kopecks FROM receipts
        WHERE owner=? AND status='confirmed' ORDER BY day,id", [$owner])->fetchAll(PDO::FETCH_ASSOC);
}
