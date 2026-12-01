<?php

namespace App\Services;

use App\Enums\TaskType;
use App\Models\Fixture;
use App\Models\FixtureTask;
use App\Models\Selection;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class TaskService
{
    public function __construct(private Notifier $notifier) {}

    /** 'Ik rijd' / 'Ik regel de hapjes'. Opnieuw claimen door de houder bevestigt of wijzigt de notitie. */
    public function claim(User $user, Fixture $fixture, ?string $note = null): FixtureTask
    {
        Guards::active($user);
        $note = $note !== null ? trim($note) : null;

        try {
            return DB::transaction(function () use ($user, $fixture, $note) {
                $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
                Guards::fixtureOpen($fixture);
                $type = $fixture->taskType();

                if (! Selection::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->exists()) {
                    throw new RuleViolation('Alleen geselecteerde spelers kunnen deze taak op zich nemen.');
                }
                if (WithdrawalRequest::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->where('status', 'pending')->exists()) {
                    throw new RuleViolation('Je hebt een afmelding openstaan; je kunt nu geen taak oppakken.');
                }

                $task = FixtureTask::query()->where('fixture_id', $fixture->id)->where('type', $type)->first();
                if ($task && $task->user_id !== $user->id) {
                    throw new RuleViolation($this->takenMessage($type, $task->user));
                }

                $note = $type === TaskType::Snacks && $note !== '' ? $note : null;

                if ($task) {
                    $task->update(['note' => $note, 'confirmed_version' => $fixture->schedule_version]);

                    return $task;
                }

                // De unieke index (fixture_id, type) beslist bij gelijktijdige aanmeldingen.
                $task = FixtureTask::create([
                    'fixture_id' => $fixture->id,
                    'type' => $type,
                    'user_id' => $user->id,
                    'note' => $note,
                    'confirmed_version' => $fixture->schedule_version,
                ]);

                $this->notifier->cancelPending($fixture, [Notifier::TASK_OPEN, Notifier::REMINDER_TASK], 'taak opgepakt');

                return $task;
            });
        } catch (UniqueConstraintViolationException) {
            $fixture->refresh();
            $holder = FixtureTask::query()->where('fixture_id', $fixture->id)->where('type', $fixture->taskType())->first()?->user;

            throw new RuleViolation($this->takenMessage($fixture->taskType(), $holder));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'task_requires_selection')) {
                throw new RuleViolation('Alleen geselecteerde spelers kunnen deze taak op zich nemen.');
            }
            throw $e;
        }
    }

    /** Eigen taak teruggeven; de taak staat daarna zichtbaar open. */
    public function release(User $user, Fixture $fixture): void
    {
        DB::transaction(function () use ($user, $fixture) {
            $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
            Guards::fixtureOpen($fixture);

            $task = FixtureTask::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->first();
            if (! $task) {
                throw new RuleViolation('Je hebt geen taak voor deze wedstrijd.');
            }
            $task->delete();

            $this->announceOpen($fixture, $task->type, except: $user);
        });
    }

    /** Laat de overige geselecteerde spelers weten dat de taak weer open is. */
    public function announceOpen(Fixture $fixture, TaskType $type, ?User $except = null): void
    {
        if ($fixture->isCancelled() || $fixture->hasStarted()) {
            return;
        }

        $players = User::query()->active()
            ->whereIn('id', Selection::query()->where('fixture_id', $fixture->id)->select('user_id'))
            ->when($except, fn ($q) => $q->where('id', '!=', $except->id))
            ->get();

        $line = $type === TaskType::Driver
            ? 'Er is weer een chauffeur nodig. Kun jij rijden? Tik op "Ik rijd".'
            : 'De hapjes zijn weer niet geregeld. Tik op "Ik regel de hapjes" als jij het oppakt.';

        $this->notifier->notify($players, $fixture, Notifier::TASK_OPEN, $line);
    }

    private function takenMessage(TaskType $type, ?User $holder): string
    {
        $who = $holder?->name ?? 'Iemand anders';

        return $type === TaskType::Driver
            ? "{$who} rijdt al. Er is maar één chauffeur nodig."
            : "{$who} regelt de hapjes al.";
    }
}
