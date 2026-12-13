# BookResa — Product Delivery Ledger & Documentation Governance

## Current delivery checkpoint — 2026-12-13

### Inventory Inter-Warehouse Transfers — source and CI verified

The Inter-Warehouse Transfers feature and follow-up stock-unit integrity safeguards are implemented on main at application source commit c0c028c59a5ac8f785e2ed4124feef79fbcced66. CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed: **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.

The transfer lifecycle uses one tenant-scoped transfer aggregate and immutable destination receipts. Dispatch validates all source quantities and posts source issues atomically through RecordInventoryStockMovement; in-transit quantities are tracked separately and do not count as physical on-hand. Partial/final destination receipts use the same stock action and link receipt lines to immutable stock movements. Dispatch/receipt idempotency, atomic rollback, over-receipt rejection, tenant-safe references, draft-only cancellation and warehouse protection are covered in automated tests. Transfer summaries and receipt history keep different measurement units separate. Product units are locked after stock activity or supplier-price, purchase-order-line or transfer-line history exists, while unused products remain editable. DOC/41 is the detailed source-of-truth specification.

**Production boundary:** this source is not deployed. Migration 2026_12_13_000004_create_inventory_stock_transfer_tables.php has not been executed in production; no transfer or inventory balance data has been changed. The supplier, purchase-order and warehouse migrations are prerequisites in the separately reviewed inventory rollout. Authenticated RTL/LTR, responsive, dark-mode and role-based visual acceptance remains open.

**Database-engine direction:** upcoming database CI and release rehearsals target MySQL 8.x / InnoDB only. The historical Hostinger production checkpoint on 2026-12-12 recorded MariaDB 12.3.4; preserve that observation and re-check the live engine read-only before inventory rollout. phpMyAdmin is an administration interface, not a database engine.

### Inventory source roadmap status

Supplier Master Data (DOC/38), Purchase Orders and Partial Receiving (DOC/39), Multiple Warehouses and Locations (DOC/40) and Inter-Warehouse Transfers (DOC/41) are implemented and CI verified on source. None of these inventory extension migrations/screens should be treated as production deployed until the production release and migration evidence is separately recorded in DOC/17.

## Prior delivery checkpoint — 2026-12-12 (historical)

### Inventory workspace page separation

