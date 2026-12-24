<?php
declare(strict_types=1);
require __DIR__.'/jobs.php';

$db = new PDO('sqlite::memory:');
$db->exec((string) file_get_contents(__DIR__.'/jobs.sql'));
$base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'file-demo-'.bin2hex(random_bytes(8));
mkdir($base, 0700);
mkdir($base.'/orders', 0700);
$source = $base.'/source.bin';
file_put_contents($source, str_repeat('x', 1024 * 1024));
$update = ['update_id' => 100, 'message' => [
    'chat' => ['type' => 'private', 'id' => 7],
    'document' => ['file_id' => 'demo', 'file_size' => filesize($source)],
]];
/** @param array<string,mixed> $params
 *  @return array<string,mixed>
 */
$api = static function (string $method, array $params) use ($source): array {
    if ($method === 'getFile') {
        return ['file_path' => $source];
    }
    if ($method !== 'sendDocument' || $params['chat_id'] !== 7
        || !is_string($params['document']) || !str_starts_with($params['document'], 'file://')) {
        throw new RuntimeException('Проверьте получателя или путь');
    }
    $copy = substr($params['document'], 7);
    if (hash_file('sha256', $copy) !== hash_file('sha256', $source)) {
        throw new RuntimeException('Копия отличается');
    }
    return ['message_id' => 77];
};
try {
    echo queueDocument($db, $update, 7), PHP_EOL;
    echo queueDocument($db, $update, 7), PHP_EOL;
    echo work($db, $base, $base.'/orders', $api), PHP_EOL;
    echo work($db, $base, $base.'/orders', $api), PHP_EOL;
} finally {
    foreach (glob($base.'/orders/*') ?: [] as $copy) {
        unlink($copy);
    }
    unlink($source);
    rmdir($base.'/orders');
    rmdir($base);
}
