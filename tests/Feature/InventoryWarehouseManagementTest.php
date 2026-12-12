<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Inventory\Actions\BackfillInventoryWarehouseBalances;
use App\Domain\Inventory\Actions\EnsureDefaultInventoryWarehouse;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Inventory\Models\InventoryWarehouseSetting;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([ModuleSeeder::class, BusinessTypeSeeder::class]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function inventoryWarehouseTestWorkspace(string $name, ?User $owner = null): array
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

function inventoryWarehouseTestProduct(Tenant $tenant, string $sku = 'WH-PRODUCT-01'): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function () use ($sku): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'Warehouse supplies', 'ar' => 'مستلزمات المخزن'],
            'description' => null,
            'sort_order' => 0,
        ]);

        return InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Warehouse test product', 'ar' => 'منتج اختبار المخزن'],
            'description' => null,
            'sku' => $sku,
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 3200,
            'selling_price_minor' => 5200,
            'currency' => 'EGP',
            'reorder_level' => '2.000',
            'is_active' => true,
        ]);
    });
}

function inventoryWarehousePayload(string $code, string $nameEn, string $nameAr, bool $makeDefault = false): array
{
    return [
        'code' => $code,
        'name_en' => $nameEn,
        'name_ar' => $nameAr,
        'city' => 'Cairo',
        'address' => 'Test location',
        'is_active' => '1',
        'make_default' => $makeDefault ? '1' : '0',
    ];
}

test('workspace receives a default main warehouse and warehouse management can change the default', function (): void {
    [$owner, $tenant] = inventoryWarehouseTestWorkspace('Warehouse Setup Workspace');

    $default = app(CurrentTenant::class)->run(
        $tenant,
        fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle(),
    );

    expect($default->code)->toBe('MAIN')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryWarehouseSetting::query()->firstOrFail()->default_warehouse_id))
        ->toBe($default->getKey());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.warehouses.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.warehouses'))
        ->assertSeeText(__('app.inventory_ui.warehouse_default'));

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.warehouses.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="make_default"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.warehouses.store', ['tenant' => $tenant->slug]), inventoryWarehousePayload('BRANCH-01', 'Second Store', 'المخزن الثاني', true))
        ->assertRedirect()->assertSessionHasNoErrors();

    $second = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouse::query()->where('code', 'BRANCH-01')->firstOrFail());
    $currentDefault = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouseSetting::query()->firstOrFail()->defaultWarehouse);

    expect($currentDefault->is($second))->toBeTrue()
        ->and($second->is_active)->toBeTrue();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $second]))
        ->assertOk()
        ->assertSeeText('Second Store');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->put(route('inventory.warehouses.update', ['tenant' => $tenant->slug, 'warehouse' => $default]), [
            ...inventoryWarehousePayload('MAIN', 'Main Warehouse Updated', 'المخزن الرئيسي بعد التعديل'),
            'make_default' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();
});

test('stock receipts, issues and adjustments are isolated by warehouse while product stock remains the aggregate', function (): void {
    [$owner, $tenant] = inventoryWarehouseTestWorkspace('Warehouse Stock Workspace');
    $product = inventoryWarehouseTestProduct($tenant);
    $main = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.warehouses.store', ['tenant' => $tenant->slug]), inventoryWarehousePayload('BRANCH-02', 'North Branch', 'فرع الشمال'))
        ->assertRedirect()->assertSessionHasNoErrors();

    $branch = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouse::query()->where('code', 'BRANCH-02')->firstOrFail());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.stock.create', ['tenant' => $tenant->slug, 'type' => 'receipt', 'product' => $product->getKey(), 'warehouse' => $branch->getKey()]))
        ->assertOk()
        ->assertSee('name="warehouse_id"', false)
        ->assertSeeText('North Branch');

    $postMovement = fn (string $type, int $warehouseId, array $values) => $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.stock.store', ['tenant' => $tenant->slug, 'type' => $type]), [
            'warehouse_id' => $warehouseId,
            'product_id' => $product->getKey(),
            'idempotency_key' => (string) Str::uuid(),
            ...$values,
        ]);

    $postMovement('receipt', (int) $main->getKey(), ['quantity' => '5.000'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $postMovement('receipt', (int) $branch->getKey(), ['quantity' => '3.000'])
        ->assertRedirect()->assertSessionHasNoErrors();

    $snapshot = fn (): array => app(CurrentTenant::class)->run($tenant, function () use ($product, $main, $branch): array {
        return [
            'total' => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand,
            'main' => (string) InventoryWarehouseStock::query()->where('warehouse_id', $main->getKey())->where('product_id', $product->getKey())->value('stock_on_hand'),
            'branch' => (string) InventoryWarehouseStock::query()->where('warehouse_id', $branch->getKey())->where('product_id', $product->getKey())->value('stock_on_hand'),
            'movements' => InventoryStockMovement::query()->count(),
        ];
    });

    expect($snapshot())->toBe([
        'total' => '8.000',
        'main' => '5.000',
        'branch' => '3.000',
        'movements' => 2,
    ]);

    $postMovement('issue', (int) $branch->getKey(), ['quantity' => '4.000'])
        ->assertRedirect()->assertSessionHasErrors('quantity');

    expect($snapshot())->toBe([
        'total' => '8.000',
        'main' => '5.000',
        'branch' => '3.000',
        'movements' => 2,
    ]);

    $postMovement('adjustment', (int) $branch->getKey(), ['counted_quantity' => '1.000'])
        ->assertRedirect()->assertSessionHasNoErrors();

    expect($snapshot())->toBe([
        'total' => '6.000',
        'main' => '5.000',
        'branch' => '1.000',
        'movements' => 3,
    ]);

    $movement = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockMovement => InventoryStockMovement::query()->latest('id')->firstOrFail());
    expect($movement->warehouse_id)->toBe($branch->getKey())
        ->and((string) $movement->quantity_before)->toBe('8.000')
        ->and((string) $movement->quantity_after)->toBe('6.000')
        ->and((string) $movement->warehouse_quantity_before)->toBe('3.000')
        ->and((string) $movement->warehouse_quantity_after)->toBe('1.000');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.warehouses.show', ['tenant' => $tenant->slug, 'warehouse' => $branch]))
        ->assertOk()
        ->assertSeeText('Warehouse test product')
        ->assertSeeText('1.000');
});

