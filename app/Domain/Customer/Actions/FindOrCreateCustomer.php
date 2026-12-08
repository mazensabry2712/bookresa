<?php

namespace App\Domain\Customer\Actions;

use App\Domain\Billing\Services\CustomerUsagePolicy;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Services\CustomerIdentity;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class FindOrCreateCustomer
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CustomerIdentity $identity,
        private readonly CustomerUsagePolicy $usagePolicy,
    ) {}

    public function handle(
        string $name,
        ?string $phone = null,
        ?string $email = null,
    ): Customer {
        $tenantId = $this->currentTenant->idOrFail();
        $normalizedPhone = $this->identity->normalizePhone($phone);
        $normalizedEmail = filled($email) ? strtolower(trim($email)) : null;

        $lockCreationScope = $this->usagePolicy->requiresCreationLock();

        return DB::transaction(function () use ($tenantId, $name, $phone, $normalizedPhone, $normalizedEmail, $lockCreationScope): Customer {
            if ($lockCreationScope) {
                $this->usagePolicy->lockTenantForCustomerCreation();
            }

            $query = Customer::query();

            $customer = $normalizedPhone !== null
                ? $query->where('normalized_phone', $normalizedPhone)->first()
                : ($normalizedEmail !== null
                    ? $query->whereRaw('LOWER(email) = ?', [$normalizedEmail])->first()
                    : null);

            if ($customer !== null) {
                $updates = [
                    'name' => $name,
                    'last_seen_at' => CarbonImmutable::now('UTC'),
                ];

                if ($phone !== null && $normalizedPhone === $customer->normalized_phone) {
                    $updates['phone'] = $phone;
                }

                // A repeat booking must not silently replace an established email
                // identity. Workspace staff can correct contact details explicitly.
                if (blank($customer->email) && $normalizedEmail !== null) {
                    $updates['email'] = $normalizedEmail;
                }

                $customer->fill($updates)->save();

                return $customer;
            }

            if (! $this->usagePolicy->allowsCreation()) {
                throw new RuntimeException('The included customer limit has been reached.');
            }

            return Customer::query()->create([
                'tenant_id' => $tenantId,
                'normalized_phone' => $normalizedPhone,
                'name' => $name,
                'phone' => $phone,
                'email' => $normalizedEmail,
                'first_seen_at' => CarbonImmutable::now('UTC'),
                'last_seen_at' => CarbonImmutable::now('UTC'),
            ]);
        });
    }
}
