<?php

declare(strict_types=1);

require dirname(__DIR__).'/common.php';
require dirname(__DIR__).'/app.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    reply(['ok'=>false],405);
}
$raw = file_get_contents('php://input', length:262145);
if ($raw === false || strlen($raw) > 262144) {
    reply(['ok'=>false],413);
}
$signature = $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? '';
// Woo's activation probe has no HMAC and is not an order. Side effects are forbidden here.
if ($signature === '' && preg_match('/^webhook_id=[0-9]{1,20}$/D', $raw)) {
    reply(['ok'=>true,'probe'=>true]);
}
if (!is_string($signature) || !validSignature($raw,$signature,setting('WOOCOMMERCE_SECRET'))) {
    reply(['ok'=>false],403);
}
$topic = $_SERVER['HTTP_X_WC_WEBHOOK_TOPIC'] ?? '';
$delivery = $_SERVER['HTTP_X_WC_WEBHOOK_DELIVERY_ID'] ?? '';
if ($topic !== 'order.created' || !is_string($delivery)) {
    reply(['ok'=>false],422);
}
try {
    $order = objectOrEmpty(json_decode($raw, true, 32, JSON_THROW_ON_ERROR));
    $created = enqueueOrder(database(),$order,$delivery,time());
    reply(['ok'=>true,'queued'=>$created],202);
} catch (InvalidArgumentException|JsonException) {
    reply(['ok'=>false],422);
} catch (Throwable) {
    reply(['ok'=>false],503);
}
