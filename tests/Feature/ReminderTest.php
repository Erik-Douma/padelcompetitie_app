<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Mail\FixtureUpdateMail;
use App\Models\NotificationMessage;
use App\Models\PushSubscription;
use App\Models\Selection;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\NotificationDispatcher;
use App\Services\Notifier;
use App\Services\ReminderPlanner;
use App\Services\SelectionService;
use App\Services\Settings;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private function subscribe(User $u): void
    {
        PushSubscription::create([
            'user_id' => $u->id, 'endpoint' => 'https://push.example.org/'.uniqid(),
            'public_key' => 'pk', 'auth_token' => 'at', 'content_encoding' => 'aes128gcm',
        ]);
    }

    private function run_(): array
    {
        $this->artisan('padel:notify')->assertSuccessful();

        return [Mail::sent(FixtureUpdateMail::class)->count(), count($this->push->sent)];
    }

    public function test_default_moments_are_7_and_2_days_at_configured_time(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $m = $this->member();

        $this->at('2026-11-07 18:59');
        $this->assertSame([0, 0], $this->run_());

        $this->at('2026-11-07 19:00');
        $this->assertSame([1, 0], $this->run_());
        Mail::assertSent(FixtureUpdateMail::class, fn ($mail) => $mail->hasTo($m->email)
            && str_contains(implode(' ', $mail->lines), 'over 7 dagen'));

        // Herhaalde uitvoering verstuurt niets dubbel.
        $this->at('2026-11-07 19:01');
        $this->assertSame([1, 0], $this->run_());
        $this->at('2026-11-07 23:00');
        $this->assertSame([1, 0], $this->run_());

        $this->at('2026-11-12 19:00');
        $this->assertSame([2, 0], $this->run_());
        $this->assertSame(2, NotificationMessage::query()->where('kind', 'reminder_availability')->where('status', 'sent')->count());
    }

    public function test_reminder_moments_and_time_are_configurable(): void
    {
        Mail::fake();
        app(Settings::class)->setReminders([3], '08:30');
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $this->member();

        $this->at('2026-11-07 19:00');
        $this->assertSame([0, 0], $this->run_());
        $this->at('2026-11-11 08:30');
        $this->assertSame([1, 0], $this->run_());
    }

    public function test_daylight_saving_transition_is_handled(): void
    {
        // Zomertijd eindigt op 25 oktober 2026.
        $c = $this->competition();
        $this->at('2026-10-01 12:00');
        $f = $this->fixture($c, ['starts_at' => '2026-10-31 14:00']);
        $planner = app(ReminderPlanner::class);

        $seven = $planner->dueMoment($f, 7, '19:00');
        $two = $planner->dueMoment($f, 2, '19:00');
        $this->assertSame('2026-10-24 19:00 +02:00', $seven->format('Y-m-d H:i P'));
        $this->assertSame('2026-10-29 19:00 +01:00', $two->format('Y-m-d H:i P'));
        $this->assertSame('2026-10-24 17:00', $seven->copy()->utc()->format('Y-m-d H:i'));
        $this->assertSame('2026-10-29 18:00', $two->copy()->utc()->format('Y-m-d H:i'));
    }

    public function test_only_non_responders_get_availability_reminder(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $answered = $this->member();
        $silent = $this->member();
        app(AvailabilityService::class)->set($answered, $f, AvailabilityStatus::Maybe);

        $this->at('2026-11-07 19:00');
        $this->run_();
        Mail::assertSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($silent->email));
        Mail::assertNotSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($answered->email));
    }

    public function test_personal_channel_is_respected(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $email = $this->member(['notify_via' => 'email']);
        $push = $this->member(['notify_via' => 'push']);
        $both = $this->member(['notify_via' => 'both']);
        $pushNoDevice = $this->member(['notify_via' => 'push']);
        foreach ([$email, $push, $both] as $u) {
            $this->subscribe($u);
        }

        $this->at('2026-11-07 19:00');
        $this->run_();

        Mail::assertSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($email->email));
        $this->assertCount(0, $this->push->sentTo($email->id));

        Mail::assertNotSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($push->email));
        $this->assertCount(1, $this->push->sentTo($push->id));
        $this->assertStringStartsWith('/wedstrijden/', $this->push->sentTo($push->id)[0]['payload']['url']);

        Mail::assertSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($both->email));
        $this->assertCount(1, $this->push->sentTo($both->id));

        // Alleen push, maar geen apparaat: terugval op e-mail zodat niets gemist wordt.
        Mail::assertSent(FixtureUpdateMail::class, fn ($m) => $m->hasTo($pushNoDevice->email));
    }

    public function test_task_reminder_only_to_selected_players_while_open(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00', 'is_home' => false]);
        [$a, $b] = [$this->member(), $this->member()];
        $notSelected = $this->member();
        $this->selectDirect($f, $a, $b);
        app(AvailabilityService::class)->set($notSelected, $f, AvailabilityStatus::Available);

        $this->at('2026-11-07 19:00');
        app(ReminderPlanner::class)->run();
        $this->assertSame(2, NotificationMessage::query()->where('kind', 'reminder_task')->count());
        $this->assertDatabaseMissing('notification_messages', ['user_id' => $notSelected->id, 'kind' => 'reminder_task']);

        // A claimt vóór verzending: de herinnering vervalt (relevantiecheck).
        app(TaskService::class)->claim($a, $f);
        app(NotificationDispatcher::class)->run();
        $this->assertSame(0, NotificationMessage::query()->where('kind', 'reminder_task')->where('status', 'sent')->count());
    }

    public function test_reminder_is_rechecked_before_sending(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $f = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $m = $this->member();

        $this->at('2026-11-07 19:00');
        app(ReminderPlanner::class)->run();
        app(AvailabilityService::class)->set($m, $f, AvailabilityStatus::Available);
        app(NotificationDispatcher::class)->run();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('notification_messages', ['user_id' => $m->id, 'status' => 'cancelled']);
    }

    public function test_no_reminders_for_cancelled_past_or_archived(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $cancelled = $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $this->member();

        $this->at('2026-11-07 19:00');
        $this->assertSame([0, 0], $this->run_());

        // Archief: herinnering al ingepland, competitie daarna gearchiveerd.
        $this->at('2026-11-01 12:00');
        $f2 = $this->fixture($c, ['starts_at' => '2026-11-21 14:00']);
        $this->at('2026-11-14 19:00');
        app(ReminderPlanner::class)->run();
        $c->forceFill(['status' => 'archived'])->save();
        app(NotificationDispatcher::class)->run();
        Mail::assertNothingSent();

        $this->assertSame(0, app(ReminderPlanner::class)->run());
    }

    public function test_failed_send_is_retried_without_duplicating_success(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $u = $this->member(['notify_via' => 'both']);
        $this->subscribe($u);
        $this->push->fail = true;

        $this->at('2026-11-07 19:00');
        $this->run_();
        $row = NotificationMessage::query()->firstOrFail();
        $this->assertSame('pending', $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertNotNull($row->email_sent_at);
        Mail::assertSentCount(1);

        // Volgende poging (na wachttijd): push lukt nu, e-mail niet nogmaals.
        $this->push->fail = false;
        $this->at('2026-11-07 19:05');
        $this->run_();
        $this->assertSame('sent', $row->fresh()->status);
        Mail::assertSentCount(1);
        $this->assertCount(1, $this->push->sentTo($u->id));
    }

    public function test_gives_up_after_max_attempts(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $u = $this->member(['notify_via' => 'push']);
        $this->subscribe($u);
        $this->push->fail = true;

        $this->at('2026-11-07 19:00');
        for ($i = 0; $i < 8; $i++) {
            app(NotificationDispatcher::class)->run(now());
            app(ReminderPlanner::class)->run();
            $this->travel(2)->hours();
        }
        $this->assertSame('failed', NotificationMessage::query()->first()->status);
        $this->assertSame(1, NotificationMessage::query()->count());
    }

    public function test_events_for_same_fixture_are_bundled_into_one_message(): void
    {
        Mail::fake();
        $c = $this->competition();
        $f = $this->fixture($c);
        $u = $this->member();
        $n = app(Notifier::class);
        $n->notify($u, $f, Notifier::SELECTED, 'Je bent geselecteerd.');
        $n->notify($u, $f, Notifier::FIXTURE_CHANGED, 'Nieuwe locatie.');
        Selection::create(['fixture_id' => $f->id, 'user_id' => $u->id]);

        app(NotificationDispatcher::class)->run();
        Mail::assertSentCount(1);
        Mail::assertSent(FixtureUpdateMail::class, fn ($m) => count($m->lines) === 2);
    }

    public function test_selected_then_deselected_before_sending_sends_nothing(): void
    {
        Mail::fake();
        $c = $this->competition();
        $f = $this->fixture($c);
        $captain = $this->captain();
        $u = $this->member();
        $this->available($f, $u);
        $sel = app(SelectionService::class);
        $sel->setSelection($captain, $f, [$u->id]);
        $sel->setSelection($captain, $f, []);

        app(NotificationDispatcher::class)->run();
        Mail::assertNothingSent();
    }

    public function test_demo_addresses_never_receive_mail(): void
    {
        Mail::fake();
        $this->at('2026-11-01 12:00');
        $c = $this->competition();
        $this->fixture($c, ['starts_at' => '2026-11-14 14:00']);
        $this->member(['email' => 'demo@demo.invalid']);

        $this->at('2026-11-07 19:00');
        $this->run_();
        Mail::assertNothingSent();
    }
}
