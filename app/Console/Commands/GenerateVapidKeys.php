<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

#[Signature('padel:vapid')]
#[Description('Genereert een VAPID-sleutelpaar voor Web Push (eenmalig, zet de uitvoer in .env)')]
class GenerateVapidKeys extends Command
{
    public function handle(): int
    {
        if (config('padel.vapid.public_key')) {
            $this->warn('Er staan al VAPID-sleutels in .env. Vervangen betekent dat alle leden push opnieuw moeten inschakelen.');
            if (! $this->confirm('Toch een nieuw paar maken?')) {
                return self::SUCCESS;
            }
        }

        $keys = VAPID::createVapidKeys();
        $this->info('Zet deze regels in .env en herlaad PHP-FPM (bewaar de private key geheim):');
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);

        return self::SUCCESS;
    }
}
