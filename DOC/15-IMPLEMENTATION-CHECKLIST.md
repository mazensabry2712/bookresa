# BookResa — Implementation Checklist

**Snapshot date:** 2026-12-07  
**Source branch:** main  
**Reviewed application-code baseline:** `d0d7ebcf7ba46f00c3cc916192db48c00c910618` (`Format module purchase checkout retry test`; catalog, Workspace Free/Paid catalog, Super Admin grants, expiry command and verified Kashier paid add-ons are included)

This checklist tracks code in the repository. It does not claim that code is deployed, migrations are applied to production, or provider/legal/operational steps have passed. Production verification is tracked separately in DOC/17.

## Foundation and platform

- [x] Laravel 13 / PHP 8.4 application baseline
- [x] Windows + Herd local development support
- [x] MySQL shared-database tenancy
- [x] Spatie Multitenancy current-tenant context
- [x] Tenant-owned model scopes and guarded writes/deletes
- [x] Active tenant membership resolution
- [x] Spatie Permission Teams for workspace RBAC
- [x] Platform Admin control plane, separate from workspace roles
- [x] Fortify authentication, password reset/update and email verification
- [x] Arabic/English locale and RTL/LTR foundation
- [x] Light/Dark theme foundation
- [x] Blade/Tailwind design tokens
- [x] Public SEO metadata, sitemap/robots and private-area noindex rules

## Business operations

- [x] Business types and onboarding
- [x] Workspace/business profile and localized content
- [x] Global module catalog and workspace module settings
- [x] Services and staff profiles
- [x] Service/staff assignment
- [x] Business hours, breaks, holidays and special working hours
- [x] Staff working hours, days off and availability
- [x] Customer create/update/list/history
- [x] Public booking page and availability endpoint
- [x] Booking lifecycle and immutable status history
- [x] Booking management list/detail/status and rescheduling
- [x] Monthly calendar view
- [x] Booking concurrency/slot protection
- [x] Booking reminders and operational notifications

## Payments and booking commissions

- [x] Provider-neutral PaymentGateway contract and PaymentService
- [x] Kashier hosted session creation and server-side session verification
- [x] Signed merchant return validation
- [x] Signed webhook verification and operation-aware status mapping
- [x] Webhook idempotency and duplicate acknowledgements (HTTP 200/409 contract)
- [x] Merchant/order/amount/currency checks before payment state changes
- [x] Booking and subscription payment contexts kept separate
- [x] Full-price online booking checkout (deposit mode is not implemented)
- [x] Cash-at-business booking choice, validated server-side
- [x] Signed/throttled retry for eligible failed/expired online booking attempts
- [x] Pending online booking payment expiry command with provider verification
- [x] Monthly qualifying-booking allocation per workspace/calendar month
- [x] Default 1,000-booking free allowance and 10% default commission rate
- [x] Independent commission enable/disable setting, off by default
- [x] Immutable booking-level policy/rate/amount/timezone snapshot
- [x] Repeat payment attempts reconciled against one booking allocation
- [x] Online payment/refund commission reconciliation capped at the allocation snapshot
- [x] Cash bookings consume the same qualifying-booking allocation
- [x] Separate workspace cash collection/refund event ledger
- [x] Cash balance checks prevent over-collection and refunds beyond net cash received
- [x] Booking payment status synchronized from net cash movements
- [x] Cash commission due calculated from actual net cash retained
- [x] Platform cash commission receivables view
- [x] Manual cash commission remittance/refund records with external references
- [x] Audit events for cash collection, refunds and cash commission remittance
- [x] Duplicate cash receipt/transfer references constrained per workspace
- [x] Separate manual workspace payout reservation/external paid reference (no automatic transfer)

### Payment and funds-flow limitations

- [ ] Real Kashier sandbox checkout/return/webhook/duplicate/refund end-to-end evidence
- [ ] Verify current provider webhook amount units and all relevant operation/status semantics against real sandbox transactions
- [ ] Provider confirmation that the platform merchant/funds flow is permitted for the intended business model
- [ ] Legal/commercial approval for receiving and remitting funds for independent workspaces
- [ ] Automated bank/provider payout or marketplace split settlement
- [ ] Deposit/partial upfront booking checkout mode
- [ ] Full double-entry accounting, reconciliation and accounting export
- [ ] Reversal/recovery workflow evidence for refunds after cash commission remittance or workspace payout
- [ ] Currency-by-currency production finance reconciliation and statements

## Subscription and usage billing

- [x] Plan catalog and module assignment
- [x] Subscription lifecycle and immutable pricing snapshot
- [x] Trial, paid subscription checkout and payment synchronization
- [x] Scheduled cancellation/reactivation
- [x] Scheduled plan changes at billing boundaries
- [x] Subscription expiry command and hourly schedule definition
- [x] Explicit renewal flow for expired subscriptions
- [x] Unique-customer usage measurement and history
- [x] Additional-customer surcharge remains zero/disabled
- [x] Platform plan create/edit/activation controls
- [x] Owner billing/usage dashboard

