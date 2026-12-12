# BookResa — Demo Workspace Showcase

**Status:** Production data enrichment completed; authenticated screen-by-screen and denied-write acceptance pending  
**Application source commit:** `b5b4379e6875628a37f8899a22b8f605629469ff`  
**CI:** [run 48932996053](https://github.com/mazensabry2712/bookresa/actions/runs/48932996053) — **859 passed, 1 skipped, 5,387 assertions**  
**Reserved public tenant:** `bookresa-demo-salon`  
**Reserved viewer:** `demo@bookresa.com`

## 1. Purpose

The public demo should show realistic, navigable BookResa workflows without representing fake payments, cash receipts, stock movements or real customer activity as genuine business transactions. It is a read-only product tour, not a complete instance of every registered module.

The existing demo provisioning process originally created a small salon workspace (five services, two staff, four customers and eight bookings) and enabled every globally active module key. Some registered optional keys did not yet have complete workspace workflows. This update replaces the “enable every active key” behavior with a curated allowlist and adds a separate enrichment command for the existing tenant.

## 2. Demo module scope

The demo allowlist enables these eight modules:

| Module | Demo coverage |
|---|---|
| Appointments | Sample booking lifecycle and booking detail |
| Calendar | Sample confirmed, pending, completed, cancelled and no-show records |
| Customers | Eight labelled sample customer profiles |
| Services | Eight service entries with Arabic/English names and pricing |
| Staff | Existing two demo staff profiles with the additional services assigned |
| Notifications | In-app sample booking, payment-failure and low-stock notifications |
| Payments | Three simulated, non-paid payment attempts; no provider connection |
| Inventory | Six sample products, stock levels and twelve immutable stock-ledger movements |

**Deliberately disabled in the demo:** `invoices` and `branches`. A registered module key is not proof of a complete workspace workflow. These optional modules must not be advertised as live capabilities in this demo until their complete tenant-facing screens, permissions, lifecycle operations and acceptance tests are implemented.

The six core modules stay enabled. The allowlist is stored in `config/bookresa.php` under `bookresa.demo.modules`; only modules that are also globally active are enabled for this tenant.

## 3. Expected showcase dataset

The intended showcase subset after enrichment is shown below. Production totals are higher where pre-existing non-showcase records were preserved:

| Area | Expected records |
|---|---:|
| Services | 8 |
| Staff | 2 |
| Designated sample customers | 8 |
| Designated showcase bookings | 18 (8 original + 10 showcase additions) |
| Inventory categories | 3 |
| Inventory products | 6 |
| Inventory stock movements | 12 |
| Simulated payment attempts | 3 |
| Paid demo payment attempts | **0** |
| Cash-ledger movements | 4 |
| In-app demo notifications | 3 |

The ten additional bookings intentionally represent different booking outcomes: completed, cancelled, no-show, confirmed and pending. Their references are prefixed `BR-DEMO-X` and every sample carries a visible demo note. Dates are relative to the enrichment date and avoid the original demo schedule's break and sample booking times.

### Sample money and inventory entries

Payment attempts use provider `demo`, no provider session/reference and statuses **Failed**, **Cancelled** and **Pending** only. The payment list adds an explicit “Demo sample / بيانات تجريبية” badge and warning. The enrichment command never contacts Kashier, creates no successful/paid payment and collects no money.

Cash collection/refund examples are inserted through `RecordBookingCashMovement`, use external references beginning `DEMO-CASH-` and notes that state no cash was collected or refunded. These are ledger examples for display, not actual receipts or transfers.

Inventory products and stock movements are created through `RecordInventoryStockMovement` with deterministic idempotency keys, `DEMO-STOCK-` references and explicit sample notes. No supplier order, real purchase or physical stock change is represented.

The three notification examples are inserted into the demo viewer's in-app notification list with `demo_record=true`. They are not queued for email or WhatsApp delivery.

## 4. Read-only and financial safeguards

- The viewer remains a `demo_viewer`; no platform-admin, Finance or workspace write privileges are added.
- The demo account may view the payment list, inventory and movement history, cash-ledger details, notifications and reports. Mutation buttons and notification read/write actions are hidden, and write routes remain blocked by demo middleware/permissions.
- Invoices and Branches are not enabled.
- No Payment is marked Paid. Demo provider attempts cannot produce a real provider transaction.
- The demo bookings are created directly as clearly labelled samples, not through the live confirmation action that allocates monthly booking commission. The three demo payments are not Paid/Refunded and therefore do not trigger payment commission reconciliation.
- Cash samples are visibly labelled and are not external remittances or actual customer cash. They must not be used as evidence of collected platform revenue.
- Existing demo tenant data is not deleted or reset. Reserved references/SKUs are checked before reuse; collisions with non-demo records cause the transaction to fail rather than overwrite them.

## 5. Safe, repeatable enrichment command

The command is:

```bash
php artisan bookresa:demo-enrich
```

It is additive and idempotent. It verifies that the reserved slug exists, the tenant is marked as the public demo, the owner/viewer memberships are active and the viewer role is present. It then runs the additions in a database transaction. It may be run again: reserved references and deterministic IDs prevent duplicate sample bookings, payment attempts, cash movements, inventory movements and notifications.

**Do not run `bookresa:demo-provision` against the existing production demo tenant.** That command is for the initial reserved-tenant provisioning path, not for enriching an already-used public demo.

No migration is introduced by this update. There is no new JavaScript/CSS asset; the changes are in PHP commands/configuration, Blade, translations and tests.

## 6. Production rollout — completed 2026-12-12

The production checkout was verified at `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, matching remote `origin/main`. The user confirmed that Laravel caches were rebuilt, `bookresa:demo-enrich --no-interaction` completed successfully, and `https://bookresa.com/` returned HTTP 200. No migration was run for this data-only enrichment.

The command output reported 9 total customer rows and 20 total booking rows. A read-only follow-up confirmed that the intended showcase subset is 8 labelled sample customers and 18 labelled sample bookings (8 original plus 10 additions), while one other customer row and two other bookings already existed and were preserved. The enrichment is additive; do not delete those pre-existing records as part of showcase cleanup.

The deployment command used for this successful production run was:

```bash
cd ~/domains/bookresa.com/public_html || exit 1

bash <<'BASH'
set -Eeuo pipefail

EXPECTED="7de02d3043b0a4ccb9175f16bc7fad0309b75a17"
CURRENT="$(git rev-parse HEAD)"
REMOTE="$(git ls-remote origin refs/heads/main | awk 'NR==1 {print $1}')"

echo "===== RELEASE VALIDATION ====="
echo "Installed: $CURRENT"
echo "Remote:    $REMOTE"

test "$CURRENT" = "$EXPECTED" || {
    echo "STOP: Installed commit does not match expected release."
    exit 1
}

test "$REMOTE" = "$EXPECTED" || {
    echo "STOP: GitHub main has changed. Review the release first."
    exit 1
}

test -z "$(git status --porcelain)" || {
    echo "STOP: Production working tree is not clean."
    exit 1
}

PHP=/opt/alt/php84/usr/bin/php

echo "===== CLEAR CACHES ====="
"$PHP" artisan optimize:clear

echo "===== REBUILD CACHES ====="
"$PHP" artisan config:cache
"$PHP" artisan view:cache

echo "===== ENRICH PUBLIC DEMO ====="
"$PHP" artisan bookresa:demo-enrich --no-interaction

echo "===== HOMEPAGE CHECK ====="
curl -sS -L -o /dev/null -w 'HOME HTTP %{http_code}\\n' https://bookresa.com/

echo "===== DEPLOYMENT FINISHED ====="
BASH
```

The successful command reported 8 services, 2 staff, 9 total customer rows, 20 total booking rows, 8 enabled showcase modules, 3 demo payment attempts, 4 demo cash-ledger movements, 6 inventory products, 12 stock movements and 3 notifications. The designated showcase subset is 8 sample customers and 18 sample bookings; pre-existing non-showcase records remain untouched.

This is a data-only enrichment after the code deploy. **Do not run migrations, seeders, `migrate:fresh`, a production reset or a Vite build for this change.** If the command exits non-zero, stop and inspect the Laravel log; do not run the initial provisioner or delete records to force it through.

## 7. Post-deployment acceptance

Using the public demo viewer account, verify:

1. Services, staff, customers and calendar show the expanded showcase data.
2. Booking list/detail displays the varied booking statuses and clearly labelled sample notes.
3. Payment list shows the Failed, Cancelled and Pending demo attempts with the demo warning; no demo payment appears as Paid or collected.
4. Booking detail displays the sample cash collection/refund ledger entries and labels them as demo records.
5. Inventory overview, product details and movement history show the six products and twelve movements; the low-stock notification is visible.
6. Notifications list displays booking, payment-failure and inventory examples; demo viewer does not see notification mutation controls.
7. Reports and other read-only screens load successfully; attempts to create/update products, movements or cash-ledger entries remain forbidden.
8. Running `bookresa:demo-enrich` a second time does not increase the sample row counts or duplicate any idempotency reference.

The automated feature test covers the expected sample counts, repeated-run idempotency, key route rendering and denied write attempts. Production data enrichment is complete; authenticated live screen-by-screen review and read-only role acceptance are still required.

---

**Related documents:** [DOC/15 — Implementation Checklist](15-IMPLEMENTATION-CHECKLIST.md) · [DOC/17 — Production Readiness](17-PRODUCTION-READINESS.md) · [DOC/29 — Remaining Work](29-REMAINING-WORK-AND-EXECUTION-PLAN.md).
