# BookResa — SaaS Super Admin Control

## Latest source and production checkpoint — 2026-12-12

Application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` is deployed on Hostinger. CI [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) passed with 858 passed, 1 skipped and 5,340 assertions. The nine pending production migrations were applied and migration-history count reached 101. The deployment verifies current platform/module catalog and billing schema, but it does not prove every Super Admin screen, permission flow, grant, pricing change or catalog publication has been manually smoke-tested on production. See DOC/33.

## Purpose

BookResa has two separate administration layers:

- **Workspace Owner / Manager** — manages one business workspace and its day-to-day operations.
- **SaaS Super Admin** — platform-level authority owned by the BookResa SaaS operator.

The active PlatformAdmin account is the SaaS Super Admin authority in the current architecture.


## Approved industry-based commercial catalog — 2026-12-08

The approved target is industry-based modular billing, not a conventional package/plan catalog. Every new workspace has a mandatory base subscription price determined by its selected active industry. The Super Admin configures the industry's essential, optional-free, optional-paid, admin-only and unavailable modules, global and industry-specific module prices, and a final group price or discount. The customer selects eligible add-ons; the target invoice includes the industry base, paid add-ons and any group-price adjustment. The existing 14-day onboarding trial remains. See DOC/30 for commercial rules and DOC/31 for premium Catalog Studio and customer experience requirements.

Super Admin controls remain:
- Configure module names/descriptions, global activation, pricing mode, eligible business types and versioned prices.
- Grant an active optional feature to a specific workspace without charging it, with actor, reason and optional date window.
- Revoke the Admin Grant with a reason and audit record.
- A current grant stops future paid renewals for that feature. If the paid feature has an open invoice or current paid period, its financial history is preserved; renewal stops at the correct boundary.
- Global availability and eligibility remain server-side constraints. UI visibility is not an authorization boundary.

The Workspace bulk module-update form, legacy plan mutation actions and standalone ModulePurchase checkout route are retired from the new customer flow. Those routes redirect to Features & Billing without creating or mutating a new plan purchase, subscription or standalone purchase. Existing Plan, Subscription, ModulePurchase and Payment rows remain for history and already-started provider reconciliation.

Production read-only audit on 2026-12-08 found the workspace feature-billing migration recorded as Ran and all four workspace feature-billing tables present; those tables contained zero rows. This verifies schema presence only, not live invoice/checkout/settlement E2E, scheduler operation or commercial readiness. See DOC/15 and DOC/17 before any release.


## Super Admin scope

A Super Admin can operate across the entire platform:

### Workspace control
- view and search all workspaces
- open a dedicated Workspace Overview with business, owner, members, subscription, usage and recent activity
- inspect business type, status and workspace activity
- activate or suspend a workspace
- open any workspace directly
- manage workspace modules
- suspend/activate workspace members directly from the workspace overview
- suspend/activate an eligible workspace subscription directly from the workspace overview
- enter suspended workspaces for operational control

### Workspace operations
When operating inside a workspace, Super Admin can use the existing workspace UI and routes to manage:

- Dashboard
- Calendar
- Bookings
- Scheduling and availability
- Services
- Staff
- Customers
- Payments
- Billing/subscription
- Reports
- Notifications
- Business profile/settings
- Workspace modules

The platform administrator does not need a separate duplicate version of each tenant screen.

## Access model

### Tenant isolation remains the default

Normal users must have an active membership in the requested workspace.

### Super Admin exception

An active PlatformAdmin may explicitly open any workspace by slug, including a suspended workspace.

The request still resolves a real Tenant and sets the normal CurrentTenant context. This keeps tenant-scoped queries and existing application services working as designed.

### Permission bypass

The Super Admin is allowed through tenant permission checks using Laravel's authorization Gate::before.

This is deliberately restricted to active PlatformAdmin records.

### Module/subscription bypass

Platform-level operation must not be blocked by a workspace's enabled-module or subscription state.

This allows the SaaS owner to inspect and repair a workspace even when:

- an optional module is disabled
- a workspace is suspended
- a subscription is expired or otherwise unusable

## UX

The Platform Admin console lives under /admin.

The workspace list provides:

- **Workspace Overview** — inspect and operate the workspace from one platform-level control page
- **Open workspace** — enter the selected tenant's normal workspace UI
- **Modules** — manage enabled modules
- **Suspend / Activate** — control workspace availability

When a Super Admin is inside a workspace, the workspace shell exposes a **Super Admin** return action back to /admin.

## Security rules

1. Only an authenticated, verified, active PlatformAdmin can access platform administration.
2. Normal users cannot use platform routes.
3. Normal users cannot enter another workspace through the Super Admin exception.
4. Super Admin access does not remove the CurrentTenant context; it selects the requested tenant explicitly.
5. Platform actions continue to use the application's existing audit logging where destructive or sensitive state changes occur.
6. Credentials and payment secrets never belong in source control.

## Performance rules

The Super Admin permission check must not create repeated database queries for every authorization call on a page.

The current implementation reuses the loaded platformAdmin relation when available.

The design intentionally reuses existing workspace controllers and views instead of building a second administrative copy of every operation screen.

## Operational recommendation

Use the platform console as the control center:

/admin → choose workspace → Open workspace → perform the required operation → Super Admin → return to platform console.

For normal business operation, workspace owners and staff continue using their own workspace permissions.

## Commission policy and finance controls — current implementation

The platform commission policy is separate from online-payment availability and subscription customer usage:

- Default free allowance: 1,000 qualifying bookings per workspace/calendar month.
- Default policy rate: 10% (1,000 basis points) on eligible bookings after the allowance.
- Allocation is created on a booking's first transition to confirmed, using the workspace timezone. Retries and reschedules do not allocate another ordinal.
- Each booking allocation stores the policy/rate/amount/currency snapshot. Historical allocations are not silently rewritten by later settings changes.
- A dedicated commission-enabled switch is independent of centralized_booking_payments_enabled and defaults to **off**.
- Both cash and online bookings receive a monthly booking allocation. Subscription included_customer_limit continues to measure unique customer usage and is not reused for monthly booking allowance.

### Cash commission and collection

Workspace cash collections/refunds are recorded as auditable events in booking_cash_movements. Amounts are limited by the remaining booking balance and by the net cash actually collected. The platform commissions screen exposes cash commission receivables. Finance can record a received or refunded remittance with a required external transfer reference in booking_commission_remittances.

These are manual records of money received or sent outside the application. They do not initiate transfers, provide marketplace split settlement or constitute a full double-entry accounting system.

The older 2026-10-20 audit text describing customer-profile ordinals and a 5% commission fallback is historical and has been superseded by the current monthly booking allocation code on main. See DOC/06, DOC/15 and DOC/21 for the detailed behavior and release gates.

## Verification

The automated test suite covers:

- Super Admin access to a workspace without membership
- Super Admin access to suspended workspaces
- Super Admin access when tenant modules are disabled
- regular user isolation from other workspaces
- existing tenant permission/module restrictions for non-platform users

Production deployment must still verify the actual infrastructure release gates documented in DOC/17-PRODUCTION-READINESS.md.

## Platform operations foundation

The platform console now includes a dedicated **Platform Command Center** with:
- workspace/customer/user totals and 30-day growth signals
- subscription, trial, expiry and failed-payment signals
- currency-separated MRR and revenue views
- recent workspace operations
- recent security activity

Each Workspace Overview acts as a **Workspace 360** control surface and now includes:
- complete member lifecycle controls
- direct impersonation of an eligible verified workspace member
- recent workspace security activity
- direct filtered access to platform audit records

### Impersonation safety

Impersonation is session-bound and reversible:
- only active PlatformAdmin accounts can start impersonation
- the target must be an active member of the selected workspace
- the target email must be verified
- active PlatformAdmin accounts cannot be impersonated
- the original active PlatformAdmin must still exist when returning
- start/stop events are written to the security audit trail

### Security center

The platform security console exposes:
- current platform administrator 2FA configuration status
- 2FA status for every platform administrator
- recent security events

Platform admins can manage their own TOTP enrollment from **Admin → Account security**:
- Enrollment, QR-code display, code confirmation, recovery-code rotation and disabling all require recent password confirmation through Fortify.
- Once an administrator confirms setup, Fortify requires the authenticator challenge during subsequent logins.
- Two-factor authentication is available but is **not mandatory for every platform administrator** in the current policy. Enforcing it globally is a separate access-policy decision and must be enabled deliberately after all active administrators have enrolled.
- Passkeys remain disabled until registration, account management and end-to-end verification are implemented.

### Audit console

The Activity Log console supports filtering by:
- workspace
- platform administrator
- action/search text
- date range

Audit entries include request context where available, including IP address, route and user-agent, while existing tenant context is attached automatically when a current workspace is active.


## Super Admin 2.0 control plane

The platform control plane now also provides:

- Flexible platform administrator roles: Super Admin, Operations Admin, Finance Admin, Support Admin, Security Admin and Read Only.
- Additive per-admin custom platform permissions.
- Platform user security operations: profile update, password reset with session revocation, email verification, session revocation and 2FA reset.
- Finance operations: payment detail inspection, provider verification and full provider refund.
- Customer operations: platform-level contact updates and VIP state.
- Workspace lifecycle safety: archive with soft delete and explicit restore.
- Full support conversations between workspace members and BookResa support.
- Platform broadcast center for all active workspace members or a selected workspace.
- System Health center covering database, cache, storage, web OPcache visibility, queue counts, failed jobs, sessions, support backlog and local backup visibility.
- Audit CSV export with bounded records and spreadsheet-formula injection protection.
- Global Module Catalog control, with core-module protection and optional-module global activation control.

Platform administrator access changes are restricted to a user with the super_admin role. Other platform administrator roles can manage the capabilities assigned to their operational scope without changing the platform administrator hierarchy.


## Unified command center integration — 2026-12-04

The platform dashboard now brings the existing operational domains into one read surface without duplicating their workflows:

- The monthly booking commission policy is shown with its enable state, free allowance and rate; allocation counts distinguish bookings within the allowance, beyond the allowance and actually eligible under the saved snapshot.
- Online commission reconciliation, cash commission receivables/remittances, workspace payout reservations and externally marked-paid payouts are summarized independently and grouped by currency.
- Cash receivables are derived from cash actually retained after refunds and net remittances. Any post-refund workspace credit remains visible instead of being silently netted against a different payout stream.
- Subscription revenue and online booking collections remain separate currency-grouped views.
- Active, suspended, expired and trial workspaces, trials ending soon, support backlog, failed payments and connected payment accounts are visible alongside Workspace 360 and recent security activity.
- The system-managed 14-day trial appears in the Super Admin plan catalog as read-only information. It is started after onboarding completion by the existing StartWorkspaceTrial action; it is not exposed as an ordinary selectable/editable plan.
- The legacy `/public/admin` address redirects to the canonical `/admin` console after platform authentication and authorization.

The command center does not initiate external transfers or replace the finance ledger, payment provider verification, support conversations, audit console or health checks. Sensitive financial breakdowns remain visible only to platform roles with finance-view permission; write-ledger shortcuts require finance-manage permission.

## Global module catalog and entitlement control — 2026-12-07

### Implemented in source commit `d0d7ebcf7ba46f00c3cc916192db48c00c910618`
- Global catalog route: `/admin/modules`.
- Localized English/Arabic module names and descriptions.
- Global activation state and enabled-workspace count.
- Core modules remain globally active, Included Only, and unrestricted across business types.
- Optional-module pricing modes: Included Only, Free, Paid and Admin Only. Paid mode can be selected only when the module has at least one active effective price.
- Business-type restriction toggle and explicit supported-business-type mapping.
- Versioned module price creation with amount in minor units, currency, billing period, start/end dates, active/effective/scheduled/inactive state, and soft deactivation (history retained).
- Validation for positive amount, supported billing periods, date ordering, active-price overlap, active business-type mappings and workspace access compatibility.
- Pricing-mode changes are blocked while enabled workspaces, usable subscription snapshots/legacy plan inclusions, or active entitlements rely on that module.
- Business-type restrictions are blocked when they would remove an enabled module from a current workspace.
- Global module settings and price create/deactivate actions are audit logged.
- Legacy module update requests that omit the newer catalog fields preserve the existing pricing mode and business-type mapping.

### Domain entitlement foundation
- Pricing modes: `included_only`, `free`, `paid`, `admin_only`.
- Business-type eligibility through `business_type_restricted` and `module_business_types`.
- Free catalog activation, reason-required admin grant, and grant revocation through `ModuleEntitlementService`.
- Tenant entitlement source, status, date window, financial snapshot and actor/reference data.

### Workspace module catalog — implemented in source
- Workspace settings route: `/workspace/{tenant}/dashboard/modules`.
- The catalog hides modules that are not eligible for the tenant's business type when a module restriction is configured.
- Eligible Free modules can be activated through an authenticated, `settings.manage`-protected, rate-limited POST route; the domain service validates the current mode and business-type eligibility and creates the entitlement.
- Module settings recognize active plan-included, Free Catalog, Admin Grant and Paid Add-on entitlements and show the corresponding access source for enabled choices.
- Saving module selections validates against the active subscription snapshot or a current entitlement rather than relying only on plan inclusion; core modules remain enabled.
- Free activation is audit logged. The Workspace UI is included in the application release deployed on 2026-12-12; a dedicated production screen/role smoke test is still required.
- Paid features appear in the Feature Catalog with effective currency/billing-cycle prices and are selected individually.
- A paid selection is included in the workspace's consolidated feature invoice; there is no standalone customer-facing ModulePurchase checkout.
- Invoice checkout is tenant-scoped and rate-limited; the server resolves the invoice payable and amount, and the verified Kashier webhook/signed return performs settlement.

### Per-workspace Super Admin grants — implemented in source
- On each workspace module page, Super Admin can grant an active optional module that is eligible for the workspace business type.
- Every grant requires a reason and records the acting administrator; start and end dates are optional.
- Duplicate currently active administrative grants for the same workspace/module are rejected.
- The screen displays up to the latest 100 Admin Grant records with source reference, module, reason, grant/revocation actor and effective dates.
- Revocation is limited to Admin Grant records, requires a reason, is scoped to the selected tenant and is audit logged. Free Catalog and Paid Add-on entitlements cannot be revoked through this Admin Grant route.
- Grant and revoke endpoints use the existing `workspaces.modules` platform permission and request throttling.
- Grant creation is serialized under a module-row lock and refuses a second current Admin Grant for the same workspace/module.
- This source implementation is included in the application release deployed on 2026-12-12; a dedicated production Admin Grant/revoke UI smoke test is still required.

### Automated entitlement expiry — implemented in source
- Artisan command: `modules:expire-entitlements`.
- Processes each tenant in its own current-tenant context and only targets active entitlements with a non-null `ends_at` that is due.
- Rechecks the row under `lockForUpdate` before changing status to `expired`, so a concurrent revoke or renewal is not overwritten.
- Stores `expired_at` and an expiration reason in metadata and records `module.entitlement_expired` in the audit log.
- Scheduled hourly with `withoutOverlapping`; access was already denied at the `ends_at` boundary before the persisted status transition.
- Super Admin history now distinguishes scheduled, effective, expired, revoked and suspended grants.

### Legacy ModulePurchase payment reconciliation — retained for existing records
- `module_purchases` stores the workspace/module/price reference, fixed amount/currency/term, immutable price snapshot, purchase reference and lifecycle status.
- Checkout reuses the existing polymorphic `Payment` model, `PaymentService` and centralized Kashier configuration; the amount is never accepted from the browser.
- Payment session creation occurs outside the purchase database transaction. A provider initialization failure retains the local purchase/payment and allows a retry against the same Payment idempotency key.
- Signed Kashier webhook processing reconciles provider order/session data and checks merchant, order reference, amount and currency before paid fulfillment.
- The signed browser return independently verifies the session server-side; it never activates an entitlement from browser status or query fields alone. Feature coverage exercises the signed return, provider session lookup and redirect to the owning Workspace.
- Platform payment verification and full-refund actions also synchronize purchases. A full refund revokes only the entitlement tied to that purchase.
- Paid purchases create a `paid_addon` entitlement from the immutable snapshot and enable the workspace module. Additional one-time purchases extend the current fixed term; automatic renewal is disabled.

### Entitlement and add-on billing visibility
- Consolidated feature invoice history/search/status filtering/pagination is available through the platform Feature Invoices ledger.
- Cross-workspace Entitlement Ledger is available for Free Catalog, Paid Add-on, Trial Add-on and Admin Grant records, including effective state, workspace/module/source filters, search, actor/reason visibility and pagination. It is read-only and uses the existing entitlement rows; no history tables or grants are modified by the screen.
- Entitlement finance traceability links paid feature entitlements to their immutable consolidated invoice line and original workspace selection, including who selected it, when it was activated, the service period and cancellation state. It lists every tenant-owned provider payment attempt for consolidated invoices and retained legacy purchases, identifies the attempt that fulfilled access, and displays refund amounts. Trial Add-on records link back to their pre-invoice workspace selection. Every lookup is validated against the entitlement tenant and payable morph target; financial details are rendered only for administrators with `finance.view`. Free Catalog and Admin Grant rows are explicitly identified as no-charge.
- Invoice grace/dunning, tax/legal invoice presentation, partial-refund and chargeback accounting.
- Add-on revenue reporting separated from legacy subscription revenue and customer booking payments.
- Verify actual scheduler execution and complete the Kashier sandbox E2E matrix.
- Real Kashier sandbox evidence for success, decline, timeout, duplicate, late settlement and refund edge cases; complete this before enabling production module sales.

### Verification and deployment boundary
GitHub Actions [run 47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) passed on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045`: **674 passed, 1 skipped, 3,826 assertions**; PHPStan, full PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed.

