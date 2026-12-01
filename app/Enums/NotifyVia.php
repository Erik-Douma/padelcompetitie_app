<?php

namespace App\Enums;

enum NotifyVia: string
{
    case Email = 'email';
    case Push = 'push';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Alleen e-mail',
            self::Push => 'Alleen pushmeldingen',
            self::Both => 'E-mail én pushmeldingen',
        };
    }

    public function wantsEmail(): bool
    {
        return $this !== self::Push;
    }

    public function wantsPush(): bool
    {
        return $this !== self::Email;
    }
}
