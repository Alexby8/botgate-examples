<?php
use App\GuideBots\BotWebhook;
use Illuminate\Support\Facades\Route;
Route::post('/telegram/{key}',BotWebhook::class)->where('key','[a-f0-9]{32}');
