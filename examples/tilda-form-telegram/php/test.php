<?php
declare(strict_types=1);

require_once __DIR__.'/lead.php';

$db = outbox(':memory:');
if (authorizedForm('expected', 'other') || authorizedForm('', '') || !authorizedForm('expected', 'expected')) {
    throw new RuntimeException('Check authentication');
}
try {
    acceptLead($db, ['tranid' => '1'], 'shop', [], 'duty');
    throw new RuntimeException('Empty contact accepted');
} catch (InvalidArgumentException) {
    echo "Key and missing contact OK\n";
}
foreach (['sales', 'service', 'unknown'] as $form) {
    $lead = ['Email' => 'test@example.org', 'tranid' => $form, 'formid' => $form];
    foreach ([true, false] as $expected) {
        if (acceptLead($db, $lead, 'shop', ['sales' => 'seller', 'service' => 'master'], 'duty') !== $expected) {
            throw new RuntimeException('Duplicate');
        }
    }
}
$sent = [];
try {
    deliver($db, static fn() => throw new RuntimeException('timeout'));
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'timeout') {
        throw $error;
    }
}
deliver($db, static function (string $chat) use (&$sent): void {
    $sent[] = $chat;
});
if ($sent !== ['master', 'duty']) {
    throw new RuntimeException('Check routes and review state');
}
echo "Routes, duplicate and timeout OK\n";
