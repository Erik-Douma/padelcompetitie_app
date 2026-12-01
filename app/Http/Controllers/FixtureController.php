<?php

namespace App\Http\Controllers;

use App\Enums\AvailabilityStatus;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\User;
use App\Services\AvailabilityService;
use App\Services\TaskService;
use App\Services\WithdrawalService;
use App\Support\FixtureOverview;
use App\Support\RuleViolation;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FixtureController extends Controller
{
    public function index()
    {
        $competition = Competition::current();
        $members = User::query()->active()->ordered()->get();
        $overviews = $competition
            ? $competition->fixtures()->get()->map(fn ($f) => new FixtureOverview($f, $members))
            : collect();

        [$past, $upcoming] = $overviews->partition(fn (FixtureOverview $o) => $o->fixture->isPast());

        return view('fixtures.index', [
            'competition' => $competition,
            'upcoming' => $upcoming->values(),
            'past' => $past->reverse()->values(),
            'hasArchive' => Competition::query()->archived()->exists(),
        ]);
    }

    public function show(Fixture $fixture)
    {
        return view('fixtures.show', ['o' => FixtureOverview::for($fixture), 'fixture' => $fixture]);
    }

    public function availability(Request $request, Fixture $fixture, AvailabilityService $service)
    {
        $data = $request->validate(['status' => ['required', Rule::enum(AvailabilityStatus::class)]]);
        $service->set($request->user(), $fixture, AvailabilityStatus::from($data['status']));

        return back()->with('status', 'Je beschikbaarheid is opgeslagen.');
    }

    public function claimTask(Request $request, Fixture $fixture, TaskService $service)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);
        $task = $service->claim($request->user(), $fixture, $data['note'] ?? null);

        return back()->with('status', $task->type->value === 'driver' ? 'Top, jij rijdt!' : 'Top, jij regelt de hapjes!');
    }

    public function releaseTask(Request $request, Fixture $fixture, TaskService $service)
    {
        $service->release($request->user(), $fixture);

        return back()->with('status', 'Je hebt de taak teruggegeven. De anderen zien dat hij weer open staat.');
    }

    public function requestWithdrawal(Request $request, Fixture $fixture, WithdrawalService $service)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $user = $request->user();

        if ($user->isCaptain()) {
            // De aanvoerder verwerkt zijn eigen afmelding direct.
            $service->processDirect($user, $fixture, $user, $data['reason'] ?? null);

            return back()->with('status', 'Je afmelding is verwerkt. Kies een vervanger.');
        }

        $service->request($user, $fixture, $data['reason'] ?? null);

        return back()->with('status', 'Je afmelding is doorgegeven. De aanvoerder verwerkt hem en zoekt een vervanger.');
    }

    public function cancelWithdrawal(Request $request, Fixture $fixture, WithdrawalService $service)
    {
        $pending = $fixture->withdrawalRequests()->where('user_id', $request->user()->id)->where('status', 'pending')->first()
            ?? throw new RuleViolation('Er staat geen afmelding van jou open.');
        $service->cancel($request->user(), $pending);

        return back()->with('status', 'Je afmeldverzoek is ingetrokken. Je blijft gewoon in de selectie.');
    }
}
