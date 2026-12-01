<?php

namespace Tests;

use App\Enums\AvailabilityStatus;
use App\Models\Availability;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\Selection;
use App\Models\User;
use App\Services\Push\PushSender;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Tests\Support\FakePushSender;

abstract class TestCase extends BaseTestCase
{
    protected FakePushSender $push;

    protected function setUp(): void
    {
        parent::setUp();
        $this->push = new FakePushSender;
        $this->app->instance(PushSender::class, $this->push);
        config(['padel.notifications.bundle_delay_minutes' => 0]);
    }

    protected function competition(array $attrs = []): Competition
    {
        $c = new Competition(array_merge([
            'name' => 'AA Drink winter Padel', 'season' => '2026/2027', 'team_name' => 'DE VLIEGENDE BAL 3',
        ], $attrs));
        $c->status = $attrs['status'] ?? 'active';
        $c->save();

        return $c;
    }

    protected function captain(array $attrs = []): User
    {
        return User::factory()->captain()->create($attrs);
    }

    protected function member(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    protected function fixture(Competition $c, array $attrs = []): Fixture
    {
        $f = new Fixture(array_merge([
            'opponent' => 'Testclub',
            'starts_at' => now()->addDays(10)->setTime(14, 0),
            'is_home' => false,
            'venue_club' => 'Testclub',
            'venue_address' => 'Teststraat 1, Testdorp',
            'gather_time' => '13:00',
            'gather_place' => 'Clubhuis',
        ], $attrs));
        $f->competition()->associate($c);
        $f->save();

        return $f;
    }

    protected function available(Fixture $f, User ...$users): void
    {
        foreach ($users as $u) {
            Availability::query()->updateOrCreate(
                ['fixture_id' => $f->id, 'user_id' => $u->id],
                ['status' => AvailabilityStatus::Available, 'confirmed_version' => $f->schedule_version],
            );
        }
    }

    protected function selectDirect(Fixture $f, User ...$users): void
    {
        $this->available($f, ...$users);
        foreach ($users as $u) {
            Selection::create(['fixture_id' => $f->id, 'user_id' => $u->id]);
        }
    }

    protected function at(string $datetime): Carbon
    {
        $t = Carbon::parse($datetime, 'Europe/Amsterdam');
        $this->travelTo($t);

        return $t;
    }
}
