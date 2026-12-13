<?php

namespace App\\Http\\Controllers\\Inventory;

use App\\Domain\\Inventory\\Actions\\DispatchInventoryStockTransfer;
use App\\Domain\\Inventory\\Actions\\ReceiveInventoryStockTransfer;
use App\\Domain\\Inventory\\Enums\\InventoryStockTransferStatus;
use App\\Domain\\Inventory\\Models\\InventoryProduct;
use App\\Domain\\Inventory\\Models\\InventoryStockTransfer;
use App\\Domain\\Inventory\\Models\\InventoryStockTransferLine;
use App\\Domain\\Inventory\\Models\\InventoryWarehouse;
use App\\Domain\\Tenant\\Models\\Tenant;
use App\\Domain\\Tenant\\Services\\CurrentTenant;
use App\\Http\\Requests\\Inventory\\StoreInventoryStockTransferReceiptRequest;
use App\\Http\\Requests\\Inventory\\StoreInventoryStockTransferRequest;
use Illuminate\\Database\\Eloquent\\Builder;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;
use Illuminate\\View\\View;

final class InventoryStockTransferController
{
    public function index(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,dispatched,partially_received,received,cancelled'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $transfers = InventoryStockTransfer::query()
            ->with(['sourceWarehouse', 'destinationWarehouse'])
            ->withCount('lines')
            ->when($status !== 'all', fn (Builder $query): Builder => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query): Builder => $query->where('transfer_number', 'like', '%'.$search.'%'))
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $counts = InventoryStockTransfer::query()
            ->selectRaw('status, COUNT(*) as transfer_count')
            ->groupBy('status')
            ->pluck('transfer_count', 'status');

        return view('inventory.transfers.index', [
            'tenant' => $tenant,
            'transfers' => $transfers,
            'search' => $search,
            'statusFilter' => $status,
            'counts' => [
                'draft' => (int) $counts->get('draft', 0),
                'dispatched' => (int) $counts->get('dispatched', 0),
                'partially_received' => (int) $counts->get('partially_received', 0),
                'received' => (int) $counts->get('received', 0),
            ],
            'statusLabels' => [
                'draft' => __('app.inventory_ui.transfer_draft'),
                'dispatched' => __('app.inventory_ui.transfer_dispatched'),
                'partially_received' => __('app.inventory_ui.transfer_partially_received'),
                'received' => __('app.inventory_ui.transfer_received'),
                'cancelled' => __('app.inventory_ui.transfer_cancelled'),
            ],
        ]);
    }

    public function create(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);

        return view('inventory.transfers.form', [
            'tenant' => $tenant,
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('code')->get(),
            'products' => InventoryProduct::query()->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function store(
        StoreInventoryStockTransferRequest $request,
        Tenant $tenant,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validated();
        $productIds = collect($data['lines'])->pluck('product_id')->map(static fn ($id): int => (int) $id);
        if ($productIds->unique()->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['lines' => 'Each product can appear only once in a stock transfer.']);
        }

        $transfer = DB::transaction(function () use ($data, $request, $productIds): InventoryStockTransfer {
            $products = InventoryProduct::query()
                ->where('is_active', true)
                ->whereIn('id', $productIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['lines' => 'Select active products from this workspace only.']);
            }

            $transfer = InventoryStockTransfer::query()->create([
                'source_warehouse_id' => $data['source_warehouse_id'],
                'destination_warehouse_id' => $data['destination_warehouse_id'],
                'transfer_number' => 'TRF-'.now()->format('ymd').'-'.Str::upper(Str::random(7)),
                'status' => InventoryStockTransferStatus::Draft,
                'created_by' => $request->user()?->getKey(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['lines'] as $line) {
                /** @var InventoryProduct $product */
                $product = $products->get((int) $line['product_id']);
                InventoryStockTransferLine::query()->create([
                    'transfer_id' => $transfer->getKey(),
                    'product_id' => $product->getKey(),
                    'product_name_snapshot' => $product->name,
                    'sku_snapshot' => $product->sku,
                    'unit_snapshot' => $product->unit,
                    'requested_quantity' => $line['quantity'],
                    'dispatched_quantity' => '0.000',
                    'received_quantity' => '0.000',
                ]);
            }

            return $transfer;
        }, attempts: 3);

        return to_route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer])
            ->with('status', __('app.inventory_ui.transfer_created'));
    }

    public function show(Tenant $tenant, InventoryStockTransfer $transfer, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $transfer->load([
            'sourceWarehouse',
            'destinationWarehouse',
            'creator',
            'dispatcher',
            'canceller',
            'lines',
            'receipts' => fn ($query) => $query->with(['receiver', 'lines.movement', 'lines.transferLine'])->orderByDesc('received_at'),
        ]);

        return view('inventory.transfers.show', [
            'tenant' => $tenant,
            'transfer' => $transfer,
            'dispatchIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function dispatch(
        Request $request,
        Tenant $tenant,
        InventoryStockTransfer $transfer,
        CurrentTenant $currentTenant,
        DispatchInventoryStockTransfer $dispatch,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $dispatch->handle($transfer, $data['idempotency_key'], (int) $request->user()->getKey());

        return to_route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer])
            ->with('status', __('app.inventory_ui.transfer_dispatched_message'));
    }

    public function cancel(Tenant $tenant, InventoryStockTransfer $transfer, Request $request, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);

        DB::transaction(function () use ($transfer, $request): void {
            $locked = InventoryStockTransfer::query()
                ->whereKey($transfer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== InventoryStockTransferStatus::Draft || $locked->receipts()->exists()) {
                throw ValidationException::withMessages([
                    'transfer' => 'A stock transfer can only be cancelled before dispatch.',
                ]);
            }

            $locked->forceFill([
                'status' => InventoryStockTransferStatus::Cancelled,
                'cancelled_by' => $request->user()?->getKey(),
                'cancelled_at' => now(),
            ])->save();
        }, attempts: 3);

        return to_route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer])
            ->with('status', __('app.inventory_ui.transfer_cancelled_message'));
    }

    public function receiveForm(Tenant $tenant, InventoryStockTransfer $transfer, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        abort_unless($transfer->status->canReceive(), 409);
        $transfer->load('sourceWarehouse', 'destinationWarehouse', 'lines');

        return view('inventory.transfers.receive', [
            'tenant' => $tenant,
            'transfer' => $transfer,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function receive(
        StoreInventoryStockTransferReceiptRequest $request,
        Tenant $tenant,
        InventoryStockTransfer $transfer,
        CurrentTenant $currentTenant,
        ReceiveInventoryStockTransfer $receive,
    ): RedirectResponse {
        $this->ensureTenant($tenant, $currentTenant);
        $receipt = $receive->handle($transfer, $request->validated(), (int) $request->user()->getKey());

        return to_route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer])
            ->with('status', __('app.inventory_ui.transfer_receipt_recorded', ['reference' => $receipt->receipt_number]));
    }

    private function ensureTenant(Tenant $tenant, CurrentTenant $currentTenant): void
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
    }
}
