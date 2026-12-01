<?php

namespace App\Console\Commands;

use App\Services\NotificationDispatcher;
use App\Services\ReminderPlanner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('padel:notify {--only-plan : Alleen herinneringen inplannen, niets versturen}')]
#[Description('Plant herinneringen in en verstuurt openstaande meldingen (draait elke minuut via de scheduler)')]
class SendNotifications extends Command
{
    public function handle(ReminderPlanner $planner, NotificationDispatcher $dispatcher): int
    {
        $planned = $planner->run();
        $this->line("Herinneringen ingepland: {$planned}");

        if (! $this->option('only-plan')) {
            $stats = $dispatcher->run();
            $this->line("Verstuurd: {$stats['sent']}, vervallen: {$stats['cancelled']}, definitief mislukt: {$stats['failed']}");
        }

        return self::SUCCESS;
    }
}
