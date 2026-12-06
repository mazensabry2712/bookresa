<?php

namespace App\Http\Controllers\Business;

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Services\WhatsAppIntegrationManager;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class WhatsAppIntegrationController
{
    public function index(CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        $nonceKey = 'bookresa.whatsapp.embedded_signup_nonce.'.$tenant->getKey();
        $nonce = session()->get($nonceKey);

        if (!is_string($nonce) || strlen($nonce) !== 64) {
            $nonce = Str::random(64);
            session()->put($nonceKey, $nonce);
        }

        return view('business.whatsapp.index', [
            'tenant' => $tenant,
            'integration' => TenantWhatsAppIntegration::query()->first(),
            'webhookUrl' => route('webhooks.whatsapp'),
            'metaAppId' => (string) config('services.meta_whatsapp.app_id', ''),
            'metaSignupConfigId' => (string) config('services.meta_whatsapp.embedded_signup_config_id', ''),
            'metaGraphVersion' => (string) config('services.meta_whatsapp.graph_version', 'v27.0'),
            'embeddedSignupNonce' => $nonce,
            'metaAppConfigured' => filled(config('services.meta_whatsapp.app_id'))
                && filled(config('services.meta_whatsapp.app_secret'))
                && filled(config('services.meta_whatsapp.verify_token'))
                && filled(config('services.meta_whatsapp.embedded_signup_config_id')),
        ]);
    }

    public function completeEmbeddedSignup(
        Request $request,
        CurrentTenant $currentTenant,
        WhatsAppIntegrationManager $manager,
    ): JsonResponse {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:2000'],
            'waba_id' => ['required', 'string', 'max:100', 'regex:/^[0-9]+$/'],
            'phone_number_id' => ['required', 'string', 'max:100', 'regex:/^[0-9]+$/'],
            'pin' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'nonce' => ['required', 'string', 'size:64'],
        ]);

        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        $tenantId = (int) $tenant->getKey();
        $nonceKey = 'bookresa.whatsapp.embedded_signup_nonce.'.$tenantId;
        $expectedNonce = $request->session()->pull($nonceKey);

        if (
            !is_string($expectedNonce)
            || !hash_equals($expectedNonce, $validated['nonce'])
        ) {
            return response()->json([
                'message' => __('app.whatsapp_ui.session_expired'),
            ], 419);
        }

        try {
            $integration = $manager->connectFromEmbeddedSignup(
                $validated['code'],
                $validated['waba_id'],
                $validated['phone_number_id'],
                $validated['pin'],
            );
        } catch (WhatsAppIntegrationException) {
            $nextNonce = Str::random(64);
            $request->session()->put($nonceKey, $nextNonce);

            return response()->json([
                'message' => __('app.whatsapp_ui.connection_failed'),
                'nonce' => $nextNonce,
            ], 422);
        }

        return response()->json([
            'message' => __('app.whatsapp_ui.save_success'),
            'phone' => $integration->display_phone_number ?: $integration->phone_number_id,
            'redirect' => route('business.whatsapp.index', [
                'tenant' => $tenant->slug,
            ]),
        ]);
    }

    public function destroy(
        CurrentTenant $currentTenant,
        WhatsAppIntegrationManager $manager,
    ): RedirectResponse {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        $manager->disconnect();

        return redirect()
            ->route('business.whatsapp.index', [
                'tenant' => $tenant->slug,
            ])
            ->with('status', __('app.whatsapp_ui.disconnect_success'));
    }
}
