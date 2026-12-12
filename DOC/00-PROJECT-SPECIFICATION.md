# BookResa — Complete Product & Technical Requirements

Source of truth for the intended BookResa product and technical specification. This is a requirements document, not a live implementation report. Use DOC/15 for code-level status and DOC/17 for production verification; historical or planned statements here must not be read as proof that a feature is already deployed.

## Current commercial model decision — 2026-12-08

The approved target commercial model is the industry-based modular catalog documented in DOC/30. This supersedes the 2026-12-07 feature-only pricing direction as the final customer-facing model.

- Every new workspace selects an active business industry and receives a mandatory base subscription price configured for that industry.
- The Super Admin configures each industry's essential modules, optional modules, unavailable modules, currency, billing period and base price.
- Customers may select eligible additional modules. A module can be included in one industry and paid or unavailable in another.
- The regular total is the industry base price plus the effective prices of selected paid add-ons.
- The Super Admin can set a fixed final selling price for an industry/module group or apply an approved fixed/percentage discount. A lower final price is shown as a real discount; the final amount is what checkout and the invoice collect.
- The mandatory base subscription remains payable after the existing 14-day onboarding trial even when the workspace selects no add-ons, unless the Super Admin explicitly grants a complimentary exception.
- The target is one consolidated workspace invoice containing the base subscription, paid add-ons and group discount/final-price adjustment.
- No conventional fixed Starter/Team/Growth package selection is required. Legacy Plan/Subscription and ModulePurchase records remain for trial/history and already-started payment reconciliation.
- Existing entitlement and consolidated feature-invoice work is a reusable foundation, not proof that the industry base-price, group-pricing and unified invoice model is implemented.

Use DOC/30 for the core commercial rules and DOC/31 for the premium Catalog Studio, customer configurator, Custom Offers, dependency graph, capacity add-ons, industry switching and pricing intelligence. Use DOC/15 for code status and DOC/17 for production evidence.

## Project Name
BookResa

## Product
Business Booking SaaS Platform

## 1. Project Overview
BookResa is a Multi-Tenant SaaS Web Platform for small and medium-sized businesses that need to manage bookings, appointments, customers and services from one place.

The platform is one shared product, not a separate website or software system rebuilt for every company.

Core idea:
One Platform → Business creates Account → isolated Workspace/Tenant → choose Modules → own Dashboard → public Booking Page.

The platform must support a large number of Businesses without rebuilding the application per customer.

## 2. Target Customers
Small Businesses, Startups, Local Businesses, Small & Medium Businesses, Service-based Businesses and Businesses that manage appointments/bookings.

Examples: Clinics, Dental Clinics, Beauty Salons, Barbers, Gyms, Fitness Studios, Training Centers, Tutors, Consultants, Photography Businesses, Repair/Service Businesses, Small Agencies and similar businesses.

The product is not limited to individual businesses. A future Business can have multiple Employees, Services and Branches.

## 3. Core Concept — Workspace
Each Business gets an isolated Workspace inside BookResa.

Example:
BookResa → Ahmed Dental Clinic → Workspace
BookResa → Mohamed Barber → Workspace
BookResa → ABC Training Center → Workspace
BookResa → XYZ Consulting → Workspace

Every Workspace is isolated from every other Business.

## 4. Multi-Tenant Architecture
BookResa must be designed as a true Multi-Tenant SaaS application.

Each Business represents one Tenant.

Tenant-owned records must carry tenant_id where appropriate.

Example Booking fields:
id, tenant_id, customer_id, service_id, staff_id, date/starts_at, start/end time, status, payment_status.

The backend determines the current Tenant from the authenticated user's membership/context. A tenant_id coming from the frontend is never trusted as authorization.

Cross-Tenant Data Access must be blocked for URLs, request parameters, forms and API-like calls.

