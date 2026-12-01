<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Models\NotificationMessage;
use App\Models\WithdrawalRequest;
use App\Services\AvailabilityService;
use App\Services\TaskService;
use App\Services\WithdrawalService;
use App\Support\FixtureOverview;
use App\Support\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private function setUpMatch(): array
    {
        $c = $this->competition();
        $f = $this->fixture($c, ['is_home' => false]);
        $captain = $this->captain();
        $players = collect(range(1, 4))->map(fn () => $this->member());
        $this->selectDirect($f, ...$players->all());
        app(TaskService::class)->claim($players[0], $f);

        return [$f, $captain, $players];
    }

    public function test_selected_player_cannot_make_himself_unavailable(): void
    {
        [$f, , $players] = $this->setUpMatch();
        $p = $players[0];

        $this->actingAs($p)->post("/wedstrijden/{$f->id}/beschikbaarheid", ['status' => 'unavailable'])
            ->assertSessionHas('error');

        $o = FixtureOverview::for($f->fresh());
        $this->assertTrue($o->isSelected($p));
        $this->assertSame(AvailabilityStatus::Available, $o->currentStatusOf($p));
        $this->assertNotNull($o->task);
    }

    public function test_withdrawal_request_waits_for_captain(): void
    {
        [$f, $captain, $players] = $this->setUpMatch();
        $p = $players[0];

        $this->actingAs($p)->post("/wedstrijden/{$f->id}/afmelding", ['reason' => 'Ziek'])->assertSessionHas('status');

        // Nog steeds geselecteerd met taak, maar de wedstrijd oogt niet meer geregeld.
        $o = FixtureOverview::for($f->fresh());
        $this->assertTrue($o->isSelected($p));
        $this->assertSame($p->id, $o->task->user_id);
        $this->assertSame(['danger', 'Afmelding openstaand'], $o->statusLabel());
        $this->assertContains(['danger', 'Afmelding wacht op verwerking'], $o->todos());
        $this->assertDatabaseHas('notification_messages', ['user_id' => $captain->id, 'kind' => 'withdrawal_requested']);

        // Een teamlid kan het verzoek niet zelf verwerken.
        $req = WithdrawalRequest::query()->firstOrFail();
        $this->post("/beheer/afmeldingen/{$req->id}/verwerken")->assertForbidden();
        $this->assertTrue(FixtureOverview::for($f->fresh())->isSelected($p));

        // Dubbel indienen geeft geen tweede verzoek.
        $this->post("/wedstrijden/{$f->id}/afmelding");
        $this->assertSame(1, WithdrawalRequest::query()->where('status', 'pending')->count());
    }

    public function test_captain_processing_frees_spot_and_task(): void
    {
        [$f, $captain, $players] = $this->setUpMatch();
        $p = $players[0];
        $req = app(WithdrawalService::class)->request($p, $f, 'Ziek');

        $this->actingAs($captain)->post("/beheer/afmeldingen/{$req->id}/verwerken")->assertRedirect();

        $o = FixtureOverview::for($f->fresh());
        $this->assertFalse($o->isSelected($p));
        $this->assertSame(AvailabilityStatus::Unavailable, $o->currentStatusOf($p));
        $this->assertSame(3, $o->selectedCount());
        $this->assertTrue($o->isTaskOpen());
        $this->assertSame('processed', $req->fresh()->status->value);
        $this->assertDatabaseHas('notification_messages', ['user_id' => $players[1]->id, 'kind' => 'task_open']);
        $this->assertDatabaseHas('notification_messages', ['user_id' => $p->id, 'kind' => 'withdrawal_handled']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'withdrawal.processed']);

        // Vervanger selecteren.
        $sub = $this->member();
        $this->available($f, $sub);
        $this->put("/beheer/wedstrijden/{$f->id}/selectie", ['players' => [...$players->slice(1)->pluck('id'), $sub->id]])
            ->assertSessionHasNoErrors();
        $this->assertTrue(FixtureOverview::for($f->fresh())->isSelected($sub));
        $this->assertStringContainsString('vervanger', NotificationMessage::query()->where('user_id', $sub->id)->value('line'));
    }

    public function test_captain_can_process_received_withdrawal_directly(): void
    {
        [$f, $captain, $players] = $this->setUpMatch();
        $p = $players[0];

        $this->actingAs($captain)->post("/beheer/wedstrijden/{$f->id}/afmelden/{$p->id}")->assertSessionHas('status');

        $this->assertFalse(FixtureOverview::for($f->fresh())->isSelected($p));
        $this->assertDatabaseCount('fixture_tasks', 0);
        $this->assertDatabaseHas('withdrawal_requests', ['user_id' => $p->id, 'status' => 'processed', 'handled_by' => $captain->id]);
    }

    public function test_player_can_withdraw_request_and_captain_can_reject(): void
    {
        [$f, $captain, $players] = $this->setUpMatch();
        app(WithdrawalService::class)->request($players[1], $f, null);
        $this->actingAs($players[1])->delete("/wedstrijden/{$f->id}/afmelding")->assertSessionHas('status');
        $this->assertSame('cancelled', WithdrawalRequest::query()->first()->status->value);

        $req = app(WithdrawalService::class)->request($players[2], $f, null);
        $this->actingAs($captain)->post("/beheer/afmeldingen/{$req->id}/afwijzen");
        $this->assertSame('rejected', $req->fresh()->status->value);
        $this->assertTrue(FixtureOverview::for($f->fresh())->isSelected($players[2]));
    }

    public function test_non_selected_member_simply_changes_availability(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $m = $this->member();
        app(AvailabilityService::class)->set($m, $f, AvailabilityStatus::Available);
        app(AvailabilityService::class)->set($m, $f, AvailabilityStatus::Unavailable);
        $this->assertSame(AvailabilityStatus::Unavailable, FixtureOverview::for($f)->currentStatusOf($m));

        $this->expectException(RuleViolation::class);
        app(WithdrawalService::class)->request($m, $f, null);
    }
}
