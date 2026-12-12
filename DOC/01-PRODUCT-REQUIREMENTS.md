# BookResa — Product Requirements

> **Commercial model update — 2026-12-08:** The approved target is an industry-based modular catalog (DOC/30), not fixed commercial packages. Every workspace has a mandatory base subscription price determined by its industry. The Super Admin controls each industry's essential/optional/unavailable modules, module prices and group final price/discount. The workspace selects eligible add-ons; base subscription plus selected add-ons and any group discount appear in one consolidated invoice. The 14-day onboarding trial and legacy billing records are retained during migration. This is an approved product direction, not a statement that the complete flow is implemented. DOC/31 specifies the premium Catalog Studio, editable configuration recipes, customer workspace builder, Custom Offers, module dependencies, capacity add-ons, industry switching and pricing intelligence that extend this commercial foundation.


## 1. Product definition
BookResa is a multi-tenant SaaS platform for small and medium-sized service businesses that need booking, appointments, customers and service management from one place.

It is one platform, not a separate application or website per business.

Each Business:
- creates an account;
- receives an isolated Workspace/Tenant;
- selects the modules it needs;
- configures services, staff and working hours;
- publishes a public booking page;
- manages customers, bookings and calendar activity;
- selects an active business industry with a mandatory base subscription price;
- receives the essential modules configured for that industry;
- chooses eligible optional modules from the industry catalog;
- sees the regular total, any Super Admin-configured group discount/final price and the actual amount due;
- receives the 14-day onboarding trial;
- pays one consolidated invoice for the industry base subscription and selected paid add-ons after the applicable trial/complimentary period;
- keeps customer counts separate from qualifying-booking commission calculations.

The older extra-customer surcharge requirement is superseded by the current product direction shown in Plan Admin: additional-customer surcharges are replaced by booking commissions. The runtime currently applies no extra-customer surcharge. The monthly booking-allocation and commission policy is now implemented in code on main; its cash collection and commission-remittance ledger is also present. Commission remains independently disabled by default, and production migration/provider/legal gates are separate. See DOC/15, DOC/17 and DOC/21.

## 2. Target customers
- Small businesses
- Startups
- Local businesses
- Small and medium businesses
- Service-based businesses
- Appointment/scheduled-service businesses

Examples: clinics, dental clinics, beauty salons, barbers, gyms, fitness studios, training centers, tutors, consultants, photography businesses, repair/service businesses, small agencies, physiotherapy centers, veterinary clinics, spas, nutrition practices, automotive service centers, home-service providers and similar appointment-led businesses. Specialist workflows remain vertical-specific product work, not an automatic consequence of selecting a category.

The product must support both solo owners and businesses with multiple employees/services, with future support for branches and multiple locations.

## 3. Core concept — Workspace
Each Business has a Workspace inside BookResa.

Example:
BookResa
→ Ahmed Dental Clinic → Workspace
→ Mohamed Barber → Workspace
→ ABC Training Center → Workspace
→ XYZ Consulting → Workspace

Workspaces are isolated. Business A cannot access Business B data.

## 4. Multi-tenant architecture
Every Business represents a Tenant in the MVP.

Tenant-owned records carry tenant_id where appropriate.

The backend resolves tenant access from authenticated user membership/context. The frontend is never trusted to choose a tenant as proof of authorization.

Cross-tenant data access must be prevented even when a user manipulates:
- URL IDs
- form fields
- request parameters
- API-like calls

## 5. User types and RBAC
### Platform Admin
Platform-level user outside tenant ownership. Can manage businesses, users, plans, subscriptions, platform payments/revenue, usage, reports, platform settings, suspension/activation and support.

### Business Users
Tenant members governed by RBAC:
- Owner — full tenant management within granted permissions/module limits.
- Manager — broad business operations.
- Receptionist — bookings, customers and calendar operations.
- Staff — own schedule, assigned bookings and allowed booking status operations.

