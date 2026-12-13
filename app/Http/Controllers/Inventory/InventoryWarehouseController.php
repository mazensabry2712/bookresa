<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Enums\InventoryStockTransferStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockTransfer;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseSetting;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Inventory\StoreInventoryWarehouseRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class InventoryWarehouseController
{
    public function index(
        Tenant $tenant,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): View {
        $this->ensureTenant($tenant, $currentTenant);
        $defaultWarehouse = $ensureDefault->handle();

        $warehouses = InventoryWarehouse::query()
            ->withCount([
                'stocks as stocked_products_count' => fn (Builder $query): Builder => $query->where('stock_on_hand', '>', 0),
            ])
            ->orderByDesc('id')
            ->paginate(20);

        return view('inventory.warehouses.index', [
            'tenant' => $tenant,
            'warehouses' => $warehouses,
            'defaultWarehouse' => $defaultWarehouse,
        ]);
    }

    public function create(
        Tenant $tenant,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): View {
        $this->ensureTenant($tenant, $currentTenant);
        $defaultWarehouse = $ensureDefault->handle();

        return view('inventory.warehouses.form', [
            'tenant' => $tenant,
            'warehouse' => null,
            'defaultWarehouse' => $defaultWarehouse,
        ]);
    }

    public function store(
        StoreInventoryWarehouseRequest $request,
        Tenant $tenant,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $ensureDefault->handle();
        $data = $request->validated();

        $warehouse = DB::transaction(function () use ($data): InventoryWarehouse {
            $warehouse = InventoryWarehouse::query()->create([
                'code' => $data['code'],
                'name' => ['en' => $data['name_en'], 'ar' => $data['name_ar']],
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'is_active' => (bool) $data['is_active'],
            ]);

            if ((bool) ($data['make_default'] ?? false)) {
                $this->setDefault($warehouse);
            }

            return $warehouse;
        }, attempts: 3);

        return to_route('inventory.warehouses.show', [
            'tenant' => $tenant->slug,
            'warehouse' => $warehouse,
        ])->with('status', __('app.inventory_ui.warehouse_created'));
    }

    public function show(
        Request $request,
        Tenant $tenant,
        InventoryWarehouse $warehouse,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): View {
        $this->ensureTenant($tenant, $currentTenant);
        $defaultWarehouse = $ensureDefault->handle();

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,stocked,out'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $products = InventoryProduct::query()
            ->where('inventory_products.is_active', true)
            ->leftJoin('inventory_warehouse_stocks as warehouse_stock', function (JoinClause $join) use ($warehouse): void {
                $join->on('warehouse_stock.product_id', '=', 'inventory_products.id')
                    ->on('warehouse_stock.tenant_id', '=', 'inventory_products.tenant_id')
                    ->where('warehouse_stock.warehouse_id', '=', $warehouse->getKey());
            })
            ->select('inventory_products.*')
            ->selectRaw('COALESCE(warehouse_stock.stock_on_hand, 0) as selected_warehouse_stock')
            ->when($status === 'stocked', fn (Builder $query): Builder => $query->where('warehouse_stock.stock_on_hand', '>', 0))
            ->when($status === 'out', fn (Builder $query): Builder => $query->where(function (Builder $query): void {
                $query->whereNull('warehouse_stock.stock_on_hand')
                    ->orWhere('warehouse_stock.stock_on_hand', '<=', 0);
            }))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('inventory_products.sku', 'like', $like)
                        ->orWhere('inventory_products.barcode', 'like', $like)
                        ->orWhere('inventory_products.name->en', 'like', $like)
                        ->orWhere('inventory_products.name->ar', 'like', $like);
                });
            })
            ->orderBy('inventory_products.sku')
            ->paginate(25)
            ->withQueryString();

        $totalsByCurrency = InventoryProduct::query()
            ->where('inventory_products.is_active', true)
            ->join('inventory_warehouse_stocks as warehouse_stock', function (JoinClause $join) use ($warehouse): void {
                $join->on('warehouse_stock.product_id', '=', 'inventory_products.id')
                    ->on('warehouse_stock.tenant_id', '=', 'inventory_products.tenant_id')
                    ->where('warehouse_stock.warehouse_id', '=', $warehouse->getKey());
            })
            ->select('inventory_products.currency')
            ->selectRaw('SUM(warehouse_stock.stock_on_hand * inventory_products.cost_minor) as value_minor')
            ->groupBy('inventory_products.currency')
            ->orderBy('inventory_products.currency')
            ->get();

        return view('inventory.warehouses.show', [
            'tenant' => $tenant,
            'warehouse' => $warehouse,
            'defaultWarehouse' => $defaultWarehouse,
            'products' => $products,
            'search' => $search,
            'statusFilter' => $status,
            'totalsByCurrency' => $totalsByCurrency,
        ]);
    }

    public function edit(
        Tenant $tenant,
        InventoryWarehouse $warehouse,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): View {
        $this->ensureTenant($tenant, $currentTenant);
        $defaultWarehouse = $ensureDefault->handle();

        return view('inventory.warehouses.form', [
            'tenant' => $tenant,
            'warehouse' => $warehouse,
            'defaultWarehouse' => $defaultWarehouse,
        ]);
    }

    public function update(
        StoreInventoryWarehouseRequest $request,
        Tenant $tenant,
        InventoryWarehouse $warehouse,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $ensureDefault->handle();
        $data = $request->validated();

        DB::transaction(function () use ($warehouse, $data): void {
            $locked = InventoryWarehouse::query()
                ->whereKey($warehouse->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $settings = InventoryWarehouseSetting::query()->lockForUpdate()->firstOrFail();
            $isDefault = (int) $settings->default_warehouse_id === (int) $locked->getKey();

            if ((bool) $data['is_active'] === false) {
                if ($isDefault) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Choose another active default warehouse before deactivating this warehouse.',
                    ]);
                }

                if ($locked->stocks()->where('stock_on_hand', '>', 0)->exists()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'A warehouse with stock cannot be deactivated until its stock is moved out.',
                    ]);
                }

                if (InventoryStockTransfer::query()
                    ->whereIn('status', [InventoryStockTransferStatus::Dispatched, InventoryStockTransferStatus::PartiallyReceived])
                    ->where(function (Builder $query) use ($locked): void {
                        $query->where('source_warehouse_id', $locked->getKey())
                            ->orWhere('destination_warehouse_id', $locked->getKey());
                    })
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'A warehouse involved in a transfer with stock still in transit cannot be deactivated.',
                    ]);
                }
            }

            $locked->forceFill([
                'code' => $data['code'],
                'name' => ['en' => $data['name_en'], 'ar' => $data['name_ar']],
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'is_active' => (bool) $data['is_active'],
            ])->save();

            if ((bool) ($data['make_default'] ?? false)) {
                if ($locked->is_active === false) {
                    throw ValidationException::withMessages([
                        'make_default' => 'The default warehouse must be active.',
                    ]);
                }

                $settings->forceFill(['default_warehouse_id' => $locked->getKey()])->save();
            }
        }, attempts: 3);

        return to_route('inventory.warehouses.show', [
            'tenant' => $tenant->slug,
            'warehouse' => $warehouse,
        ])->with('status', __('app.inventory_ui.warehouse_updated'));
    }

    private function setDefault(InventoryWarehouse $warehouse): void
    {
        if ($warehouse->is_active === false) {
            throw ValidationException::withMessages([
                'make_default' => 'The default warehouse must be active.',
            ]);
        }

        $settings = InventoryWarehouseSetting::query()->lockForUpdate()->firstOrFail();
        $settings->forceFill(['default_warehouse_id' => $warehouse->getKey()])->save();
    }

    private function ensureTenant(Tenant $tenant, CurrentTenant $currentTenant): void
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
    }
}