The Feature Catalog, workspace feature-selection/invoice engine, Admin Grant renewal override and invoice payment synchronization are committed to GitHub `main` and CI-verified. Production read-only verification on 2026-12-08 confirmed the new workspace feature-billing migration is recorded as Ran and its four tables exist but are empty. No live paid-feature E2E or commercial release approval is implied. The legacy ModulePurchase records and previously deployed migrations are retained; see DOC/15 and DOC/17 for release status.

## Premium Catalog Studio and commercial control plane — target capabilities

DOC/31 defines the planned expansion of Super Admin control. The future control plane should provide:

- **Catalog Studio:** manage industries, base prices, module metadata, per-industry module classification and price overrides from one coherent control center.
- **Draft / Preview / Publish:** validate a complete catalog version, preview affected workspaces and price changes, require approval for sensitive changes, publish effective-dated versions and roll back by publishing a new version.
- **Group Pricing Studio:** simulate any industry/module configuration and preview regular total, applied group rule, discount and final amount before publication.
- **Smart Configuration Recipes:** create editable module recommendations for business goals without converting them into fixed packages.
- **Custom Offers:** create CRM-linked, expiring and auditable offers with secure one-time acceptance and sales attribution.
- **Dependency and Compatibility Graph:** define prerequisites, conflicts and industry rules; block invalid configurations and explain required costs before acceptance.
- **Capacity / Usage Products:** later support accurate usage meters, allowances, alerts, purchase bundles and customer-protective caps.
- **Industry Switching:** preview module, data and price consequences; preserve workspace data and paid periods.
- **Pricing Intelligence:** aggregated catalog adoption, offer conversion, attach rates, discounts and paid revenue reporting with currency and payment-state controls.

These are roadmap requirements, not current implementation claims. Catalog, pricing, grants, offers, publishing and industry changes must remain permissioned, audited, server-validated and tenant-safe. No AI or automation may publish prices, grant access or charge a customer without an authorized human action.

See DOC/23 for the existing module/entitlement foundation, DOC/30 for the authoritative commercial model, and DOC/31 for premium workflows and acceptance criteria.
