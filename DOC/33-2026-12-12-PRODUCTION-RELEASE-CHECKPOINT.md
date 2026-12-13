# BookResa — Production Release & Operations Checkpoint

**Checkpoint date:** 2026-12-12  
**Repository:** `mazensabry2712/bookresa`  
**Branch:** `main`  
**Deployed commit:** `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527`  
**CI:** [GitHub Actions run 48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) — successful.

This record captures only deployment facts verified during the 2026-12-12 release. It is not a blanket statement that every product workflow is production-ready.

## 1. CI evidence

The workflow run completed successfully on the deployed application commit:

- Pest/Feature/Unit suite: **858 passed, 1 skipped, 5,340 assertions**.
- PHPStan static analysis: passed.
- PHP syntax scan: passed.
- Changed-file Pint check: passed.
- npm audit at high severity: **0 vulnerabilities**.
- Vite production build: passed; the `public/build` artifact was uploaded.
- Composer files/dependency validation and install steps: passed.

The workflow uses the configured SQLite test environment. This run is not a MySQL 8.x / InnoDB service test, real Kashier Sandbox transaction, production browser E2E or restore drill. A dedicated MySQL 8.x / InnoDB CI job and `composer audit` are not part of the verified workflow.

## 2. Production release identity

| Item | Verified value |
|---|---|
| Production URL | `https://bookresa.com/` |
| Hostinger app root | `~/domains/bookresa.com/public_html` |
| Branch / deployed SHA | `main` / `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` |
| PHP CLI | `/opt/alt/php84/usr/bin/php` — PHP 8.4.28 |
| Database | MariaDB 12.3.4 |
| Production database name | `u925543407_bookresa_db` |
| Migration-history count | 101 after release (92 before release + 9 applied migrations) |

At deployment, `git status --short --branch` was clean on `main`, and the production commit matched `origin/main`. The deployment ran from the existing `main` branch; no feature branch, pull request, force-push or database reset was used.

## 3. Pre-deploy backup

A production database backup was created before deployment:

- Path: `~/backups/bookresa/bookresa-pre-deploy-20261212-040749.sql.gz`
- Size: approximately 65 KB.
- Integrity: `gzip -t` passed.
- SHA-256: `250ba03554f4041d8cf74633e340358fe59507894be06b674a8f43058f863ef8`.

**Restore status:** no separate-database restore drill has yet been completed. Uploaded/private-file restore has also not been demonstrated. A successful dump and gzip integrity test do not prove application-level recovery.

## 4. Production migrations applied

All nine pending migrations completed successfully through:

```bash
/opt/alt/php84/usr/bin/php artisan migrate --force --no-interaction
```

The production migration-history count increased from 92 to 101.

| Migration | Release result |
|---|---|
| `2026_12_08_190000_create_industry_commercial_pricing_tables` | Ran |
| `2026_12_08_200000_add_industry_module_price_to_workspace_feature_selections` | Ran |
| `2026_12_08_210000_extend_workspace_feature_billing_for_industry_base_subscriptions` | Ran |
| `2026_12_08_220000_add_trial_access_to_business_type_module_rules` | Ran |
| `2026_12_09_000002_create_commercial_catalog_versions` | Ran |
| `2026_12_09_000003_create_global_module_pricing_versions` | Ran |
| `2026_12_09_000004_add_global_module_pricing_publication_history` | Ran |
| `2026_12_09_000005_add_commercial_catalog_publication_history` | Ran |
| `2026_12_12_000001_repair_sales_commission_ledger_schema` | Ran |

### Schema and data checks

The following new structures were verified present after migration:

- `business_type_prices`
- `business_type_module_rules`
- `commercial_catalog_versions`
- `commercial_catalog_publication_events`
- `global_module_pricing_versions`
- `global_module_pricing_publication_events`

The sales commission ledger repair migration completed without error. The pre-migration schema review found zero rows in `sales_commissions`; do not interpret a schema repair as proof of actual commission accrual or payout.

Production migration history had 15 older migration names without matching files in the current source tree at the preceding audit. Those legacy history rows were preserved. Do not delete migration history, drop legacy tables or infer that their original schema effects are absent.

Core row-count spot checks before and after deployment remained:

| Table | Rows |
|---|---:|
| `users` | 14 |
| `tenants` | 7 |
| `bookings` | 14 |

No production seeders, fresh migration reset or data-clearing operation was used.

## 5. Release operations and HTTP smoke

The deployment sequence completed these steps:

1. Entered maintenance mode.
2. Applied the nine pending migrations.
3. Ran `php artisan optimize:clear`.
4. Rebuilt configuration cache with `php artisan config:cache`.
5. Rebuilt Blade view cache with `php artisan view:cache`.
6. Verified migration status and key schema/data values.
7. Exited maintenance mode with `php artisan up`.
8. Issued `php artisan queue:restart`.
9. Requested the production homepage.

