<?php
declare(strict_types=1);
// Only the local PHP development server loads this router.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1','::1'], true)
    || !preg_match('/^127\.0\.0\.1(:[0-9]+)?$/D', $_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(403);
    exit;
}
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/api.php') {
    define('LOCAL_LUNCH_DEMO', true);
    require __DIR__.'/public/api.php';
    return true;
}
return false;
