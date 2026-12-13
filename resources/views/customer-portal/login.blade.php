@extends('customer-portal.layout')

@section('title', __('customer_portal.sign_in'))

@section('content')
    <div class="mx-auto max-w-md py-6 sm:py-12">
        <section class="br-panel rounded-3xl p-6 sm:p-8">
            <div class="mb-7">
                <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-50 text-brand-indigo dark:bg-indigo-950/50 dark:text-indigo-300">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.2c0 4.5 3.1 7.8 7.5 9.8 4.4-2 7.5-5.3 7.5-9.8V6L12 3Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>
                    </svg>
                </span>
                <p class="mt-5 text-xs font-bold uppercase tracking-[0.15em] text-brand-indigo">{{ __('customer_portal.eyebrow') }}</p>
                <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ __('customer_portal.welcome_back') }}</h1>
                <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.login_intro') }}</p>
            </div>

            @if (session('status'))
                <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm leading-6 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">
                    {{ session('status') }}
                </div>
            @endif

            @if ($errors->has('email'))
                <div role="alert" class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200">
                    {{ $errors->first('email') }}
                </div>
            @endif

            <form method="POST" action="{{ route('customer.portal.login.store') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="email" class="mb-2 block text-sm font-bold text-slate-700 dark:text-slate-200">{{ __('customer_portal.email') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" autofocus dir="ltr"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-start text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950/60"
                           placeholder="name@example.com">
                </div>
                <div>
                    <label for="password" class="mb-2 block text-sm font-bold text-slate-700 dark:text-slate-200">{{ __('customer_portal.password') }}</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm text-slate-900 outline-none transition focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-indigo-950/60">
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <label class="inline-flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                        <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-brand-indigo focus:ring-indigo-500">
                        {{ __('customer_portal.remember_me') }}
                    </label>
                    <a href="{{ route('customer.portal.password.request') }}" class="text-sm font-bold text-brand-indigo hover:underline">{{ __('customer_portal.forgot_password') }}</a>
                </div>
                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white transition hover:bg-indigo-600 focus:outline-none focus:ring-4 focus:ring-indigo-200 dark:focus:ring-indigo-900">
                    {{ __('customer_portal.sign_in') }}
                </button>
            </form>

            <p class="mt-6 border-t border-slate-100 pt-5 text-center text-xs leading-6 text-slate-500 dark:border-slate-800 dark:text-slate-400">
                {{ __('customer_portal.no_account_yet') }}
                {{ __('customer_portal.account_claim_explainer') }}
            </p>
        </section>
    </div>
@endsection
