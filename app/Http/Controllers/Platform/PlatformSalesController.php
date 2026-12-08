<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesCommissionPayout;
use App\Domain\Sales\Models\SalesCommissionPayoutItem;
use App\Domain\Sales\Models\SalesCommissionPolicy;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Sales\Models\SalesRepresentativeCommissionPolicy;
use App\Domain\Sales\Models\SalesRepresentativePayable;
use App\Domain\Sales\Models\SalesRepresentativePayablePayoutItem;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        $agreementRepresentativeIds = array_values(array_unique([
            ...$representatives->getCollection()->modelKeys(),
            ...$activeRepresentatives->modelKeys(),
        ]));

        $representativeCommissionPolicies = SalesRepresentativeCommissionPolicy::query()
            ->whereIn('representative_id', $agreementRepresentativeIds)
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
                ->with(['representative', 'creator', 'reviewer', 'items', 'payableItems'])
                ->latest('created_at')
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

        $activePayoutStatuses = ['pending_review', 'requires_correction', 'approved', 'processing'];
        $commissionIds = $commissions instanceof LengthAwarePaginator
            ? $commissions->getCollection()->modelKeys()
            : [];
        $payableIds = $payables instanceof LengthAwarePaginator
            ? $payables->getCollection()->modelKeys()
            : [];

        $reservedCommissionAmounts = $canManagePayouts && $commissionIds !== []
            ? SalesCommissionPayoutItem::query()
                ->whereIn('commission_id', $commissionIds)
                ->whereHas('payout', fn ($query) => $query->whereIn('status', $activePayoutStatuses))
                ->selectRaw('commission_id, SUM(amount_minor) as reserved_minor')
                ->groupBy('commission_id')
                ->pluck('reserved_minor', 'commission_id')
            : collect();

        $reservedPayableAmounts = $canManagePayouts && $payableIds !== []
            ? SalesRepresentativePayablePayoutItem::query()
                ->whereIn('payable_id', $payableIds)
                ->whereHas('payout', fn ($query) => $query->whereIn('status', $activePayoutStatuses))
                ->selectRaw('payable_id, SUM(amount_minor) as reserved_minor')
                ->groupBy('payable_id')
                ->pluck('reserved_minor', 'payable_id')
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
            'reservedCommissionAmounts' => $reservedCommissionAmounts,
            'reservedPayableAmounts' => $reservedPayableAmounts,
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


    public function createRepresentativeCommissionPolicy(Request $request): View
    {
        $this->authorizeSalesManage();

        $activeRepresentatives = SalesRepresentative::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        $requestedRepresentativeId = (int) old(
            'agreement_representative_id',
            $request->query('representative_id', $activeRepresentatives->first()?->getKey() ?? 0),
        );

        $representativeIds = $activeRepresentatives->modelKeys();
        $now = now('UTC');

        $representativeCommissionPolicies = SalesRepresentativeCommissionPolicy::query()
            ->whereIn('representative_id', $representativeIds)
            ->where('effective_from', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>', $now);
            })
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->unique('representative_id')
            ->keyBy('representative_id');

        $latestRepresentativeCommissionPolicies = SalesRepresentativeCommissionPolicy::query()
            ->whereIn('representative_id', $representativeIds)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get()
            ->unique('representative_id')
            ->keyBy('representative_id');

        $activePolicy = SalesCommissionPolicy::effectiveAt($now);
        $commissionPolicy = [
            'first_payment_rate_basis_points' => (int) ($activePolicy->acquisition_rate_basis_points ?? config('sales.first_payment_rate_basis_points', 0)),
            'renewal_rate_basis_points' => (int) ($activePolicy->renewal_rate_basis_points ?? config('sales.renewal_rate_basis_points', 0)),
            'renewal_limit' => (int) ($activePolicy->renewal_limit ?? config('sales.renewal_limit', 6)),
            'renewal_window_months' => (int) ($activePolicy->renewal_window_months ?? config('sales.renewal_window_months', 6)),
            'attribution_window_days' => (int) ($activePolicy->attribution_window_days ?? config('sales.attribution_window_days', 14)),
            'subscriptions_enabled' => (bool) ($activePolicy->subscriptions_enabled ?? true),
            'feature_invoices_enabled' => (bool) ($activePolicy->feature_invoices_enabled ?? false),
        ];

        return view('admin.sales.agreements.create', [
            'activeRepresentatives' => $activeRepresentatives,
            'representativeCommissionPolicies' => $representativeCommissionPolicies,
            'latestRepresentativeCommissionPolicies' => $latestRepresentativeCommissionPolicies,
            'commissionPolicy' => $commissionPolicy,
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

        return to_route('admin.sales.index', ['section' => 'agreements'])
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

    public function storePayout(Request $request, AuditLogger $audit): RedirectResponse
    {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'commission_ids' => ['nullable', 'array', 'max:50'],
            'commission_ids.*' => ['required', 'integer', 'distinct', 'exists:sales_commissions,id'],
            'payable_ids' => ['nullable', 'array', 'max:50'],
            'payable_ids.*' => ['required', 'integer', 'distinct', 'exists:sales_representative_payables,id'],
            'amounts' => ['nullable', 'array'],
            'amounts.*' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'payable_amounts' => ['nullable', 'array'],
            'payable_amounts.*' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'payout_reference' => [
                'required',
                'string',
                'min:4',
                'max:128',
                Rule::unique('sales_commission_payouts', 'payout_reference'),
            ],
            'payout_method' => ['required', Rule::in(['bank_transfer', 'mobile_wallet', 'cash', 'other'])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'transferred_at' => ['nullable', 'date', 'before_or_equal:now'],
            'proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $commissionIds = array_map('intval', $validated['commission_ids'] ?? []);
        $payableIds = array_map('intval', $validated['payable_ids'] ?? []);

        abort_unless(
            $commissionIds !== [] || $payableIds !== [],
            422,
            'Select at least one commission or payable.',
        );
        abort_if(count($commissionIds) + count($payableIds) > 50, 422);

        $commissionAllocations = [];
        foreach ($commissionIds as $commissionId) {
            $value = $validated['amounts'][$commissionId] ?? null;
            abort_unless(is_string($value) || is_numeric($value), 422);
            $commissionAllocations[$commissionId] = $this->decimalToMinor((string) $value);
        }

        $payableAllocations = [];
        foreach ($payableIds as $payableId) {
            $value = $validated['payable_amounts'][$payableId] ?? null;
            abort_unless(is_string($value) || is_numeric($value), 422);
            $payableAllocations[$payableId] = $this->decimalToMinor((string) $value);
        }

        $proof = $validated['proof'];
        $proofPath = $proof->store('sales-payout-proofs', 'local');

        abort_unless(is_string($proofPath) && $proofPath !== '', 500);

        $transferredAt = filled($validated['transferred_at'] ?? null)
            ? CarbonImmutable::parse($validated['transferred_at'], config('app.timezone'))->utc()
            : CarbonImmutable::now('UTC');

        try {
            $payout = $this->createPayoutRequest(
                $commissionAllocations,
                $payableAllocations,
                trim($validated['payout_reference']),
                $validated['payout_method'],
                $transferredAt,
                filled($validated['notes'] ?? null) ? trim((string) $validated['notes']) : null,
                $proofPath,
                basename($proof->getClientOriginalName()),
                (string) ($proof->getMimeType() ?: 'application/octet-stream'),
                (int) $proof->getSize(),
                $request,
                $audit,
            );
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($proofPath);

            throw $exception;
        }

        return to_route('admin.sales.index', ['section' => 'commissions'])
            ->with('status', __('sales.payout_submitted_for_review'));
    }

    public function updatePayoutProof(
        Request $request,
        SalesCommissionPayout $payout,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $userId = (int) $request->user()?->getKey();
        abort_unless((int) $payout->created_by === $userId, 403);
        abort_unless($payout->status === 'requires_correction', 422);

        $proof = $validated['proof'];
        $newPath = $proof->store('sales-payout-proofs', 'local');
        abort_unless(is_string($newPath) && $newPath !== '', 500);

        $oldPath = $payout->proof_path;

        try {
            DB::transaction(function () use ($payout, $validated, $request, $proof, $newPath, $audit): void {
                $locked = SalesCommissionPayout::query()
                    ->whereKey($payout->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $locked->status === 'requires_correction'
                        && (int) $locked->created_by === (int) $request->user()?->getKey(),
                    422,
                );

                $locked->forceFill([
                    'status' => 'pending_review',
                    'proof_path' => $newPath,
                    'proof_original_name' => Str::limit(basename($proof->getClientOriginalName()), 255, ''),
                    'proof_mime_type' => (string) ($proof->getMimeType() ?: 'application/octet-stream'),
                    'proof_size_bytes' => (int) $proof->getSize(),
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_notes' => null,
                    'notes' => filled($validated['notes'] ?? null)
                        ? trim((string) $validated['notes'])
                        : $locked->notes,
                ])->save();

                $audit->log('sales.payout_proof_resubmitted', $locked, [
                    'payout_id' => (int) $locked->getKey(),
                    'payout_reference' => $locked->payout_reference,
                    'proof_mime_type' => $locked->proof_mime_type,
                    'proof_size_bytes' => $locked->proof_size_bytes,
                ], $request->user());
            }, 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newPath);

            throw $exception;
        }

        if (filled($oldPath) && $oldPath !== $newPath) {
            Storage::disk('local')->delete((string) $oldPath);
        }

        return to_route('admin.sales.index', ['section' => 'commissions'])
            ->with('status', __('sales.payout_proof_resubmitted'));
    }

    public function reviewPayout(
        Request $request,
        SalesCommissionPayout $payout,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesPayoutReview();

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (
            $validated['decision'] === 'reject'
            && mb_strlen(trim((string) ($validated['review_notes'] ?? ''))) < 8
        ) {
            throw ValidationException::withMessages([
                'review_notes' => __('validation.min.string', ['attribute' => __('sales.review_notes'), 'min' => 8]),
            ]);
        }

        DB::transaction(function () use ($payout, $validated, $request, $audit): void {
            $lockedPayout = SalesCommissionPayout::query()
                ->whereKey($payout->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($lockedPayout->status === 'pending_review', 422);
            abort_if(
                (int) $lockedPayout->created_by === (int) $request->user()?->getKey(),
                403,
                'The payout creator cannot review their own payout.',
            );

            if ($validated['decision'] === 'reject') {
                $lockedPayout->forceFill([
                    'status' => 'requires_correction',
                    'reviewed_by' => $request->user()?->getKey(),
                    'reviewed_at' => now(),
                    'review_notes' => trim((string) $validated['review_notes']),
                ])->save();

                $audit->log('sales.payout_rejected', $lockedPayout, [
                    'payout_id' => (int) $lockedPayout->getKey(),
                    'payout_reference' => $lockedPayout->payout_reference,
                    'review_notes' => $lockedPayout->review_notes,
                    'reserved_total_held_minor' => (int) $lockedPayout->total_amount_minor,
                ], $request->user());

                return;
            }

            abort_unless(
                filled($lockedPayout->proof_path)
                    && Storage::disk('local')->exists($lockedPayout->proof_path),
                422,
                'The transfer proof is missing and cannot be approved.',
            );

            $commissionItems = SalesCommissionPayoutItem::query()
                ->where('payout_id', $lockedPayout->getKey())
                ->orderBy('commission_id')
                ->lockForUpdate()
                ->get();

            $payableItems = SalesRepresentativePayablePayoutItem::query()
                ->where('payout_id', $lockedPayout->getKey())
                ->orderBy('payable_id')
                ->lockForUpdate()
                ->get();

            abort_unless($commissionItems->isNotEmpty() || $payableItems->isNotEmpty(), 422);

            $commissions = SalesCommission::query()
                ->whereIn('id', $commissionItems->pluck('commission_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $payables = SalesRepresentativePayable::query()
                ->whereIn('id', $payableItems->pluck('payable_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $payments = Payment::withoutGlobalScopes()
                ->whereIn('id', $commissions->pluck('payment_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($commissionItems as $allocation) {
                $commission = $commissions->get($allocation->commission_id);
                abort_unless($commission instanceof SalesCommission, 422);

                $payment = $payments->get($commission->payment_id);
                $amountMinor = (int) $allocation->amount_minor;
                $newPaidAmount = (int) $commission->paid_amount_minor + $amountMinor;
                $netCollectedMinor = $payment instanceof Payment
                    ? max((int) $payment->amount_minor - (int) $payment->refunded_amount_minor, 0)
                    : 0;
                $expectedCommissionMinor = intdiv(($netCollectedMinor * (int) $commission->rate_basis_points) + 5000, 10000);

                abort_unless(
                    in_array($commission->status, ['pending', 'partially_paid'], true)
                    && $amountMinor > 0
                    && $newPaidAmount <= (int) $commission->amount_minor
                    && $payment instanceof Payment
                    && $payment->status === PaymentStatus::Paid
                    && $payment->paid_at !== null
                    && $payment->payable_type === $commission->payable_type
                    && (int) $payment->payable_id === (int) $commission->payable_id
                    && (int) $payment->tenant_id === (int) $commission->tenant_id
                    && strtoupper((string) $payment->currency) === strtoupper((string) $lockedPayout->currency)
                    && $netCollectedMinor === (int) $commission->base_amount_minor
                    && $expectedCommissionMinor === (int) $commission->amount_minor,
                    422,
                    'A commission changed after payout submission. Reconcile the record before approval.',
                );

                $commission->forceFill([
                    'paid_amount_minor' => $newPaidAmount,
                    'status' => $newPaidAmount >= (int) $commission->amount_minor ? 'paid' : 'partially_paid',
                    'payout_reference' => $lockedPayout->payout_reference,
                    'paid_by' => $lockedPayout->created_by,
                    'paid_at' => $lockedPayout->paid_at,
                ])->save();
            }

            foreach ($payableItems as $allocation) {
                $payable = $payables->get($allocation->payable_id);
                abort_unless($payable instanceof SalesRepresentativePayable, 422);

                $amountMinor = (int) $allocation->amount_minor;
                $newPaidAmount = (int) $payable->paid_amount_minor + $amountMinor;

                abort_unless(
                    in_array($payable->status, ['pending', 'partially_paid'], true)
                    && $amountMinor > 0
                    && (int) $payable->representative_id === (int) $lockedPayout->representative_id
                    && strtoupper((string) $payable->currency) === strtoupper((string) $lockedPayout->currency)
                    && $newPaidAmount <= (int) $payable->amount_minor,
                    422,
                    'A payable changed after payout submission. Reconcile the record before approval.',
                );

                $payable->forceFill([
                    'paid_amount_minor' => $newPaidAmount,
                    'status' => $newPaidAmount >= (int) $payable->amount_minor ? 'paid' : 'partially_paid',
                ])->save();
            }

            $lockedPayout->forceFill([
                'status' => 'transferred',
                'reviewed_by' => $request->user()?->getKey(),
                'reviewed_at' => now(),
                'review_notes' => filled($validated['review_notes'] ?? null)
                    ? trim((string) $validated['review_notes'])
                    : null,
            ])->save();

            $audit->log('sales.payout_approved', $lockedPayout, [
                'payout_id' => (int) $lockedPayout->getKey(),
                'representative_id' => (int) $lockedPayout->representative_id,
                'total_amount_minor' => (int) $lockedPayout->total_amount_minor,
                'currency' => $lockedPayout->currency,
                'commission_items' => $commissionItems->count(),
                'payable_items' => $payableItems->count(),
                'reviewed_by' => (int) $request->user()?->getKey(),
            ], $request->user());
        }, 3);

        return to_route('admin.sales.index', ['section' => 'commissions'])
            ->with('status', __('sales.payout_review_saved'));
    }

    public function downloadPayoutProof(SalesCommissionPayout $payout): StreamedResponse
    {
        $user = auth()->user();
        $canAccess = $user?->platformAdmin?->hasPlatformPermission('sales.payouts.manage') === true
            || $user?->platformAdmin?->hasPlatformPermission('sales.payouts.review') === true;

        abort_unless($canAccess, 403);
        abort_unless(
            filled($payout->proof_path)
                && str_starts_with((string) $payout->proof_path, 'sales-payout-proofs/')
                && Storage::disk('local')->exists($payout->proof_path),
            404,
        );

        return Storage::disk('local')->download(
            $payout->proof_path,
            $payout->proof_original_name ?: basename($payout->proof_path),
            [
                'Content-Type' => $payout->proof_mime_type ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    private function createPayoutRequest(
        array $commissionAllocations,
        array $payableAllocations,
        string $reference,
        string $method,
        CarbonImmutable $transferredAt,
        ?string $notes,
        string $proofPath,
        string $proofOriginalName,
        string $proofMimeType,
        int $proofSizeBytes,
        Request $request,
        AuditLogger $audit,
    ): SalesCommissionPayout {
        return DB::transaction(function () use (
            $commissionAllocations,
            $payableAllocations,
            $reference,
            $method,
            $transferredAt,
            $notes,
            $proofPath,
            $proofOriginalName,
            $proofMimeType,
            $proofSizeBytes,
            $request,
            $audit,
        ): SalesCommissionPayout {
            $commissionIds = array_keys($commissionAllocations);
            $payableIds = array_keys($payableAllocations);
            sort($commissionIds);
            sort($payableIds);

            $commissions = SalesCommission::query()
                ->whereIn('id', $commissionIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $payables = SalesRepresentativePayable::query()
                ->whereIn('id', $payableIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            abort_unless(
                $commissions->count() === count($commissionAllocations)
                    && $payables->count() === count($payableAllocations),
                404,
            );

            $firstItem = $commissions->first() ?? $payables->first();
            abort_unless($firstItem !== null, 422);

            $representativeId = (int) $firstItem->representative_id;
            $currency = strtoupper((string) $firstItem->currency);

            $commissionsMatch = $commissions->every(
                function (SalesCommission $item) use ($representativeId, $currency): bool {
                    return (int) $item->representative_id === $representativeId
                        && strtoupper((string) $item->currency) === $currency;
                },
            );
            $payablesMatch = $payables->every(
                function (SalesRepresentativePayable $item) use ($representativeId, $currency): bool {
                    return (int) $item->representative_id === $representativeId
                        && strtoupper((string) $item->currency) === $currency;
                },
            );

            abort_unless(
                $commissionsMatch && $payablesMatch,
                422,
                'A payout can contain one representative and one currency only.',
            );

            $activeStatuses = ['pending_review', 'requires_correction', 'approved', 'processing'];
            $commissionReserved = $commissionIds !== []
                ? SalesCommissionPayoutItem::query()
                    ->whereIn('commission_id', $commissionIds)
                    ->whereHas('payout', fn ($query) => $query->whereIn('status', $activeStatuses))
                    ->selectRaw('commission_id, SUM(amount_minor) as reserved_minor')
                    ->groupBy('commission_id')
                    ->pluck('reserved_minor', 'commission_id')
                : collect();

            $payableReserved = $payableIds !== []
                ? SalesRepresentativePayablePayoutItem::query()
                    ->whereIn('payable_id', $payableIds)
                    ->whereHas('payout', fn ($query) => $query->whereIn('status', $activeStatuses))
                    ->selectRaw('payable_id, SUM(amount_minor) as reserved_minor')
                    ->groupBy('payable_id')
                    ->pluck('reserved_minor', 'payable_id')
                : collect();

            $payments = Payment::withoutGlobalScopes()
                ->whereIn('id', $commissions->pluck('payment_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalMinor = 0;

            foreach ($commissions as $commission) {
                $payment = $payments->get($commission->payment_id);
                $amountMinor = (int) ($commissionAllocations[(int) $commission->getKey()] ?? 0);
                $reservedMinor = (int) ($commissionReserved[$commission->getKey()] ?? 0);
                $availableMinor = max(
                    (int) $commission->amount_minor
                        - (int) $commission->paid_amount_minor
                        - $reservedMinor,
                    0,
                );
                $netCollectedMinor = $payment instanceof Payment
                    ? max((int) $payment->amount_minor - (int) $payment->refunded_amount_minor, 0)
                    : 0;
                $expectedCommissionMinor = intdiv(($netCollectedMinor * (int) $commission->rate_basis_points) + 5000, 10000);

                abort_unless(
                    in_array($commission->status, ['pending', 'partially_paid'], true)
                    && $availableMinor > 0
                    && $amountMinor > 0
                    && $amountMinor <= $availableMinor
                    && $payment instanceof Payment
                    && $payment->status === PaymentStatus::Paid
                    && $payment->paid_at !== null
                    && $payment->payable_type === $commission->payable_type
                    && (int) $payment->payable_id === (int) $commission->payable_id
                    && (int) $payment->tenant_id === (int) $commission->tenant_id
                    && strtoupper((string) $payment->currency) === $currency
                    && $netCollectedMinor === (int) $commission->base_amount_minor
                    && $expectedCommissionMinor === (int) $commission->amount_minor,
                    422,
                    'One or more commissions are no longer eligible for payout.',
                );

                $totalMinor += $amountMinor;
            }

            foreach ($payables as $payable) {
                $amountMinor = (int) ($payableAllocations[(int) $payable->getKey()] ?? 0);
                $reservedMinor = (int) ($payableReserved[$payable->getKey()] ?? 0);
                $availableMinor = max(
                    (int) $payable->amount_minor
                        - (int) $payable->paid_amount_minor
                        - $reservedMinor,
                    0,
                );

                abort_unless(
                    in_array($payable->status, ['pending', 'partially_paid'], true)
                    && $availableMinor > 0
                    && $amountMinor > 0
                    && $amountMinor <= $availableMinor,
                    422,
                    'One or more manual payables are no longer eligible for payout.',
                );

                $totalMinor += $amountMinor;
            }

            abort_unless($totalMinor > 0, 422);

            $now = now();
            $payout = SalesCommissionPayout::query()->create([
                'representative_id' => $representativeId,
                'currency' => $currency,
                'total_amount_minor' => $totalMinor,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'notes' => $notes,
                'created_by' => $request->user()?->getKey(),
                'paid_at' => $transferredAt,
                'status' => 'pending_review',
                'proof_path' => $proofPath,
                'proof_original_name' => Str::limit($proofOriginalName, 255, ''),
                'proof_mime_type' => $proofMimeType,
                'proof_size_bytes' => $proofSizeBytes,
            ]);

            foreach ($commissionAllocations as $commissionId => $amountMinor) {
                SalesCommissionPayoutItem::query()->create([
                    'payout_id' => $payout->getKey(),
                    'commission_id' => $commissionId,
                    'amount_minor' => $amountMinor,
                ]);
            }

            foreach ($payableAllocations as $payableId => $amountMinor) {
                SalesRepresentativePayablePayoutItem::query()->create([
                    'payout_id' => $payout->getKey(),
                    'payable_id' => $payableId,
                    'amount_minor' => $amountMinor,
                ]);
            }

            $audit->log('sales.payout_submitted_for_review', $payout, [
                'payout_id' => (int) $payout->getKey(),
                'representative_id' => $representativeId,
                'currency' => $currency,
                'total_amount_minor' => $totalMinor,
                'commission_allocations' => $commissionAllocations,
                'payable_allocations' => $payableAllocations,
                'payout_method' => $method,
                'payout_reference' => $reference,
                'transferred_at' => $transferredAt->toIso8601String(),
                'proof_mime_type' => $proofMimeType,
                'proof_size_bytes' => $proofSizeBytes,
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

    private function authorizeSalesPayoutReview(): void
    {
        $this->authorizePlatformPermission('sales.payouts.review');
    }

    private function authorizePlatformPermission(string $permission): void
    {
        abort_unless(
            auth()->user()?->platformAdmin?->hasPlatformPermission($permission) === true,
            403,
        );
    }
}
