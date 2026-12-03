<?php
declare(strict_types=1);

function sql(PDO $db, string $query, array $params = []): PDOStatement
{
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    return $stmt;
}

function writeTx(PDO $db, callable $work): mixed
{
    $db->exec('BEGIN IMMEDIATE');
    try {
        $result = $work();
        $db->exec('COMMIT');
        return $result;
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

function lunchLines(PDO $db, int $id): array
{
    return sql($db, 'SELECT x.person, p.name AS participant, x.dish, m.name, m.price, x.qty,
        m.price * x.qty AS amount FROM lunch_lines x JOIN menu m ON m.id=x.dish
        JOIN profiles p ON p.person=x.person
        WHERE x.lunch_id=? ORDER BY x.person, x.dish', [$id])->fetchAll(PDO::FETCH_ASSOC);
}

function createLunch(PDO $db, int $me): array
{
    $token = bin2hex(random_bytes(16));
    $lunch = writeTx($db, function () use ($db, $me, $token) {
        sql($db, 'INSERT INTO lunches (organizer, invite_hash, expires) VALUES (?, ?, ?)',
            [$me, hash('sha256', $token), time() + 3600]);
        $id = (int) $db->lastInsertId();
        sql($db, 'INSERT INTO members VALUES (?, ?)', [$id, $me]);
        return $id;
    });
    return ['id' => $lunch, 'invite' => $token];
}

function joinLunch(PDO $db, int $me, string $startParam): int
{
    return writeTx($db, function () use ($db, $me, $startParam) {
        $id = sql($db, "SELECT id FROM lunches
            WHERE invite_hash=? AND state='open' AND expires>?",
            [hash('sha256', $startParam), time()])->fetchColumn();
        if ($id === false) {
            throw new DomainException('Приглашение закрыто или истекло');
        }
        sql($db, 'INSERT INTO members VALUES (?, ?) ON CONFLICT DO NOTHING', [$id, $me]);
        return (int) $id;
    });
}

function setQuantity(PDO $db, int $lunch, int $me, int $dish, int $qty, int $version): void
{
    writeTx($db, function () use ($db, $lunch, $me, $dish, $qty, $version) {
        $cart = sql($db, 'SELECT l.* FROM lunches l JOIN members m ON m.lunch_id=l.id
            WHERE l.id=? AND m.person=?', [$lunch, $me])->fetch(PDO::FETCH_ASSOC);
        if (!$cart || $cart['state'] !== 'open' || (int) $cart['version'] !== $version) {
            throw new DomainException('Обновите корзину');
        }
        if (!is_int($qty) || $qty < 0 || $qty > 20 ||
            !sql($db, 'SELECT 1 FROM menu WHERE id=?', [$dish])->fetchColumn()) {
            throw new DomainException('Проверьте блюдо и количество');
        }
        if ($qty === 0) {
            sql($db, 'DELETE FROM lunch_lines WHERE lunch_id=? AND person=? AND dish=?',
                [$lunch, $me, $dish]);
        } else {
            sql($db, 'INSERT INTO lunch_lines VALUES (?, ?, ?, ?)
                ON CONFLICT(lunch_id, person, dish) DO UPDATE SET qty=excluded.qty',
                [$lunch, $me, $dish, $qty]);
        }
        sql($db, 'UPDATE lunches SET version=version+1 WHERE id=?', [$lunch]);
    });
}

function freezeLunch(PDO $db, int $lunch, int $me, int $version): int
{
    return writeTx($db, function () use ($db, $lunch, $me, $version) {
        $cart = sql($db, 'SELECT * FROM lunches WHERE id=? AND organizer=?',
            [$lunch, $me])->fetch(PDO::FETCH_ASSOC);
        if (!$cart) {
            throw new DomainException('Оформить может организатор');
        }
        if ($cart['state'] === 'frozen') {
            return (int) $cart['total'];
        }
        if ($cart['state'] !== 'open' || (int) $cart['version'] !== $version) {
            throw new DomainException('Состав изменился. Посмотрите новый итог');
        }
        $lines = lunchLines($db, $lunch);
        if (!$lines) {
            throw new DomainException('В заказе пока нет блюд');
        }
        $total = array_sum(array_column($lines, 'amount'));
        sql($db, "UPDATE lunches SET state='frozen', invite_hash=NULL, snapshot=?, total=?
            WHERE id=?", [json_encode($lines, JSON_THROW_ON_ERROR), $total, $lunch]);
        return $total;
    });
}

function lunchView(PDO $db, int $lunch, int $me): array
{
    $db->beginTransaction();
    try {
        $cart = sql($db, 'SELECT l.* FROM lunches l JOIN members m ON m.lunch_id=l.id
            WHERE l.id=? AND m.person=?', [$lunch, $me])->fetch(PDO::FETCH_ASSOC);
        if (!$cart) {
            throw new DomainException('Откройте приглашение');
        }
        $lines = $cart['state'] === 'frozen'
            ? json_decode($cart['snapshot'], true, flags: JSON_THROW_ON_ERROR)
            : lunchLines($db, $lunch);
        $view = [
            'id' => $lunch, 'me' => $me, 'organizer' => (int) $cart['organizer'] === $me,
            'state' => $cart['state'], 'version' => (int) $cart['version'],
            'lines' => $lines, 'total' => array_sum(array_column($lines, 'amount')),
            'menu' => sql($db, 'SELECT * FROM menu ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        ];
        $db->commit();
        return $view;
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
