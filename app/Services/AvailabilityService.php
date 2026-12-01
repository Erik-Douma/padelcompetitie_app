<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\Availability;
use App\Models\Fixture;
use App\Models\Selection;
use App\Models\User;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

class AvailabilityService
{
    public function set(User $user, Fixture $fixture, AvailabilityStatus $status): Availability
    {
        Guards::active($user);

        return DB::transaction(function () use ($user, $fixture, $status) {
            $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
            Guards::fixtureOpen($fixture);

            $isSelected = Selection::query()
                ->where('fixture_id', $fixture->id)->where('user_id', $user->id)->exists();

            // Een geselecteerde speler meldt zich alleen af via de aanvoerder.
            if ($isSelected && $status !== AvailabilityStatus::Available) {
                throw new RuleViolation('Je bent geselecteerd. Gebruik "Afmelding doorgeven"; de aanvoerder verwerkt je afmelding.');
            }

            return Availability::query()->updateOrCreate(
                ['fixture_id' => $fixture->id, 'user_id' => $user->id],
                ['status' => $status, 'confirmed_version' => $fixture->schedule_version],
            );
        });
    }
}
