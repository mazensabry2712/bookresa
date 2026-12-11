# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe overall requirements. DOC/30 is the canonical source for the industry-based commercial model; DOC/31 defines the premium catalog, customer configurator and commercial growth experience. Requirements are not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the implementation inventory; check its dated snapshot against the active release-candidate checkpoint in DOC/34 before treating an unchecked item as current.
- **Production status:** DOC/17 records operational verification. CI success alone does not mark production items complete.
- **Frontend design contract:** DOC/18 describes the Blade/Tailwind UX direction.
- **Payment and platform details:** DOC/19–DOC/23 contain focused implementation/runbook notes; DOC/23 documents the module/entitlement foundation; DOC/30 governs the core industry-based commercial model; DOC/31 governs its premium administration and customer experience.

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
| [07 — Legacy Subscription and Feature Billing](07-SUBSCRIPTIONS-USAGE-BILLING.md) | Historical plans/trial, current feature selections and consolidated workspace invoices |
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
| [24 — Egypt Commercial Pricing Strategy](24-EGYPT-COMMERCIAL-PRICING-STRATEGY.md) | Egypt market benchmarks and price-research hypotheses; DOC/30 is authoritative for the commercial model |
| [25 — Egypt Salon & Barber Competitive Landscape](25-EGYPT-SALON-COMPETITIVE-LANDSCAPE.md) | Verified BookResa scope versus Egyptian salon/barber competitors, differentiation, sales claims and product gaps |
| [26 — Egypt Unit Economics & 12-Month Operating Model](26-EGYPT-UNIT-ECONOMICS-12-MONTH-MODEL.md) | Scenario-based MRR, ARPA, CAC, LTV, churn, break-even, cash collection and working-capital model |
| [27 — Egypt Organic-First Marketing Channel Plan](27-EGYPT-ORGANIC-FIRST-MARKETING-CHANNEL-PLAN.md) | Salon/barber acquisition channels, organic content cadence, monthly budget caps, CRM funnel and paid-media gates |
| [28 — Egypt Sales Representative Hiring & Commission Policy](28-EGYPT-SALES-REPRESENTATIVE-HIRING-COMMISSION-POLICY.md) | Hiring gates, existing CRM/commission implementation, attribution, proposed compensation and payout controls |
| [29 — Remaining Work & Step-by-Step Execution Plan](29-REMAINING-WORK-AND-EXECUTION-PLAN.md) | Current verified baseline, ordered remaining work, production evidence and acceptance criteria |
| [30 — Industry-Based Modular Commercial Catalog & Pricing Control](30-INDUSTRY-BASED-MODULAR-COMMERCIAL-CATALOG.md) | Mandatory base price per industry, essential/optional modules, Super Admin module and group-price control, unified billing requirements and implementation gaps |
| [31 — Premium Catalog Studio & Commercial Growth](31-PREMIUM-CATALOG-STUDIO-AND-COMMERCIAL-GROWTH.md) | Draft/validation/impact/Maker–Checker Catalog Studio, public workspace builder, smart configuration recipes, CRM-linked offers, dependencies, usage add-ons, industry switching and pricing intelligence |
| [32 — Product Delivery Ledger & Documentation Governance](32-PRODUCT-DELIVERY-LEDGER-AND-DOCUMENTATION-GOVERNANCE.md) | Consolidated product status, source/CI/production truth boundaries, release blockers and documentation ownership |
| [33 — Booking Notification Outbox Operations](33-BOOKING-NOTIFICATION-OUTBOX-OPERATIONS.md) | Durable per-channel outbox, `bookresa-live` worker lane, retries, scheduler and safe recovery |
| [34 — Commercial Release Closure](34-COMMERCIAL-RELEASE-CLOSURE-2026-12-10.md) | Release-candidate source status, finance/legal decisions, Kashier and production acceptance gates |
| [35 — Release Readiness Audit](35-RELEASE-READINESS-AUDIT-2026-12-11.md) | Code-review findings, verified fixes, documentation corrections and outstanding production Go/No-Go gates |
| [36 — MariaDB 12.3.4 Integration Tests](36-MARIADB-12.3.4-INTEGRATION-TESTS-AND-RUNBOOK.md) | Production database engine evidence, opt-in local MariaDB test configuration, safety guards and Herd PowerShell runner |

