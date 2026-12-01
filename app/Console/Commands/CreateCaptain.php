<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\AccountMailer;
use App\Services\AccountTokens;
use App\Services\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('padel:create-captain {--name= : Volledige naam} {--email= : E-mailadres} {--phone= : Telefoonnummer} {--link : Geen wachtwoord vragen maar een eenmalige link tonen (en mailen)}')]
#[Description('Maakt het eerste aanvoerdersaccount aan (er bestaat geen standaardwachtwoord)')]
class CreateCaptain extends Command
{
    public function handle(AccountTokens $tokens, AccountMailer $mailer, Audit $audit): int
    {
        if (User::query()->active()->where('role', Role::Captain)->exists()) {
            $this->error('Er is al een actieve aanvoerder. Draag het aanvoerderschap over via Beheer > Teamleden.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: $this->ask('Naam van de aanvoerder');
        $email = Str::lower(trim($this->option('email') ?: $this->ask('E-mailadres')));
        $phone = $this->option('phone') ?? $this->ask('Telefoonnummer (optioneel)', '');

        $v = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:191'],
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first() ?? new User(['email' => $email]);
        $user->fill(['name' => $name, 'phone' => $phone ?: null]);
        $user->role = Role::Captain;
        $user->is_active = true;
        $user->deactivated_at = null;

        if ($this->option('link')) {
            $user->save();
            $token = $tokens->issue($user, AccountTokens::INVITE);
            $mailer->invite($user, $token, $user);
            $this->info('Aanvoerder aangemaakt. Stel het wachtwoord in via deze eenmalige link (ook gemaild):');
            $this->line(route('password.setup', $token));
        } else {
            $password = $this->secret('Kies een wachtwoord (min. 10 tekens)');
            $confirm = $this->secret('Herhaal het wachtwoord');
            $pv = Validator::make(['password' => $password, 'password_confirmation' => $confirm], [
                'password' => ['required', 'confirmed', Password::min(10)],
            ]);
            if ($pv->fails()) {
                $this->error($pv->errors()->first());

                return self::FAILURE;
            }
            $user->password = $password;
            $user->save();
            $this->info("Aanvoerder {$user->name} aangemaakt. Log in met {$user->email}.");
        }

        $audit->log(null, 'member.captain_created', "Eerste aanvoerder aangemaakt via installatie: {$user->name}");

        return self::SUCCESS;
    }
}
