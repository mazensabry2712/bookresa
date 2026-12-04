<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Services\CaptureSalesReferral;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Enums\TenantStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class SalesReferralController
{
    public function __invoke(
        Request $request,
        string $code,
        CaptureSalesReferral $captureSalesReferral,
    ): RedirectResponse {
        $representative = SalesRepresentative::query()
            ->where('referral_code', strtoupper(trim($code)))
            ->where('status', 'active')
            ->first();

        if ($representative === null) {
            return to_route('pricing');
        }

        $user = $request->user();

        if ($user !== null && $user->hasVerifiedEmail()) {
            $membership = $user->tenantMemberships()
                ->where('status', MembershipStatus::Active->value)
                ->whereHas('tenant', fn ($query) => $query->where('status', TenantStatus::Active->value))
                ->with('tenant')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->first();

            if ($membership?->tenant !== null) {
                $captureSalesReferral->capture($representative->referral_code, $membership->tenant, $user);

                return to_route('dashboard', ['tenant' => $membership->tenant->slug]);
            }

            if (! $request->session()->has('bookresa_sales_referral_code')) {
                $request->session()->put('bookresa_sales_referral_code', $representative->referral_code);
            }

            return to_route('onboarding.business.create');
        }

        if (! $request->session()->has('bookresa_sales_referral_code')) {
            $request->session()->put('bookresa_sales_referral_code', $representative->referral_code);
        }

        if ($user !== null) {
            return to_route('verification.notice');
        }

        return redirect('/register');
    }
}
