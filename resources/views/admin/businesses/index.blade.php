@extends('layouts.admin')

@section('title', __('Businesses').' — BookResa')
@section('heading', __('Businesses'))

@section('content')
    @php
        $archivedView = request()->boolean('archived');
        $searchTerm = trim((string) request('search'));
        $searchQuery = $searchTerm !== '' ? ['search' => $searchTerm] : [];
        $platformAdmin = auth()->user()?->platformAdmin;
        $canCreateWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.create') === true;
        $canUpdateWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.update') === true;
        $canDeleteWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.delete') === true;
        $canViewCustomerData = $platformAdmin?->hasPlatformPermission('customers.view') === true;
        $canManageWorkspaceModules = $platformAdmin?->hasPlatformPermission('workspaces.modules') === true;
        $canImpersonateWorkspaces = $platformAdmin?->hasPlatformPermission('workspaces.impersonate') === true;
        $workspaceName = static fn ($business): string => (string) (
            data_get($business->profile?->name, app()->getLocale())
            ?: $business->slug
        );
    @endphp

    <div class="br-businesses-page">
        <section class="br-businesses-hero" aria-labelledby="br-businesses-title">
            <div class="br-businesses-hero__main">
                <span class="br-businesses-hero__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 20.25h16.5M5.25 20.25V7.5l6.75-3.75 6.75 3.75v12.75M8.25 9.75h.01M8.25 13.5h.01M12 9.75h.01M12 13.5h.01M15.75 9.75h.01M15.75 13.5h.01M10.5 20.25v-3.75h3v3.75"/>
                    </svg>
                </span>
                <div class="br-businesses-hero__copy">
                    <p class="br-businesses-eyebrow">{{ __('Platform workspaces') }}</p>
                    <h2 id="br-businesses-title" class="br-businesses-title">{{ __('Business directory') }}</h2>
                    <p class="br-businesses-description">
                        {{ __('Manage businesses, review account status, and open a workspace in a few clicks.') }}
                    </p>
                </div>
            </div>

            <div class="br-businesses-hero__side">
                <div class="br-businesses-total" aria-label="{{ __('Workspaces in this view') }}">
                    <span class="br-businesses-total__number">{{ number_format($businesses->total()) }}</span>
                    <span class="br-businesses-total__label">{{ __('Workspaces in this view') }}</span>
                </div>
                @if ($canCreateWorkspaces)
                    <a href="{{ route('admin.businesses.create') }}" class="br-businesses-primary-action">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                            <path stroke-linecap="round" d="M12 5v14M5 12h14"/>
                        </svg>
                        <span>{{ __('platform.create_workspace') }}</span>
                    </a>
                @endif
            </div>
        </section>

        <section class="br-businesses-toolbar" aria-label="{{ __('Workspace filters') }}">
            <nav class="br-businesses-tabs" aria-label="{{ __('Workspace filters') }}">
                <a href="{{ route('admin.businesses.index', $searchQuery) }}"
                   class="br-businesses-tab {{ $archivedView ? '' : 'is-active' }}"
                   @if (! $archivedView) aria-current="page" @endif>
                    <span class="br-businesses-tab__dot is-active" aria-hidden="true"></span>
                    {{ __('Current workspaces') }}
                </a>
                <a href="{{ route('admin.businesses.index', array_merge($searchQuery, ['archived' => 1])) }}"
                   class="br-businesses-tab {{ $archivedView ? 'is-active' : '' }}"
                   @if ($archivedView) aria-current="page" @endif>
                    <span class="br-businesses-tab__dot is-archived" aria-hidden="true"></span>
                    {{ __('Archived workspaces') }}
                </a>
            </nav>

            <form method="GET" action="{{ route('admin.businesses.index') }}" class="br-businesses-search" role="search">
                @if ($archivedView)
                    <input type="hidden" name="archived" value="1">
                @endif
                <label class="br-businesses-search__field">
                    <span class="sr-only">{{ __('Search by name, slug, or contact email') }}</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8"/>
                        <path stroke-linecap="round" d="m16 16 4.5 4.5"/>
                    </svg>
                    <input type="search"
                           name="search"
                           value="{{ $searchTerm }}"
                           placeholder="{{ __('Search by name, slug, or contact email') }}"
                           autocomplete="off">
                </label>
                <button type="submit" class="br-businesses-search__submit">{{ __('Search') }}</button>
                @if ($searchTerm !== '')
                    <a href="{{ route('admin.businesses.index', $archivedView ? ['archived' => 1] : []) }}"
                       class="br-businesses-search__clear">{{ __('Clear search') }}</a>
                @endif
            </form>
        </section>

        <div class="br-businesses-results-heading">
            <div>
                <h3>{{ $archivedView ? __('Archived workspaces') : __('Current workspaces') }}</h3>
                <p>
                    {{ number_format($businesses->total()) }}
                    {{ __('Workspaces in this view') }}
                    @if ($searchTerm !== '')
                        <span class="br-businesses-results-heading__query">· {{ $searchTerm }}</span>
                    @endif
                </p>
            </div>
            @if ($businesses->hasPages())
                <span class="br-businesses-page-indicator">
                    {{ __('Page') }} {{ number_format($businesses->currentPage()) }}
                    {{ __('of') }} {{ number_format($businesses->lastPage()) }}
                </span>
            @endif
        </div>

        @if ($businesses->isNotEmpty())
            <div class="br-businesses-grid">
                @foreach ($businesses as $business)
                    @php
                        $isArchived = $business->deleted_at !== null;
                        $isActive = $business->status === \App\Domain\Tenant\Enums\TenantStatus::Active;
                        $workspaceOwner = $business->memberships->first()?->user;
                        $canImpersonateOwner = $canImpersonateWorkspaces
                            && $workspaceOwner?->email_verified_at !== null;
                        $statusClass = $isArchived ? 'is-archived' : ($isActive ? 'is-active' : 'is-suspended');
                        $statusLabel = $isArchived ? __('Archived') : ($isActive ? __('Active') : __('Suspended'));
                        $businessTypeName = data_get($business->businessType?->name, app()->getLocale())
                            ?: $business->businessType?->slug
                            ?: __('Business');
                    @endphp

                    <article class="br-businesses-card">
                        <div class="br-businesses-card__header">
                            <span class="br-businesses-card__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 20.25h16.5M5.25 20.25V7.5l6.75-3.75 6.75 3.75v12.75M8.25 9.75h.01M8.25 13.5h.01M12 9.75h.01M12 13.5h.01M15.75 9.75h.01M15.75 13.5h.01"/>
                                </svg>
                            </span>

                            <div class="br-businesses-card__identity">
                                <span class="br-businesses-card__type">{{ $businessTypeName }}</span>
                                <h4>{{ $workspaceName($business) }}</h4>
                                <p class="br-businesses-card__meta">
                                    <span>{{ $business->slug }}</span>
                                    <span class="br-businesses-card__separator" aria-hidden="true">·</span>
                                    <span>{{ $business->profile?->email ?: '—' }}</span>
                                </p>
                            </div>

                            <span class="br-businesses-status {{ $statusClass }}">
                                <span aria-hidden="true"></span>
                                {{ $statusLabel }}
                            </span>
                        </div>

                        <div class="br-businesses-metrics" aria-label="{{ __('Workspace activity') }}">
                            <div class="br-businesses-metric">
                                <span>{{ __('Members') }}</span>
                                <strong>{{ number_format($business->memberships_count) }}</strong>
                            </div>
                            <div class="br-businesses-metric">
                                <span>{{ __('Services') }}</span>
                                <strong>{{ number_format($business->services_count) }}</strong>
                            </div>
                            <div class="br-businesses-metric">
                                <span>{{ __('Staff') }}</span>
                                <strong>{{ number_format($business->staff_profiles_count) }}</strong>
                            </div>
                        </div>

                        <div class="br-businesses-card__actions">
                            @if ($isArchived)
                                @if ($canUpdateWorkspaces)
                                    <form method="POST" action="{{ route('admin.businesses.restore', $business->id) }}" class="br-businesses-restore-form">
                                        @csrf
                                        <button type="submit" class="br-businesses-button br-businesses-button--restore">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12a8.25 8.25 0 1 0 2.42-5.83L3.75 8.5m0-4.75V8.5H8.5"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5v4.75l3 1.75"/>
                                            </svg>
                                            {{ __('Restore') }}
                                        </button>
                                    </form>
                                @endif
                            @else
                                <div class="br-businesses-card__primary-actions">
                                    <a href="{{ route('admin.businesses.show', $business) }}" class="br-businesses-button br-businesses-button--primary">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.75 12s3.25-6 9.25-6 9.25 6 9.25 6-3.25 6-9.25 6-9.25-6-9.25-6Z"/>
                                            <circle cx="12" cy="12" r="2.5"/>
                                        </svg>
                                        {{ __('app.workspace_overview') }}
                                    </a>
                                    @if ($canUpdateWorkspaces)
                                        <a href="{{ route('admin.businesses.edit', $business) }}" class="br-businesses-button br-businesses-button--secondary">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m14.5 5.5 4 4M4 20l4.25-.8L19 8.45a2.12 2.12 0 0 0-3-3L5.25 16.2 4 20Z"/>
                                            </svg>
                                            {{ __('Edit') }}
                                        </a>
                                    @endif
                                </div>

                                @if ($canViewCustomerData || $canManageWorkspaceModules || $canImpersonateOwner || $canUpdateWorkspaces || $canDeleteWorkspaces)
                                <details class="br-businesses-more">
                                    <summary>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <circle cx="5" cy="12" r="1"/>
                                            <circle cx="12" cy="12" r="1"/>
                                            <circle cx="19" cy="12" r="1"/>
                                        </svg>
                                        {{ __('More actions') }}
                                        <svg class="br-businesses-more__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m7 10 5 5 5-5"/>
                                        </svg>
                                    </summary>

                                    <div class="br-businesses-more__items">
                                        @if ($canViewCustomerData)
                                            <a href="{{ route('admin.customers.index', ['tenant_id' => $business->id]) }}">
                                                {{ __('platform.customer_intelligence') }}
                                            </a>
                                        @endif
                                        @if ($canImpersonateOwner)
                                            <form method="POST"
                                                  action="{{ route('admin.businesses.impersonate', [$business, $workspaceOwner]) }}"
                                                  onsubmit="return confirm(@js(__('You will enter this workspace as its primary owner. Continue?')))">
                                                @csrf
                                                <button type="submit">{{ __('app.open_workspace') }}</button>
                                            </form>
                                        @endif
                                        @if ($canManageWorkspaceModules)
                                            <a href="{{ route('admin.businesses.modules.index', $business) }}">
                                                {{ __('Modules') }}
                                            </a>
                                        @endif
                                        @if ($canUpdateWorkspaces)
                                            <form method="POST" action="{{ route('admin.businesses.toggle-status', $business) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="{{ $isActive ? 'is-warning' : 'is-positive' }}">
                                                    {{ $isActive ? __('Suspend') : __('Activate') }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ($canDeleteWorkspaces)
                                            <form method="POST"
                                                  action="{{ route('admin.businesses.destroy', $business) }}"
                                                  onsubmit="return confirm(@js(__('platform.delete_workspace_confirm')))">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="is-danger">{{ __('Archive workspace') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                </details>
                                @endif
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($businesses->hasPages())
                <nav class="br-businesses-pagination" aria-label="{{ __('Pagination') }}">
                    {{ $businesses->onEachSide(1)->links() }}
                </nav>
            @endif
        @else
            <section class="br-businesses-empty">
                <span class="br-businesses-empty__icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                        <circle cx="10.8" cy="10.8" r="6.8"/>
                        <path stroke-linecap="round" d="m16 16 4.5 4.5M8.5 10.8h4.6"/>
                    </svg>
                </span>
                <h3>{{ __('No workspaces match your filters.') }}</h3>
                <p>
                    {{ $archivedView
                        ? __('No archived workspaces are available to restore.')
                        : __('Try another business name, slug, or email address.') }}
                </p>
                @if ($searchTerm !== '')
                    <a href="{{ route('admin.businesses.index', $archivedView ? ['archived' => 1] : []) }}" class="br-businesses-empty__link">
                        {{ __('Clear filters') }}
                    </a>
                @elseif (! $archivedView && $canCreateWorkspaces)
                    <a href="{{ route('admin.businesses.create') }}" class="br-businesses-empty__link">
                        {{ __('platform.create_workspace') }}
                    </a>
                @endif
            </section>
        @endif
    </div>
@endsection
