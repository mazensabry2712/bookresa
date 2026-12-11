# BookResa — Database / ERD Specification

## Database
MySQL 8.x, InnoDB, utf8mb4, strict mode, foreign keys enabled.

Persist timestamps consistently (prefer UTC) and calculate schedules using the tenant/business timezone.

## Identity and tenancy
### users
Core user identity.

### tenants
Business Workspace. Suggested fields: id, slug, business_type_id, status, timestamps.

### tenant_memberships
User ↔ Tenant membership, role metadata and status. Unique tenant_id + user_id.

## Business configuration
### business_profiles
tenant_id, localized name/description, logo, cover, contact data, location, timezone, locale and booking settings.

### business_types
Reusable onboarding/default configurations.

### modules
Platform module catalog.

### tenant_modules
Modules enabled for a tenant.

### plan_modules
Modules included in a plan.

## Services and staff
### services
tenant_id, localized name/description, price_minor, currency, duration_minutes, buffer_minutes, is_active.

### staff_profiles
tenant_id, user_id, display_name, profile fields, status.

### service_staff
service_id + staff_id with unique pair.

## Scheduling
- business_working_hours
- business_breaks
- business_holidays
- special_working_hours
- staff_working_hours
- staff_days_off
- staff_availability

## Customers
### customers
tenant_id, normalized_phone, name, email, metadata, first_seen_at, last_seen_at.

Initial matching candidate is tenant_id + normalized_phone. Matching logic stays centralized.

### customer_accounts — global customer authentication
Global customer identity, separate from the business-user users table: name, unique email, verified email timestamp, password hash, active flag, remember token and timestamps. It is not a Workspace membership.

### customer_account_customers — verified profile links
Links one global customer account to explicitly claimed Workspace customer profiles: customer_account_id, customer_id, tenant_id, linked_at and timestamps. A customer profile may be linked to one account only; an account may link profiles from multiple tenants. The composite foreign key (customer_id, tenant_id) must reference the matching row in customers. Portal reads must be constrained by this link table and tenant_id together; never infer cross-tenant identity from phone-number equality.

## Bookings
### bookings
id, tenant_id, customer_id, service_id, staff_id nullable, starts_at, ends_at, status, payment_status, payment_method (nullable for legacy/internal bookings; `cash` or `online` for public bookings), booking_reference, notes, timestamps.

### booking_status_history
Immutable lifecycle/history entries.

## Payments
### payments
id, tenant_id nullable for platform context, payable_type, payable_id, gateway, gateway_reference, gateway_transaction_id, amount_minor, currency, status, payment_method, metadata, paid_at, timestamps.

## Commission and settlement tables

### booking_commission_period_counters
Serializes monthly booking ordinals per tenant and workspace-local calendar month. The counter is locked during allocation to prevent concurrent confirmations from receiving the same ordinal.

### booking_commission_allocations
One immutable allocation per qualifying booking. Stores tenant and booking ownership, period boundaries, timezone, ordinal, free allowance, commission-enabled snapshot, rate basis points, booking amount/currency snapshot, commission amount snapshot, policy version and qualifying timestamp. The first qualifying event is the first transition to confirmed; retries and reschedules do not allocate a second slot.

### booking_commissions
Retains payment-linked online commission reconciliation records. New online payment commission rows link back to the booking allocation. Multiple payment attempts/refunds reconcile in stable order and the total is capped by the booking allocation snapshot. Historical payment-keyed records are not rewritten by the new policy.

### workspace_payouts
Platform-managed manual payout ledger. A pending record reserves an available workspace balance. Marking it paid records an external transfer reference after a finance operator has separately executed the transfer. It does not initiate a transfer.

### booking_cash_movements
Immutable workspace cash events for collection and refund. Each row stores tenant, booking, internal reference, amount in minor units, currency, optional external receipt reference, actor, timestamp, notes and metadata. Composite booking/tenant foreign-key integrity and tenant-scoped unique references protect ownership and duplicate external receipts.

### booking_commission_remittances
Manual platform-side cash commission remittance events for received and refunded amounts. Each row stores tenant, booking allocation, internal reference, amount/currency, required external transfer reference, actor and timestamp. Duplicate external references are prevented within a workspace.

Cash movement and cash commission remittance records are separate from online payments, online booking commissions and workspace payouts. The ledger is auditable but is not a full double-entry accounting system and does not call a bank/provider transfer API.

