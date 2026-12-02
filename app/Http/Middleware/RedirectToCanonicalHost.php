<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction()) {
            return $next($request);
        }

        $canonicalUrl = (string) config('bookresa.seo.canonical_url', 'https://bookresa.com');
        $canonicalHost = parse_url($canonicalUrl, PHP_URL_HOST);
        $canonicalScheme = parse_url($canonicalUrl, PHP_URL_SCHEME) ?: 'https';

        if (! is_string($canonicalHost) || $canonicalHost === '') {
            return $next($request);
        }

        if (strtolower($request->getHost()) === strtolower($canonicalHost)) {
            return $next($request);
        }

        $target = $canonicalScheme.'://'.$canonicalHost.$request->getRequestUri();
        $status = in_array($request->method(), ['GET', 'HEAD'], true) ? 301 : 308;

        return redirect()->to($target, $status);
    }
}
