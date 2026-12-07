# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe what the product should do. They are requirements, not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the code-level checklist and must reflect the current main branch.
- **Production status:** DOC/17 records operational verification. CI success alone does not mark production items complete.
- **Frontend design contract:** DOC/18 describes the Blade/Tailwind UX direction.
- **Payment and platform details:** DOC/19–DOC/23 contain focused implementation/runbook notes; DOC/23 is the canonical modular entitlement and master catalog reference.

## Document index

| Document | Purpose |
|---|---|
| [00 — Project Specification](00-PROJECT-SPECIFICATION.md) | Complete intended product and technical scope |
| [01 — Product Requirements](01-PRODUCT-REQUIREMENTS.md) | Product workflows, roles and business requirements |
| [02 — Architecture](02-ARCHITECTURE.md) | Modular monolith and domain structure |
| [03 — Database ERD](03-DATABASE-ERD.md) | Main entities, tenant ownership and ledgers |
| [04 — Tenancy and RBAC](04-TENANCY-RBAC.md) | Tenant context, workspace membership and permissions |
| [05 — Booking Availability](05-BOOKING-AVAILABILITY.md) | Availability and booking allocation rules |
| [06 — Payments](06-PAYMENTS.md) | Kashier, booking payments, refunds and cash records |
| [07 — Subscription and Usage Billing](07-SUBSCRIPTIONS-USAGE-BILLING.md) | Plans, renewals, usage and commission separation |
| [08 — Localization, Theming and SEO](08-LOCALIZATION-THEMING-SEO.md) | EN/AR, RTL, themes and public SEO |
| [09 — Performance](09-PERFORMANCE.md) | Query, cache, queue and runtime guidance |
| [10 — Security](10-SECURITY.md) | Authentication, authorization, tenant and payment security |
| [11 — MVP Roadmap](11-MVP-ROADMAP.md) | Product delivery sequence |
| [12 — Technical Decisions](12-TECHNICAL-DECISIONS.md) | Architecture decision records |
| [13 — Testing and QA](13-TESTING-QA.md) | Automated and manual verification requirements |
| [14 — Deployment](14-DEPLOYMENT.md) | Local and production deployment guidance |
| [15 — Implementation Checklist](15-IMPLEMENTATION-CHECKLIST.md) | Current implemented scope and remaining work |
| [16 — Notifications](16-NOTIFICATIONS.md) | Notification channels and delivery behavior |
| [17 — Production Readiness](17-PRODUCTION-READINESS.md) | Production release gates and runbook |
| [18 — Frontend Design Implementation](18-FRONTEND-DESIGN-IMPLEMENTATION.md) | Visual system, UX, implementation order and quality bar |
| [19A — Kashier Sandbox Runbook](19-KASHIER-SANDBOX-RUNBOOK.md) | Real provider sandbox test procedure |
| [19B — Tenant Workspace Routing](19-TENANT-WORKSPACE-ROUTING.md) | Workspace routing and tenant resolution |
| [20 — Super Admin Control](20-SUPER-ADMIN-CONTROL.md) | Platform roles, workspace controls and security |
| [21 — Booking Commission Audit and Implementation](21-BOOKING-COMMISSION-AUDIT-AND-IMPLEMENTATION-PLAN.md) | Monthly allocation, online reconciliation, cash ledger and settlement boundaries |
| [22 — Egypt 5-Salon Pilot and Founder-Led Growth Playbook](22-EGYPT-5-SALON-PILOT-AND-FOUNDER-LED-GROWTH-PLAYBOOK.md) | Egypt salon pilot, activation process and founder-led acquisition |
| [23 — Modular Workspace Entitlements & Master Module Catalog](23-MODULAR-WORKSPACE-MODULE-CATALOG.md) | Current module registry, entitlement rules, business-type catalog, add-on billing boundaries and roadmap |

## Current repository snapshot — 2026-12-07

### Application source

