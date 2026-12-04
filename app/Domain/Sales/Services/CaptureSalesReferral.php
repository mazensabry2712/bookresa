<?php

namespace App\Domain\Sales\Services;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Tenant\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CaptureSalesReferral
{
    public function captureFromSession(Request $request, Tenant $tenant, User $user): void
    {
        $code = $request->session()->get('bookresa_sales_referral_code');

        if (!is_string($code) || $code === '') {
            return;
        }

        $this->capture($code, $tenant, $user);
        $request->session()->forget('bookresa_sales_referral_code');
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

            $attributionDays = max((int) config('sales.attribution_window_days', 14), 1);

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

            $subscriptionMorph = (new Subscription)->getMorphClass();
            $hasPreviousCollectedSubscriptionPayment = Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('payable_type', $subscriptionMorph)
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
