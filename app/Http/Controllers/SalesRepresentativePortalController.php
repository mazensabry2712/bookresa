<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesCommissionPayout;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativePayable;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class SalesRepresentativePortalController
{
    public function index(Request $request, AuditLogger $audit): View
    {
        $representative = $this->resolveRepresentative($request, $audit);

        $commissionBalances = SalesCommission::query()
            ->where('representative_id', $representative->getKey())
            ->select('currency')
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'partially_paid') AND amount_minor > paid_amount_minor THEN amount_minor - paid_amount_minor ELSE 0 END) as outstanding_minor")
            ->selectRaw('SUM(paid_amount_minor) as paid_minor')
            ->groupBy('currency')
            ->get();

        $payableBalances = $representative->payables()
            ->select('currency')
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'partially_paid') AND amount_minor > paid_amount_minor THEN amount_minor - paid_amount_minor ELSE 0 END) as outstanding_minor")
            ->selectRaw('SUM(paid_amount_minor) as paid_minor')
            ->groupBy('currency')
            ->get();

        $currencyBalances = $commissionBalances
            ->concat($payableBalances)
            ->groupBy('currency')
            ->map(fn ($balances, string $currency): object => (object) [
                'currency' => $currency,
                'outstanding_minor' => (int) $balances->sum('outstanding_minor'),
                'paid_minor' => (int) $balances->sum('paid_minor'),
            ])
            ->values();

        $leads = $representative->leads()
            ->latest('id')
            ->paginate(10, ['*'], 'leads_page');

        $commissions = $representative->commissions()
            ->latest('earned_at')
            ->paginate(15, ['*'], 'commissions_page');

        $payables = $representative->payables()
            ->latest('id')
            ->paginate(15, ['*'], 'payables_page');

        $payouts = SalesCommissionPayout::query()
            ->where('representative_id', $representative->getKey())
            ->latest('paid_at')
            ->paginate(10, ['*'], 'payouts_page');

        return view('sales.portal', [
            'representative' => $representative,
            'currencyBalances' => $currencyBalances,
            'leads' => $leads,
            'commissions' => $commissions,
            'payables' => $payables,
            'payouts' => $payouts,
            'stats' => [
                'leads' => $representative->leads()->count(),
                'converted' => $representative->leads()->where('status', 'converted')->count(),
                'commissions' => $representative->commissions()->count(),
            ],
        ]);
    }

    private function resolveRepresentative(Request $request, AuditLogger $audit): SalesRepresentative
    {
        $user = $request->user();

        abort_unless(
            $user !== null
            && $user->email_verified_at !== null
            && ! $user->platformAdmin()->exists(),
            403,
            __('sales.portal_access_denied'),
        );

        $email = Str::lower(trim((string) $user->email));

        abort_unless($email !== '', 403, __('sales.portal_access_denied'));

        return DB::transaction(function () use ($user, $email, $audit): SalesRepresentative {
            $representative = SalesRepresentative::query()
                ->where('user_id', $user->getKey())
                ->lockForUpdate()
                ->first();

            if ($representative === null) {
                $representative = SalesRepresentative::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->lockForUpdate()
                    ->first();

                abort_unless(
                    $representative !== null
                    && $representative->user_id === null
                    && $representative->portal_access_enabled
                    && $representative->status === 'active',
                    403,
                    __('sales.portal_access_denied'),
                );

                $representative->forceFill([
                    'user_id' => $user->getKey(),
                ])->save();

                $audit->log('sales.representative_portal_account_linked', $representative, [
                    'representative_id' => (int) $representative->getKey(),
                    'user_id' => (int) $user->getKey(),
                ], $user);
            }

            abort_unless(
                $representative->portal_access_enabled
                && $representative->status === 'active'
                && Str::lower(trim((string) $representative->email)) === $email,
                403,
                __('sales.portal_access_denied'),
            );

            return $representative;
        }, 3);
    }
}
