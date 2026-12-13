## Inventory execution update — Inter-Warehouse Transfers — 2026-12-13

Inter-Warehouse Transfers and the follow-up unit-integrity safeguards are implemented on source main at commit c0c028c59a5ac8f785e2ed4124feef79fbcced66. CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed: **887 tests passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build passed.

Delivered scope:
- Tenant-owned transfer headers connect two different warehouses and store transfer number, lifecycle, creator/dispatcher metadata and dispatch idempotency fingerprint.
- Transfer lines snapshot product name, SKU and unit and track requested, dispatched and received quantities.
- Draft creation does not reserve or mutate stock.
- Dispatch locks the transfer, lines, source/destination warehouses, products and source balances; validates every source line before posting; then posts all source issues through RecordInventoryStockMovement in one transaction.
- A failed or insufficient line rolls back the complete dispatch. It cannot leave earlier lines issued while later lines remain unposted.
- In-transit quantity is dispatched less received and stays outside physical on-hand stock until destination receipt. Source stock and the product aggregate decrease at dispatch; destination stock and aggregate increase only when receipt is physically recorded.
- Destination receipt accepts one or more partial deliveries; quantities cannot be zero or exceed outstanding quantity. Each receipt is immutable and every receipt line links to the exact stock movement.
- States: Draft → Dispatched → Partially Received → Received; Draft → Cancelled. Dispatched transfers cannot be cancelled or reversed through this workflow.
- Dispatch and receipt requests use idempotency keys and payload hashes; identical replays are safe and conflicting key reuse is rejected.
- An in-transit warehouse cannot be deactivated. Already-dispatched quantities remain receivable if the product is archived later.
- Transfer summaries and receipt-history quantities are grouped by unit, preventing totals such as pieces and kilograms from being added together.
- Product measurement units are locked once stock movements, supplier-price rows, purchase-order lines or transfer lines exist; unused products can still change units.
- Bilingual list/create/detail/partial-receive screens are added to the workspace and Inventory navigation. Transfer creation/dispatch uses inventory.stock.transfer; receipt uses inventory.stock.receive.

Seven transfer feature tests cover full/partial completion, dispatch and receipt replay, insufficient source balance with no partial posting, over-receipt rejection, in-transit warehouse deactivation protection, receipt of an archived product, invalid/cross-tenant warehouse selection, draft-only cancellation, conflicting receipt idempotency payloads and mixed-unit summary rendering. The Inventory workspace suite separately tests measurement-unit immutability and pre-use editing.

**Release boundary:** source and CI only. Migration 2026_12_13_000004_create_inventory_stock_transfer_tables.php has not been run in production; transfer screens and unit-integrity source changes have not been deployed; no production transfer, warehouse, product balance, product unit or movement records have been created or changed. The prerequisite inventory migrations 000001–000003 also remain part of the separately reviewed inventory rollout. Authenticated Arabic RTL, English LTR, responsive, dark-mode and role-based visual acceptance remains open.

**Remaining inventory backlog:** draft transfer editing, maker/checker dispatch approval, damaged/lost/short shipment resolution, transfer return/reversal, transit aging/escalation, formal stock-count sessions and variance approval, batch/lot/serial/expiry tracking, location-specific reorder thresholds, location-aware POS deduction and COGS.

See DOC/41 for the transfer data model, lifecycle, posting invariants, test coverage and production release gates.

## Inventory workspace source delivery — 2026-12-12

