<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Services\CompetitionService;
use Illuminate\Http\Request;

class CompetitionController extends Controller
{
    public function __construct(private CompetitionService $competitions) {}

    public function index()
    {
        return view('admin.competitions.index', [
            'competitions' => Competition::query()->withCount('fixtures')
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderByDesc('created_at')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.competitions.form', [
            'competition' => new Competition,
            'current' => Competition::current(),
        ]);
    }

    public function store(Request $request)
    {
        $competition = $this->competitions->create($request->user(), $this->validated($request), $request->boolean('activate'));

        return redirect()->route('admin.competitions.index')->with('status', "Competitie {$competition->label()} is aangemaakt"
            .($competition->isActive() ? ' en actief.' : '.'));
    }

    public function edit(Competition $competition)
    {
        return view('admin.competitions.form', ['competition' => $competition, 'current' => Competition::current()]);
    }

    public function update(Request $request, Competition $competition)
    {
        $this->competitions->update($request->user(), $competition, $this->validated($request));

        return redirect()->route('admin.competitions.index')->with('status', 'Competitie opgeslagen.');
    }

    public function archive(Request $request, Competition $competition)
    {
        $this->competitions->archive($request->user(), $competition);

        return redirect()->route('admin.competitions.index')->with('status', "{$competition->label()} is gearchiveerd. Het programma blijft raadpleegbaar in het archief.");
    }

    public function activate(Request $request, Competition $competition)
    {
        $this->competitions->activate($request->user(), $competition);

        return redirect()->route('admin.competitions.index')->with('status', "{$competition->label()} is nu de actieve competitie.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'season' => ['required', 'string', 'max:32'],
            'team_name' => ['required', 'string', 'max:100'],
            'knltb_league_id' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/'],
            'knltb_team_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9-]+$/'],
            'knltb_url' => ['nullable', 'url:https', 'max:500'],
        ]);
    }
}
