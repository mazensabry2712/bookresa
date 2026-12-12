<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseSetting;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EnsureDefaultInventoryWarehouse
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function handle(): InventoryWarehouse
    {
        $tenantId = $this->currentTenant->idOrFail();

        return DB::transaction(function () use ($tenantId): InventoryWarehouse {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first();

            $settings = InventoryWarehouseSetting::query()
                ->with('defaultWarehouse')
                ->first();

            if ($settings?->defaultWarehouse?->is_active) {
                return $settings->defaultWarehouse;
            }

            $code = 'MAIN';
            $suffix = 2;
            while (InventoryWarehouse::query()->where('code', $code)->exists()) {
                $code = 'MAIN-'.$suffix++;
            }

            $warehouse = InventoryWarehouse::query()->create([
                'code' => $code,
                'name' => [
                    'en' => 'Main Warehouse',
                    'ar' => 'المخزن الرئيسي',
                ],
                'is_active' => true,
            ]);

            if ($settings !== null) {
                $settings->forceFill(['default_warehouse_id' => $warehouse->getKey()])->save();
            } else {
                InventoryWarehouseSetting::query()->create([
                    'default_warehouse_id' => $warehouse->getKey(),
                ]);
            }

            return $warehouse;
        }, attempts: 3);
    }
}
