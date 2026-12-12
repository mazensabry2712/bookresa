# BookResa — Inventory Purchase Orders and Partial Receiving

**Snapshot date:** 2026-12-13  
**Source branch:** `main`  
**Backend/schema commit:** `5ad9ec198e51eeaad403074583366dc95065efbc`  
**UI/tests commit:** `cb86442bd3a610bd0c0928a1c874882d91b9f0e8`  
**Hardening and compatibility fixes:** `bc28e5f78e2cc78b4c5fd0bc150de9d30e5f4be4`, `d4201e0ea19869371d6b5d29dccf736b1bac0264`  
**Latest acceptance-test commit:** `cb82dffcbf9e140ed9fda7dc87d631a4355fbd7a`  
**CI:** [run 49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816) — **874 passed, 1 skipped, 5,582 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.  
**Production:** not deployed; migration not executed against production.

## 1. Scope

This is the second phase of the Inventory procurement roadmap. It connects the supplier catalogue (DOC/38) to purchase orders and real stock receiving. Drafting or approving an order does not alter stock. Stock changes only when a goods receipt is recorded.

The workflow supports one or more deliveries against a single approved order. Each delivery is stored as a receipt header with receipt lines, linked to the immutable inventory stock movement created for the exact received quantity.

## 2. State machine

| State | Allowed action | Stock effect |
|---|---|---|
| Draft | Edit, approve, cancel | None |
| Approved | Receive one or more deliveries, cancel only before first receipt | None on approval; receipt adds received quantity |
| Partially Received | Receive remaining quantities | Adds only the quantities in this receipt |
| Received | Read the order and receipt history | None |
| Cancelled | Read only | None |

Every received line is limited by `ordered_quantity - received_quantity`. A receipt containing a quantity greater than the outstanding amount is rejected atomically. Cancellation is refused once any receipt exists.

## 3. Data model

Migration: `2026_12_13_000002_create_inventory_purchase_order_tables.php`.

| Table | Purpose |
|---|---|
| `inventory_purchase_orders` | Supplier, order number, lifecycle status, order/expected dates, currency, subtotal, notes, creator and approval actor/time |
| `inventory_purchase_order_lines` | Product and supplier SKU snapshots, unit snapshot, ordered/received quantities, unit cost and line total |
| `inventory_purchase_order_receipts` | Goods receipt number, idempotency key/fingerprint, supplier delivery reference, receive actor/time and notes |
| `inventory_purchase_order_receipt_lines` | Exact received quantity, PO line, product, cost/currency snapshot and the corresponding stock movement FK |

The migration also adds a composite `(id, tenant_id)` unique key to `inventory_stock_movements` so receipt lines can reference the movement within the same tenant.

Composite tenant-aware foreign keys connect supplier→PO, PO→line, PO→receipt, receipt→receipt line, product→PO line/receipt line and stock movement→receipt line. PO and receipt queries also use the existing `BelongsToTenant` global scope.

## 4. Creation and approval

- The PO form accepts an active supplier and 1–50 distinct active products from the current workspace.
- Product name, SKU and unit are snapshotted when the line is saved; subsequent product master-data changes do not rewrite the order line.
- Unit purchase costs use integer minor currency units. Line totals and subtotal are calculated server-side.
- Products on a single PO must all use the selected order currency. There is no automatic currency conversion.
- Draft edits are serialized with a row lock and replace only draft lines. Approval rechecks the supplier/products, records actor/time and fixes the order state.
- Neither PO creation nor approval writes an inventory stock movement or changes `stock_on_hand`.

## 5. Partial receiving and stock movement invariants

The `ReceiveInventoryPurchaseOrder` action:

1. Resolves the current tenant and normalizes the received quantities to three decimal places.
2. Sorts line IDs and locks the PO row and selected PO lines.
3. Checks the receipt idempotency key and payload fingerprint. Replaying the same payload returns the original receipt; a conflicting reuse is rejected.
4. Verifies each selected line belongs to the PO, each receipt quantity is positive, and no quantity exceeds the outstanding balance.
5. Calls the existing `RecordInventoryStockMovement` action for each received line, within the enclosing database transaction. The movement is an ordinary `receipt` and remains subject to product-row locking, idempotency and no-negative-stock invariants.
6. Passes the PO line's unit cost and currency as the movement cost snapshot; the product master cost is not overwritten.
7. Creates immutable receipt-line links to the movement, increments the PO line's received quantity and moves the PO to Partially Received or Received.

If any line or stock movement fails, the enclosing transaction rolls back the receipt header, receipt lines, PO received quantities, movements and stock balances together. The receipt action locks the PO before line/product writes to serialize competing deliveries.

Receipt headers and receipt lines reject Eloquent updates/deletes. The existing stock movement remains immutable as before. The movement fingerprint change is backward-compatible: historical/manual movement fingerprint payloads remain unchanged unless an explicit cost/currency snapshot override is supplied.

## 6. Screens and access

- Purchase order list with search by order number/supplier, status filters and lifecycle counts.
- New/edit draft PO form with supplier, dates, currency and dynamic product lines.
- PO detail with ordered/received/outstanding quantities, totals, actor/status details and receipt history.
- Dedicated receive page showing remaining quantities and a unique idempotency key.
- All screens use Arabic/English translations and the existing Inventory navigation.

Authorization uses existing permissions to avoid introducing a permission that older tenants would not yet have: `inventory.view` for read pages, `inventory.products.manage` for create/edit/approve/cancel operations, and `inventory.stock.receive` for goods receipts. Demo Viewer can list/view but cannot mutate or approve orders.

## 7. Test coverage

`tests/Feature/InventoryPurchaseOrderTest.php` covers:

- Draft creation, order line snapshots/subtotal and no stock effect at creation or approval.
- Partial receipt followed by final receipt and exact stock totals.
- Idempotent replay without duplicate receipt or movement.
- Cost/currency snapshot in the movement ledger.
- Over-receipt rejection with no partial writes to receipt, PO line, movement or stock balance.
- Tenant-scoped PO visibility and foreign product rejection.
- Demo Viewer list-only access and denied create/approve.
- Rendering of create/edit/detail/receive screens and receipt history.

CI run 49038745816 passed: 874 passed, 1 skipped and 5,582 assertions. PHPStan, full PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed.

## 8. Explicit exclusions

This phase does not include supplier invoice/credit-note matching, accounts payable, payments to suppliers, purchase-order approval limits, separate maker-checker approval, tax/VAT computation, currency conversion or automatic updating of product master cost. A supplier delivery reference is stored, but it is not an invoice-matching workflow.

At the time this purchase-order phase was implemented, multiple warehouses were not yet included. They have since been delivered in DOC/40: goods receipts can now target an active warehouse, with historical product totals backfilled into each tenant's Main Warehouse. Inter-warehouse transfers remain a separate, not-yet-implemented phase.

## 9. Production release boundary

This change is source and CI verified only. Migration `2026_12_13_000002_create_inventory_purchase_order_tables.php` has not been executed in production, and the source has not been deployed. No production suppliers, purchase orders, receipts, stock movements or stock balances were created or changed. Authenticated visual acceptance for Arabic RTL, English LTR, mobile/tablet/desktop and dark mode remains open.