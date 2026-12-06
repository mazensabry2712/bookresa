# BookResa — Documentation

BookResa is a multi-tenant SaaS platform for service businesses. This folder contains the product specification, architecture, feature references, implementation tracking and production runbooks.

## How to read these documents

The documents serve different purposes:

- **Product intent:** DOC/00 and DOC/01 describe what the product should do. They are requirements, not proof that every feature is implemented.
- **Technical design:** DOC/02–DOC/14 explain architecture and domain behavior.
- **Implementation status:** DOC/15 is the code-level checklist and must reflect the current main branch.
- **Production status:** DOC/17 records operational verification. CI success alone does not mark production items complete.
- **Frontend design contract:** DOC/18 describes the Blade/Tailwind UX direction.
- **Payment and platform details:** DOC/19–DOC/21 contain focused implementation/runbook notes.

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

## Current repository snapshot — 2026-12-01

### Application source

- Reviewed application-code baseline on `main`: `14ce44af238748f32eb845626afbd9bdae291b24`. This is the public marketing-page redesign baseline; the documentation edits in this maintenance pass do not change runtime code.
- Stack: Laravel 13, PHP 8.4, Blade, Alpine.js, Tailwind CSS 4, Vite 8 and MySQL-compatible InnoDB storage.
- Multi-tenancy: shared database with tenant context, tenant-owned model scopes, membership checks and Spatie Permission Teams.
- Booking: public booking, availability, booking lifecycle, workspace management and calendar.
- Payments: provider-neutral Payment Core with Kashier hosted sessions, server verification, signed returns/webhooks, idempotency and refund handling.
- Commission: monthly per-workspace booking allocation with a default 1,000-booking allowance and 10% policy rate; commission collection is independently disabled by default.
- Cash ledger: workspace cash collections/refunds and platform-side cash commission receivables/remittance records are implemented in code and covered by feature tests. These do not initiate transfers or provide double-entry accounting.
- Platform security: platform role matrix, custom permissions, audit/security screens and optional self-service TOTP 2FA are implemented; global mandatory 2FA is not enabled.
- Public website: Home, About, Features, Pricing, Solutions and Contact. Pricing uses active configured plans/modules; the contact form requires a configured support inbox and working mail transport.

### CI and production boundary

- Last successful full CI: [run 46529961948](https://github.com/mazensabry2712/bookresa/actions/runs/46529961948) on `c897995fb186d2b6c527ec5cbbf30080f66c0901`.
- Result: **450 passed, 1 skipped, 2,204 assertions**; PHPStan, syntax scan, changed-file Pint, npm audit and Vite build passed.
- This run predates the current public marketing redesign on `main`. No successful CI run has been verified for the later redesign commits or the current documentation-maintenance head.
- Last recorded Hostinger deployment: `c897995fb186d2b6c527ec5cbbf30080f66c0901` on 2026-11-30. The subsequent marketing-page redesign is not included in that recorded production release. Verify the live SHA before deployment.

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

Use DOC/15 for implemented code, DOC/17 for production readiness, and DOC/00–DOC/01 for intended product requirements. DOC/21 contains historical audit context followed by an authoritative current implementation snapshot; the latest dated status takes precedence over older baseline notes.
