<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendBroadcastRecipient;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class BroadcastCampaigns
{
    public function botId(): string
    {
        $id = config('broadcast-demo.bot_id');
        if (!is_string($id) || $id === '') {
            throw new RuntimeException('Set BROADCAST_BOT_ID');
        }
        return $id;
    }

    public function draft(string $text): int
    {
        if (trim($text) === '' || strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) > 6000) {
            throw new DomainException('Введите текст длиной до 3000 кодовых единиц.');
        }
        return (int) DB::table('broadcast_campaigns')->insertGetId(['bot_id'=>$this->botId(),'text'=>$text,'status'=>'draft']);
    }

    public function change(int $id, string $action): void
    {
        $bot = $this->botId();
        [$before,$after] = match ($action) {
            'start' => ['draft','running'],
            'pause' => ['running','paused'],
            'resume' => ['paused','running'],
            default => throw new DomainException('Unknown campaign action'),
        };

        Cache::lock('broadcast:'.$bot,60)->block(2,function () use ($bot,$id,$action,$before,$after):void {
            DB::transaction(function () use ($bot,$id,$action,$before,$after):void {
                $campaign = DB::table('broadcast_campaigns')->where('id',$id)->where('bot_id',$bot)->where('status',$before);
                if (!$campaign->exists()) {
                    throw new DomainException('Кампания не найдена или действие недоступно в текущем статусе.');
                }
                if ($action === 'start') {
                    DB::table('broadcast_limits')->insertOrIgnore(['bot_id'=>$bot,'next_send_at'=>now()]);
                    DB::table('broadcast_subscribers')->where('bot_id',$bot)->where('active',true)
                        ->where('reachable',true)->select('id')->chunkById(200, function ($subscribers) use ($id):void {
                            $rows = [];
                            foreach ($subscribers as $subscriber) {
                                $rows[] = ['campaign_id'=>$id,'subscriber_id'=>$subscriber->id,'available_at'=>now()];
                            }
                            DB::table('broadcast_deliveries')->insert($rows);
                        });
                }
                $campaign->update(['status'=>$after]);
            });
        });
    }

    public function subscribe(int $chat, bool $enabled): void
    {
        $bot = $this->botId();
        DB::transaction(function () use ($bot,$chat,$enabled):void {
            $q = DB::table('broadcast_subscribers')->where('bot_id',$bot)->where('chat_id',$chat);
            if ($enabled) {
                DB::table('broadcast_subscribers')->updateOrInsert(['bot_id'=>$bot,'chat_id'=>$chat],
                    ['active'=>true,'reachable'=>true,'consented_at'=>now()]);
                return;
            }
            $q->update(['active'=>false]);
            $sub = $q->first();
            if ($sub !== null) {
                DB::table('broadcast_deliveries')->where('subscriber_id',$sub->id)->where('status','pending')
                    ->update(['status'=>'skipped']);
            }
        });
    }

    public function tick(): void
    {
        $bot = $this->botId();
        $campaigns = DB::table('broadcast_campaigns')->where('bot_id',$bot)->where('status','running');
        $campaignIds = (clone $campaigns)->select('id');
        DB::table('broadcast_deliveries')->whereIn('campaign_id',$campaignIds)->where('status','sending')
            ->where('started_at','<=',now()->subMinutes(2))->update(['status'=>'unknown','last_error'=>'interrupted']);
        $campaigns->whereNotExists(function ($pending):void {
            $pending->from('broadcast_deliveries as d')->whereColumn('d.campaign_id','broadcast_campaigns.id')
                ->whereIn('d.status',['pending','sending']);
        })->update(['status'=>'finished']);

        $id = DB::table('broadcast_deliveries as d')
            ->join('broadcast_campaigns as c','c.id','=','d.campaign_id')
            ->join('broadcast_limits as l','l.bot_id','=','c.bot_id')
            ->where('l.next_send_at','<=',now())->where('c.bot_id',$bot)->where('c.status','running')
            ->where('d.status','pending')->where('d.available_at','<=',now())->orderBy('d.id')->value('d.id');
        if (is_int($id) || is_string($id)) {
            SendBroadcastRecipient::dispatch((int) $id)->onQueue('telegram-broadcast');
        }
    }

    /** @return array{status:string,deliveries:array<string,int>} */
    public function status(int $id): array
    {
        $status = DB::table('broadcast_campaigns')->where('id',$id)->where('bot_id',$this->botId())->value('status');
        if (!is_string($status)) {
            throw new DomainException('Кампания недоступна.');
        }
        $result = [];
        $rows = DB::table('broadcast_deliveries')->where('campaign_id',$id)->selectRaw('status, COUNT(*) AS count')
            ->groupBy('status')->get();
        foreach ($rows as $record) {
            $result[(string) $record->status] = (int) $record->count;
        }
        return ['status'=>$status,'deliveries'=>$result];
    }
}
