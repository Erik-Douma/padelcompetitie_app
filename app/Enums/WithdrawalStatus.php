<?php

namespace App\Enums;

enum WithdrawalStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Wacht op verwerking',
            self::Processed => 'Verwerkt',
            self::Rejected => 'Niet doorgevoerd',
            self::Cancelled => 'Ingetrokken',
        };
    }
}
