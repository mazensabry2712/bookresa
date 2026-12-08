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

            if ($customerEmail === '') {
                throw new RuntimeException('This customer profile has no verified email address.');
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

            // The signed booking-email link proves control of this profile's email.
            // It may differ from the customer's primary BookResa login email.
            $emailOwner = CustomerAccount::query()
                ->whereRaw('LOWER(email) = ?', [$customerEmail])
                ->first();

            if ($emailOwner !== null && (int) $emailOwner->getKey() !== (int) $account->getKey()) {
                throw new RuntimeException('This booking email belongs to another BookResa customer account.');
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
