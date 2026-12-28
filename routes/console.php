<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('campaigns:tick')->everyMinute()->withoutOverlapping(10);
Schedule::command('system:monitor')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('system:prune')->dailyAt('03:30');
