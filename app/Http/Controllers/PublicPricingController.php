<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Plan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

final class PublicPricingController
{
    public function __invoke(): View
    {
        $plans = Plan::query()
            ->active()
            ->with(['modules' => static fn (Builder $query): Builder => $query->where('is_active', true)])
            ->orderBy('price_minor')
            ->get();

        return view('public.site', [
            'page' => 'pricing',
            'plans' => $plans,
        ]);
    }
}
