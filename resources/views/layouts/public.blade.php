<!DOCTYPE html>
<html class="scroll-smooth scroll-pt-20" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#101B31">
    <link rel="icon" type="image/png" href="{{ asset('icondark.png') }}">

    @php
        $pageTitle = trim((string) $__env->yieldContent('seo_title'));
        $pageDescription = trim((string) $__env->yieldContent('seo_description'));
        $pageRobots = trim((string) $__env->yieldContent('seo_robots'));
        $pageUrl = request()->url();
        $pageCanonical = $pageUrl.'?locale='.app()->getLocale();
        $pageAlternates = collect(config('bookresa.locales', ['en', 'ar']))
            ->map(fn (string $locale): array => [
                'locale' => $locale,
                'url' => $pageUrl.'?locale='.$locale,
            ])
            ->all();
        $brandName = config('bookresa.name', 'BookResa');
        $siteUrl = rtrim((string) config('bookresa.seo.canonical_url', route('home')), '/').'/';
        $organizationId = $siteUrl.'#organization';
        $websiteId = $siteUrl.'#website';
        $seoTitle = $pageTitle !== '' ? $pageTitle : __('app.home_ui.meta_title');
        $seoDescription = $pageDescription !== '' ? $pageDescription : __('app.home_ui.meta_description');
        $structuredData = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $organizationId,
                    'name' => $brandName,
                    'alternateName' => 'Book Resa',
                    'url' => $siteUrl,
                    'description' => __('app.home_ui.meta_description'),
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => asset('icondark.png'),
                    ],
                ],
                [
                    '@type' => 'SoftwareApplication',
                    '@id' => $siteUrl.'#software',
                    'name' => $brandName,
                    'alternateName' => 'Book Resa',
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'url' => $siteUrl,
                    'description' => __('app.home_ui.meta_description'),
                    'publisher' => ['@id' => $organizationId],
                ],
                [
                    '@type' => 'WebPage',
                    '@id' => $pageCanonical.'#webpage',
                    'url' => $pageCanonical,
                    'name' => $seoTitle,
                    'description' => $seoDescription,
                    'inLanguage' => app()->getLocale(),
                    'isPartOf' => ['@id' => $websiteId],
                    'about' => ['@id' => $siteUrl.'#software'],
                ],
            ],
        ];

        if (request()->routeIs('home')) {
            $structuredData['@graph'][] = [
                '@type' => 'WebSite',
                '@id' => $websiteId,
                'url' => $siteUrl,
                'name' => $brandName,
                'alternateName' => ['Book Resa', 'bookresa.com'],
                'publisher' => ['@id' => $organizationId],
                'inLanguage' => app()->getLocale(),
            ];
        }

        $breadcrumbLabel = match (true) {
            request()->routeIs('features') => __('public.nav.product'),
            request()->routeIs('pricing') => __('public.nav.pricing'),
            request()->routeIs('solutions') => __('public.nav.solutions'),
            request()->routeIs('about') => __('public.nav.about'),
            request()->routeIs('contact') => __('public.nav.contact'),
            request()->routeIs('faq') => __('public.nav.faq'),
            default => null,
        };

        if ($breadcrumbLabel !== null) {
            $structuredData['@graph'][] = [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => __('public.nav.home'),
                        'item' => $siteUrl.'?locale='.app()->getLocale(),
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $breadcrumbLabel,
                        'item' => $pageCanonical,
                    ],
                ],
            ];
        }
    @endphp

    <x-seo
        :title="$seoTitle"
        :description="$seoDescription"
        :canonical="$pageCanonical"
        :alternates="$pageAlternates"
        :og-image="asset('logo.png')"
        :robots="$pageRobots !== '' ? $pageRobots : 'index,follow'"
        :json-ld="$structuredData"
/>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('public.partials.styles')
    <link rel="stylesheet" href="{{ asset('css/bookresa-premium-site.css') }}?v=20261202-8">
    @if (app()->getLocale() === 'ar')
        <link rel="preload" href="{{ asset('fonts/alexandria-arabic.woff2') }}?v=20261202-2" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="{{ asset('css/bookresa-arabic-font.css') }}?v=20261202-2">
    @endif
    @stack('styles')
