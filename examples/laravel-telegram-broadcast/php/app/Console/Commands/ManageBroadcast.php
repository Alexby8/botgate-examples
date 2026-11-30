<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BroadcastCampaigns;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;

final class ManageBroadcast extends Command
{
    protected $signature = 'broadcast:control {action} {value?}';
    protected $description = 'Create and operate a small demo broadcast';

    public function handle(BroadcastCampaigns $campaigns): int
    {
        $action = $this->argument('action');
        $value = $this->argument('value');
        try {
            if ($action === 'tick') {
                $campaigns->tick();
                return self::SUCCESS;
            }
            if ($action === 'draft' && is_string($value)) {
                $this->line((string) $campaigns->draft($value));
                return self::SUCCESS;
            }
            $id = filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id === false || !is_string($action)) {
                throw new DomainException('Укажите draft ТЕКСТ или действие и ID кампании.');
            }
            if ($action === 'status') {
                $this->line(json_encode($campaigns->status($id),JSON_THROW_ON_ERROR));
            } else {
                $campaigns->change($id,$action);
            }
            return self::SUCCESS;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        } catch (LockTimeoutException) {
            $this->error('Бот отправляет сообщение. Повторите команду после завершения вызова.');
            return self::FAILURE;
        }
    }
}
