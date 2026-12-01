<?php

namespace Tests\Feature;

use App\Models\FixtureTask;
use App\Services\FixtureService;
use App\Services\TaskService;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOException;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_selected_players_can_claim(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false]);
        $selected = $this->member();
        $onlyAvailable = $this->member();
        $this->selectDirect($f, $selected);
        $this->available($f, $onlyAvailable);

        $this->actingAs($onlyAvailable)->post("/wedstrijden/{$f->id}/taak")
            ->assertSessionHas('error', 'Alleen geselecteerde spelers kunnen deze taak op zich nemen.');
        $this->assertDatabaseCount('fixture_tasks', 0);

        $this->actingAs($selected)->post("/wedstrijden/{$f->id}/taak")->assertSessionHas('status');
        $this->assertDatabaseHas('fixture_tasks', ['fixture_id' => $f->id, 'type' => 'driver', 'user_id' => $selected->id]);
    }

    public function test_database_rejects_task_for_non_selected_or_wrong_type(): void
    {
        $c = $this->competition();
        $away = $this->fixture($c, ['is_home' => false]);
        $u = $this->member();

        try {
            FixtureTask::create(['fixture_id' => $away->id, 'type' => 'driver', 'user_id' => $u->id, 'confirmed_version' => 1]);
            $this->fail('Trigger had moeten weigeren.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('task_requires_selection', $e->getMessage());
        }

        $this->selectDirect($away, $u);
        $this->expectExceptionMessage('task_type_mismatch');
        FixtureTask::create(['fixture_id' => $away->id, 'type' => 'snacks', 'user_id' => $u->id, 'confirmed_version' => 1]);
    }

    public function test_driver_shown_only_away_and_snacks_only_home(): void
    {
        $c = $this->competition();
        $home = $this->fixture($c, ['is_home' => true, 'opponent' => 'Thuisclub']);
        $away = $this->fixture($c, ['is_home' => false, 'opponent' => 'Uitclub']);
        $u = $this->member();
        $this->selectDirect($home, $u);
        $this->selectDirect($away, $u);

        $this->actingAs($u)->get("/wedstrijden/{$home->id}")
            ->assertSee('Ik regel de hapjes')->assertDontSee('Ik rijd')->assertDontSee('Wie rijdt?');
        $this->get("/wedstrijden/{$away->id}")
            ->assertSee('Ik rijd')->assertDontSee('Ik regel de hapjes')->assertSee('Vertrek');
    }

    public function test_second_claim_is_refused(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => true]);
        [$a, $b] = [$this->member(['name' => 'Anna A']), $this->member()];
        $this->selectDirect($f, $a, $b);

        app(TaskService::class)->claim($a, $f, 'Bitterballen');
        try {
            app(TaskService::class)->claim($b, $f, 'Chips');
            $this->fail('Tweede aanmelding had geweigerd moeten worden.');
        } catch (RuleViolation $e) {
            $this->assertSame('Anna A regelt de hapjes al.', $e->getMessage());
        }
        $this->assertSame(1, FixtureTask::query()->count());
        $this->assertSame('Bitterballen', FixtureTask::query()->first()->note);
    }

    /**
     * Echte gelijktijdigheid: twee losse databaseverbindingen op hetzelfde
     * SQLite-bestand proberen allebei de chauffeur te worden.
     */
    public function test_two_simultaneous_claims_never_give_two_drivers(): void
    {
        $file = storage_path('framework/testing/race-'.uniqid().'.sqlite');
        touch($file);
        config(['database.connections.race' => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        Artisan::call('migrate', ['--database' => 'race', '--force' => true]);

        $db = DB::connection('race');
        $db->table('competitions')->insert(['name' => 'C', 'season' => 'S', 'team_name' => 'T', 'status' => 'active']);
        $db->table('users')->insert([['name' => 'A', 'email' => 'a@x.org'], ['name' => 'B', 'email' => 'b@x.org']]);
        $db->table('fixtures')->insert(['competition_id' => 1, 'opponent' => 'X', 'starts_at' => now()->addDays(3), 'is_home' => 0]);
        $db->table('selections')->insert([['fixture_id' => 1, 'user_id' => 1], ['fixture_id' => 1, 'user_id' => 2]]);
        DB::purge('race');

        $open = function () use ($file) {
            $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 200;');

            return $pdo;
        };
        $first = $open();
        $second = $open();
        $claim = "INSERT INTO fixture_tasks (fixture_id, type, user_id, confirmed_version) VALUES (1, 'driver', %d, 1)";

        // Beide 'zien' dat de taak nog open is...
        $this->assertSame(0, (int) $first->query('SELECT COUNT(*) FROM fixture_tasks')->fetchColumn());
        $this->assertSame(0, (int) $second->query('SELECT COUNT(*) FROM fixture_tasks')->fetchColumn());

        // ...de eerste neemt het schrijfslot en claimt.
        $first->exec('BEGIN IMMEDIATE');
        $first->exec(sprintf($claim, 1));

        // De tweede kan zolang niet schrijven (slot), en daarna botst hij op de unieke index.
        $blocked = false;
        try {
            $second->exec('BEGIN IMMEDIATE');
        } catch (PDOException $e) {
            $blocked = str_contains($e->getMessage(), 'locked') || str_contains($e->getMessage(), 'busy');
        }
        $this->assertTrue($blocked, 'Tweede schrijver had moeten wachten op het slot.');

        $first->exec('COMMIT');

        $second->exec('BEGIN IMMEDIATE');
        try {
            $second->exec(sprintf($claim, 2));
            $this->fail('Tweede chauffeur had geweigerd moeten worden.');
        } catch (PDOException $e) {
            $this->assertStringContainsString('UNIQUE', $e->getMessage());
        }
        $second->exec('ROLLBACK');

        $this->assertSame(1, (int) $first->query("SELECT COUNT(*) FROM fixture_tasks WHERE type = 'driver'")->fetchColumn());
        $first = $second = null;
        @unlink($file);
    }

    public function test_player_can_release_own_task_and_it_becomes_open(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false]);
        [$a, $b] = [$this->member(), $this->member()];
        $this->selectDirect($f, $a, $b);
        app(TaskService::class)->claim($a, $f);

        $this->actingAs($a)->delete("/wedstrijden/{$f->id}/taak")->assertSessionHas('status');
        $this->assertDatabaseCount('fixture_tasks', 0);
        $this->assertDatabaseHas('notification_messages', ['user_id' => $b->id, 'kind' => 'task_open']);
        $this->get("/wedstrijden/{$f->id}")->assertSee('Chauffeur gezocht');

        // B kan niet A's taak teruggeven als hij hem niet heeft.
        app(TaskService::class)->claim($a, $f);
        $this->actingAs($b)->delete("/wedstrijden/{$f->id}/taak")->assertSessionHas('error');
        $this->assertDatabaseHas('fixture_tasks', ['user_id' => $a->id]);
    }

    public function test_switching_home_away_drops_old_task(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => true]);
        $captain = $this->captain();
        $a = $this->member();
        $this->selectDirect($f, $a);
        app(TaskService::class)->claim($a, $f, 'Hapjes');

        app(FixtureService::class)->update($captain, $f, [
            'opponent' => $f->opponent, 'date' => $f->starts_at->format('Y-m-d'), 'time' => $f->starts_at->format('H:i'),
            'is_home' => '0', 'venue_club' => 'Elders', 'venue_address' => 'Weg 1', 'gather_time' => '12:00', 'gather_place' => 'Kerk',
        ]);

        $this->assertDatabaseCount('fixture_tasks', 0);
        $this->assertSame('driver', $f->fresh()->taskType()->value);
    }
}
