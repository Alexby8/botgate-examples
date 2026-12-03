<?php
declare(strict_types=1);

require __DIR__.'/../../telegram-mini-app-cart-checkout/php/common.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$db = database();
atomic($db, function () use ($db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS promos (
        code TEXT PRIMARY KEY, discount INTEGER NOT NULL CHECK(discount>0),
        minimum INTEGER NOT NULL CHECK(minimum>=0), ends_at INTEGER NOT NULL,
        remaining INTEGER NOT NULL CHECK(remaining>=0))");
    $db->exec("CREATE TABLE IF NOT EXISTS promo_uses (
        order_id INTEGER PRIMARY KEY REFERENCES orders(id), code TEXT NOT NULL REFERENCES promos(code),
        cancelled INTEGER NOT NULL DEFAULT 0 CHECK(cancelled IN (0,1)))");
    sql($db, "INSERT INTO promos VALUES ('TEA150',15000,100000,?,1)
        ON CONFLICT(code) DO NOTHING", [time()+86400]);
});
echo "Акция TEA150 подключена.\n";
