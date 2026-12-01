<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class Deliverability
{
    /**
     * Demo-accounts gebruiken het gereserveerde domein .invalid (RFC 2606) en
     * krijgen nooit echte mail. PADEL_SEND_ENABLED=false zet alle verzending uit.
     */
    public static function canEmail(User $user): bool
    {
        return config('padel.send_enabled') && ! Str::endsWith(Str::lower($user->email), '.invalid');
    }

    public static function canPush(User $user): bool
    {
        return config('padel.send_enabled') && ! Str::endsWith(Str::lower($user->email), '.invalid');
    }
}
