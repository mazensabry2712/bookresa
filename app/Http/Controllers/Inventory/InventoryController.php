<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Actions\RecordInventoryStockMovement;
use App\Domain\Inventory\Actions\ResolveInventoryWarehouse;
use App\Domain\Inventory\Enums\InventoryMovementType;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Inventory\RecordInventoryMovementRequest;
use App\Http\Requests\Inventory\StoreInventoryCategoryRequest;
use App\Http\Requests\Inventory\StoreInventoryProductRequest;
use App\Http\Requests\Inventory\UpdateInventoryCategoryRequest;
use App\Http\Requests\Inventory\UpdateInventoryProductRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class InventoryController
{
    public function index(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        return view('inventory.index', [
            'tenant' => $tenant,
            'stats' => [
                'total' => InventoryProduct::query()->count(),
                'active' => InventoryProduct::query()->where('is_active', true)->count(),
                'low' => $this->lowStockQuery()->count(),
                'out' => $this->outOfStockQuery()->count(),
                'categories' => InventoryCategory::query()->count(),
            ],
            'stockValueByCurrency' => InventoryProduct::query()->where('is_active', true)
                ->select('currency')->selectRaw('SUM(stock_on_hand * cost_minor) as value_minor')
                ->groupBy('currency')->orderBy('currency')->get(),
            'lowStockProducts' => $this->lowStockQuery()->with('category')->orderBy('stock_on_hand')->limit(6)->get(),
            'outOfStockProducts' => $this->outOfStockQuery()->with('category')->orderBy('sku')->limit(6)->get(),
            'recentMovements' => InventoryStockMovement::query()->with('recorder')->latest('recorded_at')->limit(8)->get(),
        ]);
    }

    public function products(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,inactive,low,out'],
            'category' => ['nullable', 'integer'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';
        $categoryId = $filters['category'] ?? null;
        $products = InventoryProduct::query()->with('category')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhere('name->en', 'like', $like)->orWhere('name->ar', 'like', $like);
                });
            })
            ->when($categoryId !== null, fn (Builder $query): Builder => $query->where('category_id', (int) $categoryId))
            ->when($status === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
            ->when($status === 'low', fn (Builder $query): Builder => $this->applyLowStock($query))
            ->when($status === 'out', fn (Builder $query): Builder => $this->applyOutOfStock($query))
            ->orderBy('sku')->paginate(20)->withQueryString();

        return view('inventory.products.index', [
            'tenant' => $tenant, 'products' => $products,
            'categories' => InventoryCategory::query()->orderBy('sort_order')->orderBy('id')->get(),
            'search' => $search, 'statusFilter' => $status,
            'categoryFilter' => $categoryId === null ? '' : (string) $categoryId,
        ]);
    }

    public function create(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        return view('inventory.products.form', [
            'tenant' => $tenant, 'product' => null,
            'categories' => InventoryCategory::query()->orderBy('sort_order')->orderBy('id')->get(),
            'unitLocked' => false,
        ]);
    }

    public function store(StoreInventoryProductRequest $request, Tenant $tenant): RedirectResponse
    {
        $product = InventoryProduct::query()->create($this->productAttributes($request->validated(), true));
        return to_route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product])
            ->with('status', __('app.inventory_ui.product_created'));
    }

    public function edit(Tenant $tenant, InventoryProduct $product, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        return view('inventory.products.form', [
            'tenant' => $tenant, 'product' => $product->load('category'),
            'categories' => InventoryCategory::query()->orderBy('sort_order')->orderBy('id')->get(),
            'unitLocked' => $product->unitIsLocked(),
        ]);
    }

    public function update(UpdateInventoryProductRequest $request, Tenant $tenant, InventoryProduct $product): RedirectResponse
    {
        $product->update($this->productAttributes($request->validated()));
        return to_route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product])
            ->with('status', __('app.inventory_ui.product_updated'));
    }

    public function categories(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        return view('inventory.categories.index', [
            'tenant' => $tenant,
            'categories' => InventoryCategory::query()->withCount('products')
                ->orderBy('sort_order')->orderBy('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function createCategory(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        return view('inventory.categories.form', ['tenant' => $tenant, 'category' => null]);
    }

    public function editCategory(Tenant $tenant, InventoryCategory $category, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        return view('inventory.categories.form', ['tenant' => $tenant, 'category' => $category]);
    }

    public function storeCategory(StoreInventoryCategoryRequest $request, Tenant $tenant): RedirectResponse
    {
        InventoryCategory::query()->create($this->categoryAttributes($request->validated()));
        return to_route('inventory.categories.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.inventory_ui.category_created'));
    }

    public function updateCategory(UpdateInventoryCategoryRequest $request, Tenant $tenant, InventoryCategory $category): RedirectResponse
    {
        $category->update($this->categoryAttributes($request->validated()));
        return to_route('inventory.categories.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.inventory_ui.category_updated'));
    }

    public function destroyCategory(Request $request, Tenant $tenant, InventoryCategory $category, CurrentTenant $currentTenant): RedirectResponse
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        abort_unless($request->user()?->can('inventory.categories.manage'), 403);
        if ($category->products()->exists()) {
            return back()->withErrors(['category' => __('app.inventory_ui.category_has_products')]);
        }
        $category->delete();
        return to_route('inventory.categories.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.inventory_ui.category_deleted'));
    }

    public function stockForm(
        Request $request,
        Tenant $tenant,
        string $type,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
        ResolveInventoryWarehouse $resolveWarehouse,
    ): View {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $operations = [
            'receipt' => ['permission' => 'inventory.stock.receive', 'title' => 'receive_stock'],
            'issue' => ['permission' => 'inventory.stock.issue', 'title' => 'issue_stock'],
            'adjustment' => ['permission' => 'inventory.stock.adjust', 'title' => 'adjust_stock'],
        ];
        abort_unless(isset($operations[$type]), 404);
        abort_unless($request->user()?->can($operations[$type]['permission']), 403);

        $filters = $request->validate([
            'product' => ['nullable', 'integer'],
            'warehouse' => ['nullable', 'integer'],
        ]);
        $defaultWarehouse = $ensureDefault->handle();
        $selectedWarehouse = isset($filters['warehouse'])
            ? $resolveWarehouse->handle((int) $filters['warehouse'])
            : $defaultWarehouse;
        $warehouses = InventoryWarehouse::query()->where('is_active', true)->orderBy('code')->get();
        $products = InventoryProduct::query()->where('is_active', true)->orderBy('sku')->get();
        $selectedProduct = isset($filters['product'])
            ? InventoryProduct::query()->where('is_active', true)->findOrFail((int) $filters['product'])
            : null;
        $selectedWarehouseBalance = $selectedProduct
            ? (string) (InventoryWarehouseStock::query()
                ->where('warehouse_id', $selectedWarehouse->getKey())
                ->where('product_id', $selectedProduct->getKey())
                ->value('stock_on_hand') ?? '0.000')
            : null;

        return view('inventory.stock.form', [
            'tenant' => $tenant,
            'products' => $products,
            'selectedProduct' => $selectedProduct,
            'warehouses' => $warehouses,
            'selectedWarehouse' => $selectedWarehouse,
            'defaultWarehouse' => $defaultWarehouse,
            'selectedWarehouseBalance' => $selectedWarehouseBalance,
            'movementType' => $type,
            'operation' => $operations[$type],
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function storeStockMovement(
        RecordInventoryMovementRequest $request,
        Tenant $tenant,
        string $type,
        CurrentTenant $currentTenant,
        RecordInventoryStockMovement $recordMovement,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $data = $request->validated();
        $product = InventoryProduct::query()->findOrFail((int) $data['product_id']);
        $movement = $recordMovement->handle($product, $data, $request->user()?->getKey());

        return to_route('inventory.movements.index', ['tenant' => $tenant->slug, 'search' => $movement->reference])
            ->with('status', $this->movementMessage($movement));
    }

    public function movements(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:all,receipt,issue,adjustment'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $type = $filters['type'] ?? 'all';
        $movements = InventoryStockMovement::query()->with(['product', 'warehouse', 'recorder'])
            ->when($type !== 'all', fn (Builder $query): Builder => $query->where('movement_type', $type))
            ->when(isset($filters['from']), fn (Builder $query): Builder => $query->where('recorded_at', '>=', $filters['from'].' 00:00:00'))
            ->when(isset($filters['to']), fn (Builder $query): Builder => $query->where('recorded_at', '<=', $filters['to'].' 23:59:59'))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('reference', 'like', $like)->orWhere('external_reference', 'like', $like)
                        ->orWhere('sku_snapshot', 'like', $like)->orWhere('product_name_snapshot->en', 'like', $like)
                        ->orWhere('product_name_snapshot->ar', 'like', $like);
                });
            })
            ->latest('recorded_at')->latest('id')->paginate(25)->withQueryString();
        $counts = InventoryStockMovement::query()->where('recorded_at', '>=', now()->subDays(30))
            ->selectRaw('movement_type, COUNT(*) as movement_count')
            ->groupBy('movement_type')->pluck('movement_count', 'movement_type');

        return view('inventory.movements.index', [
            'tenant' => $tenant, 'movements' => $movements, 'search' => $search, 'typeFilter' => $type,
            'fromFilter' => $filters['from'] ?? '', 'toFilter' => $filters['to'] ?? '',
            'recentCounts' => [
                'receipt' => (int) $counts->get('receipt', 0),
                'issue' => (int) $counts->get('issue', 0),
                'adjustment' => (int) $counts->get('adjustment', 0),
            ],
        ]);
    }

    public function reports(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $filters = $request->validate([
            'status' => ['nullable', 'in:all,low,out'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $status = $filters['status'] ?? 'all';
        $search = trim((string) ($filters['search'] ?? ''));
        $products = InventoryProduct::query()->where('is_active', true)->with('category')
            ->when($status === 'low', fn (Builder $query): Builder => $this->applyLowStock($query))
            ->when($status === 'out', fn (Builder $query): Builder => $this->applyOutOfStock($query))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('sku', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhere('name->en', 'like', $like)->orWhere('name->ar', 'like', $like);
                });
            })
            ->orderBy('sku')->paginate(25)->withQueryString();

        return view('inventory.reports.index', [
            'tenant' => $tenant, 'products' => $products, 'search' => $search, 'statusFilter' => $status,
            'stats' => [
                'low' => $this->lowStockQuery()->count(),
                'out' => $this->outOfStockQuery()->count(),
                'active' => InventoryProduct::query()->where('is_active', true)->count(),
            ],
            'stockValueByCurrency' => InventoryProduct::query()->where('is_active', true)
                ->select('currency')->selectRaw('SUM(stock_on_hand * cost_minor) as value_minor')
                ->groupBy('currency')->orderBy('currency')->get(),
        ]);
    }

    public function storeMovement(
        RecordInventoryMovementRequest $request,
        Tenant $tenant,
        InventoryProduct $product,
        CurrentTenant $currentTenant,
        RecordInventoryStockMovement $recordMovement,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);
        $movement = $recordMovement->handle($product, $request->validated(), $request->user()?->getKey());
        return to_route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product])
            ->with('status', $this->movementMessage($movement));
    }

    private function movementMessage(InventoryStockMovement $movement): string
    {
        return match ($movement->getRawOriginal('movement_type')) {
            InventoryMovementType::Receipt->value => __('app.inventory_ui.receipt_recorded'),
            InventoryMovementType::Issue->value => __('app.inventory_ui.issue_recorded'),
            InventoryMovementType::Adjustment->value => __('app.inventory_ui.adjustment_recorded'),
            default => __('app.inventory_ui.adjustment_recorded'),
        };
    }

    private function lowStockQuery(): Builder
    {
        return $this->applyLowStock(InventoryProduct::query());
    }

    private function outOfStockQuery(): Builder
    {
        return $this->applyOutOfStock(InventoryProduct::query());
    }

    private function applyLowStock(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('reorder_level', '>', 0)
            ->where('stock_on_hand', '>', 0)->whereColumn('stock_on_hand', '<=', 'reorder_level');
    }

    private function applyOutOfStock(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('stock_on_hand', '<=', 0);
    }

    private function categoryAttributes(array $data): array
    {
        return [
            'name' => ['en' => $data['name_en'], 'ar' => $data['name_ar'] ?: $data['name_en']],
            'description' => ['en' => $data['description_en'] ?: null, 'ar' => $data['description_ar'] ?: null],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    private function productAttributes(array $data, bool $creating = false): array
    {
        return [
            'category_id' => $data['category_id'] ?: null,
            'name' => ['en' => $data['name_en'], 'ar' => $data['name_ar'] ?: $data['name_en']],
            'description' => ['en' => $data['description_en'] ?: null, 'ar' => $data['description_ar'] ?: null],
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?: null,
            'unit' => $data['unit'],
            'cost_minor' => $this->toMinorUnits($data['cost_price']),
            'selling_price_minor' => $this->toMinorUnits($data['selling_price'] ?? null),
            'currency' => $data['currency'],
            'reorder_level' => $data['reorder_level'],
            'is_active' => (bool) ($data['is_active'] ?? ($creating ? true : false)),
        ];
    }

    private function toMinorUnits(?string $amount): ?int
    {
        if ($amount === null || $amount === '') {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
