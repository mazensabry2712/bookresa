<?php

namespace App\Domain\Assistant\Services;

use App\Domain\Assistant\Exceptions\WhatsAppIntegrationException;
use App\Domain\Assistant\Models\TenantWhatsAppIntegration;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Infrastructure\WhatsApp\WhatsAppCloudApi;
use Illuminate\Support\Facades\DB;

final class WhatsAppIntegrationManager
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly WhatsAppCloudApi $cloudApi,
    ) {
    }

    public function connect(string $wabaId, string $phoneNumberId, string $accessToken): TenantWhatsAppIntegration
    {
        $tenantId = $this->currentTenant->idOrFail();
        $wabaId = trim($wabaId);
        $phoneNumberId = trim($phoneNumberId);
        $accessToken = trim($accessToken);

        if ($wabaId === '' || $phoneNumberId === '' || $accessToken === '') {
            throw new WhatsAppIntegrationException('WhatsApp connection details are incomplete.');
        }

        $verified = $this->cloudApi->verifyConnection($wabaId, $phoneNumberId, $accessToken);

        $claimedByAnotherTenant = TenantWhatsAppIntegration::withoutGlobalScopes()
            ->where('phone_number_id', $phoneNumberId)
            ->where('tenant_id', '!=', $tenantId)
            ->exists();

        if ($claimedByAnotherTenant) {
            throw new WhatsAppIntegrationException('This WhatsApp number is already connected to another workspace.');
        }

        $this->cloudApi->subscribeToWebhooks($wabaId, $accessToken);

        return DB::transaction(function () use (
            $tenantId,
            $wabaId,
            $phoneNumberId,
            $accessToken,
            $verified,
        ): TenantWhatsAppIntegration {
            $integration = TenantWhatsAppIntegration::query()->first()
                ?? new TenantWhatsAppIntegration;

            $integration->fill([
                'tenant_id' => $tenantId,
                'waba_id' => $wabaId,
                'phone_number_id' => $phoneNumberId,
                'display_phone_number' => $verified['display_phone_number'],
                'verified_name' => $verified['verified_name'],
                'access_token' => $accessToken,
                'is_enabled' => true,
                'connected_at' => now(),
            ]);
            $integration->save();

            return $integration;
        }, 3);
    }

    public function disconnect(): void
    {
        TenantWhatsAppIntegration::query()->first()?->delete();
    }

    public function reserveFreeServiceMessage(TenantWhatsAppIntegration $integration): bool
    {
        $timezone = (string) data_get(
            $this->currentTenant->get()?->profile,
            'timezone',
            config('app.timezone', 'UTC'),
        );
        $period = now($timezone)->format('Y-m');

        return DB::transaction(function () use ($integration, $period): bool {
            $locked = TenantWhatsAppIntegration::query()
                ->whereKey($integration->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->hasUsableCredentials()) {
                return false;
            }

            DB::table('whatsapp_service_message_usages')->insertOrIgnore([
                'phone_number_id' => $locked->phone_number_id,
                'service_period' => $period,
                'reserved_messages' => 0,
            ]);

            $usage = DB::table('whatsapp_service_message_usages')
                ->where('phone_number_id', $locked->phone_number_id)
                ->where('service_period', $period)
                ->lockForUpdate()
                ->first();

            if ($usage === null || (int) $usage->reserved_messages >= 1000) {
                return false;
            }

            DB::table('whatsapp_service_message_usages')
                ->where('id', $usage->id)
                ->increment('reserved_messages');

            return true;
        }, 3);
    }
}
