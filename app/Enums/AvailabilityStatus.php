<?php

namespace App\Enums;

enum AvailabilityStatus: string
{
    case Available = 'available';
    case Unavailable = 'unavailable';
    case Maybe = 'maybe';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Beschikbaar',
            self::Unavailable => 'Niet beschikbaar',
            self::Maybe => 'Nog onzeker',
        };
    }

    /** CSS-modifier voor het statuslabel (tekst blijft altijd zichtbaar). */
    public function tone(): string
    {
        return match ($this) {
            self::Available => 'ok',
            self::Unavailable => 'danger',
            self::Maybe => 'warn',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Available => '✓',
            self::Unavailable => '✕',
            self::Maybe => '?',
        };
    }
}
