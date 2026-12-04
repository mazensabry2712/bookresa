<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureDemoAccountReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->user()?->hasRole('demo_viewer')
            && ! $request->isMethodSafe()
            && ! $request->routeIs('logout')
        ) {
            abort(Response::HTTP_FORBIDDEN, 'The shared demo account cannot change account security or profile settings.');
        }

        return $next($request);
    }
}
