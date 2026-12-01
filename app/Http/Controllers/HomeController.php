<?php

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Support\FixtureOverview;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __invoke(Request $request)
    {
        $competition = Competition::current();
        $members = User::query()->active()->ordered()->get();
        $next = null;
        $later = collect();

        if ($competition) {
            $upcoming = $competition->fixtures()->upcoming()->get();
            $nextFixture = $upcoming->first(fn ($f) => ! $f->isCancelled()) ?? $upcoming->first();
            $next = $nextFixture ? new FixtureOverview($nextFixture, $members) : null;
            $later = $upcoming->reject(fn ($f) => $f->is($nextFixture))->take(3)
                ->map(fn ($f) => new FixtureOverview($f, $members));
        }

        $pendingWithdrawals = $request->user()->isCaptain()
            ? WithdrawalRequest::query()->with(['user', 'fixture'])->where('status', 'pending')
                ->whereHas('fixture', fn ($q) => $q->where('starts_at', '>', now()))->get()
            : collect();

        return view('home', compact('competition', 'next', 'later', 'pendingWithdrawals'));
    }
}
