<?php

namespace App\Services;

use App\Mail\AccountLinkMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Noodzakelijke accountmails (uitnodiging, wachtwoordherstel). Deze gaan
 * altijd per e-mail, los van de meldingsvoorkeur van het lid.
 */
class AccountMailer
{
    public function invite(User $user, string $token, User $captain): void
    {
        $this->send($user, new AccountLinkMail(
            user: $user,
            subjectLine: 'Uitnodiging voor '.config('padel.app_name'),
            intro: "{$captain->name} heeft je toegevoegd aan het padelteam. Stel via de knop hieronder je wachtwoord in; daarna kun je inloggen met dit e-mailadres.",
            buttonLabel: 'Wachtwoord instellen',
            url: route('password.setup', $token),
            validity: 'Deze link is '.config('padel.tokens.invite_hours').' uur geldig en werkt één keer.',
        ));
    }

    public function reset(User $user, string $token): void
    {
        $this->send($user, new AccountLinkMail(
            user: $user,
            subjectLine: 'Nieuw wachtwoord instellen',
            intro: 'Je hebt gevraagd om een nieuw wachtwoord. Heb je dit niet gedaan, dan kun je deze mail negeren.',
            buttonLabel: 'Nieuw wachtwoord instellen',
            url: route('password.setup', $token),
            validity: 'Deze link is '.config('padel.tokens.reset_minutes').' minuten geldig en werkt één keer.',
        ));
    }

    private function send(User $user, AccountLinkMail $mail): void
    {
        if (! Deliverability::canEmail($user)) {
            return;
        }
        Mail::to($user->email, $user->name)->send($mail);
    }
}
