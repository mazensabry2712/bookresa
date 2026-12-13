@extends('customer-portal.layout')

@section('title', __('customer_portal.claim_title'))

@section('content')
    @php
        $claimPostUrl = route('customer.portal.claim.submit', [
            'tenant' => $tenant->slug,
            'booking' => request()->route('booking'),
            ...request()->query(),
        ]);
        $businessName = data_get($tenant->profile?->name, app()->getLocale())
            ?? data_get($tenant->profile?->name, 'en')
            ?? $tenant->slug;
        $signedInAccountCanClaim = $authenticatedAccount !== null;
    @endphp

    <div class="mx-auto max-w-xl py-5 sm:py-10">
        <section class="br-panel overflow-hidden rounded-3xl">
            <div class="border-b border-slate-100 bg-gradient-to-br from-indigo-50 via-white to-white p-6 dark:border-slate-800 dark:from-indigo-950/30 dark:via-slate-900 dark:to-slate-900 sm:p-8">
                <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-white text-brand-indigo shadow-sm dark:bg-slate-800 dark:text-indigo-300">
                    <svg viewBox="0 0 24 24" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4 7v5c0 4.5 3.4 7.5 8 9 4.6-1.5 8-4.5 8-9V7l-8-4Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/>
                    </svg>
                </span>
                <p class="mt-5 text-xs font-bold uppercase tracking-[0.15em] text-brand-indigo">{{ __('customer_portal.claim_eyebrow') }}</p>
                <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white sm:text-3xl">{{ __('customer_portal.claim_title') }}</h1>
                @if ($profileAlreadyLinked)
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('customer_portal.claim_intro_linked', ['business' => $businessName]) }}</p>
                @else
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('customer_portal.claim_intro', ['business' => $businessName]) }}</p>
                @endif
            </div>

            <div class="space-y-6 p-6 sm:p-8">
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950">
                    <p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('customer_portal.profile_to_link') }}</p>
                    <p class="mt-2 text-lg font-extrabold">{{ $customer->name }}</p>
                    <p class="mt-1 text-sm text-slate-500" dir="ltr">{{ $customer->email }}</p>
                </div>

                @if ($profileAlreadyLinked)
                    <div class="space-y-4">
                        @if ($differentSignedInAccount)
                            <p class="text-sm leading-6 text-amber-700 dark:text-amber-300">{{ __('customer_portal.different_signed_in_account') }}</p>
                            <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('customer_portal.profile_already_linked_sign_in') }}</p>
                            <form method="POST" action="{{ route('customer.portal.logout') }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">
                                    {{ __('customer_portal.sign_out_and_switch') }}
                                </button>
                            </form>
                        @else
                            <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('customer_portal.profile_already_linked_sign_in') }}</p>
                            <a href="{{ route('customer.portal.login') }}"
                               class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">
                                {{ __('customer_portal.sign_in_to_link') }}
                            </a>
                        @endif
                    </div>
                @elseif ($signedInAccountCanClaim)
                    <form method="POST" action="{{ $claimPostUrl }}" class="space-y-4">
                        @csrf
                        <p class="text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.confirm_claim_as', ['profile_email' => $customer->email, 'account_email' => $authenticatedAccount->email]) }}</p>
                        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">
                            {{ __('customer_portal.link_this_profile') }}
                        </button>
                    </form>
                @elseif ($accountExists)
                    <div class="space-y-4">
                        <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('customer_portal.existing_account_message') }}</p>
                        <a href="{{ route('customer.portal.login', ['email' => $customer->email]) }}"
                           class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">
                            {{ __('customer_portal.sign_in_to_link') }}
                        </a>
                    </div>
                @else
                    <div>
                        <h2 class="text-lg font-extrabold">{{ __('customer_portal.create_account_heading') }}</h2>
                        <p class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('customer_portal.create_account_intro') }}</p>
                    </div>
                    <form method="POST" action="{{ $claimPostUrl }}" class="space-y-5">
                        @csrf
                        <div>
                            <label for="name" class="mb-2 block text-sm font-bold">{{ __('customer_portal.your_name') }}</label>
                            <input id="name" name="name" type="text" value="{{ old('name', $customer->name) }}" maxlength="160" required autocomplete="name"
                                   class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                        </div>
                        <div>
                            <label for="password" class="mb-2 block text-sm font-bold">{{ __('customer_portal.create_password') }}</label>
                            <input id="password" name="password" type="password" minlength="10" required autocomplete="new-password"
                                   class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                            <p class="mt-2 text-xs text-slate-500">{{ __('customer_portal.password_requirements') }}</p>
                        </div>
                        <div>
                            <label for="password_confirmation" class="mb-2 block text-sm font-bold">{{ __('customer_portal.confirm_password') }}</label>
                            <input id="password_confirmation" name="password_confirmation" type="password" minlength="10" required autocomplete="new-password"
                                   class="min-h-12 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-indigo-400 focus:ring-4 focus:ring-indigo-100 dark:border-slate-700 dark:bg-slate-950 dark:focus:ring-indigo-950/60">
                        </div>
                        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-3 text-sm font-extrabold text-white hover:bg-indigo-600">
                            {{ __('customer_portal.create_account_and_link') }}
                        </button>
                    </form>
                    <p class="mt-4 text-center text-sm text-slate-500">
                        {{ __('customer_portal.already_have_account') }}
                        <a href="{{ route('customer.portal.login') }}" class="font-bold text-brand-indigo hover:underline">{{ __('customer_portal.sign_in_to_link') }}</a>
                    </p>
                @endif

                <p class="border-t border-slate-100 pt-5 text-xs leading-6 text-slate-500 dark:border-slate-800">{{ __('customer_portal.claim_privacy_note') }}</p>
            </div>
        </section>
    </div>
@endsection