test('warehouse selection is tenant scoped and demo viewers cannot manage locations', function (): void {
    [$owner, $tenantA] = inventoryWarehouseTestWorkspace('Warehouse Tenant A');
    $productA = inventoryWarehouseTestProduct($tenantA, 'WH-TENANT-A');
    $warehouseA = app(CurrentTenant::class)->run($tenantA, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    [, $tenantB] = inventoryWarehouseTestWorkspace('Warehouse Tenant B', $owner);
    $productB = inventoryWarehouseTestProduct($tenantB, 'WH-TENANT-B');
    $warehouseB = app(CurrentTenant::class)->run($tenantB, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.warehouses.show', ['tenant' => $tenantA->slug, 'warehouse' => $warehouseB->getKey()]))
        ->assertNotFound();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.stock.store', ['tenant' => $tenantA->slug, 'type' => 'receipt']), [
            'warehouse_id' => $warehouseB->getKey(),
            'product_id' => $productA->getKey(),
            'quantity' => '1.000',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('warehouse_id');

    $viewer = User::factory()->create(['name' => 'Warehouse Demo Viewer']);
    TenantMembership::query()->create([
        'tenant_id' => $tenantA->getKey(),
        'user_id' => $viewer->getKey(),
        'status' => MembershipStatus::Active,
        'is_primary' => false,
    ]);
    $role = app(TenantRoleProvisioner::class)->provisionRole($tenantA, 'demo_viewer');
    $previousTeamId = getPermissionsTeamId();
    setPermissionsTeamId($tenantA->getKey());
    try {
        $viewer->assignRole($role);
    } finally {
        setPermissionsTeamId($previousTeamId);
    }

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.warehouses.index', ['tenant' => $tenantA->slug]))
        ->assertOk();
    $this->actingAs($viewer)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.warehouses.create', ['tenant' => $tenantA->slug]))
        ->assertForbidden();
});

test('warehouse backfill seeds legacy product balances and assigns historical movements to the main location idempotently', function (): void {
    [, $tenant] = inventoryWarehouseTestWorkspace('Warehouse Backfill Workspace');
    $product = inventoryWarehouseTestProduct($tenant, 'WH-BACKFILL-01');
    $default = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => app(EnsureDefaultInventoryWarehouse::class)->handle());

    app(CurrentTenant::class)->run($tenant, function () use ($product): void {
        DB::table('inventory_products')->where('id', $product->getKey())->update(['stock_on_hand' => '13.250']);
        $now = now();
        DB::table('inventory_stock_movements')->insert([
            'tenant_id' => app(CurrentTenant::class)->idOrFail(),
            'product_id' => $product->getKey(),
            'warehouse_id' => null,
            'recorded_by' => null,
            'reference' => 'LEGACY-WH-BACKFILL-001',
            'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => hash('sha256', 'legacy movement'),
            'movement_type' => 'receipt',
            'quantity_delta' => '13.250',
            'quantity_before' => '0.000',
            'quantity_after' => '13.250',
            'product_name_snapshot' => json_encode(['en' => 'Legacy product', 'ar' => 'منتج قديم'], JSON_THROW_ON_ERROR),
            'sku_snapshot' => 'WH-BACKFILL-01',
            'unit_cost_minor' => 3200,
            'currency' => 'EGP',
            'external_reference' => 'LEGACY-RECEIPT',
            'notes' => 'Legacy movement before warehouse rollout',
            'recorded_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    });

    app(BackfillInventoryWarehouseBalances::class)->handle();

    $stock = app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouseStock => InventoryWarehouseStock::query()->where('product_id', $product->getKey())->firstOrFail());
    $movement = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockMovement => InventoryStockMovement::query()->where('reference', 'LEGACY-WH-BACKFILL-001')->firstOrFail());

    expect((string) $stock->stock_on_hand)->toBe('13.250')
        ->and($stock->warehouse_id)->toBe($default->getKey())
        ->and($movement->warehouse_id)->toBe($default->getKey())
        ->and((string) $movement->warehouse_quantity_before)->toBe('0.000')
        ->and((string) $movement->warehouse_quantity_after)->toBe('13.250');

    app(BackfillInventoryWarehouseBalances::class)->handle();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryWarehouseStock::query()->where('product_id', $product->getKey())->count()))->toBe(1)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->where('reference', 'LEGACY-WH-BACKFILL-001')->firstOrFail()->warehouse_id))
        ->toBe($default->getKey());
});
