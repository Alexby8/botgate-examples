<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Crypt,DB,Http};

final class AddTenantBot extends Command
{
    protected $signature = 'bots:add {tenant} {label}';
    protected $description = 'Add a bot with an encrypted token';
    public function handle(): int
    {
        $token = $this->secret('Токен тестового бота');
        if (!is_string($token) || !preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D', $token)) {
            return self::FAILURE;
        }
        try {
            $response = Http::timeout(15)->get('https://api.telegram.org/bot'.$token.'/getMe');
        } catch (\Throwable) {
            $this->error('Проверка токена недоступна');
            return self::FAILURE;
        }
        $body = $response->json();
        $result = is_array($body) ? ($body['result'] ?? null) : null;
        if (!$response->successful() || !is_array($result) || !is_int($result['id'] ?? null)) {
            $this->error('Токен не подтверждён');
            return self::FAILURE;
        }
        if (DB::table('tenant_bots')->where('telegram_bot_id', (string)$result['id'])->exists()) {
            $this->error('Этот бот уже добавлен');
            return self::FAILURE;
        }
        $id = DB::table('tenant_bots')->insertGetId(['tenant_id' => $this->argument('tenant'),'label' => $this->argument('label'),
            'public_key' => bin2hex(random_bytes(16)),'telegram_bot_id' => (string)$result['id'],'token_ciphertext' => Crypt::encryptString($token),'enabled' => false]);
        $this->info('Bot ID: '.$id.'. Далее: php artisan bots:webhook '.$id);
        return self::SUCCESS;
    }
}
