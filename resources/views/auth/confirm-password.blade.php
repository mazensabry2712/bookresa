@extends('layouts.guest')

@section('title', __('Confirm your password').' — BookResa')

@section('content')
    <div class="br-password-confirmation" data-bookresa-password-confirmation>
        <header class="br-password-confirmation__header">
            <div class="br-password-confirmation__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.25 19 6v5.35c0 4.42-2.85 7.55-7 9.4-4.15-1.85-7-4.98-7-9.4V6l7-2.75Z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.1 2 2 4-4.2"/>
                </svg>
            </div>

            <div class="br-password-confirmation__intro">
                <p class="br-password-confirmation__eyebrow">{{ __('app.account_security') }}</p>
                <h1 class="br-password-confirmation__title">{{ __('Confirm your password') }}</h1>
                <p class="br-password-confirmation__description">
                    {{ __('For security, confirm your current password before managing two-factor authentication.') }}
                </p>
            </div>
        </header>

        <form method="POST"
              action="{{ route('password.confirm.store') }}"
              class="br-password-confirmation__form"
              data-bookresa-confirm-password-form>
            @csrf

            <div class="br-password-confirmation__field">
                <label for="password" class="br-password-confirmation__label">
                    {{ __('app.password') }}
                </label>

                <div class="br-password-confirmation__input-wrap">
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autofocus
                           autocomplete="current-password"
                           aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                           @if ($errors->has('password')) aria-describedby="password-error" @endif
                           class="br-password-confirmation__input"
                           data-bookresa-confirm-password-input>

                    <button type="button"
                            class="br-password-confirmation__toggle"
                            data-bookresa-password-toggle
                            aria-controls="password"
                            aria-label="{{ __('app.show_password') }}"
                            aria-pressed="false">
                        <svg data-password-icon="show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.75 12s3.4-5.1 9.25-5.1 9.25 5.1 9.25 5.1-3.4 5.1-9.25 5.1S2.75 12 2.75 12Z"/>
                            <circle cx="12" cy="12" r="2.4"/>
                        </svg>
                        <svg data-password-icon="hide" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" hidden>
                            <path stroke-linecap="round" stroke-linejoin="round" d="m3 3 18 18M10.7 6.95A9.4 9.4 0 0 1 12 6.85c5.85 0 9.25 5.15 9.25 5.15a16.1 16.1 0 0 1-3.05 3.3M7.25 7.35C4.3 9.25 2.75 12 2.75 12s3.4 5.1 9.25 5.1c1.1 0 2.1-.17 3.05-.45"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.9 9.9a2.95 2.95 0 0 0 4.2 4.2"/>
                        </svg>
                    </button>
                </div>

                @error('password')
                    <p id="password-error" class="br-password-confirmation__error" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    class="br-password-confirmation__submit"
                    data-bookresa-confirm-submit>
                <span>{{ __('Confirm your password') }}</span>
                <svg data-bookresa-confirm-spinner viewBox="0 0 24 24" fill="none" aria-hidden="true" hidden>
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/>
                    <path d="M21 12a9 9 0 0 1-9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                </svg>
            </button>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const root = document.querySelector('[data-bookresa-password-confirmation]');
            const passwordInput = root?.querySelector('[data-bookresa-confirm-password-input]');
            const passwordToggle = root?.querySelector('[data-bookresa-password-toggle]');
            const showIcon = root?.querySelector('[data-password-icon="show"]');
            const hideIcon = root?.querySelector('[data-password-icon="hide"]');
            const form = root?.querySelector('[data-bookresa-confirm-password-form]');
            const submit = root?.querySelector('[data-bookresa-confirm-submit]');
            const spinner = root?.querySelector('[data-bookresa-confirm-spinner]');

            if (passwordInput && passwordToggle && showIcon && hideIcon) {
                passwordToggle.addEventListener('click', () => {
                    const shouldShow = passwordInput.type === 'password';

                    passwordInput.type = shouldShow ? 'text' : 'password';
                    showIcon.hidden = shouldShow;
                    hideIcon.hidden = !shouldShow;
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
                    spinner.hidden = false;
                });
            }
        });
    </script>
@endsection
