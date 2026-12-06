# BookResa — MVP Roadmap

This roadmap is the product delivery sequence. The detailed architecture lives in DOC/02, functional requirements in DOC/01, backend completion status in DOC/15, production release tasks in DOC/17, and the frontend execution/design contract in DOC/18.

## Phase 0 — Foundation
Laravel 13, PHP 8.4, MySQL, authentication foundation, Blade layout, Arabic/English locale, RTL/LTR foundation, light/dark foundation, tenancy foundation, RBAC foundation, module catalog and documentation.

## Phase 1 — Identity and Tenancy
Users, tenants, memberships, verification, TenantResolver/current tenant context, tenant isolation, roles and permissions and Platform Admin foundation.

## Phase 2 — Business Workspace
Business types, business profile, modules, tenant modules, services, staff profiles, service assignments, working hours and onboarding workflow.

## Phase 3 — Booking Engine
Customers, public business/booking page, service/staff selection, availability, booking lifecycle, calendar, booking reference, rescheduling and concurrency protection.

## Phase 4 — Billing and Usage
Plans, subscriptions, pricing snapshots, unique customer counting, usage charges, owner usage display, upgrade/downgrade/cancel/reactivate/renewal/expiry lifecycle and plan/module entitlement.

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

## Modular workspace roadmap — 2026-12-06

The entitlement foundation was delivered and deployed in release `222762a002aa5902254d2c9a99eeb76b36a50f3c`. This is a technical foundation only; it does not close the paid-module marketplace.

| Sequence | Deliverable | Status |
|---|---|---|
| M1 | Pricing-mode enums, price records, business-type mapping, tenant entitlement records, access service, free activation and admin grant/revoke | Implemented and deployed |
| M2 | Super Admin catalog controls for pricing mode, business-type eligibility and effective price history | Not implemented |
| M3 | Workspace module store with eligibility, Included/Free/Paid/Admin states and self-service free activation UX | Not implemented |
| M4 | Paid add-on purchase/payable, Kashier server verification, webhook idempotency and entitlement activation | Not implemented |
| M5 | Renewal, grace, failed payment, cancellation, refunds, expiry, audit and financial reporting | Not implemented |
| M6 | Shared sellable modules (POS, packages, memberships, staff commissions, waiting list, resources, CRM, reports) | Product design/backlog |
| M7 | Twelve vertical catalogs and domain workflows | Product design/backlog |
| M8 | WhatsApp/AI commercial packaging after an audit of existing assistant and inbox capabilities | Product design/backlog |

### Delivery rules
- Do not create module-specific applications. Extend the current modular monolith.
- Finish catalog administration, entitlement UX and paid lifecycle before marketing add-ons as purchasable.
- Do not add business-type restrictions until mapping data and the business-type-specific UI are configured and tested.
- Do not set a paid mode without a live effective price and a working verified payment path.
- Deliver one vertical module end-to-end, including permissions, audit, tests and UX, before expanding the catalog broadly.
- Keep medical/dental modules behind a separate privacy/security and legal review.

See DOC/23 for the full module-by-business-type master catalog.
