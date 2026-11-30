<!DOCTYPE html>
<html class="scroll-smooth scroll-pt-24" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#101B31">

    @php
        $homeCanonical = route('home').'?locale='.app()->getLocale();
        $homeAlternates = collect(config('bookresa.locales', ['en', 'ar']))
            ->map(fn (string $locale): array => [
                'locale' => $locale,
                'url' => route('home').'?locale='.$locale,
            ])
            ->all();
    @endphp

    <x-seo
        :title="__('app.home_ui.meta_title')"
        :description="__('app.home_ui.meta_description')"
        :canonical="$homeCanonical"
        :alternates="$homeAlternates"
        :og-image="asset('logo.png')"
        :json-ld="[
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => config('bookresa.name', 'BookResa'),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'description' => __('app.home_ui.meta_description'),
            'url' => $homeCanonical,
        ]"
    />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="br-public-page min-h-screen antialiased">
    <header class="br-site-header sticky top-0 z-50">
        <div class="br-header-inner">
            <a href="{{ route('home') }}" class="br-site-brand" aria-label="BookResa">
                <img src="{{ asset('logo.png') }}" alt="BookResa" width="707" height="353" fetchpriority="high" decoding="async" class="br-logo-light">
                <img src="{{ asset('logodark.png') }}" alt="BookResa" width="707" height="353" decoding="async" class="br-logo-dark">
            </a>

            <nav class="br-primary-nav hidden lg:flex" aria-label="{{ __('app.home_ui.primary_navigation') }}">
                <a href="#how-it-works">{{ __('app.home_ui.how_it_works') }}</a>
                <a href="#features">{{ __('app.home_ui.features') }}</a>
                <a href="#for-businesses">{{ __('app.home_ui.for_businesses') }}</a>
                <a href="#faq">{{ __('app.home_ui.faq') }}</a>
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
                    <a href="#how-it-works">{{ __('app.home_ui.how_it_works') }}</a>
                    <a href="#features">{{ __('app.home_ui.features') }}</a>
                    <a href="#for-businesses">{{ __('app.home_ui.for_businesses') }}</a>
                    <a href="#faq">{{ __('app.home_ui.faq') }}</a>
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
        <div class="br-footer-main">
            <div class="br-footer-brand-block">
                <a href="{{ route('home') }}" class="br-footer-brand" aria-label="BookResa">
                    <img src="{{ asset('logo.png') }}" alt="BookResa" width="707" height="353" loading="lazy" decoding="async" class="br-logo-light">
                    <img src="{{ asset('logodark.png') }}" alt="BookResa" width="707" height="353" loading="lazy" decoding="async" class="br-logo-dark">
                </a>
                <p>{{ __('app.home_ui.footer_text') }}</p>
            </div>
            <div class="br-footer-links">
                <a href="#how-it-works">{{ __('app.home_ui.how_it_works') }}</a>
                <a href="#features">{{ __('app.home_ui.features') }}</a>
                <a href="#faq">{{ __('app.home_ui.faq') }}</a>
                <a href="{{ route('login') }}">{{ __('app.home_ui.login') }}</a>
                <a href="{{ route('register') }}">{{ __('app.home_ui.get_started') }}</a>
            </div>
        </div>
        <div class="br-footer-bottom">
            <span>© {{ now()->year }} BookResa. {{ __('app.home_ui.footer_text') }}</span>
            <span class="br-footer-note">{{ app()->getLocale() === 'ar' ? 'مصمم لإدارة أفضل، كل يوم.' : 'Designed for better operations, every day.' }}</span>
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