## 5. User Types and RBAC
### Platform Admin
Platform-level user outside tenant ownership. Can view/manage Businesses, Users, Plans, Subscriptions, Platform Payments/Revenue, Usage, Reports, Platform Settings, suspension/activation and Support.

### Business Users
Business users operate inside one tenant/workspace and are governed by RBAC.

Business roles:
- Owner — full tenant management within granted platform/module limits.
- Manager — broad business operations.
- Receptionist — bookings, customers and calendar operations.
- Staff — own schedule, assigned bookings and allowed booking status operations.

Permissions are enforced server-side. The frontend may hide unavailable actions, but UI visibility is not an authorization boundary.

## 6. Business Registration Flow
Register → Verify Account → Create Business → Select Business Type → Set Services → Set Working Hours → Add Staff → Workspace Ready. Core modules are enabled automatically from the business type; optional modules are managed later from workspace settings.

The 14-day onboarding trial provides an initial free exploration period. After it ends, core workspace operations remain included; paid optional features require a valid feature entitlement and are governed by the consolidated workspace invoice. Legacy subscription records are retained for trial and historical compatibility, not as a new customer-facing package purchase.

## 7. Business Profile
Each Business has Business Name, Logo, Cover Image, Description, Business Type, Phone, Email, Location, Address, Social Links, Working Hours and Booking URL.

Examples: platform.com/ahmed-clinic or platform.com/ahmed-clinic/book.

## 8. Modular Workspace
After Business creation, the Owner selects the modules needed by the Business.

Core modules: Appointments, Calendar, Customers, Services, Staff and Notifications. Optional features (for example Payments, Invoices, Inventory and Branches) appear in the Feature Catalog according to global activation and business-type eligibility.

Dashboard module access is determined by core inclusion or the feature's source-backed entitlement, tenant module state and user permissions. Legacy Included Only snapshots are compatibility behavior, not the new customer purchase model.

## 9. Core Modules — Services
Business Owner can create, edit, delete, price, duration, buffer time and enable/disable services.

Example: Haircut — Price 150 EGP — Duration 30 minutes — Buffer 10 minutes.

## 10. Staff Management
Business Owner can add/edit/remove staff, assign services, set working hours, days off and individual availability.

Example: Ahmed Monday 10:00–18:00; Mohamed Monday 14:00–22:00.

## 11. Working Hours
Business controls working days, opening/closing times, breaks, holidays and special working hours.

Staff schedules and exceptions are also supported.

## 12. Booking Engine
Booking Engine is a Core Service.

Availability depends on Business Working Hours, Staff Working Hours, Service Duration, Buffer Time, Existing Bookings, Days Off, Holidays, Special Working Hours, Booking Rules and Tenant/Business Timezone.

Double Booking must be prevented even for concurrent requests.

Frontend availability is advisory only. Database transaction/locking is authoritative.

## 13. Customer Booking Flow
Public flow:
Business → Service → Staff when applicable → Date → Available Time → Name → Phone → Email according to Business settings → Payment according to policy → Confirmation → Booking Reference.

Phone is required by the current public booking contract. Email is optional by default and becomes required only when Business booking settings require it. Customer account creation is not required.

Customer Account is not required by default.

## 14. Public Booking Page
Each Business has a public booking page showing Business Name, Logo, Description, Services, Prices, Staff, Available Times, Location, Contact Information and Book Now.

The page is responsive, mobile-first, Blade server-rendered and optimized for low latency and SEO.

## 15. Calendar
Views: Day, Week, Month.

Booking cards show Customer, Service, Staff, Start Time, End Time, Status and Payment Status.

Management actions include Confirm, Cancel, Reschedule, Complete and No-show where the current booking lifecycle and user permission allow the transition.

## 16. Booking Status
Booking statuses: Pending, Confirmed, Completed, Cancelled, Rescheduled, No-show.

Payment statuses are separate: Unpaid, Partially Paid, Paid, Refunded.

## 17. Customer Management
Every Business has a Customer Database.

