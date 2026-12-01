<?php

namespace App\Enums;

enum TaskType: string
{
    case Driver = 'driver';
    case Snacks = 'snacks';

    public static function forHome(bool $isHome): self
    {
        return $isHome ? self::Snacks : self::Driver;
    }

    public function label(): string
    {
        return match ($this) {
            self::Driver => 'Chauffeur',
            self::Snacks => 'Hapjes',
        };
    }

    public function claimLabel(): string
    {
        return match ($this) {
            self::Driver => 'Ik rijd',
            self::Snacks => 'Ik regel de hapjes',
        };
    }

    public function openLabel(): string
    {
        return match ($this) {
            self::Driver => 'Chauffeur gezocht',
            self::Snacks => 'Hapjes nog niet geregeld',
        };
    }
}
