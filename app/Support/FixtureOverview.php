<?php

namespace App\Support;

use App\Enums\AvailabilityStatus;
use App\Models\Availability;
use App\Models\Fixture;
use App\Models\FixtureTask;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Collection;

/**
 * Leesmodel voor één wedstrijd: wie heeft gereageerd, wie speelt, welke taak
 * is open en wat moet er nog geregeld worden.
 */
class FixtureOverview
{
    /** @var Collection<int, User> actieve teamleden */
    public Collection $members;

    /** @var Collection<int, Availability> per user_id */
    private Collection $availability;

    /** @var Collection<int, User> */
    public Collection $selected;

    public ?FixtureTask $task;

    /** @var Collection<int, WithdrawalRequest> */
    public Collection $pendingWithdrawals;

    public function __construct(public Fixture $fixture, Collection $activeMembers)
    {
        $fixture->loadMissing(['availabilities', 'selections.user', 'tasks.user', 'withdrawalRequests.user', 'competition']);

        $this->members = $activeMembers;
        $this->availability = $fixture->availabilities->keyBy('user_id');
        $this->selected = $fixture->selections->pluck('user')->filter()->sortBy('name')->values();
        $this->task = $fixture->tasks->firstWhere('type', $fixture->taskType());
        $this->pendingWithdrawals = $fixture->withdrawalRequests
            ->filter(fn (WithdrawalRequest $r) => $r->status->value === 'pending')->values();
    }

    public static function for(Fixture $fixture): self
    {
        return new self($fixture, User::query()->active()->ordered()->get());
    }

    public function availabilityOf(User $user): ?Availability
    {
        return $this->availability->get($user->id);
    }

    /** Huidig (niet-verouderd) antwoord, of null = nog niet (opnieuw) gereageerd. */
    public function currentStatusOf(User $user): ?AvailabilityStatus
    {
        $a = $this->availabilityOf($user);

        return $a && ! $a->isStale($this->fixture) ? $a->status : null;
    }

    public function isStale(User $user): bool
    {
        $a = $this->availabilityOf($user);

        return $a !== null && $a->isStale($this->fixture);
    }

    public function isSelected(User $user): bool
    {
        return $this->selected->contains('id', $user->id);
    }

    public function pendingWithdrawalOf(User $user): ?WithdrawalRequest
    {
        return $this->pendingWithdrawals->firstWhere('user_id', $user->id);
    }

    /** @return Collection<int, User> */
    public function membersWithStatus(?AvailabilityStatus $status): Collection
    {
        return $this->members->filter(fn (User $u) => $this->currentStatusOf($u) === $status)->values();
    }

    public function notRespondedCount(): int
    {
        return $this->membersWithStatus(null)->count();
    }

    public function selectedCount(): int
    {
        return $this->selected->count();
    }

    public function teamSize(): int
    {
        return (int) config('padel.team_size');
    }

    public function isSelectionComplete(): bool
    {
        return $this->selectedCount() === $this->teamSize();
    }

    public function selectionNeedsReconfirm(): bool
    {
        return $this->selectedCount() > 0
            && $this->fixture->selection_confirmed_version < $this->fixture->schedule_version;
    }

    public function isTaskOpen(): bool
    {
        return $this->task === null;
    }

    public function isTaskStale(): bool
    {
        return $this->task !== null && $this->task->isStale($this->fixture);
    }

    /** Geselecteerde spelers die hun beschikbaarheid na een datumwijziging nog moeten bevestigen. */
    public function selectedNeedingReconfirm(): Collection
    {
        return $this->selected->filter(fn (User $u) => $this->currentStatusOf($u) !== AvailabilityStatus::Available)->values();
    }

    /**
     * Wat er nog geregeld moet worden, als lijst van [toon, tekst].
     *
     * @return list<array{0: string, 1: string}>
     */
    public function todos(): array
    {
        if ($this->fixture->isCancelled() || $this->fixture->isPast()) {
            return [];
        }

        $todos = [];
        $type = $this->fixture->taskType();

        if ($this->pendingWithdrawals->isNotEmpty()) {
            $n = $this->pendingWithdrawals->count();
            $todos[] = ['danger', $n === 1 ? 'Afmelding wacht op verwerking' : "{$n} afmeldingen wachten op verwerking"];
        }

        if ($this->fixture->schedule_version > 1) {
            $stale = $this->members->filter(fn (User $u) => $this->isStale($u))->count();
            if ($stale > 0) {
                $todos[] = ['warn', "Datum gewijzigd: {$stale} ".($stale === 1 ? 'speler moet' : 'spelers moeten').' opnieuw bevestigen'];
            }
        }

        $open = $this->members->filter(fn (User $u) => $this->availabilityOf($u) === null)->count();
        if ($open > 0) {
            $todos[] = ['warn', "Nog {$open} ".($open === 1 ? 'reactie' : 'reacties').' nodig'];
        }

        if (! $this->isSelectionComplete()) {
            $todos[] = ['warn', "{$this->selectedCount()} van {$this->teamSize()} spelers geselecteerd"];
        } elseif ($this->selectionNeedsReconfirm()) {
            $todos[] = ['warn', 'Selectie moet opnieuw bevestigd worden'];
        }

        if ($this->isTaskOpen()) {
            $todos[] = ['warn', $type->openLabel()];
        } elseif ($this->isTaskStale()) {
            $todos[] = ['warn', $type->label().': opnieuw bevestigen na datumwijziging'];
        }

        foreach ($this->fixture->missingPracticalInfo() as $missing) {
            $todos[] = ['warn', "{$missing} nog niet bekend"];
        }

        return $todos;
    }

    /** Volledig geregeld: niets meer te doen. */
    public function isSettled(): bool
    {
        return ! $this->fixture->isCancelled() && $this->todos() === [];
    }

    public function statusLabel(): array
    {
        if ($this->fixture->isCancelled()) {
            return ['danger', 'Afgelast'];
        }
        if ($this->fixture->isPast()) {
            return ['muted', 'Gespeeld'];
        }
        if ($this->pendingWithdrawals->isNotEmpty()) {
            return ['danger', 'Afmelding openstaand'];
        }
        if ($this->fixture->schedule_version > 1 && ($this->selectionNeedsReconfirm() || $this->members->contains(fn ($u) => $this->isStale($u)))) {
            return ['warn', 'Verplaatst – opnieuw bevestigen'];
        }

        return $this->isSettled() ? ['ok', 'Geregeld'] : ['warn', 'Nog te regelen'];
    }
}
