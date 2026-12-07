<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Module\Enums\ModuleEntitlementSource;
use App\Domain\Module\Enums\ModuleEntitlementStatus;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModuleEntitlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PlatformEntitlementController
{
    private const STATES = [
        'active',
        'scheduled',
        'suspended',
        'expired',
        'revoked',
    ];

    public function index(Request $request): View
    {
        $now = now();
        $source = trim((string) $request->query('source', ''));
        $validSources = array_map(
            static fn (ModuleEntitlementSource $sourceCase): string => $sourceCase->value,
            ModuleEntitlementSource::cases(),
        );

        if (! in_array($source, $validSources, true)) {
            $source = '';
        }

        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::STATES, true)) {
            $status = '';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $moduleId = trim((string) $request->query('module', ''));

        if ($moduleId !== '' && (! ctype_digit($moduleId) || ! Module::query()->whereKey((int) $moduleId)->exists())) {
            $moduleId = '';
        }

        $baseQuery = TenantModuleEntitlement::withoutGlobalScopes();

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'active' => $this->applyState((clone $baseQuery), 'active', $now)->count(),
            'scheduled' => $this->applyState((clone $baseQuery), 'scheduled', $now)->count(),
            'suspended' => $this->applyState((clone $baseQuery), 'suspended', $now)->count(),
            'expired' => $this->applyState((clone $baseQuery), 'expired', $now)->count(),
            'revoked' => $this->applyState((clone $baseQuery), 'revoked', $now)->count(),
        ];

        $entitlementQuery = $baseQuery->with([
            'tenant' => fn ($query) => $query->withTrashed(),
            'tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
            'module',
            'createdBy',
            'revokedBy',
        ]);

        $entitlementQuery
            ->when($source !== '', fn (Builder $query) => $query->where('source', $source))
            ->when($moduleId !== '', fn (Builder $query) => $query->where('module_id', (int) $moduleId));

        if ($status !== '') {
            $this->applyState($entitlementQuery, $status, $now);
        }

        if ($search !== '') {
            $entitlementQuery->where(function (Builder $matches) use ($search): void {
                $like = '%'.$search.'%';

                $matches
                    ->where('reference', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhereHas('module', function (Builder $moduleQuery) use ($like): void {
                        $moduleQuery->where('key', 'like', $like)
                            ->orWhere('name->en', 'like', $like)
                            ->orWhere('name->ar', 'like', $like);
                    })
                    ->orWhereHas('tenant', function (Builder $tenantQuery) use ($like): void {
                        $tenantQuery->withTrashed()
                            ->where(function (Builder $workspaceMatches) use ($like): void {
                                $workspaceMatches
                                    ->where('slug', 'like', $like)
                                    ->orWhereHas('profile', function (Builder $profileQuery) use ($like): void {
                                        $profileQuery->withoutGlobalScopes()
                                            ->where(function (Builder $profileMatches) use ($like): void {
                                                $profileMatches
                                                    ->where('name->en', 'like', $like)
                                                    ->orWhere('name->ar', 'like', $like)
                                                    ->orWhere('email', 'like', $like)
                                                    ->orWhere('phone', 'like', $like);
                                            });
                                    });
                            });
                    })
                    ->orWhereHas('createdBy', function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    })
                    ->orWhereHas('revokedBy', function (Builder $userQuery) use ($like): void {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $entitlements = $entitlementQuery
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.entitlements.index', [
            'entitlements' => $entitlements,
            'modules' => Module::query()->orderBy('id')->get(['id', 'key', 'name']),
            'search' => $search,
            'activeSource' => $source,
            'activeStatus' => $status,
            'activeModule' => $moduleId,
            'stats' => $stats,
            'stateFor' => fn (TenantModuleEntitlement $entitlement): string => $this->stateFor($entitlement, $now),
        ]);
    }

    private function applyState(
        Builder $query,
        string $state,
        mixed $now,
    ): Builder {
        return match ($state) {
            'active' => $query
                ->where('status', ModuleEntitlementStatus::Active->value)
                ->whereNull('revoked_at')
                ->where('starts_at', '<=', $now)
                ->where(fn (Builder $dates) => $dates->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            'scheduled' => $query
                ->whereNull('revoked_at')
                ->where(fn (Builder $records) => $records
                    ->where('status', ModuleEntitlementStatus::Pending->value)
                    ->orWhere(fn (Builder $future) => $future
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->where('starts_at', '>', $now))),
            'suspended' => $query
                ->where('status', ModuleEntitlementStatus::Suspended->value)
                ->whereNull('revoked_at'),
            'expired' => $query
                ->whereNull('revoked_at')
                ->where(fn (Builder $records) => $records
                    ->where('status', ModuleEntitlementStatus::Expired->value)
                    ->orWhere(fn (Builder $ended) => $ended
                        ->where('status', ModuleEntitlementStatus::Active->value)
                        ->whereNotNull('ends_at')
                        ->where('ends_at', '<=', $now))),
            'revoked' => $query->where(fn (Builder $records) => $records
                ->where('status', ModuleEntitlementStatus::Revoked->value)
                ->orWhereNotNull('revoked_at')),
            default => $query,
        };
    }

    private function stateFor(
        TenantModuleEntitlement $entitlement,
        mixed $now,
    ): string {
        if (
            $entitlement->status === ModuleEntitlementStatus::Revoked->value
            || $entitlement->revoked_at !== null
        ) {
            return 'revoked';
        }

        if ($entitlement->status === ModuleEntitlementStatus::Suspended->value) {
            return 'suspended';
        }

        if (
            $entitlement->status === ModuleEntitlementStatus::Expired->value
            || ($entitlement->ends_at !== null && $entitlement->ends_at->lessThanOrEqualTo($now))
        ) {
            return 'expired';
        }

        if (
            $entitlement->status === ModuleEntitlementStatus::Pending->value
            || $entitlement->starts_at->isFuture()
        ) {
            return 'scheduled';
        }

        return $entitlement->isUsableAt($now) ? 'active' : (string) $entitlement->status;
    }
}
