# Commercial Release Closure — 2026-12-10

**Release candidate:** \`codex/commercial-release-closure-2026-12-10\`  
**Base main:** \`1f562bdfc91c6a0c062a58dc56eecf64a92b823b\`  
**Status:** source changes only. This branch has not been merged, deployed, or verified by GitHub Actions or Hostinger.

This document separates implemented code from commercial decisions, provider tests and production evidence.

## 1. Candidate implementation

| Area | Source status | Acceptance still required |
|---|---|---|
| Public commercial onboarding | Server-side quote and renewal estimate, 30-minute session fingerprint, revalidation under industry/module locks, explicit terms acceptance, 14-day trial and immutable snapshots | CI, production schema review, approved prices, hosted browser journey, Finance/legal approval |
| Industry Price Book | Versioned base prices, module rules, industry add-on prices and group rules with validation, Maker–Checker review, renewal-impact replay and publication | Finance/product must approve actual amounts, currency, period, effective dates, complimentary reasons, discounts and renewal treatment. No prices are invented |
| Legacy pricing writes | Direct legacy industry-price writes reject; old Plan edits redirect to governance; global module metadata editor cannot alter commercial state; direct global-price writes reject | CI route checks and deployed UI smoke test |
| Feature Invoice commission | Observer skips Feature Invoice payables; invoice settlement records commission only after confirming that exact payment owns the invoice; commission service independently verifies ownership | Signed global and representative commission policy approval |
| Duplicate settlement | Second successful payment is preserved and flagged on Payment/invoice, audit logged and shown in platform Payments; no duplicate entitlement or commission | Finance/provider reconciliation and manual refund/correction decision; no automatic refund |
| Booking notifications | Durable per-channel outbox, \`bookresa-live\` queue isolation, status/time revalidation, retry leases, audited manual retry and operations runbook | Migration, queue worker where required, Hostinger scheduler/Cron confirmation and monitoring; classify legacy jobs individually |
| Invoice reconciliation | A failed invoice/account operation is reported without blocking later accounts | CI, production command verification, log/alert ownership |
| Kashier | Existing signed webhook/return and amount/currency/merchant/order reconciliation remain | Sandbox success/decline/timeout/duplicate/late-settlement/partial/full-refund matrix and funds-flow sign-off |
| Recovery | No production restore action performed | Isolated database **and** private-file restore rehearsal |

## 2. Public onboarding boundary

Customers choose an industry and optional modules, review a server-calculated current offer and estimated first post-trial invoice, then accept the current terms version and quote fingerprint. The acceptance transaction locks the selected industry and modules, recalculates both quotes and rejects changed pricing. Selected price rows are rechecked before feature selections are saved.

Signup creates the Workspace and 14-day trial; it does not collect payment. The customer initiates payment after the trial when an invoice becomes due. An industry with no effective approved base price is unavailable for self-service onboarding.

## 3. Commercial approvals required

Finance/product must approve, per sellable industry/currency/period: mandatory base amount; included/free/paid/unavailable modules; each add-on amount; effective dates; group discounts and scope; renewal treatment; cancellation, credit, proration, dunning, refund and chargeback rules; and applicable tax/VAT and invoice wording.

The invoice engine currently records \`tax_minor = 0\` and \`tax_calculation = not_configured\`. This is not a tax determination, exemption or legal approval. Tax handling is not production-complete until policy is approved and implemented.

No commission rate is approved by this branch. Do not silently enable the existing config defaults (25% acquisition / 10% renewal) or the discussed 10% acquisition / 0% renewal proposal. Finance must approve rates, enabled sources, attribution and renewal windows, representative overrides, payout timing and refund treatment.

## 4. Queue and migration boundary

New booking reminder jobs are sent only to \`bookresa-live\`; do not share this worker with the legacy \`default\` backlog. The previous production evidence recorded 16 legacy jobs: 8 \`BookingNotification\`, 6 \`BusinessBookingNotification\`, 2 \`SupportReplyNotification\`. They were not retried or deleted. Re-inspect and classify each before acting.

The candidate adds \`2026_12_10_000001_create_booking_notification_deliveries_table.php\`. The last known read-only production audit, before this migration was added, reported eight commercial-governance migrations pending. Assuming no intervening production deployment, the candidate adds one more pending migration. Re-run \`migrate:status\` and inspect the exact schema before any migration operation.

See DOC/33 for worker configuration, scheduler cadence, SQL diagnostics and manual retry. Source schedule declarations do not prove that Hostinger invokes Cron.

## 5. Required production acceptance sequence

1. Freeze the candidate SHA and compare it with the deployed Hostinger checkout.
2. Take and verify a current database backup; include private uploads/storage.
3. Run a fresh read-only migration/status and schema audit for the exact candidate; confirm no partial DDL.
4. Restore the database and private files to an isolated target; verify integrity, application boot and tenant files.
5. Run CI on the exact candidate and record tests/assertions, PHPStan, PHP lint, Pint, npm audit and Vite build.
6. Complete Kashier sandbox and funds-flow reconciliation with the provider and Finance.
7. Configure only Finance-approved price-book versions; independently approve, publish and verify publication events.
8. Approve the commission agreement and payout controls.
9. Apply reviewed migrations in an approved window; verify schema and migration status.
10. Confirm Hostinger scheduler and dedicated queue worker; keep old queue jobs untouched until classified.
11. Smoke-test onboarding, invoice, checkout, settlement, duplicate settlement, refund and entitlement behavior in a controlled tenant.
12. Record the exact deployed SHA, route results, logs, payment references, scheduler cadence and restore result in DOC/17 only after they are observed.

## 6. Truth boundary

- **Implemented in source:** the workstreams in Section 1 exist on this release-candidate branch.
- **CI verified:** not yet; no Actions result is attached to this branch.
- **Production verified:** not yet; no merge, deployment, migration, queue/Cron change or live provider transaction was performed by this work.
- **Commercial/legal approval:** actual price book, commission policy and tax treatment remain pending.
- **Recovery evidence:** no database/private-file restore drill is claimed.

Use DOC/15 for implementation inventory, DOC/17 for dated production evidence, DOC/29 for execution order and DOC/33 for notification operations.
