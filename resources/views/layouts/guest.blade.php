<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E2A44">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <link rel="icon" type="image/png" href="{{ asset('icondark.png') }}">
    <title>@yield('title', 'BookResa')</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/bookresa-premium-site.css') }}?v=20261202-1">
    @if (app()->getLocale() === 'ar')
        <link rel="preload" href="{{ asset('fonts/alexandria-arabic.woff2') }}?v=20261202-2" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="{{ asset('css/bookresa-arabic-font.css') }}?v=20261202-2">
    @endif
</head>
<body class="br-shell br-guest-page relative min-h-screen overflow-x-hidden antialiased">
    <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <div class="absolute -start-24 -top-24 h-72 w-72 rounded-full bg-indigo-500/8 blur-3xl dark:bg-indigo-400/10"></div>
        <div class="absolute -end-24 bottom-0 h-72 w-72 rounded-full bg-slate-400/10 blur-3xl dark:bg-slate-700/10"></div>
    </div>

    <main class="br-guest-shell relative mx-auto flex min-h-screen w-full max-w-6xl flex-col px-4 py-6 sm:px-6 sm:py-8">
        <header class="br-guest-header flex items-center justify-between">
            <a href="{{ route('home') }}"
               class="relative flex h-11 w-[190px] items-center overflow-hidden rounded-lg sm:h-12 sm:w-[210px]"
               aria-label="BookResa">
                <img src="{{ asset('logo.png') }}"
                     alt="BookResa"
                     width="707"
                     height="353"
                     decoding="async"
                     fetchpriority="high"
                     class="absolute inset-x-1/2 top-1/2 h-auto w-[255px] max-w-none -translate-x-1/2 -translate-y-1/2 scale-110 transform-gpu dark:hidden">
                <img src="{{ asset('logodark.png') }}"
                     alt="BookResa"
                     width="707"
                     height="353"
                     decoding="async"
                     class="absolute inset-x-1/2 top-1/2 hidden h-auto w-[255px] max-w-none -translate-x-1/2 -translate-y-1/2 scale-110 transform-gpu dark:block">
            </a>

            <div class="flex items-center gap-1.5">
                <x-locale-switcher compact />
                <x-theme-toggle compact />
            </div>
        </header>

        <section class="br-guest-content my-auto grid items-center gap-8 py-10 sm:py-14 lg:grid-cols-[minmax(0,1fr)_minmax(430px,.92fr)]">
            <aside class="br-guest-aside hidden lg:flex" aria-hidden="true">
                <span class="br-guest-aside-eyebrow">BOOKRESA / WORKSPACE</span>
                <h2>{{ app()->getLocale() === 'ar' ? 'إدارة أكثر وضوحًا لكل موعد.' : 'A clearer way to manage every appointment.' }}</h2>
                <p>{{ app()->getLocale() === 'ar' ? 'اجمع الحجوزات والخدمات والفريق والعملاء في مساحة عمل واحدة مصممة لسير يومك.' : 'Bring bookings, services, your team and customers together in one workspace built around your day.' }}</p>
                <div class="br-guest-preview">
                    <div class="br-guest-preview-row"><span class="br-guest-preview-mark">▦</span>{{ app()->getLocale() === 'ar' ? 'الحجوزات والمواعيد' : 'Bookings and appointments' }}</div>
                    <div class="br-guest-preview-row"><span class="br-guest-preview-mark">◷</span>{{ app()->getLocale() === 'ar' ? 'التوافر والجداول' : 'Availability and schedules' }}</div>
                    <div class="br-guest-preview-row"><span class="br-guest-preview-mark">◇</span>{{ app()->getLocale() === 'ar' ? 'الفريق والعملاء' : 'Your team and customers' }}</div>
                </div>
            </aside>
            <div class="br-guest-panel br-panel rounded-2xl p-6 sm:p-8">
                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200" role="alert">
                        <ul class="space-y-1.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </div>
        </section>

        <footer class="br-guest-footer pb-2 text-center text-xs text-slate-400 dark:text-slate-500">
            © {{ now()->year }} BookResa
        </footer>
    </main>

</body>
</html>