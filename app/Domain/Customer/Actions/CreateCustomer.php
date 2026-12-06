<?php

namespace App\Domain\Customer\Actions;

use App\Domain\Billing\Services\CustomerUsagePolicy;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Services\CustomerIdentity;
use App\Domain\Tenant\Services\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class CreateCustomer
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly CustomerIdentity $identity,
        private readonly CustomerUsagePolicy $usagePolicy,
    ) {
    }

    public function handle(array $data): Customer
    {
        $tenantId = $this->currentTenant->idOrFail();
        $phone = $data['phone'] ?? null;
        $normalizedPhone = $this->identity->normalizePhone($phone);
        $normalizedEmail = filled($data['email'] ?? null) ? strtolower(trim((string) $data['email'])) : null;

        $lockCreationScope = $this->usagePolicy->requiresCreationLock();

        return DB::transaction(function () use ($tenantId, $phone, $normalizedPhone, $normalizedEmail, $data, $lockCreationScope): Customer {
            if ($lockCreationScope) {
                $this->usagePolicy->lockTenantForCustomerCreation();
            }

            if (
                $normalizedPhone !== null
                && Customer::query()->where('normalized_phone', $normalizedPhone)->exists()
            ) {
                throw new RuntimeException('A customer with this phone number already exists.');
            }

            if (
                $normalizedPhone === null
                && $normalizedEmail !== null
                && Customer::query()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()
            ) {
                throw new RuntimeException('A customer with this email already exists.');
            }

            if (!$this->usagePolicy->allowsCreation()) {
                throw new RuntimeException('The included customer limit has been reached.');
            }

            $now = CarbonImmutable::now('UTC');

            return Customer::query()->create([
                'tenant_id' => $tenantId,
                'normalized_phone' => $normalizedPhone,
                'name' => $data['name'],
                'phone' => $phone,
                'email' => $normalizedEmail,
                'is_vip' => (bool) ($data['is_vip'] ?? false),
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        });
    }
}
