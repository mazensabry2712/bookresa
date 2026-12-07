<?php

namespace App\Http\Controllers\Business;

use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Http\RedirectResponse;

final class ModulePurchaseController
{
    public function store(
        Tenant $tenant,
        CurrentTenant $currentTenant,
    ): RedirectResponse {
        abort_unless($currentTenant->get()?->is($tenant), 404);

        return to_route('business.modules.index', ['tenant' => $tenant->slug])
            ->with('status', __('app.module_ui.plans_replaced_by_features'));
    }
}
