<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('abuse:scan')->everyMinute()->withoutOverlapping();
Schedule::command('rate-limit:prune')->dailyAt('03:15');
