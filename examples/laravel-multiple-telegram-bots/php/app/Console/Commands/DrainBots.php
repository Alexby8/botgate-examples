<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\GuideBots\{BotRecord,ProcessBotUpdate,SendBotMessage};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DrainBots extends Command
{
    protected $signature = 'bots:drain';
    protected $description = 'Queue pending bot work';
    public function handle(): int
    {
        $failed = false;
        foreach (DB::table('tenant_bots')->where('enabled', true)->orderBy('id')->cursor() as $row) {
            try {
                $bot = BotRecord::find((int)$row->id);
                foreach (DB::table('bot_inbox')->where('bot_id', $bot->id)->where('state', 'pending')->orderBy('id')->limit(100)->get() as $in) {
                    ProcessBotUpdate::dispatch($bot->id, (int)$in->id)->onQueue($bot->queue('in'));
                }
                foreach (DB::table('bot_outbox')->where('bot_id', $bot->id)->whereIn('state', ['pending','retry'])
                    ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))->orderBy('id')->limit(100)->get() as $out) {
                    SendBotMessage::dispatch($bot->id, (int)$out->id)->onQueue($bot->queue('out'));
                }
            } catch (\Throwable) {
                $failed = true;
                logger()->warning('Bot queue recovery failed', ['bot_id' => $row->id]);
            }
        }
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
