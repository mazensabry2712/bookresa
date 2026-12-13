<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Actions\RecordInventoryStockMovement;
use App\Domain\Inventory\Enums\InventoryStockTransferStatus;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Inventory\Models\InventoryStockTransfer;
use App\Domain\Inventory\Models\InventoryStockTransferLine;
use App\Domain\Inventory\Models\InventoryStockTransferReceipt;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([ModuleSeeder::class, BusinessTypeSeeder::class]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function inventoryTransferTestWorkspace(string $name, ?User $owner = null): array
{
    $owner ??= User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name,
        'name_en' => $name,
        'name_ar' => $name,
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill(['is_core' => true])->save();
    app(CurrentTenant::class)->run($tenant, function () use ($inventory): void {
        TenantModule::query()->updateOrCreate(
            ['module_id' => $inventory->getKey()],
            ['enabled' => true],
        );
    });

    return [$owner, $tenant];
}

function inventoryTransferTestProduct(Tenant $tenant, string $sku): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function () use ($sku): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'Transfer supplies', 'ar' => 'مستلزمات التحويل'],
            'description' => null,
            'sort_order' => 0,
        ]);

        return InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Transfer test product', 'ar' => 'منتج اختبار التحويل'],
            'description' => null,
            'sku' => $sku,
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 3200,
            'selling_price_minor' => 5200,
            'currency' => 'EGP',
            'reorder_level' => '0.000',
            'is_active' => true,
        ]);
    });
}

function inventoryTransferTestWarehouse(Tenant $tenant, string $code, bool $active = true): InventoryWarehouse
{
    return app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouse::query()->create([
        'code' => $code,
        'name' => ['en' => $code.' Warehouse', 'ar' => 'مخزن '.$code],
        'address' => null,
        'city' => 'Cairo',
        'is_active' => $active,
    ]));
}

function inventoryTransferAddStock(Tenant $tenant, User $actor, InventoryProduct $product, InventoryWarehouse $warehouse, string $quantity): void
{
    app(CurrentTenant::class)->run($tenant, function () use ($actor, $product, $warehouse, $quantity): void {
        app(RecordInventoryStockMovement::class)->handle($product, [
            'type' => 'receipt',
            'warehouse_id' => $warehouse->getKey(),
            'quantity' => $quantity,
            'idempotency_key' => (string) Str::uuid(),
            'external_reference' => 'TRANSFER-TEST-OPENING',
            'notes' => null,
        ], (int) $actor->getKey());
    });
}

function inventoryTransferCreatePayload(InventoryProduct $product, InventoryWarehouse $source, InventoryWarehouse $destination, string $quantity): array
{
    return [
        'source_warehouse_id' => $source->getKey(),
        'destination_warehouse_id' => $destination->getKey(),
        'notes' => 'Inter-warehouse test',
        'lines' => [['product_id' => $product->getKey(), 'quantity' => $quantity]],
    ];
}

