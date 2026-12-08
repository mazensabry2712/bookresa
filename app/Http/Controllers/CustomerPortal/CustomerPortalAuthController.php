<?php

namespace App\Http\Controllers\CustomerPortal;

use App\Domain\Customer\Models\CustomerAccount;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

final class CustomerPortalAuthController
{
    public function showLogin(Request $request): View
    {
        return view('customer-portal.login', [
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $credentials = [
            'email' => strtolower(trim($validated['email'])),
            'password' => $validated['password'],
            'is_active' => true,
        ];

        if (! Auth::guard('customer')->attempt($credentials, (bool) ($validated['remember'] ?? false))) {
            return back()
                ->withErrors(['email' => __('customer_portal.login_failed')])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        if ($request->session()->has('customer_portal.pending_claim')) {
            return to_route('customer.portal.claim.resume');
        }

        return to_route('customer.portal.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        return to_route('customer.portal.login');
    }

    public function showForgotPassword(): View
    {
        return view('customer-portal.forgot-password');
    }

    public function sendPasswordResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $status = Password::broker('customer_accounts')->sendResetLink([
            'email' => strtolower(trim($validated['email'])),
        ]);

        return back()->with('status', __($status));
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('customer-portal.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);

        $status = Password::broker('customer_accounts')->reset(
            [
                ...$validated,
                'email' => strtolower(trim($validated['email'])),
            ],
            function (CustomerAccount $account) use ($validated): void {
                $account->forceFill([
                    'password' => Hash::make($validated['password']),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($account));
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return to_route('customer.portal.login')->with('status', __($status));
        }

        return back()
            ->withErrors(['email' => __($status)])
            ->withInput($request->only('email'));
    }
}
