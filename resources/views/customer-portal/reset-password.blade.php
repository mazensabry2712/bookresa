@extends('customer-portal.layout')

@section('title', __('customer_portal.reset_password'))

@section('content')
    <div class="mx-auto max-w-md py-6 sm:py-12">
        <section class="br-panel rounded-3xl p-6 sm:p-8">
            <p class="text-xs font-bold uppercase tracking-[0.15em] text-brand-indigo">{{ __('customer_portal.account_security') }}</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-tight">{{ __('customer_portal.reset_password') }}</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.reset_password_intro') }}</p>

            <form method="POST" action="{{ route('customer.portal.password.update') }}" class="mt-6 space-y-5">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div>
                    <label for="email" class="mb-2 block text-sm font-bold">{{ __('customer_portal.email') }}</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="email" dir="ltr"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-start text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                </div>
                <div>
                    <label for="password" class="mb-2 block text-sm font-bold">{{ __('customer_portal.new_password') }}</label>
                    <input id="password" name="password" type="password" required minlength="10" autocomplete="new-password"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                </div>
                <div>
                    <label for="password_confirmation" class="mb-2 block text-sm font-bold">{{ __('customer_portal.confirm_password') }}</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="10" autocomplete="new-password"
                           class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                </div>
                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">{{ __('customer_portal.save_new_password') }}</button>
            </form>
        </section>
    </div>
@endsection