test('transfer dispatch and partial receipts keep source, destination, aggregate and in-transit balances consistent', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Lifecycle Workspace');
    $product = inventoryTransferTestProduct($tenant, 'TRF-LIFECYCLE-01');
    $source = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    $destination = inventoryTransferTestWarehouse($tenant, 'BRANCH-DEST');
    inventoryTransferAddStock($tenant, $owner, $product, $source, '6.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenant->slug]), inventoryTransferCreatePayload($product, $source, $destination, '4.000'))
        ->assertRedirect()->assertSessionHasNoErrors();

    $transfer = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail());
    expect($transfer->status)->toBe(InventoryStockTransferStatus::Draft)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))->toBe('6.000');

    $dispatchKey = (string) Str::uuid();
    $dispatchPayload = ['idempotency_key' => $dispatchKey];
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $dispatchPayload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $dispatchPayload)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransfer::query()->findOrFail($transfer->getKey())->status))
        ->toBe(InventoryStockTransferStatus::Dispatched)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryWarehouseStock::query()->where('warehouse_id', $source->getKey())->where('product_id', $product->getKey())->value('stock_on_hand')))
        ->toBe('2.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryWarehouseStock::query()->where('warehouse_id', $destination->getKey())->where('product_id', $product->getKey())->value('stock_on_hand') ?? '0.000'))
        ->toBe('0.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(1);

    $line = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockTransferLine => InventoryStockTransferLine::query()->where('transfer_id', $transfer->getKey())->firstOrFail());
    $receiptKey = (string) Str::uuid();
    $partialReceipt = [
        'idempotency_key' => $receiptKey,
        'lines' => [['line_id' => $line->getKey(), 'quantity' => '1.500']],
        'notes' => 'First delivery',
    ];

    // A product may be archived after dispatch; the in-transit quantity must remain receivable.
    app(CurrentTenant::class)->run($tenant, fn () => InventoryProduct::query()->findOrFail($product->getKey())->forceFill(['is_active' => false])->save());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $partialReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $partialReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransfer::query()->findOrFail($transfer->getKey())->status))
        ->toBe(InventoryStockTransferStatus::PartiallyReceived)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('3.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryWarehouseStock::query()->where('warehouse_id', $destination->getKey())->where('product_id', $product->getKey())->value('stock_on_hand')))
        ->toBe('1.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransferReceipt::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(1);

    $completeReceipt = [
        'idempotency_key' => (string) Str::uuid(),
        'lines' => [['line_id' => $line->getKey(), 'quantity' => '2.500']],
    ];
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $completeReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransfer::query()->findOrFail($transfer->getKey())->status))
        ->toBe(InventoryStockTransferStatus::Received)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryWarehouseStock::query()->where('warehouse_id', $destination->getKey())->where('product_id', $product->getKey())->value('stock_on_hand')))
        ->toBe('4.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('6.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransferReceipt::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(2)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(3);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer]))
        ->assertOk()
        ->assertSeeText($transfer->transfer_number)
        ->assertSeeText(__('app.inventory_ui.transfer_received'))
        ->assertSeeText('TRF-LIFECYCLE-01');
});

test('transfer dispatch validates every source balance before posting any movement', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Atomic Dispatch Workspace');
    $first = inventoryTransferTestProduct($tenant, 'TRF-ATOMIC-01');
    $second = inventoryTransferTestProduct($tenant, 'TRF-ATOMIC-02');
    $source = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    $destination = inventoryTransferTestWarehouse($tenant, 'ATOMIC-DEST');
    inventoryTransferAddStock($tenant, $owner, $first, $source, '5.000');
    inventoryTransferAddStock($tenant, $owner, $second, $source, '1.000');

    $payload = inventoryTransferCreatePayload($first, $source, $destination, '3.000');
    $payload['lines'][] = ['product_id' => $second->getKey(), 'quantity' => '2.000'];
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenant->slug]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $transfer = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail());
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), ['idempotency_key' => (string) Str::uuid()])
        ->assertRedirect()->assertSessionHasErrors('lines');

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransfer::query()->findOrFail($transfer->getKey())->status))
        ->toBe(InventoryStockTransferStatus::Draft)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryWarehouseStock::query()->where('warehouse_id', $source->getKey())->where('product_id', $first->getKey())->value('stock_on_hand')))
        ->toBe('5.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryWarehouseStock::query()->where('warehouse_id', $source->getKey())->where('product_id', $second->getKey())->value('stock_on_hand')))
        ->toBe('1.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(0);
});

