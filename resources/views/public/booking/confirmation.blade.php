<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $businessName = data_get($tenant->profile?->name, app()->getLocale())
            ?? data_get($tenant->profile?->name, 'en')
            ?? $tenant->slug;
        $payment = $booking->payments->sortByDesc('id')->first();
        $paymentStatus = $payment?->status?->value;
        $latestStatusHistory = $booking->statusHistory->sortByDesc('id')->first();
        $retryableCancelledBooking = $booking->status->value === 'cancelled'
            && in_array(
                $latestStatusHistory?->reason,
                \App\Domain\Booking\Models\Booking::RETRYABLE_ONLINE_PAYMENT_CANCELLATION_REASONS,
                true,
            );
        $bookingCanRetryPayment = $booking->payment_method === 'online'
            && $payment !== null
            && in_array($booking->status->value, ['pending', 'cancelled'], true)
            && ($booking->status->value === 'pending' || $retryableCancelledBooking)
            && (
                in_array($paymentStatus, ['failed', 'cancelled'], true)
                || (
                    in_array($paymentStatus, ['pending', 'processing'], true)
                    && $payment->expires_at !== null
                    && $payment->expires_at->isPast()
                )
                || (
                    filled(data_get($payment->metadata, 'provider_creation_failed_at'))
                    && in_array($paymentStatus, ['pending', 'failed', 'cancelled'], true)
                )
            );
        $hasActiveCheckout = $booking->status->value === 'pending'
            && $payment !== null
            && in_array($paymentStatus, ['pending', 'processing'], true)
            && filled($payment->checkout_url)
            && ($payment->expires_at === null || $payment->expires_at->isFuture());
        $paymentLabels = [
            'pending' => __('app.payment_pending'),
            'processing' => __('app.payment_processing'),
            'paid' => __('app.payment_paid'),
            'failed' => __('app.payment_failed'),
            'cancelled' => __('app.payment_cancelled'),
            'refunded' => __('app.payment_refunded'),
        ];
    @endphp

    <x-seo
        :title="$booking->booking_reference.' — '.$businessName"
        :description="__('app.public_booking_ui.confirmation_meta', ['reference' => $booking->booking_reference])"
        robots="noindex,nofollow,noarchive"
        og-type="website"
    />

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/bookresa-premium-site.css') }}?v=20261202-5">
    @if (app()->getLocale() === 'ar')
        <link rel="preload" href="{{ asset('fonts/alexandria-arabic.woff2') }}?v=20261202-2" as="font" type="font/woff2" crossorigin>
        <link rel="stylesheet" href="{{ asset('css/bookresa-arabic-font.css') }}?v=20261202-2">
    @endif
