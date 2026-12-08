<?php

namespace App\Domain\Module\Services;

use App\Domain\Billing\Enums\PlanBillingPeriod;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Business\Models\BusinessTypeModulePrice;
use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Business\Enums\BusinessTypeModuleAvailability;
use App\Domain\Module\Enums\ModulePurchaseStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Module\Models\ModulePurchase;
use App\Domain\Module\Models\TenantModuleEntitlement;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentService;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Throwable;

final class StartModulePurchase
{
    private const ABANDONED_INITIALIZATION_MINUTES = 5;

    public function __construct(
        private readonly CurrentTenant $currentTenant,
        private readonly ModuleEntitlementService $entitlements,
        private readonly PaymentService $payments,
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $audit,
    ) {
    }

    public function handle(
        Tenant $tenant,
        Module $module,
        int $modulePriceId,
        User $buyer,
    ): Payment {
        if ($this->currentTenant->idOrFail() !== (int) $tenant->getKey()) {
            throw new LogicException('Module purchase must run inside its owning workspace.');
        }

        return $this->currentTenant->run(
            $tenant,
            function () use ($tenant, $module, $modulePriceId, $buyer): Payment {
                /**
                 * @var array{
                 *     existing_payment: Payment|null,
                 *     purchase: ModulePurchase,
                 *     module: Module,
                 *     profile: BusinessProfile,
                 *     provider: string,
                 *     is_new_purchase: bool
                 * } $checkout
                 */
                $checkout = DB::transaction(function () use (
                    $tenant,
                    $module,
                    $modulePriceId,
                    $buyer,
                ): array {
                    Tenant::query()
                        ->whereKey($tenant->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    $lockedModule = Module::query()
                        ->whereKey($module->getKey())
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (
                        !$lockedModule->is_active
                        || $this->entitlements->availabilityForTenant($tenant, $lockedModule)
                            !== BusinessTypeModuleAvailability::OptionalPaid
                    ) {
                        throw ValidationException::withMessages([
                            'module_purchase' => __('app.module_ui.module_not_paid'),
                        ]);
                    }

                    $subscription = Subscription::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->whereIn('status', [
                            SubscriptionStatus::Trial->value,
                            SubscriptionStatus::Active->value,
                        ])
                        ->latest('start_at')
                        ->get()
                        ->first(static fn (Subscription $item): bool => $item->isUsable());

                    if ($subscription === null) {
                        throw ValidationException::withMessages([
                            'module_purchase' => __('app.module_ui.active_plan_required'),
                        ]);
                    }

                    $profile = $tenant->loadMissing('profile')->profile;

                    if (!$profile instanceof BusinessProfile || blank($profile->email)) {
                        throw ValidationException::withMessages([
                            'module_purchase' => __('app.module_ui.business_email_required'),
                        ]);
                    }

                    $now = CarbonImmutable::now();
                    $price = ModulePrice::query()
                        ->whereKey($modulePriceId)
                        ->where('module_id', $lockedModule->getKey())
                        ->where('is_active', true)
                        ->where('starts_at', '<=', $now)
                        ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                        ->lockForUpdate()
                        ->first();

                    if ($price === null || (int) $price->amount_minor < 1) {
                        throw ValidationException::withMessages([
                            'module_price_id' => __('app.module_ui.price_unavailable'),
                        ]);
                    }

                    if ($tenant->business_type_id !== null) {
                        $industryOverrides = BusinessTypeModulePrice::query()
                            ->where('business_type_id', $tenant->business_type_id)
                            ->where('module_id', $lockedModule->getKey())
                            ->where('currency', strtoupper((string) $price->currency))
                            ->where('billing_period', $price->billing_period)
                            ->where('is_active', true)
                            ->where('starts_at', '<=', $now)
                            ->where(static function ($query) use ($now): void {
                                $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                            })
                            ->get()
                            ->filter(static fn (BusinessTypeModulePrice $industryPrice): bool => $industryPrice->isEffectiveAt($now))
                            ->values();

                        if ($industryOverrides->isNotEmpty()) {
                            throw ValidationException::withMessages([
                                'module_price_id' => 'This industry has a dedicated module price. The legacy checkout cannot safely charge it until industry pricing is connected to consolidated invoicing.',
                            ]);
                        }
                    }

                    $period = PlanBillingPeriod::tryFrom((string) $price->billing_period);

                    if ($period === null) {
                        throw ValidationException::withMessages([
                            'module_price_id' => __('app.module_ui.billing_period_unsupported'),
                        ]);
                    }

                    $hasPermanentPaidEntitlement = TenantModuleEntitlement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->where('source', ModuleEntitlementSource::PaidAddon->value)
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->whereNull('revoked_at')
                        ->where('starts_at', '<=', $now)
                        ->whereNull('ends_at')
                        ->exists();

                    if ($hasPermanentPaidEntitlement) {
                        throw ValidationException::withMessages([
                            'module_purchase' => __('app.module_ui.permanent_entitlement_blocks_extension'),
                        ]);
                    }

                    $provider = trim((string) config('bookresa.payments.default_provider', 'kashier'));

                    if ($provider === '') {
                        throw new RuntimeException(__('app.module_ui.provider_unconfigured'));
                    }

                    $pendingPurchase = ModulePurchase::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->getKey())
                        ->where('module_id', $lockedModule->getKey())
                        ->where('status', ModulePurchaseStatus::Pending->value)
                        ->latest('id')
                        ->lockForUpdate()
                        ->first();

                    if ($pendingPurchase !== null) {
                        $lastPayment = $pendingPurchase->payments()
                            ->where('provider', $provider)
                            ->latest('id')
                            ->first();

                        if ($lastPayment !== null && $lastPayment->status === PaymentStatus::Paid) {
                            return [
                                'existing_payment' => $lastPayment,
                                'purchase' => $pendingPurchase,
                                'module' => $lockedModule,
                                'profile' => $profile,
                                'provider' => $provider,
                                'is_new_purchase' => false,
                            ];
                        }

                        if ($lastPayment !== null && in_array($lastPayment->status, [
                            PaymentStatus::Pending,
                            PaymentStatus::Processing,
                        ], true)) {
                            if ((int) $pendingPurchase->module_price_id !== $modulePriceId) {
                                throw ValidationException::withMessages([
                                    'module_purchase' => __('app.module_ui.pending_checkout_exists'),
                                ]);
                            }

                            if (
                                filled($lastPayment->checkout_url)
                                && ($lastPayment->expires_at === null || $lastPayment->expires_at->isFuture())
                            ) {
                                return [
                                    'existing_payment' => $lastPayment,
                                    'purchase' => $pendingPurchase,
                                    'module' => $lockedModule,
                                    'profile' => $profile,
                                    'provider' => $provider,
                                    'is_new_purchase' => false,
                                ];
                            }

                            if (
                                $lastPayment->status === PaymentStatus::Pending
                                && $lastPayment->provider_reference === null
                                && filled(data_get($lastPayment->metadata, 'provider_creation_failed_at'))
                            ) {
                                return [
                                    'existing_payment' => null,
                                    'purchase' => $pendingPurchase,
                                    'module' => $lockedModule,
                                    'profile' => $profile,
                                    'provider' => $provider,
                                    'is_new_purchase' => false,
                                ];
                            }

                            throw ValidationException::withMessages([
                                'module_purchase' => __('app.module_ui.checkout_verifying'),
                            ]);
                        }

                        if (
                            $lastPayment === null
                            && $pendingPurchase->created_at?->greaterThan(
                                $now->subMinutes(self::ABANDONED_INITIALIZATION_MINUTES),
                            )
                        ) {
                            throw ValidationException::withMessages([
                                'module_purchase' => __('app.module_ui.checkout_verifying'),
                            ]);
                        }

                        $endedStatus = $lastPayment?->status === PaymentStatus::Failed
                            ? ModulePurchaseStatus::Failed
                            : ModulePurchaseStatus::Cancelled;

                        $pendingPurchase->forceFill([
                            'status' => $endedStatus,
                            'metadata' => array_merge($pendingPurchase->metadata ?? [], [
                                'checkout_superseded_at' => $now->toIso8601String(),
                                'checkout_superseded_reason' => $lastPayment === null
                                    ? 'Checkout initialization was abandoned before a payment record was created.'
                                    : 'The previous payment session is no longer usable.',
                            ]),
                        ])->save();
                    }

                    $purchase = ModulePurchase::withoutGlobalScopes()->create([
                        'tenant_id' => $tenant->getKey(),
                        'module_id' => $lockedModule->getKey(),
                        'module_price_id' => $price->getKey(),
                        'created_by_user_id' => $buyer->getKey(),
                        'reference' => 'MPU-'.Str::upper((string) Str::uuid()),
                        'status' => ModulePurchaseStatus::Pending,
                        'amount_minor' => (int) $price->amount_minor,
                        'currency' => strtoupper((string) $price->currency),
                        'billing_period' => $period->value,
                        'price_snapshot' => [
                            'module' => [
                                'id' => (int) $lockedModule->getKey(),
                                'key' => $lockedModule->key,
                                'name' => $lockedModule->name,
                            ],
                            'price' => [
                                'id' => (int) $price->getKey(),
                                'amount_minor' => (int) $price->amount_minor,
                                'currency' => strtoupper((string) $price->currency),
                                'billing_period' => $period->value,
                                'starts_at' => $price->starts_at?->toIso8601String(),
                                'ends_at' => $price->ends_at?->toIso8601String(),
                            ],
                            'auto_renew' => false,
                            'captured_at' => $now->toIso8601String(),
                        ],
                        'metadata' => [
                            'payment_context' => 'module_addon',
                            'fulfillment_status' => 'awaiting_payment',
                            'checkout_initialization_started_at' => $now->toIso8601String(),
                        ],
                    ]);

                    return [
                        'existing_payment' => null,
                        'purchase' => $purchase,
                        'module' => $lockedModule,
                        'profile' => $profile,
                        'provider' => $provider,
                        'is_new_purchase' => true,
                    ];
                }, 3);

                if ($checkout['existing_payment'] instanceof Payment) {
                    return $checkout['existing_payment'];
                }

                try {
                    $payment = $this->startPayment(
                        $checkout['purchase'],
                        $checkout['module'],
                        $checkout['profile'],
                        $checkout['provider'],
                    );
                } catch (Throwable $exception) {
                    $checkout['purchase']->forceFill([
                        'metadata' => array_merge($checkout['purchase']->metadata ?? [], [
                            'checkout_last_error_at' => now()->toIso8601String(),
                        ]),
                    ])->save();

                    throw $exception;
                }

                $checkout['purchase']->forceFill([
                    'metadata' => array_merge($checkout['purchase']->metadata ?? [], [
                        'checkout_last_attempted_at' => now()->toIso8601String(),
                        'checkout_initialization_completed_at' => now()->toIso8601String(),
                    ]),
                ])->save();

                $this->audit->log(
                    $checkout['is_new_purchase']
                        ? 'module.purchase_checkout_started'
                        : 'module.purchase_checkout_retried',
                    $checkout['purchase'],
                    [
                        'tenant_id' => (int) $tenant->getKey(),
                        'module_id' => (int) $checkout['module']->getKey(),
                        'module_key' => $checkout['module']->key,
                        'module_purchase_id' => (int) $checkout['purchase']->getKey(),
                        'module_purchase_reference' => $checkout['purchase']->reference,
                        'module_price_id' => (int) $checkout['purchase']->module_price_id,
                        'amount_minor' => (int) $checkout['purchase']->amount_minor,
                        'currency' => strtoupper((string) $checkout['purchase']->currency),
                        'billing_period' => $checkout['purchase']->billing_period,
                        'payment_id' => (int) $payment->getKey(),
                    ],
                    $buyer,
                );

                return $payment;
            },
        );
    }

