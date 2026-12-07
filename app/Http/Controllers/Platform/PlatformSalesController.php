<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesCommissionPolicy;
use App\Domain\Sales\Models\SalesCommissionPayout;
use App\Domain\Sales\Models\SalesCommissionPayoutItem;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativeCommissionPolicy;
use App\Domain\Sales\Models\SalesRepresentativePayable;
use App\Domain\Sales\Models\SalesRepresentativePayablePayoutItem;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class PlatformSalesController
{
    public function index(Request $request): View
    {
        $this->authorizeSalesView();

        $canManageSales = auth()->user()?->platformAdmin?->hasPlatformPermission('sales.manage') === true;

        $leadSearch = mb_substr(trim((string) $request->query('lead_search', '')), 0, 100);
        $leadStatus = (string) $request->query('lead_status', '');
        $commissionSearch = mb_substr(trim((string) $request->query('commission_search', '')), 0, 100);
        $commissionStatus = (string) $request->query('commission_status', '');

        if (!in_array($leadStatus, ['new', 'contacted', 'qualified', 'trial', 'trial_expired', 'converted', 'lost'], true)) {
            $leadStatus = '';
        }

        if (!in_array($commissionStatus, ['pending', 'partially_paid', 'paid', 'void'], true)) {
            $commissionStatus = '';
        }

        $representatives = SalesRepresentative::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->with('manager')
            ->withCount(['leads', 'commissions'])
            ->latest('id')
            ->paginate(10, ['*'], 'representatives_page')
            ->withQueryString();

        $activeRepresentatives = SalesRepresentative::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $teamLeaders = SalesRepresentative::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->where('status', 'active')
            ->where('level', 'team_leader')
            ->orderBy('name')
            ->get();

        $representativeCommissionPolicies = SalesRepresentativeCommissionPolicy::query()
            ->whereIn('representative_id', $representatives->getCollection()->modelKeys())
            ->where('effective_from', '<=', now('UTC'))
            ->where(function ($query): void {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>', now('UTC'));
            })
            ->orderByDesc('effective_from')
            ->get()
            ->unique('representative_id')
            ->keyBy('representative_id');

        $leads = SalesLead::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->with(['representative', 'tenant'])
            ->when($leadStatus !== '', fn ($query) => $query->where('status', $leadStatus))
            ->when($leadSearch !== '', function ($query) use ($leadSearch): void {
                $like = '%'.$leadSearch.'%';
                $query->where(function ($matches) use ($like): void {
                    $matches
                        ->where('business_name', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('source', 'like', $like)
                        ->orWhereHas('representative', fn ($rep) => $rep->where('name', 'like', $like))
                        ->orWhereHas('tenant', fn ($tenant) => $tenant->where('slug', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(12, ['*'], 'leads_page')
            ->withQueryString();

        $commissions = SalesCommission::query()
            ->with([
                'representative',
                'payment' => fn ($query) => $query->withoutGlobalScopes()->select([
                    'id',
                    'tenant_id',
                    'reference',
                    'status',
                    'amount_minor',
                    'refunded_amount_minor',
                    'currency',
                    'paid_at',
                ]),
            ])
            ->when($canManageSales, fn ($query) => $query->with('lead'))
            ->when($commissionStatus !== '', fn ($query) => $query->where('status', $commissionStatus))
            ->when($commissionSearch !== '', function ($query) use ($commissionSearch, $canManageSales): void {
                $like = '%'.$commissionSearch.'%';
                $query->where(function ($matches) use ($like, $canManageSales): void {
                    $matches
                        ->where('currency', 'like', $like)
                        ->orWhere('commission_type', 'like', $like)
                        ->orWhere('payout_reference', 'like', $like)
                        ->orWhereHas('representative', fn ($rep) => $rep->where('name', 'like', $like))
                        ->orWhereHas('payment', fn ($payment) => $payment->withoutGlobalScopes()->where('reference', 'like', $like));

                    if ($canManageSales) {
                        $matches->orWhereHas('lead', fn ($lead) => $lead->where('business_name', 'like', $like));
                    }
                });
            })
            ->latest('earned_at')
            ->paginate(15, ['*'], 'commissions_page')
            ->withQueryString();

        $currencySummaries = SalesCommission::query()
            ->select('currency')
            ->selectRaw("SUM(CASE WHEN status IN ('pending', 'partially_paid') AND amount_minor > paid_amount_minor THEN amount_minor - paid_amount_minor ELSE 0 END) as pending_minor")
            ->selectRaw('SUM(paid_amount_minor) as paid_minor')
            ->selectRaw('COUNT(*) as commission_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $activePolicy = SalesCommissionPolicy::effectiveAt(now('UTC'));
        $commissionPolicy = [
            'id' => $activePolicy?->getKey(),
            'first_payment_rate_basis_points' => (int) ($activePolicy->acquisition_rate_basis_points ?? config('sales.first_payment_rate_basis_points', 0)),
            'renewal_rate_basis_points' => (int) ($activePolicy->renewal_rate_basis_points ?? config('sales.renewal_rate_basis_points', 0)),
            'renewal_limit' => (int) ($activePolicy->renewal_limit ?? config('sales.renewal_limit', 6)),
            'renewal_window_months' => (int) ($activePolicy->renewal_window_months ?? config('sales.renewal_window_months', 6)),
            'attribution_window_days' => (int) ($activePolicy->attribution_window_days ?? config('sales.attribution_window_days', 14)),
            'subscriptions_enabled' => (bool) ($activePolicy->subscriptions_enabled ?? true),
            'feature_invoices_enabled' => (bool) ($activePolicy->feature_invoices_enabled ?? false),
            'change_reason' => $activePolicy?->change_reason,
        ];

        $canManagePayouts = auth()->user()?->platformAdmin?->hasPlatformPermission('sales.payouts.manage') === true;
        $payouts = $canManagePayouts
            ? SalesCommissionPayout::query()
                ->with(['representative', 'creator', 'items'])
                ->latest('paid_at')
                ->paginate(10, ['*'], 'payouts_page')
                ->withQueryString()
            : collect();
        $payables = $canManagePayouts
            ? SalesRepresentativePayable::query()
                ->with('representative')
                ->latest('id')
                ->paginate(12, ['*'], 'payables_page')
                ->withQueryString()
            : collect();
        $payableRepresentatives = $canManagePayouts
            ? SalesRepresentative::query()->orderBy('name')->get()
            : collect();

        $subscriptionMorph = (new Subscription)->getMorphClass();
        $availableWorkspaces = Tenant::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->where('status', TenantStatus::Active->value)
            ->where('created_at', '>=', now('UTC')->subDays(SalesCommissionPolicy::attributionWindowDaysAt(now('UTC'))))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('sales_leads')
                    ->whereColumn('sales_leads.tenant_id', 'tenants.id');
            })
            ->whereNotExists(function ($query) use ($subscriptionMorph): void {
                $query->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.tenant_id', 'tenants.id')
                    ->whereIn('payments.payable_type', [$subscriptionMorph, (new WorkspaceFeatureInvoice)->getMorphClass()])
                    ->whereIn('payments.status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                    ->whereNotNull('payments.paid_at');
            })
            ->latest('id')
            ->limit(100)
            ->get();

        $workspaceProfiles = BusinessProfile::withoutGlobalScopes()
            ->whereIn('tenant_id', $availableWorkspaces->modelKeys())
            ->get(['id', 'tenant_id', 'name'])
            ->keyBy('tenant_id');

        return view('admin.sales.index', [
            'canManageSales' => $canManageSales,
            'commissionPolicy' => $commissionPolicy,
            'policies' => SalesCommissionPolicy::query()->with('creator')->latest('effective_from')->limit(8)->get(),
            'payouts' => $payouts,
            'payables' => $payables,
            'payableRepresentatives' => $payableRepresentatives,
            'canManagePayouts' => $canManagePayouts,
            'representatives' => $representatives,
            'representativeCommissionPolicies' => $representativeCommissionPolicies,
            'activeRepresentatives' => $activeRepresentatives,
            'teamLeaders' => $teamLeaders,
            'leads' => $leads,
            'commissions' => $commissions,
            'currencySummaries' => $currencySummaries,
            'availableWorkspaces' => $availableWorkspaces,
            'workspaceProfiles' => $workspaceProfiles,
            'stats' => [
                'active_representatives' => $canManageSales ? SalesRepresentative::query()->where('status', 'active')->count() : 0,
                'total_leads' => $canManageSales ? SalesLead::query()->count() : 0,
                'trial_leads' => $canManageSales ? SalesLead::query()->where('status', 'trial')->count() : 0,
                'converted_leads' => $canManageSales ? SalesLead::query()->where('status', 'converted')->count() : 0,
                'pending_commissions' => SalesCommission::query()->where('status', 'pending')->count(),
            ],
            'leadSearch' => $leadSearch,
            'leadStatus' => $leadStatus,
            'commissionSearch' => $commissionSearch,
            'commissionStatus' => $commissionStatus,
        ]);
    }

    public function storeRepresentative(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesManage();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('sales_representatives', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            'level' => ['required', Rule::in(['trainee', 'representative', 'senior', 'team_leader'])],
            'portal_access_enabled' => ['sometimes', 'boolean'],
            'manager_id' => ['nullable', 'integer', 'exists:sales_representatives,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($request->boolean('portal_access_enabled') && blank($validated['email'] ?? null)) {
            throw ValidationException::withMessages([
                'email' => __('sales.portal_email_required'),
            ]);
        }

        if (!empty($validated['manager_id'])) {
            $manager = SalesRepresentative::query()->findOrFail((int) $validated['manager_id']);
            abort_unless($manager->level === 'team_leader' && $manager->status === 'active', 422);
        }

        do {
            $code = 'BR-'.Str::upper(Str::random(9));
        } while (SalesRepresentative::query()->where('referral_code', $code)->exists());

        $representative = SalesRepresentative::query()->create([
            ...$validated,
            'referral_code' => $code,
            'portal_access_enabled' => $request->boolean('portal_access_enabled'),
            'status' => 'active',
            'created_by' => $request->user()?->getKey(),
        ]);

        $audit->log('sales.representative_created', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'level' => $representative->level,
            'referral_code' => $representative->referral_code,
            'portal_access_enabled' => (bool) $representative->portal_access_enabled,
        ]);

        return to_route('admin.sales.index', ['section' => 'representatives'])
            ->with('status', __('sales.representative_created'));
    }

    public function updateRepresentativeLevel(
        Request $request,
        SalesRepresentative $representative,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $level = $request->validate([
            'level' => ['required', Rule::in(['trainee', 'representative', 'senior', 'team_leader'])],
        ])['level'];

        abort_if(
            $level !== 'team_leader' && $representative->teamMembers()->exists(),
            422,
        );

        $representative->forceFill(['level' => $level])->save();

        $audit->log('sales.representative_level_changed', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'level' => $level,
        ]);

        return back()->with('status', __('sales.representative_level_updated'));
    }

    public function updateRepresentativeStatus(
        Request $request,
        SalesRepresentative $representative,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $status = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ])['status'];

        $representative->forceFill(['status' => $status])->save();

        $audit->log('sales.representative_status_changed', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'status' => $status,
        ]);

        return back()->with('status', __('sales.representative_status_updated'));
    }

    public function updateRepresentativePortalAccess(
        Request $request,
        SalesRepresentative $representative,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $enabled = $request->validate([
            'enabled' => ['required', 'boolean'],
        ])['enabled'];

        if ((bool) $enabled && blank($representative->email)) {
            throw ValidationException::withMessages([
                'email' => __('sales.portal_email_required'),
            ]);
        }

        $representative->forceFill([
            'portal_access_enabled' => (bool) $enabled,
        ])->save();

        $audit->log('sales.representative_portal_access_changed', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'portal_access_enabled' => (bool) $enabled,
            'linked_user_id' => $representative->user_id,
        ], $request->user());

        return back()->with('status', __('sales.portal_access_updated'));
    }

    public function storeLead(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesManage();

        $validated = $request->validate([
            'representative_id' => ['required', 'integer', Rule::exists('sales_representatives', 'id')->where('status', 'active')],
            'business_name' => ['required', 'string', 'min:2', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'business_type' => ['nullable', 'string', 'max:80'],
            'source' => ['required', Rule::in(['field_visit', 'phone', 'social', 'referral', 'other'])],
            'notes' => ['nullable', 'string', 'max:3000'],
            'next_follow_up_at' => ['nullable', 'date', 'after_or_equal:today'],
        ]);

        $email = filled($validated['email'] ?? null)
            ? Str::lower(trim((string) $validated['email']))
            : null;
        $phone = filled($validated['phone'] ?? null)
            ? trim((string) $validated['phone'])
            : null;

        $duplicateContactErrors = [];

        if ($email !== null && SalesLead::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $duplicateContactErrors['email'] = __('sales.duplicate_lead');
        }

        if ($phone !== null && SalesLead::query()->where('phone', $phone)->exists()) {
            $duplicateContactErrors['phone'] = __('sales.duplicate_lead');
        }

        if ($duplicateContactErrors !== []) {
            throw ValidationException::withMessages($duplicateContactErrors);
        }

        $lead = SalesLead::query()->create([
            ...$validated,
            'email' => $email,
            'phone' => $phone,
            'status' => 'new',
            'created_by' => $request->user()?->getKey(),
        ]);

        $audit->log('sales.lead_created', $lead, [
            'lead_id' => (int) $lead->getKey(),
            'representative_id' => (int) $lead->representative_id,
            'source' => $lead->source,
        ]);

        return to_route('admin.sales.index', ['section' => 'leads'])
            ->with('status', __('sales.lead_created'));
    }

    public function updateLeadStatus(
        Request $request,
        SalesLead $lead,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        abort_if(in_array($lead->status, ['converted', 'lost'], true), 422);

        $status = $request->validate([
            'status' => ['required', Rule::in(['new', 'contacted', 'qualified', 'lost'])],
        ])['status'];

        $lead->forceFill(['status' => $status])->save();

        $audit->log('sales.lead_status_changed', $lead, [
            'lead_id' => (int) $lead->getKey(),
            'status' => $status,
        ]);

        return back()->with('status', __('sales.lead_status_updated'));
    }

    public function attachWorkspace(
        Request $request,
        SalesLead $lead,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $tenantId = $request->validate([
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
        ])['tenant_id'];

        DB::transaction(function () use ($lead, $tenantId, $request, $audit): void {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $lockedLead = SalesLead::query()->whereKey($lead->getKey())->lockForUpdate()->firstOrFail();

            abort_if($lockedLead->tenant_id !== null || $lockedLead->status === 'lost', 422);
            abort_unless($tenant->status === TenantStatus::Active, 422);
            $attributionDays = SalesRepresentativeCommissionPolicy::attributionWindowDaysAt(
                (int) $lockedLead->representative_id,
                now('UTC'),
            );

            abort_if(
                $tenant->created_at === null
                    || $tenant->created_at->lt(now('UTC')->subDays($attributionDays)),
                422,
            );

            $alreadyAttributed = SalesLead::query()->where('tenant_id', $tenant->getKey())->exists();
            abort_if($alreadyAttributed, 422);

            $hasPriorCollectedPayment = Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->whereIn('payable_type', [
                    (new Subscription)->getMorphClass(),
                    (new WorkspaceFeatureInvoice)->getMorphClass(),
                ])
                ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::Refunded->value])
                ->whereNotNull('paid_at')
                ->exists();
            abort_if($hasPriorCollectedPayment, 422);

            if (!$this->leadContactMatchesWorkspace($lockedLead, $tenant)) {
                throw ValidationException::withMessages([
                    'tenant_id' => __('sales.workspace_contact_mismatch'),
                ]);
            }

            $trial = Subscription::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('status', SubscriptionStatus::Trial->value)
                ->latest('start_at')
                ->first();

            $lockedLead->forceFill([
                'tenant_id' => $tenant->getKey(),
                'status' => $trial !== null ? 'trial' : 'qualified',
                'trial_started_at' => $trial?->start_at,
            ])->save();

            $audit->log('sales.lead_workspace_attached', $lockedLead, [
                'lead_id' => (int) $lockedLead->getKey(),
                'tenant_id' => (int) $tenant->getKey(),
                'slug' => $tenant->slug,
            ], $request->user());
        });

        return back()->with('status', __('sales.workspace_attached'));
    }

    public function storeCommissionPolicy(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesManage();

        $validated = $request->validate([
            'acquisition_rate_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'renewal_rate_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'renewal_limit' => ['required', 'integer', 'min:0', 'max:24'],
            'renewal_window_months' => ['required', 'integer', 'min:0', 'max:60'],
            'attribution_window_days' => ['required', 'integer', 'min:1', 'max:90'],
            'subscriptions_enabled' => ['nullable', 'boolean'],
            'feature_invoices_enabled' => ['nullable', 'boolean'],
            'change_reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $effectiveFrom = CarbonImmutable::now('UTC');

        $policy = DB::transaction(function () use ($validated, $effectiveFrom, $request): SalesCommissionPolicy {
            $latest = SalesCommissionPolicy::query()->orderByDesc('effective_from')->lockForUpdate()->first();

            abort_if($latest !== null && CarbonImmutable::parse($latest->effective_from)->greaterThanOrEqualTo($effectiveFrom), 422);

            if ($latest !== null && $latest->effective_until === null) {
                $latest->forceFill(['effective_until' => $effectiveFrom])->save();
            }

            return SalesCommissionPolicy::query()->create([
                'acquisition_rate_basis_points' => $this->percentToBasisPoints($validated['acquisition_rate_percent']),
                'renewal_rate_basis_points' => $this->percentToBasisPoints($validated['renewal_rate_percent']),
                'renewal_limit' => (int) $validated['renewal_limit'],
                'renewal_window_months' => (int) $validated['renewal_window_months'],
                'attribution_window_days' => (int) $validated['attribution_window_days'],
                'subscriptions_enabled' => $request->boolean('subscriptions_enabled'),
                'feature_invoices_enabled' => $request->boolean('feature_invoices_enabled'),
                'effective_from' => $effectiveFrom,
                'change_reason' => trim($validated['change_reason']),
                'created_by' => $request->user()?->getKey(),
            ]);
        }, 3);

        $audit->log('sales.commission_policy_created', $policy, [
            'policy_id' => (int) $policy->getKey(),
            'effective_from' => CarbonImmutable::parse($policy->effective_from)->toIso8601String(),
            'acquisition_rate_basis_points' => (int) $policy->acquisition_rate_basis_points,
            'renewal_rate_basis_points' => (int) $policy->renewal_rate_basis_points,
            'renewal_limit' => (int) $policy->renewal_limit,
            'renewal_window_months' => (int) $policy->renewal_window_months,
            'attribution_window_days' => (int) $policy->attribution_window_days,
            'subscriptions_enabled' => (bool) $policy->subscriptions_enabled,
            'feature_invoices_enabled' => (bool) $policy->feature_invoices_enabled,
            'change_reason' => $policy->change_reason,
        ], $request->user());

        return to_route('admin.sales.index', ['section' => 'policy'])
            ->with('status', __('sales.policy_saved'));
    }

    public function updateRepresentativeCommissionRates(
        Request $request,
        SalesRepresentative $representative,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $validated = $request->validate([
            'acquisition_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'renewal_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
        ]);

        $acquisition = filled($validated['acquisition_rate_percent'] ?? null)
            ? $this->percentToBasisPoints($validated['acquisition_rate_percent'])
            : null;
        $renewal = filled($validated['renewal_rate_percent'] ?? null)
            ? $this->percentToBasisPoints($validated['renewal_rate_percent'])
            : null;

        $representative->forceFill([
            'acquisition_rate_basis_points_override' => $acquisition,
            'renewal_rate_basis_points_override' => $renewal,
        ])->save();

        $audit->log('sales.representative_commission_rates_updated', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'acquisition_rate_basis_points_override' => $acquisition,
            'renewal_rate_basis_points_override' => $renewal,
        ], $request->user());

        return back()->with('status', __('sales.commission_rates_updated'));
    }


    public function storeRepresentativeCommissionPolicy(
        Request $request,
        SalesRepresentative $representative,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesManage();

        $validated = $request->validate([
            'acquisition_rate_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'renewal_rate_percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'renewal_limit' => ['required', 'integer', 'min:0', 'max:24'],
            'renewal_window_months' => ['required', 'integer', 'min:0', 'max:60'],
            'attribution_window_days' => ['required', 'integer', 'min:1', 'max:90'],
            'effective_from' => ['required', 'date', 'after:now'],
            'subscriptions_enabled' => ['nullable', 'boolean'],
            'feature_invoices_enabled' => ['nullable', 'boolean'],
            'change_reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);

        $effectiveFrom = CarbonImmutable::parse(
            $validated['effective_from'],
            config('app.timezone'),
        )->utc();

        $policy = DB::transaction(function () use (
            $representative,
            $validated,
            $effectiveFrom,
            $request,
        ): SalesRepresentativeCommissionPolicy {
            SalesRepresentative::query()
                ->whereKey($representative->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $latest = SalesRepresentativeCommissionPolicy::query()
                ->where('representative_id', $representative->getKey())
                ->orderByDesc('effective_from')
                ->lockForUpdate()
                ->first();

            abort_if(
                $latest !== null
                    && CarbonImmutable::parse($latest->effective_from)->greaterThanOrEqualTo($effectiveFrom),
                422,
                'A representative policy already exists at or after this effective date.',
            );

            if (
                $latest !== null
                && (
                    $latest->effective_until === null
                    || CarbonImmutable::parse($latest->effective_until)->greaterThan($effectiveFrom)
                )
            ) {
                $latest->forceFill(['effective_until' => $effectiveFrom])->save();
            }

            return SalesRepresentativeCommissionPolicy::query()->create([
                'representative_id' => $representative->getKey(),
                'acquisition_rate_basis_points' => $this->percentToBasisPoints($validated['acquisition_rate_percent']),
                'renewal_rate_basis_points' => $this->percentToBasisPoints($validated['renewal_rate_percent']),
                'renewal_limit' => (int) $validated['renewal_limit'],
                'renewal_window_months' => (int) $validated['renewal_window_months'],
                'attribution_window_days' => (int) $validated['attribution_window_days'],
                'subscriptions_enabled' => $request->boolean('subscriptions_enabled'),
                'feature_invoices_enabled' => $request->boolean('feature_invoices_enabled'),
                'effective_from' => $effectiveFrom,
                'change_reason' => trim($validated['change_reason']),
                'created_by' => $request->user()?->getKey(),
            ]);
        }, 3);

        $audit->log('sales.representative_commission_policy_created', $policy, [
            'representative_id' => (int) $representative->getKey(),
            'policy_id' => (int) $policy->getKey(),
            'effective_from' => CarbonImmutable::parse($policy->effective_from)->toIso8601String(),
            'acquisition_rate_basis_points' => (int) $policy->acquisition_rate_basis_points,
            'renewal_rate_basis_points' => (int) $policy->renewal_rate_basis_points,
            'renewal_limit' => (int) $policy->renewal_limit,
            'renewal_window_months' => (int) $policy->renewal_window_months,
            'attribution_window_days' => (int) $policy->attribution_window_days,
            'subscriptions_enabled' => (bool) $policy->subscriptions_enabled,
            'feature_invoices_enabled' => (bool) $policy->feature_invoices_enabled,
            'change_reason' => $policy->change_reason,
        ], $request->user());

        return to_route('admin.sales.index', ['section' => 'representatives'])
            ->with('status', __('sales.representative_policy_saved'));
    }

    public function storePayable(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'representative_id' => ['required', 'integer', 'exists:sales_representatives,id'],
            'type' => ['required', Rule::in(['bonus', 'reimbursement', 'performance_reward', 'other'])],
            'description' => ['required', 'string', 'min:3', 'max:160'],
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'due_at' => ['nullable', 'date'],
        ]);

        $amountMinor = $this->decimalToMinor((string) $validated['amount']);
        abort_unless($amountMinor > 0, 422);

        $payable = SalesRepresentativePayable::query()->create([
            'representative_id' => (int) $validated['representative_id'],
            'type' => $validated['type'],
            'description' => trim($validated['description']),
            'amount_minor' => $amountMinor,
            'paid_amount_minor' => 0,
            'currency' => Str::upper($validated['currency']),
            'status' => 'pending',
            'notes' => filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
            'due_at' => $validated['due_at'] ?? null,
            'created_by' => $request->user()?->getKey(),
        ]);

        $audit->log('sales.representative_payable_created', $payable, [
            'payable_id' => (int) $payable->getKey(),
            'representative_id' => (int) $payable->representative_id,
            'type' => $payable->type,
            'amount_minor' => (int) $payable->amount_minor,
            'currency' => $payable->currency,
        ], $request->user());

        return to_route('admin.sales.index', ['section' => 'payables'])
            ->with('status', __('sales.payable_created'));
    }

    public function storePayablePayout(
        Request $request,
        SalesRepresentativePayable $payable,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'payout_reference' => [
                'required',
                'string',
                'min:4',
                'max:128',
                Rule::unique('sales_commission_payouts', 'payout_reference'),
            ],
            'payout_method' => ['required', Rule::in(['bank_transfer', 'mobile_wallet', 'cash', 'other'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $amountMinor = $this->decimalToMinor((string) $validated['amount']);
        abort_unless($amountMinor > 0, 422);

        $this->recordManualPayablePayout(
            $payable,
            $amountMinor,
            trim($validated['payout_reference']),
            $validated['payout_method'],
            filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
            $request,
            $audit,
        );

        return to_route('admin.sales.index', ['section' => 'payables'])
            ->with('status', __('sales.payable_payout_recorded'));
    }

    public function storePayout(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'commission_ids' => ['required', 'array', 'min:1', 'max:50'],
            'commission_ids.*' => ['required', 'integer', 'distinct', 'exists:sales_commissions,id'],
            'amounts' => ['required', 'array'],
            'amounts.*' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'payout_reference' => ['required', 'string', 'min:4', 'max:128', Rule::unique('sales_commission_payouts', 'payout_reference')],
            'payout_method' => ['required', Rule::in(['bank_transfer', 'mobile_wallet', 'cash', 'other'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $allocations = [];
        foreach ($validated['commission_ids'] as $commissionId) {
            $value = $validated['amounts'][$commissionId] ?? null;
            abort_unless(is_string($value) || is_numeric($value), 422);
            $allocations[(int) $commissionId] = $this->decimalToMinor((string) $value);
        }

        $this->recordCommissionPayout(
            $allocations,
            trim($validated['payout_reference']),
            $validated['payout_method'],
            filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
            $request,
            $audit,
        );

        return to_route('admin.sales.index', ['section' => 'commissions'])
            ->with('status', __('sales.payout_recorded'));
    }

    public function markCommissionPaid(
        Request $request,
        SalesCommission $commission,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'payout_reference' => [
                'required',
                'string',
                'min:4',
                'max:128',
                Rule::unique('sales_commission_payouts', 'payout_reference'),
            ],
        ]);

        $remaining = max((int) $commission->amount_minor - (int) $commission->paid_amount_minor, 0);
        abort_if($remaining <= 0, 422);

        $this->recordCommissionPayout(
            [(int) $commission->getKey() => $remaining],
            trim($validated['payout_reference']),
            'other',
            null,
            $request,
            $audit,
        );

        return back()->with('status', __('sales.commission_marked_paid'));
    }

    /**
     * Record a manual, positive representative payable as an external Finance payout.
     */
    private function recordManualPayablePayout(
        SalesRepresentativePayable $payable,
        int $amountMinor,
        string $reference,
        string $method,
        ?string $notes,
        Request $request,
        AuditLogger $audit,
    ): SalesCommissionPayout {
        return DB::transaction(function () use ($payable, $amountMinor, $reference, $method, $notes, $request, $audit): SalesCommissionPayout {
            $locked = SalesRepresentativePayable::query()
                ->whereKey($payable->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $remainingMinor = max((int) $locked->amount_minor - (int) $locked->paid_amount_minor, 0);

            abort_unless(
                in_array($locked->status, ['pending', 'partially_paid'], true)
                && $remainingMinor > 0
                && $amountMinor > 0
                && $amountMinor <= $remainingMinor,
                422,
                'The payable is no longer eligible for this payout amount.',
            );

            $now = now();
            $payout = SalesCommissionPayout::query()->create([
                'representative_id' => $locked->representative_id,
                'currency' => $locked->currency,
                'total_amount_minor' => $amountMinor,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'notes' => $notes,
                'created_by' => $request->user()?->getKey(),
                'paid_at' => $now,
            ]);

            SalesRepresentativePayablePayoutItem::query()->create([
                'payout_id' => $payout->getKey(),
                'payable_id' => $locked->getKey(),
                'amount_minor' => $amountMinor,
            ]);

            $paidAmountMinor = (int) $locked->paid_amount_minor + $amountMinor;
            $locked->forceFill([
                'paid_amount_minor' => $paidAmountMinor,
                'status' => $paidAmountMinor >= (int) $locked->amount_minor ? 'paid' : 'partially_paid',
            ])->save();

            $audit->log('sales.representative_payable_payout_recorded', $payout, [
                'payout_id' => (int) $payout->getKey(),
                'payable_id' => (int) $locked->getKey(),
                'representative_id' => (int) $locked->representative_id,
                'amount_minor' => $amountMinor,
                'currency' => $locked->currency,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'remaining_minor' => max((int) $locked->amount_minor - $paidAmountMinor, 0),
            ], $request->user());

            return $payout;
        }, 3);
    }

    /**
     * @param  array<int, int>  $allocations  Commission IDs mapped to allocated minor currency units.
     */
    private function recordCommissionPayout(
        array $allocations,
        string $reference,
        string $method,
        ?string $notes,
        Request $request,
        AuditLogger $audit,
    ): SalesCommissionPayout {
        return DB::transaction(function () use ($allocations, $reference, $method, $notes, $request, $audit): SalesCommissionPayout {
            $ids = array_keys($allocations);
            sort($ids);

            $commissions = SalesCommission::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_unless($commissions->count() === count($allocations), 404);

            $representativeId = (int) $commissions->first()->representative_id;
            $currency = strtoupper((string) $commissions->first()->currency);

            abort_unless(
                $commissions->every(fn (SalesCommission $item): bool =>
                    (int) $item->representative_id === $representativeId
                    && strtoupper((string) $item->currency) === $currency
                ),
                422,
                'A payout can contain commissions for one representative and one currency only.',
            );

            $payments = Payment::withoutGlobalScopes()
                ->whereIn('id', $commissions->pluck('payment_id')->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $total = 0;

            foreach ($commissions as $item) {
                $payment = $payments->get($item->payment_id);
                $paidAmount = max((int) $item->paid_amount_minor, 0);
                $remaining = max((int) $item->amount_minor - $paidAmount, 0);
                $amount = (int) ($allocations[(int) $item->getKey()] ?? 0);
                $netCollectedMinor = $payment instanceof Payment
                    ? max((int) $payment->amount_minor - (int) $payment->refunded_amount_minor, 0)
                    : 0;
                $expectedCommissionMinor = intdiv(($netCollectedMinor * (int) $item->rate_basis_points) + 5000, 10000);

                abort_unless(
                    in_array($item->status, ['pending', 'partially_paid'], true)
                    && $remaining > 0
                    && $amount > 0
                    && $amount <= $remaining
                    && $payment instanceof Payment
                    && $payment->status === PaymentStatus::Paid
                    && $payment->paid_at !== null
                    && $payment->payable_type === $item->payable_type
                    && (int) $payment->payable_id === (int) $item->payable_id
                    && (int) $payment->tenant_id === (int) $item->tenant_id
                    && strtoupper((string) $payment->currency) === $currency
                    && $netCollectedMinor === (int) $item->base_amount_minor
                    && $expectedCommissionMinor === (int) $item->amount_minor,
                    422,
                    'One or more commissions are no longer eligible for payout.',
                );

                $total += $amount;
            }

            abort_unless($total > 0, 422);

            $now = now();
            $payout = SalesCommissionPayout::query()->create([
                'representative_id' => $representativeId,
                'currency' => $currency,
                'total_amount_minor' => $total,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'notes' => $notes,
                'created_by' => $request->user()?->getKey(),
                'paid_at' => $now,
            ]);

            foreach ($commissions as $item) {
                $amount = (int) ($allocations[(int) $item->getKey()] ?? 0);

                SalesCommissionPayoutItem::query()->create([
                    'payout_id' => $payout->getKey(),
                    'commission_id' => $item->getKey(),
                    'amount_minor' => $amount,
                ]);

                $paidAmount = (int) $item->paid_amount_minor + $amount;
                $item->forceFill([
                    'paid_amount_minor' => $paidAmount,
                    'status' => $paidAmount >= (int) $item->amount_minor ? 'paid' : 'partially_paid',
                    'payout_reference' => $reference,
                    'paid_by' => $request->user()?->getKey(),
                    'paid_at' => $now,
                ])->save();
            }

            $audit->log('sales.commission_payout_recorded', $payout, [
                'payout_id' => (int) $payout->getKey(),
                'representative_id' => $representativeId,
                'currency' => $currency,
                'total_amount_minor' => $total,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'allocations' => collect($allocations)->map(
                    function (int $amount, int|string $commissionId): array {
                        return [
                            'commission_id' => (int) $commissionId,
                            'amount_minor' => $amount,
                        ];
                    },
                )->values()->all(),
            ], $request->user());

            return $payout;
        }, 3);
    }

    private function percentToBasisPoints(string|int|float $percent): int
    {
        $parts = explode('.', (string) $percent, 2);
        $whole = (int) ($parts[0] ?? 0);
        $fraction = (int) str_pad(substr($parts[1] ?? '0', 0, 2), 2, '0');
        $basisPoints = ($whole * 100) + $fraction;

        abort_unless($basisPoints >= 0 && $basisPoints <= 10000, 422);

        return $basisPoints;
    }

    private function decimalToMinor(string $amount): int
    {
        $parts = explode('.', trim($amount), 2);
        $whole = (int) ($parts[0] ?? 0);
        $fraction = (int) str_pad(substr($parts[1] ?? '0', 0, 2), 2, '0');

        return ($whole * 100) + $fraction;
    }

    private function leadContactMatchesWorkspace(SalesLead $lead, Tenant $tenant): bool
    {
        $profile = BusinessProfile::withoutGlobalScopes()
            ->where('tenant_id', $tenant->getKey())
            ->first();

        $leadEmail = Str::lower(trim((string) $lead->email));

        if ($leadEmail !== '') {
            $profileEmail = Str::lower(trim((string) ($profile->email ?? '')));

            if ($profileEmail === $leadEmail) {
                return true;
            }

            if ($tenant->users()->whereRaw('LOWER(users.email) = ?', [$leadEmail])->exists()) {
                return true;
            }
        }

        $leadPhone = $this->normalizeSalesPhone((string) $lead->phone);
        $profilePhone = $this->normalizeSalesPhone((string) ($profile->phone ?? ''));

        return $leadPhone !== '' && $profilePhone !== '' && $leadPhone === $profilePhone;
    }

    private function normalizeSalesPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0020')) {
            return '0'.substr($digits, 4);
        }

        if (str_starts_with($digits, '20') && strlen($digits) === 12) {
            return '0'.substr($digits, 2);
        }

        return $digits;
    }

    private function authorizeSalesView(): void
    {
        $this->authorizePlatformPermission('sales.view');
    }

    private function authorizeSalesManage(): void
    {
        $this->authorizePlatformPermission('sales.manage');
    }

    private function authorizeSalesPayout(): void
    {
        $this->authorizePlatformPermission('sales.payouts.manage');
    }

    private function authorizePlatformPermission(string $permission): void
    {
        abort_unless(
            auth()->user()?->platformAdmin?->hasPlatformPermission($permission) === true,
            403,
        );
    }
}
