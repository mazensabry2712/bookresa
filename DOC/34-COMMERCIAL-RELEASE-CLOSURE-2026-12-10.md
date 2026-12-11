# Commercial Release Closure — 2026-12-11

**Release candidate:** \`codex/commercial-release-closure-2026-12-10\`  
**Base main:** \`1f562bdfc91c6a0c062a58dc56eecf64a92b823b\`  
**Latest reminder-reliability candidate:** \`262111df2ccbc92c0ec28f502045e2a5a789d8e0\`. ${testLine}  
**Earlier application-code CI checkpoint:** GitHub Actions run [48680274707](https://github.com/mazensabry2712/bookresa/actions/runs/48680274707) on application-code revision `949d0076658908c868716ce7ce7282a4c0a8644a` passed: **860 passed, 1 skipped, 5,442 assertions** (44.72 seconds). PHPStan, PHP syntax scan, Pint, npm audit and Vite production build all passed. The one skipped test is the opt-in Kashier Sandbox smoke test; no live provider request or payment transaction is claimed. This is CI evidence only; the branch has not been merged or deployed.

**Earlier candidate test-harness revision:** `cc3a1b0e585906818df20334d28f092a5254eb99`; GitHub Actions run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654) passed **860 passed, 1 skipped and 5,442 assertions** in 40.93 seconds. This validates the regular SQLite suite, static analysis, formatting, dependency audit and production build. The opt-in MariaDB-specific test was not executed; it remains a separate local acceptance gate.

**Earlier candidate revision with MariaDB harness:** `08bdf58059cf707c4b56f013057391be305e5503`; CI run [48686845804](https://github.com/mazensabry2712/bookresa/actions/runs/48686845804) passed **860 passed, 1 skipped and 5,442 assertions** in 27.53 seconds. PHPStan, syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed. This run is SQLite-only; the MariaDB 12.3.4 integration suite has not yet been executed.

This document separates implemented code from commercial decisions, provider tests and production evidence.

## 1. Candidate implementation

| Area | Source status | Acceptance still required |
|---|---|---|
| Public commercial onboarding | Server-side quote and renewal estimate, 30-minute session fingerprint, revalidation under industry/module locks, explicit terms acceptance, 14-day trial and immutable snapshots | CI passed; production schema review, approved prices, hosted browser journey and Finance/legal approval remain |
| Industry Price Book | Versioned base prices, module rules, industry add-on prices and group rules with validation, Maker–Checker review, renewal-impact replay and publication; rollback-as-new-version captures a new Draft from a checksummed historical publication, restores price rows with new identities, and never reactivates history | Source/CI verified on run 48676566614; Finance/Product must still approve actual amounts, currency, period, effective dates, complimentary reasons, discounts and renewal treatment. No prices are invented; rollback monitoring and production verification remain |
| Legacy pricing writes | Direct legacy industry-price writes reject; old Plan edits redirect to governance; global module metadata editor cannot alter commercial state; direct global-price writes reject | CI route checks passed; deployed UI smoke test remains |
| Feature Invoice commission | Observer skips Feature Invoice payables; invoice settlement records commission only after confirming that exact payment owns the invoice; commission service independently verifies ownership | CI passed; signed global and representative commission policy approval remains |
| Duplicate settlement | Second successful payment is preserved and flagged on Payment/invoice, audit logged and shown in platform Payments; no duplicate entitlement or commission | CI passed; Finance/provider reconciliation and manual refund/correction decision remain; no automatic refund |
| Booking notifications | Durable per-channel outbox, `bookresa-live` isolation, future-appointment revalidation, moved-booking claim protection, fresh-token outbox retries and audited manual retry | Latest candidate CI run 48868128446 passed; local MariaDB schema/multi-process verification, production migration, Cron/worker proof and legacy-job disposition remain |
| Invoice reconciliation | A failed invoice/account operation is reported without blocking later accounts | CI passed; production command verification and log/alert ownership remain |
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

**Database-engine verification gap:** current CI still uses in-memory SQLite (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). A read-only Hostinger SSH query confirmed MariaDB Server 12.3.4, InnoDB and `utf8mb4_unicode_ci` server defaults. A guarded local harness using Laravel's `mariadb` driver is available through `phpunit.mariadb.xml` and `scripts/testing/run-mariadb-tests.ps1`; see DOC/36. It performs PDO version/engine/database/collation checks before any test migration and has not yet been executed. Pass the suite on local MariaDB 12.3.4, add real multi-process concurrency coverage, then perform the separate read-only production schema audit before migration.


New booking reminder jobs are sent only to \`bookresa-live\`; do not share this worker with the legacy \`default\` backlog. The previous production evidence recorded 16 legacy jobs: 8 \`BookingNotification\`, 6 \`BusinessBookingNotification\`, 2 \`SupportReplyNotification\`. They were not retried or deleted. Re-inspect and classify each before acting.

The candidate adds \`2026_12_10_000001_create_booking_notification_deliveries_table.php\`. The last known read-only production audit, before this migration was added, reported eight commercial-governance migrations pending. Assuming no intervening production deployment, the candidate adds one more pending migration. Re-run \`migrate:status\` and inspect the exact schema before any migration operation.

See DOC/33 for worker configuration, scheduler cadence, SQL diagnostics and manual retry. Source schedule declarations do not prove that Hostinger invokes Cron.

## 5. Required production acceptance sequence

1. Freeze the candidate SHA and compare it with the deployed Hostinger checkout. The latest CI-verified application-code revision is `262111df2ccbc92c0ec28f502045e2a5a789d8e0`; re-run CI whenever candidate source changes.
2. Take and verify a current database backup; include private uploads/storage.
3. Run a fresh read-only migration/status and schema audit for the exact candidate; confirm no partial DDL.
4. Restore the database and private files to an isolated target; verify integrity, application boot and tenant files.
5. Preserve successful CI evidence for implementation revision `949d0076658908c868716ce7ce7282a4c0a8644a` (run 48680274707: 860 passed, 1 skipped, 5,442 assertions). Re-run CI whenever candidate source changes before merge or deployment.
6. Complete Kashier sandbox and funds-flow reconciliation with the provider and Finance.
7. Configure only Finance-approved price-book versions; independently approve, publish and verify publication events.
8. Approve the commission agreement and payout controls.
9. Apply reviewed migrations in an approved window; verify schema and migration status.
10. Confirm Hostinger scheduler and dedicated queue worker; keep old queue jobs untouched until classified.
11. Smoke-test onboarding, invoice, checkout, settlement, duplicate settlement, refund and entitlement behavior in a controlled tenant.
12. Record the exact deployed SHA, route results, logs, payment references, scheduler cadence and restore result in DOC/17 only after they are observed.

## 6. Truth boundary

- **Implemented in source:** the workstreams in Section 1 exist on this release-candidate branch, including industry catalog rollback-as-new-version.
- **Application code CI verified:** revision `949d0076658908c868716ce7ce7282a4c0a8644a`, run [48680274707](https://github.com/mazensabry2712/bookresa/actions/runs/48680274707), passed with **860 passed, 1 skipped and 5,442 assertions**. The later candidate test-harness revision `cc3a1b0e585906818df20334d28f092a5254eb99` also passed complete regular CI on run [48685205654](https://github.com/mazensabry2712/bookresa/actions/runs/48685205654) with the same test totals. Both runs use SQLite; neither is evidence of a MariaDB execution. The one reported skipped test is the opt-in Kashier Sandbox smoke test; no live provider request is claimed.
- **Production verified:** not yet; no merge, deployment, migration, queue/Cron change, rollback publication on production, restore drill or live provider transaction was performed by this work.
- **Commercial/legal approval:** actual price book, commission policy and tax treatment remain pending.
- **Recovery evidence:** no database/private-file restore drill is claimed.

Use DOC/15 for implementation inventory, DOC/17 for dated production evidence, DOC/29 for execution order and DOC/33 for notification operations.