The backend is the authorization source of truth. The frontend may hide unavailable actions but cannot grant access.

## 6. Registration/onboarding
Register → Verify Account → Create Business → Select Business Type → Set Services → Set Working Hours → Add Staff → Workspace Ready. Core modules are enabled automatically from the business type; optional modules are managed later from workspace settings.

## 7. Business profile
Business Name, Logo, Cover Image, Description, Business Type, Phone, Email, Location, Address, Social Links, Working Hours and public Booking URL.

Example public URL:
bookresa.com/ahmed-clinic
or
bookresa.com/ahmed-clinic/book

## 8. Modular Workspace
Business owners can choose needed modules.

Initial examples:
- Appointments
- Calendar
- Customers
- Services
- Staff
- Payments
- Notifications

Optional Feature Catalog examples:
- Payments
- Invoices
- Inventory
- Multiple Branches

The Dashboard should expose the workspace's enabled features and link to Features & Billing when a paid feature or invoice needs attention. Do not show package/plan purchase options to new customers.

## 9. Services
Create, edit, delete, set price, duration, buffer time and active state.

Example:
Haircut — 150 EGP — 30 minutes — 10-minute buffer.

## 10. Staff management
Add, edit, remove staff, assign services, define working hours, days off and individual availability.

## 11. Working hours
Business-level rules include working days, opening/closing times, breaks, holidays and special working hours.

## 12. Booking engine
Availability is calculated from:
- business working hours
- staff working hours
- service duration
- buffer time
- existing bookings
- days off
- holidays
- booking rules

Double booking must be prevented, including concurrent booking attempts.

## 13. Customer booking flow
Business → Service → Staff if applicable → Date → Available Time → Customer Name → Phone → Email according to business settings → Payment according to payment policy → Confirmation → Booking Reference.

Customer account is not required by default.

## 14. Public booking page
Displays business identity, description, services, prices, staff, available times, location/contact information and booking action.

It must be responsive and mobile-first.

## 15. Calendar
Day, Week and Month views.

Booking cards show customer, service, staff, start/end, booking status and payment status.

Actions:
Confirm, Cancel, Reschedule, Complete, No-show.

## 16. Booking statuses
Pending, Confirmed, Completed, Cancelled, Rescheduled, No-show.

Payment statuses are separate:
Unpaid, Partially Paid, Paid, Refunded.

## 17. Customer management
Customer profile includes name, phone, email, booking counts, no-shows, total spent, upcoming booking and booking history.

### Optional Customer Portal
Customers may create one central BookResa customer account after a booking by opening a time-limited signed link sent to the email address stored on that booking's customer profile. Booking remains guest-friendly; account creation is not required to complete a booking.

The customer account uses a separate authentication guard and identity table from Workspace owners, staff and Platform Admins. A verified claim links only the specific customer profile identified by the booking reference and tenant. A single customer account can link profiles from multiple Workspaces, but no profile or booking is visible merely because a phone number matches. A profile may be claimed by only one customer account.

The portal shows only explicitly linked profiles, their booking history, upcoming visits and net recorded payment totals grouped by currency (no cross-currency conversion). Email ownership is proven by the signed booking-email link; customer phone OTP is not enabled until a central phone-verification provider is configured. Customers without an email can still book but cannot claim a portal profile through this email-based flow.

## 18. Payments
Keep two business contexts separate:
1. Platform Subscription Payment — Business → BookResa.
2. Business Customer Payment — Customer → Business.

The payment architecture uses a provider-neutral gateway contract. MVP gateway: Kashier. Future providers must be addable without rebuilding Booking/Subscription/Billing.

MVP payment modes should support the architecture for full payment, deposits and pay-later flows.

## 19. Subscription system
Billing periods can include Monthly, 3 Months, 6 Months and Yearly.

Subscription fields include Business, Plan, Start Date, End Date, Status, Price and Payment Status.

Statuses:
Trial, Active, Expired, Suspended, Cancelled.

