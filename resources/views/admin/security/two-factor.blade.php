@extends('layouts.admin')

@section('title', __('Account security').' — BookResa')
@section('heading', __('Account security'))

@section('content')
    @php
        $isConfirmed = filled($user->two_factor_secret) && filled($user->two_factor_confirmed_at);
        $isPending = filled($user->two_factor_secret) && blank($user->two_factor_confirmed_at);
        $recoveryCodes = $isConfirmed ? $user->recoveryCodes() : [];
    @endphp

    <div class="br-two-factor-page" data-bookresa-two-factor>
        <header class="br-two-factor-hero">
            <div class="br-two-factor-hero__main">
                <div class="br-two-factor-hero__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.25 19 6v5.35c0 4.42-2.85 7.55-7 9.4-4.15-1.85-7-4.98-7-9.4V6l7-2.75Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.1 2 2 4-4.2"/>
                    </svg>
                </div>
                <div class="br-two-factor-hero__copy">
                    <p class="br-two-factor-eyebrow">{{ __('app.account_security') }}</p>
                    <h2 class="br-two-factor-title">{{ __('Two-factor authentication') }}</h2>
                    <p class="br-two-factor-description">{{ __('Manage two-factor authentication for your platform administrator account.') }}</p>
                </div>
            </div>

            <div class="br-two-factor-hero__side">
                <div class="br-two-factor-status-block">
                    <span class="br-two-factor-status-label">{{ __('Setup status') }}</span>
                    <span class="br-two-factor-status {{ $isConfirmed ? 'is-enabled' : ($isPending ? 'is-pending' : 'is-disabled') }}">
                        <span class="br-two-factor-status__dot" aria-hidden="true"></span>
                        {{ $isConfirmed ? __('Enabled') : ($isPending ? __('Setup pending') : __('Not enabled')) }}
                    </span>
                </div>
                <a href="{{ route('admin.dashboard') }}" class="br-two-factor-back">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 12H5m7 7-7-7 7-7"/>
                    </svg>
                    <span>{{ __('Back to platform') }}</span>
                </a>
            </div>
        </header>

        <section class="br-two-factor-state {{ $isConfirmed ? 'is-enabled' : ($isPending ? 'is-pending' : 'is-disabled') }}" aria-live="polite">
            <div class="br-two-factor-state__icon" aria-hidden="true">
                @if ($isConfirmed)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.25 19 6v5.35c0 4.42-2.85 7.55-7 9.4-4.15-1.85-7-4.98-7-9.4V6l7-2.75Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="m9 12.1 2 2 4-4.2"/>
                    </svg>
                @elseif ($isPending)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="8.75"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3.2 1.9"/>
                    </svg>
                @else
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.25 19 6v5.35c0 4.42-2.85 7.55-7 9.4-4.15-1.85-7-4.98-7-9.4V6l7-2.75Z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 3h.01"/>
                    </svg>
                @endif
            </div>
            <div class="br-two-factor-state__copy">
                <h3>
                    {{ $isConfirmed
                        ? __('Your account is protected')
                        : ($isPending ? __('Two-factor authentication setup is pending confirmation.') : __('Your account needs a second sign-in factor')) }}
                </h3>
                <p>
                    {{ $isConfirmed
                        ? __('Your account is protected by two-factor authentication. An authenticator code is required after your password when you sign in.')
                        : ($isPending ? __('Scan the code with your authenticator app, then enter the six-digit code to finish setup.') : __('Your platform administrator account is not protected by two-factor authentication.')) }}
                </p>
            </div>
        </section>

        @if ($isConfirmed)
            <div class="br-two-factor-grid br-two-factor-grid--enabled">
                <section class="br-two-factor-card br-two-factor-card--recovery" aria-labelledby="recovery-codes-title">
                    <div class="br-two-factor-card__header">
                        <div>
                            <p class="br-two-factor-card__eyebrow">{{ __('Account recovery') }}</p>
                            <h3 id="recovery-codes-title">{{ __('Recovery codes') }}</h3>
                            <p>{{ __('Save these recovery codes in a secure place. Each code can only be used once.') }}</p>
                        </div>
                        <span class="br-two-factor-count">{{ count($recoveryCodes) }}</span>
                    </div>

                    <div class="br-two-factor-recovery-list" data-bookresa-recovery-codes>
                        @foreach ($recoveryCodes as $recoveryCode)
                            <code class="br-two-factor-recovery-code" data-recovery-code>{{ $recoveryCode }}</code>
                        @endforeach
                    </div>

                    <div class="br-two-factor-card__footer">
                        <button type="button"
                                class="br-two-factor-button br-two-factor-button--secondary"
                                data-bookresa-copy-recovery-codes
                                data-copy-success="{{ __('Recovery codes copied') }}"
                                data-copy-failure="{{ __('Unable to copy. Select the codes and copy them manually.') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <rect x="8" y="8" width="12" height="12" rx="2"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>
                            </svg>
                            {{ __('Copy recovery codes') }}
                        </button>
                        <p class="br-two-factor-copy-feedback" data-bookresa-copy-feedback role="status" aria-live="polite"></p>
                    </div>

                    <p class="br-two-factor-footnote">{{ __('Each recovery code works once. Keep these codes in a secure place separate from your password.') }}</p>
                </section>

                <aside class="br-two-factor-card br-two-factor-card--actions" aria-labelledby="security-actions-title">
                    <div class="br-two-factor-card__header">
                        <div>
                            <p class="br-two-factor-card__eyebrow">{{ __('Manage protection') }}</p>
                            <h3 id="security-actions-title">{{ __('Security actions') }}</h3>
                            <p>{{ __('You can replace your recovery codes if they may have been exposed.') }}</p>
                        </div>
                    </div>

                    <div class="br-two-factor-action-list">
                        <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}"
                              data-confirm="{{ __('Regenerate recovery codes?') }}">
                            @csrf
                            <button type="submit" class="br-two-factor-button br-two-factor-button--secondary">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7v5h-5M4 17v-5h5"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5.6 9A7 7 0 0 1 18 6.5L20 12M4 12l2 5.5A7 7 0 0 0 18.4 15"/>
                                </svg>
                                {{ __('Regenerate recovery codes') }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('two-factor.disable') }}"
                              data-confirm="{{ __('Disable two-factor authentication?') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="br-two-factor-button br-two-factor-button--danger">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14m-12 0 .8 13h8.4L17 7M9 7V4h6v3m-5 4v5m4-5v5"/>
                                </svg>
                                {{ __('Disable two-factor authentication') }}
                            </button>
                        </form>
                    </div>

                    <p class="br-two-factor-footnote">{{ __('Your recovery codes are available only after recent password confirmation.') }}</p>
                </aside>
            </div>
        @elseif ($isPending)
            <div class="br-two-factor-grid br-two-factor-grid--setup">
                <section class="br-two-factor-card br-two-factor-card--qr" aria-labelledby="two-factor-scan-title">
                    <div class="br-two-factor-card__header">
                        <div>
                            <p class="br-two-factor-card__eyebrow">{{ __('Step 1 — Scan the QR code') }}</p>
                            <h3 id="two-factor-scan-title">{{ __('Authenticator app') }}</h3>
                            <p>{{ __('Scan the code with your authenticator app, then enter the six-digit code to finish setup.') }}</p>
                        </div>
                    </div>

                    <div class="br-two-factor-qr-frame" role="img" aria-label="{{ __('Two-factor authentication QR code') }}">
                        {!! $user->twoFactorQrCodeSvg() !!}
                    </div>

                    <p class="br-two-factor-footnote">{{ __('Use an authenticator app to generate a fresh six-digit code when you sign in.') }}</p>
                </section>

                <section class="br-two-factor-card br-two-factor-card--verify" aria-labelledby="two-factor-verify-title">
                    <div class="br-two-factor-card__header">
                        <div>
                            <p class="br-two-factor-card__eyebrow">{{ __('Step 2 — Verify your app') }}</p>
                            <h3 id="two-factor-verify-title">{{ __('Confirmation code') }}</h3>
                            <p>{{ __('Enter the current six-digit code shown in your authenticator app.') }}</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('two-factor.confirm') }}" class="br-two-factor-verify-form" data-two-factor-action-form>
                        @csrf
                        <label for="code" class="br-two-factor-label">{{ __('Confirmation code') }}</label>
                        <input id="code"
                               name="code"
                               type="text"
                               inputmode="numeric"
                               autocomplete="one-time-code"
                               pattern="[0-9]{6}"
                               minlength="6"
                               maxlength="6"
                               required
                               autofocus
                               aria-describedby="two-factor-code-help{{ $errors->has('code') ? ' two-factor-code-error' : '' }}"
                               aria-invalid="{{ $errors->has('code') ? 'true' : 'false' }}"
                               class="br-two-factor-code-input">
                        <p id="two-factor-code-help" class="br-two-factor-field-help">{{ __('Enter the six digits without spaces.') }}</p>
                        @error('code')
                            <p id="two-factor-code-error" class="br-two-factor-error" role="alert">{{ $message }}</p>
                        @enderror

                        <button type="submit" class="br-two-factor-button br-two-factor-button--primary" data-two-factor-submit>
                            <span>{{ __('Confirm and enable') }}</span>
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" data-two-factor-spinner hidden>
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/>
                                <path d="M21 12a9 9 0 0 1-9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            </svg>
                        </button>
                    </form>

                    <form method="POST" action="{{ route('two-factor.disable') }}" class="br-two-factor-cancel-form"
                          data-confirm="{{ __('Cancel two-factor setup?') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="br-two-factor-text-button">{{ __('Cancel setup') }}</button>
                    </form>
                </section>
            </div>
        @else
            <div class="br-two-factor-grid br-two-factor-grid--setup">
                <section class="br-two-factor-card br-two-factor-card--enable" aria-labelledby="two-factor-enable-title">
                    <div class="br-two-factor-card__header">
                        <div>
                            <p class="br-two-factor-card__eyebrow">{{ __('Additional sign-in protection') }}</p>
                            <h3 id="two-factor-enable-title">{{ __('Authenticator app') }}</h3>
                            <p>{{ __('Your platform administrator account is not protected by two-factor authentication.') }}</p>
                        </div>
                    </div>

                    <ul class="br-two-factor-benefits">
                        <li>
                            <span aria-hidden="true">01</span>
                            {{ __('Add an authenticator app as a second step when signing in.') }}
                        </li>
                        <li>
                            <span aria-hidden="true">02</span>
                            {{ __('Keep one-time recovery codes for access if your device is unavailable.') }}
                        </li>
                        <li>
                            <span aria-hidden="true">03</span>
                            {{ __('Confirm the setup before two-factor authentication is enabled.') }}
                        </li>
                    </ul>

                    <form method="POST" action="{{ route('two-factor.enable') }}" class="br-two-factor-enable-form" data-two-factor-action-form>
                        @csrf
                        <button type="submit" class="br-two-factor-button br-two-factor-button--primary" data-two-factor-submit>
                            <span>{{ __('Enable two-factor authentication') }}</span>
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" data-two-factor-spinner hidden>
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="2"/>
                                <path d="M21 12a9 9 0 0 1-9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            </svg>
                        </button>
                    </form>
                </section>

                <aside class="br-two-factor-card br-two-factor-card--info">
                    <div class="br-two-factor-info-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="5" y="10" width="14" height="11" rx="2"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10V7a4 4 0 1 1 8 0v3m-4 5v2"/>
                        </svg>
                    </div>
                    <h3>{{ __('Why enable two-factor authentication') }}</h3>
                    <p>{{ __('Use an authenticator app to generate a fresh six-digit code when you sign in.') }}</p>
                    <p class="br-two-factor-footnote">{{ __('Two-factor authentication is available for platform administrator accounts and is not automatically required for every account.') }}</p>
                </aside>
            </div>
        @endif
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const page = document.querySelector('[data-bookresa-two-factor]');

            if (!page) {
                return;
            }

            const copyButton = page.querySelector('[data-bookresa-copy-recovery-codes]');
            const copyFeedback = page.querySelector('[data-bookresa-copy-feedback]');

            if (copyButton && copyFeedback) {
                copyButton.addEventListener('click', async () => {
                    const codes = Array.from(page.querySelectorAll('[data-recovery-code]'))
                        .map((element) => element.textContent.trim())
                        .filter(Boolean);
                    const value = codes.join('\n');

                    if (!value) {
                        copyFeedback.textContent = copyButton.dataset.copyFailure ?? '';
                        return;
                    }

                    let copied = false;

                    if (navigator.clipboard?.writeText && window.isSecureContext) {
                        try {
                            await navigator.clipboard.writeText(value);
                            copied = true;
                        } catch {
                            copied = false;
                        }
                    }

                    if (!copied) {
                        const temporaryInput = document.createElement('textarea');
                        temporaryInput.value = value;
                        temporaryInput.setAttribute('readonly', '');
                        temporaryInput.style.position = 'fixed';
                        temporaryInput.style.opacity = '0';
                        temporaryInput.style.pointerEvents = 'none';
                        document.body.appendChild(temporaryInput);
                        temporaryInput.focus();
                        temporaryInput.select();

                        try {
                            copied = document.execCommand('copy');
                        } catch {
                            copied = false;
                        }

                        temporaryInput.remove();
                    }

                    copyFeedback.textContent = copied
                        ? (copyButton.dataset.copySuccess ?? '')
                        : (copyButton.dataset.copyFailure ?? '');
                });
            }

            page.querySelectorAll('[data-two-factor-action-form]').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    if (event.defaultPrevented) {
                        return;
                    }

                    const button = form.querySelector('[data-two-factor-submit]');

                    if (!button) {
                        return;
                    }

                    const spinner = button.querySelector('[data-two-factor-spinner]');

                    button.disabled = true;
                    button.setAttribute('aria-busy', 'true');

                    if (spinner) {
                        spinner.hidden = false;
                    }
                });
            });
        });
    </script>
@endsection
