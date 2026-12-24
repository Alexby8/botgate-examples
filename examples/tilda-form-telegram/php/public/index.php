<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/lead.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
if ($_POST === ['test' => 'test']) {
    exit('OK');
}
try {
    if (!authorizedForm(setting('TILDA_KEY'), field($_SERVER, 'HTTP_X_TILDA_KEY'))) {
        http_response_code(403);
        exit;
    }
    $routes = [
        setting('SALES_FORM') => setting('SALES_CHAT'),
        setting('SERVICE_FORM') => setting('SERVICE_CHAT'),
    ];
    acceptLead(outbox(dirname(__DIR__).'/leads.sqlite'), $_POST, setting('SITE_ID'), $routes, setting('DUTY_CHAT'));
    echo 'OK';
} catch (InvalidArgumentException) {
    http_response_code(422);
} catch (Throwable) {
    http_response_code(503);
}
