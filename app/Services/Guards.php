<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\User;
use App\Support\RuleViolation;

class Guards
{
    /** Spelers mogen alleen iets wijzigen vóór aanvang, bij een niet-afgelaste wedstrijd in de actieve competitie. */
    public static function fixtureOpen(Fixture $fixture): void
    {
        $fixture->loadMissing('competition');

        if (! $fixture->competition->isActive()) {
            throw new RuleViolation('Deze competitie is gearchiveerd; wijzigen kan niet meer.');
        }
        if ($fixture->isCancelled()) {
            throw new RuleViolation('Deze wedstrijd is afgelast.');
        }
        if ($fixture->hasStarted()) {
            throw new RuleViolation('Deze wedstrijd is al begonnen of gespeeld.');
        }
    }

    public static function captain(User $user): void
    {
        if (! $user->isCaptain()) {
            throw new RuleViolation('Alleen de aanvoerder kan dit doen.');
        }
    }

    public static function active(User $user): void
    {
        if (! $user->is_active) {
            throw new RuleViolation('Dit account is niet actief.');
        }
    }
}