**Deployment status:** the schema and application code are committed on main. Do not assume these migrations have been applied to any production database without checking the deployed release and migration table. Review DOC/17 before production rollout.

## Billing

### Legacy compatibility tables

#### `plans`
name, price_minor, currency, billing_period, included_customer_limit, legacy additional_customer_price_minor, active. Plans remain for historical subscription snapshots and onboarding-trial compatibility; they are not the new customer-facing package purchase path.

#### `subscriptions`
tenant_id, plan_id, start_at, end_at, status, payment status, pricing snapshot and payment metadata. Existing records are retained for trial, history and legacy payment reconciliation.

#### `usage_periods` / `usage_charges`
Measured unique-customer usage and immutable historical pricing inputs. Unique-customer usage is separate from workspace feature invoices and monthly booking commissions.

### Workspace Feature Billing — migration `2026_12_07_120000_create_workspace_feature_billing_tables`

#### `workspace_feature_billing_accounts`
One billing account per workspace.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| tenant_id | FK → tenants.id, unique; cascade delete |
| currency | char(3), required |
| status | varchar(24), default `trialing` |
| trial_ends_at | nullable timestamp |
| billing_anchor_at | nullable timestamp |
| current_period_start / current_period_end | nullable timestamps |
| next_invoice_at / last_invoice_at | nullable timestamps |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Index: `(status, next_invoice_at)` named `workspace_feature_accounts_due_idx`.

#### `workspace_feature_selections`
One row per feature selected by a workspace. The selection snapshots its price and controls future renewal.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| tenant_id | FK → tenants.id, cascade delete |
| billing_account_id | FK → workspace_feature_billing_accounts.id, cascade delete |
| module_id | FK → modules.id, restrict delete |
| module_price_id | nullable FK → module_prices.id, set null on delete |
| business_type_module_price_id | nullable FK → business_type_module_prices.id, set null on delete |
| selected_by_user_id | nullable FK → users.id, set null on delete |
| reference | varchar(64), unique |
| status | varchar(32), default `pending_invoice` |
| amount_minor | unsigned bigint |
| currency | char(3) |
| billing_period | varchar(16), default `monthly` |
| price_snapshot | required JSON |
| selected_at | timestamp, default current timestamp |
| activated_at / current_period_start / current_period_end / next_invoice_at | nullable timestamps |
| cancel_at_period_end | boolean, default false |
| cancellation_requested_at / cancelled_at | nullable timestamps |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Indexes: `(tenant_id, module_id, status)` named `workspace_feature_selections_workspace_module_idx`; `(billing_account_id, status, next_invoice_at)` named `workspace_feature_selections_invoice_due_idx`.

#### `workspace_feature_invoices`
One immutable financial document per workspace billing account and billing period.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| tenant_id | FK → tenants.id, cascade delete |
| billing_account_id | FK → workspace_feature_billing_accounts.id, restrict delete |
| reference | varchar(64), unique |
| invoice_number | varchar(48), unique |
| idempotency_key | varchar(100), unique |
| status | varchar(24), default `draft` |
| currency | char(3) |
| period_start / period_end | timestamps |
| issued_at / due_at / paid_at / voided_at | nullable timestamps |
| subtotal_minor / discount_minor / tax_minor / total_minor / refunded_minor | unsigned bigint, default zero |
| pricing_snapshot / metadata | nullable JSON |
| created_at / updated_at | timestamps |

Unique period: `(billing_account_id, period_start, period_end)` named `workspace_feature_invoice_period_unique`. Due lookup index: `(tenant_id, status, due_at)` named `workspace_feature_invoices_workspace_due_idx`.

#### `workspace_feature_invoice_lines`
Immutable price/name/period snapshot for one selected feature on an invoice.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| tenant_id | FK → tenants.id, cascade delete |
| invoice_id | FK → workspace_feature_invoices.id, cascade delete |
| selection_id | FK → workspace_feature_selections.id, restrict delete |
| module_id | nullable FK → modules.id, set null on delete |
| module_key | varchar(120) |
| module_name | required JSON |
| description | nullable text |
| quantity | unsigned smallint, default 1 |
| unit_amount_minor / amount_minor | unsigned bigint |
| currency | char(3) |
| billing_period | varchar(16) |
| period_start / period_end | timestamps |
| price_snapshot | required JSON |
| created_at / updated_at | timestamps |

Unique line identity: `(invoice_id, selection_id)` named `workspace_feature_invoice_line_selection_unique`. Module lookup index: `(tenant_id, module_key)` named `workspace_feature_invoice_lines_module_idx`.

