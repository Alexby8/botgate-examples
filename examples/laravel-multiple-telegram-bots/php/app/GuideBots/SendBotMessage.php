<?php

declare(strict_types=1);

namespace App\GuideBots;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class SendBotMessage implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 30;
    public function __construct(public readonly int $botId, public readonly int $outboxId)
    {
    }
    public function handle(BotTransport $transport): void
    {
        $bot = BotRecord::find($this->botId);
        $payload = DB::transaction(function () use ($bot): ?array {
            $q = DB::table('bot_outbox')->where('bot_id', $bot->id)->where('id', $this->outboxId);
            $row = $q->lockForUpdate()->first();
            if ($row === null || !in_array($row->state, ['pending','retry'], true) || ($row->next_attempt_at !== null && now()->lt($row->next_attempt_at))) {
                return null;
            }
            if (!$bot->enabled) {
                $q->update(['state' => 'paused']);
                return null;
            }
            if ((int)$row->attempts >= 5) {
                $q->update(['state' => 'failed']);
                return null;
            }
            $payload = json_decode((string)$row->payload, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new \RuntimeException('Invalid stored payload');
            }
            $q->update(['state' => 'sending','attempts' => (int)$row->attempts + 1]);
            return $payload;
        });
        if ($payload === null) {
            return;
        }
        if (!is_array($payload)) {
            throw new \RuntimeException('Invalid payload');
        }
        $object = [];
        foreach ($payload as $key => $value) {
            if (!is_string($key)) {
                throw new \RuntimeException('Invalid payload key');
            }$object[$key] = $value;
        }
        $r = $transport->send($bot, $object);
        DB::table('bot_outbox')->where('bot_id', $bot->id)->where('id', $this->outboxId)->update([
            'state' => $r['state'],'next_attempt_at' => now()->addSeconds($r['delay']),'message_id' => $r['message_id'],'error_code' => $r['error_code']
        ]);
        // retry подхватит scheduler; sending после аварии разбирается вручную.
    }
}
