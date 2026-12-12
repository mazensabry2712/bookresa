<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventorySupplier;
use App\Domain\Inventory\Models\InventorySupplierContact;
use App\Domain\Inventory\Models\InventorySupplierPrice;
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
use LogicException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([ModuleSeeder::class, BusinessTypeSeeder::class]);
});

afterEach(function (): void {
    app(CurrentTenant::class)->clear();
    setPermissionsTeamId(null);
});

function inventorySupplierTestWorkspace(string $name, ?User $owner = null): array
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

function inventorySupplierTestProduct(Tenant $tenant, string $sku = 'SUP-TEST-PRODUCT'): InventoryProduct
{
    return app(CurrentTenant::class)->run($tenant, function () use ($sku): InventoryProduct {
        $category = InventoryCategory::query()->create([
            'name' => ['en' => 'Supplies', 'ar' => 'مستلزمات'],
            'description' => null,
            'sort_order' => 0,
        ]);

        return InventoryProduct::query()->create([
            'category_id' => $category->getKey(),
            'name' => ['en' => 'Supplier test product', 'ar' => 'منتج اختبار المورد'],
            'description' => null,
            'sku' => $sku,
            'barcode' => null,
            'unit' => 'piece',
            'cost_minor' => 2500,
            'selling_price_minor' => 4000,
            'currency' => 'EGP',
            'reorder_level' => '2.000',
            'is_active' => true,
        ]);
    });
}

function inventorySupplierTestRecord(Tenant $tenant, string $code, string $name): InventorySupplier
{
    return app(CurrentTenant::class)->run($tenant, fn (): InventorySupplier => InventorySupplier::query()->create([
        'code' => $code,
        'name' => $name,
        'email' => 'sales@example.test',
        'phone' => '+201000000001',
        'country_code' => 'EG',
        'is_active' => true,
    ]));
}

test('owner can create, search and open a supplier profile', function (): void {
    [$owner, $tenant] = inventorySupplierTestWorkspace('Supplier Directory Workspace');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.suppliers.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSeeText(__('app.inventory_ui.supplier_list'));

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.suppliers.create', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="code"', false)
        ->assertSee('name="tax_registration_number"', false);

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.suppliers.store', ['tenant' => $tenant->slug]), [
            'code' => 'sup-0001',
            'name' => 'Cairo Medical Supplies',
            'legal_name' => 'Cairo Medical Supplies LLC',
            'tax_registration_number' => 'TAX-12345',
            'email' => 'SALES@EXAMPLE.TEST',
            'phone' => '+201000000002',
            'website' => 'example.test',
            'city' => 'Cairo',
            'country_code' => 'eg',
            'is_active' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

    $supplier = app(CurrentTenant::class)->run($tenant, fn () => InventorySupplier::query()->firstOrFail());

    expect($supplier->code)->toBe('SUP-0001')
        ->and($supplier->email)->toBe('sales@example.test')
        ->and($supplier->website)->toBe('https://example.test')
        ->and($supplier->country_code)->toBe('EG');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]))
        ->assertOk()
        ->assertSeeText('Cairo Medical Supplies')
        ->assertSeeText(__('app.inventory_ui.supplier_contacts'))
        ->assertSeeText(__('app.inventory_ui.supplier_price_history'));

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->get(route('inventory.suppliers.index', ['tenant' => $tenant->slug, 'search' => 'SUP-0001']))
        ->assertOk()
        ->assertSeeText('Cairo Medical Supplies');
});

test('supplier contacts support multiple people and keep one primary contact', function (): void {
    [$owner, $tenant] = inventorySupplierTestWorkspace('Supplier Contacts Workspace');
    $supplier = inventorySupplierTestRecord($tenant, 'SUP-CONTACTS', 'Contact Supplier');

    $postContact = fn (array $payload) => $this->actingAs($owner)
        ->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.suppliers.contacts.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]), $payload);

    $postContact([
        'name' => 'Ahmed Sales',
        'job_title' => 'Sales manager',
        'email' => 'ahmed@example.test',
        'phone' => '+201000000011',
        'is_primary' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $first = app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierContact::query()->firstOrFail());
    expect($first->is_primary)->toBeTrue();

    $postContact([
        'name' => 'Mona Accounts',
        'job_title' => 'Accountant',
        'email' => 'mona@example.test',
        'phone' => '+201000000012',
        'is_primary' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $contacts = app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierContact::query()->orderBy('id')->get());
    expect($contacts)->toHaveCount(2)
        ->and($contacts[0]->is_primary)->toBeFalse()
        ->and($contacts[1]->is_primary)->toBeTrue();

    $second = $contacts[1];
    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->put(route('inventory.suppliers.contacts.update', [
            'tenant' => $tenant->slug, 'supplier' => $supplier, 'contact' => $second,
        ]), [
            'name' => 'Mona Accounts Updated',
            'job_title' => 'Senior Accountant',
            'email' => 'mona@example.test',
            'is_primary' => '1',
            'is_active' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierContact::query()->findOrFail($second->getKey())->name))
        ->toBe('Mona Accounts Updated');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->delete(route('inventory.suppliers.contacts.destroy', [
            'tenant' => $tenant->slug, 'supplier' => $supplier, 'contact' => $first,
        ]))->assertRedirect();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierContact::query()->count()))->toBe(1);
});

