<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('broadcast:control tick')->everySecond()->withoutOverlapping(2);
