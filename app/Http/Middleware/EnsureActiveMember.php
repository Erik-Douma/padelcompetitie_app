<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Een gedeactiveerd lid wordt direct uitgelogd, ook via 'ingelogd blijven'. */
class EnsureActiveMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && (! $user->is_active || ! $user->hasPassword())) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Je account is niet (meer) actief. Neem contact op met de aanvoerder.']);
        }

        return $next($request);
    }
}