    private function startPayment(
        ModulePurchase $purchase,
        Module $module,
        BusinessProfile $profile,
        string $provider,
    ): Payment {
        $payment = $this->payments->start(
            gateway: $this->gateway,
            payable: $purchase,
            amountMinor: (int) $purchase->amount_minor,
            currency: (string) $purchase->currency,
            provider: $provider,
            description: 'BookResa module add-on - '.$module->key,
            metadata: [
                'payment_context' => 'module_addon',
                'centralized_payment' => true,
                'module_purchase_id' => (int) $purchase->getKey(),
                'module_purchase_reference' => $purchase->reference,
                'module_id' => (int) $module->getKey(),
                'module_key' => $module->key,
                'module_price_id' => (int) $purchase->module_price_id,
                'billing_period' => $purchase->billing_period,
                'customer_reference' => 'tenant-'.$purchase->tenant_id,
                'customer_email' => $profile->email,
                'merchant_redirect' => route('payments.kashier.return'),
                'auto_renew' => false,
            ],
            idempotencyKey: 'module-purchase-'.$purchase->getKey().'-'.$provider.'-attempt-1',
        );

        if (blank($payment->checkout_url) && $payment->status !== PaymentStatus::Paid) {
            throw new RuntimeException('The payment provider did not return a secure checkout URL.');
        }

        return $payment;
    }
}
