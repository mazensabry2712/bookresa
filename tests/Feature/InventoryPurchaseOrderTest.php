<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Inventory\Enums\InventoryPurchaseOrderStatus;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryPurchaseOrder;
use App\Domain\Inventory\Models\InventoryPurchaseOrderLine;
use App\Domain\Inventory\Models\InventoryPurchaseOrderReceipt;
use App\Domain\Inventory\Models\InventoryPurchaseOrderReceiptLine;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Models\InventorySupplier;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseStock;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([ModuleSeeder::class, BusinessTypeSeeder::class]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function purchaseOrderTestWorkspace(string $name, ?User $owner = null): array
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

function purchaseOrderTestSupplier(Tenant $tenant, string $code = 'SUP-PO-01'): InventorySupplier
{
    return app(CurrentTenant::class)->run($tenant, fn (): InventorySupplier => InventorySupplier::query()->create([
        'code' => $code,
        'name' => 'Purchase Order Supplier',
        'country_code' => 'EG',
        'is_active' => true,
    ]));
}

function purchaseOrderTestProduct(Tenant $tenant, string $sku = 'PO-PRODUCT-01'): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function () use ($sku): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'PO Supplies', 'ar' => 'مستلزمات أوامر الشراء'],
            'description' => null,
            'sort_order' => 0,
        ]);

        return InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Purchase order product', 'ar' => 'منتج أمر شراء'],
            'description' => null,
            'sku' => $sku,
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 9000,
            'selling_price_minor' => 15000,
            'currency' => 'EGP',
            'reorder_level' => '2.000',
            'is_active' => true,
        ]);
    });
}

function purchaseOrderPayload(InventorySupplier $supplier, InventoryProduct $product): array
{
    return [
        'supplier_id' => $supplier->getKey(),
        'order_date' => '2026-12-13',
        'expected_at' => '2026-12-20',
        'currency' => 'EGP',
        'notes' => 'PO acceptance test',
        'lines' => [[
            'product_id' => $product->getKey(),
            'supplier_sku' => 'SUP-PROD-01',
            'quantity' => '10.000',
            'unit_cost' => '125.50',
        ]],
    ];
}

function purchaseOrderReceiptPayload(InventoryPurchaseOrderLine $line, string $quantity, string $key, string $deliveryRef): array
{
    return [
        'idempotency_key' => $key,
        'supplier_delivery_reference' => $deliveryRef,
        'notes' => 'Delivery test',
        'lines' => [[
            'line_id' => $line->getKey(),
            'quantity' => $quantity,
        ]],
    ];
}

test('purchase order is created as a draft and approval does not change stock', function (): void {
    [$owner, $tenant] = purchaseOrderTestWorkspace('PO Draft Workspace');
    $supplier = purchaseOrderTestSupplier($tenant);
    $product = purchaseOrderTestProduct($tenant);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="supplier_id"', false)
        ->assertSee('data-add-purchase-line', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]), purchaseOrderPayload($supplier, $product))
        ->assertRedirect()->assertSessionHasNoErrors();

    $order = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->with('lines')->firstOrFail());
    expect($order->status)->toBe(InventoryPurchaseOrderStatus::Draft)
        ->and($order->subtotal_minor)->toBe(125500)
        ->and($order->lines)->toHaveCount(1)
        ->and((string) $order->lines[0]->ordered_quantity)->toBe('10.000')
        ->and((string) app(CurrentTenant::class)->run($tenant, fn () => InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))->toBe('0.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertOk()
        ->assertSeeText($order->order_number)
        ->assertSeeText('Purchase order product');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.edit', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertOk()
        ->assertSee('data-purchase-lines', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertRedirect();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->findOrFail($order->getKey())->status))
        ->toBe(InventoryPurchaseOrderStatus::Approved)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(0)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))->toBe('0.000');
});

test('purchase order supports partial receipts, immutable movement links and final completion', function (): void {
    [$owner, $tenant] = purchaseOrderTestWorkspace('PO Partial Receipt Workspace');
    $supplier = purchaseOrderTestSupplier($tenant);
    $product = purchaseOrderTestProduct($tenant);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]), purchaseOrderPayload($supplier, $product))
        ->assertRedirect();

    $order = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->firstOrFail());
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertRedirect();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.receive', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertOk()
        ->assertSee('name="idempotency_key"', false)
        ->assertSee('name="lines[0][quantity]"', false);

    $line = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderLine::query()->firstOrFail());
    $firstReceipt = purchaseOrderReceiptPayload($line, '4.000', (string) Str::uuid(), 'DELIVERY-001');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), $firstReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->findOrFail($order->getKey())->status))
        ->toBe(InventoryPurchaseOrderStatus::PartiallyReceived)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('4.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(1)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceipt::query()->count()))->toBe(1);

    $receipt = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceipt::query()->firstOrFail());
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertOk()
        ->assertSeeText($receipt->receipt_number)
        ->assertSeeText('DELIVERY-001');

    $movement = app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->firstOrFail());
    expect($movement->unit_cost_minor)->toBe(12550)
        ->and($movement->currency)->toBe('EGP')
        ->and($movement->external_reference)->not->toBeNull();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), $firstReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(1)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceipt::query()->count()))->toBe(1);

    $secondReceipt = purchaseOrderReceiptPayload($line, '6.000', (string) Str::uuid(), 'DELIVERY-002');
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), $secondReceipt)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->findOrFail($order->getKey())->status))
        ->toBe(InventoryPurchaseOrderStatus::Received)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('10.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(2)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceiptLine::query()->count()))->toBe(2);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.show', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertOk()
        ->assertSeeText('DELIVERY-001')
        ->assertSeeText('DELIVERY-002');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), [
            ...$secondReceipt,
            'idempotency_key' => (string) Str::uuid(),
            'lines' => [['line_id' => $line->getKey(), 'quantity' => '1.000']],
        ])->assertRedirect()->assertSessionHasErrors('purchase_order');
});