</head>
<body class="br-public-page min-h-screen antialiased {{ request()->routeIs('home') ? 'br-home-page' : '' }} {{ request()->routeIs('about', 'features', 'pricing', 'solutions', 'contact', 'faq') ? 'br-marketing-page' : '' }}">
    <header class="br-site-header sticky top-0 z-50">
        <div class="br-header-inner">
            <a href="{{ route('home') }}" class="br-site-brand" aria-label="BookResa">
                <img src="{{ asset('logo.png') }}" alt="BookResa" width="707" height="353" fetchpriority="high" decoding="async" class="br-logo-light">
                <img src="{{ asset('logodark.png') }}" alt="BookResa" width="707" height="353" decoding="async" class="br-logo-dark">
            </a>

            <nav class="br-primary-nav hidden lg:flex" aria-label="{{ __('app.home_ui.primary_navigation') }}">

                <a href="{{ route('features', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('features') ? 'page' : 'false' }}">{{ __('public.nav.product') }}</a>
                <a href="{{ route('pricing', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('pricing') ? 'page' : 'false' }}">{{ __('public.nav.pricing') }}</a>
                <a href="{{ route('solutions', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('solutions') ? 'page' : 'false' }}">{{ __('public.nav.solutions') }}</a>
                <a href="{{ route('about', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('about') ? 'page' : 'false' }}">{{ __('public.nav.about') }}</a>
                <a href="{{ route('contact', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('contact') ? 'page' : 'false' }}">{{ __('public.nav.contact') }}</a>
                <a href="{{ route('faq', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('faq') ? 'page' : 'false' }}">{{ __('public.nav.faq') }}</a>
            </nav>

            <div class="br-header-actions hidden lg:flex">
                <x-locale-switcher />
                <x-theme-toggle />
                <a href="{{ route('login') }}" class="br-login-link">{{ __('app.home_ui.login') }}</a>
                <a href="{{ route('register') }}" class="br-header-cta">{{ __('app.home_ui.get_started') }}</a>
            </div>

            <button type="button"
                    class="br-mobile-toggle ms-auto lg:hidden"
                    data-bookresa-public-menu
                    aria-expanded="false"
                    aria-controls="bookresa-public-menu"
                    aria-label="{{ __('app.home_ui.open_navigation') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>
        </div>

        <div id="bookresa-public-menu" class="br-mobile-menu hidden" data-bookresa-public-menu-panel aria-hidden="true">
            <div class="br-mobile-menu-inner">
                <nav class="br-mobile-nav" aria-label="{{ __('app.home_ui.primary_navigation') }}">

                <a href="{{ route('features', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('features') ? 'page' : 'false' }}">{{ __('public.nav.product') }}</a>
                <a href="{{ route('pricing', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('pricing') ? 'page' : 'false' }}">{{ __('public.nav.pricing') }}</a>
                <a href="{{ route('solutions', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('solutions') ? 'page' : 'false' }}">{{ __('public.nav.solutions') }}</a>
                <a href="{{ route('about', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('about') ? 'page' : 'false' }}">{{ __('public.nav.about') }}</a>
                <a href="{{ route('contact', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('contact') ? 'page' : 'false' }}">{{ __('public.nav.contact') }}</a>
                <a href="{{ route('faq', ['locale' => app()->getLocale()]) }}" aria-current="{{ request()->routeIs('faq') ? 'page' : 'false' }}">{{ __('public.nav.faq') }}</a>
            </nav>
                <div class="br-mobile-menu-bottom">
                    <div class="flex items-center gap-2">
                        <x-locale-switcher />
                        <x-theme-toggle />
                    </div>
                    <div class="br-mobile-account-actions">
                        <a href="{{ route('login') }}" class="br-mobile-login">{{ __('app.home_ui.login') }}</a>
                        <a href="{{ route('register') }}" class="br-header-cta">{{ __('app.home_ui.get_started') }}</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    @if (session('status'))
        <div class="border-b border-emerald-200 bg-emerald-50 dark:border-emerald-900/70 dark:bg-emerald-950/30">
            <div class="mx-auto max-w-7xl px-4 py-3 text-sm font-semibold text-emerald-800 dark:text-emerald-200 sm:px-6 lg:px-8" role="status">
                {{ session('status') }}
            </div>
        </div>
    @endif

    @yield('content')

    <footer class="br-site-footer">
        <div class="br-footer-main br-footer-columns">
            <div class="br-footer-brand-block">
                <a href="{{ route('home') }}" class="br-footer-brand" aria-label="BookResa">
                    <img src="{{ asset('logo.png') }}" alt="BookResa" width="707" height="353" loading="lazy" decoding="async" class="br-logo-light">
                    <img src="{{ asset('logodark.png') }}" alt="BookResa" width="707" height="353" loading="lazy" decoding="async" class="br-logo-dark">
                </a>
                <p>{{ __('app.home_ui.footer_text') }}</p>
            </div>
            <div class="br-footer-group">
                <h2>{{ __('public.footer.product') }}</h2>
                <a href="{{ route('features', ['locale' => app()->getLocale()]) }}">{{ __('public.nav.product') }}</a>
                <a href="{{ route('pricing', ['locale' => app()->getLocale()]) }}">{{ __('public.nav.pricing') }}</a>
                <a href="{{ route('solutions', ['locale' => app()->getLocale()]) }}">{{ __('public.nav.solutions') }}</a>
                <a href="{{ route('home') }}#how-it-works">{{ __('app.home_ui.how_it_works') }}</a>
                <a href="{{ route('faq', ['locale' => app()->getLocale()]) }}">{{ __('public.nav.faq') }}</a>
            </div>
            <div class="br-footer-group">
                <h2>{{ __('public.footer.company') }}</h2>
                <a href="{{ route('about', ['locale' => app()->getLocale()]) }}">{{ __('public.footer.about') }}</a>
                <a href="{{ route('contact', ['locale' => app()->getLocale()]) }}">{{ __('public.footer.contact') }}</a>
            </div>
            <div class="br-footer-group">
                <h2>{{ __('public.footer.workspace') }}</h2>
                <a href="{{ route('login') }}">{{ __('app.home_ui.login') }}</a>
                <a href="{{ route('register') }}">{{ __('app.home_ui.get_started') }}</a>
            </div>
        </div>
        <div class="br-footer-bottom">
            <span>© {{ now()->year }} BookResa. {{ __('public.footer.rights') }}</span>
            <span class="br-footer-note">{{ __('public.footer.tagline') }}</span>
        </div>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const navButton = document.querySelector('[data-bookresa-public-menu]');
            const navPanel = document.querySelector('[data-bookresa-public-menu-panel]');
            const firstNavLink = navPanel?.querySelector('a');
            const desktopQuery = window.matchMedia('(min-width: 1024px)');

            if (!navButton || !navPanel) {
                return;
            }

            const setNavOpen = (open, restoreFocus = true) => {
                navPanel.classList.toggle('hidden', !open);
                navPanel.classList.toggle('is-open', open);
                navPanel.setAttribute('aria-hidden', open ? 'false' : 'true');
                navButton.setAttribute('aria-expanded', open ? 'true' : 'false');
                navButton.setAttribute(
                    'aria-label',
                    open
                        ? @json(__('app.home_ui.close_navigation'))
                        : @json(__('app.home_ui.open_navigation'))
                );

                if (open) {
                    firstNavLink?.focus();
                } else if (restoreFocus) {
                    navButton.focus();
                }
            };

            navButton.addEventListener('click', () => {
                setNavOpen(navPanel.classList.contains('hidden'));
            });

            navPanel.querySelectorAll('a').forEach((link) => {
                link.addEventListener('click', () => setNavOpen(false, false));
            });

            desktopQuery.addEventListener('change', (event) => {
                if (event.matches) {
                    setNavOpen(false, false);
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !navPanel.classList.contains('hidden')) {
                    setNavOpen(false);
                }
            });
        });
    </script>
</body>
</html>
