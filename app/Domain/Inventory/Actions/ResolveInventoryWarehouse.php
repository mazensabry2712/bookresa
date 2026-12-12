<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Validation\ValidationException;

final class ResolveInventoryWarehouse
{
    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly EnsureDefaultInventoryWarehouse $ensureDefault,
    ) {
    }

    public function handle(?int $warehouseId = null): InventoryWarehouse
    {
        $this->currentTenant->idOrFail();

        if ($warehouseId !== null) {
            return InventoryWarehouse::query()
                ->where('is_active', true)
                ->findOrFail($warehouseId);
        }

        $warehouse = $this->ensureDefault->handle();

        if ($warehouse->is_active === false) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'The default inventory warehouse must be active.',
            ]);
        }

        return $warehouse;
    }
}
