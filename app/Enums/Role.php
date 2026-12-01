<?php

namespace App\Enums;

enum Role: string
{
    case Captain = 'captain';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Captain => 'Aanvoerder',
            self::Member => 'Teamlid',
        };
    }
}
