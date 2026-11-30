@extends('layouts.admin')

@section('title', __('Account security').' — BookResa')
@section('heading', __('Account security'))

@section('content')
    @php
        $isConfirmed = filled($user->two_factor_secret) && filled($user->two_factor_confirmed_at);
        $isPending = filled($user->two_factor_secret) && blank($user->two_factor_confirmed_at);
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm text-slate-500">{{ __('Manage two-factor authentication for your platform administrator account.') }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight">{{ __('Authenticator app') }}</h2>
            </div>
            <a href="{{ route('admin.dashboard') }}" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700">{{ __('Back to platform') }}</a>
        </div>

        @if ($isConfirmed)
            <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 dark:border-emerald-900 dark:bg-emerald-950/30">
                <p class="text-sm font-semibold text-emerald-800 dark:text-emerald-200">{{ __('Two-factor authentication is enabled for this account.') }}</p>
            </section>

            <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <h3 class="font-semibold">{{ __('Recovery codes') }}</h3>
                <p class="mt-2 text-sm text-slate-500">{{ __('Save these recovery codes in a secure place. Each code can only be used once.') }}</p>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($user->recoveryCodes() as $recoveryCode)
                        <code class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-center text-sm font-semibold tracking-wide dark:border-slate-700 dark:bg-slate-950">{{ $recoveryCode }}</code>
                    @endforeach
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                        @csrf
                        <button type="submit" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700">{{ __('Regenerate recovery codes') }}</button>
                    </form>
                    <form method="POST" action="{{ route('two-factor.disable') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-xl border border-rose-300 px-4 py-2.5 text-sm font-semibold text-rose-700 dark:border-rose-900 dark:text-rose-300">{{ __('Disable two-factor authentication') }}</button>
                    </form>
                </div>
                <p class="mt-4 text-xs text-slate-500">{{ __('Your recovery codes are available only after recent password confirmation.') }}</p>
            </section>
        @elseif ($isPending)
            <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <p class="text-sm font-semibold">{{ __('Two-factor authentication setup is pending confirmation.') }}</p>
                <p class="mt-2 text-sm text-slate-500">{{ __('Scan this QR code with an authenticator app, then enter the six-digit code to confirm setup.') }}</p>
                <div class="mt-5 inline-flex rounded-2xl bg-white p-4">
                    {!! $user->twoFactorQrCodeSvg() !!}
                </div>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-6 max-w-sm space-y-3">
                    @csrf
                    <label for="code" class="block text-sm font-semibold">{{ __('Confirmation code') }}</label>
                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-center text-lg font-bold tracking-[0.35em] text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                    @error('code')
                        <p class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white dark:bg-brand-indigo">{{ __('Confirm and enable') }}</button>
                </form>
                <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-4">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm font-semibold text-rose-700 underline dark:text-rose-300">{{ __('Cancel setup') }}</button>
                </form>
            </section>
        @else
            <section class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <p class="text-sm font-semibold">{{ __('Two-factor authentication is not configured.') }}</p>
                <p class="mt-2 text-sm text-slate-500">{{ __('Your platform administrator account is not protected by two-factor authentication.') }}</p>
                <p class="mt-2 text-sm text-slate-500">{{ __('Enable an authenticator app to add a second step when you sign in.') }}</p>
                <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-5">
                    @csrf
                    <button type="submit" class="rounded-xl bg-brand-navy px-5 py-3 text-sm font-bold text-white dark:bg-brand-indigo">{{ __('Enable two-factor authentication') }}</button>
                </form>
            </section>
        @endif
    </div>
@endsection
