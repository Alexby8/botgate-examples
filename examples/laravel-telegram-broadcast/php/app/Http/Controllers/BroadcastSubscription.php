<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BroadcastCampaigns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BroadcastSubscription
{
    public function __invoke(Request $request, BroadcastCampaigns $campaigns): JsonResponse
    {
        $secret = config('broadcast-demo.secret');
        $actual = $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_unless(is_string($secret) && $secret !== '' && is_string($actual) && hash_equals($secret,$actual),403);
        abort_if(strlen($request->getContent()) > 131072,413);
        $event = $request->json()->all();
        $id = $event['update_id'] ?? null;
        $msg = $event['message'] ?? null;
        if (!is_int($id) || !is_array($msg) || !is_array($msg['chat'] ?? null) || !is_array($msg['from'] ?? null)) {
            return response()->json(['ok'=>true]);
        }
        $chat = $msg['chat']['id'] ?? null;
        $text = $msg['text'] ?? null;
        if (!is_int($chat) || $chat <= 0 || ($msg['chat']['type'] ?? null) !== 'private'
            || ($msg['from']['id'] ?? null) !== $chat || !in_array($text,['/subscribe','/stop'],true)) {
            return response()->json(['ok'=>true]);
        }
        $changed = DB::transaction(function () use ($campaigns,$id,$chat,$text):bool {
            $first = DB::table('broadcast_updates')->insertOrIgnore(['bot_id'=>$campaigns->botId(),'update_id'=>$id]) === 1;
            if ($first) {
                $campaigns->subscribe($chat,$text === '/subscribe');
            }
            return $first;
        });
        return response()->json($changed ? ['method'=>'sendMessage','chat_id'=>$chat,
            'text'=>$text === '/subscribe' ? 'Подписка включена. Отключить: /stop.' : 'Подписка отключена.'] : ['ok'=>true]);
    }
}