#### Relationships and invariants

- Tenant has one `featureBillingAccount`, many `featureSelections` and many `featureInvoices`.
- WorkspaceFeatureBillingAccount belongs to Tenant and has many selections/invoices.
- WorkspaceFeatureSelection belongs to a billing account, module, optional global module price, optional industry-specific module price and selecting user; exactly one applicable price source is captured in its immutable `price_snapshot`; it has many invoice lines.
- WorkspaceFeatureInvoice belongs to the billing account, has many invoice lines and has a polymorphic `payments()` relation.
- WorkspaceFeatureInvoiceLine belongs to one invoice and one selection; its module relation may become null if a module row is later removed, while the stored module key/name and price snapshot remain.
- The database enforces one billing account per tenant, unique selection references, unique invoice references/numbers/idempotency keys, one invoice per account/period and one invoice line per selection per invoice.
- A live workspace billing account uses one currency and one billing period across due selections intended for one consolidated invoice. This cross-row invariant is validated in application services.
- Invoice lines snapshot their historical price/name/period; later catalogue price changes do not rewrite an issued invoice.
- Legacy Plan, Subscription and ModulePurchase tables remain; this migration does not drop or repurpose them.

**Deployment status:** this migration and related application source are on GitHub main and CI-verified, but the migration has not been confirmed on production. Apply only after fresh backup, reviewed release diff and explicit release approval. See DOC/17.

## Notifications / audit
Laravel notification records plus Spatie activity log storage.

## Money
Never use floating point for financial values. Example: 299.50 EGP → 29950 minor units.

## Indexing
Indexes are based on real access patterns. Typical patterns:
- tenant_id + status
- tenant_id + date/range
- tenant_id + staff_id + date/range
- tenant_id + customer_id
- tenant_id + service_id
- tenant_id + slug

Validate with EXPLAIN and measured query plans.

## 2026-12-06 modular entitlement schema extension

Migration: `2026_12_06_212442_create_modular_entitlement_tables`.

### `modules` extension
- `pricing_mode`: varchar(24), not null, default `included_only`.
- `business_type_restricted`: boolean, not null, default false.
- Indexes: `modules_pricing_mode_idx`, `modules_business_type_restricted_idx`.

### `module_prices`
| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| module_id | FK → modules.id, cascade delete |
| currency | char(3) |
| billing_period | varchar(16) |
| amount_minor | unsigned bigint |
| is_active | boolean, default true |
| starts_at | timestamp, default current timestamp |
| ends_at | nullable timestamp |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Lookup index: `(module_id, currency, billing_period, is_active, starts_at)` named `module_prices_lookup_idx`. There is no unique constraint for an effective price; the application must enforce deterministic price selection and prevent ambiguous overlapping active prices.

### `module_business_types`
| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| module_id | FK → modules.id, cascade delete |
| business_type_id | FK → business_types.id, cascade delete |
| created_at / updated_at | timestamps |

Unique pair: `(module_id, business_type_id)` named `module_business_types_unique`. Index: `module_business_types_type_idx` on `business_type_id`.

### `tenant_module_entitlements`
| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| tenant_id | FK → tenants.id, cascade delete |
| module_id | FK → modules.id, cascade delete |
| source | varchar(24) |
| status | varchar(24), default `active` |
| starts_at | timestamp, default current timestamp |
| ends_at | nullable timestamp |
| amount_minor | nullable unsigned bigint |
| currency | nullable char(3) |
| billing_period | nullable varchar(16) |
| price_snapshot | nullable JSON |
| reference | varchar(100), required |
| created_by_user_id | nullable FK → users.id, null on delete |
| revoked_by_user_id | nullable FK → users.id, null on delete |
| reason | nullable text |
| revoked_at | nullable timestamp |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Unique identity: `(tenant_id, module_id, source, reference)` named `tenant_module_entitlements_reference_unique`. Access index: `tenant_module_entitlements_access_idx` on tenant/module/status/start/end. Source index: `tenant_module_entitlements_source_idx` on tenant/source/status.

### Relationships and invariants
- Module has many prices and entitlements, and belongs to many business types through `module_business_types`.
- TenantModuleEntitlement belongs to one tenant and one module; optional user relations identify the grantor/revoker.
- TenantModuleEntitlement uses tenant ownership scoping. Service writes establish the matching current-tenant context.
- The runtime access check still requires the corresponding `tenant_modules.enabled = true` row.
- The migration defaults all prior modules to `included_only`; it does not seed prices or business-type restrictions.
- `source`, `status` and `billing_period` are strings at the database layer; enum/period validation belongs in application code.
- A `paid_addon` source value is supported by the model/service access vocabulary, but payment creation and webhook activation are not yet integrated.

