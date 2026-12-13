## Inter-Warehouse Transfers and stock-unit integrity source and CI update — 2026-12-13

Commit `c0c028c59a5ac8f785e2ed4124feef79fbcced66` completes the transfer review and follow-up inventory integrity fixes. Transfers use an auditable tenant-scoped lifecycle: draft creation does not touch stock, dispatch atomically issues the source, and partial/final destination receipts use the existing stock movement action. In-transit quantities stay separate from physical on-hand. Receipt/dispatch idempotency, draft-only cancellation and tenant-safe references are covered by tests. Transfer summaries and receipt history group values by measurement unit; unlike units are never added into one misleading total. Product units are locked after stock activity or supplier-price, purchase-order-line or transfer-line history exists, while unused products remain editable. CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed: **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed. The transfer migration and screens have **not** been deployed or executed in production. See DOC/41.

## Multiple Warehouses and Locations source and CI update — 2026-12-13

Commit `641f2cae6ed78f6d298d7873b499b59eed0078b4` adds tenant-scoped warehouse management and per-location product balances. Existing `inventory_products.stock_on_hand` remains the combined workspace total; legacy stock is backfilled into each tenant's Main Warehouse, and historical movements/PO receipts are assigned to that location. Receipts, issues and adjustments update both location and aggregate balances transactionally; PO receipts can choose a destination warehouse. GitHub Actions [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) passed: **879 passed, 1 skipped, 5,645 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed. Migration `2026_12_13_000003_create_inventory_warehouse_tables` is not deployed or applied in production. Inter-warehouse transfers are now implemented as a separate source phase; see DOC/41. Formal stock-count sessions and variance approval are the next inventory phase. See DOC/40 for the warehouse schema and backfill.

## Purchase Orders and Partial Receiving source and CI update — 2026-12-13

Commit `cb82dffcbf9e140ed9fda7dc87d631a4355fbd7a` completes the supplier-linked purchase-order workflow in source: Draft, Approved, Partially Received, Received and pre-receipt Cancelled. Partial/final goods receipts are transactional, idempotent, quantity-limited and linked to stock movements created by the existing inventory action. GitHub Actions [run 49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816) passed: **874 passed, 1 skipped, 5,582 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed. Migration `2026_12_13_000002_create_inventory_purchase_order_tables` is not deployed or applied in production. See DOC/39.

## Supplier master data source and CI update — 2026-12-13

Commit `67c3cde0db9db6174ebdcf308e4caa30cf615f8b` adds supplier records, contact management and append-only product purchase-price history. GitHub Actions [run 49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308) passed: **869 passed, 1 skipped, 5,513 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed. The source migration is not deployed or applied in production. Purchase orders and partial receiving remain the next inventory phase. See DOC/38.

# BookResa

**BookResa** is a multi-tenant SaaS booking and business-operations platform for service businesses. Each business operates in an isolated workspace with its own services, staff, schedule, customers, bookings, subscription and permissions.

## Current technical baseline

| Area | Current implementation |
|---|---|
| Backend | Laravel 13, PHP 8.4 |
| UI | Blade + Alpine.js |
| Styling/build | Tailwind CSS 4 + Vite 8 |
| Database | MySQL 8.x / InnoDB |
| Authentication | Laravel Fortify |
| Tenant isolation | Shared database, tenant context and tenant-scoped models |
| Workspace RBAC | Spatie Permission Teams |
| Platform operations | Dedicated Platform Admin control plane |
| Audit | Spatie Activitylog |
| Payments | Provider-neutral Payment Core with Kashier adapter |
| Tests | Pest 5, Larastan/PHPStan, Pint |

BookResa is a **modular monolith**. Blade is the primary renderer; this repository is not a React/Vue SPA.

## Product capabilities

- Business onboarding, business types, workspace profiles and configurable modules.
- Multiple workspace members with Owner, Manager, Receptionist and Staff permissions.
- Service and staff management, business hours, breaks, holidays, special hours and staff availability.
- Public booking pages, availability checks, booking confirmation, rescheduling and booking management.
- Customer records, customer history, booking calendar and reports.
- Industry-based mandatory base subscriptions, industry-essential modules, optional add-ons, 14-day onboarding trial, consolidated billing and a separate unique-customer usage metric.
- Cash-at-business and centralized online booking-payment choices.
- Kashier hosted checkout, signed return/webhook handling, server verification, idempotency, refunds and eligible payment retry/expiry handling.
- Monthly booking-commission allocation and online-payment reconciliation.
- Separate workspace cash collection/refund records and cash-commission receivables/remittance ledger.
- Platform Admin workspace controls, finance, users, security, support, broadcasts, audit and health screens.
- Arabic/English UI, RTL/LTR handling, light/dark theme support and public SEO metadata.
- Public About, Features, Pricing, Solutions and Contact pages. The source pricing route no longer exposes legacy Plan cards and remains noindex until an approved industry catalog is published; the final public onboarding/hosted-checkout journey is still pending. Contact messages are validated and sent to the configured support inbox.

