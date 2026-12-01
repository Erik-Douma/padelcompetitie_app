<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

class TeamController extends Controller
{
    public function index()
    {
        return view('team.index', ['members' => User::query()->active()->ordered()->get()]);
    }

    /** Profielfoto's staan buiten public/ en zijn alleen voor ingelogde leden. */
    public function photo(User $user)
    {
        $disk = Storage::disk('local');
        abort_unless($user->photo_path && $disk->exists($user->photo_path), 404);

        return response()->file($disk->path($user->photo_path), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
