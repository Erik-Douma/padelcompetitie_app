<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Models\FixtureTask;
use App\Models\Selection;
use App\Services\AvailabilityService;
use App\Services\SelectionService;
use App\Services\TaskService;
use App\Support\FixtureOverview;
use App\Support\RuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_never_more_than_four_players_via_app(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $captain = $this->captain();
        $players = collect(range(1, 5))->map(fn () => $this->member());
        $this->available($f, ...$players->all());

        $this->actingAs($captain)
            ->put("/beheer/wedstrijden/{$f->id}/selectie", ['players' => $players->pluck('id')->all()])
            ->assertSessionHasErrors('players');
        $this->assertDatabaseCount('selections', 0);

        // Vier wel, en daarna één extra erbij kan niet.
        $this->put("/beheer/wedstrijden/{$f->id}/selectie", ['players' => $players->take(4)->pluck('id')->all()])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('selections', 4);
        $this->assertTrue(FixtureOverview::for($f)->isSelectionComplete());
    }

    public function test_database_trigger_blocks_fifth_selection(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $this->selectDirect($f, ...collect(range(1, 4))->map(fn () => $this->member())->all());
        $fifth = $this->member();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('selection_full');
        Selection::create(['fixture_id' => $f->id, 'user_id' => $fifth->id]);
    }

    public function test_only_available_active_members_can_be_selected(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $captain = $this->captain();
        $noAnswer = $this->member();
        $maybe = $this->member();
        app(AvailabilityService::class)->set($maybe, $f, AvailabilityStatus::Maybe);

        foreach ([$noAnswer, $maybe] as $u) {
            try {
                app(SelectionService::class)->setSelection($captain, $f, [$u->id]);
                $this->fail('Selectie had geweigerd moeten worden.');
            } catch (RuleViolation $e) {
                $this->assertStringContainsString('niet beschikbaar', $e->getMessage());
            }
        }
        $this->assertDatabaseCount('selections', 0);
    }

    public function test_available_does_not_mean_selected_and_incomplete_selection_is_visible(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $captain = $this->captain();
        $players = collect(range(1, 3))->map(fn () => $this->member());
        $this->available($f, ...$players->all());

        $o = FixtureOverview::for($f);
        $this->assertFalse($o->isSelected($players[0]));
        $this->assertSame(0, $o->selectedCount());

        app(SelectionService::class)->setSelection($captain, $f, $players->pluck('id')->all());
        $o = FixtureOverview::for($f->fresh());
        $this->assertFalse($o->isSelectionComplete());
        $this->assertContains(['warn', '3 van 4 spelers geselecteerd'], $o->todos());
        $this->assertFalse($o->isSettled());

        $this->actingAs($captain)->get("/wedstrijden/{$f->id}")->assertSee('Onvolledig: 3 van 4');
    }

    public function test_removing_player_from_selection_releases_task(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false]);
        $captain = $this->captain();
        [$a, $b] = [$this->member(), $this->member()];
        $this->available($f, $a, $b);
        app(SelectionService::class)->setSelection($captain, $f, [$a->id, $b->id]);
        app(TaskService::class)->claim($a, $f);
        $this->assertDatabaseHas('fixture_tasks', ['fixture_id' => $f->id, 'user_id' => $a->id, 'type' => 'driver']);

        app(SelectionService::class)->setSelection($captain, $f, [$b->id]);

        $this->assertDatabaseCount('fixture_tasks', 0);
        $o = FixtureOverview::for($f->fresh());
        $this->assertTrue($o->isTaskOpen());
        $this->assertContains(['warn', 'Chauffeur gezocht'], $o->todos());
        // B hoort dat er weer een chauffeur nodig is.
        $this->assertDatabaseHas('notification_messages', ['user_id' => $b->id, 'kind' => 'task_open']);
    }

    public function test_database_trigger_releases_task_on_direct_delete(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => true]);
        $a = $this->member();
        $this->selectDirect($f, $a);
        FixtureTask::create(['fixture_id' => $f->id, 'type' => 'snacks', 'user_id' => $a->id, 'confirmed_version' => 1]);

        Selection::query()->where('user_id', $a->id)->delete();
        $this->assertDatabaseCount('fixture_tasks', 0);
    }

    public function test_deactivating_member_frees_upcoming_but_keeps_history(): void
    {
        $c = $this->competition();
        $past = $this->fixture($c, ['starts_at' => now()->subDays(7)]);
        $next = $this->fixture($c, ['starts_at' => now()->addDays(7)]);
        $captain = $this->captain();
        $leaver = $this->member();
        $this->selectDirect($past, $leaver);
        $this->selectDirect($next, $leaver);
        FixtureTask::create(['fixture_id' => $next->id, 'type' => 'driver', 'user_id' => $leaver->id, 'confirmed_version' => 1]);

        $this->actingAs($captain)->post("/beheer/leden/{$leaver->id}/deactiveren")->assertRedirect();

        $this->assertFalse($leaver->fresh()->is_active);
        $this->assertDatabaseHas('selections', ['fixture_id' => $past->id, 'user_id' => $leaver->id]);
        $this->assertDatabaseMissing('selections', ['fixture_id' => $next->id, 'user_id' => $leaver->id]);
        $this->assertDatabaseCount('fixture_tasks', 0);
        $this->assertDatabaseHas('users', ['id' => $leaver->id]);
    }
}
