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
- Subscription plans, trials, renewals, expiry, scheduled plan changes and unique-customer usage measurement.
- Cash-at-business and centralized online booking-payment choices.
- Kashier hosted checkout, signed return/webhook handling, server verification, idempotency, refunds and eligible payment retry/expiry handling.
- Monthly booking-commission allocation and online-payment reconciliation.
- Separate workspace cash collection/refund records and cash-commission receivables/remittance ledger.
- Platform Admin workspace controls, finance, users, security, support, broadcasts, audit and health screens.
- Arabic/English UI, RTL/LTR handling, light/dark theme support and public SEO metadata.
- Public About, Features, Pricing, Solutions and Contact pages; pricing reads active plans and modules from the database, while contact messages are validated and sent to the configured support inbox.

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

## Latest CI and production checkpoint — 2026-12-08

The latest source/main application commit for this checkpoint is **ed3e6826eb428197ed4a522cced17a98b81f3f06**. GitHub Actions [run 48084802999](https://github.com/mazensabry2712/bookresa/actions/runs/48084802999) completed successfully:

- **743 passed**
- **1 skipped**
- **4,411 assertions**
- PHPStan, PHP syntax scan, changed-file Pint, npm audit and the Vite production build passed in that workflow.

Production remains deployed at **9009de245c64c20baf1ed71c6a26ebfe4786a392**; the newer source-only Customer Portal auth-routing fix has not yet been deployed. The Customer Portal migration remains recorded in batch 16. Production routes and direct SMTP delivery received smoke tests, but the complete real-browser booking → queued email invitation → account claim → dashboard journey remains unverified. The new source CI adds coverage for customer-guard redirects, signed 72-hour claim-link generation/opening, and customer password reset/login.

Two hPanel Cron Jobs now invoke the BookResa scheduler and the isolated live-queue worker every minute. Automatic invocations were observed in logs; consistent one-minute cadence and successful execution of every due business command still need monitoring. The 16 older jobs remain isolated on the default queue. Do not start a default-queue worker or retry the backlog blindly.

The complete current remaining-work and acceptance plan is [DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md](DOC/29-REMAINING-WORK-AND-EXECUTION-PLAN.md). Production evidence and release gates are in [DOC/17-PRODUCTION-READINESS.md](DOC/17-PRODUCTION-READINESS.md).

## Repository workflow

The maintenance workflow for this project is direct-to-main. Do not create feature branches or Pull Requests for this work. Preserve the existing main history; do not use reset or force-push as a shortcut.

## Production safety

Before deploying: identify the exact target checkout and PHP 8.4 CLI, review the commit and migrations, make and verify a database backup, confirm storage/environment requirements, and plan rollback. Never run migrations, seeders, or payment actions against production merely to test whether the application works.

A green CI run is repository evidence only. It is not a live payment test, a database restore drill, a WhatsApp activation result or proof that every production workflow is healthy.
