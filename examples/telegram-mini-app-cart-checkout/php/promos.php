<?php
declare(strict_types=1);

function promoPrice(PDO $db, int $subtotal, string $code, int $now): int
{
    $promo = row(sql($db, 'SELECT * FROM promos WHERE code=?', [$code]));
    if (!$promo) {
        throw new Conflict('Такого промокода нет.');
    }
    if ($now >= (int) $promo['ends_at']) {
        throw new Conflict('Срок промокода истёк.');
    }
    if ($subtotal < (int) $promo['minimum']) {
        throw new Conflict('Сумма товаров ниже порога акции.');
    }
    if ((int) $promo['remaining'] < 1) {
        throw new Conflict('Все применения разобраны.');
    }
    return min((int) $promo['discount'], $subtotal);
}

/** @param array{total:int,items:list<array{id:int,name:string,price_minor:int,quantity:int}>} $cart
 * @return array{total:int,items:list<array{id:int,name:string,price_minor:int,quantity:int}>,promo?:string,subtotal?:int,saved?:int}
 */
function priceWithPromo(PDO $db, array $cart, string $code, int $now): array
{
    if ($code !== '') {
        $cart['promo'] = $code;
        $cart['subtotal'] = $cart['total'];
        $cart['saved'] = promoPrice($db, $cart['subtotal'], $code, $now);
        $cart['total'] -= $cart['saved'];
    }
    return $cart;
}

/** Called inside the same write transaction as place(). */
function cancelPromoOrder(PDO $db, int $user, int $order): void
{
    $use = row(sql($db, 'SELECT u.code, u.cancelled, o.payload FROM promo_uses u
        JOIN orders o ON o.id=u.order_id WHERE o.id=? AND o.user_id=?', [$order, $user]));
    if ($use === null) {
        throw new Conflict('Заказ с промокодом не найден.');
    }
    if ((int) $use['cancelled'] === 1) {
        return;
    }
    $snapshot = json_decode((string) $use['payload'], true, flags: JSON_THROW_ON_ERROR);
    foreach ($snapshot['items'] as $item) {
        sql($db, 'UPDATE products SET stock=stock+? WHERE id=?', [$item['quantity'], $item['id']]);
    }
    sql($db, 'UPDATE promo_uses SET cancelled=1 WHERE order_id=?', [$order]);
    sql($db, 'UPDATE promos SET remaining=remaining+1 WHERE code=?', [$use['code']]);
}
