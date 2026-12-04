@extends('layouts.admin')

@section('title', __('Users').' — BookResa')
@section('heading', __('Users'))

@section('content')
    @php
        $filterOptions = [
            'all' => ['label' => __('All users'), 'count' => $stats['total']],
            'admins' => ['label' => __('Platform admins'), 'count' => $stats['platform_admins']],
            'unverified' => ['label' => __('Unverified'), 'count' => $stats['unverified']],
            'members' => ['label' => __('With workspaces'), 'count' => $stats['workspace_members']],
        ];
    @endphp

    <div class="br-users-page">
        <header class="br-users-hero">
            <div class="br-users-hero__main">
                <div class="br-users-hero__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-1.7a4.3 4.3 0 0 0-4.3-4.3H6.3A4.3 4.3 0 0 0 2 19.3V21m16-13.5a4 4 0 0 1 0 7.8M22 21v-1.7a4.3 4.3 0 0 0-3.2-4.15M14 7.5a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/>
                    </svg>
                </div>
                <div class="br-users-hero__copy">
                    <p class="br-users-eyebrow">{{ __('Platform control') }} / {{ __('User directory') }}</p>
                    <h2 class="br-users-title">{{ __('Users') }}</h2>
                    <p class="br-users-description">{{ __('Review accounts, verification, workspace memberships and platform access from one place.') }}</p>
                </div>
            </div>
            <div class="br-users-hero__total">
                <span>{{ __('Registered users') }}</span>
                <strong>{{ number_format($stats['total']) }}</strong>
                <small>{{ __('Across the platform') }}</small>
            </div>
        </header>

        <section class="br-users-stats" aria-label="{{ __('User account overview') }}">
            <article class="br-users-stat br-users-stat--indigo">
                <span class="br-users-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-1.7a4.3 4.3 0 0 0-4.3-4.3H6.3A4.3 4.3 0 0 0 2 19.3V21m16-13.5a4 4 0 0 1 0 7.8M14 7.5a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/></svg>
                </span>
                <div><strong>{{ number_format($stats['total']) }}</strong><span>{{ __('Registered users') }}</span></div>
            </article>
            <article class="br-users-stat br-users-stat--green">
                <span class="br-users-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4.2 4.2L19 6.5"/><circle cx="12" cy="12" r="9"/></svg>
                </span>
                <div><strong>{{ number_format($stats['verified']) }}</strong><span>{{ __('Verified accounts') }}</span></div>
            </article>
            <article class="br-users-stat br-users-stat--violet">
                <span class="br-users-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.1c0 4.6 3.1 7.8 7.5 9.9 4.4-2.1 7.5-5.3 7.5-9.9V6L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/></svg>
                </span>
                <div><strong>{{ number_format($stats['platform_admins']) }}</strong><span>{{ __('Active platform admins') }}</span></div>
            </article>
            <article class="br-users-stat br-users-stat--amber">
                <span class="br-users-stat__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="4" width="18" height="16" rx="3"/><path stroke-linecap="round" stroke-linejoin="round" d="M8 9h8M8 13h5m-7 7v-2"/></svg>
                </span>
                <div><strong>{{ number_format($stats['workspace_members']) }}</strong><span>{{ __('Users with active workspaces') }}</span></div>
            </article>
        </section>

        <section class="br-users-toolbar" aria-label="{{ __('Search and filter users') }}">
            <nav class="br-users-filters" aria-label="{{ __('Filter users') }}">
                @foreach ($filterOptions as $filterKey => $option)
                    @php
                        $filterParams = request()->only('search');
                        if ($filterKey !== 'all') {
                            $filterParams['filter'] = $filterKey;
                        }
                    @endphp
                    <a href="{{ route('admin.users.index', $filterParams) }}"
                       class="br-users-filter {{ $activeFilter === $filterKey ? 'is-active' : '' }}"
                       @if ($activeFilter === $filterKey) aria-current="page" @endif>
                        <span>{{ $option['label'] }}</span>
                        <span class="br-users-filter__count">{{ number_format($option['count']) }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('admin.users.index') }}" class="br-users-search" role="search">
                @if ($activeFilter !== 'all')
                    <input type="hidden" name="filter" value="{{ $activeFilter }}">
                @endif
                <label class="br-users-search__field">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 5 5"/></svg>
                    <span class="sr-only">{{ __('Search users by name or email') }}</span>
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('Search users by name or email') }}" autocomplete="off">
                </label>
                <button type="submit" class="br-users-search__submit">{{ __('Search') }}</button>
                @if (request()->filled('search'))
                    <a href="{{ route('admin.users.index', $activeFilter !== 'all' ? ['filter' => $activeFilter] : []) }}" class="br-users-search__clear">{{ __('Clear search') }}</a>
                @endif
            </form>
        </section>

        <div class="br-users-results-heading">
            <div>
                <h3>{{ $filterOptions[$activeFilter]['label'] }}</h3>
                <p>{{ number_format($users->total()) }} {{ __('accounts in this view') }}
                    @if (request()->filled('search'))
                        <span class="br-users-results-query">· {{ __('Matching') }} “{{ request('search') }}”</span>
                    @endif
                </p>
            </div>
            <span class="br-users-page-count">{{ __('Page') }} {{ $users->currentPage() }} / {{ max(1, $users->lastPage()) }}</span>
        </div>

        @forelse ($users as $user)
            <article class="br-users-card">
                <div class="br-users-card__top">
                    <div class="br-users-identity">
                        <span class="br-users-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($user->name), 0, 1)) }}</span>
                        <div class="br-users-identity__copy">
                            <a href="{{ route('admin.users.show', $user) }}" class="br-users-name">{{ $user->name }}</a>
                            <span class="br-users-email">{{ $user->email }}</span>
                            <span class="br-users-joined">{{ __('Joined') }} {{ $user->created_at?->format('M j, Y') ?? '—' }}</span>
                        </div>
                    </div>
                    <div class="br-users-badges">
                        @if ($user->email_verified_at)
                            <span class="br-users-badge is-verified"><span aria-hidden="true"></span>{{ __('Verified') }}</span>
                        @else
                            <span class="br-users-badge is-unverified"><span aria-hidden="true"></span>{{ __('Unverified') }}</span>
                        @endif

                        @if ($user->platformAdmin?->is_active)
                            <span class="br-users-badge is-admin">{{ __('Platform admin') }}</span>
                        @elseif ($user->platformAdmin)
                            <span class="br-users-badge is-inactive">{{ __('Admin access disabled') }}</span>
                        @else
                            <span class="br-users-badge is-regular">{{ __('Regular account') }}</span>
                        @endif
                    </div>
                </div>

                <div class="br-users-metrics">
                    <div class="br-users-metric">
                        <strong>{{ number_format($user->active_memberships_count) }}</strong>
                        <span>{{ __('Active workspaces') }}</span>
                    </div>
                    <div class="br-users-metric">
                        <strong>{{ number_format($user->tenantMemberships->count()) }}</strong>
                        <span>{{ __('Total memberships') }}</span>
                    </div>
                    <div class="br-users-metric">
                        <strong>{{ $user->platformAdmin?->roleLabel() ?? __('Standard user') }}</strong>
                        <span>{{ __('Platform role') }}</span>
                    </div>
                </div>

                <section class="br-users-memberships" aria-label="{{ __('Workspace memberships') }}">
                    <div class="br-users-section-heading">
                        <h4>{{ __('Workspace memberships') }}</h4>
                        <span>{{ number_format($user->tenantMemberships->count()) }}</span>
                    </div>

                    @forelse ($user->tenantMemberships as $membership)
                        @php
                            $businessName = data_get($membership->tenant?->profile?->name, app()->getLocale())
                                ?? data_get($membership->tenant?->profile?->name, 'en')
                                ?? $membership->tenant?->slug
                                ?? '—';
                        @endphp
                        <div class="br-users-membership">
                            <div class="br-users-membership__identity">
                                <span class="br-users-membership__mark" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="3" width="18" height="18" rx="3"/><path stroke-linecap="round" d="M8 8h8M8 12h8M8 16h4"/></svg>
                                </span>
                                <div class="br-users-membership__copy">
                                    <strong>{{ $businessName }}</strong>
                                    <span>
                                        @if ($membership->is_primary)
                                            {{ __('Owner') }} ·
                                        @endif
                                        {{ $membership->status->value === 'active' ? __('Active') : __('Suspended') }}
                                    </span>
                                </div>
                            </div>

                            <div class="br-users-membership__actions">
                                <span class="br-users-membership-status {{ $membership->status->value === 'active' ? 'is-active' : 'is-suspended' }}">
                                    {{ $membership->status->value === 'active' ? __('Active') : __('Suspended') }}
                                </span>

                                @if ($membership->is_primary && $membership->status->value === 'active')
                                    <span class="br-users-protected">{{ __('Protected owner') }}</span>
                                @elseif ($canManageUsers)
                                    <form method="POST" action="{{ route('admin.users.membership-toggle', $membership) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="br-users-membership-toggle {{ $membership->status->value === 'active' ? 'is-warning' : 'is-positive' }}">
                                            {{ $membership->status->value === 'active' ? __('Suspend') : __('Activate') }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="br-users-no-memberships">{{ __('No workspace memberships.') }}</p>
                    @endforelse
                </section>

                <footer class="br-users-card__actions">
                    <a href="{{ route('admin.users.show', $user) }}" class="br-users-action br-users-action--primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14"/></svg>
                        {{ __('Manage account') }}
                    </a>

                    @if ($canManagePlatformAdmins)
                        @if ($user->platformAdmin?->is_active && (int) $user->getKey() === (int) auth()->id())
                            <span class="br-users-action-note">{{ __('Your own platform admin access is protected') }}</span>
                        @elseif (! $user->platformAdmin?->is_active && ! $user->email_verified_at)
                            <span class="br-users-action-note">{{ __('Verify email before granting platform access') }}</span>
                        @else
                            <form method="POST" action="{{ route('admin.users.platform-admin-toggle', $user) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="br-users-action br-users-action--secondary {{ $user->platformAdmin?->is_active ? 'is-danger' : 'is-positive' }}">
                                    {{ $user->platformAdmin?->is_active ? __('Disable platform access') : __('Grant platform access') }}
                                </button>
                            </form>
                        @endif
                    @endif
                </footer>
            </article>
        @empty
            <section class="br-users-empty">
                <span class="br-users-empty__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="10.8" cy="10.8" r="6.8"/><path stroke-linecap="round" d="m16 16 5 5"/></svg>
                </span>
                <h3>{{ __('No users found.') }}</h3>
                <p>{{ __('No users match this search or filter.') }}</p>
                @if (request()->filled('search') || $activeFilter !== 'all')
                    <a href="{{ route('admin.users.index') }}" class="br-users-empty__link">{{ __('Clear filters') }}</a>
                @endif
            </section>
        @endforelse

        @if ($users->hasPages())
            <div class="br-users-pagination">{{ $users->onEachSide(1)->links() }}</div>
        @endif
    </div>
@endsection