## 20. Unique-customer usage meter (not the commission basis)

Each plan stores an included limit for unique customer profiles.

Example:
Plan 299 EGP/month, 20 customers included, 27 current customers → 7 additional customers.

This count remains useful for usage visibility and any customer-creation policy. The current Plan Admin UI states that extra-customer surcharges are replaced by booking commissions; the current controller saves `additional_customer_price_minor = 0`, and the runtime usage calculator returns zero surcharge. Do not treat the old per-customer charge as active or re-enable it as a side effect of commission work.

## 21. Customer count definition
Customer = unique customer profile inside a Workspace/Tenant.

If one customer books 10 times:
Customers = 1
Bookings = 10

Customer usage is not booking count.

## 22. Usage metering status

The system exposes:
- current unique-customer count
- included customer limit
- additional-customer count

The current runtime sets the extra-customer fee and usage charge to zero, so those legacy fields must not be represented as a payable surcharge. The owner should see customer usage clearly, while the booking commission uses a separate monthly qualifying-booking counter once implemented.

## 23. Admin pricing controls
Platform Admin can change:
- plan price
- included customer limit
- billing period
- plan features/modules

The legacy `additional_customer_price_minor` field remains in stored plan/subscription data but the current plan-admin path saves zero and does not expose it as an editable control. Any future reactivation would require an explicit product decision, not an implicit part of the booking-commission change.

## 24. Upgrade/downgrade
Business can upgrade, downgrade, renew and cancel.

Downgrade behavior must be explicit and configurable. Existing customers are never deleted because of a plan limit.

Default recommended behavior: downgrade takes effect at the next billing boundary. Over-limit customer profiles remain measurable, and customer creation may be allowed or restricted according to policy; the current implementation does not charge an additional-customer surcharge. Booking commission follows its independent monthly booking policy.

## 25. Notifications
Customer:
- booking confirmation
- cancellation
- reschedule
- appointment reminder

Business:
- new booking
- cancellation
- payment received
- subscription expiry
- usage warning

## 26. Usage notifications
Before limit: approaching warning.
At limit: included limit reached.
After limit: show the additional-customer count and customer-creation policy. The extra-customer surcharge is currently disabled; booking-commission status is separate and is not implemented at the audit baseline.

## 27. Business dashboard
Show:
Business name, today's bookings, upcoming bookings, today's revenue, customers, employees, subscription status and customer usage.

## 28. Platform Admin dashboard
Show:
businesses, users, plans, subscriptions, payments, usage, bookings, reports, support and settings.

Metrics include business counts/statuses, subscriptions, recurring revenue, customer usage and businesses above limits. Additional-customer surcharge revenue is currently zero; booking-commission reporting must be added only with the new monthly policy and reconciled finance ledger.

## 29. Security/isolation
Strict tenant isolation, secure authentication, RBAC, server-side authorization, validation, rate limiting, secure sessions/tokens, audit logs, backups, error logging and secure payment integration.

## 30. Responsive design
Desktop, laptop, tablet and mobile. Public booking is mobile-first.

## 31. MVP
The current MVP scope includes:
Authentication, Business Creation, Workspace, Business Profile, Services, Staff, Working Hours, Calendar, Availability, Bookings, Customers, Public Booking Page, Booking Notifications, Subscription, Customer Usage Tracking, Payments, basic Reports and Platform Admin.

Payments are provider-neutral at the domain level and use Kashier as the current MVP provider. The product requirement targets Full Payment, Deposit and Pay Later. **Current implementation is narrower:** customers can pay cash at the business or use full-price online checkout; an online deposit/partial-upfront mode is not implemented. Subscription payments use the same provider-neutral Payment Core but remain a separate financial context from customer booking payments. See DOC/06-PAYMENTS.md for the implemented contract.

Later / Post-MVP:
Invoices, additional payment providers, WhatsApp, SMS, Multiple Branches, Inventory, Recurring Bookings, CRM, Mobile App, Advanced Analytics and complex tax/invoicing capabilities.

