<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\Fixture;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\FixtureService;
use App\Services\SelectionService;
use App\Services\WithdrawalService;
use App\Support\RuleViolation;
use Illuminate\Http\Request;

class FixtureController extends Controller
{
    public function __construct(private FixtureService $fixtures) {}

    public function create()
    {
        $competition = Competition::current() ?? throw new RuleViolation('Maak eerst een actieve competitie aan.');

        return view('admin.fixtures.form', ['fixture' => new Fixture(['is_home' => true]), 'competition' => $competition]);
    }

    public function store(Request $request)
    {
        $competition = Competition::current() ?? throw new RuleViolation('Maak eerst een actieve competitie aan.');
        $fixture = $this->fixtures->create($request->user(), $competition, $this->validated($request));

        return redirect()->route('fixtures.show', $fixture)->with('status', 'Wedstrijd toegevoegd.');
    }

    public function edit(Fixture $fixture)
    {
        return view('admin.fixtures.form', ['fixture' => $fixture, 'competition' => $fixture->competition]);
    }

    public function update(Request $request, Fixture $fixture)
    {
        $this->fixtures->update($request->user(), $fixture, $this->validated($request));

        return redirect()->route('fixtures.show', $fixture)->with('status', 'Wedstrijd opgeslagen. Betrokken spelers krijgen bericht van belangrijke wijzigingen.');
    }

    public function cancel(Request $request, Fixture $fixture)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $this->fixtures->cancel($request->user(), $fixture, $data['reason'] ?? null);

        return redirect()->route('fixtures.show', $fixture)->with('status', 'Wedstrijd afgelast. Betrokken spelers krijgen bericht.');
    }

    public function reinstate(Request $request, Fixture $fixture)
    {
        $this->fixtures->reinstate($request->user(), $fixture);

        return redirect()->route('fixtures.show', $fixture)->with('status', 'Afgelasting ingetrokken. Iedereen wordt gevraagd opnieuw te bevestigen.');
    }

    public function selection(Request $request, Fixture $fixture, SelectionService $selection)
    {
        $data = $request->validate([
            'players' => ['array', 'max:'.config('padel.team_size')],
            'players.*' => ['integer'],
        ], ['players.max' => 'Je kunt maximaal '.config('padel.team_size').' spelers selecteren.']);

        $selection->setSelection($request->user(), $fixture, $data['players'] ?? []);
        $n = count($data['players'] ?? []);
        $size = config('padel.team_size');

        return back()->with('status', $n === $size
            ? 'Selectie opgeslagen: compleet.'
            : "Selectie opgeslagen: {$n} van {$size} spelers. Let op, de selectie is nog niet compleet.");
    }

    public function confirmSelection(Request $request, Fixture $fixture, SelectionService $selection)
    {
        $selection->confirm($request->user(), $fixture);

        return back()->with('status', 'Selectie bevestigd voor de nieuwe datum.');
    }

    public function withdrawDirect(Request $request, Fixture $fixture, User $user, WithdrawalService $withdrawals)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $withdrawals->processDirect($request->user(), $fixture, $user, $data['reason'] ?? null);

        return back()->with('status', "Afmelding van {$user->name} verwerkt. Er is een plek vrij in de selectie.");
    }

    public function processWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $withdrawals)
    {
        $withdrawals->process($request->user(), $withdrawal);

        return redirect()->route('fixtures.show', $withdrawal->fixture_id)
            ->with('status', "Afmelding van {$withdrawal->user->name} verwerkt. Kies een vervanger.");
    }

    public function rejectWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $withdrawals)
    {
        $withdrawals->reject($request->user(), $withdrawal);

        return back()->with('status', 'Afmelding niet doorgevoerd; de speler blijft in de selectie.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'opponent' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'is_home' => ['required', 'boolean'],
            'venue_club' => ['nullable', 'string', 'max:150'],
            'venue_location' => ['nullable', 'string', 'max:150'],
            'venue_address' => ['nullable', 'string', 'max:250'],
            'gather_time' => ['nullable', 'date_format:H:i'],
            'gather_place' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'knltb_url' => ['nullable', 'url:https', 'max:500'],
            'external_id' => ['nullable', 'string', 'max:64'],
        ]);
    }
}
