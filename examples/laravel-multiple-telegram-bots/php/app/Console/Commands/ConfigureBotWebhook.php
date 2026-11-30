<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\GuideBots\BotRecord;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt,DB,Http};

final class ConfigureBotWebhook extends Command
{
    protected $signature = 'bots:webhook {id}';
    protected $description = 'Configure direct Telegram webhook';
    public function handle(): int
    {
        $bot = BotRecord::find(BotRecord::idValue($this->argument('id')));
        $base = config('app.url');
        if (!is_string($base)) {
            throw new \RuntimeException('APP_URL missing');
        }$base = rtrim($base, '/');
        if (!str_starts_with($base, 'https://')) {
            $this->error('APP_URL должен использовать HTTPS');
            return self::FAILURE;
        }
        $secret = bin2hex(random_bytes(32));
        DB::table('tenant_bots')->where('id', $bot->id)->update(['enabled' => true,'webhook_hash' => hash('sha256', $secret)]);
        try {
            $r = Http::timeout(15)->post('https://api.telegram.org/bot'.Crypt::decryptString($bot->ciphertext).'/setWebhook', [
                'url' => $base.'/api/telegram/'.$bot->key,'secret_token' => $secret,'allowed_updates' => ['message']
            ]);
            $ok = $r->successful() && $r->json('ok') === true;
        } catch (\Throwable) {
            $ok = false;
        }
        if (!$ok) {
            DB::table('tenant_bots')->where('id', $bot->id)->update(['enabled' => false]);
            $this->error('Настройка не подтверждена; бот приостановлен. Повторите команду после диагностики.');
            return self::FAILURE;
        }
        $this->info('Webhook configured for bot '.$bot->id);
        return self::SUCCESS;
    }
}