test('in-transit transfers prevent warehouse deactivation and cannot be over-received', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Warehouse Safety Workspace');
    $product = inventoryTransferTestProduct($tenant, 'TRF-SAFETY-01');
    $source = inventoryTransferTestWarehouse($tenant, 'SAFETY-SOURCE');
    $destination = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    inventoryTransferAddStock($tenant, $owner, $product, $source, '4.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenant->slug]), inventoryTransferCreatePayload($product, $source, $destination, '4.000'))
        ->assertRedirect()->assertSessionHasNoErrors();
    $transfer = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), ['idempotency_key' => (string) Str::uuid()])
        ->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->put(route('inventory.warehouses.update', ['tenant' => $tenant->slug, 'warehouse' => $source]), [
            'code' => $source->code,
            'name_en' => 'Safety Source',
            'name_ar' => 'مخزن المصدر',
            'is_active' => '0',
            'make_default' => '0',
        ])->assertRedirect()->assertSessionHasErrors('is_active');

    $line = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockTransferLine => InventoryStockTransferLine::query()->where('transfer_id', $transfer->getKey())->firstOrFail());
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->getKey(), 'quantity' => '4.001']],
        ])->assertRedirect()->assertSessionHasErrors('lines');

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransfer::query()->findOrFail($transfer->getKey())->status))
        ->toBe(InventoryStockTransferStatus::Dispatched)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockTransferReceipt::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(0)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->where('transfer_id', $transfer->getKey())->count()))
        ->toBe(1);
});

test('transfer creation rejects identical and cross-tenant warehouse selections', function (): void {
    [$owner, $tenantA] = inventoryTransferTestWorkspace('Transfer Tenant A');
    $productA = inventoryTransferTestProduct($tenantA, 'TRF-TENANT-A');
    $warehouseA = app(CurrentTenant::class)->run($tenantA, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    [, $tenantB] = inventoryTransferTestWorkspace('Transfer Tenant B', $owner);
    $warehouseB = app(CurrentTenant::class)->run($tenantB, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenantA->slug]), inventoryTransferCreatePayload($productA, $warehouseA, $warehouseA, '1.000'))
        ->assertRedirect()->assertSessionHasErrors('destination_warehouse_id');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenantA->slug]), inventoryTransferCreatePayload($productA, $warehouseA, $warehouseB, '1.000'))
        ->assertRedirect()->assertSessionHasErrors('destination_warehouse_id');

    expect(app(CurrentTenant::class)->run($tenantA, fn () => InventoryStockTransfer::query()->count()))->toBe(0);
});

test('draft transfers can be cancelled without stock movement and dispatched transfers cannot be cancelled', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Cancellation Workspace');
    $product = inventoryTransferTestProduct($tenant, 'TRF-CANCEL-01');
    $source = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    $destination = inventoryTransferTestWarehouse($tenant, 'CANCEL-DEST');
    inventoryTransferAddStock($tenant, $owner, $product, $source, '5.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(
            route('inventory.transfers.store', ['tenant' => $tenant->slug]),
            inventoryTransferCreatePayload($product, $source, $destination, '2.000'),
        )->assertRedirect()->assertSessionHasNoErrors();

    $draft = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail(),
    );

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.cancel', ['tenant' => $tenant->slug, 'transfer' => $draft]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryStockTransfer::query()->findOrFail($draft->getKey())->status,
    ))->toBe(InventoryStockTransferStatus::Cancelled)
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand,
        ))->toBe('5.000')
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => InventoryStockMovement::query()->where('transfer_id', $draft->getKey())->count(),
        ))->toBe(0);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(
            route('inventory.transfers.store', ['tenant' => $tenant->slug]),
            inventoryTransferCreatePayload($product, $source, $destination, '2.000'),
        )->assertRedirect()->assertSessionHasNoErrors();

    $dispatched = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryStockTransfer => InventoryStockTransfer::query()->orderByDesc('id')->firstOrFail(),
    );

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $dispatched]), [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.cancel', ['tenant' => $tenant->slug, 'transfer' => $dispatched]))
        ->assertRedirect()
        ->assertSessionHasErrors('transfer');

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryStockTransfer::query()->findOrFail($dispatched->getKey())->status,
    ))->toBe(InventoryStockTransferStatus::Dispatched)
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand,
        ))->toBe('3.000')
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => InventoryStockMovement::query()->where('transfer_id', $dispatched->getKey())->count(),
        ))->toBe(1);
});

