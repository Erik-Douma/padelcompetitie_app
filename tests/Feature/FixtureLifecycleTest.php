<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Models\Competition;
use App\Models\NotificationMessage;
use App\Services\AvailabilityService;
use App\Services\FixtureService;
use App\Services\Notifier;
use App\Services\ReminderPlanner;
use App\Services\SelectionService;
use App\Services\TaskService;
use App\Support\FixtureOverview;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FixtureLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function form($f, array $overrides = []): array
    {
        return array_merge([
            'opponent' => $f->opponent,
            'date' => $f->starts_at->format('Y-m-d'),
            'time' => $f->starts_at->format('H:i'),
            'is_home' => $f->is_home ? '1' : '0',
            'venue_club' => $f->venue_club,
            'venue_address' => $f->venue_address,
            'gather_time' => $f->gather_time,
            'gather_place' => $f->gather_place,
        ], $overrides);
    }

    public function test_date_change_requires_reconfirmation_everywhere(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false]);
        $captain = $this->captain();
        $players = collect(range(1, 4))->map(fn () => $this->member());
        $this->available($f, ...$players->all());
        app(AvailabilityService::class)->set($captain, $f, AvailabilityStatus::Unavailable);
        app(SelectionService::class)->setSelection($captain, $f, $players->pluck('id')->all());
        app(TaskService::class)->claim($players[0], $f);
        $this->assertTrue(FixtureOverview::for($f->fresh())->isSettled());

        $newDate = $f->starts_at->copy()->addDay();
        $this->actingAs($captain)->put("/beheer/wedstrijden/{$f->id}", $this->form($f, ['date' => $newDate->format('Y-m-d')]))
            ->assertRedirect();

        $f->refresh();
        $o = FixtureOverview::for($f);
        $this->assertSame(2, $f->schedule_version);
        $this->assertFalse($o->isSettled(), 'Na verplaatsing mag de wedstrijd niet als geregeld getoond worden.');
        $this->assertTrue($o->isStale($players[1]));
        $this->assertNull($o->currentStatusOf($players[1]));
        $this->assertTrue($o->selectionNeedsReconfirm());
        $this->assertTrue($o->isTaskStale());
        $this->assertSame('warn', $o->statusLabel()[0]);
        // Alle actieve leden krijgen bericht van de datumwijziging.
        $this->assertSame(5, NotificationMessage::query()->where('kind', 'fixture_changed')->count());

        // Opnieuw bevestigen.
        foreach ($players as $p) {
            app(AvailabilityService::class)->set($p, $f, AvailabilityStatus::Available);
        }
        $this->assertFalse(FixtureOverview::for($f->fresh())->isSettled(), 'Aanvoerder heeft nog niet opnieuw gereageerd.');
        app(AvailabilityService::class)->set($captain, $f, AvailabilityStatus::Unavailable);
        app(SelectionService::class)->confirm($captain, $f);
        app(TaskService::class)->claim($players[0], $f->fresh());
        $final = FixtureOverview::for($f->fresh());
        $this->assertTrue($final->isSettled(), json_encode($final->todos()));
    }

    public function test_date_change_replans_reminders_for_new_date(): void
    {
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $captain = $this->captain();

        $this->at('2026-11-07 19:00');
        $this->assertSame(1, app(ReminderPlanner::class)->run());

        // Verplaatst naar een week later, vóór verzending.
        app(FixtureService::class)->update($captain, $f, $this->form($f, ['date' => '2026-11-21']));
        $this->assertSame(1, NotificationMessage::query()->where('kind', 'reminder_availability')->where('status', 'cancelled')->count());

        // Het 7-dagenmoment van de nieuwe datum levert een nieuwe herinnering op.
        $this->at('2026-11-14 19:00');
        $this->assertSame(1, app(ReminderPlanner::class)->run());
        $this->assertDatabaseHas('notification_messages', ['kind' => 'reminder_availability', 'status' => 'pending',
            'dedupe_key' => "ra:{$f->id}:v2:d7:u{$captain->id}"]);
    }

    public function test_location_change_notifies_involved_players_only(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $captain = $this->captain();
        $sel = $this->member();
        $unavailable = $this->member();
        $this->available($f, $sel);
        app(SelectionService::class)->setSelection($captain, $f, [$sel->id]);
        app(AvailabilityService::class)->set($unavailable, $f, AvailabilityStatus::Unavailable);

        app(FixtureService::class)->update($captain, $f, $this->form($f, ['venue_address' => 'Nieuwe straat 2']));
        $this->assertDatabaseHas('notification_messages', ['user_id' => $sel->id, 'kind' => 'fixture_changed']);
        $this->assertDatabaseMissing('notification_messages', ['user_id' => $unavailable->id, 'kind' => 'fixture_changed']);
        $this->assertSame(1, $f->fresh()->schedule_version);
    }

    public function test_cancellation_stops_changes_and_reminders(): void
    {
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $captain = $this->captain();
        $m = $this->member();
        app(AvailabilityService::class)->set($m, $f, AvailabilityStatus::Available);

        $this->actingAs($captain)->post("/beheer/wedstrijden/{$f->id}/afgelasten", ['reason' => 'Baan afgekeurd'])->assertRedirect();
        $this->assertTrue($f->fresh()->isCancelled());
        $this->assertDatabaseHas('notification_messages', ['user_id' => $m->id, 'kind' => 'fixture_cancelled']);

        $this->expectException(RuleViolation::class);
        app(AvailabilityService::class)->set($m, $f->fresh(), AvailabilityStatus::Maybe);
    }

    public function test_cancelled_fixture_gets_no_reminders_and_can_be_reinstated(): void
    {
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $captain = $this->captain();
        app(FixtureService::class)->cancel($captain, $f, null);

        $this->at('2026-11-07 19:00');
        $this->assertSame(0, app(ReminderPlanner::class)->run());

        app(FixtureService::class)->reinstate($captain, $f->fresh());
        $this->assertSame(2, $f->fresh()->schedule_version);
        $this->assertSame(1, app(ReminderPlanner::class)->run());
    }

    public function test_archiving_competition_stops_everything_but_keeps_history(): void
    {
        $c = $this->competition(['team_name' => 'DE VLIEGENDE BAL 3']);
        $f = $this->fixture($c, ['opponent' => 'Oude Tegenstander']);
        $captain = $this->captain();
        $m = $this->member();
        app(Notifier::class)->notify($m, $f, 'fixture_changed', 'test');

        $this->actingAs($captain)->post("/beheer/competities/{$c->id}/archiveren")->assertRedirect();

        $this->assertFalse($c->fresh()->isActive());
        $this->assertSame(0, NotificationMessage::query()->where('status', 'pending')->count());
        $this->assertSame(0, app(ReminderPlanner::class)->run());

        $this->expectException(RuleViolation::class);
        app(AvailabilityService::class)->set($m, $f->fresh(), AvailabilityStatus::Available);
    }

    public function test_new_competition_keeps_old_team_name_and_schedule(): void
    {
        $old = $this->competition(['name' => 'AA Drink winter Padel', 'season' => '2026/2027', 'team_name' => 'DE VLIEGENDE BAL 3']);
        $oldFixture = $this->fixture($old, ['opponent' => 'Wintertegenstander']);
        $captain = $this->captain();
        $member = $this->member();

        $this->actingAs($captain)->post('/beheer/competities', [
            'name' => 'Voorjaarscompetitie', 'season' => '2027', 'team_name' => 'DE VLIEGENDE BAL 1', 'activate' => '1',
        ])->assertRedirect();

        $new = Competition::current();
        $this->assertSame('DE VLIEGENDE BAL 1', $new->team_name);
        $old->refresh();
        $this->assertSame('archived', $old->status);
        $this->assertSame('DE VLIEGENDE BAL 3', $old->team_name);
        $this->assertSame($old->id, $oldFixture->fresh()->competition_id);
        $this->assertTrue($member->fresh()->is_active, 'Teamleden blijven behouden.');

        // Header toont de nieuwe teamnaam; het archief toont de oude.
        $this->actingAs($member)->get('/')->assertSee('DE VLIEGENDE BAL 1');
        $this->get("/archief/{$old->id}")->assertSee('DE VLIEGENDE BAL 3')->assertSee('Wintertegenstander');
        $this->get('/wedstrijden')->assertDontSee('Wintertegenstander');
    }

    public function test_database_allows_only_one_active_competition(): void
    {
        $this->competition();
        $this->expectException(QueryException::class);
        $this->competition();
    }

    public function test_missing_practical_info_is_visible(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false, 'gather_time' => null, 'gather_place' => null]);
        $o = FixtureOverview::for($f);
        $this->assertContains(['warn', 'Vertrektijd nog niet bekend'], $o->todos());
        $this->assertContains(['warn', 'Verzamelplek nog niet bekend'], $o->todos());

        $this->actingAs($this->member())->get("/wedstrijden/{$f->id}")->assertSee('Nog niet bekend');
    }

    public function test_missing_address_is_not_a_todo_for_home_matches(): void
    {
        $c = $this->competition();
        $away = $this->fixture($c, ['is_home' => false, 'venue_address' => null]);
        $home = $this->fixture($c, ['is_home' => true, 'venue_address' => null, 'gather_time' => null, 'gather_place' => null]);

        $this->assertContains(['warn', 'Adres nog niet bekend'], FixtureOverview::for($away)->todos());
        $this->assertNotContains(['warn', 'Adres nog niet bekend'], FixtureOverview::for($home)->todos());

        $this->actingAs($this->member())->get("/wedstrijden/{$home->id}")
            ->assertDontSee('Adres nog niet bekend')
            ->assertDontSee('Nog niet bekend');
    }

    public function test_start_page_shows_next_match_and_open_items(): void
    {
        $c = $this->competition();
        $this->fixture($c, ['opponent' => 'Later', 'starts_at' => now()->addDays(20)]);
        $f = $this->fixture($c, ['opponent' => 'Eerst', 'is_home' => false, 'starts_at' => now()->addDays(4)]);
        $m = $this->member();
        $this->member();

        $this->actingAs($m)->get('/')
            ->assertSeeInOrder(['Eerstvolgende wedstrijd', 'Uit bij Eerst', 'Vertrek', 'Nog 2 reacties nodig', '0 van 4 spelers geselecteerd', 'Chauffeur gezocht'])
            ->assertSee('Later');
    }
}
