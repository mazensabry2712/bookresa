<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Models\Plan;
use Illuminate\View\View;

final class PublicPricingController
{
    public function __invoke(): View
    {
        $plans = Plan::query()
            ->selectable()
            ->active()
            ->with('modules')
            ->orderBy('price_minor')
            ->get();

        return view('public.site', [
            'page' => 'pricing',
            'plans' => $plans,
        ]);
    }
}
