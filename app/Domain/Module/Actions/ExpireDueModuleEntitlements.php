<?php

namespace App\Domain\Module\Actions;

use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Support\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ExpireDueModuleEntitlements
{
    public function handle(?CarbonInterface $at = null): int
    {
        $at ??= now();
        $expiredCount = 0;

        TenantModuleEntitlement::query()
            ->where('status', ModuleEntitlementStatus::Active->value)
            ->whereNull('revoked_at')
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $at)
            ->orderBy('id')
            ->chunkById(100, function (Collection $batch) use ($at, &$expiredCount): void {
                /** @var Collection<int, TenantModuleEntitlement> $batch */
                foreach ($batch as $candidate) {
                    $expired = DB::transaction(function () use ($candidate, $at): bool {
                        $entitlement = TenantModuleEntitlement::query()
                            ->whereKey($candidate->getKey())
                            ->lockForUpdate()
                            ->first();

                        if (
                            $entitlement === null
                            || $entitlement->status !== ModuleEntitlementStatus::Active
                            || $entitlement->revoked_at !== null
                            || $entitlement->ends_at === null
                            || $entitlement->ends_at->greaterThan($at)
                        ) {
                            return false;
                        }

                        $metadata = array_merge($entitlement->metadata ?? [], [
                            'expired_at' => $at->toIso8601String(),
                            'expiration_reason' => 'The entitlement access window ended.',
                        ]);

                        $entitlement->forceFill([
                            'status' => ModuleEntitlementStatus::Expired,
                            'metadata' => $metadata,
                        ])->save();

                        app(AuditLogger::class)->log(
                            'module.entitlement_expired',
                            $entitlement,
                            [
                                'tenant_id' => (int) $entitlement->tenant_id,
                                'module_id' => (int) $entitlement->module_id,
                                'module_key' => $entitlement->module?->key,
                                'entitlement_id' => (int) $entitlement->getKey(),
                                'source' => (string) $entitlement->getRawOriginal('source'),
                                'reference' => $entitlement->reference,
                                'ends_at' => $entitlement->ends_at?->toIso8601String(),
                            ],
                        );

                        return true;
                    });

                    if ($expired) {
                        $expiredCount++;
                    }
                }
            });

        return $expiredCount;
    }
}
