<?php

declare(strict_types=1);
require __DIR__.'/domain.php';
require __DIR__.'/stream.php';
require __DIR__.'/transport.php';
require __DIR__.'/demo.php';
$lock = fopen(envRequired('APP_DB').'.generation.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
$db = database();
// Эксклюзивный lock доказал, что предыдущего локального worker уже нет.
foreach (run($db, "SELECT id,partial FROM generations WHERE state='running'")->fetchAll() as $value) {
    $old = objectValue($value);
    finish($db, intValue($old['id']), stringValue($old['partial']), 'failed');
}
$job = atomic($db, function () use ($db): ?array {
    $job = row($db, "SELECT * FROM generations WHERE state='queued' ORDER BY id LIMIT 1");
    if ($job !== null) {
        run($db, "UPDATE generations SET state='running' WHERE id=?", [intValue($job['id'])]);
    }
    return $job;
});
if ($job === null) {
    exit(0);
}
$id = intValue($job['id']);
$mode = getenv('STREAM_DEMO');
if ($mode === 'complete' || $mode === 'broken') {
    runDemoStream($db, $id, intValue($job['chat_id']), $mode);
    exit(0);
}
$stream = new TextStream();
$curl = curl_init('https://api.openai.com/v1/chat/completions');
if ($curl === false) {
    throw new RuntimeException('HTTP init');
}
curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer '.envRequired('OPENAI_API_KEY')],
    CURLOPT_POSTFIELDS => json_encode(['model' => envRequired('OPENAI_MODEL'), 'stream' => true, 'max_completion_tokens' => 1500,
        'messages' => [['role' => 'system', 'content' => 'Отвечай обычным текстом, кратко. Не более 1500 символов.'],
            ['role' => 'user', 'content' => stringValue($job['prompt'])]]], JSON_THROW_ON_ERROR),
    CURLOPT_WRITEFUNCTION => function (CurlHandle $handle, string $chunk) use ($stream): int {
        try {
            $stream->feed($chunk);
            return strlen($chunk);
        } catch (Throwable) {
            $stream->failed = true;
            return 0;
        }
    }]);
$multi = curl_multi_init();
curl_multi_add_handle($multi, $curl);
$nextDraft = 0.0;
$saved = '';
$previewEnabled = true;
$kind = 'failed';
try {
    do {
        if (cancelled($db, $id)) {
            $kind = 'cancelled';
            break;
        }
        $status = curl_multi_exec($multi, $running);
        if ($status !== CURLM_OK || $stream->failed) {
            break;
        }
        if ($stream->text !== $saved) {
            run($db, 'UPDATE generations SET partial=? WHERE id=?', [$stream->text, $id]);
            $saved = $stream->text;
        }
        if ($stream->limit) {
            $kind = 'limit';
            break;
        }
        if ($previewEnabled && microtime(true) >= $nextDraft) {
            $result = sendTelegram('sendMessageDraft', ['chat_id' => intValue($job['chat_id']), 'draft_id' => $id,
                'text' => $stream->text, 'can_stop' => true, 'keep_on_stop' => false], 2);
            $nextDraft = microtime(true) + ($result['state'] === 'retry' ? max(2, $result['retry_after']) : 2);
            if ($result['state'] === 'failed') {
                $previewEnabled = false;
            }
        }
        if (!$running) {
            $info = curl_multi_info_read($multi);
            $kind = is_array($info) && $info['result'] === CURLE_OK
                && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 && $stream->done && $stream->reason === 'stop'
                ? 'complete' : ($stream->reason === 'length' ? 'limit' : 'failed');
            break;
        }
        if (curl_multi_select($multi, 0.2) === -1) {
            usleep(20000);
        }
    } while (true);
} finally {
    // Закрываем поток и при Stop, и при локальном лимите, и при сетевой ошибке.
    curl_multi_remove_handle($multi, $curl);
    unset($multi, $curl);
}
finish($db, $id, $stream->text, $kind);
flock($lock, LOCK_UN);
fclose($lock);
