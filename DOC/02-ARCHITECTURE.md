# BookResa — System Architecture

## Architecture style
Use a Modular Monolith. Keep clear module boundaries without premature microservices.

## Runtime stack
- Laravel 13
- PHP 8.4
- MySQL 8.x
- Blade
- Alpine.js
- Tailwind CSS
- Vite
- Redis-ready cache/queue/lock layer
- OPcache in production

## Request flow
Browser → Blade/Alpine → HTTP layer → Application services/use-cases → Domain modules → Infrastructure adapters → MySQL/Redis/storage/external providers.

## Domain modules
Identity, Tenant, Business, Module, Service, Staff, Customer, Availability, Booking, Subscription, Billing, Payment, Notification and SEO.

## Core services
- TenantResolver: resolves the current tenant from authenticated membership/context.
- BookingService: coordinates booking creation and lifecycle.
- AvailabilityService: calculates available slots.
- CustomerUsageService: counts unique customers and calculates usage.
- SubscriptionService: manages subscription lifecycle.
- PaymentService: provider-neutral payment orchestration.

## Tenancy
MVP uses one MySQL database with tenant_id on tenant-owned records. Isolation is enforced in middleware/context, queries/scopes, policies, services, constraints and tests. Frontend tenant_id is never authorization proof.

## Frontend
Blade is the primary renderer. Alpine.js handles local interactions only. Do not introduce React, Vue, Livewire or Inertia for the MVP.

## Performance
Targeted queries, proper composite indexes, eager loading, pagination, smart caching, asynchronous queues, Redis in production and OPcache.

## Packages
The current Composer runtime dependencies include:
- laravel/fortify — authentication and two-factor flows
- spatie/laravel-permission — workspace Permission Teams and role checks
- spatie/laravel-activitylog — audit history
- spatie/laravel-multitenancy — current tenant lifecycle/context

Development dependencies include Pest, Pest's Laravel plugin, Larastan, Laravel Pint and Laravel Boost. See composer.json for exact versions and composer.lock for resolved versions.

The current npm build uses Tailwind CSS 4, Vite 8 and the Laravel Vite plugin. Alpine is used for small browser interactions; do not introduce a second frontend framework without an explicit architectural decision.

Avoid documenting packages that are not present in composer.json or package.json.

## API readiness
MVP is Blade-first. Add versioned APIs and Sanctum when mobile/third-party API work actually starts.

## Timezone policy

- Application infrastructure defaults to UTC.
- Each tenant's BusinessProfile owns the business timezone.
- Business hours, breaks, holidays, staff availability and public booking times are interpreted in the tenant timezone.
- Booking timestamps are persisted as UTC instants.
- Public availability accepts a calendar date and returns local times for the tenant timezone.
- Payment expiry and payment timestamps are handled in UTC; UI presentation may convert to the tenant timezone.
- A tenant timezone must be a valid IANA timezone.

## Modular workspace entitlement boundary — 2026-12-06

The module domain now contains:
- `Module`: globally registered catalog entry and current active/core metadata;
- `ModulePrice`: currency/period/amount and effective date window;
- `TenantModuleEntitlement`: tenant-scoped access record, source, status, time window, price snapshot and audit references;
- `ModuleEntitlementService`: eligibility, access, free activation, administrative grant and revocation;
- `TenantModuleAccess`: integration with existing core/demo/subscription and optional-module access rules.

The entitlement service is an authorization/domain service, not a checkout system. It does not create a Kashier payment, renew a paid add-on, process refunds or run an expiry scheduler.

Business-specific functionality must remain modular-monolith bounded contexts. Reuse customer, staff, service, booking, payment, stock and resource primitives where appropriate; vertical modules should add focused workflows and permissions instead of duplicating core entities.

The full access decision, schema contract, current registration status for eighteen business types, proposed master catalog and commercial roadmap are documented in DOC/23.
