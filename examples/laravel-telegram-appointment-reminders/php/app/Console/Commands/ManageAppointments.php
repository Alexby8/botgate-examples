<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Appointments;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;

final class ManageAppointments extends Command
{
    protected $signature = 'appointments:manage {action} {ref?} {chat?} {starts?}';
    protected $description = 'Save, move, cancel or send demo appointment reminders';

    public function handle(Appointments $appointments): int
    {
        $action = $this->argument('action');
        if ($action === 'remind') {
            $appointments->sendDue(time());
            return self::SUCCESS;
        }
        $ref = $this->argument('ref');
        if (!is_string($ref) || !preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $ref)) {
            $this->error('Укажите номер записи.');
            return self::INVALID;
        }
        try {
            if ($action === 'cancel') {
                $appointments->cancel($ref);
                $this->info('Активная запись '.$ref.' отменена, если существовала.');
                return self::SUCCESS;
            }
            $chat = filter_var($this->argument('chat'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            $starts = $this->argument('starts');
            if ($action !== 'save' || $chat === false || !is_string($starts)) {
                $this->error('Используйте save REF CHAT_ID YYYY-MM-DDTHH:MM+03:00 или cancel REF.');
                return self::INVALID;
            }
            $appointments->save($ref, $chat, $starts, time());
            $this->info('Запись сохранена: '.$ref);
            return self::SUCCESS;
        } catch (DomainException) {
            $this->error('Укажите будущую дату с явным смещением UTC.');
            return self::INVALID;
        } catch (LockTimeoutException) {
            $this->error('Запись обрабатывается. Повторите команду.');
            return self::FAILURE;
        }
    }
}