Customer Profile: Name, Phone, Email, Total Bookings, Completed Bookings, Cancelled Bookings, No-shows, Total Spent, Upcoming Booking and Booking History.

## 18. Payments
Two separate financial contexts:
1. Platform Subscription Payment: Business Owner → BookResa.
2. Business Customer Payment: Customer → Business.

Payment architecture must support Full Payment, Deposit and Pay Later as product requirements.

**Current implementation status (checked against the application code on 2026-12-01; see DOC/06 for the payment contract):** each workspace can configure accepted booking payment as offline only, online only or both in the Business profile. The preference is stored in the existing profile booking-settings JSON and enforced by the public booking form and backend validation. The platform-wide `centralized_booking_payments_enabled` setting is the global gate for online checkout. If it is off, online-only workspaces cannot accept new bookings, while workspaces that accept both can continue with cash at the business. The current online checkout uses the platform's Kashier account and charges the full service price. **Online deposit/partial-upfront checkout is not implemented.** The product-level Full Payment/Deposit/Pay Later target above is not the same as the current checkout capability.

BookResa owns a provider-neutral Payment Core. MVP provider is Kashier. Future gateways such as Stripe, Paymob, Fawry or others must be addable without rewriting Booking, Subscription or Billing.

Provider-specific code stays under Infrastructure/Payments. Domain services depend on a PaymentGateway contract, never on a gateway SDK.

Kashier lifecycle: Create Payment/Session → secure checkout → webhook → verify signature → idempotency check → persist result → update Booking/Subscription → queue notifications.

Browser redirect alone does not confirm payment.

## 19. Subscription System
Supported billing periods may include Monthly, 3 Months, 6 Months and Yearly.

Subscription fields: Business/Tenant, Plan, Start Date, End Date, Status, Price and Payment Status.

Statuses: Trial, Active, Expired, Suspended, Cancelled.

Historical subscription/billing records preserve the pricing inputs used at calculation time.

## 20. Unique-Customer Usage Meter (Separate from Booking Commission)

Each plan stores an included number of unique customer profiles. Example: Plan 299 EGP/month, Included Customers 20, Current Customers 27, Additional Customers 7.

The included-customer limit is a customer-usage metric. It is **not** the monthly free-booking allowance and must not determine commission eligibility under the target booking-commission model.

**Current implementation/product-direction status (checked against main on 2026-12-01; see DOC/07):** the application counts unique customer profiles and the over-limit count, but `CalculateSubscriptionUsage` returns `additionalCustomerPriceMinor = 0` and `usageChargeMinor = 0`; the Plan Admin save path stores `additional_customer_price_minor = 0`. The Plan Admin UI says additional-customer surcharges are replaced by booking commissions. The surcharge is disabled/superseded unless a future product decision explicitly re-approves it. Do not infer that a charge is collected just because its legacy database fields remain.

## 21. Customer Count Definition
Customer = Unique customer profile inside the Workspace/Tenant.

If Ahmed books 10 times: Customers = 1, Bookings = 10.

Customer usage must never equal booking count and the same customer must not be counted twice within one Business.

Initial identity strategy should normalize customer phone data to avoid obvious formatting duplicates.

## 22. Usage Metering and Billing Status

The workspace exposes current unique-customer count, included customer limit and additional-customer count. The legacy specification described an additional fee and estimated total, but the current runtime returns a zero usage charge and the Plan Admin save path fixes the extra-customer price at zero.

Do not display an additional-customer surcharge as payable/collected in the current implementation. The intended BookResa booking commission is calculated from qualifying bookings per workspace/calendar month, not from the number of unique customer profiles; see Section 48 and DOC/21.

## 23. Admin Pricing Control

Platform Admin can change plan price, included-customer limit, billing period and features/modules included in a plan.

The legacy `additional_customer_price_minor` field remains in stored plan/subscription snapshots, but the current Plan Admin controller writes it as zero and does not expose it as an editable pricing control. Do not re-enable this surcharge implicitly while implementing booking commissions.

