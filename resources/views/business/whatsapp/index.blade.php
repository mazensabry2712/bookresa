@extends('layouts.dashboard')

@section('title', __('app.whatsapp_ui.title').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.whatsapp_ui.heading'))

@section('content')
    <div class="mx-auto w-full max-w-6xl space-y-5 sm:space-y-6">
        <section class="relative isolate overflow-hidden rounded-[1.75rem] bg-gradient-to-br from-[#102C2A] via-[#145A50] to-[#15866C] px-5 py-6 text-white shadow-[0_18px_48px_rgba(16,44,42,0.2)] sm:px-8 sm:py-8">
            <div class="pointer-events-none absolute -end-16 -top-24 h-72 w-72 rounded-full border-[42px] border-white/5"></div>
            <div class="relative max-w-3xl">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-[11px] font-extrabold uppercase tracking-[0.14em] text-emerald-100">
                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
                    BookResa · WhatsApp Cloud API
                </span>
                <h2 class="mt-4 text-2xl font-extrabold tracking-tight sm:text-3xl">{{ __('app.whatsapp_ui.heading') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-7 text-emerald-50/85">{{ __('app.whatsapp_ui.description') }}</p>
            </div>
        </section>

        <section class="grid gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(18rem,0.85fr)]">
            <div class="br-panel min-w-0 p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-950 dark:text-white">{{ __('app.whatsapp_ui.connection_title') }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.connected_help') }}</p>
                    </div>
                    @if ($integration?->is_enabled)
                        <span class="inline-flex items-center gap-2 rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                            {{ __('app.whatsapp_ui.connected') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                            {{ __('app.whatsapp_ui.not_connected') }}
                        </span>
                    @endif
                </div>

                @if ($integration?->is_enabled)
                    <dl class="mt-5 grid gap-4 rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/50 sm:grid-cols-2">
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold text-slate-500">{{ __('app.whatsapp_ui.phone') }}</dt>
                            <dd class="mt-1 break-all text-sm font-extrabold text-slate-900 dark:text-white">{{ $integration->display_phone_number ?: $integration->phone_number_id }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold text-slate-500">{{ __('app.whatsapp_ui.verified_name') }}</dt>
                            <dd class="mt-1 break-words text-sm font-extrabold text-slate-900 dark:text-white">{{ $integration->verified_name ?: '—' }}</dd>
                        </div>
                    </dl>
                    <div class="mt-5 flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 dark:border-emerald-900/70 dark:bg-emerald-950/20 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm font-extrabold text-emerald-950 dark:text-emerald-100">{{ __('app.whatsapp_ui.connected_ready') }}</p>
                            <p class="mt-1 text-xs leading-5 text-emerald-900/75 dark:text-emerald-100/75">{{ __('app.whatsapp_ui.connected_ready_help') }}</p>
                            <p class="mt-2 text-xs leading-5 text-amber-800 dark:text-amber-200">{{ __('app.whatsapp_ui.payment_method_required') }}</p>
                        </div>
                        <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                            @can('whatsapp.inbox.view')
                                <a href="{{ route('business.whatsapp.inbox.index', ['tenant' => $tenant->slug]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-emerald-800 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-900 dark:bg-emerald-300 dark:text-emerald-950 dark:hover:bg-emerald-200">
                                    {{ __('app.whatsapp_ui.open_inbox') }}
                                </a>
                            @endcan
                            <form method="POST" action="{{ route('business.whatsapp.destroy', ['tenant' => $tenant->slug]) }}" data-confirm="{{ __('app.whatsapp_ui.disconnect_confirm') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-rose-200 bg-white px-4 py-2.5 text-sm font-bold text-rose-700 transition hover:bg-rose-50 dark:border-rose-900 dark:bg-slate-950 dark:text-rose-200 dark:hover:bg-rose-950/30 sm:w-auto">
                                {{ __('app.whatsapp_ui.disconnect') }}
                            </button>
                            </form>
                        </div>
                    </div>
                @elseif ($metaAppConfigured)
                    <div
                        data-whatsapp-embedded-signup
                        data-app-id="{{ $metaAppId }}"
                        data-config-id="{{ $metaSignupConfigId }}"
                        data-graph-version="{{ $metaGraphVersion }}"
                        data-complete-url="{{ route('business.whatsapp.embedded-signup', ['tenant' => $tenant->slug]) }}"
                        data-csrf-token="{{ csrf_token() }}"
                        data-nonce="{{ $embeddedSignupNonce }}"
                        data-status-button="{{ __('app.whatsapp_ui.connect_with_meta') }}"
                        data-status-working="{{ __('app.whatsapp_ui.working') }}"
                        data-status-ready="{{ __('app.whatsapp_ui.status_ready') }}"
                        data-status-loading-sdk="{{ __('app.whatsapp_ui.status_loading_sdk') }}"
                        data-status-sdk-error="{{ __('app.whatsapp_ui.status_sdk_error') }}"
                        data-status-opening="{{ __('app.whatsapp_ui.status_opening') }}"
                        data-status-login-cancelled="{{ __('app.whatsapp_ui.status_login_cancelled') }}"
                        data-status-waiting-for-assets="{{ __('app.whatsapp_ui.status_waiting_assets') }}"
                        data-status-finish-received="{{ __('app.whatsapp_ui.status_finish_received') }}"
                        data-status-saving="{{ __('app.whatsapp_ui.status_saving') }}"
                        data-status-save-error="{{ __('app.whatsapp_ui.connection_failed') }}"
                        data-status-success="{{ __('app.whatsapp_ui.save_success') }}"
                        data-status-cancelled="{{ __('app.whatsapp_ui.status_cancelled') }}"
                        data-status-flow-error="{{ __('app.whatsapp_ui.status_flow_error') }}"
                        data-status-coexistence-unsupported="{{ __('app.whatsapp_ui.coexistence_unsupported') }}"
                        data-status-unsupported-assets="{{ __('app.whatsapp_ui.status_unsupported_assets') }}"
                        class="mt-5 space-y-4"
                    >
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-950/50">
                            <div class="flex items-start gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-700 shadow-sm dark:bg-slate-900 dark:text-emerald-300">
                                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 10.5h10M7 14h6m-7 6-2.5 1 .7-3.3A8.5 8.5 0 1 1 6 20Z"/>
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <h4 class="text-sm font-extrabold text-slate-950 dark:text-white">{{ __('app.whatsapp_ui.self_service_title') }}</h4>
                                    <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('app.whatsapp_ui.self_service_help') }}</p>
                                    <p class="mt-2 text-xs leading-5 text-amber-800 dark:text-amber-200">{{ __('app.whatsapp_ui.coexistence_notice') }}</p>
                                </div>
                            </div>
                        </div>

                        <label class="block space-y-1.5 text-sm">
                            <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.whatsapp_ui.pin_label') }}</span>
                            <input
                                data-whatsapp-signup-pin
                                type="password"
                                inputmode="numeric"
                                pattern="[0-9]{6}"
                                minlength="6"
                                maxlength="6"
                                autocomplete="one-time-code"
                                required
                                class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-center font-mono text-lg tracking-[0.5em] text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-emerald-950/40 sm:max-w-xs"
                                aria-describedby="whatsapp-pin-help"
                            >
                            <p id="whatsapp-pin-help" class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.pin_help') }}</p>
                        </label>

                        <form data-whatsapp-signup-form class="space-y-3">
                            <button
                                data-whatsapp-signup-button
                                type="submit"
                                class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#1877F2] px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-[#1668D8] focus:outline-none focus:ring-4 focus:ring-blue-200 disabled:cursor-wait disabled:opacity-65 dark:focus:ring-blue-950/60 sm:w-auto"
                            >
                                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true"><path d="M13.5 21v-7.3H16l.4-2.9h-2.9V9c0-.8.2-1.3 1.4-1.3h1.6V5.1c-.3 0-1.3-.1-2.4-.1-2.4 0-4.1 1.5-4.1 4.2v1.6H7.3v2.9H10V21h3.5Z"/></svg>
                                {{ __('app.whatsapp_ui.connect_with_meta') }}
                            </button>
                            <p data-whatsapp-signup-status role="status" aria-live="polite" class="min-h-6 text-sm leading-6 text-slate-500 dark:text-slate-400"></p>
                        </form>
                    </div>
                    @vite('resources/js/whatsapp-embedded-signup.js')
                @else
                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900 dark:bg-amber-950/25">
                        <h4 class="text-sm font-extrabold text-amber-950 dark:text-amber-100">{{ __('app.whatsapp_ui.setup_required') }}</h4>
                        <p class="mt-1 text-sm leading-6 text-amber-900/80 dark:text-amber-100/80">{{ __('app.whatsapp_ui.setup_required_help') }}</p>
                    </div>
                @endif
            </div>

            <aside class="space-y-5">
                <section class="br-panel p-5 sm:p-6">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">✓</span>
                        <div class="min-w-0">
                            <h3 class="font-extrabold text-slate-950 dark:text-white">{{ __('app.whatsapp_ui.setup_required') }}</h3>
                            <p class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.setup_required_help') }}</p>
                        </div>
                    </div>
                    <div class="mt-4 space-y-2">
                        <p class="text-xs font-bold text-slate-600 dark:text-slate-300">{{ __('app.whatsapp_ui.webhook_url') }}</p>
                        <code dir="ltr" class="block break-all rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200">{{ $webhookUrl }}</code>
                        <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.webhook_help') }}</p>
                    </div>
                </section>

                <section class="rounded-2xl border border-indigo-200 bg-indigo-50/80 p-5 dark:border-indigo-900/70 dark:bg-indigo-950/25">
                    <h3 class="text-sm font-extrabold text-indigo-950 dark:text-indigo-100">{{ __('app.whatsapp_ui.security_note') }}</h3>
                    <p class="mt-2 text-sm leading-6 text-indigo-900/80 dark:text-indigo-100/80">{{ __('app.whatsapp_ui.free_limit_note') }}</p>
                </section>

                <p class="px-1 text-xs leading-6 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.manual_setup_note') }}</p>
            </aside>
        </section>
    </div>
@endsection
