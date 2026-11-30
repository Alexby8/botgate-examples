<?php

declare(strict_types=1);

function runDemoStream(PDO $db, int $id, int $chat, string $mode): void
{
    $stream = new TextStream();
    $chunks = [
        'Начните с одной короткой заявки. ',
        'Сохраните её номер и проверьте, что ответ доходит до клиента. ',
        'После этого добавьте остальные шаги.',
    ];
    if ($mode === 'broken') {
        array_pop($chunks);
    }
    $nextDraftAt = 0.0;
    $showDraft = true;
    foreach ($chunks as $delta) {
        if (cancelled($db, $id)) {
            finish($db, $id, $stream->text, 'cancelled');
            return;
        }
        $event = ['choices'=>[['delta'=>['content'=>$delta]]]];
        $stream->feed('data: '.json_encode($event, JSON_THROW_ON_ERROR)."\n\n");
        run($db, 'UPDATE generations SET partial=? WHERE id=?', [$stream->text, $id]);
        if ($showDraft && microtime(true) >= $nextDraftAt) {
            $reply = sendTelegram('sendMessageDraft', [
                'chat_id'=>$chat, 'draft_id'=>$id, 'text'=>$stream->text,
                'can_stop'=>true, 'keep_on_stop'=>false,
            ], 2);
            $nextDraftAt = microtime(true) + ($reply['state'] === 'retry' ? max(2, $reply['retry_after']) : 2);
            $showDraft = $reply['state'] !== 'failed';
        }
        usleep(2100000);
    }
    if ($mode === 'complete' && str_ends_with($stream->text, $chunks[count($chunks)-1])) {
        $stream->feed('data: {"choices":[{"delta":{},"finish_reason":"stop"}]}'."\n\n".'data: [DONE]'."\n\n");
    }
    finish($db, $id, $stream->text, $stream->done && $stream->reason === 'stop' ? 'complete' : 'failed');
}
