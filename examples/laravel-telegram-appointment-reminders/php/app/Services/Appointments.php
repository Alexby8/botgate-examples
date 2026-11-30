<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class Appointments
{
    public function save(string $ref, int $chat, string $when, int $now): void
    {
        $starts = DateTimeImmutable::createFromFormat('!Y-m-d\TH:iP', $when);
        if ($starts === false || $starts->format('Y-m-d\TH:iP') !== $when || $starts->getTimestamp() <= $now) {
            throw new DomainException('Укажите будущую дату с явным смещением, например 2027-01-15T15:00+03:00.');
        }

        Cache::lock('appointment:'.$ref, 30)->block(2, function () use ($ref, $chat, $starts, $when): void {
            DB::transaction(function () use ($ref, $chat, $starts, $when): void {
                $current = DB::table('demo_appointments')->where('ref', $ref)->first();
                if ($current !== null && $current->state === 'active' && (int) $current->chat_id === $chat
                    && (int) $current->starts_at === $starts->getTimestamp() && $current->local_time === $when) {
                    return;
                }
                $version = $current === null ? 1 : (int) $current->version + 1;
                DB::table('demo_appointments')->updateOrInsert(['ref' => $ref], [
                    'chat_id' => $chat, 'starts_at' => $starts->getTimestamp(),
                    'local_time' => $when, 'state' => 'active', 'version' => $version,
                ]);
                DB::table('demo_reminders')->where('ref', $ref)->where('state', 'pending')
                    ->update(['state' => 'cancelled']);
                DB::table('demo_reminders')->insert([
                    'ref' => $ref, 'version' => $version, 'due_at' => $starts->getTimestamp() - 3600,
                ]);
            });
        });
    }

    public function cancel(string $ref): void
    {
        Cache::lock('appointment:'.$ref, 30)->block(2, function () use ($ref): void {
            DB::transaction(function () use ($ref): void {
                DB::table('demo_appointments')->where('ref', $ref)->where('state', 'active')
                    ->update(['state' => 'cancelled', 'version' => DB::raw('version + 1')]);
                DB::table('demo_reminders')->where('ref', $ref)->where('state', 'pending')
                    ->update(['state' => 'cancelled']);
            });
        });
    }

    public function sendDue(int $now): void
    {
        $token = config('services.telegram.token');
        if (!is_string($token) || !preg_match('/^[0-9]+:[a-zA-Z0-9_-]+$/D', $token)) {
            throw new RuntimeException('Configure services.telegram.token');
        }

        $due = DB::table('demo_reminders')->where('state', 'pending')->where('due_at', '<=', $now)
            ->orderBy('due_at')->orderBy('id')->limit(20)->get(['id', 'ref']);
        foreach ($due as $item) {
            try {
                Cache::lock('appointment:'.(string) $item->ref, 30)->block(2, function () use ($item, $token, $now): void {
                    $this->sendOne((int) $item->id, $token, max($now, time()));
                });
            } catch (LockTimeoutException) {
                // A concurrent update holds the lock. The next tick rechecks the appointment.
            }
        }
    }

    private function sendOne(int $id, string $token, int $now): void
    {
        $job = DB::table('demo_reminders')->where('id', $id);
        $item = $job->first();
        if ($item === null || $item->state !== 'pending' || (int) $item->due_at > $now) {
            return;
        }
        $appointment = DB::table('demo_appointments')->where('ref', (string) $item->ref)->first();
        if ($appointment === null || $appointment->state !== 'active'
            || (int) $appointment->version !== (int) $item->version
            || (int) $appointment->starts_at <= $now) {
            $job->update(['state' => 'cancelled']);
            return;
        }

        $attempts = (int) $item->attempts + 1;
        $job->update(['state' => 'sending', 'attempts' => $attempts]);
        try {
            $response = Http::connectTimeout(3)->timeout(5)->post('https://api.telegram.org/bot'.$token.'/sendMessage', [
                'chat_id' => (int) $appointment->chat_id,
                'text' => 'Напоминание о консультации '.$appointment->ref.' на '.$appointment->local_time,
            ]);
        } catch (ConnectionException) {
            $job->update(['state' => 'unknown']);
            return;
        }
        $messageId = $response->json('result.message_id');
        if ($response->successful() && $response->json('ok') === true && is_int($messageId)) {
            $job->update(['state' => 'sent', 'message_id' => $messageId]);
            return;
        }
        if ($response->json('ok') === false && $response->json('error_code') === 429 && $attempts < 5) {
            $delay = $response->json('parameters.retry_after');
            $job->update(['state' => 'pending', 'due_at' => $now + (is_int($delay) ? max(1, $delay) : 60)]);
            return;
        }
        $job->update(['state' => $response->clientError() && $response->json('ok') === false ? 'failed' : 'unknown']);
    }
}