See DOC/23 for entitlement decision order, seed defaults, and commercial lifecycle requirements.

## 2026-12-09 immutable commercial catalog version foundation

Migration: `2026_12_09_000002_create_commercial_catalog_versions`.

The `commercial_catalog_versions` table stores one versioned JSON snapshot per industry/version, a SHA-256 checksum, lifecycle status, optional source version, change/validation summaries and maker/checker/publisher user references with timestamps. The `CommercialCatalogVersion` model exposes these relations and prevents snapshot/checksum mutation after a record reaches Published status. Status values are Draft, Validated, Pending Approval, Approved, Published, Superseded and Rejected.

This industry-scoped persistence is backed by `CommercialCatalogVersionService`: source-linked Draft capture, immutable source checksums, provenance validation, read-only renewal impact replay and independent Maker–Checker approval are implemented and CI-verified. Controlled industry publication is also implemented: after approval and a separate publisher, it rechecks source and financial impact under locks, projects base prices, module availability, industry module prices and group-price rules in one transaction, records an immutable publication event and supersedes the prior Published version. Industry rollback-as-new-version and production verification remain open.

## 2026-12-09 industry commercial catalog publication history

Migration: `2026_12_09_000005_add_commercial_catalog_publication_history`.

This migration adds immutable-source fields `source_snapshot` and `source_checksum` to `commercial_catalog_versions`, and creates `commercial_catalog_publication_events`. The event table records the business type, unique published version, prior Published version, publisher, event type, approved-candidate checksum, published-snapshot checksum, source checksum, reason and occurrence timestamp. Version/event deletion is restricted at the persistence/model boundary; the model allows only the reviewed Published → Superseded lifecycle transition after a later publication.

`CommercialCatalogVersionService::bootstrapPublishedBaseline` records the initial current live state as a Published baseline without changing any live pricing rows. `publishApproved` is the controlled industry publisher. It locks the business type, global module catalogue/read-only global prices and the four industry pricing tables; revalidates approval evidence, candidate/source checksums and source alignment; reruns the financial renewal-impact replay; then projects mandatory base prices, industry module availability, industry module prices and configuration/group price rules in one DB transaction. The previous Published version becomes Superseded and a publication event is appended.

Automated coverage verifies the baseline is attested without changing live prices, all four industry sections publish atomically, the prior version is superseded, the event checksums and identities match, and live source drift/self-publication are rejected. CI run 3639 passed these tests. Industry rollback-as-new-version is not implemented yet. Production application of migrations 000002/000005 and live schema alignment have not been verified.

## 2026-12-09 platform-wide global module pricing governance

Migration: `2026_12_09_000003_create_global_module_pricing_versions`.

The `global_module_pricing_versions` table stores a platform-wide sequential version with a detached candidate snapshot, an immutable `source_snapshot`, source/candidate SHA-256 checksums, validation report, lifecycle status and maker/checker identity/timestamps. The source snapshot captures the complete global `modules` plus global `module_prices` rows; industry-specific override prices and industry group rules remain in the separate `commercial_catalog_versions` aggregate.

`GlobalModulePricingVersionService` supports baseline capture, Draft-only pricing-mode edits, global price add/effective-dated replace/reasoned deactivate, complete-catalog validation, immutable source price-history checks, effective-window and overlap checks, and independent reviewer preview/approve/reject. The source baseline is immutable from capture. Module identity, activation and industry restriction metadata cannot be changed through a price proposal. Historical global price IDs, currency, billing period, amount and start date are immutable; a replacement retains the old row and adds a new effective-dated row. A candidate cannot introduce forged references to unrelated live price IDs.

The Global Pricing Governance screen is protected by `modules.manage`, records audit events, and has a separate Maker–Checker boundary. Draft/validation/review cannot write live prices. The controlled publisher accepts only an independently Approved candidate, rechecks the live source checksum, latest published version, validation checksum, reviewer decision checksum and impact-preview fingerprint, then projects pricing modes and global `module_prices` rows inside one transaction. It stores the pre-projection approved checksum and final published snapshot checksum in an append-only publication event, and moves the prior Published version to Superseded without editing its snapshot or event.

