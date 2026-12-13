## Inventory Inter-Warehouse Transfers — source and CI checkpoint (2026-12-13)

Inter-Warehouse Transfers and stock-unit integrity are implemented on source main at commit c0c028c59a5ac8f785e2ed4124feef79fbcced66. CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed: **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed. Drafts do not change stock; dispatch posts source issues atomically, and destination partial/final receipts use the existing immutable stock movement action. In-transit quantities stay separate from physical on-hand until receipt. Summary and receipt quantities are grouped by unit, and used product units cannot be changed. Migration and screens have **not** been deployed or applied in production. See DOC/41.

## Inventory Multiple Warehouses and Locations — source and CI checkpoint (2026-12-13)

Multiple Warehouses and Locations are implemented on source `main` through commit `641f2cae6ed78f6d298d7873b499b59eed0078b4`. CI [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) passed: **879 passed, 1 skipped, 5,645 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed. Existing total product stock is backfilled to Main Warehouse, while future balances are tracked per location. The migration and screens have **not** been deployed or applied in production. The separate transfer workflow is now implemented and documented in DOC/41. See DOC/40.

## Inventory Purchase Orders and Partial Receiving — source and CI checkpoint (2026-12-13)

Purchase Orders and Partial Receiving are implemented on source `main` through commit `cb82dffcbf9e140ed9fda7dc87d631a4355fbd7a`. CI [run 49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816) passed: **874 passed, 1 skipped, 5,582 assertions**; PHPStan, syntax, Pint, npm audit and Vite build passed. Draft orders do not change stock; approvals fix the order, and each partial/final receipt posts stock through the existing immutable movement action. The migration and screens have **not** been deployed or executed in production. See DOC/39.

## Inventory Supplier Master Data — source and CI checkpoint (2026-12-13)

Supplier Master Data is implemented on `main` at `67c3cde0db9db6174ebdcf308e4caa30cf615f8b`. CI [run 49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308) passed: **869 passed, 1 skipped, 5,513 assertions**; PHPStan, syntax, Pint, npm audit and Vite build passed. The release adds suppliers, contacts and dated product purchase-price history. It has **not** been deployed and the migration has **not** been run against production. See DOC/38.

# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe overall requirements. DOC/30 is the canonical source for the industry-based commercial model; DOC/31 defines the premium catalog administration and customer experience; DOC/35 records the approved packaging, Smart Bundle and go-to-market decisions. Requirements are not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the code-level checklist and must reflect the current main branch.
- **Production status:** DOC/17 records operational verification. CI success alone does not mark production items complete.
- **Frontend design contract:** DOC/18 describes the Blade/Tailwind UX direction.
- **Payment and platform details:** DOC/19–DOC/23 contain focused implementation/runbook notes; DOC/23 documents the module/entitlement foundation; DOC/30 governs the core industry-based commercial model; DOC/31 governs its premium administration and customer experience; DOC/35 governs customer-facing packaging, Smart Bundles and go-to-market; DOC/36 maps all 18 source-registered industries to their current capability gaps and phased module roadmap.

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
| [36 — Industry Capability Coverage & Module Roadmap](36-INDUSTRY-CAPABILITY-COVERAGE-AND-MODULE-ROADMAP.md) | Canonical 18-industry registry, 10-module source baseline, vertical capability gaps, proposed shared modules, phased build sequence and module release checklist |
| [37 — Inventory Workspace Rebuild](37-INVENTORY-WORKSPACE-REBUILD.md) | Independent Inventory pages, route and permission map, stock action safeguards and remaining inventory capabilities |
| [41 — Inventory Inter-Warehouse Transfers](41-INVENTORY-INTER-WAREHOUSE-TRANSFERS.md) | Transfer lifecycle, in-transit accounting, atomic dispatch, partial destination receiving, idempotency, tenant-safe ledger links and release gates |

## Demo workspace showcase — production enrichment verified (2026-12-12)

