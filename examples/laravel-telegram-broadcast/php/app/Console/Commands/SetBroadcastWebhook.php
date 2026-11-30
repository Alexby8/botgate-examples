<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class SetBroadcastWebhook extends Command
{
    protected $signature = 'broadcast:webhook';
    protected $description = 'Register the demo subscription webhook';

    public function handle(): int
    {
        $token = config('broadcast-demo.telegram_token');
        $secret = config('broadcast-demo.secret');
        $url = config('app.url');
        if (!is_string($token) || !preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D',$token)
            || !is_string($secret) || !preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)
            || !is_string($url) || !str_starts_with($url,'https://')) {
            $this->error('Check TELEGRAM_BOT_TOKEN, BROADCAST_WEBHOOK_SECRET and HTTPS APP_URL.');
            return self::FAILURE;
        }
        try {
            $response = Http::connectTimeout(3)->timeout(8)->post('https://api.telegram.org/bot'.$token.'/setWebhook', [
                'url'=>rtrim($url,'/').'/api/broadcast/telegram',
                'secret_token'=>$secret,'max_connections'=>1,'allowed_updates'=>['message'],
            ]);
            if ($response->successful() && $response->json('ok') === true) {
                $this->info('Webhook registered');
                return self::SUCCESS;
            }
        } catch (Throwable) {
            // The URL contains a secret, so only print a fixed error.
        }
        $this->error('Telegram did not confirm registration.');
        return self::FAILURE;
    }
}
