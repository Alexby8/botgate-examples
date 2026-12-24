<?php
declare(strict_types=1);

require_once __DIR__.'/client.php';

$db = outbox(__DIR__.'/shop.sqlite');
$db->exec('CREATE TABLE IF NOT EXISTS cooldown (id INTEGER PRIMARY KEY, until_at INTEGER)');
$check = $db->prepare('SELECT until_at FROM cooldown WHERE id=1');
$check->execute();
$until = $check->fetchColumn();
$check->closeCursor();
if ($until > time()) {
    exit("Waiting for WB\n");
}
try {
    collectWildberries($db, setting('SELLER_ID'), setting('TEAM_CHAT'), setting('QUALITY_CHAT'), wbPage(...), time());
    echo "Window saved\n";
} catch (RuntimeException $error) {
    if ($error->getMessage() === 'WB 429') {
        $db->prepare('REPLACE INTO cooldown VALUES (1, ?)')->execute([time() + $error->getCode()]);
    }
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
