<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\NotificationMessage;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Schrijft meldingen naar de outbox. Verzending gebeurt later door
 * `padel:send-notifications`, dat per lid en wedstrijd bundelt en vlak vóór
 * verzending opnieuw controleert of de melding nog klopt.
 */
class Notifier
{
    public const SELECTED = 'selected';

    public const DESELECTED = 'deselected';

    public const TASK_OPEN = 'task_open';

    public const FIXTURE_CHANGED = 'fixture_changed';

    public const FIXTURE_CANCELLED = 'fixture_cancelled';

    public const FIXTURE_REINSTATED = 'fixture_reinstated';

    public const WITHDRAWAL_REQUESTED = 'withdrawal_requested';

    public const WITHDRAWAL_HANDLED = 'withdrawal_handled';

    public const REMINDER_AVAILABILITY = 'reminder_availability';

    public const REMINDER_TASK = 'reminder_task';

    /**
     * Elkaar opheffende meldingen: is de ene nog niet verstuurd, dan vervallen
     * beide (bijv. geselecteerd en direct weer niet geselecteerd).
     */
    private const OPPOSITES = [
        self::SELECTED => self::DESELECTED,
        self::DESELECTED => self::SELECTED,
        self::FIXTURE_CANCELLED => self::FIXTURE_REINSTATED,
        self::FIXTURE_REINSTATED => self::FIXTURE_CANCELLED,
    ];

    /**
     * @param  User|iterable<User>  $users
     */
    public function notify(User|iterable $users, ?Fixture $fixture, string $kind, string $line, ?int $subjectId = null): void
    {
        $users = $users instanceof User ? collect([$users]) : Collection::wrap($users);
        $availableAt = now()->addMinutes(config('padel.notifications.bundle_delay_minutes'));

        foreach ($users as $user) {
            if (! $user->is_active) {
                continue;
            }

            $base = NotificationMessage::query()
                ->where('user_id', $user->id)
                ->where('fixture_id', $fixture?->id)
                ->where('status', 'pending');

            if ($opposite = self::OPPOSITES[$kind] ?? null) {
                $cancelled = (clone $base)->where('kind', $opposite)
                    ->update(['status' => 'cancelled', 'cancel_reason' => 'opgeheven']);
                if ($cancelled > 0) {
                    continue;
                }
            }

            // Dezelfde soort melding staat al klaar: alleen de tekst bijwerken.
            $existing = (clone $base)->where('kind', $kind)->where('subject_id', $subjectId)->first();
            if ($existing) {
                $existing->update(['line' => $line, 'available_at' => $availableAt]);

                continue;
            }

            NotificationMessage::create([
                'user_id' => $user->id,
                'fixture_id' => $fixture?->id,
                'kind' => $kind,
                'subject_id' => $subjectId,
                'line' => $line,
                'status' => 'pending',
                'available_at' => $availableAt,
            ]);
        }
    }

    /** Herinnering; dedupe_key garandeert hooguit één rij, ook bij herhaalde runs. */
    public function remind(User $user, Fixture $fixture, string $kind, string $line, string $dedupeKey): bool
    {
        return NotificationMessage::query()->insertOrIgnore([
            'user_id' => $user->id,
            'fixture_id' => $fixture->id,
            'kind' => $kind,
            'line' => $line,
            'dedupe_key' => $dedupeKey,
            'status' => 'pending',
            'available_at' => now(),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;
    }

    public function cancelPending(Fixture $fixture, array $kinds, string $reason, ?User $user = null): void
    {
        NotificationMessage::query()
            ->where('fixture_id', $fixture->id)
            ->where('status', 'pending')
            ->whereIn('kind', $kinds)
            ->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
    }
}
