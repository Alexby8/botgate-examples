<?php

declare(strict_types=1);

namespace App\GuideBots;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ProcessBotUpdate implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;
    public int $backoff = 10;
    public function __construct(public readonly int $botId, public readonly int $inboxId)
    {
    }
    public function handle(): void
    {
        $bot = BotRecord::find($this->botId);
        $outbox = DB::transaction(function () use ($bot): ?int {
            $row = DB::table('bot_inbox')->where('bot_id', $bot->id)->where('id', $this->inboxId)->lockForUpdate()->first();
            if ($row === null || $row->state !== 'pending') {
                return null;
            }
            if (!$bot->enabled) {
                DB::table('bot_inbox')->where('id', $row->id)->update(['state' => 'paused']);
                return null;
            }
            $update = json_decode((string)$row->payload, true, 32, JSON_THROW_ON_ERROR);
            $message = is_array($update) ? ($update['message'] ?? null) : null;
            $chat = is_array($message) ? ($message['chat'] ?? null) : null;
            if (!is_array($chat) || ($chat['type'] ?? null) !== 'private' || !is_int($chat['id'] ?? null) || ($message['text'] ?? null) !== '/start') {
                DB::table('bot_inbox')->where('id', $row->id)->update(['state' => 'ignored']);
                return null;
            }
            $chatId = (string)$chat['id'];
            DB::table('bot_chats')->upsert([['bot_id' => $bot->id,'chat_id' => $chatId,'last_seen_at' => now()]], ['bot_id','chat_id'], ['last_seen_at']);
            DB::table('bot_outbox')->insertOrIgnore(['bot_id' => $bot->id,'inbox_id' => $row->id,'payload' => json_encode([
                'chat_id' => $chatId,'text' => 'Здравствуйте! Это бот «'.$bot->label.'». Ваше сообщение принято.'
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),'state' => 'pending']);
            DB::table('bot_inbox')->where('id', $row->id)->update(['state' => 'done']);
            return BotRecord::idValue(DB::table('bot_outbox')->where('bot_id', $bot->id)->where('inbox_id', $row->id)->value('id'));
        });
        if ($outbox !== null) {
            SendBotMessage::dispatch($bot->id, $outbox)->onQueue($bot->queue('out'));
        }
    }
    public function failed(?\Throwable $e): void
    {
        DB::table('bot_inbox')->where('bot_id', $this->botId)->where('id', $this->inboxId)->where('state', 'pending')->update(['state' => 'failed']);
    }
}
