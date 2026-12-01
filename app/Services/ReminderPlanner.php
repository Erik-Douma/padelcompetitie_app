<?php

namespace App\Services;

use App\Models\Competition;
use App\Models\Fixture;
use App\Models\User;
use App\Support\FixtureOverview;
use Illuminate\Support\Carbon;

/**
 * Plant herinneringen in de outbox. Veilig om vaak (en dubbel) te draaien:
 * de dedupe-sleutel bevat wedstrijd, datumversie, moment en lid.
 */
class ReminderPlanner
{
    public function __construct(private Settings $settings, private Notifier $notifier) {}

    /** @return int aantal nieuw ingeplande herinneringen */
    public function run(?Carbon $now = null): int
    {
        $now ??= now();
        $competition = Competition::current();
        if (! $competition) {
            return 0;
        }

        $days = $this->settings->reminderDays();
        $time = $this->settings->reminderTime();
        $members = User::query()->active()->ordered()->get();
        $created = 0;

        $fixtures = $competition->fixtures()->where('status', 'scheduled')->where('starts_at', '>', $now)->get();

        foreach ($fixtures as $fixture) {
            $offset = $this->dueOffset($fixture, $days, $time, $now);
            if ($offset === null) {
                continue;
            }
            $overview = new FixtureOverview($fixture, $members);
            $key = fn (string $prefix, User $u) => "{$prefix}:{$fixture->id}:v{$fixture->schedule_version}:d{$offset}:u{$u->id}";
            $when = $offset === 0 ? 'vandaag' : ($offset === 1 ? 'morgen' : "over {$offset} dagen");

            foreach ($members as $member) {
                if ($overview->currentStatusOf($member) !== null) {
                    continue;
                }
                $line = $overview->isStale($member)
                    ? "De wedstrijd is verplaatst ({$when}). Bevestig opnieuw of je kunt spelen."
                    : "De wedstrijd is {$when}. Geef door of je kunt spelen.";
                $created += (int) $this->notifier->remind($member, $fixture, Notifier::REMINDER_AVAILABILITY, $line, $key('ra', $member));
            }

            $type = $fixture->taskType();
            if ($overview->isTaskOpen()) {
                foreach ($overview->selected as $player) {
                    if ($overview->pendingWithdrawalOf($player)) {
                        continue;
                    }
                    $line = $type->openLabel().". Kun jij het oppakken? Tik op \"{$type->claimLabel()}\".";
                    $created += (int) $this->notifier->remind($player, $fixture, Notifier::REMINDER_TASK, $line, $key('rt', $player));
                }
            } elseif ($overview->isTaskStale()) {
                $holder = $overview->task->user;
                $line = 'De wedstrijd is verplaatst. Bevestig of je nog steeds '.($type->value === 'driver' ? 'rijdt' : 'de hapjes regelt').'.';
                $created += (int) $this->notifier->remind($holder, $fixture, Notifier::REMINDER_TASK, $line, $key('rt', $holder));
            }
        }

        return $created;
    }

    /**
     * Welk herinneringsmoment is nu aan de beurt? Het moment ligt op een
     * kalenderdag vóór de wedstrijd, op het ingestelde tijdstip in
     * Europe/Amsterdam (dus correct over de overgang zomer-/wintertijd).
     *
     * @param  list<int>  $days
     */
    public function dueOffset(Fixture $fixture, array $days, string $time, Carbon $now): ?int
    {
        $catchUp = (int) config('padel.reminders.catch_up_hours');
        $best = null;
        $bestDue = null;

        foreach ($days as $d) {
            $due = $this->dueMoment($fixture, $d, $time);
            if ($due->gte($fixture->starts_at) || $now->lt($due) || $now->gte($due->copy()->addHours($catchUp))) {
                continue;
            }
            // Bij meerdere gemiste momenten alleen de meest recente.
            if ($bestDue === null || $due->gt($bestDue)) {
                $best = $d;
                $bestDue = $due;
            }
        }

        return $best;
    }

    public function dueMoment(Fixture $fixture, int $daysBefore, string $time): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $fixture->starts_at->copy()->setTimezone(config('app.timezone'))
            ->startOfDay()->subDays($daysBefore)->setTime($h, $m);
    }
}
