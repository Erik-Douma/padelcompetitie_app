<?php

namespace Database\Seeders;

use App\Models\Competition;
use Illuminate\Database\Seeder;

/**
 * Basisinrichting voor productie: de huidige competitie, zonder wedstrijden
 * of leden. Veilig om vaker te draaien.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (Competition::query()->exists()) {
            $this->command?->info('Er bestaat al een competitie; niets gewijzigd.');

            return;
        }

        $competition = new Competition([
            'name' => 'AA Drink winter Padel',
            'season' => '2026/2027',
            'team_name' => 'DE VLIEGENDE BAL 3',
            'knltb_league_id' => '29119B50-5DBF-428B-A636-B16B52242F5C',
            'knltb_team_id' => '802',
            'knltb_url' => 'https://mijnknltb.toernooi.nl/league/29119B50-5DBF-428B-A636-B16B52242F5C/team/802',
        ]);
        $competition->status = 'active';
        $competition->save();

        $this->command?->info("Competitie aangemaakt: {$competition->label()} – {$competition->team_name}");
    }
}
