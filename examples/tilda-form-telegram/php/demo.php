<?php
declare(strict_types=1);

require_once __DIR__.'/lead.php';

$db = outbox(':memory:');
$lead = [
    'tranid' => '467251:8442970', 'formid' => 'form48844953',
    'Name' => 'Анна', 'Email' => 'anna@example.org',
    'COOKIES' => 'other=ignore; TILDAUTM=utm_source%3Dyandex%7C%7C%7Cutm_medium%3Dcpc%7C%7C%7C',
    'utm_campaign' => 'kitchen',
];
foreach ([$lead, $lead, ['tranid' => '467251:8442971', 'formid' => 'new'] + $lead] as $input) {
    $added = acceptLead($db, $input, 'shop', ['form48844953' => 'sales'], 'duty');
    echo $added ? "queued\n" : "duplicate\n";
}
deliver($db, static function (string $chat, string $text): void {
    echo "[$chat] $text\n";
});
