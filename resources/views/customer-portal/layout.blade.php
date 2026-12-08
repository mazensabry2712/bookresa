<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <x-seo
        :title="__('customer_portal.title')"
        :description="__('customer_portal.description')"
        robots="noindex,nofollow,noarchive"
        og-type="website"
    />
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/bookresa-premium-site.css') }}?v=20261202-8">
    @if (app()->getLocale() === 'ar')
        <link rel="preload" href="{{ asset('fonts/alexandria-arabic.woff2') }}?v=20261202-2" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="{{ asset('css/bookresa-arabic-font.css') }}?v=20261202-2">
    @endif
</head>
<body class="min-h-screen bg-slate-50 text-slate-950 antialiased dark:bg-slate-950 dark:text-white">
    <header class="sticky top-0 z-30 border-b border-slate-200/80 bg-white/90 backdrop-blur-xl dark:border-slate-800 dark:bg-slate-950/90">
        <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ auth('customer')->check() ? route('customer.portal.dashboard') : route('customer.portal.login') }}"
               class="flex shrink-0 items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-navy text-sm font-extrabold text-white">B</span>
                <span class="text-sm font-extrabold tracking-tight">BookResa</span>
                <span class="hidden border-s border-slate-200 ps-3 text-xs font-semibold text-slate-500 dark:border-slate-700 sm:inline">{{ __('customer_portal.portal_label') }}</span>
            </a>

            <div class="flex items-center gap-2">
                @if (auth('customer')->check())
                    <nav class="hidden items-center gap-1 sm:flex" aria-label="{{ __('customer_portal.navigation') }}">
                        <a href="{{ route('customer.portal.dashboard') }}"
                           class="rounded-xl px-3 py-2 text-sm font-semibold {{ request()->routeIs('customer.portal.dashboard') ? 'bg-indigo-50 text-brand-indigo dark:bg-indigo-950/40 dark:text-indigo-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                            {{ __('customer_portal.overview') }}
                        </a>
                        <a href="{{ route('customer.portal.bookings') }}"
                           class="rounded-xl px-3 py-2 text-sm font-semibold {{ request()->routeIs('customer.portal.bookings') ? 'bg-indigo-50 text-brand-indigo dark:bg-indigo-950/40 dark:text-indigo-300' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' }}">
                            {{ __('customer_portal.my_bookings') }}
                        </a>
                    </nav>
                    <form method="POST" action="{{ route('customer.portal.logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800 sm:text-sm">
                            {{ __('customer_portal.sign_out') }}
                        </button>
                    </form>
                @else
                    <a href="{{ route('customer.portal.login') }}" class="inline-flex min-h-10 items-center justify-center rounded-xl bg-brand-indigo px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-600">
                        {{ __('customer_portal.sign_in') }}
                    </a>
                @endif
                <x-locale-switcher />
                <x-theme-toggle />
            </div>
        </div>
        @if (auth('customer')->check())
            <nav class="mx-auto flex max-w-7xl gap-2 px-4 pb-3 sm:hidden" aria-label="{{ __('customer_portal.mobile_navigation') }}">
                <a href="{{ route('customer.portal.dashboard') }}" class="rounded-lg px-3 py-2 text-xs font-semibold {{ request()->routeIs('customer.portal.dashboard') ? 'bg-indigo-50 text-brand-indigo dark:bg-indigo-950/40 dark:text-indigo-300' : 'text-slate-500' }}">{{ __('customer_portal.overview') }}</a>
                <a href="{{ route('customer.portal.bookings') }}" class="rounded-lg px-3 py-2 text-xs font-semibold {{ request()->routeIs('customer.portal.bookings') ? 'bg-indigo-50 text-brand-indigo dark:bg-indigo-950/40 dark:text-indigo-300' : 'text-slate-500' }}">{{ __('customer_portal.my_bookings') }}</a>
            </nav>
        @endif
    </header>

    <main class="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 sm:py-10 lg:px-8">
        @if (session('status'))
            <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200" role="status">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200" role="alert">
                <ul class="space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="border-t border-slate-200/80 py-6 text-center text-xs text-slate-400 dark:border-slate-800">
        © {{ now()->year }} BookResa · {{ __('customer_portal.footer') }}
    </footer>
</body>
</html>