test('supplier purchase prices are recorded by product without changing inventory stock and remain immutable', function (): void {
    [$owner, $tenant] = inventorySupplierTestWorkspace('Supplier Price Workspace');
    $supplier = inventorySupplierTestRecord($tenant, 'SUP-PRICES', 'Price Supplier');
    $product = inventorySupplierTestProduct($tenant, 'SUP-PRICE-PRODUCT');
    $beforeStock = app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand);

    $payload = [
        'product_id' => $product->getKey(),
        'supplier_sku' => 'VENDOR-SKU-01',
        'unit_cost' => '125.75',
        'currency' => 'egp',
        'minimum_order_quantity' => '2.500',
        'lead_time_days' => '4',
        'effective_from' => '2026-12-01',
        'notes' => 'December quotation',
    ];

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.suppliers.prices.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $payload['unit_cost'] = '130.00';
    $payload['effective_from'] = '2026-12-10';
    $payload['notes'] = 'Updated quotation';

    $this->actingAs($owner)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.suppliers.prices.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    $prices = app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierPrice::query()->orderBy('effective_from')->get());
    expect($prices)->toHaveCount(2)
        ->and($prices[0]->unit_cost_minor)->toBe(12575)
        ->and($prices[1]->unit_cost_minor)->toBe(13000)
        ->and((string) $prices[0]->minimum_order_quantity)->toBe('2.500')
        ->and(app(CurrentTenant::class)->run($tenant, fn () => (string) InventoryProduct::query()->findOrFail($product->getKey())->stock_on_hand))
        ->toBe($beforeStock);

    app(CurrentTenant::class)->run($tenant, function () use ($prices): void {
        expect(fn () => $prices[1]->update(['unit_cost_minor' => 1]))->toThrow(LogicException::class);
        expect(fn () => $prices[1]->delete())->toThrow(LogicException::class);
    });
});

test('supplier and product references cannot cross tenant boundaries or suppliers', function (): void {
    [$owner, $tenantA] = inventorySupplierTestWorkspace('Supplier Tenant A');
    $supplierA = inventorySupplierTestRecord($tenantA, 'SUP-A', 'Supplier A');
    $productA = inventorySupplierTestProduct($tenantA, 'SUP-A-PRODUCT');

    [, $tenantB] = inventorySupplierTestWorkspace('Supplier Tenant B', $owner);
    $supplierB = inventorySupplierTestRecord($tenantB, 'SUP-B', 'Supplier B');
    $productB = inventorySupplierTestProduct($tenantB, 'SUP-B-PRODUCT');

    $contactB = app(CurrentTenant::class)->run($tenantB, fn () => $supplierB->contacts()->create([
        'name' => 'Private Contact B',
        'is_active' => true,
    ]));

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->get(route('inventory.suppliers.show', ['tenant' => $tenantA->slug, 'supplier' => $supplierB->getKey()]))
        ->assertNotFound();

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->post(route('inventory.suppliers.prices.store', ['tenant' => $tenantA->slug, 'supplier' => $supplierA]), [
            'product_id' => $productB->getKey(),
            'unit_cost' => '25.00',
            'currency' => 'EGP',
            'minimum_order_quantity' => '1',
            'effective_from' => '2026-12-01',
        ])->assertSessionHasErrors('product_id');

    $this->actingAs($owner)->withSession(['tenant_id' => $tenantA->getKey()])
        ->put(route('inventory.suppliers.contacts.update', [
            'tenant' => $tenantA->slug, 'supplier' => $supplierA, 'contact' => $contactB->getKey(),
        ]), [
            'name' => 'Attempted cross-supplier update',
            'is_active' => '1',
        ])->assertNotFound();

    expect(app(CurrentTenant::class)->run($tenantB, fn () => InventorySupplierPrice::query()->count()))->toBe(0)
        ->and(app(CurrentTenant::class)->run($tenantA, fn () => InventorySupplierPrice::query()->count()))->toBe(0);
});

test('read-only demo viewers can inspect suppliers but cannot mutate supplier data', function (): void {
    [$owner, $tenant] = inventorySupplierTestWorkspace('Supplier Demo Viewer Workspace');
    $supplier = inventorySupplierTestRecord($tenant, 'SUP-DEMO', 'Read Only Supplier');
    $viewer = User::factory()->create(['name' => 'Inventory Demo Viewer']);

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
        ->get(route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier]))
        ->assertOk()
        ->assertSeeText('Read Only Supplier');

    $this->actingAs($viewer)->withSession(['tenant_id' => $tenant->getKey()])
        ->post(route('inventory.suppliers.contacts.store', ['tenant' => $tenant->slug, 'supplier' => $supplier]), [
            'name' => 'Should be denied',
        ])->assertForbidden();

    expect(app(CurrentTenant::class)->run($tenant, fn () => InventorySupplierContact::query()->count()))->toBe(0);
});
