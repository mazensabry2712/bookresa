# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe overall requirements. DOC/30 is the canonical source for the industry-based commercial model; DOC/31 defines the premium catalog administration and customer experience; DOC/35 records the approved packaging, Smart Bundle and go-to-market decisions. Requirements are not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the code-level checklist and must reflect the current main branch.
- **Production status:** DOC/17 records operational verification. CI success alone does not mark production items complete.
- **Frontend design contract:** DOC/18 describes the Blade/Tailwind UX direction.
- **Payment and platform details:** DOC/19–DOC/23 contain focused implementation/runbook notes; DOC/23 documents the module/entitlement foundation; DOC/30 governs the core industry-based commercial model; DOC/31 governs its premium administration and customer experience; DOC/35 governs customer-facing packaging, Smart Bundles and go-to-market.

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
| [33 — 2026-12-12 Production Release Checkpoint](33-2026-12-12-PRODUCTION-RELEASE-CHECKPOINT.md) | Exact production commit, CI run, migrations, deployment evidence, backup fingerprint and outstanding acceptance gates |
| [34 — Demo Workspace Showcase](34-DEMO-WORKSPACE-SHOWCASE.md) | Existing public demo workspace data scope, safe/idempotent enrichment, read-only safeguards and deployment/acceptance procedure |
| [35 — Commercial Model, Smart Bundles & Go-to-Market](35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md) | Approved commercial packaging, bundle rules, customer journey, Egypt pilot strategy, release gates and legacy transition policy |

## Demo workspace showcase — source and CI update (2026-12-12)

The latest source commit `b5b4379e6875628a37f8899a22b8f605629469ff` adds an additive, repeatable showcase enrichment for the reserved `bookresa-demo-salon` workspace. CI [run 48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: **859 passed, 1 skipped, 5,387 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities), Vite build and artifact upload passed.

The existing production Demo workspace has **not** been enriched yet. The current production release remains `0a1fb9f` until the new source is deployed and `php artisan bookresa:demo-enrich` is run. The command is idempotent, adds only clearly labelled demo data, creates no migrations, does not call Kashier or send customer mail, and does not reset/delete any existing demo records.

The curated showcase has 8 services, 2 existing staff, 8 customers, 18 bookings, 6 inventory products, 12 stock movements, 3 simulated non-paid payment attempts, 4 sample cash-ledger movements and 3 in-app demo notifications. It enables the six core modules plus Payments and Inventory; it deliberately disables Invoices and Branches because those workspace workflows should not be advertised as complete until implemented.

See [DOC/34 — Demo Workspace Showcase](DOC/34-DEMO-WORKSPACE-SHOWCASE.md) for data scope, safeguards, deployment command and acceptance checks.

## Latest operational checkpoint — 2026-12-12

### Source and CI
- Latest source commit: `b5b4379e6875628a37f8899a22b8f605629469ff`.
- GitHub Actions [run 48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: **859 passed, 1 skipped, 5,387 assertions**; PHPStan, PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities), Vite production build and artifact upload succeeded.
- The Demo showcase enrichment is included in this source and CI run, but is not yet deployed; see DOC/34.
- The source contains the commercial catalogue and global pricing governance implementation/schema. The deployment does not itself configure or approve live prices, publish a customer price book or complete public paid checkout.

### Production — deployed 2026-12-12
- Hostinger production is on `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`, clean and matching `origin/main` at the deployment checkpoint.
- Nine pending migrations completed; migration-history rows increased from 92 to 101. All nine names and schema assertions are in DOC/33.
- Users/tenants/bookings spot checks remained 14/7/14. Maintenance mode was exited, caches rebuilt and a queue restart signal was sent.
- `https://bookresa.com/` returned HTTP 200. This is homepage smoke evidence only, not a full authenticated booking or payment E2E.
- Pre-deploy backup: `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz`; 65 KB, gzip test passed, SHA-256 `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`. Restore drill remains open.
- The 16 historical `default` jobs were last counted on 2026-12-08; re-check their current status read-only. Scheduler/worker cadence, database/private-file restore, Kashier sandbox E2E, Meta activation, wider browser/accessibility/load QA and Finance/legal price approval remain open.

The 2026-12-07 and 2026-12-09 snapshots below are retained as historical evidence, not as current production state. The production release remains `0a1fb9f` until the separate Demo showcase change is deployed. DOC/33 is the exact release record; DOC/17 owns production proof; DOC/15 owns implementation status; DOC/29 owns the ordered remaining work; DOC/32 owns consolidated status.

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

Use DOC/15 for implemented code, DOC/17 for production verification, DOC/00–DOC/01 for general product requirements, DOC/23 for the modular entitlement foundation and master module catalog, DOC/30 as the authoritative commercial pricing model, DOC/31 for the premium admin/customer experience and commercial growth roadmap, DOC/35 for customer-facing packaging and go-to-market decisions, and DOC/32 for consolidated delivery status and documentation governance. DOC/21 contains historical audit context followed by an authoritative current implementation snapshot; the latest dated status takes precedence over older baseline notes.
