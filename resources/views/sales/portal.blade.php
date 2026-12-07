@extends('layouts.sales')

@section('title', __('sales.portal_title').' — BookResa')

@section('content')
<section class="overflow-hidden rounded-3xl bg-slate-950 text-white shadow-xl">
    <div class="grid gap-8 px-6 py-8 sm:px-8 lg:grid-cols-[minmax(0,1fr)_minmax(320px,.75fr)] lg:items-center lg:px-10 lg:py-10">
        <div>
            <p class="text-xs font-bold uppercase tracking-[.2em] text-sky-300">{{ __('sales.navigation') }}</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight sm:text-4xl">{{ __('sales.portal_welcome', ['name' => $representative->name]) }}</h1>
            <p class="mt-3 max-w-2xl text-sm leading-7 text-slate-300">{{ __('sales.portal_subtitle') }}</p>
            <div class="mt-6 flex flex-wrap gap-2">
                <span class="rounded-full border border-white/15 bg-white/10 px-3 py-1.5 text-xs font-semibold">{{ __('sales.'.$representative->level) }}</span>
                <span class="rounded-full border border-emerald-300/25 bg-emerald-300/10 px-3 py-1.5 text-xs font-semibold text-emerald-200">{{ __('sales.active') }}</span>
            </div>
        </div>
        <div class="rounded-2xl border border-white/10 bg-white/[.06] p-5">
            <p class="text-xs font-bold uppercase tracking-wider text-slate-300">{{ __('sales.portal_referral_link') }}</p>
            <a href="{{ url('/r/'.$representative->referral_code) }}" class="mt-3 block break-all text-sm font-bold text-white underline decoration-sky-300 underline-offset-4" dir="ltr">{{ url('/r/'.$representative->referral_code) }}</a>
            <p class="mt-3 text-xs leading-6 text-slate-400">{{ __('sales.portal_copy_referral') }}</p>
        </div>
    </div>
</section>

<section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500">{{ __('sales.portal_leads_total') }}</p>
        <p class="mt-3 text-3xl font-black tabular-nums">{{ number_format($stats['leads']) }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500">{{ __('sales.portal_converted_total') }}</p>
        <p class="mt-3 text-3xl font-black tabular-nums">{{ number_format($stats['converted']) }}</p>
    </article>
    <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <p class="text-sm font-semibold text-slate-500">{{ __('sales.portal_commissions_total') }}</p>
        <p class="mt-3 text-3xl font-black tabular-nums">{{ number_format($stats['commissions']) }}</p>
    </article>
</section>

<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
    <div>
        <h2 class="text-lg font-black">{{ __('sales.portal_outstanding') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('sales.currency_breakdown') }}</p>
    </div>
    @if ($currencyBalances->isNotEmpty())
        <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($currencyBalances as $balance)
                <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800/70">
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">{{ $balance->currency }}</p>
                    <p class="mt-2 text-2xl font-black tabular-nums">{{ number_format(((int) $balance->outstanding_minor) / 100, 2) }}</p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('sales.remaining_balance') }}</p>
                    <p class="mt-3 text-sm font-semibold text-emerald-700 dark:text-emerald-300">{{ number_format(((int) $balance->paid_minor) / 100, 2) }} {{ $balance->currency }} · {{ __('sales.portal_paid') }}</p>
                </div>
            @endforeach
        </div>
    @else
        <p class="mt-4 text-sm text-slate-500">{{ __('sales.portal_no_commissions') }}</p>
    @endif