- Latest reviewed application-code baseline: `d0d7ebcf7ba46f00c3cc916192db48c00c910618` — Super Admin catalog, Workspace Free/Paid Module Catalog, per-workspace Admin Grant/revoke, scheduled expiry and verified Kashier paid add-ons. Latest CI verification commit: `7e078be18d2af73839d06125995572e49b1bc045` (run 47725519952). Production checkout: `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (documentation-only descendant of the reviewed application code).
- Stack: Laravel 13, PHP 8.4, Blade, Alpine.js, Tailwind CSS 4, Vite 8 and MySQL-compatible InnoDB storage.
- Multi-tenancy: shared database with tenant context, tenant-owned model scopes, membership checks and Spatie Permission Teams.
- Core booking, calendar, customers, services, staff, notifications, subscriptions, Kashier Payment Core, platform administration and booking commission/cash-ledger domains are documented in DOC/15 and the focused domain references.
- Current registered module catalog: six core keys (`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`) and four optional keys (`payments`, `invoices`, `inventory`, `branches`).
- Modular entitlement foundation is implemented in code: pricing modes, module price records, business-type mapping records, tenant entitlement records and access/grant/revoke service.
- Super Admin module catalog controls are implemented in source: Included/Free/Paid/Admin Only modes, active-price requirement for Paid, business-type restrictions/mappings, versioned price history, pending-checkout protection, validation and audit logging. Workspace users can see eligible Free and Paid modules, choose an effective price term and start one-time checkout with no automatic renewal.
- Paid add-ons reuse the existing PaymentService and centralized Kashier pipeline through a distinct ModulePurchase payable. Server-verified webhooks/returns fulfill one entitlement idempotently; platform verification and full-refund actions synchronize the matching purchase. Checkout sessions are created outside the database transaction and provider initialization can retry the same Payment. These changes are on GitHub `main` but not production-deployed; the new `module_purchases` migration is pending. See DOC/15, DOC/17, DOC/20 and DOC/23.
- The Super Admin Admin Grant workflow and scheduled expiry command remain source-implemented. Cross-source entitlement/purchase history, add-on finance reporting, automatic renewal/dunning, partial-refund policy and real Kashier sandbox E2E evidence remain open.

### Code verification and production

- Latest verified CI: GitHub Actions [run 47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045`: **674 passed, 1 skipped, 3,826 assertions**; PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build all passed.
- Production application release verified on 2026-12-06 at commit `222762a002aa5902254d2c9a99eeb76b36a50f3c`.
- The entitlement migration `2026_12_06_212442_create_modular_entitlement_tables` was applied and verified in production (batch 12); new tables/columns were checked and `https://bookresa.com/` returned HTTP 200 after maintenance mode was cleared.
- A 46 KB database backup archive was created outside the web root and passed SHA-256 and gzip integrity checks. A restore drill has not been evidenced.
- The Super Admin catalog, Workspace Free/Paid store, Admin Grant/revoke, expiry command and Paid Add-on payment integration are deployed in production. The entitlement foundation migration is Ran in batch 12 and `2026_12_07_000001_create_module_purchases_table` is Ran in batch 13; the `module_purchases` table and 18 columns were verified. Hostinger runtime reports Laravel 13.32.0 / PHP 8.4.28, production, Debug OFF and maintenance OFF.
- A pre-migration backup at `~/backups/bookresa-pre-module-purchases-20261207T012354Z.sql.gz` passed gzip and SHA-256 checks; a restore drill is still not evidenced.
- Laravel's hourly entitlement-expiry command is registered. Automatic scheduler execution is unverified: no user-crontab entry was found and hPanel Cron Jobs have not yet been inspected.
- The paid module flow has not completed a real Kashier sandbox end-to-end test. Actual price/business-type policy, cross-source purchase history, add-on financial reporting, partial-refund/chargeback operations and any automatic renewal remain open. Keep live add-on sales gated until those release checks pass.

## Frontend direction

The product UI is intentionally Blade-first with Tailwind CSS and a small amount of Alpine.js. The public marketing pages use a separate, page-specific visual system so their layouts do not have to imitate the operational workspace screens.

Brand references:
- Navy #1E2A44
- Indigo #6366F1
- Coral #FF7A66
- Soft neutral #EDEFF6
- Slate #4B5563
- Plus Jakarta Sans
- Calendar + B icon concept

Reference products are used for UX study, not visual cloning. The goal is a calm, fast and practical booking product with strong mobile behavior, real Arabic RTL support, light/dark themes and minimal frontend dependencies.

## Package policy

Keep runtime dependencies focused. Use Laravel/Blade/Alpine/Tailwind for the current product rather than adding a second frontend framework or a UI kit without a concrete need.

## Source-of-truth rule

Use DOC/15 for implemented code, DOC/17 for production verification, DOC/00–DOC/01 for product requirements, and DOC/23 for the modular entitlement foundation and master module catalog. DOC/21 contains historical audit context followed by an authoritative current implementation snapshot; the latest dated status takes precedence over older baseline notes.
