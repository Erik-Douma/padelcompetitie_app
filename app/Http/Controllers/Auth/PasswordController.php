<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountMailer;
use App\Services\AccountTokens;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    public function forgot()
    {
        return view('auth.forgot');
    }

    /** Altijd hetzelfde antwoord, zodat niet te achterhalen is welke adressen bestaan. */
    public function sendLink(Request $request, AccountTokens $tokens, AccountMailer $mailer)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::query()->where('email', Str::lower(trim($data['email'])))->where('is_active', true)->first();

        if ($user) {
            $type = $user->hasPassword() ? AccountTokens::RESET : AccountTokens::INVITE;
            $token = $tokens->issue($user, $type);
            try {
                $type === AccountTokens::RESET ? $mailer->reset($user, $token) : $mailer->invite($user, $token, $user);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return back()->with('status', 'Als dit adres bij ons bekend is, ontvang je binnen enkele minuten een e-mail met een link.');
    }

    public function showSetup(Request $request, string $token, AccountTokens $tokens)
    {
        $record = $tokens->findValid($token);

        return view('auth.setup', [
            'token' => $token,
            'record' => $record,
            'isInvite' => $record?->type === AccountTokens::INVITE,
        ]);
    }

    public function setup(Request $request, string $token, AccountTokens $tokens)
    {
        $record = $tokens->findValid($token);
        if (! $record) {
            return redirect()->route('password.setup', $token);
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $tokens->consume($record, $data['password']);

        Auth::logout();
        Auth::login($user, remember: true);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('home')->with('status', 'Je wachtwoord is ingesteld. Welkom!');
    }
}
