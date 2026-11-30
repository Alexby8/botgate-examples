<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('appointments:manage remind')->everyMinute()->withoutOverlapping(2);