A feature being present in source code does not prove it is deployed or enabled in production. See the implementation and release documents below.

## Local development

The primary local environment is **Windows + Laravel Herd + PHP 8.4 + MySQL**. Docker and WSL are not required.

1. Clone the repository into your Herd projects directory, for example C:\Herd\bookresa.
2. Install PHP dependencies: **composer install**.
3. Create the local environment file if it does not exist: **Copy-Item .env.example .env**.
4. Configure the local MySQL database and required values in .env, then run **php artisan key:generate**.
5. Run migrations and seeders against your **local development database only**: **php artisan migrate --seed**.
6. Install frontend dependencies and build assets: **npm ci** then **npm run build**.

With Laravel Herd, use the local domain configured by Herd. The recommended project domain is bookresa.test.

Do not copy production secrets into source control or commit .env.

## Useful commands

- **composer test** — run the test suite through Artisan.
- **php artisan test --compact** — run the Pest feature/unit suite.
- **vendor/bin/phpstan analyse --memory-limit=2G** — run static analysis.
- **vendor/bin/pint --test** — check PHP formatting. CI currently checks changed PHP files; that is not a claim that every historical file has been reformatted.
- **npm audit --audit-level=high** — audit the npm dependency tree.
- **npm run build** — create production frontend assets.

Do not run local seeders or destructive test commands against a production database.

## Demo workspace

The public demo is a read-only showcase, not a claim that every registered module is complete. The current source has a curated dataset for booking, customers, services, staff, calendar, notifications, simulated payment attempts and inventory. Invoices and branches remain excluded from the demo until their workspace workflows are complete. The curated showcase data was enriched on production after deploying checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; authenticated screen-by-screen acceptance remains open. See [DOC/34](DOC/34-DEMO-WORKSPACE-SHOWCASE.md).

## Architecture and documentation

The detailed documentation is in [DOC/README.md](DOC/README.md). Start with:

- [DOC/00-PROJECT-SPECIFICATION.md](DOC/00-PROJECT-SPECIFICATION.md) — intended product and technical specification.
- [DOC/02-ARCHITECTURE.md](DOC/02-ARCHITECTURE.md) — application architecture and domain boundaries.
- [DOC/03-DATABASE-ERD.md](DOC/03-DATABASE-ERD.md) — database model and tenant relationships.
- [DOC/04-TENANCY-RBAC.md](DOC/04-TENANCY-RBAC.md) — tenant context and workspace authorization.
- [DOC/06-PAYMENTS.md](DOC/06-PAYMENTS.md) — booking/subscription payment behavior and provider integration.
- [DOC/07-SUBSCRIPTIONS-USAGE-BILLING.md](DOC/07-SUBSCRIPTIONS-USAGE-BILLING.md) — subscriptions, usage and commission separation.
- [DOC/20-SUPER-ADMIN-CONTROL.md](DOC/20-SUPER-ADMIN-CONTROL.md) — platform administration and security.
- [DOC/21-BOOKING-COMMISSION-AUDIT-AND-IMPLEMENTATION-PLAN.md](DOC/21-BOOKING-COMMISSION-AUDIT-AND-IMPLEMENTATION-PLAN.md) — booking commission and cash-ledger implementation.
- [DOC/15-IMPLEMENTATION-CHECKLIST.md](DOC/15-IMPLEMENTATION-CHECKLIST.md) — implemented code scope and outstanding tasks.
- [DOC/17-PRODUCTION-READINESS.md](DOC/17-PRODUCTION-READINESS.md) — operational and production release gates.
- [DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md](DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md) — ordered remaining-work backlog, verified production baseline, execution phases and acceptance criteria.
- [DOC/34-DEMO-WORKSPACE-SHOWCASE.md](DOC/34-DEMO-WORKSPACE-SHOWCASE.md) — public Demo data scope, safe enrichment command, read-only behavior and production rollout.
- [DOC/35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md](DOC/35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md) — approved industry-based packaging, named Smart Bundle requirements, customer journey, Egypt launch strategy and commercial release gates.
- [DOC/36-INDUSTRY-CAPABILITY-COVERAGE-AND-MODULE-ROADMAP.md](DOC/36-INDUSTRY-CAPABILITY-COVERAGE-AND-MODULE-ROADMAP.md) — all 18 source-registered industries, the 10 current module keys, specialist workflow gaps and phased module roadmap.
- [DOC/37-INVENTORY-WORKSPACE-REBUILD.md](DOC/37-INVENTORY-WORKSPACE-REBUILD.md) — separate Inventory pages, permissions, movement ledger safeguards and remaining warehouse/procurement roadmap.
- [DOC/38-INVENTORY-SUPPLIER-MASTER-DATA.md](DOC/38-INVENTORY-SUPPLIER-MASTER-DATA.md) — supplier directory, supplier contacts, tenant isolation and dated product purchase-price history.
- [DOC/39-INVENTORY-PURCHASE-ORDERS-AND-PARTIAL-RECEIVING.md](DOC/39-INVENTORY-PURCHASE-ORDERS-AND-PARTIAL-RECEIVING.md) — supplier-linked purchase orders, partial receipts and immutable stock movement linkage.
- [DOC/40-INVENTORY-MULTIPLE-WAREHOUSES-AND-LOCATIONS.md](DOC/40-INVENTORY-MULTIPLE-WAREHOUSES-AND-LOCATIONS.md) — multi-warehouse balances, default location, historical stock backfill and receiving destination.