## 24. Subscription Upgrade / Downgrade
Business can Upgrade, Downgrade, Renew and Cancel.

Downgrade policy must be explicit and configurable.

Example: 35 customers on a plan with 20 included does not delete customers.

Recommended MVP default: downgrade takes effect at the next billing boundary. An over-limit workspace may continue creating customer profiles or be restricted by the configured customer-creation policy; that choice does not create an extra-customer fee in the current implementation. Booking commissions follow the separate policy in Section 48.

## 25. Notifications
Customer: Booking Confirmation, Cancellation, Reschedule, Appointment Reminder.

Business: New Booking, Cancellation, Payment Received, Subscription Expiry, Usage Threshold/Limit/Over-limit Warning.

Use Laravel Notifications and queues where asynchronous delivery is appropriate. Database and email delivery are supported for the current billing/usage notification flows.

## 26. Usage Notifications
Before limit: approaching warning.
At limit: included limit reached.
After limit: show the additional-customer count and the active customer-creation policy. The current extra-customer surcharge is disabled; booking-commission status must be shown separately once the monthly booking policy is implemented.

## 27. Business Dashboard
Show Business Name, Today's Bookings, Upcoming Bookings, Today's Revenue, Customers, Employees, Subscription Status and Customer Usage.

Example: Customers 17/20, Bookings Today 12, Revenue Today 2,400 EGP, Subscription Professional, Expires 20 Dec.

## 28. Platform Admin Dashboard
Sections: Businesses, Users, Plans, Subscriptions, Payments, Usage, Bookings, Reports, Support and Settings.

Metrics: Total Businesses, Active Businesses, Trial Businesses, Expired Businesses, Total Subscriptions, Monthly Recurring Revenue, Customer Usage and Businesses Over Customer Limits. Additional-customer surcharge revenue is currently zero; booking-commission totals must be added and labelled by financial state only after the target policy and ledger are implemented.

## 29. Business Isolation
Strict Tenant Isolation is mandatory.

Example: Ahmed Clinic customers Ahmed, Mohamed and Sara must never be visible to Mohamed Barber.

Backend must prevent cross-tenant access even if a user manipulates URL IDs, request fields or tenant_id.

## 30. Security Requirements
Secure Authentication, Password Hashing, HTTPS, RBAC, Tenant Isolation, Server-Side Authorization, Input Validation, Rate Limiting, Secure Sessions/Tokens, Audit Logs, Database Backups, Error Logging and Secure Payment Integration.

Also required: CSRF protection for browser forms, safe file validation, payment webhook signature verification, payment idempotency and no raw card PAN/CVV storage.

## 31. Responsive Design
Support Desktop, Laptop, Tablet and Mobile.

Public Customer Booking Page is mobile-first.

Initial UI themes: Light Mode and Dark Mode.

## 32. MVP
The current MVP release scope includes the operational platform already defined by this specification:

Must Have:
Authentication, Business Creation, Workspace, Business Profile, Services, Staff, Working Hours, Calendar, Availability, Bookings, Customers, Public Booking Page, Booking Notifications, Subscription, Customer Usage Tracking, Payments, Platform Admin Dashboard and basic Reports.

Payments in the MVP use the provider-neutral PaymentGateway architecture with Kashier as the current online provider. The product-level target remains Full Payment, Deposit and Pay Later. **Current booking behavior is cash at the business or full-price online checkout**, subject to the workspace preference and the platform-wide online-payment gate. Online deposit/partial-upfront checkout and a separate Pay Later checkout mode are not implemented. Real Kashier sandbox end-to-end verification remains a release gate until completed against the real test environment.

Later / Post-MVP:
Invoices, additional payment providers beyond the current MVP provider, WhatsApp, SMS, Multiple Branches, Inventory, Recurring Bookings, CRM, Mobile App, Advanced Analytics, advanced tax/invoicing capabilities and other premium modules.

