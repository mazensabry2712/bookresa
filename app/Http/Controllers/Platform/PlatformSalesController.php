<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Models\Subscription;
use App\Domain\Business\Models\BusinessProfile;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Sales\Models\SalesCommission;
use App\Domain\Sales\Models\SalesLead;
use App\Domain\Sales\Models\SalesRepresentative;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Support\AuditLogger;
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

        if (!in_array($commissionStatus, ['pending', 'paid', 'void'], true)) {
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
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN amount_minor ELSE 0 END) as pending_minor")
            ->selectRaw("SUM(CASE WHEN status = 'paid' THEN amount_minor ELSE 0 END) as paid_minor")
            ->selectRaw('COUNT(*) as commission_count')
            ->groupBy('currency')
            ->orderBy('currency')
            ->get();

        $subscriptionMorph = (new Subscription)->getMorphClass();
        $availableWorkspaces = Tenant::query()
            ->when(!$canManageSales, fn ($query) => $query->whereRaw('1 = 0'))
            ->where('status', TenantStatus::Active->value)
            ->where('created_at', '>=', now('UTC')->subDays(max((int) config('sales.attribution_window_days', 14), 1)))
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('sales_leads')
                    ->whereColumn('sales_leads.tenant_id', 'tenants.id');
            })
            ->whereNotExists(function ($query) use ($subscriptionMorph): void {
                $query->selectRaw('1')
                    ->from('payments')
                    ->whereColumn('payments.tenant_id', 'tenants.id')
                    ->where('payments.payable_type', $subscriptionMorph)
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
            'commissionPolicy' => [
                'first_payment_rate_basis_points' => max((int) config('sales.first_payment_rate_basis_points', 0), 0),
                'renewal_rate_basis_points' => max((int) config('sales.renewal_rate_basis_points', 0), 0),
                'renewal_limit' => max((int) config('sales.renewal_limit', 6), 0),
                'renewal_window_months' => max((int) config('sales.renewal_window_months', 6), 0),
            ],
            'representatives' => $representatives,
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
            'manager_id' => ['nullable', 'integer', 'exists:sales_representatives,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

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
            'status' => 'active',
            'created_by' => $request->user()?->getKey(),
        ]);

        $audit->log('sales.representative_created', $representative, [
            'representative_id' => (int) $representative->getKey(),
            'level' => $representative->level,
            'referral_code' => $representative->referral_code,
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

        if ($email !== null || $phone !== null) {
            $duplicateLeadExists = SalesLead::query()
                ->where(function ($query) use ($email, $phone): void {
                    if ($email !== null) {
                        $query->orWhereRaw('LOWER(email) = ?', [$email]);
                    }

                    if ($phone !== null) {
                        $query->orWhere('phone', $phone);
                    }
                })
                ->exists();

            if ($duplicateLeadExists) {
                throw ValidationException::withMessages([
                    'email' => __('sales.duplicate_lead'),
                ]);
            }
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
            abort_if(
                $tenant->created_at === null
                    || $tenant->created_at->lt(now('UTC')->subDays(max((int) config('sales.attribution_window_days', 14), 1))),
                422,
            );

            $alreadyAttributed = SalesLead::query()->where('tenant_id', $tenant->getKey())->exists();
            abort_if($alreadyAttributed, 422);

            $hasPriorCollectedPayment = Payment::withoutGlobalScopes()
                ->where('tenant_id', $tenant->getKey())
                ->where('payable_type', (new Subscription)->getMorphClass())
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

    public function markCommissionPaid(
        Request $request,
        SalesCommission $commission,
        AuditLogger $audit,
    ): RedirectResponse {
        $this->authorizeSalesPayout();

        $validated = $request->validate([
            'payout_reference' => ['required', 'string', 'min:4', 'max:128'],
        ]);

        DB::transaction(function () use ($commission, $validated, $request, $audit): void {
            $payment = Payment::withoutGlobalScopes()
                ->whereKey($commission->payment_id)
                ->lockForUpdate()
                ->firstOrFail();

            $locked = SalesCommission::query()
                ->whereKey($commission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $netCollectedMinor = max(
                (int) $payment->amount_minor - (int) $payment->refunded_amount_minor,
                0,
            );
            $expectedCommissionMinor = intdiv(
                ($netCollectedMinor * (int) $locked->rate_basis_points) + 5000,
                10000,
            );

            abort_unless(
                $locked->status === 'pending'
                    && $payment->status === PaymentStatus::Paid
                    && $payment->paid_at !== null
                    && $payment->payable_type === (new Subscription)->getMorphClass()
                    && (int) $payment->payable_id === (int) $locked->subscription_id
                    && (int) $payment->tenant_id === (int) $locked->tenant_id
                    && strtoupper((string) $payment->currency) === strtoupper((string) $locked->currency)
                    && $netCollectedMinor === (int) $locked->base_amount_minor
                    && $expectedCommissionMinor === (int) $locked->amount_minor
                    && $expectedCommissionMinor > 0,
                422,
            );

            $locked->forceFill([
                'status' => 'paid',
                'payout_reference' => trim($validated['payout_reference']),
                'paid_by' => $request->user()?->getKey(),
                'paid_at' => now(),
            ])->save();

            $audit->log('sales.commission_paid', $locked, [
                'tenant_id' => (int) $locked->tenant_id,
                'commission_id' => (int) $locked->getKey(),
                'representative_id' => (int) $locked->representative_id,
                'payment_id' => (int) $locked->payment_id,
                'amount_minor' => (int) $locked->amount_minor,
                'currency' => $locked->currency,
                'payout_reference' => $locked->payout_reference,
            ], $request->user());
        }, 3);

        return back()->with('status', __('sales.commission_marked_paid'));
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
