<?php

declare(strict_types=1);

namespace App\GuideBots;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

final class BotTransport
{
    /**
     * @param array<string,mixed> $payload
     *
     * @return array{state:string,delay:int,message_id:?int,error_code:?int}
     */
    public function send(BotRecord $bot, array $payload): array
    {
        $unknown = ['state' => 'unknown','delay' => 0,'message_id' => null,'error_code' => null];
        try {
            $token = Crypt::decryptString($bot->ciphertext);
            $response = Http::connectTimeout(5)->timeout(20)->post('https://api.telegram.org/bot'.$token.'/sendMessage', $payload);
        } catch (\Throwable) {
            return $unknown;
        }
        if ($response->status() >= 500) {
            return $unknown;
        }
        $body = $response->json();
        if (!is_array($body)) {
            return $unknown;
        }
        $result = $body['result'] ?? null;
        if ($response->successful() && ($body['ok'] ?? false) === true && is_array($result) && is_int($result['message_id'] ?? null)) {
            return ['state' => 'sent','delay' => 0,'message_id' => $result['message_id'],'error_code' => null];
        }
        $code = $body['error_code'] ?? null;
        $p = $body['parameters'] ?? null;
        if (($body['ok'] ?? null) !== false || !is_int($code)) {
            return $unknown;
        }
        if ($code === 429 && is_array($p) && is_int($p['retry_after'] ?? null) && $p['retry_after'] > 0) {
            return ['state' => 'retry','delay' => $p['retry_after'],'message_id' => null,'error_code' => $code];
        }
        return ['state' => $code >= 400 && $code < 500 ? 'failed' : 'unknown','delay' => 0,'message_id' => null,'error_code' => $code];
    }
}
