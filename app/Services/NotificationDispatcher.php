<?php

namespace App\Services;

use App\Mail\FixtureUpdateMail;
use App\Models\Fixture;
use App\Models\NotificationMessage;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Push\PushSender;
use App\Support\FixtureOverview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Verstuurt de outbox: bundelt per lid en wedstrijd, controleert vlak vóór
 * verzending of elke regel nog klopt, respecteert het gekozen kanaal en
 * probeert mislukte verzendingen later opnieuw zonder geslaagde kanalen te herhalen.
 */
class NotificationDispatcher
{
    /** Wachttijd in minuten na de 1e, 2e, 3e... mislukte poging. */
    private const BACKOFF = [2, 10, 30, 60];

    public function __construct(private PushSender $push) {}

    /** @return array{sent: int, cancelled: int, failed: int} */
    public function run(?Carbon $now = null): array
    {
        $now ??= now();
        $stats = ['sent' => 0, 'cancelled' => 0, 'failed' => 0];

        $rows = NotificationMessage::query()
            ->with(['user.pushSubscriptions', 'fixture.competition'])
            ->where('status', 'pending')
            ->where('available_at', '<=', $now)
            ->orderBy('id')
            ->limit(500)
            ->get();

        foreach ($rows->groupBy(fn ($r) => $r->user_id.'|'.($r->fixture_id ?? 0)) as $group) {
            $this->processGroup($group, $now, $stats);
        }

        return $stats;
    }

    private function processGroup(Collection $rows, Carbon $now, array &$stats): void
    {
        /** @var User $user */
        $user = $rows->first()->user;
        /** @var ?Fixture $fixture */
        $fixture = $rows->first()->fixture;
        $overview = $fixture ? FixtureOverview::for($fixture) : null;

        [$relevant, $irrelevant] = $rows->partition(fn ($row) => $this->isRelevant($row, $user, $overview, $now));
        if ($irrelevant->isNotEmpty()) {
            NotificationMessage::query()->whereIn('id', $irrelevant->pluck('id'))
                ->update(['status' => 'cancelled', 'cancel_reason' => 'niet meer relevant']);
            $stats['cancelled'] += $irrelevant->count();
        }
        if ($relevant->isEmpty()) {
            return;
        }

        $ids = $relevant->pluck('id');
        $lines = $relevant->pluck('line')->unique()->values()->all();
        [$title, $subtitle, $url] = $this->describe($fixture);

        $wantEmail = $user->notify_via->wantsEmail();
        $wantPush = $user->notify_via->wantsPush();
        $subs = $user->pushSubscriptions;
        $pushPossible = $this->push->isConfigured() && $subs->isNotEmpty() && Deliverability::canPush($user);

        // Alleen push gekozen, maar geen werkend apparaat: dan toch per e-mail,
        // anders zou het lid niets ontvangen. Dit staat uitgelegd bij Mijn profiel.
        if ($wantPush && ! $pushPossible) {
            $wantPush = false;
            $wantEmail = true;
        }

        $errors = [];
        $channels = [];

        if ($wantEmail && $relevant->contains(fn ($r) => $r->email_sent_at === null)) {
            try {
                if (Deliverability::canEmail($user)) {
                    Mail::to($user->email, $user->name)->send(new FixtureUpdateMail($user, $title, $subtitle, $lines, $url));
                    $channels[] = 'email';
                }
                NotificationMessage::query()->whereIn('id', $ids)->update(['email_sent_at' => $now]);
            } catch (Throwable $e) {
                $errors[] = 'e-mail: '.$e->getMessage();
            }
        } elseif ($wantEmail) {
            $channels[] = 'email';
        }

        if ($wantPush && $relevant->contains(fn ($r) => $r->push_sent_at === null)) {
            try {
                $delivered = $this->push->send($subs, [
                    'title' => $title,
                    'body' => Str::limit(implode(' ', $lines), 200),
                    'url' => parse_url($url, PHP_URL_PATH) ?: '/',
                    'tag' => $fixture ? 'fixture-'.$fixture->id : 'algemeen',
                ]);
                if ($delivered > 0) {
                    $channels[] = 'push';
                    NotificationMessage::query()->whereIn('id', $ids)->update(['push_sent_at' => $now]);
                } else {
                    $errors[] = 'push: op geen enkel apparaat afgeleverd';
                }
            } catch (Throwable $e) {
                $errors[] = 'push: '.$e->getMessage();
            }
        } elseif ($wantPush) {
            $channels[] = 'push';
        }

        if ($errors === []) {
            NotificationMessage::query()->whereIn('id', $ids)->update([
                'status' => 'sent', 'sent_at' => $now, 'last_error' => null,
                'channels_used' => $channels ? implode(',', array_unique($channels)) : 'geen',
            ]);
            $stats['sent'] += $ids->count();

            return;
        }

        $attempts = (int) $relevant->max('attempts') + 1;
        $failed = $attempts >= (int) config('padel.notifications.max_attempts');
        NotificationMessage::query()->whereIn('id', $ids)->update([
            'attempts' => $attempts,
            'last_error' => Str::limit(implode(' | ', $errors), 1000),
            'status' => $failed ? 'failed' : 'pending',
            'available_at' => $now->copy()->addMinutes(self::BACKOFF[min($attempts - 1, count(self::BACKOFF) - 1)]),
        ]);
        Log::warning('Melding niet verstuurd', ['user' => $user->id, 'errors' => $errors, 'definitief' => $failed]);
        $stats['failed'] += $failed ? $ids->count() : 0;
    }

    /** Vlak vóór verzending: klopt deze melding nog? */
    private function isRelevant(NotificationMessage $row, User $user, ?FixtureOverview $o, Carbon $now): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if (! $o) {
            return true;
        }
        $fixture = $o->fixture;
        if (! $fixture->competition->isActive() || $fixture->starts_at->lte($now)) {
            return false;
        }
        if ($row->kind === Notifier::FIXTURE_CANCELLED) {
            return $fixture->isCancelled();
        }
        if ($fixture->isCancelled()) {
            return false;
        }

        return match ($row->kind) {
            Notifier::REMINDER_AVAILABILITY => $o->currentStatusOf($user) === null,
            Notifier::REMINDER_TASK => $o->isSelected($user) && ! $o->pendingWithdrawalOf($user)
                && ($o->isTaskOpen() || ($o->isTaskStale() && $o->task->user_id === $user->id)),
            Notifier::TASK_OPEN => $o->isSelected($user) && $o->isTaskOpen(),
            Notifier::SELECTED => $o->isSelected($user),
            Notifier::DESELECTED => ! $o->isSelected($user),
            Notifier::WITHDRAWAL_REQUESTED => $user->isCaptain()
                && WithdrawalRequest::query()->whereKey($row->subject_id)->where('status', 'pending')->exists(),
            default => true,
        };
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function describe(?Fixture $fixture): array
    {
        if (! $fixture) {
            return [config('padel.app_name'), '', route('home')];
        }

        $subtitle = ucfirst($fixture->dateLabel()).' om '.$fixture->timeLabel();
        if ($place = collect([$fixture->venue_club, $fixture->venue_location])->filter()->join(', ')) {
            $subtitle .= ' – '.$place;
        }
        if (! $fixture->is_home && $fixture->gather_time) {
            $subtitle .= '. Vertrek '.$fixture->gather_time.($fixture->gather_place ? ' bij '.$fixture->gather_place : '');
        }

        return [
            $fixture->shortDateLabel().' · '.$fixture->title(),
            $subtitle,
            route('fixtures.show', $fixture),
        ];
    }
}
