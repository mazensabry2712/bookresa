<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Actions\RecordInventoryStockMovement;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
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
    $this->seed([
        ModuleSeeder::class,
        BusinessTypeSeeder::class,
    ]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function inventoryTestWorkspace(string $name, ?User $owner = null): array
{
    $owner ??= User::factory()->create([
        'name' => $name.' Owner',
    ]);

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

function inventoryTestProduct(Tenant $tenant, string $sku = 'INV-TEST-001', string $stock = '5.000'): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function () use ($sku, $stock): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'Test supplies', 'ar' => 'مستلزمات تجريبية'],
            'description' => null,
            'sort_order' => 0,
        ]);

        $product = InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Inventory Test Product', 'ar' => 'منتج مخزون تجريبي'],
            'description' => ['en' => 'Test fixture', 'ar' => 'بيانات اختبار'],
            'sku' => $sku,
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 2500,
            'selling_price_minor' => 3500,
            'currency' => 'EGP',
            'reorder_level' => '2.000',
            'is_active' => true,
        ]);

        $product->forceFill(['stock_on_hand' => $stock])->save();
        $warehouse = app(EnsureDefaultInventoryWarehouse::class)->handle();
        InventoryWarehouseStock::query()->create([
            'warehouse_id' => $warehouse->getKey(),
            'product_id' => $product->getKey(),
            'stock_on_hand' => $stock,
        ]);

        return $product->fresh();
    });
}

test('workspace owner can open every independent inventory page', function (): void {
    [$owner, $tenant] = inventoryTestWorkspace('Inventory Workspace Pages');
    $product = inventoryTestProduct($tenant);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.title'));

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.products.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.product_list'))
        ->assertDontSee('name="name_en"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.products.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="name_en"', false)
        ->assertDontSee('name="quantity"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.products.edit', ['tenant' => $tenant->slug, 'product' => $product]))
        ->assertOk()
        ->assertSee('name="name_en"', false)
        ->assertDontSee('name="quantity"', false)
        ->assertDontSee('name="counted_quantity"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.categories.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.category_list'))
        ->assertDontSee('name="name_en"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.categories.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="name_en"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.categories.edit', ['tenant' => $tenant->slug, 'category' => $product->category_id]))
        ->assertOk()
        ->assertSee('name="name_en"', false)
        ->assertDontSee('name="quantity"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt', 'product' => $product->getKey()]))
        ->assertOk()
        ->assertSee('name="quantity"', false)
        ->assertDontSee('name="name_en"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'issue', 'product' => $product->getKey()]))
        ->assertOk()
        ->assertSee('name="quantity"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'adjustment', 'product' => $product->getKey()]))
        ->assertOk()
        ->assertSee('name="counted_quantity"', false)
        ->assertDontSee('name="quantity"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.movements.index', ['tenant' => $tenant->slug]))
        ->assertOk();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.reports.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.stock_health'));
});