test('purchase order delivery can be received into a selected warehouse', function (): void {
    [$owner, $tenant] = purchaseOrderTestWorkspace('PO Warehouse Receipt Workspace');
    $supplier = purchaseOrderTestSupplier($tenant);
    $product = purchaseOrderTestProduct($tenant);
    $main = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.warehouses.store', ['tenant' => $tenant->slug]), [
            'code' => 'DESTINATION',
            'name_en' => 'Destination Warehouse',
            'name_ar' => 'مخزن الوجهة',
            'is_active' => '1',
            'make_default' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();

    $destination = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouse::query()->where('code', 'DESTINATION')->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]), purchaseOrderPayload($supplier, $product))
        ->assertRedirect();
    $order = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertRedirect();

    $line = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderLine::query()->firstOrFail());
    $payload = [
        ...purchaseOrderReceiptPayload($line, '2.500', (string) Str::uuid(), 'DESTINATION-DELIVERY'),
        'warehouse_id' => $destination->getKey(),
    ];

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('2.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryWarehouseStock::query()->where('warehouse_id', $main->getKey())->where('product_id', $product->getKey())->value('stock_on_hand')) ?? '0.000')
        ->toBe('0.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryWarehouseStock::query()->where('warehouse_id', $destination->getKey())->where('product_id', $product->getKey())->value('stock_on_hand')))
        ->toBe('2.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceipt::query()->firstOrFail()->warehouse_id))
        ->toBe($destination->getKey())
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->firstOrFail()->warehouse_id))
        ->toBe($destination->getKey());
});

test('purchase order receipt rejects over-receiving without partial writes', function (): void {
    [$owner, $tenant] = purchaseOrderTestWorkspace('PO Over Receipt Workspace');
    $supplier = purchaseOrderTestSupplier($tenant);
    $product = purchaseOrderTestProduct($tenant);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]), purchaseOrderPayload($supplier, $product))
        ->assertRedirect();
    $order = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->firstOrFail());
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertRedirect();
    $line = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderLine::query()->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.receipts.store', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]), purchaseOrderReceiptPayload($line, '11.000', (string) Str::uuid(), 'OVER-DELIVERY'))
        ->assertRedirect()->assertSessionHasErrors('lines');

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrderReceipt::query()->count()))->toBe(0)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(0)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))->toBe('0.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryPurchaseOrderLine::query()->firstOrFail()->received_quantity))->toBe('0.000');
});

test('demo viewers can inspect purchase orders but cannot create or approve them', function (): void {
    [$owner, $tenant] = purchaseOrderTestWorkspace('PO Demo Viewer Workspace');
    $supplier = purchaseOrderTestSupplier($tenant);
    $product = purchaseOrderTestProduct($tenant);
    $payload = purchaseOrderPayload($supplier, $product);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenant->slug]), $payload)
        ->assertRedirect();
    $order = app(CurrentTenant::class)->run($tenant, fn () => InventoryPurchaseOrder::query()->firstOrFail());

    $viewer = User::factory()->create(['name' => 'Purchase Order Demo Viewer']);
    TenantMembership::query()->create([
        'tenant_id' => $tenant->getKey(),
        'user_id' => $viewer->getKey(),
        'status' => MembershipStatus::Active,
        'is_primary' => false,
    ]);
    $role = app(TenantRoleProvisioner::class)->provisionRole($tenant, 'demo_viewer');
    $previousTeamId = getPermissionsTeamId();
    setPermissionsTeamId($tenant->getKey());
    try {
        $viewer->assignRole($role);
    } finally {
        setPermissionsTeamId($previousTeamId);
    }

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.index', ['tenant' => $tenant->slug]))
        ->assertOk();
    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.purchase-orders.create', ['tenant' => $tenant->slug]))
        ->assertForbidden();
    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.purchase-orders.approve', ['tenant' => $tenant->slug, 'purchaseOrder' => $order]))
        ->assertForbidden();
});

test('purchase order routes and product references remain tenant scoped', function (): void {
    [$owner, $tenantA] = purchaseOrderTestWorkspace('PO Tenant A');
    $supplierA = purchaseOrderTestSupplier($tenantA, 'SUP-PO-A');
    $productA = purchaseOrderTestProduct($tenantA, 'PO-TENANT-A');

    [, $tenantB] = purchaseOrderTestWorkspace('PO Tenant B', $owner);
    $supplierB = purchaseOrderTestSupplier($tenantB, 'SUP-PO-B');
    $productB = purchaseOrderTestProduct($tenantB, 'PO-TENANT-B');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantB->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenantB->slug]), purchaseOrderPayload($supplierB, $productB))
        ->assertRedirect();
    $orderB = app(CurrentTenant::class)->run($tenantB, fn () => InventoryPurchaseOrder::query()->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.purchase-orders.show', ['tenant' => $tenantA->slug, 'purchaseOrder' => $orderB->getKey()]))
        ->assertNotFound();

    $foreignPayload = purchaseOrderPayload($supplierA, $productB);
    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.purchase-orders.store', ['tenant' => $tenantA->slug]), $foreignPayload)
        ->assertSessionHasErrors('lines.0.product_id');
});
