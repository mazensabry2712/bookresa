# BookResa — MVP Roadmap

This roadmap is the product delivery sequence. The detailed architecture lives in DOC/02, functional requirements in DOC/01, backend completion status in DOC/15, production release tasks in DOC/17, and the frontend execution/design contract in DOC/18.

## Current commercial model — 2026-12-07

The customer-facing package/plan-purchase model is superseded by the Feature Catalog. Owners select features individually; paid selections are invoiced together per workspace and billing cycle. Core modules remain included, and the onboarding trial remains 14 days. Legacy plans and subscriptions are retained for the trial, historical records and backward compatibility; their customer-facing mutation actions redirect to Features & Billing.

The consolidated feature-billing source, Kashier reconciliation and Super Admin free-grant renewal override are CI-verified on main. The new workspace feature-billing migration and application changes are not yet confirmed on production. See DOC/15, DOC/17 and DOC/23.

## Phase 0 — Foundation
Laravel 13, PHP 8.4, MySQL, authentication foundation, Blade layout, Arabic/English locale, RTL/LTR foundation, light/dark foundation, tenancy foundation, RBAC foundation, module catalog and documentation.

## Phase 1 — Identity and Tenancy
Users, tenants, memberships, verification, TenantResolver/current tenant context, tenant isolation, roles and permissions and Platform Admin foundation.

## Phase 2 — Business Workspace
Business types, business profile, modules, tenant modules, services, staff profiles, service assignments, working hours and onboarding workflow.

## Phase 3 — Booking Engine
Customers, public business/booking page, service/staff selection, availability, booking lifecycle, calendar, booking reference, rescheduling and concurrency protection.

## Phase 4 — Feature Catalog and Workspace Billing
Core included modules, Free/Paid/Admin Only feature catalogue, individual workspace selections, 14-day trial, consolidated workspace invoices, invoice payment reconciliation, feature cancellation/renewal and legacy subscription-history compatibility.

## Phase 5 — Payments and Notifications
Provider-neutral Payment Core, Kashier adapter, secure checkout/session, signed webhook, server verification, idempotency, booking/subscription payment states and database/email notifications.

## Phase 6 — Platform Operations and Hardening
Platform Admin operations, reports, audit logs, rate limits, indexes/query review, queues, SEO, production build, Redis/OPcache, backup/restore and release QA.

## Frontend rollout
Frontend follows the same domain dependency order, but is executed through DOC/18:

F0 Design foundation and shared components  
F1 Authentication  
F2 Onboarding  
F3 Dashboard  
F4 Business/profile/settings  
F5 Services  
F6 Staff  
F7 Scheduling/availability  
F8 Bookings  
F9 Calendar  
F10 Customers  
F11 Payments  
F12 Public booking  
F13 Billing/subscriptions  
F14 Notifications  
F15 Reports  
F16 Platform Admin  
F17 System/error states and final polish

## Current scope rule
The current backend is ahead of the original roadmap wording in several areas, especially payments, reports and production hardening. Do not move an implemented capability back to "future" merely because an older phase description placed it later.

Use DOC/15 as the implementation truth and DOC/17 as the production release truth.

## Outside MVP unless separately approved
Branches, inventory, CRM, recurring bookings, advanced analytics, WhatsApp/SMS, mobile apps, complex tax/invoicing and marketplace payouts.

## Exit condition
The MVP is releasable only when the product workflows are implemented, automated checks are green, payment sandbox verification is complete, and the production readiness gate in DOC/17 is satisfied.

## Modular workspace roadmap — current status 2026-12-07

The modular entitlement foundation and legacy standalone ModulePurchase support remain in the repository. The new Feature Catalog, consolidated workspace invoice flow and Admin Grant renewal override are implemented on main. Latest source CI is run 47846991163 (702 passed, 1 skipped, 4,019 assertions). The new feature-billing migration has not yet been confirmed on production.

| Sequence | Deliverable | Status |
|---|---|---|
| M1 | Pricing modes, prices, business-type mapping, tenant entitlements, access service, free activation and Admin Grant/revoke | Implemented and deployed |
| M2 | Super Admin catalog, versioned prices, eligibility controls, validation and audit | Implemented and deployed; actual business/pricing policy still needs approval |
| M3 | Workspace Free/Paid store, module settings, per-workspace grants, entitlement history and expiry | Store, settings, grants, revoke and expiry command implemented/deployed; cross-source history and confirmed host scheduler execution remain open |
| M4 | Individual paid feature selections, one consolidated workspace invoice per billing cycle, verified Kashier payment, idempotent entitlement fulfilment, renewal and period-end cancellation | Implemented on main and CI-verified; feature-billing migration and app release are not yet production-confirmed. Sandbox E2E, tax/invoice policy and scheduler execution remain open |
| M5 | Renewal/grace/failed-payment policy, cancellation, refunds, add-on reporting and lifecycle operations | Partially implemented: fixed-term expiry and full-refund revocation exist; auto-renewal, dunning, partial-refund accounting, chargeback operations and add-on financial reporting remain open |
| M6 | Shared sellable modules (POS, packages, memberships, staff commissions, waiting list, resources, CRM, reports) | Product design/backlog; no full shared commercial module should be advertised as complete solely because a registry key exists |
| M7 | Eighteen business-type catalogs and domain workflows | Product design/backlog; implement one complete workflow at a time |
| M8 | WhatsApp/AI commercial packaging after audit of existing assistant/inbox capabilities | Product design/backlog; existing assistant/WhatsApp capabilities are not automatically purchasable module entitlements |

### Delivery rules
- Do not create module-specific applications. Extend the current modular monolith.
- Keep the six core modules stable and included in the base workspace experience.
- The current registry has ten keys: six core (`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`) and four optional (`payments`, `invoices`, `inventory`, `branches`). Registry presence does not prove each optional module has a complete operational UI/domain workflow.
- All eighteen business types currently receive the same six default core modules. Do not claim that type-specific module bundles have been configured until the mapping and impact are reviewed.
- Do not populate business-type restrictions or change production module modes/prices until affected-workspace impact and the commercial policy are approved.
- Keep live Paid sales disabled until Kashier sandbox success/decline/timeout/duplicate/late settlement/refund paths, real production catalog configuration and legal/commercial approval are evidenced.
- Deliver one shared module end-to-end, including schema, tenant isolation, permissions, audit, tests, UX and entitlement enforcement, before expanding the catalog broadly.
- Keep medical/dental modules behind a separate privacy/security and legal review.

See DOC/23 for the full module-by-business-type master catalog and current/proposed distinction.
