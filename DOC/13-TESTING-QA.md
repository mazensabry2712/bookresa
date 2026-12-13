# BookResa — Testing and QA

## Latest verified CI — 2026-12-12

Application commit: `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`  
GitHub Actions: [run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) — **858 passed, 1 skipped, 5,340 assertions**.

Successful workflow steps: Composer file validation and PHP dependency installation, PHPStan, full PHP syntax scan, changed-file Pint, Node dependency resolution/install, npm audit (0 vulnerabilities), Vite production build, Vite artifact upload and Feature/Unit tests.

The test job uses the repository's configured SQLite test environment. This passing run is not MySQL 8.x / InnoDB engine coverage, a production browser test, a real Kashier sandbox transaction, a restore drill or a WhatsApp provider activation test.

## Additional CI gaps to close

- [ ] Add a disposable MySQL 8.x / InnoDB service job for migrations, foreign keys, locking/concurrency-sensitive booking tests and transaction semantics.
- [ ] Add `composer audit` with an agreed severity/failure policy.
- [ ] Keep explicit browser/mobile, accessibility, RTL/LTR, load/concurrency, provider sandbox and production restore checks as separate acceptance gates.
- [ ] Preserve the distinction between CI passed, production smoke-tested and real provider E2E verified.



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

Commit: `c897995fb186d2b6c527ec5cbbf30080f66c0901`  
GitHub Actions run: [46529961948](https://github.com/mazensabry2712/bookresa/actions/runs/46529961948)

- **450 passed**
- **1 skipped**
- **2,204 assertions**
- PHPStan passed.
- PHP syntax scan passed.
- Changed-file Pint check passed.
- npm audit at high severity passed.
- Vite production build passed.

This successful run covers commit `c897995fb186d2b6c527ec5cbbf30080f66c0901`, not the later public marketing-page redesign commits on `main`. No successful workflow run has been verified for the current head. Re-run the full CI workflow before deploying the newer source.

CI's Pint step checks changed PHP files for that run; it does not certify that every historical PHP file is Pint-clean.

CI's Pint step checks changed PHP files for that run; it does not certify that every historical PHP file is Pint-clean.
