# BookResa — Implementation Checklist

**Snapshot date:** 2026-12-13  
**Source branch:** `main`  
**Latest Inventory source commit:** `c0c028c59a5ac8f785e2ed4124feef79fbcced66`  
**Latest Inventory CI:** [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) — **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, changed-file Pint, npm audit (0 vulnerabilities) and Vite build passed.  
**Earlier Inventory UI regression baseline:** `6f472de5ee93b799af1abad15f83542215472f8b` / CI [49035042233](https://github.com/mazensabry2712/bookresa/actions/runs/49035042233).  
**Latest verified deployed production checkout:** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17` (verified against remote `origin/main` on 2026-12-12; Hostinger checkout is detached-HEAD). Demo enrichment completed successfully.

This file tracks source implementation. Production proof is in DOC/17 and DOC/33. The 2026-12-12 deployment applied nine pending migrations; migration-history rows increased from 92 to 101. This does not close provider, commercial-approval, restore or end-to-end workflow gates.

## Current release update — 2026-12-12

- [x] Deploy `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` to Hostinger `main`; clean checkout and exact origin/main match were verified.
- [x] Apply all nine pending migrations; verify migration-history count 101 and the new industry pricing, trial-rule, catalog publication-history and global module pricing history tables.
- [x] Verify sales commission ledger repair migration completed.
- [x] Preserve pre/post deployment core data spot checks: 14 users, 7 tenants, 14 bookings.
- [x] Clear and rebuild Laravel caches; exit maintenance mode; issue queue restart signal.
- [x] Verify homepage returns HTTP 200.
- [x] Verify exact CI run [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351): 858 passed, 1 skipped, 5,340 assertions; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed.
- [ ] Re-check current legacy `default` queue jobs read-only and document a per-job disposition; the last count of 16 is from 2026-12-08.
- [ ] Verify hPanel scheduler and live-queue worker cadence through timestamps and command outcomes.
- [ ] Restore the 2026-12-12 SQL backup to a separate database and run safe read-only application checks.
- [ ] Restore uploaded/private files to an isolated target and verify representative file access.
- [ ] Complete real Kashier sandbox checkout/webhook/duplicate/decline/timeout/late-settlement/refund E2E.
- [ ] Complete authenticated post-release workspace/customer smoke tests and broader mobile/RTL/accessibility/browser QA.
- [ ] Approve live base/module price book and Finance/legal collection/refund/tax policies before commercial activation.
- [ ] Verify Meta onboarding and real-number WhatsApp E2E; confirm whether a production LLM provider has been integrated (local Ollama/Qwen experimentation alone is not production integration).
- [ ] Add MySQL 8.x / InnoDB CI and Composer security audit; decide and enforce platform-admin 2FA policy.

## Industry registry expansion — source and CI verified (2026-12-12)

- [x] Expand the source `BusinessTypeSeeder` from 12 to 18 industry entries: Physiotherapy Center, Veterinary Clinic, Spa & Wellness, Nutrition & Dietetics, Automotive Service and Home Services were added.
- [x] Keep the same six shared core modules as the onboarding baseline for all 18 entries; no specialist vertical workflow or per-industry optional-module mapping is implied by registration.
- [x] Preserve Super Admin deactivation choices when rerunning the seeder; automated regression coverage verifies new entries and inactive-type preservation.
- [x] Verify CI run [49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591): **861 passed, 1 skipped, 5,398 assertions**; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed.
- [ ] Deploy source commit `56fa58d6b167093287971bd9778c6a677f0b8649` and separately audit/approve any production seeding. The latest verified production checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17` predates this registry update; production visibility of all 18 entries is unverified.
- [ ] Do not run `BusinessTypeSeeder` in production without a read-only current-row/activation audit and an approved rollout plan.

See [DOC/36 — Industry Capability Coverage & Module Roadmap](36-INDUSTRY-CAPABILITY-COVERAGE-AND-MODULE-ROADMAP.md) for the exact industry matrix and missing workflows.

## Demo workspace showcase — source, CI and production enrichment verified (2026-12-12)

- [x] Replace “enable every active registry key” in Demo provisioning with an explicit showcase allowlist.
- [x] Keep six core modules plus Payments and Inventory enabled; keep Invoices and Branches disabled in the demo until their complete workspace workflows exist.
- [x] Add the idempotent `bookresa:demo-enrich` command for the existing reserved public demo workspace.
- [x] Add eight services, eight sample customers and ten additional sample bookings (18 total expected).
- [x] Add six inventory products and twelve immutable sample stock movements through the inventory domain action.
- [x] Add three simulated payment attempts (Failed, Cancelled, Pending only); no Paid demo payment and no provider call.
- [x] Add four clearly labelled cash collection/refund ledger movements through the normal cash-ledger action.
- [x] Add three in-app demo notifications, including low-stock, and suppress mutation/read-action controls for the demo viewer.
- [x] Keep the demo viewer read-only; protect product creation and cash-ledger write attempts with permissions/middleware.
- [x] Add automated coverage for exact dataset counts, second-run idempotency, route visibility and write denial.
- [x] CI run [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: **859 passed, 1 skipped, 5,387 assertions**; PHPStan, syntax, Pint, npm audit, Vite build and artifact upload passed.
- [x] Verify production checkout at `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, matching remote `origin/main`.
- [x] Run `php artisan bookresa:demo-enrich --no-interaction` successfully against the existing reserved demo workspace; no migration or reset was performed.
- [x] Verify command totals: 8 services, 2 staff, 9 total customer rows, 20 total booking rows, 8 enabled modules, 3 demo payment attempts, 4 cash-ledger movements, 6 inventory products, 12 stock movements and 3 notifications.
- [x] Read-only inspect records: 8 designated sample customers and 18 designated showcase bookings; one pre-existing non-showcase customer row and two other bookings were preserved.
- [x] Verify homepage response HTTP 200 after enrichment.
- [ ] Verify inventory, stock movement history, payments, booking cash ledger, notifications and reports in the authenticated real demo viewer account; confirm every attempted write remains forbidden.

**Important:** production data enrichment is complete, but visual/authenticated acceptance is not. Do not run the original provisioner against the existing tenant and do not run migrations for this data-only change. Full evidence and operating details are in DOC/34.


## Historical Customer Portal production verification — 2026-12-08

- Application source commit: `ed3e6826eb428197ed4a522cced17a98b81f3f06`; deployed production release commit: `e30e21dc35ad14fc181cf208565b6efe34067ab6`. Production is on `main), clean and matched the approved `origin/main` head at deployment.
- Application CI run 48084802999 passed: 743 passed, 1 skipped, 4,411 assertions; PHPStan, syntax scan, changed-file Pint, npm audit and Vite build passed. Documentation follow-up CI run 48085539595 passed for the documentation checkpoint.
- Customer Portal guest routing is deployed. Production smoke checks: `/customer-portal` redirected with HTTP 302 to the dedicated customer login; `/customer-portal/login` returned HTTP 200; workspace `/login` returned HTTP 200.
- Customer Portal schema migration is recorded in production batch 16; the three customer-account tables exist.
- Production Customer Portal E2E passed for demo booking `BR-277993` (tenant 6, booking ID 12): public form accepted the booking, stored it as pending/unpaid/cash, and the customer invitation plus workspace-owner notification emails were both received.
- Four jobs initially entered `bookresa-live`; the worker drained the queue. Two expected database notifications were recorded, one `BookingNotification` for the customer and one `BusinessBookingNotification` for the owner; failed_jobs remained 0. The 16 legacy `default` jobs remained untouched.
- Customer claim, account creation, profile link, dashboard, logout/login and full password-reset email/change/re-login were completed. A read-only check found exactly one customer-profile link, matching tenant 6, with an active and email-verified account.
- Production security probes: expired signed claim returned HTTP 403; unauthenticated replay of the already-claimed profile returned HTTP 409. Automated CI additionally covers different-account claim rejection and cross-tenant dashboard isolation.
- Queue and email handling for this controlled event are production-verified. The old `default` queue disposition, sustained worker/scheduler monitoring, and successful execution of every due scheduler command remain open.
- The full production migration status, separate-database restore drill, uploaded/private-file restore and broader browser/accessibility QA remain open. See DOC/17 and DOC/29 for exact evidence and remaining gates.

## Customer Portal auth-routing hardening — source follow-up

- [x] Route guest requests to protected Customer Portal screens to the dedicated customer login route.
- [x] Redirect an authenticated customer away from guest-only Customer Portal login routes to the customer dashboard.
- [x] Preserve the existing default web-guard redirect behavior for workspace members and platform administrators.
- [x] Add regression tests for guest/customer guard redirects, 72-hour signed booking claim-link generation and opening, and customer-specific password-reset notification/token/login.
- [x] Full CI passed on source commit ed3e6826eb428197ed4a522cced17a98b81f3f06: 743 passed, 1 skipped, 4,411 assertions.
- [x] Deploy this source fix to Hostinger and verify guest/customer redirect behavior in production: customer guest redirect HTTP 302 to the dedicated login, customer login HTTP 200 and workspace login HTTP 200.

## Current workspace Feature Catalog and billing

- [x] Keep the six core workspace modules included without a new customer-facing package purchase.
- [x] Replace the customer-facing bulk module checkbox workflow with the individual Feature Catalog.
- [x] Show separate Core, Free, Paid, Admin Granted, retained legacy and Demo feature states.
- [x] Keep the 14-day onboarding trial; defer the first consolidated paid-feature invoice until the trial boundary.
- [x] Persist one workspace billing account and individually selected paid features with immutable price snapshots.
- [x] Enforce one currency and one billing period across live paid selections in a workspace billing account.
- [x] Generate one consolidated invoice per workspace account/cycle with immutable invoice lines and idempotency keys.
- [x] Start invoice checkout through the existing PaymentService/Kashier flow using WorkspaceFeatureInvoice as the payable.
- [x] Reconcile invoice payments through signed webhook and signed return paths; do not trust browser status.
- [x] Recalculate the next invoice only from selections still eligible for renewal.
- [x] Schedule feature cancellations at the end of the paid period and finalize them safely.
- [x] Preserve an open invoice when a Super Admin grants the same feature free; stop future renewals without deleting financial history.
- [x] Keep the Demo workspace fully enabled for no-charge, read-only feature exploration.
- [x] Retire both legacy plan mutation routes and standalone ModulePurchase checkout from the customer-facing flow; preserve historical records and already-started payment reconciliation.
- [x] Verify production migration status and confirm `workspace_feature_billing_accounts`, `workspace_feature_selections`, `workspace_feature_invoices` and `workspace_feature_invoice_lines` exist (read-only audit, 2026-12-08); all four tables contained zero rows.
- [ ] Complete real Kashier sandbox E2E for consolidated invoice collection, duplicate events, late settlement and refunds.
- [ ] Finalize tax, legal invoice presentation, grace/dunning and partial-refund/chargeback policies.
- [ ] Verify the Hostinger/hPanel scheduler actually executes invoice generation and cancellation finalization.


## Industry-based modular commercial catalog — implementation checkpoint (2026-12-09)

The approved commercial model is defined in DOC/30. The industry catalog, pricing engine, runtime eligibility, read-only workspace quote preview and mandatory industry-base invoice lifecycle are implemented in GitHub main with focused automated regression coverage. This is source-code status only, not production deployment or a live commercial billing release. The 2026-12-08 read-only production audit in DOC/17 remains the production evidence: no industry base prices or module add-on prices were configured, no live entitlements were found, and the four workspace feature-billing tables were empty at audit time.

### Implemented in source on main

- [x] Capture the effective industry base-price quote, included-module snapshot and 14-day trial boundary on workspace trial initialization when an effective industry price exists; create the billing account even when no paid add-ons are selected.
- [x] Issue an idempotent mandatory industry-base invoice after the applicable trial/complimentary period, including base-only invoices with zero selected add-ons; resolve renewal pricing independently from temporary new-workspace offers.
- [x] Compose the base subscription, eligible paid add-ons and group-price adjustment in one immutable invoice with consistent currency/billing-period validation and stable line keys.
- [x] Grant included-module base access with the configured invoice grace state, upgrade it only after verified settlement, and suspend/revoke base access on overdue/full-refund paths as applicable.
- [x] Cover base-only post-trial invoices, complimentary renewal boundaries, group final-price calculation, invoice idempotency, verified payment, included-module fulfillment, grace/overdue suspension and full-refund reversal in automated tests.
- [x] Add versioned per-industry mandatory base-price records with currency, billing period, effective windows, new-workspace/renewal scope, explicit complimentary flag and administrative reason.
- [x] Add per-industry module availability rules: Included, Optional Paid, Optional Free, Admin Only and Unavailable.
- [x] Add versioned per-industry module price overrides with global module price fallback for unmatched currency/period combinations.
- [x] Add deterministic group pricing rules: exact configuration or industry default; fixed final price, fixed discount and percentage discount; priority and effective dates; no accidental discount stacking.
- [x] Add the central server-side WorkspaceConfigurationPricingService for industry base, module eligibility, effective prices, regular total, applied group rule, final amount, discount, adjustment and savings.
- [x] Add complimentary-price validation: a zero base price requires an explicit complimentary decision and documented reason; missing prices never become zero.
- [x] Add the Super Admin Commercial Catalog Studio with base-price history, module classification, industry overrides, group pricing rules, deactivation/history and read-only server-side quote simulation.
- [x] Protect all new catalog routes with modules.manage; catalog writes use effective dates, overlap checks, transaction locks and audit events.
- [x] Make explicit industry module rules authoritative for workspace module visibility, entitlement evaluation, free activation, paid selection and verified add-on fulfillment; keep core modules Included.
- [x] Preserve existing subscription-snapshot access when future catalog rules change; do not charge a module already included in a usable subscription snapshot.
- [x] Add a customer-side read-only workspace configuration quote preview in Arabic and English, with base/add-ons/regular total/group discount/final amount/savings and selected-module line prices.
- [x] Allow paid add-on selection from either a global price or a matching industry override; store the selected price-source FK and immutable price.source snapshot, and retain that source in the consolidated invoice line.
- [x] Prevent the legacy direct ModulePurchase/checkout path from bypassing industry module availability or charging a global price where an effective industry override applies.
- [x] Add regression tests for base price resolution, complimentary rules, module availability and entitlement precedence, override/fallback resolution, exact group price/discount calculation, quote-preview no-side-effects, industry-priced add-on selection and invoice-line snapshot, and tenant isolation.
- [x] Earlier implementation milestone CI on source commit 7886d8bdb3b98123328976eee383dbf37397b145: [run 48125972341](https://github.com/mazensabry2712/bookresa/actions/runs/48125972341) — 785 passed, 1 skipped, 4,601 assertions. The latest combined publication/governance verification is run 3639, recorded below.

### Still required before a complete commercial release

- [ ] Configure and approve real mandatory base prices, currencies, billing periods and effective dates for every industry accepting paid workspaces. The 2026-12-08 production audit found no configured industry base prices or module add-on prices.
- [x] Implement separate platform-wide global module-pricing versions with immutable source baselines, source/candidate checksums, Draft-only pricing-mode/price edits, structural/history/overlap validation and an independent Maker–Checker decision. Industry candidates now reject changes to their embedded global module snapshot.
- [x] Implement controlled transactional publication for industry-scoped `CommercialCatalogVersion` candidates: revalidate source/version/checksums and financial impact under locks, atomically project the four industry pricing sections, write an immutable publication event and supersede the previous Published version. CI-verified; no production deployment is implied.
- [ ] Implement industry-catalog rollback as a new reviewed version with effective-dated replacement rows and immutable publication history. Platform-wide global module pricing already has publish and rollback-as-new-version.
- [ ] Connect the final industry catalog and server quote to public registration/onboarding and hosted checkout. The current quote preview is read-only and does not create an invoice, collect payment or complete workspace onboarding.
- [ ] Decide mid-cycle add-on billing/proration, cancellation timing, renewal price-change notice, existing-trial migration, tax/VAT, invoice presentation/numbering, grace/dunning and partial-refund/chargeback policies.
- [ ] Retire or explicitly restrict the older live-write controls for industry base prices, industry module overrides and group-price rules before broad commercial use. Global module direct price create/deactivate endpoints are blocked, and direct pricing-mode changes are routed through Global Pricing Governance.
- [ ] Review representative billing records with Finance, approve the live price book, reconcile current-source migrations against production and complete the real Kashier sandbox matrix before collection.
- [ ] Verify the complete customer journey in Arabic/English, RTL/LTR, mobile/desktop and light/dark themes.
- [ ] Complete the backup/restore, scheduler/queue, production migration and operational release gates in DOC/17.

### Premium Catalog Studio and commercial growth roadmap — DOC/31

- [x] First-release Catalog Studio screens for industry base pricing, per-industry module availability, module price overrides, group-price rules and read-only quote simulation.
- [x] Server-backed customer workspace configuration price preview; it does not create a billing account, invoice or entitlement.
- [x] Detached, versioned catalog snapshots with canonical checksums and source-version linkage.
- [x] Snapshot validation for structure, ownership, effective windows, price rows, configuration hashes, scope, priority and overlap.
- [x] Draft-only editing for mandatory industry base prices, module availability, industry-specific module prices, and group-price add/replace/deactivate actions.
- [x] Read-only, snapshot-isolated renewal impact replay with currency-separated deltas, exclusion reason codes, source/candidate checksum checks and no-mutation tests.
- [x] Independent Maker–Checker review with self-approval prevention, persisted decisions and stale-impact refresh protection.
- [x] Historical industry-governance CI run 3508: 833 passed, 1 skipped, 5,110 assertions.
- [x] Historical combined governance CI run 3559: 848 passed, 1 skipped, 5,205 assertions.
- [x] Latest combined global + industry publisher CI run 3639: 858 passed, 1 skipped, 5,340 assertions; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.
- [x] Controlled industry-catalog publication and immutable publication event/history with a separate publisher and one transaction; verified by the atomic four-section projection and source-drift regression tests.
- [ ] Industry-catalog rollback-as-new-version, release monitoring and post-publish reconciliation.
- [x] Platform-wide global module-price publication/history/rollback-as-new-version.
- [x] Separate platform-wide global module-price versioning and independent approval.
- [x] Controlled transactional publication to `modules.pricing_mode` and global `module_prices`, with locked source baseline/version/checksum revalidation and atomic projection.
- [x] Record append-only global pricing publication events with prior version, actor, event type, reason, approved candidate checksum and final published snapshot checksum.
- [x] Supersede the previous Published global version without changing its snapshot, approval decision or publication event.
- [x] Create rollback as a new Draft, require the normal validate/submit/review/approve/publish path, and restore policy with new effective-dated price rows rather than reactivating historical rows.
- [x] Enforce model-level lifecycle transitions; prevent direct status jumps around validation, Maker–Checker review and publication.
- [ ] Public workspace builder, customer acceptance and hosted checkout for the final configuration.
- [ ] Smart Configuration Recipes, CRM-linked Custom Offers, module dependencies/conflicts, trusted usage/capacity metering, safe industry switching and Pricing Intelligence.

See DOC/30 for the core pricing model, DOC/31 for premium experience requirements, DOC/32 for the consolidated delivery/status ledger, and DOC/17 for production/release evidence.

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

## Inventory workspace page separation — source implementation

- [x] Split the Inventory landing screen into Overview, with dedicated KPI, valuation, alert, recent activity and permission-aware quick-action sections.
- [x] Move search, filters and product listing to the independent Products page.
- [x] Separate Category list from create/edit forms.
- [x] Separate product master data from receipt, issue, count adjustment and movement history.
- [x] Add independent stock receipt, stock issue and count adjustment pages.
- [x] Add a separate Stock Health report for low-stock and out-of-stock items with valuation grouped by currency.
- [x] Add shared Inventory navigation and separate workspace sidebar links for Overview, Products, Categories, Movements and Reports.
- [x] Preserve existing stock ledger, row locking, idempotency, no-negative-stock and tenant-scoping behavior.
- [x] Extend Demo read-only tests for new page access and forbidden mutation/stock-operation screens.
- [x] Verify exact source commit `68e7aa389fc9a5d905d0f41a22cff337b807d186` in CI [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791): 861 passed, 1 skipped, 5,408 assertions; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed.
- [ ] Complete authenticated role-based UI acceptance on the deployed environment before production rollout.

**Scope boundary:** this UI refactor does not add supplier procurement, purchase orders, multiple warehouses/transfers, stock-count approvals, batches/expiry, barcode scanning or POS stock deduction. See DOC/37.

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
- [x] Public Pricing route is non-promotional/noindex and does not expose legacy Plan cards while the approved industry price book and self-serve checkout are pending.
- [x] Contact page with server-side validation, honeypot field, throttling and notification to the configured support inbox.
- [x] Arabic/English public copy and page metadata for the public content pages.
- [ ] Configure a valid `support_email` in Admin → Settings and verify production mail delivery before treating contact submissions as operational leads.
- [ ] Complete manual browser review of the redesigned marketing pages at mobile/tablet/desktop widths, Arabic RTL and English LTR, and light/dark themes.

## QA and repository CI

Latest successful application CI: [run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) on deployed application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`.

- [x] Pest suite: **858 passed / 1 skipped / 5,340 assertions**
- [x] PHPStan static analysis
- [x] PHP syntax scan
- [x] Changed-file Pint check
- [x] npm audit (**0 vulnerabilities**)
- [x] Vite production build and artifact upload
- [x] Tenant isolation and role/permission tests included in the suite
- [ ] Dedicated MySQL 8.x / InnoDB CI service job for migrations, foreign keys, locking and concurrency semantics
- [ ] Composer security audit
- [ ] Verify the documentation-only follow-up workflow for commit `7ffb8792abe4527f736d67c3844b5c2e777ced01` after it completes
- [ ] Full-repository Pint cleanliness (CI checks changed PHP files, not every legacy file)
- [ ] Browser/device QA across desktop and mobile, including the new marketing pages
- [ ] Full Arabic/English content review
- [ ] RTL/LTR visual QA
- [ ] Dark/Light visual QA
- [ ] Accessibility review with keyboard/screen reader
- [ ] Load/concurrency testing against production-like MySQL and queue infrastructure

The successful CI run verifies application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`. It does not establish MySQL 8.x / InnoDB engine coverage, real provider E2E, restore readiness or broad browser/accessibility acceptance.

## Historical production-only gates — 2026-12-07 (superseded by the 2026-12-12 release)

The checklist below records the release state at the earlier 2026-12-07 checkpoint. For current production actions and open gates use the 2026-12-12 checklist at the top of this file and DOC/33; do not use old SHAs or old pending-migration statements as current instructions.


- [x] Confirm production deployed SHA and runtime: `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`, Laravel `13.32.0`, PHP `8.4.28`, `APP_ENV=production`, `APP_DEBUG=false`, maintenance mode off
- [x] Create a fresh pre-migration database dump outside the web root and verify its SHA-256 and gzip integrity
- [x] Review and apply `2026_12_07_000001_create_module_purchases_table`; production records it as Ran in batch 13 and the 18-column table was verified
- [ ] Verify a database restore drill to a separate database and uploaded-file backup/restore
- [ ] Verify production HTTPS, cookies and security headers with an explicit HTTP/browser check
- [ ] Verify queue worker supervision
- [ ] Verify scheduler execution: Laravel lists `modules:expire-entitlements`, but no entry was found in the account's user crontab; hPanel Cron Jobs have not yet been inspected, so automatic execution is unconfirmed
- [ ] Verify Redis/cache/locks if selected for the host
- [ ] Verify OPcache configuration and restart behavior
- [ ] Verify mail delivery and failed-job monitoring
- [ ] Complete real Kashier sandbox E2E and webhook checks before enabling live paid add-on sales
- [ ] Verify cash and commission reconciliation in a production-like/staging database
- [ ] Verify rollback procedure and incident logs

### Verified modular deployment evidence — 2026-12-07

- Production Git checkout is detached at `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9`; this is also `origin/main`. The checkout is clean. The underlying reviewed application-code baseline is `d0d7ebcf7ba46f00c3cc916192db48c00c910618`; the deployed head adds documentation-only changes.
- `2026_12_06_212442_create_modular_entitlement_tables` is Ran in batch 12; `2026_12_07_000001_create_module_purchases_table` is Ran in batch 13.
- Backup: `~/backups/bookresa-pre-module-purchases-20261207T012354Z.sql.gz` (82 KB); 74 table definitions, 40 INSERT statements, completion marker present, `gzip -t` passed and SHA-256 verification passed. A restore drill has not been evidenced.
- The `module_purchases` table exists and its 18 columns were read successfully.
- `route:list --path=modules` returned 12 routes. The paid purchase route showed `auth`, `verified`, `tenant`, `demo.readonly`, `permission:subscription.manage` and `throttle:5,1`. Global admin module routes showed `platform` middleware.
- `schedule:list` includes hourly `modules:expire-entitlements`. A manual `schedule:run` returned `No scheduled commands are ready to run`; that confirms the command can be invoked, not that Hostinger runs it every minute. User crontab had no matching entry. hPanel Cron Jobs remain unchecked.
- No real Kashier sandbox purchase/refund has been performed or verified on production. Keep paid sales disabled until the sandbox matrix, actual catalog/pricing policy and commercial approval are complete.

## Workflow

Project changes are maintained directly on main. Do not create feature branches or Pull Requests for this workflow. Preserve branch history; no reset or force push.


## Modular workspace entitlements and catalog — 2026-12-07

### Implemented and deployed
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
- [x] Production migration `2026_12_06_212442_create_modular_entitlement_tables` applied and schema verified in batch 12.
- [x] Production migration `2026_12_07_000001_create_module_purchases_table` applied and verified in batch 13; all 18 columns are present.

### Legacy standalone ModulePurchase checkout — historical compatibility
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
- [x] Super Admin consolidated feature invoice ledger with workspace, invoice, status, due-date, and feature filters plus cross-workspace pagination.
- [x] Cross-workspace Super Admin Entitlement Ledger for Free Catalog, Paid Add-on, Trial Add-on and Admin Grant records, with source/effective-state/module filters, cross-workspace search, lifecycle actor/reason visibility and pagination.
- [x] Trace paid entitlements to their matching consolidated feature invoice/payment or historical standalone ModulePurchase/payment, with tenant and payable-type validation and `finance.view` visibility gating.
- [x] Cross-source Super Admin entitlement traceability links each paid entitlement to its immutable consolidated invoice line and original workspace feature selection, displays the full provider-payment attempt history (including failed/retried attempts) for consolidated invoices and retained legacy purchases, and shows trial selection/cancellation history. Lookups are tenant/payable validated and all financial details remain gated by `finance.view`; this is an audit trace, not a replacement for financial reconciliation.
- [ ] Decide invoice grace/dunning, tax/legal invoice presentation, partial-refund and chargeback policies for consolidated workspace feature invoices. New feature selections renew by issuing the next invoice; off-session automatic card charging is not implemented.
- [ ] Add-on revenue reporting separated from base subscriptions, booking payments and refunds.
- [ ] Module dependency/bundle rules.
- [ ] Complete real Kashier sandbox E2E evidence (success, decline, timeout, duplicate delivery, late settlement, full/partial refund and reversal) and obtain commercial/legal approval before live add-on sales.

### Verified source CI and production evidence
- Application-code baseline: `d0d7ebcf7ba46f00c3cc916192db48c00c910618`; production checkout: `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (documentation-only descendant).
- GitHub Actions [run 47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045`: **674 passed, 1 skipped, 3,826 assertions**.
- PHPStan, full PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities), and Vite production build: passed.
- Legacy production `module_purchases` migration: documented as Ran in batch 13; the table and 18 columns were previously verified. This table is retained for pre-existing purchases and payment reconciliation, not new customer-facing purchases.
- Production application baseline at the 2026-12-08 verification: source application commit `ed3e6826eb428197ed4a522cced17a98b81f3f06`; production checkout `59a43cc95fdc9e421a4a485904842283d6b8d8a8` (documentation-only descendant). The workspace feature-billing migration is recorded as Ran; live invoice/checkout E2E remains open.
- Production migration `2026_12_06_212442_create_modular_entitlement_tables` is recorded as Ran in batch 12; legacy `2026_12_07_000001_create_module_purchases_table` is recorded as Ran in batch 13; and `2026_12_07_120000_create_workspace_feature_billing_tables.php` is recorded as Ran in the 2026-12-08 production audit. All four workspace feature-billing tables exist and were empty at audit time. This does not verify live payment settlement.

See DOC/23 for detailed design, current registry and complete business-type module proposal.

### Verified entitlement financial traceability follow-up — 2026-12-07

- Source commit: `7fb57cd1578f5cfeaf50b7a597068957434114d9` on `main`.
- GitHub Actions CI run [47860743191](https://github.com/mazensabry2712/bookresa/actions/runs/47860743191): **714 passed, 1 skipped, 4,116 assertions**.
- PHPStan, PHP syntax scan, changed-file Pint, npm audit (**0 vulnerabilities**) and Vite production build all passed.
- Added regression coverage for invoice and legacy-purchase payment attempts, selection/actor history and cross-tenant payment isolation.
- This is a source/CI verification only. It does not deploy the change or authorize applying the pending workspace feature-billing migration to production.


## Customer accounts and Customer Portal — 2026-12-08

- [x] Separate global customer-account table and customer session guard; Workspace/admin users authentication remains unchanged.
- [x] Signed, 72-hour booking-email claim flow that creates an account or attaches an existing account to the exact customer profile.
- [x] One-account-per-customer-profile database constraint and composite tenant/customer foreign key.
- [x] Portal dashboard and booking history constrained by explicit account/profile links; totals are grouped by currency.
- [x] Booking confirmation email includes the secure profile-claim action when the customer profile has an email address.
- [x] Repeat bookings cannot silently replace an established customer-profile email.
- [ ] Central phone OTP and phone-only account claiming; no central phone-verification provider is configured yet.
- [ ] Manual production-browser review in Arabic/English, light/dark themes and responsive widths.
- [x] Production deployment and the dedicated Customer Portal migration are verified at release commit e30e21dc35ad14fc181cf208565b6efe34067ab6; migration batch 16.
- [x] Production browser E2E completed for booking BR-277993, queued customer invitation, signed claim, account creation, one profile link, customer dashboard, logout/login and password reset with a successful login after password change.
- [x] Customer invitation and demo-owner notification emails were both received; live queue drained to zero, two expected database notification records were present and failed_jobs remained zero.
- [x] Production expired-link probe returned HTTP 403; replay of the already-claimed profile returned HTTP 409; a read-only database assertion found exactly one account/profile link under tenant 6.
- [x] Automated CI covers a different account's inability to claim the profile, cross-tenant dashboard isolation and second-workspace profile linking. These additional cases were not manually exercised on production.
- [ ] Review the 16 legacy default-queue jobs and document individual disposition; keep them isolated until reviewed.
- [ ] Complete Arabic/English, light/dark and responsive browser review.
- [ ] Implement central phone OTP only after selecting and configuring an approved verification provider.


### Commercial catalog versioning — 2026-12-09

- [x] Persist immutable version records and checksum fields.
- [x] Capture the full current commercial catalog into detached sequential drafts.
- [x] Preserve the latest published version as the draft source reference.
- [x] Add snapshot capture feature coverage.
- [x] Validate snapshot integrity and pricing consistency against the authoritative pricing engine.
- [x] Calculate read-only workspace exposure and one-cycle renewal financial impact before submission.
- [x] Enforce separate maker/checker roles, self-approval prevention, and audited state transitions.
- [ ] Publish/rollback through a controlled activation mechanism and admin UI.
- [x] Obtain full CI evidence for the final pricing-governance code SHA through run 3508 (833 passed, 1 skipped, 5,110 assertions); production release gates remain open.


### Commercial catalog validation — 2026-12-09

- [x] Verify canonical snapshot checksum and schema/industry ownership.
- [x] Validate currency, billing period, price amounts, complimentary base rules, effective windows and overlapping scopes.
- [x] Validate module rules, module price references, group pricing rule values and global module price structure.
- [x] Persist structured validation reports and transition clean drafts to validated.
- [x] Cover valid and tampered snapshot outcomes with feature tests.
- [x] Build workspace and renewal impact analysis using authoritative pricing data.
- [x] Enforce maker-checker approval and audited approval/rejection. Controlled publish/rollback remains separate.
- [x] Obtain full CI evidence for the completed catalog validation scope through run 3508 (833 passed, 1 skipped, 5,110 assertions).


### Commercial catalog validation hardening — 2026-12-09

- [x] Scope effective-price overlap checks independently by module, currency, billing period and intersecting application scope.
- [x] Reject malformed/non-list catalog sections and malformed row structures without crashing validation.
- [x] Add regression tests for independent add-on pricing windows and malformed snapshot payloads.
- [x] Obtain full CI evidence for the validation-hardening scope through run 3508 (833 passed, 1 skipped, 5,110 assertions).

### Commercial catalog impact preview — 2026-12-09

- [x] Compare draft snapshot sections with the source published snapshot.
- [x] Inventory industry workspaces, subscriptions, billing accounts, feature selections and invoices.
- [x] Explicitly protect historical price snapshots and issued invoices in the impact report.
- [x] Add feature coverage for impact inventory and no-mutation guarantees.
- [x] Replay current workspace configurations and upcoming renewals through the authoritative pricing engine.
- [x] Produce one-cycle, currency-separated before/after financial exposure in minor units before approval and publication.

### Snapshot-isolated renewal pricing input — 2026-12-09

- [x] Add an explicit catalog group-price-rule snapshot input to consolidated snapshot quotes.
- [x] Treat an explicit empty rule list as authoritative; never fall back to live group-price tables during candidate replay.
- [x] Preserve the existing invoice-generation path when no snapshot override is supplied.
- [x] Fix enum-safe published snapshot immutability enforcement and retain the regression test.
- [x] Implement read-only per-workspace renewal replay, currency-separated financial deltas and exclusion reasons.
- [x] Add no-mutation coverage for billing accounts, selections, immutable price snapshots and issued invoices.
- [x] Re-run full CI and review the new test evidence before moving to approval/publication.

### Renewal Impact Replay — 2026-12-09

- [x] Add detached snapshot-only group-price rule matching to the authoritative quote engine.
- [x] Replay current due selections using immutable add-on price snapshots.
- [x] Resolve the mandatory base renewal price independently from source and candidate catalog snapshots.
- [x] Keep currencies separate and aggregate one-cycle before/after/delta amounts in minor units.
- [x] Exclude accounts with an open issued invoice, non-billable account state or unsupported/malformed billing configuration with reason codes.
- [x] Verify source and candidate catalog checksums before replay.
- [x] Add read-only regression tests for pricing deltas, live-rule isolation, exclusions and no-mutation guarantees.
- [x] Obtain successful full CI for the final replay/governance implementation through run 3508 (833 passed, 1 skipped, 5,110 assertions).
- [ ] Review a representative sample of real billing-account lifecycle states before using the output for commercial approval.
- [x] Implement Maker–Checker approval after replay evidence is accepted; controlled publication and rollback remain separate open work.

### Commercial catalog governance — 2026-12-09

- [x] Capture detached versioned snapshots with canonical SHA-256 checksums and source-version linkage.
- [x] Validate snapshot schema, ownership, price rows, effective windows and malformed collection structures.
- [x] Edit mandatory base-price rows inside Draft snapshots only; invalidate prior validation after changes.
- [x] Produce read-only next-cycle renewal impact, including currency-separated deltas, exclusion reasons and bounded samples.
- [x] Verify the source published base/group-price baseline still matches the live pricing tables before treating the replay as a financial comparison.
- [x] Persist checksummed impact evidence and a deterministic impact fingerprint.
- [x] Require a distinct independent reviewer; prevent self-approval; record approve/reject decisions and reviewer identity.
- [x] Refresh and block approval when replay exposure changes after the reviewer last opened the candidate.
- [x] Show version status, source checksum, maker/checker identities and renewal impact in the Platform Catalog Studio.
- [x] Full CI verified through run 3491: 830 passed, 1 skipped, 5,075 assertions.
- [x] Move module availability, industry module prices, and group-price add/replace/deactivate into Draft snapshots.
- [ ] Implement tested controlled publication and rollback for the complete supported catalog.
- [x] Define and implement a separate approval boundary for platform-wide global module prices; approval remains non-publishing.
- [ ] Complete finance/production billing-data review, migration verification and Kashier E2E before any live activation.

### Draft-only industry pricing controls — 2026-12-09

- [x] Edit mandatory base prices in detached Draft snapshots with effective-dated replacement.
- [x] Change module availability inside Draft snapshots; protect core/default modules and paid-trial rules.
- [x] Add and replace industry-specific Optional Paid module prices without writing live rows.
- [x] Add, replace and deactivate group-price rules inside Draft snapshots, retaining row history and reasons.
- [x] Validate module-price eligibility against the same snapshot's module availability.
- [x] Display draft group rules and module prices in the bilingual Catalog Studio editor.
- [x] Verify route authorization for draft pricing actions through modules.manage.
- [x] Pass full CI run 3491: 830 passed, 1 skipped, 5,075 assertions.
- [x] Govern platform-wide global module prices in a separate versioned approval scope; industry candidates cannot alter that global snapshot.
- [ ] Publish approved snapshots to live pricing tables through a transactional, reversible and fully tested activation workflow.
- [ ] Complete finance review, production data review, migration checks and Kashier E2E before any live activation.

### Platform-wide Global Module Pricing Governance — 2026-12-09

- [x] Add an independent `global_module_pricing_versions` persistence boundary with sequential versions, immutable `source_snapshot`, source/candidate SHA-256 checksums and maker/checker references.
- [x] Capture the whole platform-wide module catalog and global `module_prices` rows without copying industry-specific override tables into the global aggregate.
- [x] Edit global pricing modes and global price rows only inside Draft snapshots; add, effective-date replace and reasoned deactivate while retaining source price history.
- [x] Validate complete module coverage, immutable module identity/activation/business-type scope, immutable historical price identity/amount/start dates, allowed end-date shortening, source row references, price windows, overlaps, core-module restrictions and paid-mode price requirements.
- [x] Require a separate reviewer to open the current impact preview before approve/reject; block self-review, stale source baselines and changed impact fingerprints.
- [x] Block direct global price create/deactivate endpoints and direct pricing-mode changes from the legacy Global Modules editor.
- [x] Reject industry-scoped candidates that mutate the embedded platform-wide module/pricing snapshot.
- [x] Add bilingual Global Pricing Governance UI, audit events, authorization mapping and feature regression coverage.
- [x] CI run 3590: 854 passed, 1 skipped, 5,267 assertions; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.
- [x] Publish only an Approved global candidate after rechecking live/source/published-version baselines, reviewer/decision checksum and preview fingerprint.
- [x] Persist append-only publication evidence and lock Published/Superseded versions against historical edits.
- [x] Roll back through a newly captured and independently reviewed Draft; do not reactivate old price rows.
- [x] Implement controlled publication for industry-scoped commercial catalog candidates. Global pricing approval/publication does not publish industry base prices, overrides or group-price rules; those are published only by the separate Industry Catalog Publisher.
- [ ] Re-audit the exact release migration/schema on production; no deployment or live-price activation is included in this source implementation.

### Final verification — 2026-12-09

- [x] Historical industry-governance CI run 3508: 833 passed, 1 skipped, 5,110 assertions.
- [x] Historical combined governance CI run 3559: 848 passed, 1 skipped, 5,205 assertions.
- [x] Latest combined global + industry publisher CI run 3639: 858 passed, 1 skipped, 5,340 assertions; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.
- [x] Draft-only editing for industry base prices, module availability, industry-specific module prices, and group-price rules.
- [x] Group-price effective-dated replacement and reasoned deactivation preserve source rows inside the draft snapshot.
- [x] Maker/checker approval remains separate from publication; approval does not activate live prices.
- [x] Platform-wide global module price versioning, isolated source baseline, draft-only edits, validation and independent approval.
- [x] Controlled, transactional publication, immutable history and rollback-as-new-version for platform-wide global module pricing.
- [x] Controlled, transactional publication for industry base prices, module availability, module price overrides and group-price rules, with immutable publication history and previous Published-version superseding.
- [ ] Industry-catalog rollback-as-new-version, release monitoring and post-publish reconciliation.
- [x] Controlled, transactional industry-catalog publication across all four industry pricing sections with immutable publication history and previous-version superseding.
- [ ] Industry-catalog rollback-as-new-version and production reconciliation.
- [ ] Controlled, transactional publication and rollback for industry-scoped catalog versions and every supported industry pricing table.
- [ ] Finance review of representative production billing records, production migration review, and Kashier end-to-end validation.


### Inventory Supplier Master Data — 2026-12-13

- [x] Add tenant-scoped supplier records with per-workspace unique supplier codes and business/legal identity, tax number, email, phone, WhatsApp, website and address fields.
- [x] Add multiple supplier contact records with primary/active state and contact channels.
- [x] Add product-specific, currency-aware, effective-dated purchase-price history, with supplier SKU, minimum order quantity and lead time.
- [x] Preserve supplier price history as append-only through application model guards; no price edit/delete routes are exposed.
- [x] Add bilingual supplier directory, create/edit form, supplier profile, contact management and price-history screens.
- [x] Enforce tenant boundaries through tenant-scoped models, tenant-safe composite foreign keys and tests for cross-tenant product/supplier/contact access.
- [x] Prove Demo Viewer can read supplier profiles but cannot mutate supplier data.
- [x] CI run [49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308): **869 passed, 1 skipped, 5,513 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite build passed.
- [ ] Apply migration `2026_12_13_000001_create_inventory_supplier_tables` only through a separately reviewed production release; this source phase did not deploy or run migrations in production.
- [ ] Complete authenticated visual acceptance for Arabic RTL, English LTR, responsive breakpoints and dark mode.
- [ ] Next inventory phase: Purchase Orders and partial receiving; see DOC/29 and DOC/38.

### Inventory Purchase Orders and Partial Receiving — 2026-12-13

- [x] Add supplier-linked draft purchase orders with tenant-safe supplier/product references and unique order numbers.
- [x] Snapshot product name, SKU, unit, ordered quantity, unit purchase cost, line total and currency on each order line.
- [x] Add controlled draft editing, approval actor/time, and cancellation only before any goods receipt.
- [x] Add Approved, Partially Received, Received and Cancelled lifecycle states.
- [x] Add receipt headers/lines with supplier delivery reference, receipt idempotency key, receiver/time, and immutable receipt records.
- [x] Link every received line to the immutable stock movement written by `RecordInventoryStockMovement`; no direct balance updates.
- [x] Enforce outstanding quantities, row locking, transaction rollback, idempotent duplicate replay and rejection of conflicting idempotency-key reuse.
- [x] Add tenant-safe composite foreign keys across supplier, PO, PO line, receipt, product and stock movement.
- [x] Add bilingual PO list/create/edit/detail/partial-receive screens and Inventory navigation.
- [x] Test draft/approval no stock writes, partial then final delivery, receipt replay, over-receipt atomic rejection, tenant isolation, Demo Viewer read-only behavior and screen rendering.
- [x] CI run [49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816): **874 passed, 1 skipped, 5,582 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed.
- [ ] Apply migration `2026_12_13_000002_create_inventory_purchase_order_tables` only through a separately reviewed production release.
- [ ] Complete authenticated Arabic RTL, English LTR, responsive and dark-mode visual acceptance.
- [x] Next-phase implementation completed: Multiple Warehouses and Locations; see the checklist below and DOC/40.

### Inventory Multiple Warehouses and Locations — 2026-12-13

- [x] Add tenant-scoped physical warehouses with unique per-tenant codes, bilingual names, address, city and active status.
- [x] Add one tenant default warehouse and safe default switching; prevent deactivation of the default location or any location with positive stock.
- [x] Add per-product/per-warehouse balances with tenant-safe composite foreign keys.
- [x] Preserve `inventory_products.stock_on_hand` as the workspace-wide aggregate for compatibility with existing product lists, dashboards and reports.
- [x] Backfill every existing tenant with a `MAIN` warehouse, copy legacy product balances into it, and associate historical stock movements and purchase-order receipts with the Main Warehouse.
- [x] Make the backfill repeatable: existing balances are not duplicated and only null legacy warehouse references are updated.
- [x] Update `RecordInventoryStockMovement` to write the selected warehouse balance and aggregate balance within the same transaction and to capture both local and aggregate before/after snapshots.
- [x] Support location-aware manual receipts, issues and adjustments; prevent issuing more than the selected location holds even when the aggregate across locations is sufficient.
- [x] Allow purchase-order receipts to target an active destination warehouse.
- [x] Add warehouse directory, create/edit, location balance, default warehouse, movement history and bilingual navigation/screens.
- [x] Test multiple warehouse stock isolation, aggregate accuracy, selected PO receipt destination, backfill idempotency, tenant isolation and Demo Viewer read-only access.
- [x] CI run [49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578): **879 passed, 1 skipped, 5,645 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed.
- [ ] Apply migration `2026_12_13_000003_create_inventory_warehouse_tables` only through a separately reviewed production release.
- [ ] Complete authenticated Arabic RTL, English LTR, responsive and dark-mode visual acceptance.
### Inventory Inter-Warehouse Transfers — 2026-12-13

- [x] Add tenant-scoped transfer headers with distinct source/destination warehouses, unique transfer numbers, explicit lifecycle state, dispatch actor/time and notes.
- [x] Add product lines with bilingual product-name, SKU and unit snapshots plus requested, dispatched and received quantities.
- [x] Add immutable destination receipt headers/lines, per-receipt idempotency keys and payload fingerprints, receiver/time and direct links to stock movements.
- [x] Add tenant-safe composite foreign keys linking transfers to source/destination warehouses, lines to transfer/products, receipts to transfers and receipt lines to transfer lines/products/movements.
- [x] Keep RecordInventoryStockMovement as the only stock-balance writer. Dispatch posts all source issues in one transaction; each partial/final receipt posts destination stock through the same action.
- [x] Validate all source balances before dispatch; use row locks and transaction rollback so a failed line cannot leave a partially dispatched transfer.
- [x] Track in-transit quantities as dispatched less received. Keep transit excluded from physical on-hand balances until destination receipt.
- [x] Support Draft → Dispatched → Partially Received → Received and Draft → Cancelled; reject post-dispatch cancellation and over-receipt.
- [x] Make dispatch and each receipt idempotent; identical replay does not post stock again and conflicting idempotency-key reuse is rejected.
- [x] Prevent warehouse deactivation while a transfer remains in transit; allow already-dispatched receipts even if the product is archived afterward.
- [x] Add bilingual transfer list, create, detail and partial-receive pages with workspace and in-area navigation.
- [x] Add owner/manager transfer permission and separate receiving permission.
- [x] Test full and partial lifecycle, dispatch/receipt replay, atomic insufficient-source rejection, over-receipt rejection, in-transit warehouse protection, archived-product receipt and invalid/cross-tenant warehouse selection.
- [x] Test draft-only cancellation, rejection of cancellation after dispatch, and conflicting receipt idempotency-key reuse without duplicate ledger postings.
- [x] Group transfer summary and receipt-history quantities by product measurement unit; regression-test mixed piece/kg lines so unlike units are never summed together.
- [x] Lock product measurement units after stock activity or supplier-price, purchase-order-line or transfer-line history; retain editing before the product is used.
- [x] CI run [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613): **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed.
- [ ] Apply migration 2026_12_13_000004_create_inventory_stock_transfer_tables.php only through a separately reviewed production release, together with the prerequisite supplier, PO and warehouse migrations.
- [ ] Complete authenticated Arabic RTL, English LTR, responsive and dark-mode visual acceptance for transfer and warehouse pages.
- [ ] Complete authenticated production acceptance after the reviewed release.

**Next inventory phase:** formal stock-count sessions with line-by-line reconciliation and variance approval. Batch/lot/serial/expiry tracking, location-level reorder thresholds, location-aware POS deduction and COGS remain later capabilities.