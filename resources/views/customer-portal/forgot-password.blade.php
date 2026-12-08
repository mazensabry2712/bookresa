@extends('customer-portal.layout')

@section('title', __('customer_portal.forgot_password'))

@section('content')
    <div class="mx-auto max-w-md py-6 sm:py-12">
        <section class="br-panel rounded-3xl p-6 sm:p-8">
            <p class="text-xs font-bold uppercase tracking-[0.15em] text-brand-indigo">{{ __('customer_portal.account_security') }}</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('customer_portal.forgot_password') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.forgot_password_intro') }}</p>

            @if (session('status'))
                <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-200" role="status">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('customer.portal.password.email') }}" class="mt-6 space-y-5">
                @csrf
                <div>
                    <label for="email" class="mb-2 block text-sm font-bold">{{ __('customer_portal.email') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" dir="ltr"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-start text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                </div>
                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">{{ __('customer_portal.send_reset_link') }}</button>
            </form>
            <a href="{{ route('customer.portal.login') }}" class="mt-5 inline-flex text-sm font-bold text-brand-indigo hover:underline">{{ __('customer_portal.back_to_sign_in') }}</a>
        </section>
    </div>
@endsection
