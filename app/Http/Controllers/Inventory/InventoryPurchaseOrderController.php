<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Actions\ApproveInventoryPurchaseOrder;
use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Actions\ReceiveInventoryPurchaseOrder;
use App\Domain\Inventory\Enums\InventoryPurchaseOrderStatus;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryPurchaseOrder;
use App\Domain\Inventory\Models\InventorySupplier;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Inventory\StoreInventoryPurchaseOrderReceiptRequest;
use App\Http\Requests\Inventory\StoreInventoryPurchaseOrderRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class InventoryPurchaseOrderController
{
    public function index(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,approved,partially_received,received,cancelled'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $orders = InventoryPurchaseOrder::query()
            ->with('supplier')
            ->withCount('lines')
            ->when($status !== 'all', fn (Builder $query): Builder => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('order_number', 'like', $like)
                        ->orWhereHas('supplier', fn (Builder $supplierQuery): Builder => $supplierQuery->where('name', 'like', $like));
                });
            })
            ->latest('order_date')->latest('id')->paginate(20)->withQueryString();

        $counts = InventoryPurchaseOrder::query()
            ->selectRaw('status, COUNT(*) as order_count')
            ->groupBy('status')->pluck('order_count', 'status');

        return view('inventory.purchase-orders.index', [
            'tenant' => $tenant,
            'orders' => $orders,
            'search' => $search,
            'statusFilter' => $status,
            'counts' => [
                'draft' => (int) $counts->get('draft', 0),
                'approved' => (int) $counts->get('approved', 0),
                'partially_received' => (int) $counts->get('partially_received', 0),
                'received' => (int) $counts->get('received', 0),
            ],
        ]);
    }

    public function create(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);

        return view('inventory.purchase-orders.form', [
            'tenant' => $tenant,
            'purchaseOrder' => null,
            'suppliers' => InventorySupplier::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function store(StoreInventoryPurchaseOrderRequest $request, Tenant $tenant, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validated();
        [$supplier, $products] = $this->resolveSupplierAndProducts($data);

        $purchaseOrder = DB::transaction(function () use ($data, $supplier, $products, $request): InventoryPurchaseOrder {
            $purchaseOrder = InventoryPurchaseOrder::query()->create([
                'supplier_id' => $supplier->getKey(),
                'order_number' => $this->newOrderNumber(),
                'status' => InventoryPurchaseOrderStatus::Draft,
                'order_date' => $data['order_date'],
                'expected_at' => $data['expected_at'] ?? null,
                'currency' => $data['currency'],
                'subtotal_minor' => 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()?->getKey(),
            ]);

            $subtotal = $this->replaceLines($purchaseOrder, $data['lines'], $products);
            $purchaseOrder->forceFill(['subtotal_minor' => $subtotal])->save();

            return $purchaseOrder;
        }, attempts: 3);

        return to_route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
            ->with('status', __('app.inventory_ui.purchase_order_created'));
    }

    public function show(Tenant $tenant, InventoryPurchaseOrder $purchaseOrder, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $purchaseOrder->load([
            'supplier', 'creator', 'approver', 'lines.product',
            'receipts' => fn ($query) => $query->with(['receiver', 'warehouse', 'lines.product', 'lines.movement'])->orderByDesc('received_at'),
        ]);

        return view('inventory.purchase-orders.show', ['tenant' => $tenant, 'purchaseOrder' => $purchaseOrder]);
    }

    public function edit(Tenant $tenant, InventoryPurchaseOrder $purchaseOrder, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        abort_unless($purchaseOrder->status === InventoryPurchaseOrderStatus::Draft, 409);

        return view('inventory.purchase-orders.form', [
            'tenant' => $tenant,
            'purchaseOrder' => $purchaseOrder->load('lines'),
            'suppliers' => InventorySupplier::query()->where('is_active', true)->orderBy('name')->get(),
            'products' => InventoryProduct::query()->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function update(
        StoreInventoryPurchaseOrderRequest $request,
        Tenant $tenant,
        InventoryPurchaseOrder $purchaseOrder,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validated();
        [$supplier, $products] = $this->resolveSupplierAndProducts($data);

        DB::transaction(function () use ($purchaseOrder, $data, $supplier, $products): void {
            $locked = InventoryPurchaseOrder::query()->whereKey($purchaseOrder->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryPurchaseOrderStatus::Draft) {
                throw ValidationException::withMessages(['purchase_order' => 'Only draft purchase orders can be edited.']);
            }

            $locked->forceFill([
                'supplier_id' => $supplier->getKey(),
                'order_date' => $data['order_date'],
                'expected_at' => $data['expected_at'] ?? null,
                'currency' => $data['currency'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $subtotal = $this->replaceLines($locked, $data['lines'], $products);
            $locked->forceFill(['subtotal_minor' => $subtotal])->save();
        }, attempts: 3);

        return to_route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
            ->with('status', __('app.inventory_ui.purchase_order_updated'));
    }

    public function approve(
        Tenant $tenant,
        InventoryPurchaseOrder $purchaseOrder,
        Request $request,
        CurrentTenant $currentTenant,
        ApproveInventoryPurchaseOrder $approve,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $approve->handle($purchaseOrder, (int) $request->user()->getKey());

        return to_route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
            ->with('status', __('app.inventory_ui.purchase_order_approved'));
    }

    public function receiveForm(
        Tenant $tenant,
        InventoryPurchaseOrder $purchaseOrder,
        CurrentTenant $currentTenant,
        EnsureDefaultInventoryWarehouse $ensureDefault,
    ): View {
        $this->ensureTenant($tenant, $currentTenant);
        abort_unless($purchaseOrder->status->canReceive(), 409);
        $purchaseOrder->load(['supplier', 'lines.product']);
        $defaultWarehouse = $ensureDefault->handle();

        return view('inventory.purchase-orders.receive', [
            'tenant' => $tenant,
            'purchaseOrder' => $purchaseOrder,
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('code')->get(),
            'defaultWarehouse' => $defaultWarehouse,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function receive(
        StoreInventoryPurchaseOrderReceiptRequest $request,
        Tenant $tenant,
        InventoryPurchaseOrder $purchaseOrder,
        CurrentTenant $currentTenant,
        ReceiveInventoryPurchaseOrder $receive,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $receipt = $receive->handle($purchaseOrder, $request->validated(), (int) $request->user()->getKey());

        return to_route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
            ->with('status', __('app.inventory_ui.purchase_order_receipt_recorded', ['reference' => $receipt->receipt_number]));
    }

    public function cancel(Tenant $tenant, InventoryPurchaseOrder $purchaseOrder, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);

        DB::transaction(function () use ($purchaseOrder): void {
            $locked = InventoryPurchaseOrder::query()->whereKey($purchaseOrder->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->receipts()->exists() || ! in_array($locked->status, [
                InventoryPurchaseOrderStatus::Draft,
                InventoryPurchaseOrderStatus::Approved,
            ], true)) {
                throw ValidationException::withMessages([
                    'purchase_order' => 'A purchase order can only be cancelled before any stock is received.',
                ]);
            }

            $locked->forceFill(['status' => InventoryPurchaseOrderStatus::Cancelled])->save();
        }, attempts: 3);

        return to_route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $purchaseOrder])
            ->with('status', __('app.inventory_ui.purchase_order_cancelled'));
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0:InventorySupplier,1:\Illuminate\Support\Collection<int,InventoryProduct>}
     */
    private function resolveSupplierAndProducts(array $data): array
    {
        $supplier = InventorySupplier::query()->where('is_active', true)->findOrFail((int) $data['supplier_id']);
        $productIds = collect($data['lines'])->pluck('product_id')->map(static fn ($id): int => (int) $id);

        if ($productIds->unique()->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['lines' => 'Each product can appear only once on a purchase order.']);
        }

        $products = InventoryProduct::query()->where('is_active', true)->whereIn('id', $productIds)->get()->keyBy('id');
        if ($products->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['lines' => 'Select active products from this workspace only.']);
        }

        foreach ($products as $product) {
            if ($product->currency !== $data['currency']) {
                throw ValidationException::withMessages(['currency' => 'The purchase-order currency must match every selected product currency.']);
            }
        }

        return [$supplier, $products];
    }

    /**
     * @param array<int, array{product_id:int|string, quantity:string, unit_cost:string, supplier_sku?:?string}> $lines
     * @param \Illuminate\Support\Collection<int,InventoryProduct> $products
     */
    private function replaceLines(InventoryPurchaseOrder $purchaseOrder, array $lines, $products): int
    {
        $purchaseOrder->lines()->delete();
        $subtotalMinor = 0;

        foreach ($lines as $line) {
            /** @var InventoryProduct $product */
            $product = $products->get((int) $line['product_id']);
            [$whole, $fraction] = array_pad(explode('.', $line['unit_cost'], 2), 2, '');
            $unitCostMinor = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
            [$quantityWhole, $quantityFraction] = array_pad(explode('.', $line['quantity'], 2), 2, '');
            $quantityMilli = ((int) $quantityWhole * 1000) + (int) str_pad($quantityFraction, 3, '0');
            $lineTotalMinor = intdiv(($quantityMilli * $unitCostMinor) + 500, 1000);

            $purchaseOrder->lines()->create([
                'product_id' => $product->getKey(),
                'product_name_snapshot' => $product->name,
                'sku_snapshot' => $product->sku,
                'supplier_sku' => $line['supplier_sku'] ?? null,
                'unit_snapshot' => $product->unit,
                'ordered_quantity' => $line['quantity'],
                'received_quantity' => '0.000',
                'unit_cost_minor' => $unitCostMinor,
                'line_total_minor' => $lineTotalMinor,
            ]);
            $subtotalMinor += $lineTotalMinor;
        }

        return $subtotalMinor;
    }

    private function ensureTenant(Tenant $tenant, CurrentTenant $currentTenant): void
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
    }

    private function newOrderNumber(): string
    {
        return 'PO-'.now()->format('ymd').'-'.Str::upper(Str::random(7));
    }
}
