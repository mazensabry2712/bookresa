<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Inventory\Actions\ApproveInventoryStockCount;
use App\Domain\Inventory\Actions\CreateInventoryStockCount;
use App\Domain\Inventory\Actions\PostInventoryStockCount;
use App\Domain\Inventory\Actions\RecordInventoryStockCountLine;
use App\Domain\Inventory\Actions\RecordInventoryStockMovement;
use App\Domain\Inventory\Actions\SubmitInventoryStockCount;
use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockMovement;
use App\Domain\Inventory\Models\InventoryWarehouse;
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

function stockCountTestWorkspace(string $name): array
{
    $owner = User::factory()->create(['name' => $name.' Owner']);
    $businessType = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => $name, 'name_en' => $name, 'name_ar' => $name,
        'timezone' => 'Africa/Cairo', 'locale' => 'en',
    ]);
    $inventory = Module::query()->where('key', 'inventory')->firstOrFail();
    $inventory->forceFill(['is_core' => true])->save();
    app(CurrentTenant::class)->run($tenant, fn () => TenantModule::query()->updateOrCreate(
        ['module_id' => $inventory->getKey()], ['enabled' => true],
    ));

    return [$owner, $tenant];
}

function stockCountTestProduct(Tenant $tenant): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function (): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'Count category', 'ar' => 'تصنيف الجرد'],
            'description' => null,
            'sort_order' => 0,
        ]);

        return InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Count product', 'ar' => 'منتج الجرد'],
            'description' => null,
            'sku' => 'COUNT-001',
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 1000,
            'selling_price_minor' => 1500,
            'currency' => 'EGP',
            'reorder_level' => '1.000',
            'is_active' => true,
        ]);
    });
}

function stockCountTestWarehouse(Tenant $tenant): InventoryWarehouse
{
    return app(CurrentTenant::class)->run($tenant, fn (): InventoryWarehouse => InventoryWarehouse::query()->create([
        'code' => 'COUNT-MAIN',
        'name' => ['en' => 'Count Main', 'ar' => 'مخزن الجرد'],
        'address' => null,
        'city' => null,
        'is_active' => true,
    ]));
}

function stockCountTestReceipt(Tenant $tenant, InventoryProduct $product, InventoryWarehouse $warehouse, User $actor, string $quantity): void
{
    app(CurrentTenant::class)->run($tenant, fn () => app(RecordInventoryStockMovement::class)->handle($product, [
        'type' => 'receipt',
        'warehouse_id' => $warehouse->getKey(),
        'quantity' => $quantity,
        'idempotency_key' => (string) Str::uuid(),
        'external_reference' => null,
        'notes' => null,
    ], (int) $actor->getKey()));
}

test('stock count snapshots one warehouse and posts approved variance through the immutable ledger', function (): void {
    [$owner, $tenant] = stockCountTestWorkspace('Stock Count Lifecycle');
    $product = stockCountTestProduct($tenant);
    $warehouse = stockCountTestWarehouse($tenant);
    stockCountTestReceipt($tenant, $product, $warehouse, $owner, '8.000');

    $count = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockCount => app(CreateInventoryStockCount::class)
        ->handle((int) $warehouse->getKey(), (int) $owner->getKey()));

    $line = app(CurrentTenant::class)->run($tenant, fn () => $count->lines()->firstOrFail());
    expect((string) $line->system_quantity)->toBe('8.000');

    app(CurrentTenant::class)->run($tenant, fn () => app(RecordInventoryStockCountLine::class)->handle(
        $count, (int) $line->getKey(), '6.500', 'Physical count verified', (int) $owner->getKey(),
    ));
    app(CurrentTenant::class)->run($tenant, fn () => app(SubmitInventoryStockCount::class)->handle($count, (int) $owner->getKey()));

    $approver = User::factory()->create(['name' => 'Independent Approver']);
    app(CurrentTenant::class)->run($tenant, fn () => app(ApproveInventoryStockCount::class)->handle($count, (int) $approver->getKey()));
    app(CurrentTenant::class)->run($tenant, fn () => app(PostInventoryStockCount::class)->handle($count, (int) $approver->getKey()));

    expect(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('6.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockCount::query()->findOrFail($count->getKey())->status))
        ->toBe(InventoryStockCountStatus::Posted)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))
        ->toBe(2)
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockCount::query()->findOrFail($count->getKey())->lines()->firstOrFail()->movement_id))
        ->not->toBeNull();

    app(CurrentTenant::class)->run($tenant, fn () => app(PostInventoryStockCount::class)->handle($count, (int) $approver->getKey()));
    expect(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))->toBe(2);
});

test('stock count approval refuses stale snapshots after any intervening warehouse movement', function (): void {
    [$owner, $tenant] = stockCountTestWorkspace('Stock Count Stale Snapshot');
    $product = stockCountTestProduct($tenant);
    $warehouse = stockCountTestWarehouse($tenant);
    stockCountTestReceipt($tenant, $product, $warehouse, $owner, '5.000');

    $count = app(CurrentTenant::class)->run($tenant, fn (): InventoryStockCount => app(CreateInventoryStockCount::class)
        ->handle((int) $warehouse->getKey(), (int) $owner->getKey()));
    $line = app(CurrentTenant::class)->run($tenant, fn () => $count->lines()->firstOrFail());

    app(CurrentTenant::class)->run($tenant, fn () => app(RecordInventoryStockCountLine::class)->handle(
        $count, (int) $line->getKey(), '4.000', null, (int) $owner->getKey(),
    ));
    app(CurrentTenant::class)->run($tenant, fn () => app(SubmitInventoryStockCount::class)->handle($count, (int) $owner->getKey()));
    stockCountTestReceipt($tenant, $product, $warehouse, $owner, '1.000');

    expect(fn () => app(CurrentTenant::class)->run(
        $tenant,
        fn () => app(ApproveInventoryStockCount::class)->handle($count, (int) User::factory()->create()->getKey()),
    ))->toThrow(ValidationException::class);

    expect(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe('6.000')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => InventoryStockMovement::query()->count()))
        ->toBe(2);
});

test('inventory sub-navigation renders links without exposing Blade source', function (): void {
    [$owner, $tenant] = stockCountTestWorkspace('Inventory Navigation');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.products.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee(__('app.inventory_ui.stock_counts'))
        ->assertSee(route('inventory.stock-counts.index', ['tenant' => $tenant->slug]), false)
        ->assertDontSee('@php')
        ->assertDontSee('$inventoryLinks');
});