Observed result: `https://bookresa.com/` returned **HTTP 200**.

A queue restart signal is not proof that a supervised worker is continuously running or that the scheduler is firing on time. The homepage response is not proof that login, tenant dashboard, booking creation, payment or customer workflows all pass after this release.

## 6. Open operational checks

| Priority | Check | Current evidence |
|---|---|---|
| P0 | Legacy `default` queue | 16 jobs were last observed on 2026-12-08 (8 BookingNotification, 6 BusinessBookingNotification, 2 SupportReplyNotification). Their post-2026-12-12 count/status is unknown. Perform a fresh read-only inspection and classify them individually. |
| P0 | Scheduler and live queue worker | Previous hPanel cron observations had timestamp gaps. No fresh cadence or due-command outcome was collected during this deployment. |
| P0 | Database restore | Backup gzip/checksum passed; restore to a separate database is outstanding. |
| P0 | Uploaded/private files restore | Outstanding; identify required persistent paths and test into an isolated target. |
| P1 | Authenticated production smoke | Homepage only was tested in this release. Login, workspace selection, dashboard and one safe demo booking journey need a separately controlled post-release test. |
| P1 | Kashier Sandbox | Real checkout/webhook/duplicate/decline/timeout/late-settlement/refund E2E remains unverified. |
| P1 | Finance/legal | Approve real industry base prices, module prices, currencies, billing periods, tax/invoice wording, refunds, chargebacks, grace/dunning and funds flow before live collection. |
| P1 | WhatsApp / Meta | The last user-provided Meta onboarding view (2026-12-11) showed 0/2 steps complete. Re-check the current Meta account before claiming activation. |
| P1 | Production LLM integration | Local Ollama/Qwen experimentation and the system prompt do not prove that an LLM is wired into the production backend with tool permissions, tenant isolation, audit and safe handoff. |
| P2 | Database engine CI | Add a disposable MySQL 8.x / InnoDB CI job for migrations, FK/index behavior, transactions and concurrency-sensitive paths. |
| P2 | Dependency audit | Add `composer audit`; current CI verifies npm audit, not a PHP Composer security audit. |
| P2 | Admin security policy | TOTP exists, but platform-wide mandatory 2FA was not established in the current policy. Decide the rollout policy for privileged admin roles. |
| P2 | Full QA | Browser/device, Arabic/English, RTL/LTR, accessibility, load/concurrency and recovery tests remain broader release gates. |

## 7. Commercial scope boundary

The 2026-12-12 migrations deploy commercial catalog and billing schema/version-history foundations. They do not automatically:
- configure or approve production prices;
- publish a customer-facing catalog;
- complete public self-serve industry onboarding or hosted checkout;
- create customer invoices or charge customers;
- verify payment settlement or refunds;
- complete the industry catalog rollback workflow unless the source implementation is separately reviewed and tested;
- make every registered module a complete industry-specific workflow.

Keep the public pricing path non-promotional and paid activation gated until the release requirements are approved and verified. POS, payroll, staff commissions, packages, memberships, waiting lists, CRM automation, inventory lifecycle and shared-room/equipment workflows should be treated as product roadmap items unless each is supported by a complete implementation and tests.

## 8. Safe next sequence

1. Read-only inspection and per-job disposition of the legacy queue; verify worker and scheduler cadence from logs and actual due-command outcomes. Do not run `queue:retry all` or start an unrestricted `default` worker.
2. Restore the SQL backup into a separate database; restore required uploaded/private files to an isolated target.
3. Run authenticated post-release smoke checks using a designated demo account and non-production customer data. Keep the journey safe and avoid any real charge.
4. Complete the real Kashier Sandbox matrix using isolated test credentials and test callbacks.
5. Approve the finance/legal price book and policies before enabling commercial sales.
6. Verify Meta activation, real WhatsApp delivery and production AI integration separately.
7. Add MySQL 8.x / InnoDB CI and Composer security audit; complete browser/accessibility/load testing.
8. Update DOC/15, DOC/17, DOC/29 and DOC/32 with exact evidence as each gate is closed.

---

**Related documents:** [DOC/15 — Implementation Checklist](15-IMPLEMENTATION-CHECKLIST.md) · [DOC/17 — Production Readiness](17-PRODUCTION-READINESS.md) · [DOC/29 — Remaining Work](29-REMAINING-WORK-AND-EXECUTION-PLAN.md) · [DOC/32 — Product Delivery Ledger](32-PRODUCT-DELIVERY-LEDGER-AND-DOCUMENTATION-GOVERNANCE.md).
