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

**Documentation rule:** product requirements describe intended behavior; DOC/15 tracks code implementation; DOC/17 tracks production verification. An old requirement or a green CI run is not evidence of a production deployment.

## Latest source CI and production checkpoint — 2026-12-09

### Source baseline
The latest application-code baseline verified by CI is `cc7c4bc609ac5553d565001cb3f640cfe871917d`. GitHub Actions [3639](https://github.com/mazensabry2712/bookresa/actions/runs/48232175323) passed:

- **858 passed**
- **1 skipped**
- **5,340 assertions**
- PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed.

The commercial source includes versioned industry Catalog Studio drafts plus separate platform-wide Global Module Pricing Governance. Both global module pricing and industry-scoped catalogs now have controlled transactional publication and append-only publication history. Industry publication rechecks source/financial impact and projects the four industry pricing sections atomically; rollback-as-new-version is still open for industry catalogs. Global module pricing also has rollback-as-new-version. Public onboarding/hosted checkout, real approved prices, Finance/legal acceptance and Kashier E2E remain open.

### Production evidence — last verified 2026-12-08
The latest verified production checkout at the read-only audit was `59a43cc95fdc9e421a4a485904842283d6b8d8a8`; the deployed application release was `e30e21dc35ad14fc181cf208565b6efe34067ab6`. The Customer Portal demo journey `BR-277993` passed its recorded production E2E checks.

The 2026-12-08 production audit covered the 77 migration files then present and found all Ran, with 43 expected tables present. **The 2026-12-09 commercial-governance source has not been confirmed deployed or re-audited against production migrations.** Do not treat the latest source commit or green CI as a production release.

The 16 old default-queue jobs remained isolated. Queue/scheduler monitoring, database and private-file restore drills, Kashier sandbox E2E, WhatsApp Meta activation, wider browser/accessibility/load QA, approved prices, Finance/legal approval and commercial launch remain open.

Read [DOC/README.md](DOC/README.md) for the complete document map, [DOC/15](DOC/15-IMPLEMENTATION-CHECKLIST.md) for code status, [DOC/17](DOC/17-PRODUCTION-READINESS.md) for production evidence and gates, [DOC/29](DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md) for the ordered execution plan, and [DOC/32](DOC/32-PRODUCT-DELIVERY-LEDGER-AND-DOCUMENTATION-GOVERNANCE.md) for consolidated product status and documentation rules.

## Repository workflow

The maintenance workflow for this project is direct-to-main. Do not create feature branches or Pull Requests for this work. Preserve the existing main history; do not use reset or force-push as a shortcut.

## Production safety

Before deploying: identify the exact target checkout and PHP 8.4 CLI, review the commit and migrations, make and verify a database backup, confirm storage/environment requirements, and plan rollback. Never run migrations, seeders, or payment actions against production merely to test whether the application works.

A green CI run is repository evidence only. It is not a live payment test, a database restore drill, a WhatsApp activation result or proof that every production workflow is healthy.
