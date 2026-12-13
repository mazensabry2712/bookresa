# BookResa — Inventory Inter-Warehouse Transfers

**Snapshot date:** 2026-12-13  
**Source branch:** main  
**Application source commit:** c0c028c59a5ac8f785e2ed4124feef79fbcced66  
**CI:** [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) — **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.  
**Production:** not deployed; migration not executed against production; no production transfer or stock data changed.

## 1. Scope and lifecycle

This phase adds a first-class, tenant-owned transfer workflow between two different physical warehouses. A transfer is not represented by unrelated manual issue and receipt entries. It owns the source/destination, product lines, quantities, dispatch event, partial/final receiving records and linked immutable stock movements.

| Current state | Allowed next state | Stock effect |
|---|---|---|
| Draft | Dispatched | Source issue is posted atomically |
| Draft | Cancelled | No stock effect |
| Dispatched | Partially Received | Destination receives the physically accepted quantity |
| Dispatched | Received | All dispatched quantities are received |
| Partially Received | Partially Received | Another partial receipt is recorded |
| Partially Received | Received | Final outstanding quantity is received |
| Received | — | Terminal |
| Cancelled | — | Terminal |

Dispatch posts the full requested quantity for every line in one operation. Receiving can be split across multiple receipts and can include selected lines or a partial quantity per line. A receipt must contain at least one positive quantity and cannot exceed the outstanding amount for that line.

A dispatched transfer cannot be cancelled or reversed in this phase. A draft can be cancelled because no stock has moved.

## 2. Data model

Migration: 2026_12_13_000004_create_inventory_stock_transfer_tables.php.

| Table/change | Purpose |
|---|---|
| inventory_stock_transfers | Tenant-owned transfer header, distinct source/destination warehouse IDs, transfer number, status, dispatch idempotency key/hash, creator/dispatcher/canceller and timestamps |
| inventory_stock_transfer_lines | Product reference and immutable name/SKU/unit snapshots; requested, dispatched and received quantities |
| inventory_stock_transfer_receipts | Immutable destination receipt header, receipt number, idempotency key/payload hash, receiver/time and notes |
| inventory_stock_transfer_receipt_lines | Quantity accepted per transfer line and direct link to the destination stock movement |
| inventory_stock_movements additions | Nullable transfer_id and transfer_receipt_id foreign keys so source issues and destination receipts are auditable as part of the same transfer |

Tenant-safe composite foreign keys bind each transfer to source and destination warehouses owned by the same tenant; each line to its transfer and product; each receipt to its transfer; and each receipt line to its receipt, transfer line, product and stock movement. Transfer numbers and idempotency keys are unique per tenant. A product can appear only once in a transfer.

Transfer receipt headers and lines are append-only at the model layer. Their associated stock movements are already immutable under the existing inventory ledger rules.

## 3. Stock accounting invariants

RecordInventoryStockMovement remains the only application-level stock-balance writer. The transfer actions never update warehouse or product balances directly.

**Draft:** creating a transfer does not reserve stock and does not change any balance. The source balance is revalidated at dispatch time.

**Dispatch:** the application locks the transfer and its lines, locks both warehouses, locks all referenced products and source-location balances in deterministic product order, then validates every line before posting. Each source issue is written through RecordInventoryStockMovement inside the outer transaction. The transfer, all movements, line dispatched quantities and dispatch metadata commit together. If any line fails, the full dispatch transaction rolls back.

At dispatch:
- source warehouse balance decreases by the full dispatched quantity;
- workspace aggregate inventory_products.stock_on_hand decreases by the same quantity;
- transfer line dispatched_quantity is set;
- in-transit quantity becomes dispatched_quantity - received_quantity;
- destination warehouse balance does not increase yet.

**Partial/final receipt:** the server locks the transfer, destination warehouse, selected lines and products, then checks each positive quantity against that line's outstanding in-transit amount. Each accepted line calls RecordInventoryStockMovement with a receipt movement at the destination warehouse and transfer/receipt references. The same transaction creates the immutable receipt lines, links each line to its exact movement, updates the received quantity and changes the transfer status. A failed line rolls back the whole receipt.

At destination receipt:
- destination warehouse balance increases by the physically accepted quantity;
- workspace aggregate inventory_products.stock_on_hand increases by the same quantity;
- transfer line received_quantity increases;
- remaining in-transit quantity decreases.

In-transit stock is intentionally excluded from physical on-hand balances. Existing dashboards and product catalogues continue to read physical on-hand stock, not physical plus in-transit. The transfer detail screen displays the in-transit quantity separately.

An in-transit transfer prevents either involved warehouse from being deactivated. Products archived after dispatch remain receivable for that already-dispatched transfer; the receipt action does not reopen general stock movements for archived products. Product measurement units are locked after stock activity or supplier-price, purchase-order-line or transfer-line history exists, protecting ledger quantities and historical snapshots from being reinterpreted. Units remain editable before the product is used.

## 4. Idempotency and concurrency

- Dispatch has one transfer-level UUID idempotency key and SHA-256 payload fingerprint. An identical replay returns the already-dispatched transfer without writing another source movement; conflicting key reuse is rejected.
- Each destination receipt has its own UUID idempotency key and payload fingerprint. An identical replay returns the existing immutable receipt; using the key with a different transfer or payload is rejected.
- Transfer/line/warehouse/product/source-balance rows are locked during dispatch. Transfer/destination/line/product rows are locked during receipt.
- Dispatch and receipt run inside database transactions with deadlock retry attempts. Source lines are validated as a complete set before the first dispatch movement.
- Database uniqueness and tenant-safe foreign keys provide a second boundary beyond the application-level request validation.

