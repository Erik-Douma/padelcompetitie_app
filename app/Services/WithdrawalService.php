<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Enums\WithdrawalStatus;
use App\Models\Availability;
use App\Models\Fixture;
use App\Models\Selection;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * Een geselecteerde speler kan zich niet zelf definitief afmelden: hij dient
 * een verzoek in, dat de aanvoerder verwerkt.
 */
class WithdrawalService
{
    public function __construct(
        private Notifier $notifier,
        private SelectionService $selection,
        private Audit $audit,
    ) {}

    public function request(User $user, Fixture $fixture, ?string $reason): WithdrawalRequest
    {
        Guards::active($user);

        $request = DB::transaction(function () use ($user, $fixture, $reason) {
            $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
            Guards::fixtureOpen($fixture);

            if (! Selection::query()->where('fixture_id', $fixture->id)->where('user_id', $user->id)->exists()) {
                throw new RuleViolation('Je bent niet geselecteerd; je kunt gewoon je beschikbaarheid aanpassen.');
            }
            $existing = WithdrawalRequest::query()->where('fixture_id', $fixture->id)
                ->where('user_id', $user->id)->where('status', 'pending')->first();
            if ($existing) {
                return $existing;
            }

            return WithdrawalRequest::create([
                'fixture_id' => $fixture->id,
                'user_id' => $user->id,
                'reason' => $reason ? trim($reason) : null,
                'status' => WithdrawalStatus::Pending,
            ]);
        });

        $captain = User::query()->active()->where('role', 'captain')->first();
        if ($captain && $captain->id !== $user->id) {
            $this->notifier->notify($captain, $fixture, Notifier::WITHDRAWAL_REQUESTED,
                "{$user->name} wil zich afmelden".($request->reason ? ": \"{$request->reason}\"" : '.').' Verwerk de afmelding en kies een vervanger.',
                $request->id);
        }

        return $request;
    }

    /** De speler trekt zijn eigen, nog niet verwerkte verzoek in. */
    public function cancel(User $user, WithdrawalRequest $request): void
    {
        if ($request->user_id !== $user->id || $request->status !== WithdrawalStatus::Pending) {
            throw new RuleViolation('Dit afmeldverzoek kan niet (meer) worden ingetrokken.');
        }
        $request->update(['status' => WithdrawalStatus::Cancelled, 'handled_at' => now()]);
    }

    public function process(User $captain, WithdrawalRequest $request): void
    {
        Guards::captain($captain);

        DB::transaction(function () use ($captain, $request) {
            $request = WithdrawalRequest::query()->with(['fixture.competition', 'user'])->findOrFail($request->id);
            if ($request->status !== WithdrawalStatus::Pending) {
                throw new RuleViolation('Dit afmeldverzoek is al afgehandeld.');
            }
            Guards::fixtureOpen($request->fixture);

            $this->applyWithdrawal($request->fixture, $request->user);
            $request->update(['status' => WithdrawalStatus::Processed, 'handled_by' => $captain->id, 'handled_at' => now()]);

            $this->audit->log($captain, 'withdrawal.processed',
                "Afmelding verwerkt: {$request->user->name} voor {$request->fixture->title()} {$request->fixture->shortDateLabel()}", $request->fixture);
        });

        $this->notifier->notify($request->user, $request->fixture, Notifier::WITHDRAWAL_HANDLED,
            'Je afmelding is verwerkt. Je staat niet meer in de selectie.');
    }

    public function reject(User $captain, WithdrawalRequest $request): void
    {
        Guards::captain($captain);
        if ($request->status !== WithdrawalStatus::Pending) {
            throw new RuleViolation('Dit afmeldverzoek is al afgehandeld.');
        }
        $request->update(['status' => WithdrawalStatus::Rejected, 'handled_by' => $captain->id, 'handled_at' => now()]);
        $this->audit->log($captain, 'withdrawal.rejected', "Afmelding niet doorgevoerd: {$request->user->name}", $request->fixture);

        $this->notifier->notify($request->user, $request->fixture, Notifier::WITHDRAWAL_HANDLED,
            'Je afmelding is (na overleg) niet doorgevoerd: je staat nog in de selectie.');
    }

    /** De aanvoerder verwerkt rechtstreeks een afmelding die hij buiten de app ontving. */
    public function processDirect(User $captain, Fixture $fixture, User $player, ?string $reason = null): WithdrawalRequest
    {
        Guards::captain($captain);

        $request = DB::transaction(function () use ($captain, $fixture, $player, $reason) {
            $fixture = Fixture::query()->with('competition')->findOrFail($fixture->id);
            Guards::fixtureOpen($fixture);

            if (! Selection::query()->where('fixture_id', $fixture->id)->where('user_id', $player->id)->exists()) {
                throw new RuleViolation("{$player->name} staat niet in de selectie.");
            }

            // Een openstaand verzoek van deze speler wordt hiermee afgehandeld.
            $request = WithdrawalRequest::query()->where('fixture_id', $fixture->id)
                ->where('user_id', $player->id)->where('status', 'pending')->first()
                ?? new WithdrawalRequest(['fixture_id' => $fixture->id, 'user_id' => $player->id, 'reason' => $reason]);

            $this->applyWithdrawal($fixture, $player);
            $request->fill(['status' => WithdrawalStatus::Processed, 'handled_by' => $captain->id, 'handled_at' => now()])->save();

            $this->audit->log($captain, 'withdrawal.processed',
                "Afmelding rechtstreeks verwerkt: {$player->name} voor {$fixture->title()} {$fixture->shortDateLabel()}", $fixture);

            return $request;
        });

        if ($player->id !== $captain->id) {
            $this->notifier->notify($player, $fixture, Notifier::WITHDRAWAL_HANDLED,
                'De aanvoerder heeft je afmelding verwerkt. Je staat niet meer in de selectie.');
        }

        return $request;
    }

    /** Speler wordt niet beschikbaar, selectieplek en eventuele taak komen vrij. */
    private function applyWithdrawal(Fixture $fixture, User $player): void
    {
        $this->selection->removeFromSelection($fixture, $player);

        Availability::query()->updateOrCreate(
            ['fixture_id' => $fixture->id, 'user_id' => $player->id],
            ['status' => AvailabilityStatus::Unavailable, 'confirmed_version' => $fixture->schedule_version],
        );

        // Een eerdere 'geselecteerd'-melding die nog niet weg is, is niet meer waar.
        $this->notifier->cancelPending($fixture, [Notifier::SELECTED], 'afgemeld', $player);
    }
}