test('receipt idempotency rejects changed payloads without double-posting destination stock', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Receipt Idempotency Workspace');
    $product = inventoryTransferTestProduct($tenant, 'TRF-IDEMPOTENCY-01');
    $source = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());
    $destination = inventoryTransferTestWarehouse($tenant, 'IDEMPOTENCY-DEST');
    inventoryTransferAddStock($tenant, $owner, $product, $source, '5.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(
            route('inventory.transfers.store', ['tenant' => $tenant->slug]),
            inventoryTransferCreatePayload($product, $source, $destination, '4.000'),
        )->assertRedirect()->assertSessionHasNoErrors();

    $transfer = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail(),
    );

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

    $line = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryStockTransferLine => InventoryStockTransferLine::query()
            ->where('transfer_id', $transfer->getKey())
            ->firstOrFail(),
    );
    $receiptKey = (string) Str::uuid();
    $receiptPayload = [
        'idempotency_key' => $receiptKey,
        'lines' => [['line_id' => $line->getKey(), 'quantity' => '1.500']],
    ];

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $receiptPayload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $conflictingPayload = $receiptPayload;
    $conflictingPayload['lines'][0]['quantity'] = '2.500';

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), $conflictingPayload)
        ->assertRedirect()
        ->assertSessionHasErrors('receipt');

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryStockTransferReceipt::query()->where('transfer_id', $transfer->getKey())->count(),
    ))->toBe(1)
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => (string) InventoryWarehouseStock::query()
                ->where('warehouse_id', $destination->getKey())
                ->where('product_id', $product->getKey())
                ->value('stock_on_hand'),
        ))->toBe('1.500')
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand,
        ))->toBe('2.500')
        ->and(app(CurrentTenant::class)->run(
            $tenant,
            fn () => InventoryStockMovement::query()->where('transfer_id', $transfer->getKey())->count(),
        ))->toBe(2);
});

test('transfer detail quantities remain separated by stock unit', function (): void {
    [$owner, $tenant] = inventoryTransferTestWorkspace('Transfer Mixed Units Workspace');
    $pieces = inventoryTransferTestProduct($tenant, 'TRF-UNIT-PIECES');
    $kilograms = inventoryTransferTestProduct($tenant, 'TRF-UNIT-KG');

    app(CurrentTenant::class)->run($tenant, function () use ($kilograms): void {
        $kilograms->forceFill(['unit' => 'kg'])->save();
    });

    $source = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle(),
    );
    $destination = inventoryTransferTestWarehouse($tenant, 'MIXED-UNIT-DEST');
    inventoryTransferAddStock($tenant, $owner, $pieces, $source, '4.000');
    inventoryTransferAddStock($tenant, $owner, $kilograms, $source, '5.000');

    $payload = inventoryTransferCreatePayload($pieces, $source, $destination, '2.000');
    $payload['lines'][] = ['product_id' => $kilograms->getKey(), 'quantity' => '3.000'];

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.store', ['tenant' => $tenant->slug]), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $transfer = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryStockTransfer => InventoryStockTransfer::query()->firstOrFail(),
    );

    expect(fn () => app(CurrentTenant::class)->run(
        $tenant,
        fn () => $pieces->fresh()->forceFill(['unit' => 'kg'])->save(),
    ))->toThrow(ValidationException::class);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.dispatch', ['tenant' => $tenant->slug, 'transfer' => $transfer]), [
            'idempotency_key' => (string) Str::uuid(),
        ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer]))
        ->assertOk()
        ->assertSee('2.000 Piece')
        ->assertSee('3.000 Kilogram')
        ->assertDontSee('5.000');

    $lines = app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryStockTransferLine::query()->where('transfer_id', $transfer->getKey())->get()->keyBy('product_id'),
    );

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.transfers.receipts.store', ['tenant' => $tenant->slug, 'transfer' => $transfer]), [
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [
                ['line_id' => $lines->get($pieces->getKey())->getKey(), 'quantity' => '1.000'],
                ['line_id' => $lines->get($kilograms->getKey())->getKey(), 'quantity' => '1.500'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.transfers.show', ['tenant' => $tenant->slug, 'transfer' => $transfer]))
        ->assertOk()
        ->assertSee('1.000 Piece')
        ->assertSee('1.500 Kilogram')
        ->assertDontSee('2.500');
});
