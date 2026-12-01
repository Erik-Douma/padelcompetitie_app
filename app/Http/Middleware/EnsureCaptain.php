<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCaptain
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isCaptain(), 403, 'Alleen de aanvoerder heeft toegang tot dit onderdeel.');

        return $next($request);
    }
}