The CI suite verifies atomic rollback when any source line is insufficient and verifies idempotent replay. It does not constitute a live MySQL 8.x / InnoDB concurrent-load or deadlock stress test; that remains part of database-backed release QA.

## 5. Routes, permissions and screens

The transfer feature is integrated into the Inventory workspace and its shared navigation.

| Route | Responsibility | Permission |
|---|---|---|
| inventory.transfers.index | Search/filter transfer directory and status counts | inventory.view |
| inventory.transfers.create / store | Create a draft with source, destination, notes and product lines | inventory.stock.transfer |
| inventory.transfers.show | Transfer details, quantities, status and receiving history | inventory.view |
| inventory.transfers.dispatch | Validate and post source dispatch | inventory.stock.transfer |
| inventory.transfers.cancel | Cancel draft only | inventory.stock.transfer |
| inventory.transfers.receive / receipts.store | Record partial/final destination receipt | inventory.stock.receive |

Owner and Manager roles are granted inventory.stock.transfer; the existing receiving permission remains the separate destination-receipt control. Tenant resolution, Inventory module entitlement and demo read-only middleware continue to wrap the routes.

The bilingual screens include a filtered transfer directory with lifecycle counts, a multi-line draft form, a detail view with requested/dispatched/received/in-transit totals grouped by measurement unit and receipt history whose quantities are also grouped by unit, and a destination receive form that accepts partial quantities. Mixed-unit lines are never combined into a misleading single total. English LTR and Arabic RTL translations are included in both locale files.

## 6. Automated acceptance

tests/Feature/InventoryStockTransferTest.php adds seven feature tests:

1. Full lifecycle: create draft with no stock effect, dispatch, replay the dispatch, receive partially, replay the receipt, complete receipt, verify source/destination/aggregate/in-transit quantities, verify movement/receipt links and render the completed transfer page. This also verifies an archived product can still be received after dispatch.
2. Atomic dispatch: if any product line exceeds the source warehouse balance, no line is issued, no movement is written and the transfer remains Draft.
3. In-transit protection: a warehouse involved in an open transfer cannot be deactivated, and a receipt cannot exceed the remaining quantity.
4. Boundary validation: the same warehouse cannot be used as both source and destination, and a warehouse owned by another tenant is rejected.
5. Cancellation and idempotency conflict: Draft cancellation leaves all stock and movement records unchanged; cancellation after dispatch is rejected; reuse of a receipt key with changed quantities is rejected without a second receipt or movement.
6. Unit-aware detail output: requested, dispatched, received and in-transit metrics and receipt history keep different product units separate (for example, pieces and kilograms are not summed together).
7. Stable measurement unit: a product with stock movement or a persisted transfer line cannot be switched to another unit.

The Inventory workspace regression suite also verifies that products with on-hand stock or movement history cannot change units, while an unused zero-stock product can still be edited. This covers the product form and the model-level guard.

CI [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) passed: **887 passed, 1 skipped, 5,758 assertions**. PHPStan, full PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed.

## 7. Explicit exclusions and follow-up

This phase does not include:
- Draft transfer editing after creation.
- Maker/checker or a separate approval stage before dispatch.
- Lost, damaged, short, returned or rejected shipment resolution; no variance/compensating transfer close exists yet.
- Transfer reversal/return after dispatch or a way to cancel an in-transit transfer.
- Transit aging alerts, carrier/driver tracking or shipment documents.
- Location-specific reorder thresholds, branch-level inventory permissions, location-aware POS deduction, COGS or accounting valuation.
- Formal stock-count sessions with line-by-line reconciliation and variance approval.
- Batch/lot, serial, warranty or expiry tracking.

Until shipment exception handling is added, a dispatched transfer remains in transit until all outstanding quantities are received. Do not mark lost/damaged quantities as received or use unrelated manual adjustments to disguise an unresolved transfer.

The next inventory phase is formal stock-count sessions and variance approval. Batch/lot/serial/expiry, location-aware POS deduction and COGS remain later phases.

## 8. Production release boundary

This feature is source and CI verified only. Migration 2026_12_13_000004_create_inventory_stock_transfer_tables.php has not been executed in production; the transfer screens and routes have not been deployed; no production transfer, stock movement, warehouse or product balance was changed. The supplier, PO and warehouse migrations (000001–000003) are prerequisite phases and must be included in the same separately reviewed inventory rollout if they are not already present.

A production release must include:
- a verified database backup and tested recovery plan;
- a reviewed migration order and dry-run against a production-like MySQL 8.x / InnoDB copy;
- post-migration tenant FK checks and transfer/warehouse stock invariant checks;
- authenticated Owner/Manager/Receiver permission tests;
- Arabic RTL, English LTR, mobile/tablet/desktop and dark-mode visual acceptance;
- multi-request idempotency, over-receipt and insufficient-source smoke tests;
- a documented production commit, migration batch and exact post-deploy verification in DOC/17.

Do not treat this CI result or the main source commit as proof of deployment or production data migration.
