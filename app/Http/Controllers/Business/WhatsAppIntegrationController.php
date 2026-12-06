<?php

namespace App\Http\Controllers\Business;

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Assistant\Services\WhatsAppIntegrationManager;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

final class WhatsAppIntegrationController
{
    public function index(CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();
        abort_unless($tenant !== null, 404);

        return view('business.whatsapp.index', [
            'tenant' => $tenant,
            'integration' => TenantWhatsAppIntegration::query()->first(),
            'webhookUrl' => route('webhooks.whatsapp'),
            'metaAppConfigured' => filled(config('services.meta_whatsapp.app_id'))
                && filled(config('services.meta_whatsapp.app_secret'))
                && filled(config('services.meta_whatsapp.verify_token')),
        ]);
    }

    public function store(
        Request $request,
        WhatsAppIntegrationManager $manager,
    ): RedirectResponse {
        $validator = Validator::make($request->all(), [
            'waba_id' => ['required', 'string', 'max:100', 'regex:/^[0-9]+$/'],
            'phone_number_id' => ['required', 'string', 'max:100', 'regex:/^[0-9]+$/'],
            'access_token' => ['required', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->except('access_token'));
        }

        $validated = $validator->validated();

        try {
            $manager->connect(
                $validated['waba_id'],
                $validated['phone_number_id'],
                $validated['access_token'],
            );
        } catch (WhatsAppIntegrationException) {
            return back()
                ->withErrors([
                    'access_token' => __('app.whatsapp_ui.connection_failed'),
                ])
                ->withInput($request->except('access_token'));
        }

        return redirect()
            ->route('business.whatsapp.index')
            ->with('status', __('app.whatsapp_ui.save_success'));
    }

    public function destroy(WhatsAppIntegrationManager $manager): RedirectResponse
    {
        $manager->disconnect();

        return redirect()
            ->route('business.whatsapp.index')
            ->with('status', __('app.whatsapp_ui.disconnect_success'));
    }
}
