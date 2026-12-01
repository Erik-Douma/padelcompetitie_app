<?php

use Illuminate\Support\Facades\Schedule;

// Cron roept elke minuut `php artisan schedule:run` aan (zie docs/INSTALLATIE.md).

Schedule::command('padel:notify')
    ->everyMinute()
    ->withoutOverlapping(10);

Schedule::command('padel:prune')->dailyAt('04:15');
