<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\NotificationMessage;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Alle schermen renderen met de demonstratiegegevens, zonder iets te versturen. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_loads_without_sending_anything(): void
    {
        Mail::fake();
        $this->seed(DemoSeeder::class);

        $this->assertSame(0, NotificationMessage::query()->count());
        $this->assertSame(0, User::query()->where('email', 'not like', '%@demo.invalid')->count());
        $this->assertTrue(Fixture::query()->where('opponent', 'not like', '[DEMO]%')->doesntExist());
        $this->assertSame('DE VLIEGENDE BAL 3', Competition::current()->team_name);
        Mail::assertNothingSent();
    }

    public function test_every_screen_renders_for_captain_and_member(): void
    {
        $this->seed(DemoSeeder::class);
        $captain = User::query()->where('email', 'aanvoerder@demo.invalid')->firstOrFail();
        $member = User::query()->where('email', 'sanne@demo.invalid')->firstOrFail();
        $archived = Competition::query()->archived()->firstOrFail();

        $shared = ['/', '/wedstrijden', '/archief', "/archief/{$archived->id}", '/team', '/profiel', '/installeren'];
        foreach (Fixture::all() as $f) {
            $shared[] = "/wedstrijden/{$f->id}";
        }
        $admin = ['/beheer', '/beheer/leden', '/beheer/leden/nieuw', "/beheer/leden/{$member->id}", "/beheer/leden/{$captain->id}",
            '/beheer/competities', '/beheer/competities/nieuw', "/beheer/competities/{$archived->id}",
            '/beheer/wedstrijden/nieuw', '/beheer/wedstrijden/'.Fixture::query()->first()->id,
            '/beheer/instellingen', '/beheer/logboek', '/beheer/meldingen'];

        foreach (array_merge($shared, $admin) as $url) {
            $this->actingAs($captain)->get($url)->assertOk();
        }
        foreach ($shared as $url) {
            $this->actingAs($member)->get($url)->assertOk()->assertDontSee('Selectie aanpassen');
        }
    }
}
