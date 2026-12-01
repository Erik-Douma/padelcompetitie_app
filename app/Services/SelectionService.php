<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Models\Availability;
use App\Models\Fixture;
use App\Models\FixtureTask;
use App\Models\Selection;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class SelectionService
{
    public function __construct(
        private Notifier $notifier,
        private TaskService $tasks,
        private Audit $audit,
    ) {}

    /**
     * Legt de selectie vast (0 t/m 4 spelers). Opslaan door de aanvoerder
     * bevestigt de selectie meteen voor de huidige datum.
     *
     * @param  list<int>  $userIds
     */
    public function setSelection(User $captain, Fixture $fixture, array $userIds): void
    {
        Guards::captain($captain);
        $userIds = array_values(array_unique(array_map('intval', $userIds)));
        $max = (int) config('padel.team_size');

        if (count($userIds) > $max) {
            throw new RuleViolation("Je kunt maximaal {$max} spelers selecteren.");
        }

        try {
            DB::transaction(function () use ($captain, $fixture, $userIds) {
                $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
                Guards::fixtureOpen($fixture);

                $current = Selection::query()->where('fixture_id', $fixture->id)->pluck('user_id')->all();
                $toAdd = array_values(array_diff($userIds, $current));
                $toRemove = array_values(array_diff($current, $userIds));

                $this->assertSelectable($fixture, $toAdd);

                $removedUsers = User::query()->whereIn('id', $toRemove)->get();
                foreach ($removedUsers as $user) {
                    $this->removeFromSelection($fixture, $user);
                }

                $addedUsers = User::query()->whereIn('id', $toAdd)->get();
                foreach ($addedUsers as $user) {
                    Selection::create(['fixture_id' => $fixture->id, 'user_id' => $user->id, 'selected_by' => $captain->id]);
                }

                $fixture->forceFill(['selection_confirmed_version' => $fixture->schedule_version])->save();

                $isReplacement = $removedUsers->isNotEmpty()
                    || WithdrawalRequest::query()->where('fixture_id', $fixture->id)->where('status', 'processed')->exists();

                foreach ($addedUsers as $user) {
                    $this->notifier->notify($user, $fixture, Notifier::SELECTED, $isReplacement
                        ? 'Je bent als vervanger geselecteerd om te spelen.'
                        : 'Je bent geselecteerd om te spelen.');
                }
                foreach ($removedUsers as $user) {
                    $this->notifier->notify($user, $fixture, Notifier::DESELECTED, 'Je staat niet meer in de selectie voor deze wedstrijd.');
                }

                if ($addedUsers->isNotEmpty() || $removedUsers->isNotEmpty()) {
                    $this->audit->log($captain, 'selection.updated', sprintf(
                        'Selectie %s: %s',
                        $fixture->title().' '.$fixture->shortDateLabel(),
                        trim(($addedUsers->isNotEmpty() ? '+ '.$addedUsers->pluck('name')->join(', ').' ' : '')
                            .($removedUsers->isNotEmpty() ? '− '.$removedUsers->pluck('name')->join(', ') : '')),
                    ), $fixture);
                }
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'selection_full')) {
                throw new RuleViolation("Je kunt maximaal {$max} spelers selecteren.");
            }
            throw $e;
        }
    }

    /** Na een datumwijziging: aanvoerder bevestigt de bestaande selectie. */
    public function confirm(User $captain, Fixture $fixture): void
    {
        Guards::captain($captain);
        Guards::fixtureOpen($fixture);
        $fixture->forceFill(['selection_confirmed_version' => $fixture->schedule_version])->save();
        $this->audit->log($captain, 'selection.confirmed', 'Selectie bevestigd na wijziging: '.$fixture->title(), $fixture);
    }

    /**
     * Haalt een speler uit de selectie en geeft diens taak vrij.
     * Moet binnen een transactie worden aangeroepen.
     */
    public function removeFromSelection(Fixture $fixture, User $user): void
    {
        $task = FixtureTask::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->first();

        // De databasetrigger ruimt de taak ook op; hier expliciet zodat we kunnen melden.
        FixtureTask::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->delete();
        Selection::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->delete();
        $this->notifier->cancelPending($fixture, [Notifier::TASK_OPEN, Notifier::REMINDER_TASK], 'niet meer geselecteerd', $user);

        if ($task) {
            $this->tasks->announceOpen($fixture, $task->type, except: $user);
        }
    }

    /** @param list<int> $userIds */
    private function assertSelectable(Fixture $fixture, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }

        $users = User::query()->whereIn('id', $userIds)->get()->keyBy('id');
        $availability = Availability::query()->where('fixture_id', $fixture->id)
            ->whereIn('user_id', $userIds)->get()->keyBy('user_id');

        foreach ($userIds as $id) {
            $user = $users->get($id);
            if (! $user || ! $user->is_active) {
                throw new RuleViolation('Alleen actieve teamleden kunnen worden geselecteerd.');
            }
            $a = $availability->get($id);
            if (! $a || $a->isStale($fixture) || $a->status !== AvailabilityStatus::Available) {
                throw new RuleViolation("{$user->name} heeft zich (nog) niet beschikbaar gemeld voor deze datum.");
            }
        }
    }
}
