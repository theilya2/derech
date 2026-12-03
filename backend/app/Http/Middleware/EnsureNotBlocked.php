<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotBlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isBlocked()) {
            $request->user()->currentAccessToken()?->delete();
            abort(403, __('rides.account_blocked'));
        }

        return $next($request);
    }
}
