# BookResa — Inventory Workspace Rebuild

**Status:** Supplier master data, purchase orders, multiple warehouses and inter-warehouse transfers are source/CI verified on main; migrations, production deployment and authenticated visual acceptance remain pending  
**Latest transfer source commit:** `c0c028c59a5ac8f785e2ed4124feef79fbcced66`  
**Latest transfer CI:** [run 49047621613](https://github.com/mazensabry2712/bookresa/actions/runs/49047621613) — **887 passed, 1 skipped, 5,758 assertions**; PHPStan, PHP syntax, Pint, npm audit (0 vulnerabilities) and Vite production build passed.  
**Original UI refactor commit:** `68e7aa389fc9a5d905d0f41a22cff337b807d186`  
**UI refactor CI:** [49033774791](https://github.com/mazensabry2712/bookresa/actions/runs/49033774791) — 861 passed, 1 skipped, 5,408 assertions.  
**Regression test commit:** `6f472de5ee93b799af1abad15f83542215472f8b`; **CI:** [49035042233](https://github.com/mazensabry2712/bookresa/actions/runs/49035042233) — 864 passed, 1 skipped, 5,462 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.  
**Production:** not deployed; last verified checkout remains `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`.

## 1. Goal

Inventory should behave as a dedicated workspace with clear page ownership. Product master data, stock operations, category maintenance, history and stock-health reporting must not be mixed inside one long screen.

## 2. Independent page map

| Page | Route name | Responsibility |
|---|---|---|
| Overview | inventory.index | KPIs, stock valuation by currency, low/out-of-stock alerts, recent activity and role-aware actions |
| Products | inventory.products.index | Product search, category/status filters and catalog table |
| Product create/edit | inventory.products.create / inventory.products.edit | Product master data only; no inline receipt/issue/adjustment forms |
| Categories | inventory.categories.index | Category list and product usage counts |
| Category create/edit | inventory.categories.create / inventory.categories.edit | Category master data only |
| Receive stock | inventory.stock.create with type=receipt | Dedicated receipt form |
| Issue stock | inventory.stock.create with type=issue | Dedicated issue form |
| Count adjustment | inventory.stock.create with type=adjustment | Dedicated physical count/variance form |
| Movement history | inventory.movements.index | Searchable, date-filtered, append-only stock ledger |
| Stock health reports | inventory.reports.index | Low-stock and out-of-stock exceptions plus estimated stock value by currency |

The shared in-area navigation exposes Overview, Products, Categories, Suppliers, Movements and Reports. The main workspace sidebar also exposes these as separate links, subject to the relevant permissions.

## 3. Data and safety boundary

The page-separation work reuses the existing inventory categories, products and stock movement tables. The separate Supplier Master Data phase adds supplier, contact and dated supplier-price tables through migration `2026_12_13_000001_create_inventory_supplier_tables.php`. The migration is additive and must not seed, delete, reset or rewrite existing tenant inventory records.

The existing RecordInventoryStockMovement domain action remains the only stock-balance writer for the new UI. It continues to provide:
- transaction and product-row locking;
- idempotency-key and payload-fingerprint protection;
- receipt, issue and physical-count adjustment arithmetic;
- rejection of an issue that would make stock negative;
- rejection of a no-op count adjustment;
- immutable movement history with before/after balance and product/cost snapshots.

The old POST endpoint for product-level movements remains available for backward compatibility. The new interface uses dedicated stock-operation pages and the same domain action.

## 4. Authorization

- Overview, product list/detail and category list: inventory.view.
- Product create/update: inventory.products.manage.
- Category create/edit/update/delete: inventory.categories.manage.
- Receipt: inventory.stock.receive.
- Issue: inventory.stock.issue.
- Count adjustment: inventory.stock.adjust.
- Movement history and Stock Health reports: inventory.reports.view.
- Supplier directory and supplier profiles: inventory.view.
- Supplier records, contact management and purchase-price history entries: inventory.products.manage.
- All routes retain authentication, email verification, tenant resolution, Inventory module entitlement and demo read-only middleware.

The Demo viewer can inspect the permitted read-only pages. It must not open category mutation or stock-operation pages, submit stock changes or create products.

## 5. UI standard

Each page owns one primary task, has its own heading and contextual explanation, uses the shared Inventory navigation, and provides responsive layouts, accessible labels, empty states and Arabic/English translation. The product master-data screen displays stock balance but changes to the balance are recorded only through a stock movement.

## 6. Remaining inventory capabilities — not included in this release

The page-separation and procurement releases do not create or imply:
- supplier invoice/credit-note matching, accounts-payable workflow or procurement maker/checker approvals;
- formal stock-count sessions with line-by-line reconciliation and variance approval;
- batch/lot, serial, warranty or expiry-date tracking;
- camera/barcode-scanner workflow;
- POS sales deduction, repair work-order parts consumption or customer returns integration;
- automated reorder suggestions or replenishment planning;
- FIFO/weighted-average costing, accounting valuation or COGS reporting.

These remaining capabilities require their own models, state transitions, tenant authorization, immutable ledgers, concurrency controls, audit events, reports and tests before being offered as completed features. Supplier master data is covered by DOC/38, Purchase Orders and Partial Receiving by DOC/39, Multiple Warehouses and Locations by DOC/40, and Inter-Warehouse Transfers by DOC/41. All four inventory extension phases are source/CI verified only; their migrations have not been deployed to production.

## 7. Supplier master data phase

Supplier directory, supplier profiles, multiple contacts and product-specific dated purchase price history are implemented in source. Supplier codes are unique per tenant; contact and price rows carry tenant IDs and composite tenant-safe foreign keys. Price entries are recorded in integer minor currency units, keep their currency and effective date, and are append-only through application model guards (there is no edit/delete route). Saving a supplier price does not change the product cost or on-hand balance. Details and acceptance evidence are in DOC/38.

## 8. Purchase Orders and Partial Receiving phase

The purchase-order release adds an auditable procurement flow over the existing supplier/product catalogue and stock ledger. Draft creation and approval do not change stock. Approved orders can be received in one or more deliveries; every received line calls the existing `RecordInventoryStockMovement` action inside the receipt transaction. Order lines retain product/SKU/unit/cost snapshots, and receipt lines link to the immutable stock movement record. Details and acceptance evidence are in DOC/39.

Implemented workflow:
- Draft purchase order with an active supplier, product lines, currency, ordered quantities, unit purchase cost, supplier SKU, order date and expected delivery date.
- Approval by an authorized workspace member; the server rechecks supplier/product eligibility and currency. Approval records actor/time and does not change stock.
- Partial or final goods receipt, supplier delivery reference and notes. The server locks the PO and selected lines, enforces outstanding quantities and commits receipt ledger, stock movements, line balances and PO status atomically.
- Receipt idempotency key plus payload fingerprint prevents duplicate stock posting; conflicting reuse is rejected.
- PO states: Draft, Approved, Partially Received, Received and Cancelled. Cancellation is restricted to orders with no receipt.

Explicit exclusions: supplier invoice/credit-note matching, accounts payable, procurement payment, purchase-order approval limits and separate maker/checker are not included in this phase. Currency conversion is not performed; all products in one order must use the order currency.

## 9. Multiple Warehouses and Locations phase

Warehouse/location management is implemented in source. Each tenant has a default Main Warehouse and can create additional physical locations with a unique per-tenant code, bilingual names, address, city and active state. Product quantities are tracked separately for each warehouse in `inventory_warehouse_stocks`, while `inventory_products.stock_on_hand` remains the aggregate across all warehouses for compatibility with existing catalog screens and workspace-wide reports.

All stock balance writes continue through `RecordInventoryStockMovement`. A movement is linked to a warehouse and records both the aggregate before/after values (`quantity_before` / `quantity_after`) and the selected location before/after values (`warehouse_quantity_before` / `warehouse_quantity_after`). Receipts, issues and count adjustments operate on the selected warehouse; an issue is rejected when that location alone lacks the requested quantity, even when another warehouse has stock.

The migration creates a `MAIN` warehouse for each existing tenant, copies each product's existing total stock into that location, and associates historical movements and PO receipts with the Main Warehouse. The backfill is repeatable: it skips product/location rows that already exist and only fills legacy movement/receipt warehouse IDs that remain null. Purchase-order goods receipts can select an active destination warehouse; omitted legacy requests resolve to the tenant default.

Implemented screens include the warehouse directory, warehouse create/edit, per-location product balances, default warehouse management, location selection on manual stock operations and purchase-order receiving, and warehouse references/balances in the movement ledger. Deactivation is blocked for the default warehouse and for any warehouse that still holds stock. See DOC/40 for schema, invariants and test evidence.

## 9A. Inter-Warehouse Transfers phase

Inter-Warehouse Transfers are implemented in source on main. A transfer is a first-class, tenant-scoped aggregate with a source warehouse, destination warehouse, product lines, quantity snapshots, a controlled dispatch event, one or more immutable receiving records and linked stock movements. See DOC/41 for the schema, lifecycle, accounting treatment, routes, invariants and CI evidence.

The workflow is:
- Draft creation records the intended movement only; it does not reserve or change stock.
- Dispatch validates both active warehouses and every source-location balance before posting any line. It locks the transfer, lines, warehouses, products and source balances, then records all source issues through RecordInventoryStockMovement in one transaction. A failure rolls back the full dispatch.
- Dispatched quantities become in-transit quantities on the transfer lines. They are excluded from physical on-hand stock until received; the source warehouse and workspace aggregate are reduced at dispatch.
- Destination receiving accepts one or more partial receipts. Each accepted quantity must be positive and no greater than the outstanding quantity for that transfer line. Every receipt uses RecordInventoryStockMovement at the destination warehouse and stores an immutable receipt header/line linked to its movement.
- The transfer becomes Partially Received until every dispatched unit is received, then Received. A draft can be cancelled; a dispatched transfer cannot be cancelled or reversed through this workflow.
- A warehouse involved in an in-transit transfer cannot be deactivated. A product archived after dispatch remains receivable for that already-dispatched transfer.

Dispatch and each receipt use idempotency keys plus payload fingerprints. Replaying an identical request does not post stock again; reusing a key with different details is rejected. Tenant-safe composite foreign keys protect transfer, warehouse, product, receipt and movement references. The existing stock movement action remains the only application-level stock-balance writer. Transfer totals and receipt history are grouped by unit, so different measurement units are never added together. A product's unit is locked once stock activity or supplier-price, purchase-order-line or transfer-line history exists; unused products remain editable.

**Still not included:** draft transfer editing, maker/checker dispatch approval, lost/damaged/short shipment resolution, transfer reversal/return, in-transit aging/escalation, location-specific reorder thresholds, branch-level inventory permissions and location-aware POS deduction. Formal stock-count sessions with variance approval are the next inventory phase.

## 10. Acceptance checklist

- [x] UI refactor CI passes on application commit `68e7aa389fc9a5d905d0f41a22cff337b807d186`: 861 passed, 1 skipped, 5,408 assertions.
- [x] Inventory regression test CI passes on commit `6f472de5ee93b799af1abad15f83542215472f8b`: 864 passed, 1 skipped, 5,462 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.
- [x] Authorized workspace owner can open Overview, Products, Categories, product/category forms, each stock operation page, Movement History and Stock Health in automated tests.
- [x] Product and Category list screens do not embed create/edit forms.
- [x] Product details do not embed stock receipt, issue or count-adjustment forms.
- [x] Receipt, issue and count adjustment each have a distinct page and use the existing protected stock domain action.
- [x] Duplicate submissions with the same idempotency key do not change stock twice.
- [x] An issue above the available balance is rejected without creating a movement.
- [x] Automated tests deny cross-tenant product route binding and stock posting. Cross-tenant category and movement-page cases remain to be tested.
- [x] Automated Demo-viewer tests prove read-only pages render and stock-operation/category-mutation screens return forbidden.
- [ ] Complete the live authenticated Demo viewer visual/permission review after deployment.
- [ ] Arabic RTL, English LTR, mobile/tablet/desktop and dark mode are checked.
- [x] Supplier master-data source implementation and regression tests pass CI run [49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308): 869 passed, 1 skipped, 5,513 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.
- [x] Purchase-order UI/domain and regression tests pass CI run [49038745816](https://github.com/mazensabry2712/bookresa/actions/runs/49038745816): 874 passed, 1 skipped, 5,582 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.
- [x] Multiple Warehouses and Locations source implementation and regression tests pass CI run [49042244578](https://github.com/mazensabry2712/bookresa/actions/runs/49042244578): 879 passed, 1 skipped, 5,645 assertions; PHPStan, syntax, Pint, npm audit and Vite build passed.
- [x] Inter-Warehouse Transfers source implementation and lifecycle/atomicity regression tests pass CI run [49045897862](https://github.com/mazensabry2712/bookresa/actions/runs/49045897862): **883 passed, 1 skipped, 5,705 assertions**; PHPStan, syntax, Pint, npm audit (0 vulnerabilities) and Vite build passed.
- [ ] Apply the additive inventory supplier, purchase-order, warehouse and transfer migrations only through a separately reviewed production release.
- [ ] Complete authenticated transfer and warehouse visual/permission acceptance for Arabic RTL, English LTR, mobile/tablet/desktop and dark mode.
- [ ] Complete authenticated production acceptance after the migration-backed release.
- [ ] Authenticated visual acceptance for Arabic RTL, English LTR, responsive breakpoints and dark mode is completed.
- [ ] Production deployment and authenticated acceptance are recorded separately.

