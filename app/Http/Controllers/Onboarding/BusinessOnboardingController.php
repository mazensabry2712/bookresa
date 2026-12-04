<?php

namespace App\Http\Controllers\Onboarding;

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Sales\Services\CaptureSalesReferral;
use App\Http\Requests\Onboarding\StoreBusinessRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class BusinessOnboardingController
{
    public function create(): View
    {
        return view('onboarding.business.create', [
            'businessTypes' => Cache::remember(
                'bookresa:business-types:active:v2',
                now()->addMinutes(10),
                fn (): array => BusinessType::query()
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get(['id', 'slug', 'name'])
                    ->map(static fn (BusinessType $type): array => [
                        'id' => $type->getKey(),
                        'slug' => $type->slug,
                        'name' => $type->name,
                    ])
                    ->all(),
            ),
        ]);
    }

    public function store(
        StoreBusinessRequest $request,
        CreateBusiness $createBusiness,
        CaptureSalesReferral $captureSalesReferral,
    ): RedirectResponse {
        $businessType = BusinessType::query()
            ->where('is_active', true)
            ->findOrFail($request->integer('business_type_id'));

        $tenant = $createBusiness->handle(
            $request->user(),
            $businessType,
            $request->validated(),
        );

        try {
            $captureSalesReferral->captureFromSession($request, $tenant, $request->user());
        } catch (\Throwable $exception) {
            report($exception);
            $request->session()->forget('bookresa_sales_referral_code');
        }

        $request->session()->put('tenant_id', $tenant->getKey());

        return to_route('dashboard', ['tenant' => $tenant->slug]);
    }
}