## Platform administration and security

- [x] Platform Command Center and workspace search
- [x] Workspace overview and operational controls
- [x] Workspace archive/restore
- [x] Workspace/member lifecycle management
- [x] Secure platform impersonation with start/stop audit trail
- [x] Platform Admin roles: Super Admin, Operations, Finance, Support, Security and Read Only
- [x] Additive custom platform permissions
- [x] Explicit route-to-permission map; unmapped admin routes are denied
- [x] Platform user profile, password, verification and session operations
- [x] Platform security posture and activity views
- [x] Self-service TOTP 2FA enrollment/confirmation/recovery-code rotation/disable
- [x] Recent password confirmation required for sensitive 2FA management
- [x] Confirmed 2FA users challenged by Fortify at login
- [x] 2FA available but not globally mandatory for all admins
- [x] Passkeys disabled until fully implemented
- [x] Support conversations and platform broadcasts
- [x] Audit console and bounded CSV export
- [x] Platform system health screen
- [x] Global module catalog controls

## Public website and marketing pages

- [x] Public Home page and shared public navigation/footer.
- [x] About, Features and Solutions pages with distinct page-specific content/layouts.
- [x] Pricing page backed by active plans, configured prices and active modules (not hard-coded sample pricing).
- [x] Contact page with server-side validation, honeypot field, throttling and notification to the configured support inbox.
- [x] Arabic/English public copy and page metadata for the public content pages.
- [ ] Configure a valid `support_email` in Admin → Settings and verify production mail delivery before treating contact submissions as operational leads.
- [ ] Complete manual browser review of the redesigned marketing pages at mobile/tablet/desktop widths, Arabic RTL and English LTR, and light/dark themes.

## QA and repository CI

