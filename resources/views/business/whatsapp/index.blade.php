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
                        <h3 class="text-base font-extrabold text-slate-950 dark:text-white">{{ __('app.whatsapp_ui.connected') }}</h3>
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
                    <form method="POST" action="{{ route('business.whatsapp.destroy') }}" class="mt-5" onsubmit="return confirm(@js(__('app.whatsapp_ui.disconnect_confirm')))">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm font-bold text-rose-700 transition hover:bg-rose-100 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200">
                            {{ __('app.whatsapp_ui.disconnect') }}
                        </button>
                    </form>
                @else
                    <form method="POST" action="{{ route('business.whatsapp.store') }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PUT')
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label class="block min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.whatsapp_ui.waba_id') }}</span>
                                <input name="waba_id" value="{{ old('waba_id') }}" inputmode="numeric" autocomplete="off" maxlength="100" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-emerald-950/40">
                            </label>
                            <label class="block min-w-0 space-y-1.5 text-sm">
                                <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.whatsapp_ui.phone_number_id') }}</span>
                                <input name="phone_number_id" value="{{ old('phone_number_id') }}" inputmode="numeric" autocomplete="off" maxlength="100" required class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-emerald-950/40">
                            </label>
                        </div>
                        <label class="block space-y-1.5 text-sm">
                            <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.whatsapp_ui.access_token') }}</span>
                            <textarea name="access_token" rows="3" autocomplete="new-password" spellcheck="false" required class="w-full resize-y rounded-xl border border-slate-300 bg-white px-3.5 py-3 font-mono text-xs text-slate-900 outline-none transition focus:border-emerald-500 focus:ring-4 focus:ring-emerald-100 dark:border-slate-700 dark:bg-slate-950 dark:text-white dark:focus:ring-emerald-950/40"></textarea>
                            <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __('app.whatsapp_ui.access_token_help') }}</p>
                        </label>
                        <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 px-5 py-3 text-sm font-extrabold text-white shadow-sm transition hover:bg-emerald-800 focus:outline-none focus:ring-4 focus:ring-emerald-200 dark:focus:ring-emerald-950/60 sm:w-auto">
                            {{ __('app.whatsapp_ui.connect') }}
                        </button>
                    </form>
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
                    @unless ($metaAppConfigured)
                        <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-xs leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">{{ __('app.whatsapp_ui.setup_required_help') }}</p>
                    @endunless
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
