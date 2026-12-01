<?php

namespace App\Console\Commands;

use App\Models\AccountToken;
use App\Models\NotificationMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('padel:prune')]
#[Description('Ruimt verlopen links en oude, afgehandelde meldingen op')]
class Prune extends Command
{
    public function handle(): int
    {
        $tokens = AccountToken::query()
            ->where(fn ($q) => $q->whereNotNull('used_at')->orWhere('expires_at', '<', now()))
            ->where('updated_at', '<', now()->subDays(7))
            ->delete();

        $messages = NotificationMessage::query()
            ->whereIn('status', ['sent', 'cancelled', 'failed'])
            ->where('updated_at', '<', now()->subDays(90))
            ->delete();

        $this->line("Opgeruimd: {$tokens} links, {$messages} meldingen.");

        return self::SUCCESS;
    }
}
