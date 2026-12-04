<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Payment\Actions\RecordBookingCommissionRemittance;
use App\Domain\Payment\Models\BookingCommission;
use App\Domain\Payment\Models\BookingCommissionAllocation;
use App\Domain\Payment\Models\WorkspacePayout;
use App\Domain\Payment\Services\BookingCashCommissionLedger;
use App\Domain\Tenant\Models\Tenant;
use App\Http\Requests\Platform\StoreBookingCommissionRemittanceRequest;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformCommissionController
{
    public function index(Request $request, BookingCashCommissionLedger $cashLedger): View
    {
        $this->authorizeFinance();

        $commissionSearch = mb_substr(trim((string) $request->query('commission_search', '')), 0, 100);
        $cashSearch = mb_substr(trim((string) $request->query('cash_search', '')), 0, 100);
        $payoutSearch = mb_substr(trim((string) $request->query('payout_search', '')), 0, 100);
        $payoutStatus = trim((string) $request->query('payout_status', ''));

        if (!in_array($payoutStatus, ['pending', 'paid', 'cancelled'], true)) {
            $payoutStatus = '';
        }

        $earned = DB::table('booking_commissions')
            ->selectRaw('tenant_id, currency, SUM(commission_amount_minor) as commission_minor, SUM(workspace_net_minor) as workspace_net_minor')
            ->groupBy('tenant_id', 'currency')
            ->orderBy('tenant_id')
            ->get();

        $reservedPayouts = DB::table('workspace_payouts')
            ->whereIn('status', ['pending', 'paid'])
            ->selectRaw('tenant_id, currency, SUM(amount_minor) as reserved_minor')
            ->groupBy('tenant_id', 'currency')
            ->get()
            ->keyBy(fn (object $payout): string => (int) $payout->tenant_id.'|'.$payout->currency);

        $balances = $earned->map(function (object $row) use ($reservedPayouts): array {
            $tenant = Tenant::withoutGlobalScopes()
                ->with(['profile' => fn ($query) => $query->withoutGlobalScopes()])
                ->find($row->tenant_id);
            $reservedRow = $reservedPayouts->get((int) $row->tenant_id.'|'.$row->currency);
            $reserved = (int) ($reservedRow->reserved_minor ?? 0);
            $workspaceNet = (int) $row->workspace_net_minor;
            $tenantName = (string) $row->tenant_id;
            $tenantSlug = '';

            if ($tenant !== null) {
                $tenantName = (string) (
                    data_get($tenant->profile?->name, app()->getLocale())
                    ?? data_get($tenant->profile?->name, 'en')
                    ?? $tenant->slug
                );
                $tenantSlug = (string) $tenant->slug;
            }

            return [
                'tenant_id' => (int) $row->tenant_id,
                'tenant_name' => $tenantName,
                'slug' => $tenantSlug,
                'currency' => (string) $row->currency,
                'commission_minor' => (int) $row->commission_minor,
                'workspace_net_minor' => $workspaceNet,
                'reserved_minor' => $reserved,
                'available_minor' => $workspaceNet - $reserved,
            ];
        })->values();

        $relationLoader = [
            'tenant' => fn ($query) => $query->withoutGlobalScopes()
                ->with(['profile' => fn ($profileQuery) => $profileQuery->withoutGlobalScopes()]),
        ];

        $commissionQuery = BookingCommission::withoutGlobalScopes()
            ->with([...$relationLoader, 'payment' => fn ($query) => $query->withoutGlobalScopes()])
            ->when($commissionSearch !== '', function ($query) use ($commissionSearch): void {
                $like = '%'.$commissionSearch.'%';

                $query->where(function ($matches) use ($commissionSearch, $like): void {
                    $matches
                        ->where('currency', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhereHas('payment', fn ($paymentQuery) => $paymentQuery
                            ->withoutGlobalScopes()
                            ->where(function ($paymentMatches) use ($like): void {
                                $paymentMatches
                                    ->where('reference', 'like', $like)
                                    ->orWhere('provider_reference', 'like', $like);
                            }))
                        ->orWhereHas('tenant', function ($tenantQuery) use ($like): void {
                            $tenantQuery->withoutGlobalScopes()
                                ->where(function ($tenantMatches) use ($like): void {
                                    $tenantMatches
                                        ->where('slug', 'like', $like)
                                        ->orWhereHas('profile', function ($profileQuery) use ($like): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($like): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', $like)
                                                        ->orWhere('name->ar', 'like', $like)
                                                        ->orWhere('email', 'like', $like)
                                                        ->orWhere('phone', 'like', $like);
                                                });
                                        });
                                });
                        });

                    if (ctype_digit($commissionSearch)) {
                        $matches
                            ->orWhere('booking_ordinal', (int) $commissionSearch)
                            ->orWhere('customer_ordinal', (int) $commissionSearch);
                    }
                });
            });

        $commissions = $commissionQuery
            ->latest('id')
            ->paginate(16, ['*'], 'commissions_page')
            ->withQueryString();

        $payoutQuery = WorkspacePayout::query()
            ->with([...$relationLoader, 'createdBy'])
            ->when($payoutStatus !== '', fn ($query) => $query->where('status', $payoutStatus))
            ->when($payoutSearch !== '', function ($query) use ($payoutSearch): void {
                $like = '%'.$payoutSearch.'%';

                $query->where(function ($matches) use ($like): void {
                    $matches
                        ->where('reference', 'like', $like)
                        ->orWhere('payout_reference', 'like', $like)
                        ->orWhere('payout_method', 'like', $like)
                        ->orWhere('currency', 'like', $like)
                        ->orWhereHas('tenant', function ($tenantQuery) use ($like): void {
                            $tenantQuery->withoutGlobalScopes()
                                ->where(function ($tenantMatches) use ($like): void {
                                    $tenantMatches
                                        ->where('slug', 'like', $like)
                                        ->orWhereHas('profile', function ($profileQuery) use ($like): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($like): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', $like)
                                                        ->orWhere('name->ar', 'like', $like)
                                                        ->orWhere('email', 'like', $like);
                                                });
                                        });
                                });
                        });
                });
            });

        $payouts = $payoutQuery
            ->latest('id')
            ->paginate(12, ['*'], 'payouts_page')
            ->withQueryString();

        $cashReceivableQuery = BookingCommissionAllocation::withoutGlobalScopes()
            ->where('eligible', true)
            ->where('commission_amount_minor_snapshot', '>', 0)
            ->whereHas('booking', function ($query): void {
                $query->withoutGlobalScopes()
                    ->where('payment_method', 'cash')
                    ->whereHas('cashMovements', fn ($movementQuery) => $movementQuery
                        ->withoutGlobalScopes()
                        ->where('type', 'collection'));
            })
            ->when($cashSearch !== '', function ($query) use ($cashSearch): void {
                $like = '%'.$cashSearch.'%';

                $query->where(function ($matches) use ($cashSearch, $like): void {
                    $matches
                        ->where('currency', 'like', $like)
                        ->orWhereHas('booking', function ($bookingQuery) use ($like): void {
                            $bookingQuery->withoutGlobalScopes()
                                ->where(function ($bookingMatches) use ($like): void {
                                    $bookingMatches
                                        ->where('booking_reference', 'like', $like)
                                        ->orWhereHas('customer', function ($customerQuery) use ($like): void {
                                            $customerQuery->withoutGlobalScopes()
                                                ->where(function ($customerMatches) use ($like): void {
                                                    $customerMatches
                                                        ->where('name', 'like', $like)
                                                        ->orWhere('phone', 'like', $like);
                                                });
                                        });
                                });
                        })
                        ->orWhereHas('tenant', function ($tenantQuery) use ($like): void {
                            $tenantQuery->withoutGlobalScopes()
                                ->where(function ($tenantMatches) use ($like): void {
                                    $tenantMatches
                                        ->where('slug', 'like', $like)
                                        ->orWhereHas('profile', function ($profileQuery) use ($like): void {
                                            $profileQuery->withoutGlobalScopes()
                                                ->where(function ($profileMatches) use ($like): void {
                                                    $profileMatches
                                                        ->where('name->en', 'like', $like)
                                                        ->orWhere('name->ar', 'like', $like)
                                                        ->orWhere('email', 'like', $like);
                                                });
                                        });
                                });
                        });

                    if (ctype_digit($cashSearch)) {
                        $matches->orWhere('booking_ordinal', (int) $cashSearch);
                    }
                });
            });

        $cashReceivableCount = (clone $cashReceivableQuery)->count();

        $cashReceivables = $cashReceivableQuery
            ->with([
                'tenant' => $relationLoader['tenant'],
                'booking' => fn ($query) => $query->withoutGlobalScopes()->with([
                    'customer' => fn ($customerQuery) => $customerQuery->withoutGlobalScopes(),
                ]),
            ])
            ->latest('id')
            ->paginate(12, ['*'], 'cash_page')
            ->withQueryString()
            ->through(function (BookingCommissionAllocation $allocation) use ($cashLedger): array {
                $balance = $cashLedger->balance($allocation);
                $tenant = $allocation->tenant;
                $booking = $allocation->booking;

                $tenantName = (string) (
                    data_get($tenant?->profile?->name, app()->getLocale())
                    ?? data_get($tenant?->profile?->name, 'en')
                    ?? $tenant?->slug
                    ?? $allocation->tenant_id
                );

                return [
                    'allocation_id' => (int) $allocation->getKey(),
                    'tenant_id' => (int) $allocation->tenant_id,
                    'tenant_name' => $tenantName,
                    'tenant_slug' => (string) ($tenant?->slug ?? ''),
                    'booking_reference' => (string) $booking->booking_reference,
                    'customer_name' => (string) ($booking->customer->name ?? '—'),
                    'period_start' => CarbonImmutable::parse((string) $allocation->period_start)->toDateString(),
                    'booking_ordinal' => (int) $allocation->booking_ordinal,
                    'currency' => $allocation->currency,
                    ...$balance,
                ];
            });

        $commissionTotals = DB::table('booking_commissions')
            ->selectRaw('currency, COUNT(*) as record_count, SUM(commission_amount_minor) as total_minor')
            ->groupBy('currency')
            ->get()
            ->keyBy('currency');

        $paidOutTotals = DB::table('workspace_payouts')
            ->where('status', 'paid')
            ->selectRaw('currency, COUNT(*) as record_count, SUM(amount_minor) as total_minor')
            ->groupBy('currency')
            ->get()
            ->keyBy('currency');

        $currencySummaries = $commissionTotals->keys()
            ->merge($paidOutTotals->keys())
            ->unique()
            ->sort()
            ->values()
            ->map(fn ($currency): array => [
                'currency' => $currency,
                'commission_minor' => (int) ($commissionTotals->get($currency)->total_minor ?? 0),
                'commission_count' => (int) ($commissionTotals->get($currency)->record_count ?? 0),
                'paid_out_minor' => (int) ($paidOutTotals->get($currency)->total_minor ?? 0),
                'paid_out_count' => (int) ($paidOutTotals->get($currency)->record_count ?? 0),
            ]);

        $payoutCounts = DB::table('workspace_payouts')
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $stats = [
            'commission_records' => (int) BookingCommission::withoutGlobalScopes()->count(),
            'paid_payouts' => (int) $payoutCounts->get('paid', 0),
            'pending_payouts' => (int) $payoutCounts->get('pending', 0),
            'cash_receivables' => (int) $cashReceivableCount,
        ];

        return view('admin.commissions.index', [
            'balances' => $balances,
            'currencySummaries' => $currencySummaries,
            'stats' => $stats,
            'commissionSearch' => $commissionSearch,
            'cashSearch' => $cashSearch,
            'payoutSearch' => $payoutSearch,
            'payoutStatus' => $payoutStatus,
            'cashReceivables' => $cashReceivables,
            'commissions' => $commissions,
            'payouts' => $payouts,
        ]);
    }

    public function storePayout(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeFinance();

        $validated = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
            'currency' => ['required', 'string', 'size:3'],
            'amount' => ['required', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'payout_method' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $currency = strtoupper(trim($validated['currency']));
        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor <= 0) {
            throw ValidationException::withMessages(['amount' => __('Enter a payout amount greater than zero.')]);
        }

        $tenantId = (int) $validated['tenant_id'];
        $payout = DB::transaction(function () use ($tenantId, $currency, $amountMinor, $validated): WorkspacePayout {
            Tenant::withoutGlobalScopes()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $earnedMinor = (int) BookingCommission::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('currency', $currency)
                ->sum('workspace_net_minor');
            $reservedMinor = (int) WorkspacePayout::query()
                ->where('tenant_id', $tenantId)
                ->where('currency', $currency)
                ->whereIn('status', ['pending', 'paid'])
                ->sum('amount_minor');
            $availableMinor = $earnedMinor - $reservedMinor;

            if ($amountMinor > $availableMinor) {
                throw ValidationException::withMessages([
                    'amount' => __('Payout amount exceeds the available workspace balance.'),
                ]);
            }

            return WorkspacePayout::query()->create([
                'tenant_id' => $tenantId,
                'reference' => 'PAYOUT-'.Str::upper(Str::random(12)),
                'currency' => $currency,
                'amount_minor' => $amountMinor,
                'status' => 'pending',
                'payout_method' => trim((string) ($validated['payout_method'] ?? '')) ?: null,
                'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
                'created_by' => (int) auth()->id(),
                'metadata' => ['source' => 'platform_commission_ledger'],
            ]);
        });

        $audit->log('platform.workspace_payout_reserved', $payout, [
            'tenant_id' => $tenantId,
            'payout_id' => (int) $payout->getKey(),
            'reference' => $payout->reference,
            'amount_minor' => $amountMinor,
            'currency' => $currency,
        ]);

        return back()->with('status', __('Payout reserved successfully.'));
    }

    public function markPayoutPaid(Request $request, int $payout, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeFinance();
        $validated = $request->validate([
            'payout_reference' => ['required', 'string', 'max:128'],
        ]);

        $workspacePayout = DB::transaction(function () use ($payout, $validated): WorkspacePayout {
            $workspacePayout = WorkspacePayout::query()->lockForUpdate()->findOrFail($payout);

            if ($workspacePayout->status !== 'pending') {
                throw ValidationException::withMessages([
                    'payout' => __('Only pending payouts can be marked as paid.'),
                ]);
            }

            $workspacePayout->forceFill([
                'status' => 'paid',
                'payout_reference' => trim($validated['payout_reference']),
                'paid_at' => now(),
            ])->save();

            return $workspacePayout;
        });

        $audit->log('platform.workspace_payout_marked_paid', $workspacePayout, [
            'tenant_id' => (int) $workspacePayout->tenant_id,
            'payout_id' => (int) $workspacePayout->getKey(),
            'reference' => $workspacePayout->reference,
            'payout_reference' => $workspacePayout->payout_reference,
            'amount_minor' => (int) $workspacePayout->amount_minor,
            'currency' => $workspacePayout->currency,
        ]);

        return back()->with('status', __('Payout marked as paid.'));
    }

    public function cancelPayout(int $payout, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeFinance();

        $workspacePayout = DB::transaction(function () use ($payout): WorkspacePayout {
            $workspacePayout = WorkspacePayout::query()->lockForUpdate()->findOrFail($payout);

            if ($workspacePayout->status !== 'pending') {
                throw ValidationException::withMessages([
                    'payout' => __('Only pending payouts can be cancelled.'),
                ]);
            }

            $workspacePayout->forceFill(['status' => 'cancelled'])->save();

            return $workspacePayout;
        });

        $audit->log('platform.workspace_payout_reservation_cancelled', $workspacePayout, [
            'tenant_id' => (int) $workspacePayout->tenant_id,
            'payout_id' => (int) $workspacePayout->getKey(),
            'reference' => $workspacePayout->reference,
        ]);

        return back()->with('status', __('Payout reservation cancelled.'));
    }

    public function storeCashRemittance(
        StoreBookingCommissionRemittanceRequest $request,
        int $allocation,
        RecordBookingCommissionRemittance $recordRemittance,
    ): RedirectResponse {
        $this->authorizeFinance();

        $validated = $request->validated();
        $amountMinor = $this->moneyToMinor((string) $validated['amount']);

        if ($amountMinor <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('Enter a remittance amount greater than zero.'),
            ]);
        }

        try {
            $remittance = $recordRemittance->handle(
                $allocation,
                (string) $validated['type'],
                $amountMinor,
                (string) $validated['external_reference'],
                isset($validated['notes']) ? (string) $validated['notes'] : null,
            );
        } catch (\LogicException|\RuntimeException $exception) {
            return back()->withErrors(['cash_remittance' => $exception->getMessage()])->withInput();
        }

        return back()->with(
            'status',
            $remittance->type === 'received'
                ? __('Cash commission remittance recorded.')
                : __('Cash commission remittance refund recorded.'),
        );
    }

    private function authorizeFinance(): void
    {
        abort_unless(auth()->user()?->platformAdmin?->hasPlatformPermission('finance.manage') === true, 403);
    }

    private function moneyToMinor(string $value): int
    {
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount with no more than two decimal places.')]);
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
