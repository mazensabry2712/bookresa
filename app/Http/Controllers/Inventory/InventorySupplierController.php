<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Inventory\Models\InventorySupplier;
use App\Domain\Inventory\Models\InventorySupplierContact;
use App\Domain\Inventory\Models\InventorySupplierPrice;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Http\Requests\Inventory\StoreInventorySupplierContactRequest;
use App\Http\Requests\Inventory\StoreInventorySupplierPriceRequest;
use App\Http\Requests\Inventory\StoreInventorySupplierRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class InventorySupplierController
{
    public function index(Request $request, Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,active,inactive'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? 'all';

        $suppliers = InventorySupplier::query()->withCount(['contacts', 'prices'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function (Builder $query) use ($like): void {
                    $query->where('name', 'like', $like)->orWhere('code', 'like', $like)
                        ->orWhere('tax_registration_number', 'like', $like)->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($status === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('inventory.suppliers.index', [
            'tenant' => $tenant, 'suppliers' => $suppliers, 'search' => $search, 'statusFilter' => $status,
            'stats' => [
                'total' => InventorySupplier::query()->count(),
                'active' => InventorySupplier::query()->where('is_active', true)->count(),
                'withContacts' => InventorySupplier::query()->whereHas('contacts')->count(),
            ],
        ]);
    }

    public function create(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        return view('inventory.suppliers.form', ['tenant' => $tenant, 'supplier' => null]);
    }

    public function store(StoreInventorySupplierRequest $request, Tenant $tenant): RedirectResponse
    {
        $supplier = InventorySupplier::query()->create([
            ...$request->validated(),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.supplier_created'));
    }

    public function show(Tenant $tenant, InventorySupplier $supplier, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $supplier->load([
            'contacts' => fn ($query) => $query->orderByDesc('is_primary')->orderBy('name'),
            'prices' => fn ($query) => $query->with(['product', 'recorder'])->orderByDesc('effective_from')->orderByDesc('id'),
        ]);

        return view('inventory.suppliers.show', [
            'tenant' => $tenant, 'supplier' => $supplier,
            'products' => InventoryProduct::query()->where('is_active', true)->orderBy('sku')->get(),
        ]);
    }

    public function edit(Tenant $tenant, InventorySupplier $supplier, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        return view('inventory.suppliers.form', ['tenant' => $tenant, 'supplier' => $supplier]);
    }

    public function update(StoreInventorySupplierRequest $request, Tenant $tenant, InventorySupplier $supplier, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $supplier->update([...$request->validated(), 'is_active' => $request->boolean('is_active')]);

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.supplier_updated'));
    }

    public function storeContact(StoreInventorySupplierContactRequest $request, Tenant $tenant, InventorySupplier $supplier, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validated();

        DB::transaction(function () use ($supplier, $data): void {
            $locked = InventorySupplier::query()->whereKey($supplier->getKey())->lockForUpdate()->firstOrFail();
            if ((bool) ($data['is_primary'] ?? false)) {
                $locked->contacts()->update(['is_primary' => false]);
            }
            $locked->contacts()->create([
                ...$data,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.contact_created'));
    }

    public function updateContact(StoreInventorySupplierContactRequest $request, Tenant $tenant, InventorySupplier $supplier, InventorySupplierContact $contact, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $this->ensureContactBelongsToSupplier($supplier, $contact);
        $data = $request->validated();

        DB::transaction(function () use ($supplier, $contact, $data): void {
            $locked = InventorySupplier::query()->whereKey($supplier->getKey())->lockForUpdate()->firstOrFail();
            if ((bool) ($data['is_primary'] ?? false)) {
                $locked->contacts()->where('id', '!=', $contact->getKey())->update(['is_primary' => false]);
            }
            $contact->update([
                ...$data,
                'is_primary' => (bool) ($data['is_primary'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);
        });

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.contact_updated'));
    }

    public function destroyContact(Request $request, Tenant $tenant, InventorySupplier $supplier, InventorySupplierContact $contact, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        abort_unless($request->user()?->can('inventory.products.manage'), 403);
        $this->ensureContactBelongsToSupplier($supplier, $contact);
        $contact->delete();

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.contact_deleted'));
    }

    public function storePrice(StoreInventorySupplierPriceRequest $request, Tenant $tenant, InventorySupplier $supplier, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validated();

        InventorySupplierPrice::query()->create([
            'supplier_id' => $supplier->getKey(),
            'product_id' => (int) $data['product_id'],
            'supplier_sku' => $data['supplier_sku'] ?? null,
            'unit_cost_minor' => $this->toMinorUnits($data['unit_cost']),
            'currency' => $data['currency'],
            'minimum_order_quantity' => $data['minimum_order_quantity'],
            'lead_time_days' => $data['lead_time_days'] ?? null,
            'effective_from' => $data['effective_from'],
            'notes' => $data['notes'] ?? null,
            'recorded_by' => $request->user()?->getKey(),
        ]);

        return to_route('inventory.suppliers.show', ['tenant' => $tenant->slug, 'supplier' => $supplier])
            ->with('status', __('app.inventory_ui.price_recorded'));
    }

    private function ensureTenant(Tenant $tenant, CurrentTenant $currentTenant): void
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
    }

    private function ensureContactBelongsToSupplier(InventorySupplier $supplier, InventorySupplierContact $contact): void
    {
        abort_unless((int) $contact->supplier_id === (int) $supplier->getKey(), 404);
    }

    private function toMinorUnits(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
