<?php

namespace App\Services;

use App\Models\Availability;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Selection;
use App\Models\User;
use App\Support\RuleViolation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FixtureService
{
    public function __construct(private Notifier $notifier, private Audit $audit) {}

    public function create(User $captain, Competition $competition, array $data): Fixture
    {
        Guards::captain($captain);
        if (! $competition->isActive()) {
            throw new RuleViolation('Wedstrijden toevoegen kan alleen in de actieve competitie.');
        }

        $fixture = new Fixture($this->normalize($data));
        $fixture->competition()->associate($competition);
        $fixture->save();

        $this->audit->log($captain, 'fixture.created', "Wedstrijd toegevoegd: {$fixture->title()} op {$fixture->dateLabel()} {$fixture->timeLabel()}", $fixture);

        return $fixture;
    }

    public function update(User $captain, Fixture $fixture, array $data): Fixture
    {
        Guards::captain($captain);
        if (! $fixture->competition->isActive()) {
            throw new RuleViolation('Wedstrijden van een gearchiveerde competitie kunnen niet meer worden gewijzigd.');
        }

        return DB::transaction(function () use ($captain, $fixture, $data) {
            $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
            $before = $fixture->replicate();
            $fixture->fill($this->normalize($data));

            $dateChanged = ! $fixture->starts_at->equalTo($before->starts_at);
            $homeAwayChanged = $fixture->is_home !== $before->is_home;
            $locationChanged = $fixture->isDirty(['venue_club', 'venue_location', 'venue_address']);
            $gatherChanged = $fixture->isDirty(['gather_time', 'gather_place']);

            if ($dateChanged) {
                // Alles wat voor de oude datum is afgesproken moet opnieuw bevestigd.
                $fixture->schedule_version = $before->schedule_version + 1;
                $this->notifier->cancelPending($fixture, [Notifier::REMINDER_AVAILABILITY, Notifier::REMINDER_TASK], 'datum gewijzigd');
            }

            // De databasetrigger verwijdert bij thuis/uit-wissel de taak van het oude type.
            $fixture->save();

            $changes = [];
            if ($dateChanged) {
                $changes[] = sprintf('De datum/tijd is gewijzigd van %s %s naar %s %s. Bevestig je beschikbaarheid opnieuw.',
                    $before->shortDateLabel(), $before->timeLabel(), $fixture->shortDateLabel(), $fixture->timeLabel());
            }
            if ($homeAwayChanged) {
                $changes[] = 'Let op: dit is nu een '.($fixture->is_home ? 'thuiswedstrijd' : 'uitwedstrijd').'.';
            }
            if ($locationChanged) {
                $changes[] = 'Nieuwe locatie: '.collect([$fixture->venue_club, $fixture->venue_location, $fixture->venue_address])->filter()->join(', ').'.';
            }
            if ($gatherChanged && ($fixture->gather_time || $fixture->gather_place)) {
                $changes[] = ($fixture->is_home ? 'Aanwezig' : 'Vertrek').': '.collect([$fixture->gather_time, $fixture->gather_place])->filter()->join(', ').'.';
            }

            if ($changes !== [] && ! $fixture->isCancelled() && ! $fixture->hasStarted()) {
                $this->notifier->notify($this->affectedBy($fixture, all: $dateChanged), $fixture, Notifier::FIXTURE_CHANGED, implode(' ', $changes));
            }

            if ($fixture->wasChanged()) {
                $this->audit->log($captain, 'fixture.updated', "Wedstrijd gewijzigd: {$fixture->title()} ({$fixture->shortDateLabel()})"
                    .($dateChanged ? " – datum was {$before->shortDateLabel()} {$before->timeLabel()}" : ''), $fixture);
            }

            return $fixture;
        });
    }

    public function cancel(User $captain, Fixture $fixture, ?string $reason): void
    {
        Guards::captain($captain);
        Guards::fixtureOpen($fixture);

        $fixture->forceFill(['status' => 'cancelled', 'cancel_reason' => $reason ? trim($reason) : null])->save();
        $this->notifier->cancelPending($fixture, [
            Notifier::REMINDER_AVAILABILITY, Notifier::REMINDER_TASK, Notifier::TASK_OPEN,
            Notifier::SELECTED, Notifier::FIXTURE_CHANGED,
        ], 'afgelast');

        $this->notifier->notify($this->affectedBy($fixture), $fixture, Notifier::FIXTURE_CANCELLED,
            'Deze wedstrijd is afgelast'.($fixture->cancel_reason ? ": {$fixture->cancel_reason}" : '.'));
        $this->audit->log($captain, 'fixture.cancelled', "Wedstrijd afgelast: {$fixture->title()} ({$fixture->shortDateLabel()})", $fixture);
    }

    /** Afgelasting terugdraaien; afspraken moeten opnieuw bevestigd worden. */
    public function reinstate(User $captain, Fixture $fixture): void
    {
        Guards::captain($captain);
        if (! $fixture->isCancelled() || $fixture->hasStarted() || ! $fixture->competition->isActive()) {
            throw new RuleViolation('Deze wedstrijd kan niet meer worden hersteld.');
        }

        $fixture->forceFill([
            'status' => 'scheduled',
            'cancel_reason' => null,
            'schedule_version' => $fixture->schedule_version + 1,
        ])->save();

        $this->notifier->notify($this->affectedBy($fixture, all: true), $fixture, Notifier::FIXTURE_REINSTATED,
            'De afgelasting is ingetrokken: de wedstrijd gaat toch door. Bevestig je beschikbaarheid opnieuw.');
        $this->audit->log($captain, 'fixture.reinstated', "Afgelasting ingetrokken: {$fixture->title()}", $fixture);
    }

    /**
     * Betrokken spelers: de selectie plus wie beschikbaar/onzeker is.
     * Bij een datumwijziging alle actieve leden, want iedereen moet opnieuw reageren.
     */
    private function affectedBy(Fixture $fixture, bool $all = false)
    {
        if ($all) {
            return User::query()->active()->get();
        }

        return User::query()->active()->where(fn ($q) => $q
            ->whereIn('id', Selection::query()->where('fixture_id', $fixture->id)->select('user_id'))
            ->orWhereIn('id', Availability::query()->where('fixture_id', $fixture->id)
                ->whereIn('status', ['available', 'maybe'])->select('user_id')))
            ->get();
    }

    private function normalize(array $data): array
    {
        $data['starts_at'] = Carbon::parse($data['date'].' '.$data['time'], config('app.timezone'));
        $data['is_home'] = (bool) $data['is_home'];
        unset($data['date'], $data['time']);

        foreach (['venue_club', 'venue_location', 'venue_address', 'notes', 'gather_time', 'gather_place', 'knltb_url', 'external_id'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = is_string($data[$key]) && trim($data[$key]) !== '' ? trim($data[$key]) : null;
            }
        }

        return $data;
    }
}