Latest successful full CI: [run 46529961948](https://github.com/mazensabry2712/bookresa/actions/runs/46529961948) on commit `c897995fb186d2b6c527ec5cbbf30080f66c0901`.

- [x] Pest suite: **450 passed / 1 skipped / 2,204 assertions**
- [x] PHPStan static analysis
- [x] PHP syntax scan
- [x] Changed-file Pint check
- [x] npm audit with high-severity threshold
- [x] Vite production build
- [x] Tenant isolation and role/permission tests included in the suite
- [ ] CI verification for the later marketing redesign commits and current documentation-maintenance head
- [ ] Full-repository Pint cleanliness (CI checks changed PHP files, not every legacy file)
- [ ] Browser/device QA across desktop and mobile, including the new marketing pages
- [ ] Full Arabic/English content review
- [ ] RTL/LTR visual QA
- [ ] Dark/Light visual QA
- [ ] Accessibility review with keyboard/screen reader
- [ ] Load/concurrency testing against production-like MySQL and queue infrastructure

The successful CI run above predates the marketing-page redesign on `main`; it must not be used as a green check for the newer source.

## Production-only gates

- [ ] Confirm production deployed SHA and environment/runtime versions
- [ ] Review and apply pending migrations only after backup and explicit release approval
- [ ] Verify database and uploaded-file backup/restore drill
- [ ] Verify production HTTPS, cookies and security headers
- [ ] Verify queue worker supervision and scheduler execution
- [ ] Verify Redis/cache/locks if selected for the host
- [ ] Verify OPcache configuration and restart behavior
- [ ] Verify mail delivery and failed-job monitoring
- [ ] Verify Kashier sandbox E2E and webhook endpoint before any live payment
- [ ] Verify cash and commission reconciliation in a production-like/staging database
- [ ] Verify rollback procedure and incident logs

## Workflow

Project changes are maintained directly on main. Do not create feature branches or Pull Requests for this workflow. Preserve branch history; no reset or force push.


## Modular workspace entitlements and catalog — 2026-12-07

### Implemented in source
- [x] Explicit module pricing modes: Included Only, Free, Paid and Admin Only.
- [x] Entitlement source/status enums for free catalog, admin grant, paid add-on and lifecycle states.
- [x] Effective module price model with currency, billing period, minor-unit amount and start/end dates.
- [x] Module-to-business-type mapping model and eligibility evaluation.
- [x] Tenant-scoped module entitlement model with price snapshot, reference, dates and grant/revocation audit fields.
- [x] Access evaluation for global activation, eligibility, tenant module enablement, active subscription snapshot and active entitlement.
- [x] Free-catalog activation service operation.
- [x] Workspace module catalog filters active modules by configured business-type eligibility.
- [x] Authenticated, permission-protected and throttled self-service activation for eligible Free catalog modules, with audit logging.
- [x] Workspace module selection recognizes usable plan inclusions and active Free Catalog, Admin Grant and Paid Add-on entitlements.
- [x] Feature coverage for mixed plan/free access and rejection of a Free module mapped to a different business type.
- [x] Reason-required administrative grant with optional end date.
- [x] Administrative entitlement revocation with actor, reason and timestamp.
- [x] Super Admin can grant eligible optional modules to one workspace with a required reason, actor and optional effective dates.
- [x] Super Admin can revoke only Admin Grant entitlements with a required reason, actor and tenant-scoped ownership check.
- [x] Super Admin workspace view displays recent Admin Grant history with reference, reason, grant/revocation actor and effective dates.
- [x] Feature tests cover timed grant/revoke, business-type eligibility rejection and cross-workspace revocation protection.
- [x] `modules:expire-entitlements` processes due active entitlements per workspace, transitions them to `expired` under row locks and records expiry metadata plus an audit event.
- [x] Entitlement expiry command is registered and scheduled hourly with overlap protection.
- [x] Super Admin grant history distinguishes scheduled, effective, expired, revoked and suspended records.
- [x] Administrative grant creation serializes on the module record and rejects a second current grant for the same workspace/module.
- [x] Super Admin catalog UI for localized module metadata, global activation and enabled-workspace counts.
- [x] Super Admin pricing-mode editor for Included Only, Free and Admin Only optional-module modes.
- [x] Super Admin business-type restriction toggle and supported-business-type mapping editor.
- [x] Versioned module price creation/deactivation with currency, billing period, amount, effective window and retained history.
- [x] Validation for overlapping active price windows, positive amounts, date order, active business types, core-module invariants and unsafe access changes.
- [x] Audit logging for catalog changes and price create/deactivate operations.
- [x] Legacy update requests that omit new catalog fields preserve the existing pricing mode and business-type mapping.
- [x] Feature tests for catalog access control, core protection, pricing guard, business-type restrictions, price validation/history and route ownership.
- [x] Production migration `2026_12_06_212442_create_modular_entitlement_tables` applied and schema verified on 2026-12-06 (foundation release only).

### Implemented paid add-on checkout in source
- [x] `ModulePurchase` payable model and `module_purchases` migration with immutable module/price/term snapshot and one-time, no-auto-renew terms.
- [x] Workspace paid catalog displays effective prices and term selection only for active, eligible modules; checkout requires an active workspace plan and business email.
- [x] Server-side purchase validation resolves the price from the database, checks business-type eligibility and rejects permanent-entitlement overlap.
- [x] Existing `PaymentService` and centralized Kashier adapter are reused; checkout creation runs after the purchase transaction commits and retry reuses the same local Payment/idempotency key.
- [x] Signed Kashier webhook reconciliation and signed browser return both verify provider-side merchant/order/amount/currency before paid fulfillment; browser query parameters alone never activate access.
- [x] Feature tests exercise both the signed webhook and signed return paths, including server-side session verification and the workspace redirect.
- [x] Paid fulfillment creates one `paid_addon` entitlement from the immutable purchase snapshot, enables the workspace module and supports one-time term extension.
- [x] Duplicate paid events do not duplicate entitlements or extend a term twice; failed checkout initialization retains purchase/payment rows for same-payment retry.
- [x] Platform payment verification and full-refund handling synchronize purchases; a full refund revokes only the entitlement tied to that purchase.
- [x] English/Arabic workspace catalog and payment detail labels are implemented.

### Still required before live commercial enablement
- [ ] Approve and configure actual module prices, supported business types, free/included/admin policy and terms. No default prices are seeded by this release.
- [ ] Cross-source entitlement and purchase history/search with filters and pagination; the current Super Admin workspace history focuses on Admin Grants, and the Workspace page shows current active add-on state rather than a complete purchase ledger.
- [ ] Decide future recurring renewal, grace/dunning, cancellation, tax/invoice and partial-refund policy. Current add-ons are one-time fixed-term purchases with no automatic renewal.
- [ ] Add-on revenue reporting separated from base subscriptions, booking payments and refunds.
- [ ] Module dependency/bundle rules.
- [ ] Complete real Kashier sandbox E2E evidence (success, decline, timeout, duplicate delivery, late settlement, full/partial refund and reversal) and obtain commercial/legal approval before live add-on sales.

### Verified source CI and production evidence
- Source commit: `d0d7ebcf7ba46f00c3cc916192db48c00c910618`.
- GitHub Actions [run 47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045`: **674 passed, 1 skipped, 3,826 assertions**.
- PHPStan, full PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities), and Vite production build: passed.
- Production application commit remains `222762a002aa5902254d2c9a99eeb76b36a50f3cc`; the latest catalog, grants, expiry command and paid add-on purchase flow are source-verified but not yet deployed.
- Production migration `2026_12_06_212442_create_modular_entitlement_tables` remains Ran, batch 12. New migration `2026_12_07_000001_create_module_purchases_table` is pending and has not been run in production.

See DOC/23 for detailed design, current registry and complete business-type module proposal.
