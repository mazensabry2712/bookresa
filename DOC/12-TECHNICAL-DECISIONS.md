# BookResa — Technical Decisions

## ADR-001 Modular Monolith
Chosen for fast delivery, simple deployment and strong internal boundaries.

## ADR-002 Shared database tenancy
One MySQL database with tenant_id on tenant-owned records for MVP.

## ADR-003 Blade-first
Chosen for low client-side overhead, SSR/SEO and a strong fit for dashboards and booking pages.

## ADR-004 Provider-neutral Payment Core
Kashier is the first provider. Vendor-specific code stays under Infrastructure/Payments.

## ADR-005 No Cashier for MVP
BookResa has custom unique-customer usage billing and two payment contexts. Provider-specific subscription coupling is avoided.

## ADR-006 Shared-database tenancy with Spatie Multitenancy
The application uses one shared MySQL database and tenant-owned rows with tenant_id. Spatie Laravel Multitenancy manages the current tenant lifecycle/context; application middleware and the BelongsToTenant concern enforce tenant resolution, query scoping and write/delete ownership. Spatie Permission Teams use the tenant ID for workspace roles. This is not database-per-tenant tenancy.

## ADR-007 No SPA for MVP
No React/Vue/Inertia/Livewire stack. Use Blade + Alpine.

## ADR-008 Laravel localization
No translation package is needed for ar/en UI.

## ADR-009 Focused SEO
Application owns metadata; sitemap may use a focused package.

## ADR-010 Core billing owned by BookResa
Customer counting, pricing, usage and subscription rules live in the application domain.

## ADR-011 Redis-ready
Redis is a production acceleration layer, not an unnecessary local prerequisite.

## ADR-012 Minor-unit money
Financial amounts are stored as integer minor units.

## ADR-013 Pricing snapshots
Historical billing preserves its original calculation inputs.

## ADR-014 Business type is configuration
Business types provide defaults/recommendations and never create separate application implementations.

## Explicit MVP non-goals
Microservices, distributed event bus, Kubernetes, GraphQL, multiple frontend frameworks, per-business code forks and provider-specific domain coupling.

## ADR-2026-12-06 — Module entitlement foundation

**Status:** Accepted and implemented in release `222762a002aa5902254d2c9a99eeb76b36a50f3c`.

### Context
BookResa needs optional workspace modules that can be included in a base plan, activated free, purchased as add-ons, or restricted to platform-granted access. Availability may also depend on the workspace business type.

### Decision
- Keep one modular monolith; business types configure defaults and module eligibility rather than selecting separate applications.
- Store module pricing mode on the global module catalog.
- Store dated, currency-specific prices in `module_prices`, with amounts in minor units.
- Store supported module/business-type pairs in `module_business_types`.
- Store tenant access source, status, time window, financial snapshot and audit references in `tenant_module_entitlements`.
- Route optional-module authorization through `ModuleEntitlementService` while preserving existing core/demo/subscription behavior.
- Require the tenant module enabled flag in addition to the relevant entitlement or plan snapshot.
- Allow reason-required administrative grants and recorded revocation.
- Default existing module rows to `included_only` to preserve plan-gated behavior.

### Consequences
- The foundation can represent Included Only, Free, Paid and Admin Only access.
- Existing optional modules are not silently reclassified as paid.
- The schema does not provide a module store, price editor, payment payable, checkout, webhook activation or recurring lifecycle.
- Business-type mappings and prices must be deliberately configured before those features become operational.

### Follow-up decisions still required
- Launch billing periods and alignment with the existing plan billing-period enum.
- Grace-period and access policy after failed renewal.
- Refund/chargeback, cancellation-at-period-end and proration behavior.
- Dependency/bundle rules and whether dependencies are auto-enabled.
- Price-change notice and renewal grandfathering policy.
- Financial ledger and reporting separation for add-on receipts/refunds.