Localization, themes, SEO, security, tenant isolation and scalable architecture are MVP foundations, even when some production hardening tasks are completed separately.

## 33. Recommended Technical Architecture
Frontend: Blade + Alpine.js + Tailwind CSS + Vite.

Backend: Laravel application with Authentication, Tenant Management, RBAC, Booking Engine, Availability Engine, Customer, Services, Staff, Calendar, Payment Core, Subscription, Usage Billing, Notifications, SEO and Reporting modules.

Database: MySQL 8.x.

Performance layer: Redis-ready Cache/Queues/Locks and OPcache in production.

Architecture style: Modular Monolith.

Booking Engine and Tenant Management are Core Services.

## 34. Important Technical Principle
Do not build Clinic Website, Barber Website or Gym Website implementations.

Build Core Platform + Tenant + Configurable Modules.

Business Type is used for onboarding defaults, recommended modules and configuration. It never creates a separate application implementation.

## 35. Future Scalability
Support Multiple Branches, Multiple Locations, More Staff, More Services, More Customers, More Business Types, Additional Modules, API, Third-party Integrations and Mobile Applications without a fundamental core redesign.

## 36. Product Goal
The goal is not merely an Online Booking Website.

BookResa is a Business Management Workspace for Small and Medium Service Businesses.

Businesses create a workspace in minutes, operate bookings, manage customers/services/staff, use the calendar and expand through modules.

## 37. Basic User Journey
Business Owner → Create Account → Create Business → Choose Business Type → Start 14-Day Trial → Explore Core and Optional Features → Select Paid Features if needed → Configure Workspace → Add Services → Add Staff → Set Working Hours → Publish Booking Page → Customers Start Booking → Business Manages Bookings → Pay One Consolidated Feature Invoice per Billing Cycle.

## 38. Core Business Model

- **Current product billing model:** new workspace commercial billing is based on individual paid feature selections and a consolidated workspace invoice. Legacy subscription payments remain separate for historical records and the 14-day trial. Customer booking payments remain a distinct payable/financial context.
- **Unique-customer usage meter:** retain the customer count and included-customer limit as separate subscription/workspace metrics. The old specification's extra-customer surcharge is disabled in the current runtime, and the current Plan Admin UI says it is replaced by booking commissions.
- **Booking commission policy:** the monthly policy in Section 48 is implemented in code on `main`: a separate per-workspace/month qualifying-booking counter, default 1,000-booking allowance, default 10% rate on eligible excess bookings and an independent enable switch that defaults off. It is not calculated from customer-profile ordinal or the subscription customer limit. See DOC/15 and DOC/21 for code-level details and DOC/17 for production gates.
- **Future opportunities:** optional premium modules and any additional fee model explicitly approved in a future product decision.

Do not report the old customer surcharge or booking commission as revenue collected merely because policy/allocation or ledger code exists. Cash remittances and workspace payouts are manual records of externally completed transfers; production migration, end-to-end reconciliation and provider/legal approval remain release gates.

## 39. Required Pre-Production Agreement
Before production code, agree on:
1. System Architecture
2. Database ERD
3. User Roles & Permissions
4. API Structure
5. Booking/Availability Logic
6. Multi-Tenant Strategy
7. Subscription Architecture
8. Usage Billing Logic
9. Security Plan
10. Deployment Architecture
11. Backup Strategy
12. Development Timeline
13. MVP Development Cost
14. Post-MVP Development Cost

## 40. Short Developer Definition
BookResa is a multi-tenant SaaS platform for small and medium-sized service businesses. Each business creates an account and receives an isolated Workspace inside BookResa.

The workspace is configurable and modular. Businesses activate tools such as services, staff, customers, calendar, appointments, payments, notifications and reports.

