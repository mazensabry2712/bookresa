@extends('layouts.guest')

@section('title', __('Confirm your password').' — BookResa')

@section('content')
    <div class="space-y-7" data-bookresa-password-confirmation>
        <header class="space-y-4">
            <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-50 text-brand-indigo ring-1 ring-indigo-100 dark:bg-indigo-950/60 dark:ring-indigo-900/70">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.25 19 6v5.35c0 4.42-2.85 7.55-7 9.4-4.15-1.85-7-4.98-7-9.4V6l7-2.75Z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.1 2 2 4-4.2"/>
                </svg>
            </div>

            <div>
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-indigo">{{ __('app.account_security') }}</p>
                <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.03em] text-slate-950 dark:text-white sm:text-3xl">
                    {{ __('Confirm your password') }}
                </h1>
                <p class="mt-3 max-w-prose text-sm leading-6 text-slate-600 dark:text-slate-400">
                    {{ __('For security, confirm your current password before managing two-factor authentication.') }}
                </p>
            </div>
        </header>

        <form method="POST"
              action="{{ route('password.confirm.store') }}"
              class="space-y-5 rounded-2xl border border-slate-200/90 bg-slate-50/90 p-4 shadow-sm dark:border-slate-800 dark:bg-slate-950/45 sm:p-5"
              data-bookresa-confirm-password-form>
            @csrf

            <div>
                <label for="password" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">
                    {{ __('app.password') }}
                </label>

                <div class="relative mt-2">
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autofocus
                           autocomplete="current-password"
                           aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                           @if ($errors->has('password')) aria-describedby="password-error" @endif
                           class="block min-h-14 w-full rounded-xl border border-slate-300 bg-white px-4 py-3.5 pe-14 text-sm text-slate-900 shadow-sm transition placeholder:text-slate-400 focus:border-brand-indigo focus:outline-none focus:ring-4 focus:ring-brand-indigo/10 dark:border-slate-700 dark:bg-slate-900 dark:text-white dark:focus:border-indigo-400"
                           data-bookresa-confirm-password-input>

                    <button type="button"
                            class="absolute inset-y-0 end-0 inline-flex min-h-11 w-12 items-center justify-center rounded-e-xl text-slate-400 transition hover:text-slate-700 focus-visible:z-10 dark:text-slate-500 dark:hover:text-slate-200"
                            data-bookresa-password-toggle
                            aria-controls="password"
                            aria-label="{{ __('app.show_password') }}"
                            aria-pressed="false">
                        <svg data-password-icon="show" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.75 12s3.4-5.1 9.25-5.1 9.25 5.1 9.25 5.1-3.4 5.1-9.25 5.1S2.75 12 2.75 12Z"/>
                            <circle cx="12" cy="12" r="2.4"/>
                        </svg>
                        <svg data-password-icon="hide" class="hidden h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m3 3 18 18M10.7 6.95A9.4 9.4 0 0 1 12 6.85c5.85 0 9.25 5.15 9.25 5.15a16.1 16.1 0 0 1-3.05 3.3M7.25 7.35C4.3 9.25 2.75 12 2.75 12s3.4 5.1 9.25 5.1c1.1 0 2.1-.17 3.05-.45"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.9 9.9a2.95 2.95 0 0 0 4.2 4.2"/>
                        </svg>
                    </button>
                </div>

                @error('password')
                    <p id="password-error" class="mt-2 text-sm font-medium text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="inline-flex min-h-13 w-full items-center justify-center gap-2.5 rounded-xl bg-brand-navy px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:-translate-y-px hover:bg-slate-800 hover:shadow-md focus-visible:outline-brand-indigo disabled:cursor-wait disabled:opacity-75 dark:bg-brand-indigo dark:hover:bg-indigo-400"
                    data-bookresa-confirm-submit>
                <span>{{ __('Confirm your password') }}</span>
                <svg data-bookresa-confirm-spinner class="hidden h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/>
                    <path d="M21 12a9 9 0 0 1-9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const passwordInput = document.querySelector('[data-bookresa-confirm-password-input]');
            const passwordToggle = document.querySelector('[data-bookresa-password-toggle]');
            const showIcon = document.querySelector('[data-password-icon="show"]');
            const hideIcon = document.querySelector('[data-password-icon="hide"]');
            const form = document.querySelector('[data-bookresa-confirm-password-form]');
            const submit = document.querySelector('[data-bookresa-confirm-submit]');
            const spinner = document.querySelector('[data-bookresa-confirm-spinner]');

            if (passwordInput && passwordToggle && showIcon && hideIcon) {
                passwordToggle.addEventListener('click', () => {
                    const shouldShow = passwordInput.type === 'password';

                    passwordInput.type = shouldShow ? 'text' : 'password';
                    showIcon.classList.toggle('hidden', shouldShow);
                    hideIcon.classList.toggle('hidden', !shouldShow);
                    passwordToggle.setAttribute('aria-pressed', shouldShow ? 'true' : 'false');
                    passwordToggle.setAttribute(
                        'aria-label',
                        shouldShow
                            ? @json(__('app.hide_password'))
                            : @json(__('app.show_password'))
                    );
                    passwordInput.focus();
                });
            }

            if (form && submit && spinner) {
                form.addEventListener('submit', () => {
                    submit.disabled = true;
                    submit.setAttribute('aria-busy', 'true');
                    spinner.classList.remove('hidden');
                });
            }
        });
    </script>
@endsection
