<?php

namespace App\Domain\Sales\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommissionPolicy;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativeCommissionPolicy;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CaptureSalesReferral
{
    private const REFERRAL_SESSION_KEY = 'bookresa_sales_referral_code';

    private const REFERRAL_COOKIE_NAME = 'bookresa_sales_referral';

    public function resolveFirstTouch(string $fallbackCode, Request $request): string
    {
        $cookieCode = $request->cookie(self::REFERRAL_COOKIE_NAME);

        if (is_string($cookieCode) && trim($cookieCode) !== '') {
            return strtoupper(trim($cookieCode));
        }

        $sessionCode = $request->session()->get(self::REFERRAL_SESSION_KEY);

        if (is_string($sessionCode) && trim($sessionCode) !== '') {
            return strtoupper(trim($sessionCode));
        }

        return strtoupper(trim($fallbackCode));
    }

    public function rememberFirstTouch(string $code, Request $request): void
    {
        $firstTouchCode = $this->resolveFirstTouch($code, $request);
        $request->session()->put(self::REFERRAL_SESSION_KEY, $firstTouchCode);

        $existingCookie = $request->cookie(self::REFERRAL_COOKIE_NAME);

        if (is_string($existingCookie) && trim($existingCookie) !== '') {
            return;
        }

        $representativeId = SalesRepresentative::query()
            ->where('referral_code', $firstTouchCode)
            ->where('status', 'active')
            ->value('id');

        $lifetimeDays = $representativeId !== null
            ? SalesRepresentativeCommissionPolicy::attributionWindowDaysAt((int) $representativeId, now('UTC'))
            : SalesCommissionPolicy::attributionWindowDaysAt(now('UTC'));

        Cookie::queue(cookie(
            self::REFERRAL_COOKIE_NAME,
            $firstTouchCode,
            $lifetimeDays * 24 * 60,
            '/',
            config('session.domain'),
            app()->environment('production') || (bool) config('session.secure'),
            true,
            false,
            'lax',
        ));
    }

    public function forgetFirstTouch(Request $request): void
    {
        $request->session()->forget(self::REFERRAL_SESSION_KEY);

        Cookie::queue(Cookie::forget(
            self::REFERRAL_COOKIE_NAME,
            '/',
            config('session.domain'),
        ));
    }

    public function captureFromSession(Request $request, Tenant $tenant, User $user): void
    {
        $code = $request->cookie(self::REFERRAL_COOKIE_NAME);

        if (!is_string($code) || trim($code) === '') {
            $code = $request->session()->get(self::REFERRAL_SESSION_KEY);
        }

        if (!is_string($code) || trim($code) === '') {
            return;
        }

        try {
            $this->capture($code, $tenant, $user);
        } finally {
            $this->forgetFirstTouch($request);
        }
    }

    public function capture(string $code, Tenant $tenant, User $user): ?SalesLead
    {
        $representative = SalesRepresentative::query()
            ->where('referral_code', strtoupper(trim($code)))
            ->where('status', 'active')
            ->first();

        if ($representative === null) {
            return null;
        }

        return DB::transaction(function () use ($representative, $tenant, $user): ?SalesLead {
            $lockedTenant = DB::table('tenants')
                ->where('id', $tenant->getKey())
                ->lockForUpdate()
                ->first();

            if ($lockedTenant === null) {
                return null;
            }

            $attributionDays = SalesRepresentativeCommissionPolicy::attributionWindowDaysAt(
                (int) $representative->getKey(),
                now('UTC'),
            );

            if (
                $lockedTenant->created_at === null
                || CarbonImmutable::parse($lockedTenant->created_at, 'UTC')
                    ->lessThan(CarbonImmutable::now('UTC')->subDays($attributionDays))
            ) {
                return null;
            }

            if (SalesLead::query()->where('tenant_id', $tenant->getKey())->exists()) {
                return null;
            }

            $subscriptionMorphs = [
                (new Subscription)->getMorphClass(),
                (new WorkspaceFeatureInvoice)->getMorphClass(),
            ];
            $hasPreviousCollectedSubscriptionPayment = Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('payable_type', $subscriptionMorphs)
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->whereNotNull('paid_at')
                ->exists();

            if ($hasPreviousCollectedSubscriptionPayment) {
                return null;
            }

            $profile = BusinessProfile::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->first();
            $email = Str::lower(trim((string) ($profile?->email ?: $user->email)));
            $phone = trim((string) ($profile->phone ?? ''));
            $matchingLeads = collect();

            if ($email !== '' || $phone !== '') {
                $matchingLeads = SalesLead::query()
                    ->whereNull('tenant_id')
                    ->where(function ($query) use ($email, $phone): void {
                        if ($email !== '') {
                            $query->orWhereRaw('LOWER(email) = ?', [$email]);
                        }

                        if ($phone !== '') {
                            $query->orWhere('phone', $phone);
                        }
                    })
                    ->lockForUpdate()
                    ->get();
            }

            if ($matchingLeads->contains(
                fn (SalesLead $lead): bool => (int) $lead->representative_id !== (int) $representative->getKey(),
            )) {
                return null;
            }

            $contact = $matchingLeads->first();

            if ($contact instanceof SalesLead) {
                $contact->forceFill([
                    'tenant_id' => $tenant->getKey(),
                    'status' => $this->trialStatus($tenant),
                    'trial_started_at' => $this->trialStartedAt($tenant),
                ])->save();

                return $contact->fresh();
            }

            $profileName = $profile->name ?? [];
            $businessName = (string) (
                data_get($profileName, 'en')
                ?: data_get($profileName, 'ar')
                ?: $tenant->slug
            );

            return SalesLead::query()->create([
                'representative_id' => $representative->getKey(),
                'tenant_id' => $tenant->getKey(),
                'business_name' => $businessName,
                'contact_name' => $user->name,
                'email' => $email !== '' ? $email : null,
                'phone' => $phone !== '' ? $phone : null,
                'business_type' => $tenant->businessType?->slug,
                'source' => 'referral_link',
                'status' => $this->trialStatus($tenant),
                'trial_started_at' => $this->trialStartedAt($tenant),
                'created_by' => $user->getKey(),
            ]);
        }, 3);
    }

    private function trialStatus(Tenant $tenant): string
    {
        return Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionStatus::Trial->value)
            ->exists() ? 'trial' : 'qualified';
    }

    private function trialStartedAt(Tenant $tenant): ?CarbonImmutable
    {
        $startAt = Subscription::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionStatus::Trial->value)
            ->latest('start_at')
            ->value('start_at');

        return is_string($startAt) ? CarbonImmutable::parse($startAt, 'UTC') : null;
    }
}
