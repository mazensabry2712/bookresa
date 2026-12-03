<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Plan;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

final class SeoController
{
    public function sitemap(): Response
    {
        $xml = Cache::remember(
            'bookresa:sitemap:xml:v6',
            now()->addMinutes(10),
            function (): string {
                $urls = collect();
                $locales = array_values(config('bookresa.locales', ['en', 'ar']));
                $defaultLocale = (string) config('bookresa.default_locale', 'en');

                $routeNames = ['home', 'features'];

                if (Plan::query()->selectable()->active()->exists()) {
                    $routeNames[] = 'pricing';
                }

                $routeNames = [...$routeNames, 'solutions', 'about', 'contact', 'faq'];

                foreach ($routeNames as $routeName) {
                    $baseUrl = route($routeName);
                    $alternates = collect($locales)
                        ->mapWithKeys(fn (string $locale): array => [
                            $locale => $baseUrl.'?locale='.$locale,
                        ])
                        ->all();
                    $alternates['x-default'] = $alternates[$defaultLocale]
                        ?? collect($alternates)->first();

                    foreach ($locales as $locale) {
                        $urls->push([
                            'loc' => $alternates[$locale],
                            'alternates' => $alternates,
                        ]);
                    }
                }

                Tenant::query()
                    ->where('status', TenantStatus::Active)
                    ->whereHas('profile', fn ($query) => $query->withoutGlobalScope('tenant'))
                    ->whereHas('services', fn ($query) => $query
                        ->withoutGlobalScope('tenant')
                        ->where('is_active', true))
                    ->orderBy('id')
                    ->get(['slug', 'updated_at'])
                    ->each(function (Tenant $tenant) use ($urls, $locales, $defaultLocale): void {
                        $baseUrl = route('public.booking.canonical.show', ['tenant' => $tenant->slug]);
                        $alternates = collect($locales)
                            ->mapWithKeys(fn (string $locale): array => [
                                $locale => $baseUrl.'?locale='.$locale,
                            ])
                            ->all();
                        $alternates['x-default'] = $alternates[$defaultLocale]
                            ?? collect($alternates)->first();

                        foreach ($locales as $locale) {
                            $urls->push([
                                'loc' => $alternates[$locale],
                                'lastmod' => $tenant->updated_at?->toAtomString(),
                                'alternates' => $alternates,
                            ]);
                        }
                    });

                return view('seo.sitemap', ['urls' => $urls])->render();
            },
        );

        return response($xml)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function robots(): Response
    {
        $content = implode(PHP_EOL, [
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard/',
            'Disallow: /admin/',
            'Disallow: /onboarding/',
            'Disallow: /payments/',
            'Disallow: /webhooks/',
            'Sitemap: '.route('sitemap'),
            '',
        ]);

        return response($content)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