The Demo enrichment source is application commit `b5b4379e6875628a37f8899a22b8f605629469ff` (CI [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053): 859 passed, 1 skipped, 5,387 assertions). Production checkout was subsequently verified at `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, matching remote `origin/main`; documentation CI [48933496283](https://github.com/mazensabry2712/bookresa/actions/runs/48933496283) passed.

The user confirmed successful execution of `bookresa:demo-enrich --no-interaction`, cache rebuild and homepage HTTP 200. The command reported 8 services, 2 staff, 9 total customer rows, 20 total booking rows, 8 enabled showcase modules, 3 simulated non-paid payment attempts, 4 demo cash-ledger movements, 6 inventory products, 12 stock movements and 3 demo notifications. Read-only inspection confirmed 8 designated sample customers and 18 designated showcase bookings; one other existing customer row and two other bookings were preserved.

The enrichment is data-only; no migration, payment provider call, customer email or WhatsApp send was performed. The six core modules plus Payments and Inventory are enabled; Invoices and Branches remain disabled because their workspace workflows are incomplete. Authenticated visual and read-only permission acceptance remains open. See [DOC/34 — Demo Workspace Showcase](34-DEMO-WORKSPACE-SHOWCASE.md).
## Latest operational checkpoint — 2026-12-12

### Source and CI
- Latest application source commit: `68e7aa389fc9a5d905d0f41a22cff337b807d186`; code CI [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed: **861 passed, 1 skipped, 5,408 assertions**, with PHPStan, syntax, Pint, npm audit and Vite build passing. The 18-industry registry and Inventory page refactor are source/CI verified but not deployed; production remains at the separately verified checkout in DOC/33.
- Latest main documentation commit at this checkpoint: `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; documentation CI [48933496283](https://github.com/mazensabry2712/bookresa/actions/runs/48933496283) passed.
- Commercial source contains the industry catalog, base/add-on pricing, group-price rules, quote engine and invoice lifecycle. Production prices are not approved or published; public self-serve onboarding/checkout and named Smart Bundle offers remain implementation work. See DOC/30, DOC/31 and DOC/35.

### Production — verified after Demo rollout
- Hostinger production checkout: `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, equal to remote `origin/main` at verification; the checkout is detached-HEAD.
- Nine application migrations from the preceding release were applied; migration-history rows are 101. No migration was run for Demo enrichment.
- The Demo enrichment command completed successfully, caches were rebuilt and `https://bookresa.com/` returned HTTP 200.
- Production Demo totals and preserved pre-existing rows are detailed in DOC/34. Authenticated screen-by-screen acceptance remains open.
- The prior release backup and original deployment details remain in DOC/33. Restore drill remains open.
- The 16 historical `default` jobs were last counted on 2026-12-08; re-check current status read-only. Scheduler/worker cadence, database/private-file restore, Kashier sandbox E2E, Meta activation, broader browser/accessibility/load QA and Finance/legal price approval remain open.
The 2026-12-07 and 2026-12-09 snapshots below are retained as historical evidence, not as current production state. DOC/33 is the exact original release record; DOC/17 owns production proof; DOC/15 owns implementation status; DOC/29 owns the ordered remaining work; DOC/32 owns consolidated status.

The 2026-12-07 repository snapshot below is historical and is retained as a point-in-time record.

## Current repository snapshot — 2026-12-07

### Application source

- Current main application-code baseline: `4d59fe85dd0840e0473462cdc2bc0fa3235255f5`. GitHub Actions run 47846991163 passed: **702 tests passed, 1 skipped, 4,019 assertions**. PHPStan, full PHP syntax scan, Pint, npm audit and Vite production build passed.
- Stack: Laravel 13, PHP 8.4, Blade, Alpine.js, Tailwind CSS 4, Vite 8 and MySQL-compatible InnoDB storage.
- Multi-tenancy: shared database with tenant context, tenant-owned model scopes, membership checks and Spatie Permission Teams.
- Registered module catalogue remains six core keys (`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`) and four optional keys (`payments`, `invoices`, `inventory`, `branches`). Registration is not proof of a complete vertical workflow.
- Core workspace operations remain included. Customers select optional features individually through Features & Billing; paid selections are grouped into one consolidated invoice per workspace/cycle.
- The 14-day onboarding trial is retained. Admin Grants provide no-charge access and stop future paid renewal for the same feature while preserving existing invoice history.
- The Demo workspace enables a curated eight-module allowlist: six core modules plus Payments and Inventory. Invoices and Branches are intentionally disabled pending complete workflow acceptance; the viewer remains read-only.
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
