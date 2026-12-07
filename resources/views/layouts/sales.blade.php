<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E2A44">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>@yield('title', __('sales.portal_title').' — BookResa')</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="border-b border-slate-200 bg-white/95 shadow-sm dark:border-slate-800 dark:bg-slate-900/95">
        <div class="mx-auto flex max-w-screen-2xl flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
            <a href="{{ route('sales.portal.index') }}" class="flex items-center gap-3 no-underline">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-900 text-sm font-black text-white dark:bg-white dark:text-slate-900">B</span>
                <span>
                    <span class="block text-sm font-black tracking-tight text-slate-950 dark:text-white">BookResa</span>
                    <span class="block text-xs font-semibold text-slate-500">{{ __('sales.portal_title') }}</span>
                </span>
            </a>
            <div class="flex items-center gap-4">
                <div class="hidden text-end sm:block">
                    <p class="text-sm font-bold text-slate-900 dark:text-white">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-slate-500">{{ auth()->user()->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-slate-400 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                        {{ __('app.logout') }}
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-screen-2xl space-y-6 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
                {{ session('status') }}
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