Each business receives a public booking page that customers can use without necessarily creating an account. Customers choose service, staff, date and available time, provide contact details, optionally pay, and receive a Booking Reference.

Plans define an included unique-customer limit used for usage visibility and customer-creation policy. The legacy extra-customer surcharge is currently disabled: the runtime returns zero usage charge and the current Plan Admin UI says the surcharge is replaced by booking commissions. The separate monthly booking-commission policy in Section 48 is implemented in code on `main`; its allowance is based on qualifying bookings, not the included customer limit. Its production migration/deployment, reconciliation and external funds-flow gates remain separate.

BookResa must be a true multi-tenant system with strict tenant isolation, RBAC, scalable booking/availability logic and modular architecture.

## 41. Agreed Technical Baseline
Framework: Laravel 13.
PHP: 8.4.
Database: MySQL 8.x.
Frontend: Blade, Alpine.js, Tailwind CSS, Vite.
Architecture: Modular Monolith.
Tenancy: Shared MySQL database with tenant_id.
Authentication: Laravel/Fortify.
RBAC: spatie/laravel-permission.
Audit: spatie/laravel-activitylog.
Sitemap: spatie/laravel-sitemap.
Image processing: intervention/image.
Testing: Pest.
Static Analysis: Larastan.
Formatting: Laravel Pint.
Development debugging: Debugbar only in development.
Performance: OPcache + Redis-ready cache/queues/locks.
Payments: Provider-neutral PaymentGateway; MVP Kashier.
Languages: Arabic + English.
Directions: RTL + LTR.
Themes: Light + Dark.
SEO: title, description, canonical, hreflang, Open Graph, social image, JSON-LD, sitemap and robots.txt.

## 42. Performance Principles
Performance is a first-class architecture requirement.

Use Blade SSR, minimal JavaScript, Alpine.js for local interaction, optimized MySQL queries, composite indexes, eager loading, pagination, targeted SELECT fields, no N+1, smart caching, queues, Redis in production and OPcache.

Do not use stale cache as authoritative availability.

Heavy or non-critical work must be queued.

Public booking pages receive the highest performance priority.

Octane/FrankenPHP is an optional future optimization after real measurement, not an MVP requirement.

## 43. Localization, Theme and SEO
Initial locales are Arabic and English.

Arabic is RTL; English is LTR.

Public/business content can support localized names/descriptions.

Light/Dark are first-class UI modes using centralized design tokens.

SEO targets public pages. Private Dashboard/Admin pages are non-indexable.

Public pages support metadata, canonical URLs, hreflang, Open Graph, JSON-LD, sitemap and robots.txt.

## 44. Payment Gateway Architecture
Application domain depends on PaymentGateway abstraction.

Provider adapters live under Infrastructure/Payments.

BookResa Booking, Subscription and Billing never import Kashier classes directly.

Kashier is the first provider. Adding another provider must require a new adapter, configuration and tests rather than a rewrite of the core domains.

Webhooks must be authenticated, idempotent and fast. The webhook result is the trusted payment state.

## 45. Package Philosophy
Prefer Laravel-native functionality first.

Use only focused external dependencies with clear value.

Planned runtime packages: Fortify, Spatie Permission, Spatie Activitylog, Spatie Sitemap and Intervention Image.

Development tools: Pest, Pest Laravel plugin, Larastan, Pint and Debugbar.

Not planned for MVP without a new requirement: stancl/tenancy, Cashier, Livewire, Jetstream, Passport, Scout, Media Library, GraphQL, microservices and multiple frontend frameworks.

## 46. Local and Production Environment
Local development target: Windows + Laravel Herd + PHP 8.4 + MySQL.

BookResa local application URL: http://bookresa.test/

Redis is optional locally but supported by the production architecture.

Production target: web server/Nginx + Laravel/PHP + MySQL + Redis + queue workers + scheduler + persistent storage + HTTPS + OPcache.

Backups must include database and important files, with retention, offsite copies and restore testing.

