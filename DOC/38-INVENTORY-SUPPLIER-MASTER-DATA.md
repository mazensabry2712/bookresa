# BookResa — Inventory Supplier Master Data

**Snapshot date:** 2026-12-13  
**Source branch:** `main`  
**Implementation:** backend commit `fd78d33399393263381809fc7de83164ade417cd`, UI/test commit `90fe66cf6f9ae45cee0a71bd7c64a128716c2f3f`, final test-fixture commit `67c3cde0db9db6174ebdcf308e4caa30cf615f8b`  
**CI:** [run 49036728308](https://github.com/mazensabry2712/bookresa/actions/runs/49036728308) — **869 passed, 1 skipped, 5,513 assertions**; PHPStan, PHP syntax, Pint, npm audit and Vite production build passed.  
**Production:** not deployed; migration not executed against production.

## 1. Scope

Supplier Master Data is the first completed phase of the inventory procurement roadmap. It provides a workspace-scoped supplier directory, full supplier profiles, multiple supplier contacts and dated product-specific purchase price history.

It does not implement purchase orders, goods-received notes, partial receiving, supplier invoice matching or procurement approvals. Those remain a separate next phase.

## 2. Data model

Migration: `2026_12_13_000001_create_inventory_supplier_tables.php`.

| Table | Responsibility |
|---|---|
| `inventory_suppliers` | Supplier code and name, legal name, tax registration, email, phone, WhatsApp, website, address, city, country, notes and active state |
| `inventory_supplier_contacts` | Multiple named contacts per supplier, job title, email, phone, WhatsApp, notes, primary and active state |
| `inventory_supplier_prices` | Supplier/product relationship, supplier SKU, unit cost in minor currency units, currency, minimum order quantity, lead time, effective date, notes and recording user |

Supplier code is unique inside a tenant. Contact and price rows carry `tenant_id`; composite foreign keys ensure that a contact belongs to a supplier in the same tenant and that a supplier price connects only to a product in the same tenant.

## 3. Application workflows

- Search and filter the supplier directory by name, supplier code, phone, email or tax registration number.
- Create and update supplier identity, business/legal fields, contact channels and address.
- Store multiple contacts and identify the primary contact. Changing the primary contact is serialized by locking the supplier record in a database transaction.
- Record a supplier's price for one active product in the current workspace, with currency, supplier SKU, effective date, minimum order quantity and lead time.
- Review the supplier's contact directory and price history from a dedicated profile.

The screens are available in Arabic and English and use the existing Inventory workspace navigation.

## 4. Integrity and authorization

- Viewing supplier directories and profiles requires `inventory.view`.
- Creating/updating supplier records, contacts and price-history entries requires `inventory.products.manage`.
- Demo Viewer remains read-only and cannot create, update or delete supplier data.
- Tenant-scoped Eloquent models, tenant resolution, tenant-specific validation and composite database foreign keys protect supplier, contact and product references.
- Supplier price entries use integer minor units for money and retain their own currency. Recording a supplier price does not change `inventory_products.cost_minor`, `stock_on_hand` or the stock movement ledger.
- The application exposes no supplier price edit/delete route. `InventorySupplierPrice` rejects Eloquent update/delete events; a changed quotation is recorded as a new dated row. This is an application-level append-only guarantee, not a database trigger against privileged direct SQL.
- Contact changes are scoped to the current supplier. The primary-contact switch is performed inside a transaction while holding a lock on the parent supplier row.

## 5. Test coverage

`tests/Feature/InventorySupplierManagementTest.php` covers:

- Supplier creation, normalization, directory search and profile rendering.
- Multiple contact records, single-primary behavior, contact update and removal.
- Dated, multi-entry supplier product prices and unchanged product stock.
- Application rejection of price-history update/delete.
- Cross-tenant supplier visibility, cross-tenant product price entry and cross-supplier contact mutation.
- Demo Viewer read access and denied mutation.

CI run 49036728308 passed with 869 tests, 1 skipped and 5,513 assertions. PHPStan, full PHP syntax scan, changed-file Pint, npm audit and Vite production build passed.

## 6. Explicit exclusions and next phase

Still not delivered by this phase:

- Purchase orders and approvals.
- Partial goods receipt, backorders or received-quantity reconciliation.
- Supplier invoice/credit-note matching and accounts-payable workflow.
- Procurement approval limits or maker/checker.
- Multi-warehouse stock locations, inter-warehouse transfers, formal count sessions, batch/serial/expiry, barcode scanner and POS/COGS integrations.

Next phase: Purchase Orders and partial receiving. Receiving must use the existing `RecordInventoryStockMovement` action as the controlled stock-balance writer, and must add order states, ordered/received/outstanding quantities, idempotent receipt references, tenant-safe authorization, concurrency protection, audit history and regression tests.

## 7. Production release boundary

This work was committed to source and passed CI only. The migration has not been executed in production, the code has not been deployed, and no production supplier records or stock data were changed. Treat the schema and screens as unavailable on the live site until a separately reviewed deployment and migration verification are completed.

Authenticated visual acceptance (Arabic RTL, English LTR, mobile/tablet/desktop and dark mode) is also outstanding.