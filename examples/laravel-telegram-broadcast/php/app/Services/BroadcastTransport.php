<?php
declare(strict_types=1);
namespace App\Services;

use BotGate\Exception\RateLimitException;
use BotGate\Exception\TelegramException;
use BotGate\Laravel\Facades\BotGate;
use Throwable;

final class BroadcastTransport
{
    /**
     * @return array{status:'sent',message_id:int}|array{status:'limited',delay:int,error:string}|array{status:'failed',error:string,unreachable:bool}|array{status:'unknown',error:string}
     */
    public function send(string $botId, int $chatId, string $text): array
    {
        try {
            $result = BotGate::bot($botId)->call('sendMessage', [
                'chat_id' => $chatId, 'text' => $text,
            ])->result;
            if (!is_array($result) || !is_int($result['message_id'] ?? null)) {
                return ['status' => 'unknown', 'error' => 'unexpected_response'];
            }
            return ['status' => 'sent', 'message_id' => $result['message_id']];
        } catch (RateLimitException $e) {
            return ['status' => 'limited', 'delay' => max(1, $e->retryAfter() ?? 60),
                'error' => 'botgate_429'];
        } catch (TelegramException $e) {
            $code = $e->telegramErrorCode();
            if ($code === 429) {
                return ['status' => 'limited', 'delay' => max(1, $e->retryAfter() ?? 60),
                    'error' => 'telegram_429'];
            }
            if ($code !== null && $code >= 400 && $code < 500) {
                return ['status' => 'failed', 'error' => 'telegram_' . $code,
                    'unreachable' => $code === 403];
            }
            return ['status' => 'unknown', 'error' => 'telegram_uncertain'];
        } catch (Throwable) {
            return ['status' => 'unknown', 'error' => 'transport_or_application'];
        }
    }
}
