<?php
declare(strict_types=1);
namespace App\Jobs;

use App\Services\BroadcastTransport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class SendBroadcastRecipient implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 30;
    public bool $failOnTimeout = true;

    public function __construct(public int $deliveryId) {}

    public function handle(BroadcastTransport $transport): void
    {
        $botId = DB::table('broadcast_deliveries as d')
            ->join('broadcast_campaigns as c', 'c.id', '=', 'd.campaign_id')
            ->where('d.id', $this->deliveryId)->value('c.bot_id');
        if (!is_string($botId)) {
            return;
        }
        $lock = Cache::lock('broadcast:' . $botId, 60);
        if (!$lock->get()) {
            return; // pending останется для следующего прохода планировщика.
        }
        try {
            $item = DB::connection()->transaction(function () use ($botId): ?array {
                $d = DB::table('broadcast_deliveries')->where('id', $this->deliveryId)
                    ->lockForUpdate()->first();
                if (!$d || $d->status !== 'pending' || $d->available_at > now()->toDateTimeString()) {
                    return null;
                }
                $c = DB::table('broadcast_campaigns')->where('id', $d->campaign_id)->first();
                if (!$c || $c->status !== 'running' || !is_string($c->text)) {
                    return null;
                }
                $s = DB::table('broadcast_subscribers')->where('id', $d->subscriber_id)
                    ->lockForUpdate()->first();
                $delivery = DB::table('broadcast_deliveries')->where('id', $d->id);
                if (!$s || $s->bot_id !== $botId || !$s->active || !$s->reachable) {
                    $delivery->update(['status' => 'skipped']);
                    return null;
                }
                $limit = DB::table('broadcast_limits')->where('bot_id', $botId)
                    ->lockForUpdate()->first();
                if (!$limit || $limit->next_send_at > now()->toDateTimeString()) {
                    return null;
                }
                DB::table('broadcast_limits')->where('bot_id', $botId)
                    ->update(['next_send_at' => now()->addSecond()]);
                $delivery->update([
                    'status' => 'sending', 'started_at' => now(), 'attempts' => (int) $d->attempts + 1,
                ]);
                return ['chat_id' => (int) $s->chat_id, 'subscriber_id' => (int) $s->id,
                    'text' => $c->text, 'attempt' => $d->attempts + 1];
            });
            if ($item === null) {
                return;
            }
            $outcome = $transport->send($botId, $item['chat_id'], $item['text']);
            DB::transaction(function () use ($outcome, $item, $botId): void {
                $changes = ['status' => $outcome['status'],
                    'last_error' => $outcome['error'] ?? null];
                if ($outcome['status'] === 'sent') {
                    $changes['message_id'] = $outcome['message_id'];
                }
                if ($outcome['status'] === 'limited') {
                    $next = now()->addSeconds($outcome['delay']);
                    DB::table('broadcast_limits')->where('bot_id', $botId)
                        ->update(['next_send_at' => $next]);
                    $changes['status'] = $item['attempt'] < 5 ? 'pending' : 'failed';
                    $changes['available_at'] = $next;
                }
                if ($outcome['unreachable'] ?? false) {
                    DB::table('broadcast_subscribers')->where('id', $item['subscriber_id'])
                        ->update(['reachable' => false]);
                }
                DB::table('broadcast_deliveries')->where('id', $this->deliveryId)
                    ->where('status', 'sending')->update($changes);
            });
        } finally {
            $lock->release();
        }
    }
}
