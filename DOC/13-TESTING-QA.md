# BookResa — Testing and QA

## Tooling
Pest, Larastan and Pint. Debugbar is development-only.

## Unit tests
Slot calculation, usage math, price calculation and status transition rules.

## Feature tests
Authentication, tenant access, CRUD, public booking, billing, payment webhooks, admin permissions and email verification.

## Mandatory tenant tests
- Tenant A cannot read Tenant B customer.
- Tenant A cannot update Tenant B booking.
- Tenant A cannot delete Tenant B service.
- Forged tenant_id cannot switch context.
- Staff in A cannot access B.

## Booking tests
Outside hours, breaks, holidays, staff days off, duration, buffer, overlapping bookings, reschedule, lifecycle transitions and concurrent attempts.

## Usage tests
Same customer with many bookings counts once; normalized identity prevents obvious duplicates; limit edge cases calculate correctly; historical pricing snapshot remains intact.

## Subscription tests
Trial, active, expiry, suspension, cancellation, renewal, upgrade, downgrade and over-limit policy.

## Payment tests
Success/failure/pending, invalid signature, duplicate webhook idempotency, incorrect reference/amount handling and state updates only after verified success.

## Commission and settlement tests

The current suite covers monthly booking allocation, immutable policy snapshots, the 1,000/1,001 boundary, independent commission enablement, online payment/refund reconciliation, and a separate cash collection/refund and cash-commission remittance ledger. BookingCashLedgerTest covers partial and full collections, refund limits, commission receivables/remittance limits, duplicate external references and the Finance Admin receivable workflow.

Keep additional edge cases under active review: high-concurrency allocation on the production database engine, provider-specific partial-refund payloads, reversals after an external payout, all currency/rounding combinations and recovery from failed external transfers. Automated tests do not replace a real Kashier sandbox transaction or production migration/restore evidence. See DOC/21.

## RBAC tests
Positive and negative cases for every role.

## Security QA
Authorization bypass, CSRF, validation, rate limits, upload safety and sensitive-data non-disclosure.

## Release gate
Full tests, static analysis, formatting, production build, tenant isolation review, payment sandbox checks, mobile booking, Arabic/English, RTL/LTR, dark/light, SEO/sitemap/robots.


## Latest verified CI snapshot — 2026-11-30

Commit: 09060f8497da787c770a53400e28c76e57a3ba8e  
GitHub Actions run: [46516127124](https://github.com/mazensabry2712/bookresa/actions/runs/46516127124)

- **445 passed**
- **1 skipped**
- **2,156 assertions**
- PHPStan passed.
- PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit at high severity passed.
- Vite production build passed.

CI's Pint step checks changed PHP files for that run; it does not certify that every historical PHP file is Pint-clean.
