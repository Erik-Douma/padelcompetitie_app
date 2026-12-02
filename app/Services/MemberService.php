<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Availability;
use App\Models\Fixture;
use App\Models\FixtureTask;
use App\Models\NotificationMessage;
use App\Models\Selection;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\RuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MemberService
{
    public function __construct(
        private AccountTokens $tokens,
        private AccountMailer $mailer,
        private SelectionService $selection,
        private Audit $audit,
    ) {}

    /** Alleen de aanvoerder voegt leden toe; het lid stelt zelf een wachtwoord in. */
    public function invite(User $captain, array $data): User
    {
        Guards::captain($captain);

        $user = new User([
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => isset($data['phone']) ? trim($data['phone']) ?: null : null,
            'notify_via' => 'email',
        ]);
        $user->role = Role::Member;
        $user->is_active = true;
        $user->save();

        $this->audit->log($captain, 'member.invited', "Lid uitgenodigd: {$user->name} <{$user->email}>");
        $this->sendInvite($captain, $user);

        return $user;
    }

    public function sendInvite(User $captain, User $user): void
    {
        Guards::captain($captain);
        if (! $user->is_active) {
            throw new RuleViolation('Activeer dit lid eerst.');
        }
        $token = $this->tokens->issue($user, AccountTokens::INVITE);
        $this->mailer->invite($user, $token, $captain);
    }

    /**
     * Uitnodiging intrekken: alleen voor wie zijn account nog nooit heeft
     * geactiveerd. Zo iemand heeft geen wedstrijdgegevens, dus het lid wordt
     * echt verwijderd en de uitnodigingslink werkt niet meer. Wie al een
     * account heeft, wordt gedeactiveerd (dan blijft de geschiedenis bewaard).
     */
    public function revokeInvite(User $captain, User $user): void
    {
        Guards::captain($captain);
        if ($user->hasPassword() || $user->role === Role::Captain) {
            throw new RuleViolation("{$user->name} heeft het account al geactiveerd. Gebruik 'Lid deactiveren'.");
        }
        $hasHistory = Availability::query()->where('user_id', $user->id)->exists()
            || Selection::query()->where('user_id', $user->id)->exists()
            || FixtureTask::query()->where('user_id', $user->id)->exists()
            || WithdrawalRequest::query()->where('user_id', $user->id)->exists();
        if ($hasHistory) {
            throw new RuleViolation("{$user->name} staat al bij een wedstrijd. Gebruik 'Lid deactiveren'.");
        }

        DB::transaction(function () use ($captain, $user) {
            // Tokens, meldingen en pushabonnementen verdwijnen via cascade mee.
            $user->delete();
            $this->audit->log($captain, 'member.invite_revoked', "Uitnodiging ingetrokken: {$user->name} <{$user->email}>");
        });
    }

    public function update(User $captain, User $user, array $data): void
    {
        Guards::captain($captain);
        $user->fill([
            'name' => trim($data['name']),
            'email' => Str::lower(trim($data['email'])),
            'phone' => isset($data['phone']) ? trim($data['phone']) ?: null : null,
        ])->save();
        $this->audit->log($captain, 'member.updated', "Lid gewijzigd: {$user->name}");
    }

    /**
     * Vertrekkend lid: account wordt inactief, eerdere wedstrijdgegevens blijven.
     * Selecties en taken voor komende wedstrijden vervallen.
     */
    public function deactivate(User $captain, User $user): void
    {
        Guards::captain($captain);
        if ($user->id === $captain->id) {
            throw new RuleViolation('Je kunt jezelf niet deactiveren. Draag eerst het aanvoerderschap over.');
        }

        DB::transaction(function () use ($captain, $user) {
            $upcoming = Fixture::query()->where('starts_at', '>', now())
                ->whereIn('id', Selection::query()->where('user_id', $user->id)->select('fixture_id'))->get();
            foreach ($upcoming as $fixture) {
                $this->selection->removeFromSelection($fixture, $user);
            }

            WithdrawalRequest::query()->where('user_id', $user->id)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'handled_by' => $captain->id, 'handled_at' => now()]);
            NotificationMessage::query()->where('user_id', $user->id)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'cancel_reason' => 'lid gedeactiveerd']);

            $user->pushSubscriptions()->delete();
            $this->tokens->revokeAll($user);
            $user->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            $this->audit->log($captain, 'member.deactivated', "Lid gedeactiveerd: {$user->name}");
        });
    }

    public function reactivate(User $captain, User $user): void
    {
        Guards::captain($captain);
        if ($user->role === Role::Captain) {
            // Een oud-aanvoerder komt terug als teamlid; er is maar één aanvoerder.
            $user->role = Role::Member;
        }
        $user->forceFill(['is_active' => true, 'deactivated_at' => null])->save();
        $this->audit->log($captain, 'member.reactivated', "Lid opnieuw actief: {$user->name}");
    }

    public function transferCaptaincy(User $captain, User $newCaptain): void
    {
        Guards::captain($captain);
        if (! $newCaptain->is_active || ! $newCaptain->hasPassword() || $newCaptain->id === $captain->id) {
            throw new RuleViolation('Kies een actief teamlid dat zijn account al heeft geactiveerd.');
        }

        DB::transaction(function () use ($captain, $newCaptain) {
            // Eerst degraderen: de database staat maar één actieve aanvoerder toe.
            $captain->forceFill(['role' => Role::Member])->save();
            $newCaptain->forceFill(['role' => Role::Captain])->save();
            $this->audit->log($captain, 'member.captaincy', "Aanvoerderschap overgedragen aan {$newCaptain->name}");
        });
    }
}