test('stock operations are idempotent and reject invalid balances without changing the ledger', function (): void {
    [$owner, $tenant] = inventoryTestWorkspace('Inventory Stock Safety');
    $product = inventoryTestProduct($tenant, 'INV-SAFETY-001', '5.000');
    $receiptKey = (string) Str::uuid();

    $receipt = [
        'product_id' => $product->getKey(),
        'quantity' => '2.500',
        'idempotency_key' => $receiptKey,
        'external_reference' => 'SUPPLIER-RECEIPT-001',
        'notes' => 'Initial test receipt',
    ];

    $postMovement = fn (string $type, array $payload) => $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.stock.store', ['tenant' => $tenant->slug, 'type' => $type]), $payload);

    $postMovement('receipt', $receipt)->assertRedirect()->assertSessionHasNoErrors();
    $postMovement('receipt', $receipt)->assertRedirect()->assertSessionHasNoErrors();

    $snapshot = fn (): array => app(CurrentTenant::class)->run($tenant, fn (): array => [
        'stock' => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand,
        'movements' => InventoryStockMovement::query()->count(),
    ]);

    expect($snapshot())->toBe([
        'stock' => '7.500',
        'movements' => 1,
    ]);

    $postMovement('receipt', [...$receipt, 'quantity' => '3.000'])
        ->assertRedirect()
        ->assertSessionHasErrors('movement');

    $postMovement('issue', [
        'product_id' => $product->getKey(),
        'quantity' => '8.000',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect()->assertSessionHasErrors('quantity');

    expect($snapshot())->toBe([
        'stock' => '7.500',
        'movements' => 1,
    ]);

    $postMovement('issue', [
        'product_id' => $product->getKey(),
        'quantity' => '3.125',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $postMovement('adjustment', [
        'product_id' => $product->getKey(),
        'counted_quantity' => '2.125',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect()->assertSessionHasNoErrors();

    $postMovement('adjustment', [
        'product_id' => $product->getKey(),
        'counted_quantity' => '2.125',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertRedirect()->assertSessionHasErrors('counted_quantity');

    expect($snapshot())->toBe([
        'stock' => '2.125',
        'movements' => 3,
    ]);
});

test('inventory product binding and stock posting cannot cross tenant boundaries', function (): void {
    [$owner, $tenantA] = inventoryTestWorkspace('Inventory Tenant A');
    $productA = inventoryTestProduct($tenantA, 'INV-TENANT-A');

    [, $tenantB] = inventoryTestWorkspace('Inventory Tenant B', $owner);
    $productB = inventoryTestProduct($tenantB, 'INV-TENANT-B');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.products.edit', ['tenant' => $tenantA->slug, 'product' => $productB->getKey()]))
        ->assertNotFound();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.stock.store', ['tenant' => $tenantA->slug, 'type' => 'receipt']), [
            'product_id' => $productB->getKey(),
            'quantity' => '1.000',
            'idempotency_key' => (string) Str::uuid(),
        ])
        ->assertNotFound();

    expect(app(CurrentTenant::class)->run($tenantB, fn () => (string) $productB->fresh()->stock_on_hand))
        ->toBe('5.000');
});

test('product units cannot change after stock activity but remain editable before activity', function (): void {
    [$owner, $tenant] = inventoryTestWorkspace('Inventory Unit Lock');

    $locked = inventoryTestProduct($tenant, 'INV-UNIT-LOCKED', '5.000');
    $updatePayload = [
        'name_en' => 'Inventory Test Product',
        'name_ar' => 'منتج مخزون تجريبي',
        'description_en' => 'Test fixture',
        'description_ar' => 'بيانات اختبار',
        'sku' => $locked->sku,
        'barcode' => '',
        'category_id' => $locked->category_id,
        'unit' => 'kg',
        'cost_price' => '25.00',
        'selling_price' => '35.00',
        'currency' => 'EGP',
        'reorder_level' => '2.000',
        'is_active' => '1',
    ];

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->put(route('inventory.products.update', ['tenant' => $tenant->slug, 'product' => $locked]), $updatePayload)
        ->assertRedirect()
        ->assertSessionHasErrors('unit');

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryProduct::query()->findOrFail($locked->getKey())->unit,
    ))->toBe('piece');

    $movementsProduct = inventoryTestProduct($tenant, 'INV-UNIT-HISTORY', '0.000');
    app(CurrentTenant::class)->run($tenant, function () use ($owner, $movementsProduct): void {
        $warehouse = app(EnsureDefaultInventoryWarehouse::class)->handle();
        $record = app(RecordInventoryStockMovement::class);

        $record->handle($movementsProduct, [
            'type' => 'receipt',
            'warehouse_id' => $warehouse->getKey(),
            'quantity' => '1.000',
            'idempotency_key' => (string) Str::uuid(),
            'external_reference' => null,
            'notes' => null,
        ], (int) $owner->getKey());

        $record->handle($movementsProduct, [
            'type' => 'issue',
            'warehouse_id' => $warehouse->getKey(),
            'quantity' => '1.000',
            'idempotency_key' => (string) Str::uuid(),
            'external_reference' => null,
            'notes' => null,
        ], (int) $owner->getKey());
    });

    expect(fn () => app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryProduct::query()->findOrFail($movementsProduct->getKey())->forceFill(['unit' => 'kg'])->save(),
    ))->toThrow(ValidationException::class);

    $unused = inventoryTestProduct($tenant, 'INV-UNIT-FREE', '0.000');
    $updatePayload['sku'] = $unused->sku;
    $updatePayload['category_id'] = $unused->category_id;

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->put(route('inventory.products.update', ['tenant' => $tenant->slug, 'product' => $unused]), $updatePayload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run(
        $tenant,
        fn () => InventoryProduct::query()->findOrFail($unused->getKey())->unit,
    ))->toBe('kg');
});
