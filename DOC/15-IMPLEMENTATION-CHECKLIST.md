# BookResa — Implementation Checklist

**Snapshot date:** 2026-11-30  
**Source branch:** main  
**Reviewed commit:** 09060f8497da787c770a53400e28c76e57a3ba8e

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

## QA and repository CI

Latest verified CI: [run 46516127124](https://github.com/mazensabry2712/bookresa/actions/runs/46516127124) on commit 09060f8497da787c770a53400e28c76e57a3ba8e.

- [x] Pest suite: **445 passed / 1 skipped / 2,156 assertions**
- [x] PHPStan static analysis
- [x] PHP syntax scan
- [x] Changed-file Pint check
- [x] npm audit with high-severity threshold
- [x] Vite production build
- [x] Tenant isolation and role/permission tests included in the suite
- [ ] Full-repository Pint cleanliness (CI checks changed PHP files, not every legacy file)
- [ ] Browser/device QA across desktop and mobile
- [ ] Full Arabic/English content review
- [ ] RTL/LTR visual QA
- [ ] Dark/Light visual QA
- [ ] Accessibility review with keyboard/screen reader
- [ ] Load/concurrency testing against production-like MySQL and queue infrastructure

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
