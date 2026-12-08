# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe overall requirements. DOC/30 is the canonical source for the industry-based commercial model; DOC/31 defines the premium catalog, customer configurator and commercial growth experience. Requirements are not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the code-level checklist and must reflect the current main branch.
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
| [31 — Premium Catalog Studio & Commercial Growth](31-PREMIUM-CATALOG-STUDIO-AND-COMMERCIAL-GROWTH.md) | Draft/publish Catalog Studio, smart configuration recipes, customer workspace builder, pricing safeguards, CRM-linked offers, dependencies, usage add-ons, industry switching and pricing intelligence |

## Latest operational checkpoint — 2026-12-08

- Latest application-code commit: `ed3e6826eb428197ed4a522cced17a98b81f3f06`; latest verified production checkout at the 2026-12-08 read-only audit: `59a43cc95fdc9e421a4a485904842283d6b8d8a8` (documentation-only descendant of application code commit `ed3e6826eb428197ed4a522cced17a98b81f3f06`).
- Application CI run 48084802999 passed: 743 passed, 1 skipped, 4,411 assertions; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed. Documentation follow-up CI run 48085539595 passed.
- Customer Portal source auth-routing hardening is deployed. Production smoke checks confirmed the guest redirect to customer login, customer login HTTP 200 and workspace login HTTP 200.
- Customer Portal production E2E passed for demo booking `BR-277993`: customer and workspace-owner notification emails were received; the signed claim created an account and linked one customer profile; dashboard, logout/login and password reset were verified.
- Production claim security probes confirmed HTTP 403 for an expired signed claim and HTTP 409 for replay of an already-claimed profile. CI separately covers cross-account claim rejection, cross-tenant dashboard isolation and second-workspace linking.
- Four live queue jobs were consumed; two expected database notification records exist and failed_jobs remained zero. Sixteen old jobs remain isolated on `default`; do not retry them blindly.
- The 2026-12-08 production migration audit found all 77 current source migration files Ran with zero pending; 15 older migration-history rows have no current source file and remain preserved for provenance review. All 43 expected tables were present. Database and uploaded/private-file restore drills remain open.
- Queue/scheduler monitoring, disposition of old queue jobs, Kashier sandbox E2E, WhatsApp activation and commercial launch gates remain open.
- Read [DOC/29 — Remaining Work & Step-by-Step Execution Plan](29-REMAINING-WORK-AND-EXECUTION-PLAN.md) for the ordered backlog and acceptance criteria. Read DOC/17 for detailed production evidence and release gates.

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

Use DOC/15 for implemented code, DOC/17 for production verification, DOC/00–DOC/01 for general product requirements, DOC/23 for the modular entitlement foundation and master module catalog, DOC/30 as the authoritative commercial pricing model, and DOC/31 for the premium admin/customer experience and commercial growth roadmap. DOC/21 contains historical audit context followed by an authoritative current implementation snapshot; the latest dated status takes precedence over older baseline notes.