</section>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6"><h2 class="text-lg font-black">{{ __('sales.portal_leads') }}</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-start text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70">
                <tr><th class="px-5 py-3">{{ __('sales.business_name') }}</th><th class="px-5 py-3">{{ __('sales.contact_name') }}</th><th class="px-5 py-3">{{ __('sales.source') }}</th><th class="px-5 py-3">{{ __('sales.filter_status') }}</th><th class="px-5 py-3">{{ __('sales.next_follow_up') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($leads as $lead)
                    <tr>
                        <td class="px-5 py-4 font-bold text-slate-900 dark:text-white">{{ $lead->business_name }}</td>
                        <td class="px-5 py-4"><span class="block font-semibold">{{ $lead->contact_name ?: '—' }}</span><span class="mt-1 block text-xs text-slate-500">{{ $lead->phone ?: $lead->email ?: '—' }}</span></td>
                        <td class="px-5 py-4">{{ __('sales.'.$lead->source) }}</td>
                        <td class="px-5 py-4">{{ __('sales.'.$lead->status) }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ $lead->next_follow_up_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">{{ __('sales.portal_no_leads') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">{{ $leads->links() }}</div>
</section>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6"><h2 class="text-lg font-black">{{ __('sales.portal_commissions') }}</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-start text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70">
                <tr><th class="px-5 py-3">{{ __('sales.commission_records') }}</th><th class="px-5 py-3">{{ __('sales.base_amount') }}</th><th class="px-5 py-3">{{ __('sales.rate') }}</th><th class="px-5 py-3">{{ __('sales.commission') }}</th><th class="px-5 py-3">{{ __('sales.portal_paid') }}</th><th class="px-5 py-3">{{ __('sales.remaining_balance') }}</th><th class="px-5 py-3">{{ __('sales.payout_status') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($commissions as $commission)
                    @php $remainingMinor = max((int) $commission->amount_minor - (int) $commission->paid_amount_minor, 0); @endphp
                    <tr>
                        <td class="px-5 py-4"><span class="font-bold">{{ __('sales.'.$commission->commission_type) }}</span><span class="mt-1 block text-xs text-slate-500">{{ $commission->earned_at?->timezone(config('app.timezone'))->format('Y-m-d') ?? '—' }}</span></td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($commission->base_amount_minor / 100, 2) }} {{ $commission->currency }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($commission->rate_basis_points / 100, 2) }}%</td>
                        <td class="px-5 py-4 font-bold tabular-nums">{{ number_format($commission->amount_minor / 100, 2) }} {{ $commission->currency }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($commission->paid_amount_minor / 100, 2) }} {{ $commission->currency }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($remainingMinor / 100, 2) }} {{ $commission->currency }}</td>
                        <td class="px-5 py-4">{{ __('sales.'.$commission->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-8 text-center text-slate-500">{{ __('sales.portal_no_commissions') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">{{ $commissions->links() }}</div>
</section>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6"><h2 class="text-lg font-black">{{ __('sales.portal_payables') }}</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] text-start text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70">
                <tr><th class="px-5 py-3">{{ __('sales.payable_type') }}</th><th class="px-5 py-3">{{ __('sales.payable_description') }}</th><th class="px-5 py-3">{{ __('sales.payable_amount') }}</th><th class="px-5 py-3">{{ __('sales.portal_paid') }}</th><th class="px-5 py-3">{{ __('sales.remaining_balance') }}</th><th class="px-5 py-3">{{ __('sales.payout_status') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($payables as $payable)
                    @php $remainingPayableMinor = max((int) $payable->amount_minor - (int) $payable->paid_amount_minor, 0); @endphp
                    <tr>
                        <td class="px-5 py-4 font-semibold">{{ __('sales.payable_'.$payable->type) }}</td>
                        <td class="px-5 py-4"><span class="font-semibold">{{ $payable->description }}</span>@if ($payable->notes)<span class="mt-1 block text-xs text-slate-500">{{ $payable->notes }}</span>@endif</td>
                        <td class="px-5 py-4 font-bold tabular-nums">{{ number_format($payable->amount_minor / 100, 2) }} {{ $payable->currency }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($payable->paid_amount_minor / 100, 2) }} {{ $payable->currency }}</td>
                        <td class="px-5 py-4 tabular-nums">{{ number_format($remainingPayableMinor / 100, 2) }} {{ $payable->currency }}</td>
                        <td class="px-5 py-4">{{ __('sales.'.$payable->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-500">{{ __('sales.portal_no_payables') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">{{ $payables->links() }}</div>
</section>

<section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
    <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:px-6"><h2 class="text-lg font-black">{{ __('sales.portal_payouts') }}</h2></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[620px] text-start text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wide text-slate-500 dark:bg-slate-800/70">
                <tr><th class="px-5 py-3">{{ __('sales.payout_reference') }}</th><th class="px-5 py-3">{{ __('sales.payout_method') }}</th><th class="px-5 py-3">{{ __('sales.commission') }}</th><th class="px-5 py-3">{{ __('sales.portal_date') }}</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($payouts as $payout)
                    <tr><td class="px-5 py-4 font-semibold">{{ $payout->payout_reference }}</td><td class="px-5 py-4">{{ __('sales.'.$payout->payout_method) }}</td><td class="px-5 py-4 font-bold tabular-nums">{{ number_format($payout->total_amount_minor / 100, 2) }} {{ $payout->currency }}</td><td class="px-5 py-4 tabular-nums">{{ $payout->paid_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-8 text-center text-slate-500">{{ __('sales.portal_no_payouts') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-slate-200 px-5 py-3 dark:border-slate-800">{{ $payouts->links() }}</div>
</section>

<p class="text-center text-xs leading-6 text-slate-500">{{ __('sales.portal_security_note') }}</p>
@endsection
