<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\Models\PlatformAdmin;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\TenantMembership;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PlatformUserController
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $activeFilter = (string) $request->query('filter', 'all');

        if (! in_array($activeFilter, ['all', 'admins', 'unverified', 'members'], true)) {
            $activeFilter = 'all';
        }

        $usersQuery = User::query()
            ->with([
                'platformAdmin',
                'tenantMemberships.tenant.businessType',
                'tenantMemberships.tenant.profile' => fn ($query) => $query->withoutGlobalScopes(),
            ])
            ->withCount([
                'tenantMemberships as active_memberships_count' => fn ($query) => $query->where('status', MembershipStatus::Active),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($nested) use ($search): void {
                    $nested
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->when($activeFilter === 'admins', fn ($query) => $query->whereHas(
                'platformAdmin',
                fn ($adminQuery) => $adminQuery->where('is_active', true),
            ))
            ->when($activeFilter === 'unverified', fn ($query) => $query->whereNull('email_verified_at'))
            ->when($activeFilter === 'members', fn ($query) => $query->whereHas(
                'tenantMemberships',
                fn ($membershipQuery) => $membershipQuery->where('status', MembershipStatus::Active),
            ))
            ->orderByDesc('id');

        $users = $usersQuery->paginate(20)->withQueryString();

        $stats = [
            'total' => User::query()->count(),
            'verified' => User::query()->whereNotNull('email_verified_at')->count(),
            'unverified' => User::query()->whereNull('email_verified_at')->count(),
            'platform_admins' => PlatformAdmin::query()->where('is_active', true)->count(),
            'workspace_members' => TenantMembership::query()
                ->where('status', MembershipStatus::Active)
                ->distinct()
                ->count('user_id'),
        ];

        $platformAdmin = $request->user()?->platformAdmin;
        $canManageUsers = $platformAdmin instanceof PlatformAdmin
            && $platformAdmin->hasPlatformPermission('users.manage');
        $canManagePlatformAdmins = $platformAdmin instanceof PlatformAdmin
            && $platformAdmin->role === 'super_admin'
            && $platformAdmin->hasPlatformPermission('security.manage');

        return view('admin.users.index', [
            'users' => $users,
            'stats' => $stats,
            'activeFilter' => $activeFilter,
            'canManageUsers' => $canManageUsers,
            'canManagePlatformAdmins' => $canManagePlatformAdmins,
        ]);
    }

    public function toggleMembership(TenantMembership $membership): RedirectResponse
    {
        if (
            $membership->is_primary
            && $membership->status === MembershipStatus::Active
        ) {
            return back()->withErrors([
                'membership' => __('The workspace owner cannot be suspended. Promote another member first.'),
            ]);
        }

        $next = $membership->status === MembershipStatus::Active
            ? MembershipStatus::Suspended
            : MembershipStatus::Active;

        $membership->forceFill(['status' => $next])->save();

        app(AuditLogger::class)->log(
            $next === MembershipStatus::Suspended
                ? 'platform.membership_suspended'
                : 'platform.membership_activated',
            $membership,
            [
                'membership_id' => (int) $membership->getKey(),
                'tenant_id' => (int) $membership->tenant_id,
                'user_id' => (int) $membership->user_id,
                'status' => $next->value,
            ],
        );

        return back()->with(
            'status',
            $next === MembershipStatus::Suspended
                ? __('User membership suspended successfully.')
                : __('User membership activated successfully.'),
        );
    }

    public function togglePlatformAdmin(User $user): RedirectResponse
    {
        abort_unless(auth()->user()?->platformAdmin?->role === 'super_admin', 403);
        $platformAdmin = PlatformAdmin::query()
            ->where('user_id', $user->getKey())
            ->first();

        if ($platformAdmin?->is_active) {
            if ((int) $user->getKey() === (int) auth()->id()) {
                return back()->withErrors([
                    'user' => __('You cannot deactivate your own platform admin access.'),
                ]);
            }

            if (PlatformAdmin::query()->where('is_active', true)->count() <= 1) {
                return back()->withErrors([
                    'user' => __('At least one active platform administrator is required.'),
                ]);
            }

            $platformAdmin->forceFill(['is_active' => false])->save();

            app(AuditLogger::class)->log(
                'platform.admin_deactivated',
                $platformAdmin,
                ['user_id' => (int) $user->getKey()],
            );

            return back()->with('status', __('Platform admin access deactivated successfully.'));
        }

        if ($user->email_verified_at === null) {
            return back()->withErrors([
                'user' => __('A verified email is required before granting platform administrator access.'),
            ]);
        }

        $platformAdmin ??= new PlatformAdmin(['user_id' => $user->getKey()]);
        $platformAdmin->forceFill(['is_active' => true])->save();

        app(AuditLogger::class)->log(
            'platform.admin_activated',
            $platformAdmin,
            ['user_id' => (int) $user->getKey()],
        );

        return back()->with('status', __('Platform admin access activated successfully.'));
    }
}
