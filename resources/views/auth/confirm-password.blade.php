@extends('layouts.guest')

@section('title', __('Confirm your password').' — BookResa')

@section('content')
    <div>
        <p class="text-xs font-bold uppercase tracking-[0.14em] text-brand-indigo">{{ __('Account security') }}</p>
        <h1 class="mt-3 text-2xl font-extrabold tracking-tight text-slate-950 dark:text-white">{{ __('Confirm your password') }}</h1>
        <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('For security, confirm your current password before managing two-factor authentication.') }}</p>
    </div>
    <form method="POST" action="{{ route('password.confirm.store') }}" class="mt-8 space-y-5">
        @csrf
        <div>
            <label for="password" class="block text-sm font-semibold text-slate-800 dark:text-slate-200">{{ __('app.password') }}</label>
            <input id="password" name="password" type="password" required autofocus autocomplete="current-password" class="mt-2 block min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm text-slate-900 shadow-sm focus:border-brand-indigo focus:ring-2 focus:ring-brand-indigo/15 dark:border-slate-700 dark:bg-slate-950 dark:text-white">
            @error('password')
                <p class="mt-2 text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>
            @enderror
        </div>
        <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-brand-navy px-4 py-3 text-sm font-bold text-white transition hover:bg-slate-800 dark:bg-brand-indigo dark:hover:bg-indigo-400">{{ __('Confirm your password') }}</button>
    </form>
@endsection
