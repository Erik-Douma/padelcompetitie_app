<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\User;
use App\Support\FixtureOverview;

/** Eerdere competities blijven raadpleegbaar, met hun eigen teamnaam en programma. */
class ArchiveController extends Controller
{
    public function index()
    {
        return view('archive.index', [
            'competitions' => Competition::query()->archived()->withCount('fixtures')->orderByDesc('archived_at')->get(),
        ]);
    }

    public function show(Competition $competition)
    {
        if ($competition->isActive()) {
            return redirect()->route('fixtures.index');
        }
        $members = User::query()->ordered()->get();

        return view('archive.show', [
            'competition' => $competition,
            'overviews' => $competition->fixtures()->get()->map(fn ($f) => new FixtureOverview($f, $members)),
        ]);
    }
}
