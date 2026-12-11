# BookResa — Product Delivery Ledger & Documentation Governance

> **Current release-candidate addendum — 2026-12-11:** The detailed snapshot below is historical (2026-12-09). The active candidate is `codex/commercial-release-closure-2026-12-10`, based on main `1f562bdfc91c6a0c062a58dc56eecf64a92b823b`. Application-code revision `949d0076658908c868716ce7ce7282a4c0a8644a` passed CI run [48680274707](https://github.com/mazensabry2712/bookresa/actions/runs/48680274707): **860 passed, 1 skipped, 5,442 assertions**; PHPStan, syntax scan, Pint, npm audit and Vite build passed. In this audit, terminal reminder failure was made independent per channel so retrying mail cannot reopen a failed database delivery, and existing workspaces retain renewal quotes after an industry is deactivated for new signups. Industry catalog rollback-as-new-version remains a new Draft and never reactivates historical price rows. A read-only Hostinger SSH metadata query on 2026-12-11 confirmed MariaDB Server 12.3.4, InnoDB, utf8mb4 and utf8mb4_unicode_ci server defaults. A guarded opt-in local MariaDB harness has since been added (`phpunit.mariadb.xml`, `tests/bootstrap.php`, `tests/Feature/MariaDbStorageEngineCompatibilityTest.php`, and `scripts/testing/run-mariadb-tests.ps1`) and documented in DOC/36. Candidate revision `08bdf58059cf707c4b56f013057391be305e5503` passed CI run [48686845804](https://github.com/mazensabry2712/bookresa/actions/runs/48686845804) with 860 passed, 1 skipped and 5,442 assertions in 27.53 seconds; this run used SQLite, so the MariaDB-specific test has not been executed. The harness requires a version-matched disposable local database. No merge, production deployment, production migration, payment transaction, queue/Cron change or restore drill is claimed; DOC/17 remains the production evidence authority.**Snapshot date:** 2026-12-09  
**Repository:** `mazensabry2712/bookresa`  
**Latest application-code baseline verified by CI:** `cc7c4bc609ac5553d565001cb3f640cfe871917d`  
**CI evidence:** run [3639](https://github.com/mazensabry2712/bookresa/actions/runs/48232175323) — 858 passed, 1 skipped, 5,340 assertions; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.  
**Latest production evidence:** DOC/17, audited 2026-12-08; production checkout `59a43cc95fdc9e421a4a485904842283d6b8d8a8`, deployed application release `e30e21dc35ad14fc181cf208565b6efe34067ab6`.

This document is the executive delivery ledger. It is a navigation and consistency layer, not a replacement for detailed technical specifications, test plans or production runbooks. When this ledger and a detailed document disagree, the latest dated evidence in the designated source-of-truth document wins; update this ledger in the same documentation change.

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
| Industry-scoped catalog rollback-as-new-version | Implemented and CI-verified on candidate run 48676566614 | Select an immutable previously published target, capture a new Draft against the current source, restore base/module/group pricing using new effective-dated row identities, preserve historical records, then require validation, fresh renewal-impact replay, independent Maker–Checker approval and separate publication. No historical price row is reactivated; not yet production-verified |
| Booking reminder per-channel terminal retry isolation | Implemented and CI-verified on candidate run 48680274707 | A terminally failed channel remains failed when a sibling channel is manually retried; hourly staging does not reopen the failed sibling. Production queue/Cron operation remains unverified |
| Existing-tenant renewal after industry deactivation | Implemented and CI-verified on candidate run 48680274707 | Deactivation blocks new-workspace quotes, while effective renewal-scope prices remain available to existing workspaces. A sunset policy is still required if renewal rows are removed |
| Public pricing page and legacy plan cards | Source route no longer passes legacy Plan records and remains noindex pending a published catalog | The 2026-12-08 production audit still observed legacy Plans in the live pricing query; source correction is not production-verified until deployed and smoke-tested |
| Smart Configuration Recipes, Custom Offers, dependencies, metered capacity, industry switching, pricing intelligence | Roadmap | Do not market as available product workflows |

The exact implementation checklist and catalog-specific tests are in DOC/15 and DOC/31. The approved pricing model is DOC/30.

### 2.3 Module and vertical scope

The registry currently identifies six core modules — appointments, calendar, customers, services, staff and notifications — and four optional catalog keys — payments, invoices, inventory and branches. A registered key, menu entry or permission is not proof of a completed business workflow.

Twelve business types are represented in the source. The last documented catalog audit found that they shared the same six core defaults and did not yet have differentiated industry-module mappings. Validate each vertical's actual booking, staffing, resources, billing and specialist workflows before advertising vertical-specific bundles.

Specialist workflows still require deliberate product implementation and acceptance, including POS/walk-in checkout, packages/prepaid sessions, memberships/recurring renewals, staff commissions, waiting lists, customer CRM follow-up, digital intake/consent, shared rooms/equipment, loyalty, operational reporting and complete inventory lifecycle. Clinic booking is not an electronic health record; invoice registration is not a complete accounting system.

## 3. Current release blockers and sequence

Do not make paid commercial activation dependent on assumptions. The release path is:

1. **P0 operations:** disposition the 16 legacy default-queue jobs individually without blindly retrying them; prove scheduler cadence and each due command's outcome; complete database and uploaded/private-file restore drills.
2. **Release schema review:** compare the exact candidate migrations with the last audited production schema. The 2026-12-08 audit covered 77 then-current source migration files; later changes require a fresh read-only migration/schema audit before deployment.
3. **Commercial governance:** industry-catalog rollback-as-new-version is now implemented and CI-verified on the current candidate; finish release monitoring/reconciliation and production verification. Both global pricing and industry-scoped catalogs have controlled, atomic, CI-verified publication and immutable publication events.
4. **Finance and pricing:** configure and independently approve real industry base prices, module prices, currencies, billing periods, effective-date semantics, proration, cancellations, tax/invoice policy, dunning, refunds and chargebacks.
5. **Payment acceptance:** complete Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund matrix against the consolidated invoice lifecycle, with amount/currency/merchant/signature verification.
6. **Customer journey:** connect the approved industry catalog to public onboarding, customer acceptance, hosted checkout and post-payment entitlement fulfillment; validate Arabic/English, RTL/LTR, mobile/desktop and all important error states.
7. **Pilot approval:** only after the preceding gates, conduct a controlled Egypt pilot with real customer activation, measured support load and approved commercial terms.
8. **Future premium growth:** then build Smart Recipes, CRM-linked Offers, compatibility graph, usage metering, safe industry switching and Pricing Intelligence.

The detailed task owners/steps and acceptance criteria are in DOC/29; operational release controls are in DOC/17.

## 4. Production evidence boundary

The latest production checkpoint remains dated 2026-12-08. It verified the Customer Portal demo journey BR-277993, selected route/auth results, customer/owner emails, live queue drain for that journey, claim-link expiry/replay responses, and a read-only schema/migration audit.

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

**Last updated:** 2026-12-11. Update this ledger with every material release, CI milestone, production audit or commercial decision.
