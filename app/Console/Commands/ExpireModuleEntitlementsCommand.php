<?php

namespace App\Console\Commands;

use App\Domain\Module\Actions\ExpireDueModuleEntitlements;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final class ExpireModuleEntitlementsCommand extends Command
{
    protected $signature = 'modules:expire-entitlements';

    protected $description = 'Mark module entitlements as expired after their access window ends.';

    public function handle(
        CurrentTenant $currentTenant,
        ExpireDueModuleEntitlements $expirer,
    ): int {
        $expired = 0;
        $workspaceErrors = 0;

        Tenant::query()
            ->orderBy('id')
            ->chunkById(100, function (Collection $tenants) use (
                $currentTenant,
                $expirer,
                &$expired,
                &$workspaceErrors,
            ): void {
                foreach ($tenants as $tenant) {
                    try {
                        $expired += $currentTenant->run(
                            $tenant,
                            fn (): int => $expirer->handle(),
                        );
                    } catch (Throwable $exception) {
                        report($exception);
                        $workspaceErrors++;
                    }
                }
            });

        $this->info("Expired {$expired} module entitlement(s); {$workspaceErrors} workspace error(s).");

        return $workspaceErrors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
