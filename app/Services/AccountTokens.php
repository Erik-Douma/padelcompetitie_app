<?php

namespace App\Services;

use App\Models\AccountToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Eenmalige, tijdelijke links. Alleen de SHA-256-hash wordt bewaard, zodat
 * een uitgelekte database geen bruikbare links bevat.
 */
class AccountTokens
{
    public const INVITE = 'invite';

    public const RESET = 'reset';

    /** Maakt een nieuw token; eerdere ongebruikte tokens van dit type vervallen. */
    public function issue(User $user, string $type): string
    {
        $plain = Str::random(48);
        $expires = $type === self::INVITE
            ? now()->addHours(config('padel.tokens.invite_hours'))
            : now()->addMinutes(config('padel.tokens.reset_minutes'));

        DB::transaction(function () use ($user, $type, $plain, $expires) {
            AccountToken::query()->where('user_id', $user->id)->where('type', $type)->whereNull('used_at')->delete();
            AccountToken::create([
                'user_id' => $user->id,
                'type' => $type,
                'token_hash' => hash('sha256', $plain),
                'expires_at' => $expires,
            ]);
        });

        return $plain;
    }

    public function findValid(string $plain): ?AccountToken
    {
        $token = AccountToken::query()->with('user')->where('token_hash', hash('sha256', $plain))->first();

        if (! $token || $token->used_at || $token->expires_at->isPast() || ! $token->user?->is_active) {
            return null;
        }

        return $token;
    }

    /** Stelt het wachtwoord in en maakt alle openstaande links van dit lid ongeldig. */
    public function consume(AccountToken $token, string $password): User
    {
        return DB::transaction(function () use ($token, $password) {
            $user = $token->user;
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();

            AccountToken::query()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);

            return $user;
        });
    }

    public function revokeAll(User $user): void
    {
        AccountToken::query()->where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
    }
}
