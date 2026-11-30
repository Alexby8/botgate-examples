<?php

declare(strict_types=1);

require dirname(__DIR__).'/common.php';
require dirname(__DIR__).'/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(['ok'=>false],405);
}
$given = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '';
if (!is_string($given) || !hash_equals(setting('WEBHOOK_SECRET'), $given)) {
    reply(['ok'=>false],403);
}
try {
    $update = jsonBody();
    $id = $update['update_id'] ?? null;
    if (!is_int($id) || $id < 0) {
        reply(['ok'=>false],400);
    }
    $db = database();
    if (isset($update['chat_join_request'])) {
        $target = filter_var(setting('TARGET_CHAT_ID'), FILTER_VALIDATE_INT);
        if ($target === false || $target >= 0) {
            throw new RuntimeException('Set a negative TARGET_CHAT_ID');
        }
        registerRequest($db, $id, objectOrEmpty($update['chat_join_request']), $target);
    }
    $callback = objectOrEmpty($update['callback_query'] ?? null);
    if (is_string($callback['id'] ?? null)) {
        $result = queueDecision($db, $callback, positiveId(setting('ADMIN_ID')), time());
        reply(['method'=>'answerCallbackQuery','callback_query_id'=>$callback['id'],'text'=>$result]);
    }
} catch (InvalidArgumentException|JsonException) {
    reply(['ok'=>false],400);
} catch (Throwable) {
    reply(['ok'=>false],503);
}
reply(['ok'=>true]);
