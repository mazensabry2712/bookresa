# BookResa — Inventory Multiple Warehouses and Locations

**Snapshot date:** 2026-12-13  
**Source branch:** `main`  
**Latest implementation commit:** `641f2cae6ed78f6d298d7873b499b59eed0078b4`  
**CI:** [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) — **879 passed, 1 skipped, 5,645 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.  
**Production:** not deployed; migration not executed against production.

## 1. Scope

This phase adds multiple physical warehouses/stock locations to the Inventory module. It introduces a tenant-owned warehouse directory, one configurable default warehouse and product balances at each location. Manual stock receipt, issue and adjustment select an active warehouse. Purchase-order goods receipts can select the delivery destination.

The existing product-level `inventory_products.stock_on_hand` column remains in place as the combined workspace balance. This keeps current product catalogues, low-stock summaries and workspace-wide reports compatible. `inventory_warehouse_stocks` stores the detailed location balances.

## 2. Data model and migration

Migration: `2026_12_13_000003_create_inventory_warehouse_tables.php`.

| Table/change | Purpose |
|---|---|
| `inventory_warehouses` | Tenant-owned physical location: unique tenant code, bilingual name, address, city and active state |
| `inventory_warehouse_settings` | One tenant setting row pointing to the default warehouse |
| `inventory_warehouse_stocks` | Product balance at a specific warehouse; unique `(tenant_id, warehouse_id, product_id)` |
| `inventory_stock_movements` | Adds warehouse FK plus location-level before/after quantity snapshots |
| `inventory_purchase_order_receipts` | Adds the destination warehouse reference for goods receipts |

Composite tenant-aware foreign keys bind warehouse settings, warehouse stocks, movements and purchase-order receipts to warehouses in the same tenant. Warehouse stock also references a product from the same tenant.

## 3. Default warehouse and legacy backfill

For every existing tenant, the migration creates a `MAIN` warehouse named Main Warehouse / المخزن الرئيسي and records it as the default. Every existing inventory product's current `stock_on_hand` is copied into a MAIN warehouse balance. Historical stock movements are assigned to MAIN; their warehouse before/after snapshots are populated from the existing aggregate before/after values because all legacy stock was previously held in one implicit location. Existing purchase-order receipt headers are assigned to MAIN.

The data copy is implemented in `BackfillInventoryWarehouseBalances`. It processes tenants and products in chunks. It does not replace or recalculate product aggregate balances, does not rewrite quantity deltas or timestamps, and does not delete or create stock movement ledger entries. On re-run it skips product/location balances that already exist and only fills legacy movement/receipt rows whose warehouse ID is still null.

New tenants or tenants without a default setting get a lazy-provisioned MAIN warehouse through `EnsureDefaultInventoryWarehouse` on first warehouse/stock use. The resolver rejects a selected warehouse unless it is active and belongs to the current tenant.

## 4. Stock invariants

`RecordInventoryStockMovement` remains the only application-level stock-balance writer. It runs inside a transaction and:

1. Locks the product row, which serializes stock operations for the same product across locations.
2. Resolves the selected active warehouse (or the tenant default when called by a legacy request without a warehouse ID).
3. Locks or creates the `(warehouse, product)` balance row.
4. Calculates the receipt/issue/adjustment delta against the selected warehouse's quantity.
5. Rejects an issue that exceeds the stock held in that warehouse, even if another warehouse has sufficient stock.
6. Updates the warehouse balance and the workspace product aggregate in the same transaction.
7. Creates the immutable stock movement with both aggregate before/after values (`quantity_before`, `quantity_after`) and location before/after values (`warehouse_quantity_before`, `warehouse_quantity_after`).

Movement idempotency remains protected. The warehouse ID is included in the payload fingerprint when a caller explicitly selects a location; legacy requests that omit the new field keep their historical fingerprint shape and resolve to the default warehouse.

## 5. Purchase-order receiving

`ReceiveInventoryPurchaseOrder` resolves the destination warehouse once for a goods-receipt transaction, saves it on the receipt header and passes it into `RecordInventoryStockMovement` for every received line. Receipt idempotency includes the explicitly selected warehouse ID. Older requests without a warehouse ID still use the default warehouse and preserve their prior receipt fingerprint behavior.

The PO detail page displays the receiving warehouse. The receive form requires an active destination warehouse for new browser submissions.

## 6. Screens and access

- Warehouse directory with default warehouse indicator, status and positive-stock product count.
- Create/edit warehouse with code, English/Arabic name, city, address, active state and make-default option.
- Warehouse detail showing product-level location balances, aggregate workspace balance, search and status filters.
- Manual stock operations select the physical destination/source warehouse and show the balance in that location alongside the total product balance.
- Purchase-order receive screen selects the destination warehouse.
- Movement history shows the warehouse and local before/after quantity in addition to the aggregate before/after quantity.
- Warehouse read pages use `inventory.view`; create/edit/default changes use the existing `inventory.products.manage` permission. Demo Viewer can inspect the read pages but cannot create or modify warehouses.

A warehouse cannot be deactivated while it is the default location. A warehouse with positive stock cannot be deactivated until its quantity is moved out. There is no delete route; location and movement history are preserved.

## 7. Test coverage

`tests/Feature/InventoryWarehouseManagementTest.php` covers:

- Main warehouse provision and default warehouse switching.
- Separate stock receipts into two warehouses, with the combined product total equal to their sum.
- Issue rejection when the selected warehouse alone does not have the requested quantity.
- Location-specific count adjustment and aggregate/local before/after movement snapshots.
- Warehouse page and manual stock-location selector rendering.
- Tenant boundary enforcement and Demo Viewer read-only access.
- Repeatable legacy backfill for product balances and historical movement location snapshots.

`tests/Feature/InventoryPurchaseOrderTest.php` also verifies that a PO delivery received at a selected destination updates that warehouse rather than MAIN and saves the destination on the PO receipt and stock movement.

CI [run 49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578) passed: **879 passed, 1 skipped, 5,645 assertions**. PHPStan, PHP syntax scan, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed.

## 8. Explicit exclusions and next phase

This phase does not implement inter-warehouse transfers. There is no transfer request, in-transit state, paired issue/receipt, destination acceptance or transfer reversal. A user must not simulate a transfer by entering two unrelated manual movements. The next phase must provide a single auditable transfer aggregate with source and destination, quantity snapshots, idempotency, row locks, atomic paired posting and a complete transfer history.

Location-specific reorder thresholds, per-warehouse POS deduction, stock counts with variance approval, batch/serial/expiry and COGS are also not part of this phase.

## 9. Production release boundary

This change is source and CI verified only. Migration `2026_12_13_000003_create_inventory_warehouse_tables.php` has not been executed in production, and the source has not been deployed. No production MAIN warehouses, location balances, movement backfills or receipt destination changes were created. Authenticated visual acceptance for Arabic RTL, English LTR, mobile/tablet/desktop and dark mode remains open. Production rollout requires a reviewed database backup, migration plan, post-migration aggregate-vs-location reconciliation and rollback strategy.