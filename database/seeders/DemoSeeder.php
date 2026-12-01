<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Availability;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\FixtureTask;
use App\Models\Selection;
use App\Models\User;
use App\Models\WithdrawalRequest;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demonstratiegegevens: php artisan db:seed --class=DemoSeeder
 *
 * Alles is herkenbaar fictief: tegenstanders beginnen met "[DEMO]" en alle
 * e-mailadressen eindigen op @demo.invalid, een domein dat nooit mail
 * ontvangt (de app verstuurt er ook niets naartoe). Gegevens worden direct
 * in de database gezet, dus er worden geen uitnodigingen of meldingen
 * aangemaakt.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') && ! $this->command?->confirm('Dit is een productie-omgeving. Toch demonstratiegegevens toevoegen?')) {
            return;
        }
        if (User::query()->where('email', 'like', '%@demo.invalid')->exists()) {
            $this->command?->warn('Demonstratiegegevens staan er al.');

            return;
        }

        $this->call(DatabaseSeeder::class);
        $password = Str::password(14, symbols: false);

        DB::transaction(function () use ($password) {
            $members = $this->members($password);
            $this->archivedCompetition($members);
            $this->activeFixtures(Competition::current(), $members);
        });

        $this->command?->info('Demo-accounts (wachtwoord voor allemaal): '.$password);
        $this->command?->line('  Aanvoerder: '.(User::query()->where('email', 'aanvoerder@demo.invalid')->exists()
            ? 'aanvoerder@demo.invalid' : '(bestaande aanvoerder; demo-aanvoerder niet aangemaakt)'));
        $this->command?->line('  Teamlid:    sanne@demo.invalid');
    }

    /** @return list<User> */
    private function members(string $password): array
    {
        $people = [
            ['Demo Aanvoerder', 'aanvoerder', '06 1000 0001'],
            ['Sanne de Vries', 'sanne', '06 1000 0002'],
            ['Mark Jansen', 'mark', '06 1000 0003'],
            ['Fleur Bakker', 'fleur', '06 1000 0004'],
            ['Thijs Visser', 'thijs', '06 1000 0005'],
            ['Lotte Smit', 'lotte', null],
            ['Ruben Mulder', 'ruben', '06 1000 0007'],
        ];
        $hasCaptain = User::query()->active()->where('role', Role::Captain)->exists();

        $users = [];
        foreach ($people as $i => [$name, $local, $phone]) {
            if ($i === 0 && $hasCaptain) {
                continue;
            }
            $u = new User(['name' => $name, 'email' => "{$local}@demo.invalid", 'phone' => $phone, 'notify_via' => 'email']);
            $u->role = $i === 0 ? Role::Captain : Role::Member;
            $u->is_active = true;
            $u->password = $password;
            $u->save();
            $users[] = $u;
        }

        // Een vertrokken lid, om te laten zien dat oude gegevens blijven.
        $old = new User(['name' => 'Oud-lid Pieter', 'email' => 'pieter@demo.invalid', 'notify_via' => 'email']);
        $old->role = Role::Member;
        $old->is_active = true;
        $old->password = $password;
        $old->save();
        $users['old'] = $old;

        return $users;
    }

    private function archivedCompetition(array $m): void
    {
        $c = new Competition(['name' => '[DEMO] Zomercompetitie', 'season' => '2026', 'team_name' => 'DE VLIEGENDE BAL 2']);
        $c->status = 'archived';
        $c->archived_at = now()->subMonths(3);
        $c->save();

        $players = array_values(array_filter([$m[1] ?? null, $m[2] ?? null, $m[3] ?? null, $m['old']]));
        foreach ([[-150, true, 'Racketclub Voorbeeld'], [-136, false, 'Smash Fictief']] as [$days, $home, $opp]) {
            $f = $this->fixture($c, "[DEMO] {$opp}", now()->addDays($days)->setTime(14, 0), $home, [
                'venue_club' => $home ? 'De Vliegende Bal' : "[DEMO] {$opp}",
                'venue_address' => $home ? 'Voorbeeldlaan 1, 1234 AB Demodorp' : 'Fictiefweg 9, 9876 ZY Nergenshuizen',
                'gather_time' => $home ? null : '12:45',
                'gather_place' => $home ? null : 'Parkeerplaats clubhuis',
            ]);
            $this->select($f, $players, available: $players);
            $this->task($f, $players[0], $home ? 'Bitterballen' : null);
        }

        // Pieter vertrekt na de zomer; zijn eerdere wedstrijden blijven zichtbaar.
        $m['old']->forceFill(['is_active' => false, 'deactivated_at' => now()->subMonths(2)])->save();
    }

    private function activeFixtures(Competition $c, array $m): void
    {
        $active = array_values(array_filter($m, fn ($k) => $k !== 'old', ARRAY_FILTER_USE_KEY));
        [$a, $b, $cc, $d, $e, $f, $g] = array_pad($active, 7, null);
        $all = array_filter([$a, $b, $cc, $d, $e, $f, $g]);

        // 1. Over 3 dagen, uit: selectie compleet maar afmelding openstaand en geen chauffeur.
        $f1 = $this->fixture($c, '[DEMO] Padelclub Fictief 1', now()->addDays(3)->setTime(19, 30), false, [
            'venue_club' => '[DEMO] Padelclub Fictief',
            'venue_location' => 'Hal 2, banen 3 en 4',
            'venue_address' => 'Fictiefweg 12, 9999 ZZ Nergenshuizen',
            'gather_time' => '18:30',
            'gather_place' => 'Parkeerplaats De Vliegende Bal',
        ]);
        $this->select($f1, [$a, $b, $cc, $d], available: [$a, $b, $cc, $d, $e], unavailable: [$g]);
        WithdrawalRequest::create(['fixture_id' => $f1->id, 'user_id' => $cc->id, 'reason' => 'Moet onverwacht werken', 'status' => 'pending']);

        // 2. Over 10 dagen, thuis: volledig geregeld.
        $f2 = $this->fixture($c, '[DEMO] Smashers Voorbeeld 2', now()->addDays(10)->setTime(14, 0), true, [
            'venue_club' => 'De Vliegende Bal',
            'venue_location' => 'Padelbanen 1 en 2',
            'venue_address' => 'Voorbeeldlaan 1, 1234 AB Demodorp',
            'gather_time' => '13:30',
            'notes' => 'Na afloop samen eten in het clubhuis (fictief).',
        ]);
        $this->select($f2, [$b, $d, $e, $f], available: $all);
        $this->task($f2, $e, 'Bitterballen en fris');

        // 3. Over 17 dagen, uit: vertrektijd onbekend, 2 van 4 geselecteerd, reacties nodig.
        $f3 = $this->fixture($c, '[DEMO] Lob & Volley 3', now()->addDays(17)->setTime(20, 0), false, [
            'venue_club' => '[DEMO] Lob & Volley',
            'venue_address' => null,
        ]);
        $this->select($f3, [$a, $g], available: [$a, $g], maybe: [$b]);

        // 4. Over 24 dagen: afgelast.
        $f4 = $this->fixture($c, '[DEMO] Glaswand Fictief 4', now()->addDays(24)->setTime(15, 0), true, [
            'venue_club' => 'De Vliegende Bal', 'venue_address' => 'Voorbeeldlaan 1, 1234 AB Demodorp',
        ]);
        $f4->forceFill(['status' => 'cancelled', 'cancel_reason' => 'Tegenstander trekt team terug (demo)'])->save();

        // 5. Vorige week gespeeld.
        $f5 = $this->fixture($c, '[DEMO] Bandeja Boys 0', now()->subDays(7)->setTime(19, 0), true, [
            'venue_club' => 'De Vliegende Bal', 'venue_address' => 'Voorbeeldlaan 1, 1234 AB Demodorp',
        ]);
        $this->select($f5, [$a, $b, $cc, $e], available: [$a, $b, $cc, $e]);
        $this->task($f5, $b, 'Nacho\'s');
    }

    private function fixture(Competition $c, string $opponent, $startsAt, bool $home, array $extra): Fixture
    {
        $f = new Fixture(array_merge(['opponent' => $opponent, 'starts_at' => $startsAt, 'is_home' => $home], $extra));
        $f->competition()->associate($c);
        $f->save();

        return $f;
    }

    private function select(Fixture $f, array $selected, array $available = [], array $maybe = [], array $unavailable = []): void
    {
        foreach ([['available', $available], ['maybe', $maybe], ['unavailable', $unavailable]] as [$status, $users]) {
            foreach (array_filter($users) as $u) {
                Availability::create(['fixture_id' => $f->id, 'user_id' => $u->id, 'status' => $status, 'confirmed_version' => 1]);
            }
        }
        foreach (array_filter($selected) as $u) {
            Selection::create(['fixture_id' => $f->id, 'user_id' => $u->id]);
        }
    }

    private function task(Fixture $f, User $u, ?string $note): void
    {
        FixtureTask::create([
            'fixture_id' => $f->id, 'type' => $f->is_home ? 'snacks' : 'driver',
            'user_id' => $u->id, 'note' => $note, 'confirmed_version' => 1,
        ]);
    }
}
