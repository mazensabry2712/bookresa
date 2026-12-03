@extends('layouts.dashboard')

@section('title', __('app.customer_ui.add_customer').' — '.config('app.name', 'BookResa'))
@section('heading', __('app.customer_ui.add_customer'))

@section('content')
    <div class="mx-auto w-full max-w-4xl space-y-6">
        <section class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-brand-indigo">{{ __('app.customer_ui.workspace_operations') }}</p>
                <h2 class="mt-1 text-2xl font-bold tracking-tight text-slate-950 dark:text-white">{{ __('app.customer_ui.add_customer') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500">{{ __('app.customer_ui.add_help') }}</p>
            </div>
            <a href="{{ route('customers.index', ['tenant' => $tenant->slug]) }}"
               class="inline-flex min-h-11 w-full shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800 sm:w-auto">
                {{ __('app.customer_ui.customer_list') }}
            </a>
        </section>

        @if ($errors->has('customer'))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200">
                {{ $errors->first('customer') }}
            </div>
        @endif

        <section class="br-panel p-5 sm:p-7">
            <div class="flex items-start gap-3 border-b border-slate-200 pb-5 dark:border-slate-800">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-brand-soft text-brand-navy dark:bg-slate-800 dark:text-indigo-300" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/>
                    </svg>
                </span>
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-400">{{ __('app.customer_ui.new_record') }}</p>
                    <h3 class="mt-1 text-lg font-bold text-slate-950 dark:text-white">{{ __('app.customer_ui.add_customer') }}</h3>
                </div>
            </div>

            <form method="POST" action="{{ route('customers.store', ['tenant' => $tenant->slug]) }}" class="mt-6 space-y-6">
                @csrf

                <div class="grid gap-5 md:grid-cols-2">
                    <label class="min-w-0 space-y-1.5 text-sm">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.name') }}</span>
                        <input name="name" type="text" value="{{ old('name') }}" required maxlength="160" autocomplete="name"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @error('name')
                            <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="min-w-0 space-y-1.5 text-sm">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.phone') }}</span>
                        <input name="phone" type="tel" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @error('phone')
                            <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                        @enderror
                    </label>

                    <label class="min-w-0 space-y-1.5 text-sm md:col-span-2">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ __('app.customer_ui.email') }}</span>
                        <input name="email" type="email" value="{{ old('email') }}" autocomplete="email"
                               class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                        @error('email')
                            <span class="block text-xs font-semibold text-rose-700 dark:text-rose-300">{{ $message }}</span>
                        @enderror
                    </label>
                </div>

                <div class="flex flex-col gap-4 border-t border-slate-200 pt-5 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between">
                    <label class="flex cursor-pointer items-start gap-3 text-sm">
                        <input type="hidden" name="is_vip" value="0">
                        <input type="checkbox" name="is_vip" value="1" @checked(old('is_vip')) class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-indigo focus:ring-brand-indigo dark:border-slate-600 dark:bg-slate-950">
                        <span>
                            <span class="block font-semibold text-slate-800 dark:text-slate-100">{{ __('app.customer_ui.vip_customer') }}</span>
                            <span class="mt-0.5 block text-xs leading-5 text-slate-500">{{ __('app.customer_ui.vip_customer_help') }}</span>
                        </span>
                    </label>

                    <div class="flex w-full flex-col-reverse gap-2 sm:w-auto sm:flex-row">
                        <a href="{{ route('customers.index', ['tenant' => $tenant->slug]) }}"
                           class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-bold text-slate-700 transition hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">
                            {{ __('app.cancel') }}
                        </a>
                        <button type="submit"
                                class="inline-flex min-h-11 items-center justify-center rounded-xl bg-brand-navy px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-indigo focus-visible:ring-offset-2">
                            {{ __('app.customer_ui.save_customer') }}
                        </button>
                    </div>
                </div>
            </form>
        </section>
    </div>
@endsection
