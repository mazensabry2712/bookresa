<?php

namespace App\Domain\Customer\Actions;

use App\Domain\Booking\Models\Booking;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAccount;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class ClaimCustomerProfile
{
    public function handle(
        CustomerAccount $account,
        int $tenantId,
        string $bookingReference,
    ): Customer {
        if (! $account->is_active || $account->email_verified_at === null) {
            throw new RuntimeException('The customer account is not eligible to claim profiles.');
        }

        return DB::transaction(function () use ($account, $tenantId, $bookingReference): Customer {
            $booking = Booking::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('booking_reference', $bookingReference)
                ->lockForUpdate()
                ->firstOrFail();

            $customer = Customer::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey($booking->customer_id)
                ->lockForUpdate()
                ->firstOrFail();

            $customerEmail = strtolower(trim((string) $customer->email));
            $accountEmail = strtolower(trim((string) $account->email));

            if ($customerEmail === '' || ! hash_equals($customerEmail, $accountEmail)) {
                throw new RuntimeException('The verified account email does not match this customer profile.');
            }

            $existingLink = DB::table('customer_account_customers')
                ->where('customer_id', $customer->getKey())
                ->lockForUpdate()
                ->first();

            if ($existingLink !== null) {
                if ((int) $existingLink->customer_account_id !== (int) $account->getKey()) {
                    throw new RuntimeException('This customer profile is already linked to another account.');
                }

                return $customer;
            }

            DB::table('customer_account_customers')->insert([
                'customer_account_id' => $account->getKey(),
                'customer_id' => $customer->getKey(),
                'tenant_id' => $tenantId,
                'linked_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $customer;
        }, 3);
    }
}
