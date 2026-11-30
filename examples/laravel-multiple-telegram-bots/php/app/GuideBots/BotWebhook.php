<?php

declare(strict_types=1);

namespace App\GuideBots;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final class BotWebhook
{
    public function __invoke(Request $request, string $key): Response
    {
        $id = DB::table('tenant_bots')->where('public_key', $key)->value('id');
        abort_if($id === null, 404);
        $bot = BotRecord::find(BotRecord::idValue($id));
        $secret = $request->header('X-Telegram-Bot-Api-Secret-Token', '');
        abort_unless($bot->enabled && $bot->webhookHash !== null && is_string($secret) && hash_equals($bot->webhookHash, hash('sha256', $secret)), 403);
        $raw = $request->getContent();
        abort_if(strlen($raw) > 131072, 413);
        try {
            $update = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(400);
        }
        if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
            abort(400);
        }
        DB::table('bot_inbox')->insertOrIgnore(['bot_id' => $bot->id,'update_id' => $update['update_id'],'payload' => $raw,'state' => 'pending']);
        $inbox = DB::table('bot_inbox')->where('bot_id', $bot->id)->where('update_id', $update['update_id'])->value('id');
        try {
            ProcessBotUpdate::dispatch($bot->id, BotRecord::idValue($inbox))->onQueue($bot->queue('in'));
        } catch (\Throwable) {
            logger()->warning('Bot dispatch deferred', ['bot_id' => $bot->id,'inbox_id' => $inbox]);
        }
        return response('',200); // Событие сохранено; scheduler восстановит dispatch.
    }
}
