<?php

declare(strict_types=1);
use Illuminate\Support\Facades\Schedule;

Schedule::command('course:remind')->everyMinute()->withoutOverlapping();