Rollback selects a previously published/superseded version with matching publication evidence, captures a new Draft, deactivates current rows in that Draft only and restores the target pricing policy with new effective-dated price rows. The new Draft must pass the full validation and independent Maker–Checker workflow before publication; historical rows are never reactivated. Model-level lifecycle transitions prevent direct status jumps, and Published/Superseded records and publication events are immutable except for the Published-to-Superseded transition.

This publisher applies only to platform-wide global module pricing (`modules.pricing_mode` and global `module_prices`). Industry-scoped `commercial_catalog_versions` has its own separate atomic publisher and publication-event table; industry rollback-as-new-version remains unimplemented. Production migration verification and deployment for both publishers are outstanding. Do not infer live activation or production deployment from CI alone.

## 2026-12-09 global module pricing publication history

Migration: `2026_12_09_000004_add_global_module_pricing_publication_history`.

This migration adds `published_by_user_id` and `published_at` to `global_module_pricing_versions`, and creates `global_module_pricing_publication_events`. A publication event records one unique published version, its previous published version, publisher, event type (`publish` or `rollback`), approved candidate checksum, final published snapshot checksum, source checksum, reason and occurrence timestamp. The version FK is restrictive on delete; the event model is append-only.

Global publication and rollback source implementation is CI-verified by run 3639. It has not been verified as applied to Hostinger production. The industry-scoped publisher is implemented separately and is recorded only in `commercial_catalog_publication_events`; it is not covered by this global publication event table.

## 2026-12-08 industry-based commercial catalog schema extension