The main source commit `68e7aa389fc9a5d905d0f41a22cff337b807d186` separates the Inventory dashboard, product catalog, category list/forms, stock operation forms, movement ledger and Stock Health report into independent pages. CI [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed: **861 passed, 1 skipped, 5,408 assertions**; PHPStan, syntax, Pint, npm audit and Vite build passed. The refactor reuses the current inventory schema/action; immutable stock movements, tenant-scoped queries, role permissions and transaction-safe balance updates remain authoritative. It is not deployed; production remains at `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. Supplier procurement, purchase orders, multiple warehouses and inter-warehouse transfers are now implemented in source/CI. Batch/expiry and POS/repair-parts integration remain roadmap items. DOC/37 is the detailed page map and remaining-capabilities reference.

### Latest source and vertical catalog state

The latest application source on `main` is `68e7aa389fc9a5d905d0f41a22cff337b807d186`; CI [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) passed with **861 passed, 1 skipped, 5,408 assertions**. The source registers 18 business types and 10 module keys (six core defaults plus four optional catalog entries). The same six core defaults are assigned to all 18 business types; specialist vertical workflows and industry-specific optional-module mappings are not implied. The latest verified production checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, so the 18-entry source update is not yet production-verified. DOC/36 is the canonical vertical capability/gap matrix.

The production checkout was subsequently verified at `7de02d3043b0a4ccb9175f16bc7fad0309b75a17` (same SHA as remote `origin/main`; Hostinger checkout is detached-HEAD, not a named local branch). The application change within this source passed CI [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053): 859 passed, 1 skipped, 5,387 assertions. The documentation-only main commit passed CI [48933496283](https://github.com/mazensabry2712/bookresa/actions/runs/48933496283). The user-provided production command output confirms cache rebuild, successful `bookresa:demo-enrich` execution and homepage HTTP 200. The production command reported 8 services, 2 staff, 9 total customer rows, 20 total booking rows, 8 enabled showcase modules, 3 demo payment attempts, 4 demo cash-ledger movements, 6 demo inventory products, 12 demo inventory movements and 3 demo notifications. A read-only follow-up identified 8 labelled sample customers and 18 labelled showcase bookings (8 original plus 10 new); one other customer row and two other booking rows were pre-existing and preserved. No production migration was run for Demo enrichment. The nine-migration release, backup fingerprint and original operational evidence remain in DOC/33.

Current boundaries:
- **Production verified:** deployed commit, completed migrations, expected new schema objects, unchanged users/tenants/bookings spot checks, maintenance exit/cache rebuild/queue restart signal, and homepage HTTP 200.
- **Not production verified:** authenticated workspace E2E after this release, real Kashier transactions/refunds, live catalog price publication, public self-serve paid checkout, WhatsApp Meta activation/production LLM, worker/scheduler cadence, backup restore, private-file restore and broad accessibility/browser/load acceptance.
- **Operational re-check:** the 16 legacy `default` jobs were last observed on 2026-12-08; their current count/status is unknown until a fresh read-only check. Do not blindly retry or process them.
- **Commercial boundary:** the global module pricing and industry catalog publication-history migrations are deployed, but production price approval/configuration and publication acceptance are not implied by schema presence.
- **Source quality:** CI still lacks a dedicated MySQL 8.x / InnoDB service job and Composer security audit. Platform-wide mandatory 2FA remains a separate security-policy decision; current TOTP enrollment is not globally mandatory.

Older dated tables and snapshots below remain useful as history and must not be read as current state when they conflict with this checkpoint.


**Snapshot date:** 2026-12-12  
**Repository:** `mazensabry2712/bookresa`  
**Application source commit included in deployed release:** `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`  
**Deployed production checkout (documentation descendant):** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`  
**Latest main application source (not deployed):** `56fa58d6b167093287971bd9778c6a677f0b8649`  
**CI evidence:** [run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) — 858 passed, 1 skipped, 5,340 assertions; PHPStan, syntax, changed-file Pint, npm audit (0 vulnerabilities) and Vite build passed.  
**Production evidence:** Hostinger deployment and nine successful migrations on 2026-12-12; homepage HTTP 200.

This document is the executive delivery ledger. It is a navigation and consistency layer, not a replacement for detailed technical specifications, test plans or production runbooks. When this ledger and a detailed document disagree, the latest dated evidence in the designated source-of-truth document wins; update this ledger in the same documentation change.

## Demo workspace delivery update — source, CI and data enrichment verified (2026-12-12)

The curated, read-only Demo showcase is included in application source commit `b5b4379e6875628a37f8899a22b8f605629469ff` and production checkout `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`. CI [48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) passed: 859 passed, 1 skipped, 5,387 assertions. The subsequent documentation-only main commit passed CI [48933496283](https://github.com/mazensabry2712/bookresa/actions/runs/48933496283).

The user confirmed the production enrichment command completed and the homepage returned HTTP 200. Command totals were 8 services, 2 staff, 9 customers, 20 bookings, 8 enabled modules, 3 simulated non-paid payment attempts, 4 demo cash-ledger movements, 6 inventory products, 12 inventory movements and 3 demo notifications. A read-only check identified 8 designated sample customers and 18 designated sample bookings; the additional existing customer row and two other existing bookings were preserved. Do not delete or relabel those records without a separate ownership/data decision.

The source enables six core modules plus Payments and Inventory; Invoices and Branches remain disabled in the demo because their workspace workflows are incomplete. No payment provider, email or WhatsApp delivery is invoked by enrichment. Manual authenticated screen-by-screen and read-only permission acceptance remains outstanding. See DOC/34.
## 1. The four truth states

Never compress these states into one green “done” label.

| State | Meaning | Evidence required |
|---|---|---|
| **Specified** | A product or technical requirement is agreed and documented | Current decision/specification document |
| **Implemented** | The behavior exists in the repository source | Code review and implementation reference |
| **CI verified** | Automated tests/build/static analysis passed for an exact commit | Exact GitHub Actions run and commit SHA |
| **Production verified** | The behavior/schema/integration was exercised on the live Hostinger environment | Dated evidence, exact deployed commit, command/route/result and scope |

A feature may be implemented and CI-verified while still not deployed, configured, approved, or proven with a real provider. A production smoke test does not prove every workflow in that domain.

## 2. Current delivery snapshot

### 2.1 Core product and customer experience

| Capability | Source state | Production evidence / boundary |
|---|---|---|
| Multi-tenant Laravel modular monolith | Implemented | Production runtime and tenant model were observed; continue regression and isolation testing |
| Booking, availability, workspace operations and customer records | Implemented with automated coverage | Do not infer every vertical workflow is complete from shared core workflows |
| Customer Portal | Implemented; core journey CI covered | Controlled demo journey BR-277993 was end-to-end verified on 2026-12-08; broader browser/accessibility and negative-case live QA remain open |
| Arabic/English, RTL/LTR, themes and responsive foundation | Implemented foundation | Full cross-device, accessibility and visual acceptance remains an explicit release gate |
| Payments and Kashier adapter | Implemented with automated coverage | Real Kashier sandbox matrix and finance/legal funds-flow approval remain open |
| WhatsApp integration/assistant foundations | Implemented in source | Last observed Meta onboarding was incomplete (0/2); re-check current Meta state before representing activation as complete |

### 2.2 Commercial catalog and billing

| Capability | Source state on 2026-12-09 | Release boundary |
|---|---|---|
| Industry base pricing and mandatory base invoice lifecycle | Implemented and CI-verified | Production price book, migration audit and live settlement not approved |
| Per-industry module eligibility and module price overrides | Implemented and CI-verified | Draft edits are detached; production prices remain unconfigured in the 2026-12-08 audit |
| Group pricing and consolidated base/add-on invoices | Implemented and CI-verified | Actual customer checkout and refunds still need provider E2E |
| Versioned catalog snapshots/checksums and schema validation | Implemented and CI-verified | Snapshot creation/validation does not activate live prices |
| Draft-only edits for industry base, module availability, industry module prices and group-price rules | Implemented and CI-verified | Older direct-write controls remain separate and need restriction/retirement before broad use |
| Renewal impact replay and Maker–Checker approval | Implemented and CI-verified | Approval is a review decision only, not publication |
| Platform-wide global module pricing version/approval | Implemented and CI-verified | Separate version aggregate, immutable source baseline, Draft-only price/mode edits, structural/history/overlap validation, independent previewed Maker–Checker decision; approval does not publish |
| Global module pricing controlled publication and rollback-as-new-version | Implemented and CI-verified | Atomic `modules`/global `module_prices` projection; source/version/checksum and Maker–Checker evidence rechecked; append-only publication event; previous Published version becomes Superseded; rollback creates a new reviewed Draft and new price rows |
| Industry-scoped catalog controlled publication | Implemented and CI-verified | Rechecks approved candidate/source and financial impact under locks, atomically projects base prices, module availability, industry module prices and group-price rules, records an append-only publication event and supersedes the previous Published version |
| Industry-scoped catalog rollback-as-new-version | Not implemented | Restore a previous published industry policy as a new Draft with new effective-dated rows, independent review and a new publication event; never reactivate historical rows |
| Public pricing page and legacy plan cards | Source route no longer passes legacy Plan records and remains noindex pending a published catalog | The 2026-12-08 production audit still observed legacy Plans in the live pricing query; source correction is not production-verified until deployed and smoke-tested |
| Smart Configuration Recipes, Custom Offers, dependencies, metered capacity, industry switching, pricing intelligence | Roadmap | Do not market as available product workflows |

The exact implementation checklist and catalog-specific tests are in DOC/15 and DOC/31. The approved pricing model is DOC/30.

### 2.3 Module and vertical scope

The registry currently identifies six core modules — appointments, calendar, customers, services, staff and notifications — and four optional catalog keys — payments, invoices, inventory and branches. A registered key, menu entry or permission is not proof of a completed business workflow.

Eighteen business types are represented in the source. All share the same six core defaults, and differentiated industry-module mappings are not yet configured. The six additional service categories are available for basic booking only. Validate each vertical's actual booking, staffing, resources, billing and specialist workflows before advertising vertical-specific bundles.

Specialist workflows still require deliberate product implementation and acceptance, including POS/walk-in checkout, packages/prepaid sessions, memberships/recurring renewals, staff commissions, waiting lists, customer CRM follow-up, digital intake/consent, shared rooms/equipment, loyalty, operational reporting and complete inventory lifecycle. Clinic booking is not an electronic health record; invoice registration is not a complete accounting system.

## 3. Current release blockers and sequence

Do not make paid commercial activation dependent on assumptions. The release path is:

1. **P0 operations:** disposition the 16 legacy default-queue jobs individually without blindly retrying them; prove scheduler cadence and each due command's outcome; complete database and uploaded/private-file restore drills.
2. **Release schema review:** the nine pending migrations in the 2026-12-12 release have been applied and verified (101 migration-history rows). Preserve the 15 unmatched legacy migration-history names. For every future release, compare the exact candidate migration set with the current production schema using a fresh read-only audit; do not re-run historical migrations.
3. **Commercial governance:** implement industry-catalog rollback-as-new-version, release monitoring/reconciliation and production verification. Both global pricing and industry-scoped catalogs now have controlled, atomic, CI-verified publication and immutable publication events.
4. **Finance and pricing:** configure and independently approve real industry base prices, module prices, currencies, billing periods, effective-date semantics, proration, cancellations, tax/invoice policy, dunning, refunds and chargebacks.
5. **Payment acceptance:** complete Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund matrix against the consolidated invoice lifecycle, with amount/currency/merchant/signature verification.
6. **Customer journey:** connect the approved industry catalog to public onboarding, customer acceptance, hosted checkout and post-payment entitlement fulfillment; validate Arabic/English, RTL/LTR, mobile/desktop and all important error states.
7. **Pilot approval:** only after the preceding gates, conduct a controlled Egypt pilot with real customer activation, measured support load and approved commercial terms.
8. **Future premium growth:** then build Smart Recipes, CRM-linked Offers, compatibility graph, usage metering, safe industry switching and Pricing Intelligence.

The detailed task owners/steps and acceptance criteria are in DOC/29; operational release controls are in DOC/17.

## 4. Historical production evidence boundary — 2026-12-08

The 2026-12-08 checkpoint below was the latest production evidence at that time. It verified the Customer Portal demo journey BR-277993, selected route/auth results, customer/owner emails, live queue drain for that journey, claim-link expiry/replay responses, and a read-only schema/migration audit. It is superseded for current deployment state by the 2026-12-12 release checkpoint at the top of this document and DOC/33.

The 2026-12-08 migration audit found 92 migration-history rows, with all 77 source migration files then present marked Ran and zero pending; 15 historical migration names had no matching current source file and were retained. All 43 expected application tables existed. This is historical evidence for that exact source snapshot. It is not a verification of later commercial migrations and is not a database/file restore drill.

The same audit found no configured industry base/module prices and no live module entitlements. Therefore:
- Do not say paid industry catalogs are live.
- Do not say CI success means the latest source was deployed.
- Do not mark payment collection, migration application or catalog publication complete without fresh evidence.
- Preserve legacy migration rows, billing history, invoices, payment records and customer data; never use data deletion as a shortcut to make the catalog appear clean.

See DOC/17 for full recorded production details and safety constraints.

## 5. Authoritative documentation map

| Question | Source of truth |
|---|---|
| What is BookResa supposed to do? | DOC/00 and DOC/01 |
| How is the application structured? | DOC/02–DOC/14; especially DOC/02, DOC/03, DOC/04, DOC/06, DOC/07 and DOC/10 |
| What is implemented in source? | DOC/15 |
| What is verified on production? | DOC/17 |
| How should the UI be designed and reviewed? | DOC/18 |
| What is the current commercial model? | DOC/30 |
| What is the current module/entitlement registry? | DOC/23 |
| Which industries are registered, what specialist workflows are missing, and in what order should vertical capabilities be built? | DOC/36 |
| How does the premium Catalog Studio and commercial growth roadmap work? | DOC/31 |
| What remains and in what order? | DOC/29 |
| What is the current consolidated state and how should docs stay consistent? | DOC/32 |

DOC/21 includes historical audit context and later implementation notes; use the latest dated implementation snapshot in that document rather than an older introductory status.

## 6. Documentation change protocol

Every meaningful implementation, test or production task must update the relevant source-of-truth document in the same work item.

A status entry should include:
- **Date and exact commit:** use the application-code SHA, not a later documentation-only SHA as the code baseline.
- **State:** specified, implemented, CI verified, production smoke tested, end-to-end verified, pending or rejected.
- **Scope:** exactly what was exercised; distinguish positive paths from negative paths and automation from live provider execution.
- **Evidence:** test/run URL, migration filename/status, route/HTTP result, scheduler log or provider transaction evidence as relevant.
- **Boundary:** state what was not tested or is not enabled.
- **Next acceptance step:** one observable test or decision, not a vague “finish integration”.

### Required update routing

- Code behavior changed → DOC/15.
- Production command, migration, provider or infrastructure evidence changed → DOC/17.
- Priority/order/acceptance criteria changed → DOC/29.
- Core architecture/domain boundary changed → relevant DOC/02–DOC/14 document.
- Commercial model decision changed → DOC/30.
- Premium Catalog Studio or commercial-growth workflow changed → DOC/31.
- Current overall truth or document ownership changed → DOC/32 and DOC/README.md; update root README when the public project summary or latest checkpoint changes.

## 7. Non-negotiable safety rules

- A green CI run is not a production deployment, payment test, restore drill or Meta activation.
- Do not run migrations, seeders, queue retries, payment actions or catalog publication against production as an exploratory check.
- Do not start an unrestricted/default-queue worker on the Hostinger production host while old default jobs remain under review.
- Do not publish prices, activate paid add-ons or open hosted checkout without Finance/legal and provider approval.
- Do not expose secrets, customer PII, mailbox passwords, claim URLs, raw payment details or private production data in Git documentation.
- Preserve append-only financial, audit, migration and entitlement history. Use reviewed compensating events or new versions instead of rewriting history.

---

**Last updated:** 2026-12-12. Update this ledger with every material release, CI milestone, production audit or commercial decision.
