<?php
declare(strict_types=1);
require dirname(__DIR__).'/runtime.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit;
}
$bot = filter_var($_GET['bot'] ?? null, FILTER_VALIDATE_INT);
if (!is_int($bot) || $bot < 0) {
    http_response_code(400);
    exit;
}
try {
    $provided = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
    if (!is_string($provided) || !hash_equals(hookSecret($bot), $provided)) {
        http_response_code(403);
        exit;
    }
    $raw = file_get_contents('php://input', false, null, 0, 262145);
    if ($raw === false || strlen($raw) > 262144) {
        http_response_code(413);
        exit;
    }
    $update = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
        throw new InvalidArgumentException();
    }
    if ($bot === 0) {
        $event = $update['managed_bot'] ?? null;
        if (is_array($event)) {
            $user = $event['user'] ?? null;
            $child = $event['bot'] ?? null;
            if (!is_array($user) || !is_array($child) || !is_int($user['id'] ?? null)
                || !is_int($child['id'] ?? null) || ($child['is_bot'] ?? false) !== true) {
                throw new InvalidArgumentException();
            }
            registerCandidate(database(), $update['update_id'], $user['id'], $child['id']);
        }
        http_response_code(204);
        exit;
    }
    $message = $update['message'] ?? null;
    $chat = is_array($message) ? ($message['chat'] ?? null) : null;
    if (!is_array($message) || !is_array($chat) || ($chat['type'] ?? '') !== 'private'
        || !is_int($chat['id'] ?? null) || !in_array($message['text'] ?? '', ['/start', '/hours'], true)) {
        http_response_code(204);
        exit;
    }
    $answer = hoursReply(database(), $bot, $chat['id']);
    if ($answer === null) {
        http_response_code(204);
        exit;
    }
    header('Content-Type: application/json');
    echo json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException | JsonException) {
    http_response_code(400);
} catch (Throwable) {
    http_response_code(503);
}