## Latest source release-candidate checkpoint — 2026-12-11

- Candidate branch: `codex/commercial-release-closure-2026-12-10`, based on main commit `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`. The latest comparison shows the candidate ahead of main with no divergence; no open pull request was found.
- **Application-code revision:** `949d0076658908c868716ce7ce7282a4c0a8644a`. GitHub Actions run [48680274707](https://github.com/mazensabry2712/bookresa/actions/runs/48680274707) on application-code revision `949d0076658908c868716ce7ce7282a4c0a8644a` passed: **860 passed, 1 skipped, 5,442 assertions** (44.72 seconds). PHPStan, PHP syntax scan, Pint, npm audit and the Vite production build all passed. The one skipped test is the opt-in Kashier Sandbox smoke test; no live provider request or payment transaction is claimed.
- **Latest MariaDB-harness candidate revision:** `08bdf58059cf707c4b56f013057391be305e5503`. GitHub Actions run [48686845804](https://github.com/mazensabry2712/bookresa/actions/runs/48686845804) passed: **860 passed, 1 skipped, 5,442 assertions** (27.53 seconds). PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. This run uses the normal SQLite configuration; it does not execute the opt-in MariaDB 12.3.4 suite.
- **Latest candidate test-harness revision:** `cc3a1b0e585906818df20334d28f092a5254eb99`. GitHub Actions run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654) passed: **860 passed, 1 skipped, 5,442 assertions** (40.93 seconds). PHPStan, PHP syntax scan, Pint, npm audit and Vite production build passed. This run used the default SQLite test configuration; the opt-in MySQL assertions were not executed.
- This audit added two regression fixes: reminder staging preserves a failed sibling channel when another channel is manually retried; existing tenants can still receive renewal quotes after an industry is deactivated to new workspaces. Industry catalog rollback remains a new reviewed Draft with new effective-dated row identities.
- Hostinger SSH confirmed MariaDB Server 12.3.4 with InnoDB, utf8mb4 and utf8mb4_unicode_ci on 2026-12-11; this was a read-only server-metadata check, not a fresh schema audit. DOC/36 now provides a guarded local MariaDB 12.3.4 harness using Laravel's `mariadb` driver. It has **not yet been executed**; SQLite CI is not evidence of MariaDB acceptance.
- The candidate is **not merged or deployed**. No production migration, queue/Cron change, provider transaction or restore drill is claimed. The last production evidence remains the read-only checkpoint dated 2026-12-08 in DOC/17.
- DOC/34 is the release-candidate authority for code scope and outstanding approvals. DOC/33 governs booking-notification operations. DOC/15 and DOC/32 contain earlier dated inventories and must be read with this checkpoint.

## Historical source and operational snapshot — 2026-12-09 (superseded by the release-candidate checkpoint above)

### Source and CI
- Latest application-code baseline: `cc7c4bc609ac5553d565001cb3f640cfe871917d`.
- GitHub Actions CI run [3639](https://github.com/mazensabry2712/bookresa/actions/runs/48232175323) passed: **858 passed, 1 skipped, 5,340 assertions**; PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed.
- Historical state at this 2026-12-09 snapshot: industry rollback-as-new-version had not yet been implemented. The 2026-12-11 release-candidate checkpoint above supersedes that statement; industry rollback is now implemented and CI-verified on the candidate branch.
- No new commercial migrations in this scope are confirmed applied to production. Global price activation is source/CI-verified only; public hosted onboarding/checkout, Finance/legal price approval and Kashier E2E remain open.

### Production — last independently checked 2026-12-08
- Latest verified production checkout at the read-only audit: `59a43cc95fdc9e421a4a485904842283d6b8d8a8`; deployed application release: `e30e21dc35ad14fc181cf208565b6efe34067ab6`.
- Production Customer Portal demo E2E `BR-277993` passed for invitation, owner/customer email, signed claim, account creation, profile link, dashboard, logout/login, password reset, expired-link HTTP 403 and replay HTTP 409.
- The last production audit found 77/77 migration files then present as Ran, 43 expected tables, no industry base prices/module prices configured and no live entitlements. Later commercial source changes have **not** been production-migration-audited or claimed deployed.
- Sixteen old default-queue jobs remained isolated; scheduler cadence and due-command outcomes, database/file restore drills, Kashier sandbox E2E, WhatsApp activation, broader QA and commercial release gates remain open.
- See DOC/17 for the immutable production evidence snapshot, DOC/29 for ordered execution, DOC/15 for code implementation, and DOC/32 for the consolidated status/authority rules.

The 2026-12-07 repository snapshot below is historical and is retained as a point-in-time record.

## Current repository snapshot — 2026-12-07

### Application source

- Current main application-code baseline: `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`. GitHub Actions run 47846991163 passed: **702 tests passed, 1 skipped, 4,019 assertions**. PHPStan, full PHP syntax scan, Pint, npm audit and Vite production build passed.
- Stack: Laravel 13, PHP 8.4, Blade, Alpine.js, Tailwind CSS 4, Vite 8 and MySQL-compatible InnoDB storage.
- Multi-tenancy: shared database with tenant context, tenant-owned model scopes, membership checks and Spatie Permission Teams.
- Registered module catalogue remains six core keys (`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`) and four optional keys (`payments`, `invoices`, `inventory`, `branches`). Registration is not proof of a complete vertical workflow.
- Core workspace operations remain included. Customers select optional features individually through Features & Billing; paid selections are grouped into one consolidated invoice per workspace/cycle.
- The 14-day onboarding trial is retained. Admin Grants provide no-charge access and stop future paid renewal for the same feature while preserving existing invoice history.
- The Demo workspace enables all globally active registered modules for no-charge, read-only exploration.
- Plan, Subscription and ModulePurchase records remain for legacy history and already-started payment reconciliation. Customer-facing legacy plan mutations and standalone ModulePurchase checkout now redirect to Features & Billing.
- Workspace feature-billing tables/models, selection/invoice services, scheduled issuance/cancellation, and Kashier signed return/webhook reconciliation are implemented in source and covered by CI. The source migration is `2026_12_07_120000_create_workspace_feature_billing_tables.php`.
- **Production release boundary:** the current feature-billing application changes and new migration are not confirmed as deployed/applied on production. The previously verified Hostinger release remains the historical production baseline recorded in DOC/17. Do not treat the main branch or CI as proof of production deployment.

### Code verification and production

- Latest code verification: [GitHub Actions run 47846991163](https://github.com/mazensabry2712/bookresa/actions/runs/47846991163) on main commit `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`: **702 passed, 1 skipped, 4,019 assertions**; PHPStan, PHP syntax scan, Pint, npm audit and Vite production build all passed.
- Earlier production entitlement and ModulePurchase deployments are historical and remain documented in DOC/17. The new workspace feature-billing migration is pending production release.
- The current release still requires a production backup/release review, migration application and verification, real Kashier sandbox matrix, Hostinger scheduler verification, invoice tax/legal presentation policy and operational sign-off.
- Cross-source entitlement history, consolidated invoice financial reporting, grace/dunning and partial-refund/chargeback policy remain open. Live paid-feature sales must not be treated as production-approved until the DOC/17 gates are passed.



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

Use DOC/15 for implemented code, DOC/17 for production verification, DOC/00–DOC/01 for general product requirements, DOC/23 for the modular entitlement foundation and master module catalog, DOC/30 as the authoritative commercial pricing model, DOC/31 for the premium admin/customer experience and commercial growth roadmap, and DOC/32 for consolidated delivery status and documentation governance. DOC/21 contains historical audit context followed by an authoritative current implementation snapshot; the latest dated status takes precedence over older baseline notes.