## 47. Documentation Rule
The DOC folder is the single source of truth for BookResa product, architecture, UX and release decisions.

Hierarchy:
1. This document defines the overall product and technical contract.
2. Other numbered DOC files refine a specific domain.
3. DOC/15 records implemented backend status.
4. DOC/17 records production release readiness.
5. DOC/18 records the frontend design and execution contract.

When implementation changes an agreed behavior, update the existing relevant DOC first. Do not create duplicate documentation for the same subject.

## 48. Monthly booking commission policy clarification (updated 2026-12-01)

The booking commission model uses its own monthly booking counter. Each workspace has a default allowance of 1,000 qualifying bookings per calendar month; the default commission rate is 10% on eligible excess bookings. Super Admin controls the allowance, rate and an independent commission-enabled switch. The switch is off by default. A repeated customer can create multiple bookings and therefore consume multiple monthly booking slots; unique-customer count remains a separate subscription/usage metric. The additional-customer surcharge remains disabled and is not reintroduced by this policy.

**Current code status:** monthly booking allocation, online-payment commission reconciliation, workspace cash collection/refund records and platform cash commission receivables/remittance records are implemented on main. Allocation is attached to the booking's first transition to confirmed, is workspace-timezone-aware and stores an immutable policy/amount/currency snapshot. Cash and online bookings use the same monthly count but separate funds ledgers.

**Important limits:** the code does not automate bank/provider transfers or marketplace split settlement. The cash ledger is not a full double-entry accounting system. Online booking checkout currently charges the full service price; deposit checkout is not implemented. Real provider sandbox verification, provider/legal approval, production migration/deployment verification and backup/restore evidence remain release gates.

DOC/21-BOOKING-COMMISSION-AUDIT-AND-IMPLEMENTATION-PLAN.md contains the historical audit and the authoritative current implementation snapshot. DOC/15 tracks code implementation; DOC/17 tracks production readiness. A feature must not be called production-ready until deployment and operational evidence exist.

## 49. Modular workspace entitlements and business-specific catalogs — 2026-12-06

BookResa now has a code-level entitlement foundation for optional workspace modules. The implementation baseline is `222762a002aa5902254d2c9a99eeb76b36a50f3c`; its migration was applied in production on 2026-12-06.

### Implemented foundation
- Module pricing modes: `included_only`, `free`, `paid`, `admin_only`.
- Entitlement sources: `free_catalog`, `admin_grant`, `paid_addon`.
- Entitlement statuses: `pending`, `active`, `suspended`, `revoked`, `expired`.
- Module price records, module/business-type mapping records and tenant entitlement records.
- Access evaluation for global activation, business-type eligibility, tenant module enablement, subscription snapshots and active entitlements.
- Free-catalog activation, reason-required administrative grant and revocation service operations.

All existing module records default to `included_only`; the release does not convert optional modules to paid. The migration adds infrastructure, not a user-facing marketplace.

### Product catalog direction
BookResa currently registers eighteen service-business types: clinic, dental clinic, beauty salon, barber, gym, fitness studio, training center, tutor, consultant, photography, repair service, agency, physiotherapy center, veterinary clinic, spa & wellness, nutrition & dietetics, automotive service and home services. The six added categories use the shared six-core appointment/service-booking baseline; this is not a claim that their specialist workflows are implemented. The Master Module Catalog in DOC/23 separates registered categories from proposed shared and vertical capabilities.

Per-business-type module mappings and differentiated specialist workflows are not yet configured. The current business-type seeder assigns the same six core default modules to all eighteen types; configure and test industry-specific eligibility and operational workflows before marketing specialist packages. The seeder now preserves any existing Super Admin deactivation when rerun.

DOC/23 is the detailed source of truth for the current registry, entitlement behavior, schema, proposed business-specific catalog, commercial rules and implementation sequence. DOC/15 remains the code implementation checklist and DOC/17 records verified production state.