Application source commit `68e7aa389fc9a5d905d0f41a22cff337b807d186` separates the Inventory overview, Products, Categories, product/category forms, stock receipt, issue, adjustment, Movement History and Stock Health report. CI [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed: 861 passed, 1 skipped, 5,408 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.

The UI refactor reuses the existing schema and protected stock movement action; it adds no migration and does not change production stock data. It is **not deployed**. Production remains on the separately verified checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. See DOC/37 and DOC/17.

## Latest production release checkpoint — 2026-12-12

- **Latest verified production checkout:** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, matching remote `origin/main` at verification. Hostinger uses a detached-HEAD checkout. This includes application source `b5b4379e6875628a37f8899a22b8f605629469ff` plus documentation updates.
- **Application CI:** [run 48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed on the application source: **859 passed, 1 skipped, 5,387 assertions**; PHPStan, syntax, Pint, npm audit, Vite build and artifact upload passed.
- **Documentation CI:** [run 48933496283](https://github.com/mazensabry2712/bookresa/actions/runs/48933496283) passed for the then-current documentation checkpoint.
- **Production runtime:** Hostinger, PHP CLI 8.4.28, MariaDB 12.3.4; application root `~/domains/bookresa.com/public_html`.
- **Database migrations:** the preceding application release applied nine migrations; production migration-history rows reached **101**. The exact release and schema evidence are recorded in DOC/33. No migration was run for the later Demo enrichment.
- **Demo enrichment:** the production command `bookresa:demo-enrich --no-interaction` completed successfully, Laravel caches were rebuilt and the homepage returned **HTTP 200**. Exact showcase and preserved pre-existing row counts are in DOC/34.
- **Preserved application data:** preceding release spot checks showed users **14**, tenants **7**, bookings **14**; no production data reset was performed for the Demo enrichment.
- **Pre-deploy database backup:** `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz` (65 KB); `gzip -t` passed; SHA-256 `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`. It has not yet passed a restore drill.

**Evidence boundary:** this proves the stated commit, CI run, migration execution, schema checks, data spot checks and homepage response only. It does **not** prove a successful authenticated workspace journey, new booking, real Kashier payment/refund, catalog publication with approved prices, WhatsApp activation, worker/scheduler cadence, or database/file restore. Those remain open until separately observed.

**Pre-deploy database backup:** `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz` (65 KB); `gzip -t` passed; SHA-256 `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`. It has not yet passed a restore drill.



**Snapshot date:** 2026-12-12  
**Source branch:** main  
**Latest application source commit verified in CI:** `68e7aa389fc9a5d905d0f41a22cff337b807d186`  
**Latest application CI:** [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) — 861 passed, 1 skipped, 5,408 assertions  
**Latest documentation CI before this update:** [49031207834](https://github.com/mazensabry2712/bookresa/actions/runs/49031207834) — successful on documentation commit `70b0bcc9d6d75bb452fd1d1735c7951cbeb08f2f`  
**Latest verified production checkout:** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; Demo enrichment completed successfully and homepage returned HTTP 200. The preceding release applied nine migrations and migration-history count is 101; no migration was run for Demo enrichment. See DOC/33 and DOC/34.  
**Purpose:** One ordered backlog for finishing, validating and commercially releasing BookResa without confusing implemented source code with proven production behavior.

This document is the execution register for the remaining work. It complements DOC/15 (code implementation), DOC/17 (production verification), DOC/23 (module catalogue), DOC/24 (commercial pricing), DOC/22 (pilot plan), and DOC/28 (sales representative policy). When an older snapshot conflicts with this document's dated evidence, use the newest evidence and update the older document in the same work item.

## Completed source release task — expand existing public Demo (2026-12-12)

The public Demo workspace was previously too sparse and enabled module keys without complete workspace workflows. The latest source `b5b4379e6875628a37f8899a22b8f605629469ff` now provides an explicit eight-module showcase and idempotent `bookresa:demo-enrich` command. CI [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: 859 passed, 1 skipped, 5,387 assertions.

**Production data enrichment completed:** checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17` was verified against `origin/main`; `bookresa:demo-enrich --no-interaction` completed; caches were rebuilt; homepage returned HTTP 200. No migration or data reset was run. Authenticated viewer screen and denied-write acceptance remain open. See DOC/34 for exact counts and evidence.


## Source update — 18-industry registry (2026-12-12)

Application commit `56fa58d6b167093287971bd9778c6a677f0b8649` expands the source `BusinessTypeSeeder` from 12 to 18 business types. CI [49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591) passed with 861 passed, 1 skipped and 5,398 assertions. The six new entries are Physiotherapy Center, Veterinary Clinic, Spa & Wellness, Nutrition & Dietetics, Automotive Service and Home Services. All 18 still receive the same six core defaults; specialist workflows and per-industry optional-module eligibility are not created by this seeder update. The deployed production checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; the new source update is not deployed or seeded in production. See DOC/36 for the complete capability matrix and build phases.

Add the vertical capability roadmap as a tracked product workstream: after the base booking and commercial release gates, implement complete reusable vertical capabilities in the sequence defined in DOC/36. Do not create customer-facing paid offers or claim vertical readiness merely from registry entries.

## Inventory workspace page separation — source implementation

The Inventory interface has been separated into Overview, Products, Categories, product master-data forms, stock receipt, stock issue, physical-count adjustment, Movement History and Stock Health Reports. The existing stock action remains the authoritative balance writer: product-row locking, database transaction, idempotency, immutable before/after snapshots and non-negative balance protection are preserved. This UI/routing refactor does not require a schema migration and must not reset or rewrite inventory records.

The next inventory domain work remains open: suppliers and purchase orders/partial receiving; multi-warehouse locations and controlled transfers; stock-count sessions and variance approvals; batches/serials/expiry; barcode-assisted operations; POS and repair-parts consumption; supplier price history and replenishment planning. Track each as a separate domain workflow with permissions, immutable history and tests. Do not market them as existing capabilities. See DOC/37.

**Inventory acceptance regression checkpoint — 2026-12-13:** commit `6f472de5ee93b799af1abad15f83542215472f8b` adds workspace-owner page acceptance, product/category form separation, dedicated receipt/issue/count flows, duplicate-submit idempotency, non-negative balance rejection and cross-tenant product/stock-write denial. CI [49035042233](https://github.com/mazensabry2712/bookresa/actions/runs/49035042233) passed: **864 passed, 1 skipped, 5,462 assertions**; PHPStan, syntax, Pint, npm audit and Vite build passed. This is automated source verification only. The Inventory UI remains undeployed; manual Arabic/English RTL/LTR, responsive, dark-mode and authenticated production acceptance remain open. No production data or schema was changed.

## Historical production E2E checkpoint — 2026-12-08

The Customer Portal's core booking-to-account journey was completed on Hostinger production at `e30e21dc35ad14fc181cf208565b6efe34067ab6` using a clearly labelled demo booking, not a real customer's data.

- Booking `BR-277993` (booking ID 12) was created through the public booking form for Demo tenant 6, Signature Haircut (service 3), staff 3, 2026-12-09 at 10:00 `Africa/Cairo`, 250 EGP, cash. The persisted booking is `pending` and `unpaid`; no payment was collected.
- Customer booking email with a signed 72-hour claim link was received. The demo workspace owner notification was also received.
- The queue initially contained four `bookresa-live` jobs after the booking. It later drained to zero; two database notifications were recorded: `BookingNotification` for the customer and `BusinessBookingNotification` for the workspace owner. `failed_jobs` remained zero. The 16 legacy `default` jobs were unchanged and not processed.
- The claim link was opened, the customer account was created and automatically authenticated, and exactly one profile link was verified for the booking's customer under tenant 6. The dashboard showed one linked activity and the booking with its pending/unpaid state; no payment total was presented as collected.
- Customer logout/login succeeded. Password-reset email was received, the password was changed, and login using the new password succeeded.
- Production claim-security probes: an expired signed claim URL returned HTTP 403; replaying a claim for the already-linked profile while unauthenticated returned HTTP 409. A read-only DB check confirmed one profile link and an active, email-verified account.
- CI regression coverage at application commit `ed3e6826eb428197ed4a522cced17a98b81f3f06` includes different-account claim rejection, explicit cross-tenant dashboard isolation and second-workspace profile linking. Those additional negative/multi-workspace cases are automated-test evidence, not live production-browser tests.

**Phase 1 core production E2E is complete.** The 2026-12-08 baseline migration/schema audit is also complete for the source files present at that date. Remaining P0 operations are individual review/disposition of the 16 legacy default-queue jobs, scheduler/worker monitoring and database/file restore drills. Re-audit the exact new migration set before any later release. Kashier sandbox, broader browser/accessibility review, WhatsApp activation and commercial launch gates remain open.

## Historical source and commercial-governance checkpoint — 2026-12-09

The latest application-code commit verified by CI is `cc7c4bc609ac5553d565001cb3f640cfe871917d` (run 3639: 858 passed, 1 skipped, 5,340 assertions). PHPStan, PHP syntax scan, Pint, npm audit (0 vulnerabilities) and Vite production build all passed.

### Commercial Catalog Studio — source status

Implemented and CI-verified:
- Mandatory industry-base pricing, optional module eligibility/prices, deterministic group pricing and consolidated base-plus-add-on invoice lifecycle.
- Detached versioned catalog candidates with source-version linkage and canonical checksums.
- Snapshot structural/ownership/price/effective-window validation.
- Draft-only edits for industry base prices, module availability, industry module prices and group-price rules (add, replace and deactivate).
- Read-only candidate renewal impact replay, currency-separated exposure, exclusion reasons, source/candidate checksum checks and no-mutation guarantees.
- Independent Maker–Checker approval, self-approval prevention and stale-impact refresh protection.
- Separate platform-wide global module-pricing versions, immutable source baselines, draft-only edits, complete-catalog/source-history validation, and independent Maker–Checker review with impact-preview fingerprint protection. Industry candidates cannot change their embedded global module/pricing snapshot.
- Controlled industry catalog publication after independent approval: rechecks source and financial impact under locks, projects the four industry pricing sections in one DB transaction, writes an append-only publication event and supersedes the previous Published version.

Still not implemented / not approved for live release:
- Industry-catalog rollback-as-new-version, publication monitoring/reconciliation and production migration verification.
- Public onboarding/customer acceptance and hosted checkout for the final selected industry configuration.
- Approved production price book, Finance/legal decisions, production migration re-audit and real Kashier E2E.

Industry and global Draft editors do not write live pricing tables. Global module direct price create/deactivate endpoints are blocked; direct global pricing-mode changes are no longer accepted in the legacy Global Modules editor. Global module pricing has a controlled atomic publisher, append-only publication events and rollback-as-new-version. Industry Catalog Studio now also has controlled atomic publication: after maker/checker approval and a separate publisher, it rechecks source and financial impact under locks, projects mandatory base prices, module availability, industry module prices and group-price rules in one transaction, records an append-only event and supersedes the previous Published version. Industry rollback-as-new-version is still open. The older industry Catalog Studio direct live-write routes remain a separate write surface and must be retired or explicitly restricted before broad commercial use.

### Production boundary recorded on 2026-12-09 (historical; superseded)

The statement in this subsection described the position on 2026-12-09 only. The later 2026-12-12 release deployed `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` and applied the nine pending migrations. The deployment does not approve production prices, publish a live catalog, prove paid checkout or prove Kashier collection; those commercial gates remain open.

## 1. Status rules

Use these meanings consistently:

- **Implemented:** source code and automated coverage exist. This does not prove production deployment.
- **Deployed:** the matching application commit is running on Hostinger.
- **Production-smoke-tested:** a real production route, command or integration was exercised and its observed result recorded.
- **End-to-end verified:** the entire user/business/provider workflow completed with the expected external result.
- **Pending / unverified:** no current evidence was collected. Do not mark complete because a class, route, migration, feature flag or CI test exists.

A task is complete only when its acceptance evidence is recorded. Never mark a business capability complete solely because a module key is registered.

## 2. Historical verified baseline — 2026-12-08

### 2.1 Source and automated verification

| Item | Verified state |
|---|---|
| Main application-code commit | ed3e6826eb428197ed4a522cced17a98b81f3f06 |
| Verified production release commit | e30e21dc35ad14fc181cf208565b6efe34067ab6 |
| GitHub Actions | CI run 48084802999 completed successfully on source commit ed3e6826eb428197ed4a522cced17a98b81f3f06 |
| Pest | 743 passed, 1 skipped, 4,411 assertions |
| Static analysis | PHPStan passed |
| Build and dependencies | PHP syntax scan, changed-file Pint, npm audit and Vite production build passed in the successful CI run |
| Workflow | Direct-to-main maintenance; no feature branches or PRs for this work |

The successful application CI run verifies source commit `ed3e6826eb428197ed4a522cced17a98b81f3f06`; documentation-only follow-up CI run `48085539595` passed for main HEAD `e30e21dc35ad14fc181cf208565b6efe34067ab6`. Production is now deployed at `e30e21dc35ad14fc181cf208565b6efe34067ab6`, and the Customer Portal auth-routing change and core production E2E journey are verified. CI and this portal test do not prove live Kashier transactions, database restore readiness, complete browser/accessibility QA, external WhatsApp activation or commercial launch readiness.

### 2.1.1 Customer Portal source follow-up — 2026-12-08

A code review of the deployed Customer Portal identified a guard-specific redirect gap:
- Guest requests protected by `auth:customer` could fall back to the generic application login route instead of `customer.portal.login`.
- An authenticated customer opening a `guest:customer` route could fall through the generic web-user redirect and land on the public home page instead of the customer dashboard.

Source fix committed directly to `main`:
- Commit `8a3cbf1cfa72a5418ee2db89e83fc466c3000c1e` — configures Customer Portal-specific guest and authenticated-user redirects while preserving existing workspace/admin redirect behavior.
- Commit `3d36f54622f2b13ecd05b8b47d1eacb98e6e3a02` — adds regression coverage for guard redirects, signed 72-hour claim-link generation/opening and dedicated customer password reset/login.
- Commit `ed3e6826eb428197ed4a522cced17a98b81f3f06` — Pint formatting correction; this is the latest source/main commit.
- CI run `48084802999` completed successfully: 743 passed, 1 skipped, 4,411 assertions; PHPStan, PHP syntax scan, Pint, npm audit and Vite production build passed.

**Release outcome — 2026-12-08:** the source change was deployed to production at `e30e21dc35ad14fc181cf208565b6efe34067ab6`. Customer Portal guest routing returned HTTP 302 to the dedicated login route, the login page returned HTTP 200, and workspace login remained HTTP 200. The real demo booking, queued customer/owner notifications, signed claim, account creation, dashboard, logout/login, password reset and claim-link security probes are recorded in the latest production E2E checkpoint above.

### 2.2 Production application and database

- Hostinger production is verified on `main` at commit `e30e21dc35ad14fc181cf208565b6efe34067ab6`; the working tree was clean and `origin/main` matched.
- Runtime previously observed during this release: Laravel 13.32.0 and PHP 8.4.28.
- The dedicated Customer Portal migration, 2026_12_08_000001_create_customer_account_tables.php, was run explicitly with --path and recorded in migration batch 16.
- The following tables were verified after migration: customer_accounts, customer_account_password_reset_tokens and customer_account_customers.
- Portal routes were listed and the login, forgot-password and public site routes returned HTTP 200.
- Production Vite assets were built in CI and the matching build artifact was deployed manually because Node was not available in the Hostinger shell.
- Database backup created before the Customer Portal migration: ~/backups/bookresa-pre-customer-portal-20261208T055046Z.sql.gz. Size was approximately 85 KB. SHA-256: d4b770f76c4b8b96d4c473029ab5ce22ed02392635ff03b8e3cc21fb33cae4cc. gzip integrity, checksum and representative table definitions were verified. A separate restore drill has not been completed.

**Important migration boundary:** only the Customer Portal migration was explicitly run by path in this deployment sequence. Do not infer that every migration present on main has been applied. Run and review the complete production migration status before any broad migrate command. In particular, the workspace feature-billing, inventory and sales-commission/payout migrations listed in DOC/15 and DOC/17 need an explicit production status check and release decision.

### 2.3 Mail, queue and scheduler

- A direct, non-queued SMTP test message was accepted by Laravel's SMTP transport and was then visibly received in the test Gmail Inbox. This proves one message was delivered; it does not prove every notification template or queue path.
- Queue connection is database. DB_QUEUE was changed to bookresa-live and config cache was rebuilt.
- The new worker script is ~/bin/bookresa-live-queue.sh. It uses /usr/bin/flock, consumes only bookresa-live, stops when empty, has a 45-second max runtime, 60-second job timeout and 3 tries. Database retry_after was 90 seconds.
- The scheduler script is ~/bin/bookresa-scheduler.sh. It logs to ~/logs/bookresa-scheduler.log and uses a non-blocking flock lock.
- Two hPanel Cron Jobs were saved with every-minute schedules:
  - /bin/bash /home/u925543407/bin/bookresa-scheduler.sh
  - /bin/bash /home/u925543407/bin/bookresa-live-queue.sh
- New automatic invocations were observed in the scheduler and worker logs. The observed timestamps include gaps, so sustained one-minute cadence and successful execution of every scheduled business command still require monitoring.
- Scheduler invocations that were checked returned “No scheduled commands are ready to run” at those moments. This is a successful scheduler invocation, not proof that all scheduled commands completed.
- On the controlled production booking `BR-277993`, four jobs were observed on `bookresa-live`; a subsequent read-only check found the live queue empty, two database notification rows (`BookingNotification` and `BusinessBookingNotification`) and zero failed jobs. The user confirmed both the customer invitation email and the workspace-owner notification email arrived.
- **Sixteen old jobs remain on the default queue and have not been processed or deleted.** They were classified as 8 BookingNotification, 6 BusinessBookingNotification and 2 SupportReplyNotification jobs. The booking notifications relate to appointments whose dates had passed; the two support-reply jobs relate to a ticket still marked in progress. Do not run a worker on default, queue:retry all, or delete these records without individually reviewing and documenting their disposition.

### 2.4 Customer Portal current state

Implemented and deployed in source/production:
- Separate global customer-account model and customer guard.
- Signed 72-hour booking-email profile-claim link.
- Account creation or attachment to an existing account for the exact claimed customer profile.
- One-account-per-customer-profile database constraint and tenant-scoped profile relationship.
- Portal dashboard and booking history limited to explicitly linked profiles.
- Amount summaries grouped by currency and based on payment/cash records.
- Booking notification template includes the claim action when the customer has an email address.
- Password reset routes and notifications.

Production verification completed:
- Portal login, forgot-password and related public routes returned HTTP 200.
- The production database contains the three Customer Portal tables.
- SMTP delivery of a plain test email was confirmed in Gmail.

Production end-to-end verified on 2026-12-08:
- Public demo booking `BR-277993` (ID 12) persisted as `pending` / `unpaid`, cash, 250 EGP, for 2026-12-09 10:00 `Africa/Cairo`.
- Customer invitation and workspace-owner notification emails were both received. Four live queue jobs drained to zero; two expected database notification records were present; `failed_jobs` was zero.
- The signed 72-hour customer claim link was opened. Account creation and automatic sign-in succeeded; one explicit customer-profile link under the correct tenant was verified.
- Customer dashboard displayed the linked workspace and booking. Customer logout/login succeeded. Password-reset email was received, password changed, and login with the new password succeeded.
- Expired claim URL returned HTTP 403. Replaying the already-claimed profile without authentication returned HTTP 409. Linked account was active and email-verified; exactly one profile link existed.
- Automated CI coverage additionally covers different-account claim rejection, cross-tenant dashboard isolation and linking a second workspace profile; these additional cases have not been manually exercised against production.
- Central phone OTP and phone-only account claiming are not implemented; the current claim flow depends on the signed booking-email link.

### 2.5 Safe demo test fixture

The production demo workspace was inspected read-only:
- Tenant slug: bookresa-demo-salon; tenant ID 6; status active.
- Display name: Luna Beauty Lounge.
- Profile timezone: Africa/Cairo; locale: ar.
- Business hours observed: 10:00–21:00, with Friday closed.
- Five active services, four customer records, eight bookings and two active staff profiles were present.
- Signature Haircut is service ID 3, price 25,000 minor units (250 EGP), duration 30 minutes; it is assigned to Mariam Adel.
- Cash was the only payment method available during inspection.
- Availability API returned slots for 2026-12-09, including 10:00, when queried. Availability is dynamic and must be checked again immediately before booking.
- The demo primary owner uses an internal bookresa.com mailbox, not the test customer's mailbox.

A public demo booking queues both a customer `BookingNotification` and a `BusinessBookingNotification` for the demo owner. This behavior was exercised in production by `BR-277993`, and the user confirmed both emails arrived. Future tests must still notify the operator and confirm the owner notification recipient before creating another booking.

## 3. Ordered execution roadmap

Work through one phase at a time. The first incomplete phase is the current task; do not jump to new paid modules while a P0 release gate remains open.

| Order | Workstream | Priority | Current status | Exit condition |
|---:|---|---|---|---|
| 1 | Customer Portal production E2E | P0 | Core production E2E complete; additional cross-account/multi-workspace negative cases covered by CI, not live browser QA | Signed invite received, account created, profile linked, portal/login/reset verified; satisfied for the core journey |
| 2 | Queue backlog and notification operations | P0 | New customer/owner notification path processed and delivered; 16 legacy default jobs still held; scheduler cadence/due-command evidence remains open | Old jobs individually dispositioned and scheduler/worker operations monitored |
| 3 | Production migration and schema release review | P0 | **Migration application complete 2026-12-12:** nine pending migrations applied, migration-history count 101, all current source migrations Ran; 15 unmatched legacy history names preserved | Complete a separate-database restore drill, uploaded/private-file restore, and provenance review of the 15 preserved legacy history rows |
| 4 | Kashier and payment E2E | P1 | Code and automated tests exist; real sandbox E2E pending | Success, decline, duplicate, late settlement, retry and refund matrix passes |
| 5 | Industry catalog, Feature Billing and sales-finance release | P1 | Application and schema deployed 2026-12-12; controlled publish is implemented, global pricing supports rollback, but industry rollback-as-new-version, approved live prices, public checkout and provider/legal gates remain open | Industry rollback, approved price book, actual catalog publication, hosted checkout/settlement/refund E2E and Finance/legal sign-off |
| 6 | Vertical-specific product modules | P2 | Some catalogue entries exist; specialist workflows remain incomplete | Approved module scope implemented and accepted per target business type |
| 7 | WhatsApp Business and AI receptionist | P2 | Integration/source exists; Meta activation and real-number E2E incomplete | Meta onboarding complete and real inbound-to-booking workflow verified |
| 8 | Production hardening and browser QA | P1 | Partial smoke checks complete | Restore drill, UX/accessibility/load/security and operational monitoring signed off |
| 9 | Egypt pilot and commercial launch | P2 | Playbooks and CRM exist; real pilot evidence still required | Five-business pilot evidence and approved pricing/finance/legal gates |
| 10 | Premium growth capabilities beyond the first Catalog Studio release | P2/P3 | Catalog drafts, validation, renewal impact replay, independent Maker–Checker and controlled publication are implemented/CI-verified and deployed; global pricing rollback exists; industry rollback-as-new-version remains open | Industry rollback, production price approval/reconciliation, public workspace builder, Smart Recipes, secure Custom Offers, dependency graph, trusted usage metering, safe industry switching and Pricing Intelligence pass DOC/31 acceptance criteria |

## 4. Phase 1 — Customer Portal end-to-end acceptance

**Objective:** prove the entire customer journey on production without using a real customer's data.

### Steps

1. Recheck the demo booking page and live availability. Do not rely on yesterday's slot list.
2. Use the demo workspace and a clearly labeled test identity. The previously inspected candidate was Signature Haircut, Mariam Adel, 250 EGP, 30 minutes, cash only. Use a fresh slot returned by the live availability endpoint; do not assume 10:00 is still free.
3. Create one booking with the test mailbox, a phone number controlled by the tester, and a note that clearly identifies it as a Customer Portal E2E test.
4. Expect two queue jobs: one customer booking notification containing the signed claim link, and one workspace-owner notification. Verify both recipients and the exact queue before allowing the live worker to process them.
5. Confirm the customer invitation reaches the test Inbox and contains a valid signed link with a 72-hour expiry.
6. Open the link in a private browser session. Verify the correct workspace and customer profile are shown. Create an account with a strong unique password.
7. Verify the customer guard logs the new account in and the customer dashboard displays only the explicitly linked profile and booking.
8. Confirm booking status and currency/amount display. A cash booking is not a collected payment: do not show it as paid unless an actual cash collection is recorded.
9. Sign out and sign back in. Test password reset end-to-end using the email link.
10. Verify the same account can later link a second profile from another workspace only through that second profile's own signed booking-email link.
11. Verify a different account cannot claim an already-linked profile, expired links fail, and a profile from another tenant never leaks into the dashboard.
12. Record the booking reference, job IDs, mail result, account/profile IDs (internal log only), screenshots and final DB assertions in the QA record. Do not store the test mailbox password or claim URL in Git.

### Acceptance criteria

- [x] One test booking exists under the correct demo tenant/customer: `BR-277993`, tenant 6, booking ID 12.
- [x] Customer invitation is delivered to the booking email, and the demo-owner notification is delivered to the expected internal mailbox (user-confirmed).
- [x] The invitation link was signed, profile-specific and valid for the 72-hour claim window.
- [x] Account creation succeeded, the account is active/email-verified, and exactly one profile link was verified.
- [x] The portal displayed the linked customer profile and booking; the cash booking remained unpaid and no payment was falsely reported as collected.
- [x] Login, logout and password reset work, including a login after the password change.
- [x] Existing workspace login remained HTTP 200 after deploying the customer-guard redirects.
- [x] An expired signed claim URL returned HTTP 403; replaying the already-claimed profile while unauthenticated returned HTTP 409.
- [x] No job from the legacy default queue was processed; the 16 legacy jobs remained unchanged.
- [x] CI covers different-account claim rejection and cross-tenant dashboard isolation. Live production execution of those two additional negative cases remains optional follow-up, not claimed as browser evidence.

**Phase 1 core production E2E: COMPLETE on 2026-12-08.** The second-workspace profile-link scenario is covered by automated tests; it has not been exercised manually on production.



**Known boundary:** the application currently has email/password accounts and signed email claiming. Central phone OTP and phone-only claiming are future work, not a production capability.

## 5. Phase 2 — Queue, notifications and Scheduler operations

### 5.1 Keep old messages isolated

The 16 old jobs on default are not a retry backlog to release blindly. Their original booking dates are in the past; two support messages may still be relevant, but must be reviewed in the support ticket context.

Required actions:
- Keep every production worker restricted to bookresa-live.
- Never run queue:work without an explicit queue name on this host.
- Never run queue:retry all.
- Review the two SupportReplyNotification jobs against the current ticket state and actual response relevance.
- Decide the stale booking notices individually. Prefer a documented, auditable retirement/disposition over delivering expired booking emails.
- Record queue counts before and after each approved action. Preserve database evidence; do not truncate jobs or failed_jobs.

### 5.2 Prove new-message processing

- Create one controlled event that queues a new customer notification and its corresponding workspace notification.
- Verify both jobs use bookresa-live.
- Confirm the worker claims and completes each job, expected notifications are recorded, both expected mail deliveries occur, and failed_jobs remains zero.
- Test a controlled failure only in a safe non-production environment; verify retries and failure recording there.
- Continue monitoring queue depth, oldest-job age, failures, worker logs and mail delivery.

### 5.3 Prove scheduled commands

Current scheduled command list includes:
- modules:expire-entitlements — hourly.
- subscriptions:expire — hourly.
- bookresa:generate-usage-periods — hourly at minute 15.
- bookresa:generate-workspace-feature-invoices — hourly at minute 25.
- bookresa:finalize-workspace-feature-cancellations — hourly at minute 35.
- bookresa:send-booking-reminders — hourly.
- bookresa:expire-pending-booking-payments — hourly.
- bookresa:send-billing-notifications — daily at 09:00 UTC.

Verify each command's required production tables before its due time. In particular, feature-invoice generation depends on the workspace feature-billing schema. Inspect Laravel logs around every scheduled run and record the command's actual effect. “No scheduled commands are ready to run” is normal when no task is due and does not prove that due tasks succeed.

## 6. Phase 3 — Production migration audit and recovery (migration application complete; restore evidence pending)

**Read-only migration and schema audit completed on 2026-12-08.** No migration command was run to change production.

Verified evidence:

- Laravel reported 92 migration-history rows in the production database.
- All 77 migration files present in the current source tree were recorded as Ran; no current source migration was pending.
- Fifteen migration-history names had no matching file in the current source tree. They are legacy provenance records and must be preserved, not deleted.
- All 43 expected application tables were present.
- The reviewed schema showed 133 foreign-key column mappings and 124 constraints.
- The checked product/category/company and tenant relationship integrity queries returned zero orphans.
- Workspace feature-billing tables were present but empty; module pricing, tenant entitlements and legacy module purchase records were empty at the time of the audit.
- The audit verified schema presence and selected referential integrity only. It did not verify a database restore, live payment collection, scheduler operation or commercial readiness.

The 2026-12-12 deployment subsequently applied all nine pending migrations: migration history increased from 92 to 101, all current source migration files were recorded as Ran, and the new catalog/pricing/trial-rule/publication-history schema was verified. The 15 historical migration names without current source files were preserved. See DOC/33 for the exact nine names and release proof.

### Remaining recovery work

1. Restore the 2026-12-12 production backup to a separate database and prove that the restored schema can be read.
2. Restore uploaded/private files into an isolated target and verify representative file access.
3. Reconcile the 15 preserved historical migration names to their original project/schema provenance without deleting or rewriting history.
4. Keep future migration audits tied to the exact candidate source SHA; no current migration is to be re-run merely because this historical plan once called it pending.
5. Do not run production seeders, destructive resets or blanket queue retries as part of recovery.

**Migration application is complete for the 2026-12-12 release. Database and file restore drills and legacy migration provenance reconciliation remain open.**

## 7. Phase 4 — Kashier and financial end-to-end verification

The provider-neutral payment core, Kashier adapter, signed return/webhook handling, server-side verification, idempotency, refund and retry logic exist in source and have automated coverage. Real provider E2E evidence is still required.

### Required sandbox matrix

- Successful hosted checkout, valid return and matching verified webhook.
- Declined payment and provider timeout.
- Pending/processing session expiration and verified terminal result.
- Duplicate webhook delivery and replay/idempotency.
- Invalid signature, wrong merchant, order reference, amount or currency.
- Late settlement after local expiry/cancellation.
- Full and partial refund; repeated refund event; refund after a cash or commission event.
- Retry after eligible failed/expired payment without creating duplicate payable or booking charge.
- Subscription payment and booking payment remain distinct.
- Consolidated WorkspaceFeatureInvoice checkout, duplicate webhook, late settlement and refund, once its production schema is released.

For every case, compare provider transaction details with local Payment, payable, booking status, commission allocation, refund and audit records. A browser redirect alone must never mark a payment as paid.

### Business and legal gates

- Confirm the provider permits the intended platform collection and independent-workspace funds model.
- Obtain legal/commercial approval for who receives funds, who issues invoices, how refunds/disputes are handled and whether manual remittance is acceptable.
- Keep automated split settlement, deposit/partial upfront booking checkout and full double-entry accounting clearly marked as not implemented unless separately delivered.
- Keep live money collection or paid-feature sales disabled until the relevant provider, legal and production gates are accepted.

## 8. Phase 5 — Feature Billing, sales finance and module catalogue

### Feature Billing

Source contains individual feature selections, immutable price snapshots, a consolidated workspace invoice, Admin Grants, cancellation/renewal rules and signed payment reconciliation. Production readiness still requires:
- Verify the feature-billing migration and all related tables in production.
- Approve real prices, currency, billing periods, business-type eligibility, cancellation and refund terms.
- Verify one invoice per workspace billing account/cycle and one currency/billing period per active billing account.
- Test free selection, paid selection, trial boundary, Admin Grant over a paid selection, cancellation at period end, invoice checkout, duplicate/late payment and refund.
- Add revenue reporting separate from base subscription revenue, booking payments and refunds.
- Decide tax/legal invoice presentation, invoice numbering, grace/dunning, partial-refund and chargeback rules.
- Do not enable paid add-on sales until the entire release gate passes.

### Sales representatives and payouts

Current source contains sales leads, referral attribution, commission policies, manual payables, payout allocation and proof/review logic. Relevant schema migrations are applied in the 2026-12-12 release; production Finance/Sales UI smoke tests, historical backfill and external-transfer verification remain open for:
- representative portal access, exact verified-email linking and access revocation;
- effective-dated global and representative-specific commission policies;
- subscription and feature-invoice eligibility switches;
- historical commission backfill dry-run and approved execution only;
- mixed commission/manual payable payout, partial allocation, proof upload, independent review and rejection/resubmission;
- Finance-versus-Sales permission boundaries and tenant/representative data isolation.

Payout records document externally executed transfers. They do not execute bank or wallet transfers. Keep feature-invoice commissions disabled until Feature Billing and commercial terms are approved.

### Master module catalogue

DOC/23 is the authoritative scope. Current source registry includes six core modules:
- appointments
- calendar
- customers
- services
- staff
- notifications

It also registers four optional catalogue keys:
- payments
- invoices
- inventory
- branches

Registration and a menu entry do not prove a complete workflow. In particular, invoice registration is not a full accounting system; inventory and branches require workflow-level verification before commercial claims.

The source now registers eighteen business types: clinic, dental clinic, beauty salon, barber, gym, fitness studio, training center, tutor, consultant, photography, repair service, agency, physiotherapy center, veterinary clinic, spa & wellness, nutrition & dietetics, automotive service and home services. The six additional service categories reuse the generic six-core scheduling baseline only. All eighteen types still need differentiated, tested `module_business_types` eligibility and vertical workflows before BookResa may market specialist packages. Registry availability is not proof of domain-complete functionality.

### Proposed specialist modules not yet accepted as complete product workflows

- POS and walk-in checkout.
- Packages and prepaid sessions with redemption.
- Memberships and recurring renewals for gyms/studios.
- Staff/provider commissions and settlement.
- Waiting list and cancellation backfill.
- Workspace customer CRM follow-up pipeline (distinct from the platform's Sales CRM for BookResa prospects).
- Digital intake, consent and custom forms.
- Rooms, chairs, equipment and shared-resource booking.
- Loyalty, points and rewards.
- Advanced revenue, utilization, retention and staff-performance reports.
- Multi-branch operations with branch-level staff, schedules, inventory, finance and permissions.
- Full inventory lifecycle: purchasing, stock adjustments, transfers, suppliers, valuation and reconciliation.
- Full accounting, tax and invoice/legal compliance.

Do not sell a proposed capability as available. For clinics, appointment management is not an electronic medical record: patient charts, diagnoses, prescriptions, lab records and clinical workflows require a separate, privacy-focused product scope and legal review.

### Premium Catalog Studio and commercial growth layer — remaining work

DOC/30 defines the mandatory industry base subscription, industry-specific module configuration and Super Admin group final-price model. Industry Catalog Studio now includes detached snapshots, provenance validation, draft-only pricing edits, read-only renewal impact replay, independent Maker–Checker approval and controlled atomic publication across all four industry pricing sections. Controlled publication is implemented, CI-verified and present in the deployed application. No live approved price-book publication or commercial customer journey is claimed. Industry rollback-as-new-version and the release gates in DOC/17 remain open before paid customer journeys.

Recommended next sequence:

1. Implement industry-catalog rollback-as-new-version, reconciliation and production verification. Controlled transactional publication, immutable publish history and previous-version superseding are now implemented and CI-verified for both global module pricing and industry-scoped catalogs.

Keep future analytics read-only. Never let a recommendation or AI process change a price, publish a catalog version, grant a module or initiate a charge without an authorized human action.

The detailed permissions, architecture, UI behaviors, data safeguards and test matrix are in DOC/31.

## 9. Phase 6 — WhatsApp Business and AI receptionist

The repository has WhatsApp integration, inbound/outbound message foundations, conversation storage, delivery tracking, team inbox and assistant code. This is not evidence that a real business number or Tech Provider onboarding is production-ready.

Previously observed Meta onboarding state:
- Independent Tech Provider onboarding was incomplete (0/2).
- Business verification remained required.
- App settings/video documentation review remained incomplete.
- The Meta test number showed a code-required status.

Required work:
1. Complete Meta business verification and app review/Tech Provider steps.
2. Activate and verify the intended WhatsApp Business number; confirm display name and required business/profile details.
3. Verify webhook subscription, signature verification, inbound message idempotency and delivery callbacks.
4. Configure and verify templates and allowed messaging windows; implement consent/opt-out and rate-limit behavior.
5. Test inbound text, media/unsupported content, duplicate events, delayed callbacks, provider outage, retry and handoff to a human receptionist.
6. Test the complete customer flow: identify workspace, answer from real service data, query actual availability, create booking, confirm only after persistence, and hand over when uncertain.
7. Prove the AI never invents services, prices, staff, availability or successful booking status.
8. Host the model/inference service with monitoring, capacity, secrets, fallback and privacy controls. A local laptop model experiment is not production hosting.
9. Verify message costs, tenant billing, usage limits and customer consent before enabling the feature for paid workspaces.

## 10. Phase 7 — Production hardening and QA

### Recovery and monitoring
- [ ] Restore the database backup to a separate database and validate row/table counts.
- [ ] Back up and restore public and private uploads plus any local proof/attachment storage.
- [ ] Confirm APP_DEBUG=false, HTTPS, secure/HTTP-only cookies, CSRF behavior and security headers.
- [ ] Verify PHP-FPM and CLI versions, OPcache and cache invalidation behavior.
- [ ] Monitor live queue depth, failed_jobs, scheduler output, Laravel errors, SMTP delivery and disk usage.
- [ ] Confirm lock behavior and process limits on the Hostinger plan.
- [ ] Record an incident/rollback runbook and prove the safe recovery path.

### Browser and accessibility QA
- [ ] Arabic RTL and English LTR on desktop, tablet and mobile.
- [ ] Light and dark themes, including forms, menus, tables, dialogs and empty/error states.
- [ ] Keyboard-only operation, focus order, visible focus, labels and screen-reader checks.
- [ ] Booking availability and submit flow across service/staff/date changes.
- [ ] Customer Portal registration, claim, login, logout, password reset and booking history.
- [ ] Public marketing pages, workspace navigation and platform-admin critical screens.
- [ ] Responsive images, fonts, loading states, empty states and validation errors.

### Performance and resilience
- [ ] Load/concurrency test booking slot locks and duplicate requests against production-like MySQL.
- [ ] Test concurrent claims for one customer profile and cross-tenant isolation.
- [ ] Review slow queries, indexes, N+1 queries, queue retry behavior and worker memory.
- [ ] Verify backup retention, log rotation, storage capacity and mail deliverability monitoring.

## 11. Phase 8 — Egypt pilot and commercial launch

Use DOC/22, DOC/24, DOC/25, DOC/26, DOC/27 and DOC/28 as the business playbooks.

- Start with a focused five-salon/barber pilot rather than claiming all twelve verticals are ready.
- Activation requires the business to finish configuration and receive its first real customer booking. Test bookings do not count.
- Record setup friction, real booking outcomes, owner/receptionist adoption, support requests, retention and willingness to pay.
- Price anchors in DOC/24 are research hypotheses, not approved public prices. Use only current approved Feature Catalog pricing.
- Do not promise features, integrations, discounts, conversion gains or payment methods that are not live and verified.
- Recruit/pay representatives only after the new payout migrations, representative portal, commission policy, Finance proof/review and legal/contract gates are verified.
- Do not collect paid-feature money before migration, sandbox, pricing, tax/legal and support gates are signed off.

## 12. Definition of launch-ready

BookResa is ready for a controlled commercial release only when all applicable items below have evidence:

1. The Customer Portal E2E journey succeeds on production with a test identity.
2. New queue notifications are delivered and old default jobs have an approved disposition.
3. All production migrations are classified and the released schema matches the deployed source.
4. The scheduler's due commands execute successfully, not merely appear in schedule:list.
5. Kashier sandbox checkout, webhook, duplicate, decline, expiry, late settlement and refund cases pass.
6. Provider and legal approval exists for the actual funds flow and invoice obligations.
7. Paid feature selection, invoice, grant, cancellation, renewal and refund rules are validated.
8. The marketed module claims match complete workflows available to the selected business type.
9. WhatsApp AI is described as unavailable until Meta onboarding and real-number E2E are complete.
10. Restore, monitoring, browser, accessibility and concurrency checks are signed off.
11. At least the first five pilot workspaces are measured against the activation definition and commercial decision gate.
12. DOC/15 and DOC/17 are updated with exact commit, migration batches, test evidence and observed production results.

## 13. How to continue this work

- Work only on the first open phase unless a production incident requires a higher-priority fix.
- Before changing code, inspect current main and the exact relevant files/tests.
- Preserve the project's direct-to-main workflow; do not create feature branches or PRs unless explicitly requested.
- Make one bounded change set, add regression tests, run focused tests and the full CI workflow.
- Deploy only after reviewing the exact diff, migration status, backup and rollback plan.
- After each completed phase, update this document, DOC/15 and DOC/17 with evidence. Never change a checkbox to complete based on intention or source presence.
- Do not run production seeders, broad queue workers, destructive cleanup, blanket retries or unreviewed migrations.
- Keep secrets, customer passwords, signed claim URLs, private support content and personal customer details out of Git documentation.

**Current next task (2026-12-12):** re-check the legacy default queue and scheduler/worker status read-only, complete database and uploaded/private-file restore drills, then run the real Kashier sandbox matrix. The nine migrations released on 2026-12-12 have already been applied and verified; do not repeat the old pending-migration instructions without a new migration-status audit.

See DOC/33 for the exact release and DOC/17 for the full production evidence boundary.

## Commercial packaging and Smart Bundle execution decision — 2026-12-12

The final customer-facing packaging decision is now recorded in [DOC/35 — Commercial Model, Smart Bundles & Go-to-Market](35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md). DOC/30 remains the pricing/invoice source of truth. This is an approved product direction, not a statement that named bundles, public checkout or live prices are already delivered.

### Approved model

- Mandatory industry base subscription with industry-defined included capabilities.
- Optional individual paid add-ons.
- Named Smart Bundles as curated configurations of compatible optional modules, priced through existing exact BusinessTypePriceRule rules and WorkspaceConfigurationPricingService.
- Custom Offers as a later controlled sales feature.
- Admin Grants as internal, auditable entitlements rather than retail products.
- One consolidated invoice and one server-side pricing source. No second plan or pricing engine.

### Ordered remaining work

1. Restrict or retire the legacy direct-write Industry Catalog routes before broad commercial operations; use detached drafts, validation, independent Maker–Checker approval and controlled publication.
2. Implement industry-catalog rollback-as-new-version while retaining immutable historical versions and publication events.
3. Obtain approved Finance/legal price book and billing policies; complete Kashier sandbox end-to-end collection/refund acceptance.
4. Implement a versioned named Smart Bundle offer layer and customer picker. Reuse the existing pricing engine; do not mistake an exact group-price rule for a delivered bundle product. Prevent discount stacking, duplicate module selection and double charging.
5. Connect public onboarding and Pricing to the published catalog: industry → included capabilities → bundle/add-ons → server quote → accepted terms → workspace/trial → consolidated invoice/hosted payment.
6. Pilot with approximately 10–15 qualified Salon/Barber businesses as a learning cohort; measure activation, first booking, trial-to-paid, add-on demand, support cost, gross margin and retention before expanding to Clinics/other verticals.

Do not configure or publish live prices, open paid self-serve checkout or promise automatic recurring collection until the relevant Finance/legal, provider and production acceptance gates have evidence. Preserve Plan, Subscription, ModulePurchase, tenant_modules, entitlements and financial history where still required; no destructive legacy cleanup is part of this workstream.

See DOC/35 for customer-facing rules and release acceptance; DOC/30 for pricing calculations and immutable invoice invariants; DOC/31 for premium administration and customer experience.


## Inventory execution update — supplier master data — 2026-12-13

The first missing inventory phase, Supplier Master Data, is now implemented on `main` and CI-verified in commit `67c3cde0db9db6174ebdcf308e4caa30cf615f8b`. CI [run 49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308) passed: **869 tests passed, 1 skipped, 5,513 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.

Delivered scope: supplier directory/search/status, supplier profile and business/legal/contact/address fields, multiple supplier contacts with one primary contact, product-specific dated purchase-price history, bilingual screens, tenant-scoped models/queries, composite tenant-safe foreign keys and read-only Demo Viewer coverage. Price entries are append-only through application model guards; adding a price does not alter product stock or cost. The schema migration is `2026_12_13_000001_create_inventory_supplier_tables.php`.

**Release boundary:** source and CI only. This phase has not been deployed and its migration has not been executed against production. No production supplier records or inventory balances were changed.

**Next inventory phase:** purchase orders and partial receiving, linked to the existing `RecordInventoryStockMovement` action so receiving creates controlled stock receipts rather than direct balance writes. That phase must add supplier invoice/reference matching, purchase-order states, partial quantities, duplicate protection, tenant-safe authorization, concurrency handling, audit trail and regression tests. Supplier master data does not mean purchase orders or receiving are complete.

See DOC/38 for the supplier data model and workflow boundary; DOC/37 for the wider inventory workspace acceptance checklist. The separate operational/financial release gates earlier in this document remain open and are not closed by this inventory change.

## Inventory execution update — Purchase Orders and Partial Receiving — 2026-12-13

The second procurement phase is implemented on `main` in commits `5ad9ec198e51eeaad403074583366dc95065efbc` (domain/schema) and `cb86442bd3a610bd0c0928a1c874882d91b9f0e8` (screens/tests), with follow-up fixes through `cb82dffcbf9e140ed9fda7dc87d631a4355fbd7a`. CI [run 49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816) passed: **874 tests passed, 1 skipped, 5,582 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.

Delivered scope:
- Supplier-linked draft purchase orders with line-level product/SKU/unit snapshots, ordered quantities, unit purchase price, currency and expected delivery date.
- Draft-only editing, approval actor/time and cancellation before the first goods receipt.
- Partially received and fully received order states.
- Multiple goods receipts, each with supplier delivery reference, actor/time, receipt number and immutable receipt-line records.
- Stock balance writes exclusively through the existing `RecordInventoryStockMovement` action; receipt lines carry the movement FK, cost snapshot and currency.
- Order/line locking, transactional receipt posting, outstanding-quantity enforcement, idempotency key and payload fingerprint.
- Tenant-safe composite foreign keys and cross-tenant regression tests, plus Demo Viewer read-only coverage.
- Bilingual purchase-order list/form/detail/receive screens and in-area navigation.

**Explicit exclusions:** supplier invoice/credit-note matching, accounts payable, payments to suppliers, purchase-order approval limits, separate maker-checker, tax/VAT computation and currency conversion are not included. A supplier delivery reference is stored, but it is not an invoice-matching workflow. The release does not overwrite product master cost.

**Subsequent inventory phase at that checkpoint:** Multiple Warehouses and Locations. That phase is now implemented in the following execution update. Inter-warehouse transfers remain separate.

**Release boundary:** source and CI only. Migration `2026_12_13_000002_create_inventory_purchase_order_tables.php` has not been executed in production, the PO screens have not been deployed, and no production stock/supplier/PO data has been changed. Authenticated visual acceptance for RTL/LTR, responsive sizes and dark mode remains open.

See DOC/39 for the data model, state machine, receipt invariants and test evidence. DOC/37 tracks the complete remaining warehouse/stock roadmap.

## Inventory execution update — Multiple Warehouses and Locations — 2026-12-13

Multiple Warehouses and Locations are implemented on source `main` through commit `641f2cae6ed78f6d298d7873b499b59eed0078b4`. CI [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) passed: **879 tests passed, 1 skipped, 5,645 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.

Delivered scope:
- A tenant-scoped warehouse directory with unique warehouse codes, bilingual names, address/city, active state and one configurable default location.
- Per-product, per-warehouse stock balances in `inventory_warehouse_stocks`.
- A default `MAIN` warehouse and a data backfill that places each existing product's total stock in Main and assigns historical movements/PO receipts to that location.
- The backfill can be safely re-run: existing location balances are not duplicated and only null legacy warehouse references are populated.
- Manual receipt, issue and adjustment can target an active warehouse; the action updates the location balance and product aggregate in one transaction.
- Stock issues cannot consume stock held only in another warehouse; a location must have sufficient stock.
- Purchase-order goods receipts can select a destination warehouse.
- Stock movements retain both product aggregate before/after and warehouse-local before/after snapshots.
- Warehouse listing/detail/form pages, location balances, default warehouse selection, movement history references and bilingual Arabic/English UI.
- Tenant-safe composite foreign keys and tests for location-level stock, aggregate integrity, backfill idempotency, tenant isolation, Demo Viewer read-only behavior and PO receiving destination.

**Compatibility model:** `inventory_products.stock_on_hand` is preserved as the workspace-wide aggregate, so existing product lists, workspace dashboard and reports continue to show combined stock. The location rows are the source for warehouse-specific balances. All live stock writes still pass through `RecordInventoryStockMovement`.

**Current state:** inter-warehouse transfers, paired source issue/destination receipt and in-transit quantities are now implemented in source; see the 2026-12-13 execution update and DOC/41. Still not included are draft editing, maker/checker approval, damaged/lost/short shipment resolution, transfer reversal, transit aging, location-specific reorder points and POS deduction by location.

**Release boundary:** source and CI only. Migration `2026_12_13_000003_create_inventory_warehouse_tables.php` has not been executed in production; no production warehouse rows, stock balances or stock movements were changed. The warehouse UI has not had authenticated production visual acceptance for RTL/LTR, mobile/tablet/desktop or dark mode.

See DOC/40 for schema, backfill mechanics, stock invariants, test evidence and production release gates.