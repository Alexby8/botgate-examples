<?php
declare(strict_types=1);
require __DIR__.'/common.php';
require __DIR__.'/preferences.php';
$category = $argv[3] ?? 'orders';
if (PHP_SAPI !== 'cli' || !ctype_digit($argv[1] ?? '') || !preg_match('/^[a-z0-9-]{1,40}$/D', $argv[2] ?? '')
    || !in_array($category, ['orders', 'offers'], true)) {
    fwrite(STDERR, "Usage: php enqueue-demo.php USER_ID UNIQUE_EVENT_KEY [orders|offers]\n");
    exit(1);
}
$db = database();
$user = (int) $argv[1];
if (row(sql($db, 'SELECT user_id FROM preferences WHERE user_id=?', [$user])) === null) {
    throw new RuntimeException('Open settings and save preferences first');
}
$text = $category === 'orders' ? 'Тестовый заказ готов к выдаче' : 'Тестовое предложение магазина';
$now = time();
enqueue($db, $argv[2], $user, $category, $text, $now, $now + 86400);
echo "Queued\n";
