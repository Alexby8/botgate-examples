<?php

use App\Http\Controllers\BroadcastSubscription;
use Illuminate\Support\Facades\Route;

Route::post('/broadcast/telegram', BroadcastSubscription::class);
