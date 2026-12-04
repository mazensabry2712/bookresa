<?php

namespace App\Http\Middleware;

use App\Domain\Tenant\Services\CurrentTenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureDemoWorkspaceReadOnly
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe() || $request->user() === null || $this->currentTenant->get() === null) {
            return $next($request);
        }

        abort_if(
            $request->user()->hasRole('demo_viewer'),
            Response::HTTP_FORBIDDEN,
            'This demonstration workspace is read-only.',
        );

        return $next($request);
    }
}