**Documentation rule:** product requirements describe intended behavior; DOC/15 tracks code implementation; DOC/17 tracks production verification. An old requirement or a green CI run is not evidence of a production deployment.

## Latest source CI and production checkpoint — 2026-12-12

### Latest application source and CI
The latest application source commit is `68e7aa389fc9a5d905d0f41a22cff337b807d186` on `main`. GitHub Actions [run 49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed:

- **861 passed**
- **1 skipped**
- **5,408 assertions**
- PHPStan, PHP syntax scan, changed-file Pint, npm audit (**0 vulnerabilities**) and Vite production build passed; the Vite asset artifact was uploaded.

The source includes the 18-industry registry and the Inventory page-separation refactor. These are source/CI verified but are not part of the latest verified production checkout. The production checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. Documentation CI for the previous index checkpoint passed [run 49033689283](https://github.com/mazensabry2712/bookresa/actions/runs/49033689283); this documentation refresh records the exact inventory source and acceptance boundary.

### Latest verified production
The latest verified production checkout is `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, matching remote `origin/main` at verification. The preceding application release applied nine migrations and brought migration-history rows to 101; no migration was run for Demo enrichment. Core data spot checks from that release remained at 14 users, 7 tenants and 14 bookings. For Demo rollout, caches were rebuilt and `https://bookresa.com/` returned HTTP 200.

The pre-deploy database backup is `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz`; its gzip integrity test passed and SHA-256 is `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`. A separate restore drill is still outstanding.

**Demo rollout:** production enrichment is complete on checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. The command added labelled showcase data without migrations or resetting existing records; authenticated visual/permission acceptance remains open. See DOC/34.

The production checkpoint does not claim authenticated full-workspace E2E, real Kashier sandbox transactions/refunds, live catalog price publication, WhatsApp activation, verified scheduler/worker cadence or database/private-file restoration.

See [DOC/33](DOC/33-2026-12-12-PRODUCTION-RELEASE-CHECKPOINT.md) for the exact production deployment record; [DOC/34](DOC/34-DEMO-WORKSPACE-SHOWCASE.md) for the Demo rollout; [DOC/17](DOC/17-PRODUCTION-READINESS.md) for production gates; and [DOC/29](DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md) for the ordered work plan.

## Demo workspace showcase — source and CI update (2026-12-12)

The latest source commit `b5b4379e6875628a37f8899a22b8f605629469ff` adds an additive, repeatable showcase enrichment for the reserved `bookresa-demo-salon` workspace. CI [run 48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: **859 passed, 1 skipped, 5,387 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities), Vite build and artifact upload passed.

The production `bookresa-demo-salon` workspace has been enriched successfully using the idempotent `php artisan bookresa:demo-enrich --no-interaction` command. The command adds labelled samples only; it does not create migrations, call Kashier, send customer mail or reset/delete existing demo records. The intended sample set is 8 customers and 18 bookings; pre-existing non-showcase records were preserved. See DOC/34.

The curated showcase has 8 services, 2 existing staff, 8 customers, 18 bookings, 6 inventory products, 12 stock movements, 3 simulated non-paid payment attempts, 4 sample cash-ledger movements and 3 in-app demo notifications. It enables the six core modules plus Payments and Inventory; it deliberately disables Invoices and Branches because those workspace workflows should not be advertised as complete until implemented.

See [DOC/34 — Demo Workspace Showcase](DOC/34-DEMO-WORKSPACE-SHOWCASE.md) for data scope, safeguards, deployment command and acceptance checks.

## Repository workflow

The maintenance workflow for this project is direct-to-main. Do not create feature branches or Pull Requests for this work. Preserve the existing main history; do not use reset or force-push as a shortcut.

## Production safety

Before deploying: identify the exact target checkout and PHP 8.4 CLI, review the commit and migrations, make and verify a database backup, confirm storage/environment requirements, and plan rollback. Never run migrations, seeders, or payment actions against production merely to test whether the application works.

A green CI run is repository evidence only. It is not a live payment test, a database restore drill, a WhatsApp activation result or proof that every production workflow is healthy.