</head>
<body class="br-booking-page br-booking-confirmation min-h-screen bg-slate-50 text-slate-950 dark:bg-slate-950 dark:text-white">
    <main class="br-confirmation-main mx-auto flex min-h-screen max-w-3xl items-center px-4 py-10 sm:px-6">
        <section class="br-confirmation-card w-full rounded-[2rem] border border-slate-200 bg-white p-6 shadow-xl dark:border-slate-800 dark:bg-slate-900 sm:p-10">
            <div class="flex items-center justify-between gap-3">
                <a href="{{ route('public.booking.canonical.show', $tenant->slug) }}" class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-navy text-sm font-extrabold text-white">B</span>
                    <span class="text-sm font-extrabold">BookResa</span>
                </a>
                <div class="flex items-center gap-2">
                    <x-locale-switcher />
                    <x-theme-toggle />
                </div>
            </div>

            <div class="mt-10 text-center">
                <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 text-2xl text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-300">✓</div>
                <p class="mt-6 text-xs font-bold uppercase tracking-[0.16em] text-brand-indigo">
                    {{ $booking->status->value === 'confirmed' ? __('app.booking_confirmed') : __('app.booking_received') }}
                </p>
                <p class="mt-2 text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.booking_reference') }}</p>
                <h1 class="mt-1 text-3xl font-extrabold tracking-tight">{{ $booking->booking_reference }}</h1>
                <div class="mt-3 flex flex-col items-center justify-center gap-2 sm:flex-row" data-booking-reference-container>
                    <button type="button"
                            data-booking-reference-copy
                            data-booking-reference="{{ $booking->booking_reference }}"
                            data-copied-message="{{ __('app.public_booking_ui.reference_copied') }}"
                            data-copy-failed-message="{{ __('app.public_booking_ui.reference_copy_failed') }}"
                            class="inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-200 px-4 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                        {{ __('app.public_booking_ui.copy_reference') }}
                    </button>
                    <span class="text-sm text-slate-500" data-booking-reference-status aria-live="polite"></span>
                </div>
                <p class="mt-3 text-sm leading-6 text-slate-500">{{ __('app.public_booking_ui.confirmation_message') }}</p>
            </div>

            @if (session('payment_notice'))
                <div class="mt-5 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/30 dark:text-indigo-100" role="status">
                    {{ session('payment_notice') }}
                </div>
            @endif

            @error('payment_retry')
                <div class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-100" role="alert">
                    {{ $message }}
                </div>
            @enderror

            <div class="mt-8 grid gap-3 sm:grid-cols-2">
                <div class="rounded-2xl br-surface-soft p-4"><p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.business') }}</p><p class="mt-1 font-bold">{{ $businessName }}</p></div>
                <div class="rounded-2xl br-surface-soft p-4"><p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.service') }}</p><p class="mt-1 font-bold">{{ data_get($booking->service->name, app()->getLocale()) ?? data_get($booking->service->name, 'en') }}</p></div>
                <div class="rounded-2xl br-surface-soft p-4"><p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.date_time') }}</p><p class="mt-1 font-bold">{{ $booking->starts_at->setTimezone($tenant->profile?->timezone ?? 'UTC')->locale(app()->getLocale())->translatedFormat('d M Y, H:i') }}</p></div>
                <div class="rounded-2xl br-surface-soft p-4"><p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.customer') }}</p><p class="mt-1 font-bold">{{ $booking->customer->name }}</p></div>
                @if ($booking->payment_method)
                    <div class="rounded-2xl br-surface-soft p-4"><p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.public_booking_ui.payment_policy') }}</p><p class="mt-1 font-bold">{{ $booking->payment_method === 'online' ? __('app.public_booking_ui.pay_online_summary') : __('app.public_booking_ui.cash_at_center_summary') }}</p></div>
                @endif
            </div>

            @if ($payment)
                <div class="mt-5 rounded-2xl border border-slate-200 p-5 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ __('app.payment_status') }}</p>
                            <p class="mt-1 font-bold">{{ $paymentLabels[$paymentStatus] ?? $paymentStatus }}</p>
                        </div>
                        <p class="font-extrabold">{{ number_format($payment->amount_minor / 100, 2) }} {{ $payment->currency }}</p>
                    </div>

                    @if ($hasActiveCheckout)
                        <a href="{{ $payment->checkout_url }}" class="mt-4 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-600">
                            {{ __('app.complete_payment') }}
                        </a>
                    @elseif ($bookingCanRetryPayment)
                        <form method="POST" action="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('public.booking.canonical.retry-payment', now()->addDays(7), ['tenant' => $tenant->slug, 'booking' => $booking->booking_reference]) }}" class="mt-4">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-brand-indigo px-5 py-2.5 text-sm font-bold text-white hover:bg-indigo-600">
                                {{ __('app.retry_payment') }}
                            </button>
                            <p class="mt-2 text-xs leading-5 text-slate-500">{{ __('app.payment_retry_help') }}</p>
                        </form>
                    @endif
                </div>
            @endif

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('public.booking.canonical.show', $tenant->slug) }}" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-bold text-white hover:bg-slate-800">{{ __('app.book_another_appointment') }}</a>
                <a href="{{ route('home') }}" class="inline-flex min-h-11 flex-1 items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">{{ __('app.public_booking_ui.visit_bookresa') }}</a>
            </div>
        </section>
    </main>
    <script>
        (() => {
            const button = document.querySelector('[data-booking-reference-copy]');

            if (!button) {
                return;
            }

            button.addEventListener('click', async () => {
                const reference = button.dataset.bookingReference ?? '';
                const status = button.closest('[data-booking-reference-container]')
                    ?.querySelector('[data-booking-reference-status]');

                if (reference === '') {
                    return;
                }

                const fallbackCopy = () => {
                    const field = document.createElement('textarea');
                    field.value = reference;
                    field.setAttribute('readonly', '');
                    field.style.position = 'fixed';
                    field.style.opacity = '0';
                    document.body.appendChild(field);
                    field.select();

                    let copied = false;

                    try {
                        copied = document.execCommand('copy');
                    } finally {
                        field.remove();
                    }

                    return copied;
                };

                try {
                    let copied = false;

                    if (navigator.clipboard?.writeText) {
                        try {
                            await navigator.clipboard.writeText(reference);
                            copied = true;
                        } catch {
                            copied = fallbackCopy();
                        }
                    } else {
                        copied = fallbackCopy();
                    }

                    if (!copied) {
                        throw new Error('Clipboard copy failed');
                    }

                    if (status) {
                        status.textContent = button.dataset.copiedMessage ?? '';
                    }
                } catch {
                    if (status) {
                        status.textContent = button.dataset.copyFailedMessage ?? '';
                    }
                }
            });
        })();
    </script>

</body>
</html>