The current backend implementation may be ahead of some originally planned roadmap wording; this requirements document describes the agreed current MVP target, while `DOC/15-IMPLEMENTATION-CHECKLIST.md` records what is actually implemented and what remains.

## 32. Technical architecture principle
Core Platform + Tenant + Configurable Modules.

Do not create separate Clinic/Salon/Gym applications.

## 33. Future scalability
Support future branches, locations, staff, services, customers, business types, modules, APIs, third-party integrations and mobile apps without a fundamental core redesign.

## 34. Product goal
BookResa is a Business Management Workspace for small and medium service businesses, not only an online booking website.

## 35. Core business model

- **Current customer-facing billing path:** individual feature selection and consolidated workspace invoices. Legacy subscription payments remain for the 14-day trial and historical records, not as a new package-purchase flow.
- **Unique-customer metering:** track included/over-limit customer profiles, but the extra-customer surcharge is currently disabled and the Plan Admin UI says it is replaced by booking commissions.
- **Booking commission target:** 1,000 qualifying bookings per workspace/calendar month free, then a default 10% commission on eligible excess bookings. This is a target, not the current runtime behavior; see DOC/21.
- **Future opportunities:** optional premium modules and any additional fee model explicitly re-approved by product decision.

Do not report the old customer surcharge or new booking commission as collected revenue at the audit baseline.

## 36. Pre-production agreement
Before production code, agree on:
System Architecture, Database ERD, Roles/Permissions, API Structure, Booking/Availability Logic, Multi-Tenant Strategy, Subscription Architecture, Usage Billing, Security, Deployment, Backup, Timeline and Cost.

## 37. Business-specific module catalog and entitlements — 2026-12-06

BookResa uses one shared modular monolith. Business type determines recommended and eligible module choices; it must not create a separate application or duplicate core booking/customer/staff domains.

The eighteen current business-type keys are `clinic`, `dental-clinic`, `beauty-salon`, `barber`, `gym`, `fitness-studio`, `training-center`, `tutor`, `consultant`, `photography`, `repair-service`, `agency`, `physiotherapy-center`, `veterinary-clinic`, `spa-wellness`, `nutrition-dietetics`, `automotive-service`, and `home-services`.

The current six core keys are `appointments`, `calendar`, `customers`, `services`, `staff`, and `notifications`. The current optional module registry contains `payments`, `invoices`, `inventory`, and `branches`. All eighteen business types currently receive the same six core defaults. More specialized modules are a product roadmap, not proof of current implementation.

### Entitlement requirements
Every optional module must be governed by:
- global active state;
- optional business-type eligibility;
- tenant-level enabled state;
- one explicit pricing mode: Included Only, Free, Paid, or Admin Only;
- a valid source-backed entitlement or usable subscription snapshot;
- effective start/end dates and revocation state;
- an immutable price snapshot for paid access.

Administrative grants must capture actor, reason and optional expiry. A paid entitlement must only be created after server-side verification of the provider transaction. Browser redirects are not payment proof.

### Commercial boundary
The Feature Catalog, individual workspace feature selections, consolidated invoice engine, signed Kashier webhook/return settlement and Super Admin grant-overrides are implemented on main and CI-verified. The new workspace feature-billing migration and application release are not confirmed on production. The old standalone ModulePurchase checkout route redirects to Features & Billing; its records and settlement remain for history. See DOC/15, DOC/17 and DOC/23.

## 38. Vertical-specific product safeguards

- Clinic and dental records require purpose-built privacy, authorization, audit, retention, attachment and legal review before handling real clinical data.
- Tutor and training modules must handle student/guardian relationships and minors appropriately.
- Memberships and prepaid packages need explicit redemption, expiry, refund and transfer rules.
- Staff commissions are not the same as BookResa's platform booking commission.
- Shared stock, resource availability, payments and customer identities must not be duplicated across vertical modules.
