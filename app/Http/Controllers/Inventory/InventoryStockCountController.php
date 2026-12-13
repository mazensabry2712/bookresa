<?php

namespace App\Http\Controllers\Inventory;

use App\Domain\Inventory\Actions\ApproveInventoryStockCount;
use App\Domain\Inventory\Actions\CreateInventoryStockCount;
use App\Domain\Inventory\Actions\PostInventoryStockCount;
use App\Domain\Inventory\Actions\RecordInventoryStockCountLine;
use App\Domain\Inventory\Actions\SubmitInventoryStockCount;
use App\Domain\Inventory\Enums\InventoryStockCountStatus;
use App\Domain\Inventory\Models\InventoryStockCount;
use App\Domain\Inventory\Models\InventoryStockCountLine;
use App\Domain\Inventory\Models\InventoryWarehouse;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class InventoryStockCountController
{
    public function index(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        return view('inventory.stock-counts.index', [
            'tenant' => $tenant,
            'counts' => InventoryStockCount::query()->with('warehouse')->withCount('lines')->latest()->paginate(20),
        ]);
    }

    public function create(Tenant $tenant, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        return view('inventory.stock-counts.create', [
            'tenant' => $tenant,
            'warehouses' => InventoryWarehouse::query()->where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request, Tenant $tenant, CurrentTenant $currentTenant, CreateInventoryStockCount $create): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:inventory_warehouses,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $count = $create->handle((int) $data['warehouse_id'], (int) $request->user()->getKey(), $data['notes'] ?? null);
        return to_route('inventory.stock-counts.show', ['tenant' => $tenant->slug, 'count' => $count])
            ->with('status', __('app.inventory_ui.stock_count_started'));
    }

    public function show(Tenant $tenant, InventoryStockCount $count, CurrentTenant $currentTenant): View
    {
        $this->ensureTenant($tenant, $currentTenant);
        $count->load(['warehouse', 'starter', 'submitter', 'approver', 'poster', 'lines']);
        return view('inventory.stock-counts.show', ['tenant' => $tenant, 'count' => $count]);
    }

    public function updateLine(Request $request, Tenant $tenant, InventoryStockCount $count, InventoryStockCountLine $line, CurrentTenant $currentTenant, RecordInventoryStockCountLine $record): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $data = $request->validate([
            'counted_quantity' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,11}(?:\.\d{1,3})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $record->handle($count, (int) $line->getKey(), (string) $data['counted_quantity'], $data['notes'] ?? null, (int) $request->user()->getKey());
        return back()->with('status', __('app.inventory_ui.stock_count_line_saved'));
    }

    public function submit(Request $request, Tenant $tenant, InventoryStockCount $count, CurrentTenant $currentTenant, SubmitInventoryStockCount $submit): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        $submit->handle($count, (int) $request->user()->getKey());
        return back()->with('status', __('app.inventory_ui.stock_count_submitted_message'));
    }

    public function approve(Request $request, Tenant $tenant, InventoryStockCount $count, CurrentTenant $currentTenant, ApproveInventoryStockCount $approve): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        abort_if((int) $count->started_by === (int) $request->user()->getKey(), 403);
        $approve->handle($count, (int) $request->user()->getKey());
        return back()->with('status', __('app.inventory_ui.stock_count_approved_message'));
    }

    public function post(Request $request, Tenant $tenant, InventoryStockCount $count, CurrentTenant $currentTenant, PostInventoryStockCount $post): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        abort_if((int) $count->started_by === (int) $request->user()->getKey(), 403);
        $post->handle($count, (int) $request->user()->getKey());
        return back()->with('status', __('app.inventory_ui.stock_count_posted_message'));
    }

    public function cancel(Request $request, Tenant $tenant, InventoryStockCount $count, CurrentTenant $currentTenant): RedirectResponse
    {
        $this->ensureTenant($tenant, $currentTenant);
        DB::transaction(function () use ($count, $request): void {
            $locked = InventoryStockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== InventoryStockCountStatus::Counting) {
                throw ValidationException::withMessages(['count' => 'Only an open stock count can be cancelled.']);
            }
            $locked->forceFill([
                'status' => InventoryStockCountStatus::Cancelled,
                'cancelled_by' => $request->user()?->getKey(),
                'cancelled_at' => now(),
            ])->save();
        }, attempts: 3);
        return to_route('inventory.stock-counts.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.inventory_ui.stock_count_cancelled_message'));
    }

    private function ensureTenant(Tenant $tenant, CurrentTenant $currentTenant): void
    {
        abort_unless($currentTenant->get()?->is($tenant), 404);
    }
}
