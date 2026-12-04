<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Enums\MembershipStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureDemoAccountReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $belongsToDemoWorkspace = $user?->tenantMemberships()
            ->where('status', MembershipStatus::Active->value)
            ->whereHas('tenant', fn ($query) => $query->where('settings->demo->enabled', true))
            ->exists() ?? false;

        if (
            $belongsToDemoWorkspace
            && ! $request->isMethodSafe()
            && ! $request->routeIs('logout')
        ) {
            abort(Response::HTTP_FORBIDDEN, 'The shared demo account cannot change account security or profile settings.');
        }

        return $next($request);
    }
}