Migrations:
- \`2026_12_08_190000_create_industry_commercial_pricing_tables\`
- \`2026_12_08_200000_add_industry_module_price_to_workspace_feature_selections\`

### \`business_type_prices\`

Versioned mandatory base subscription price for one business industry.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| business_type_id | FK → business_types.id, cascade delete |
| currency | char(3) |
| billing_period | varchar(16) |
| amount_minor | unsigned bigint |
| is_complimentary | boolean, default false |
| reason | nullable text; required by application validation for a zero-price complimentary record |
| application_scope | varchar(24), default \`both\`; supported values: \`both\`, \`new_workspaces\`, \`renewals\` |
| is_active | boolean, default true |
| starts_at / ends_at | effective window; ends_at nullable |
| created_by_user_id | nullable FK → users.id, null on delete |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Lookup index: \`business_type_prices_lookup_idx\` on business type, currency, period, active state and start date. The application rejects overlapping effective windows for the same industry/currency/period/scope; missing prices never imply complimentary pricing.

### \`business_type_module_rules\`

One commercial classification per industry/module.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| business_type_id | FK → business_types.id, cascade delete |
| module_id | FK → modules.id, cascade delete |
| availability | varchar(24): \`included\`, \`optional_paid\`, \`optional_free\`, \`admin_only\`, \`unavailable\` |
| display_order | unsigned smallint, default 0 |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Unique pair: \`(business_type_id, module_id)\` named \`business_type_module_rules_unique\`. Catalog index: \`business_type_module_rules_catalog_idx\` on business type, availability and display order. Core modules are enforced as Included by the runtime entitlement service.

### \`business_type_module_prices\`

Versioned optional paid price override for a module inside one industry.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| business_type_id | FK → business_types.id, cascade delete |
| module_id | FK → modules.id, cascade delete |
| currency | char(3) |
| billing_period | varchar(16) |
| amount_minor | unsigned bigint |
| application_scope | varchar(24), default \`both\` |
| is_active | boolean, default true |
| starts_at / ends_at | effective window; ends_at nullable |
| created_by_user_id | nullable FK → users.id, null on delete |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Lookup index: \`business_type_module_prices_lookup_idx\` on industry/module/currency/period/active/start date. When an effective industry override matches a currency and billing period, it takes precedence over the global \`module_prices\` row. Global pricing is the fallback only for combinations without an effective industry override.

### \`business_type_price_rules\`

One deterministic final-price or discount rule for an industry and module configuration.

| Column | Definition |
|---|---|
| id | unsigned bigint primary key |
| business_type_id | FK → business_types.id, cascade delete |
| name | varchar(160) |
| configuration_key | varchar(64); exact SHA-256 module configuration or \`*\` for industry default |
| module_keys | nullable JSON list |
| rule_type | varchar(24): \`fixed_final_price\`, \`fixed_discount\`, \`percentage_discount\` |
| value_minor | nullable unsigned bigint |
| percentage_basis_points | nullable unsigned smallint |
| currency | char(3) |
| billing_period | varchar(16) |
| application_scope | varchar(24), default \`both\` |
| priority | unsigned smallint, default 100 |
| is_active | boolean, default true |
| starts_at / ends_at | effective window; ends_at nullable |
| created_by_user_id | nullable FK → users.id, null on delete |
| metadata | nullable JSON |
| created_at / updated_at | timestamps |

Indexes: \`business_type_price_rules_lookup_idx\` for effective rule lookup and \`business_type_price_rules_match_idx\` for exact configuration/priority resolution. Application validation prevents overlapping equal-priority rules for the same scope. The pricing engine selects one exact-configuration rule before a wildcard industry rule and does not stack discounts.

### \`workspace_feature_selections\` pricing-source extension

The nullable \`business_type_module_price_id\` foreign key references \`business_type_module_prices.id\` and uses \`ON DELETE SET NULL\`. For every new selection, the application stores either:
- \`module_price_id\` when the global default price is selected; or
- \`business_type_module_price_id\` when an industry override is selected.

The immutable \`price_snapshot.price.source\` is \`global_default\` or \`industry_override\`. The invoice line preserves the original selection snapshot, so future catalog changes do not rewrite the invoiced amount or its price source.

### Relationships and invariants

- BusinessType has many base prices, module rules, module-price overrides and group-price rules.
- BusinessTypeModuleRule uniquely classifies one module inside one business type.
- BusinessTypeModulePrice belongs to one business type and one module.
- BusinessTypePriceRule belongs to one business type and matches either an exact module configuration hash or the industry wildcard.
- WorkspaceFeatureSelection may reference a global price or industry override; the source and amount are retained in its price snapshot.
- The server-side \`WorkspaceConfigurationPricingService\` is the source of truth for base/add-on/regular/final totals, discounts and customer savings.
- Catalog writes are permission-protected, effective-dated and audited. Historical price rows are deactivated rather than deleted.
- The 2026-12-08 industry-base extension adds mandatory base invoice lines, base subscription status/snapshot fields and invoice price adjustments. The base-only invoice, verified settlement/access lifecycle, complimentary renewal boundaries and overdue/refund handling are implemented in source and covered by focused tests. Production migration application, live pricing configuration, Kashier E2E, scheduler execution and dunning/partial-refund policy remain separate release requirements.

**Deployment status:** these migrations and models are present on GitHub main and covered by CI. They have not been verified as applied in production. Apply only through the reviewed release process, with a fresh verified database backup and explicit release approval. See DOC/17.



### Commercial catalog version capture

**Historical ERD checkpoint — 2026-12-09:** The original final sentence ("Publication and rollback are not yet wired") records the state at that date only. On the current release candidate, platform-wide global module pricing and industry-scoped catalogs have controlled atomic publication, append-only publication events and rollback-as-new-version. Industry rollback captures a new reviewed Draft with new effective-dated rows and never reactivates historical prices. The code is CI-verified on revision `949d0076658908c868716ce7ce7282a4c0a8644a` (run 48680274707: 860 passed, 1 skipped, 5,442 assertions); this is source evidence only, not proof of Hostinger deployment or migrations.

`commercial_catalog_versions` stores versioned industry-scoped detached snapshots. `CommercialCatalogVersionService` captures industry base prices, module rules, industry overrides, group-price rules and a read-only copy of the global module catalog into a canonical SHA-256 checked draft. Capture allocates sequential versions under a business-type row lock. Validation, read-only renewal impact replay and independent Maker–Checker approval are implemented. The embedded global module/pricing snapshot is read-only in industry candidates; global changes use `global_module_pricing_versions`. Controlled publication and rollback-as-new-version are implemented in source and CI-verified; production application remains unverified.


### Commercial catalog validation

The version service verifies the canonical SHA-256 checksum, snapshot schema and industry ownership, then validates billing periods, currency formats, base/add-on price amounts, complimentary base-price reasons, effective-date overlap including intersecting `both` scopes, module availability rules, group-price rule values and global module price structure. Structured validation reports are stored on the version. A valid draft becomes `validated`; an invalid one remains `draft`. This is not publication.


### Commercial catalog impact preview

The version service can replay candidate renewal quotes for individual eligible workspaces through the snapshot-isolated pricing engine, report currency-separated before/after/delta amounts, exclusion reason codes and bounded samples, and prove no mutation of billing accounts, selections or issued invoices. A separate exposure inventory remains available for reviewer context. This is read-only; it does not activate pricing.
