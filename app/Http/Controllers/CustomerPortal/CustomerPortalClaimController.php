<?php

namespace App\\Http\\Controllers\\CustomerPortal;

use App\\Domain\\Booking\\Models\\Booking;
use App\\Domain\\Customer\\Actions\\ClaimCustomerProfile;
use App\\Domain\\Customer\\Models\\Customer;
use App\\Domain\\Customer\\Models\\CustomerAccount;
use App\\Domain\\Tenant\\Models\\Tenant;
use Illuminate\\Database\\QueryException;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Auth;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rules\\Password as PasswordRule;
use Illuminate\\View\\View;
use RuntimeException;

final class CustomerPortalClaimController
{
    public function show(
        Request $request,
        Tenant $tenant,
        string $booking,
    ): View|RedirectResponse {
        $customer = $this->resolveCustomer($tenant, $booking);
        abort_if(blank($customer->email), 422, __('customer_portal.claim_email_required'));

        $link = DB::table('customer_account_customers')
            ->where('customer_id', $customer->getKey())
            ->first();

        $account = Auth::guard('customer')->user();

        if (
            $link !== null
            && $account instanceof CustomerAccount
            && (int) $link->customer_account_id === (int) $account->getKey()
        ) {
            return to_route('customer.portal.dashboard')
                ->with('status', __('customer_portal.profile_already_linked'));
        }

        $profileAlreadyLinked = $link !== null;
        $differentSignedInAccount = $profileAlreadyLinked && $account instanceof CustomerAccount;

        // Keep the verified booking link in the session while the customer signs in.
        // ClaimCustomerProfile is intentionally idempotent for the account that owns
        // an existing link and continues to reject every other account.
        if ($account === null || $profileAlreadyLinked) {
            $request->session()->put('customer_portal.pending_claim', [
                'tenant_id' => $tenant->getKey(),
                'booking_reference' => $booking,
                'expires_at' => now()->addHours(72)->timestamp,
            ]);
        }

        $accountExists = $profileAlreadyLinked || CustomerAccount::query()
            ->whereRaw('LOWER(email) = ?', [strtolower(trim((string) $customer->email))])
            ->exists();

        return view('customer-portal.claim', [
            'tenant' => $tenant,
            'customer' => $customer,
            'accountExists' => $accountExists,
            'authenticatedAccount' => $account,
            'profileAlreadyLinked' => $profileAlreadyLinked,
            'differentSignedInAccount' => $differentSignedInAccount,
        ]);
    }

    public function store(
        Request $request,
        Tenant $tenant,
        string $booking,
        ClaimCustomerProfile $claim,
    ): RedirectResponse {
        $customer = $this->resolveCustomer($tenant, $booking);
        abort_if(blank($customer->email), 422, __('customer_portal.claim_email_required'));

        $account = Auth::guard('customer')->user();

        if ($account instanceof CustomerAccount) {
            try {
                $claim->handle($account, (int) $tenant->getKey(), $booking);

                return to_route('customer.portal.dashboard')
                    ->with('status', __('customer_portal.profile_linked'));
            } catch (RuntimeException $exception) {
                return back()->withErrors(['claim' => $this->claimError($exception)]);
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);

        $email = strtolower(trim((string) $customer->email));

        if (CustomerAccount::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $request->session()->put('customer_portal.pending_claim', [
                'tenant_id' => $tenant->getKey(),
                'booking_reference' => $booking,
                'expires_at' => now()->addHours(72)->timestamp,
            ]);

            return to_route('customer.portal.login', ['email' => $email])
                ->with('status', __('customer_portal.existing_account_sign_in'));
        }

        try {
            $account = DB::transaction(function () use ($validated, $email, $tenant, $booking, $claim): CustomerAccount {
                $newAccount = CustomerAccount::query()->create([
                    'name' => trim($validated['name']),
                    'email' => $email,
                    'email_verified_at' => now(),
                    'password' => $validated['password'],
                    'is_active' => true,
                ]);

                $claim->handle($newAccount, (int) $tenant->getKey(), $booking);

                return $newAccount;
            }, 3);
        } catch (QueryException) {
            return back()->withErrors(['claim' => __('customer_portal.account_creation_conflict')]);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['claim' => $this->claimError($exception)]);
        }

        Auth::guard('customer')->login($account);
        $request->session()->forget('customer_portal.pending_claim');
        $request->session()->regenerate();

        return to_route('customer.portal.dashboard')
            ->with('status', __('customer_portal.account_created_and_linked'));
    }

    public function resume(
        Request $request,
        ClaimCustomerProfile $claim,
    ): RedirectResponse {
        $pending = $request->session()->pull('customer_portal.pending_claim');

        if (
            !is_array($pending)
            || !isset($pending['tenant_id'], $pending['booking_reference'], $pending['expires_at'])
            || (int) $pending['expires_at'] < now()->timestamp
        ) {
            return to_route('customer.portal.dashboard')
                ->withErrors(['claim' => __('customer_portal.claim_session_expired')]);
        }

        $account = $request->user('customer');
        abort_unless($account instanceof CustomerAccount, 403);

        try {
            $claim->handle(
                $account,
                (int) $pending['tenant_id'],
                (string) $pending['booking_reference'],
            );
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'This customer profile is already linked to another account.') {
                // Do not transfer an established profile to a different account.
                // Keep the verified claim in-session so the customer can sign in
                // again with the account that already owns this profile.
                $request->session()->put('customer_portal.pending_claim', $pending);
                Auth::guard('customer')->logout();
                $request->session()->regenerate();

                return to_route('customer.portal.login')
                    ->withErrors(['email' => __('customer_portal.linked_profile_account_mismatch')]);
            }

            return to_route('customer.portal.dashboard')
                ->withErrors(['claim' => $this->claimError($exception)]);
        }

        return to_route('customer.portal.dashboard')
            ->with('status', __('customer_portal.profile_linked'));
    }

    private function resolveCustomer(Tenant $tenant, string $bookingReference): Customer
    {
        $booking = Booking::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->where('booking_reference', $bookingReference)
            ->firstOrFail();

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->whereKey($booking->customer_id)
            ->firstOrFail();
    }

    private function claimError(RuntimeException $exception): string
    {
        return match ($exception->getMessage()) {
            'The customer account is not eligible to claim profiles.' => __('customer_portal.account_not_eligible'),
            'This booking email belongs to another BookResa customer account.' => __('customer_portal.booking_email_owned_by_another_account'),
            'This customer profile has no verified email address.' => __('customer_portal.claim_email_required'),
            'This customer profile is already linked to another account.' => __('customer_portal.profile_already_claimed'),
            default => __('customer_portal.claim_failed'),
        };
    }
}
