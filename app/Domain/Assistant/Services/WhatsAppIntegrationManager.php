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

        return DB::transaction(function () use (
            $tenantId,
            $wabaId,
            $phoneNumberId,
            $accessToken,
            $verified,
        ): TenantWhatsAppIntegration {
            $integration = TenantWhatsAppIntegration::query()->first()
                ?? new TenantWhatsAppIntegration();

            $integration->fill([
                'tenant_id' => $tenantId,
                'waba_id' => $wabaId,
                'phone_number_id' => $phoneNumberId,
                'display_phone_number' => $verified['display_phone_number'],
                'verified_name' => $verified['verified_name'],
                'access_token' => $accessToken,
                'is_enabled' => true,
                'service_message_period' => null,
                'service_messages_reserved' => 0,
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
        return DB::transaction(function () use ($integration): bool {
            $locked = TenantWhatsAppIntegration::query()
                ->whereKey($integration->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (!$locked->hasUsableCredentials()) {
                return false;
            }

            $timezone = (string) data_get(
                $this->currentTenant->get()?->profile,
                'timezone',
                config('app.timezone', 'UTC'),
            );
            $period = now($timezone)->format('Y-m');

            if ($locked->service_message_period !== $period) {
                $locked->service_message_period = $period;
                $locked->service_messages_reserved = 0;
            }

            if ($locked->service_messages_reserved >= 1000) {
                $locked->save();

                return false;
            }

            $locked->service_messages_reserved++;
            $locked->save();

            return true;
        }, 3);
    }
}
