<?php
declare(strict_types=1);
require dirname(__DIR__).'/guard.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
$provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
$status = checkHeader(
    (string) getenv('WEBHOOK_SECRET'),
    is_string($provided) ? $provided : ''
);
if ($status !== 200) {
    http_response_code($status);
    exit;
}
$body = file_get_contents('php://input', false, null, 0, 262145);
if ($body === false || strlen($body) > 262144) {
    http_response_code($body === false ? 503 : 413);
    exit;
}
try {
    $request = reportActor($body);
    $admin = (string) getenv('REPORT_ADMIN_ID');
    if (!preg_match('/^[1-9][0-9]*$/D', $admin)) {
        throw new RuntimeException('Не настроен администратор');
    }
    if ($request !== null && (string) $request[1] === $admin) {
        $path = getenv('REPORT_DB');
        if (!$path || !is_file($path)) {
            throw new RuntimeException('Хранилище недоступно');
        }
        $db = new PDO('sqlite:'.$path);
        $db->exec('PRAGMA busy_timeout=1000');
        enqueue($db, $request[0], $request[1], time());
    }
    http_response_code(204);
} catch (JsonException | InvalidArgumentException) {
    http_response_code(400);
} catch (Throwable) {
    http_response_code(503);
}
