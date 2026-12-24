<?php
declare(strict_types=1);
require dirname(__DIR__).'/jobs.php';

$secret = (string) getenv('WEBHOOK_SECRET');
$chat = filter_var(getenv('TEST_CHAT_ID'), FILTER_VALIDATE_INT);
$header = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!$secret || !is_int($chat) || $chat < 1) {
    http_response_code(503);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($header)
    || !hash_equals($secret, $header)) {
    http_response_code(403);
    exit;
}
try {
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if ($raw === false || strlen($raw) > 262144) {
        http_response_code(413);
        exit;
    }
    $update = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($update)) {
        throw new JsonException();
    }
    queueDocument(openJobs(), $update, $chat);
    http_response_code(204);
} catch (JsonException) {
    http_response_code(400);
} catch (Throwable) {
    http_response_code(503);
}
