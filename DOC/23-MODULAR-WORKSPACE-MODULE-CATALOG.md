# BookResa — Modular Workspace Entitlements & Master Module Catalog

## Latest source and production status — 2026-12-12

The release `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` is deployed to Hostinger. The nine applied migrations include the business-type base-price/module-price associations, trial-access rules, commercial catalog version/publication history and global module-pricing version/publication history. Full migration names are recorded in DOC/33.

The production schema contains these structures, but deployment did not approve or populate a live price book and did not execute a real invoice, payment or add-on purchase. The 2026-12-08 audit found the workspace feature-billing tables empty; no post-release successful paid customer journey is claimed. Keep every module/vertical label aligned with a working end-to-end business workflow, not merely a seeded registry key or permission.


**Document status:** Product and technical reference  
**Current application source baseline:** `56fa58d6b167093287971bd9778c6a677f0b8649`  
**Source CI:** [run 49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591) — 861 passed, 1 skipped, 5,398 assertions; PHPStan, syntax, changed-file Pint, npm audit and Vite build passed.  
**Latest verified production checkout:** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; it predates the 18-industry registry change. Production visibility of all 18 entries is not verified.  
**Production migration note (2026-12-12):** nine pending migrations completed on Hostinger; migration-history rows are 101. Industry pricing and catalog/global-pricing publication-history schema is present. This confirms schema deployment, not live price approval, catalog publication, paid checkout or real provider settlement. See DOC/33.
**Last reviewed:** 2026-12-12

This document is the canonical reference for the modular workspace entitlement foundation, the current module registry, and the proposed module catalog for BookResa's eighteen business types registered in source.

It deliberately separates:
- **Implemented:** present in reviewed application code and, where stated, verified in production.
- **Registered:** a module key currently created by the database seeder.
- **Proposed:** a product capability recommended for the roadmap, but not yet a registered module or sellable add-on.
- **Not integrated:** schema/service foundation exists, but a required user interface, payment workflow, or lifecycle process is missing.

A proposed capability must never be described as an existing or purchasable feature.

## Commercial model relationship — updated 2026-12-08

The 2026-12-07 feature-only customer billing design below is retained as an implementation/foundation snapshot. It is **not** the final customer-facing commercial model. The approved industry-based model in DOC/30 supersedes it.

The target customer model is:

- Every workspace has a mandatory base subscription price determined by its selected active business industry.
- The Super Admin configures the essential modules included in each industry's base price, the optional modules available there, and modules that are unavailable.
- An optional module may be included in one industry and paid in another.
- The Super Admin can configure global/default module prices, industry-specific module price overrides and an exact group final-price/discount rule for an industry/module combination.
- The customer selects eligible add-ons. The regular total is the mandatory industry base price plus the selected paid add-ons.
- The Super Admin may override the whole group to a fixed final selling price or configure an approved fixed/percentage discount. The customer sees the reference total, genuine saving and actual final amount.
- The target invoice combines the industry base subscription, selected paid add-ons and the group discount/final-price adjustment.
- The existing 14-day onboarding trial remains. After the trial, the mandatory base price is due even if no add-ons are selected, unless an explicit complimentary/admin exception applies.
- Traditional fixed customer-facing package/plan selection remains out of scope.

### Reuse versus required extension

The module registry, pricing modes, module prices, business-type eligibility mapping, tenant entitlements, workspace feature selections and consolidated invoice services are reusable foundations. The current feature invoice path was designed around paid feature selections and does not by itself prove that the mandatory industry base subscription, group price override or unified invoice are complete.

The target needs verified industry-specific inclusion rules and base-price configuration, per-industry module price overrides, group pricing rules, a single server-side pricing engine, and invoice snapshots that include the base subscription and group discount. DOC/30 is the source of truth for the target behavior and acceptance criteria.

## 1. Historical entitlement and standalone purchase release status

The December 6–7, 2026 delivery has three distinct checkpoints:

**Production entitlement foundation**
- Pricing-mode and business-type restriction columns, module price records, module/business-type mappings and tenant entitlement records are implemented.
- `ModuleEntitlementService` evaluates access, activates free-catalog entitlements, and grants/revokes administrative access.
- Migration `2026_12_06_212442_create_modular_entitlement_tables` was applied to production in batch 12.
- Migration `2026_12_07_000001_create_module_purchases_table` was applied to production in batch 13 after a fresh external backup was verified. The `module_purchases` table and all 18 columns were confirmed.
- Production checkout is `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (a documentation-only descendant of application-code baseline `d0d7ebcf7ba46f00c3cc916192db48c00c910618`); the working tree is clean.

**Super Admin catalog implementation — deployed source**
- The global module catalog at `/admin/modules` edits localized module names/descriptions, global availability, pricing mode, business-type restriction and supported business-type mappings.
- Optional-module price versions can be added and deactivated. The screen preserves price history and shows effective/scheduled/inactive states.
- Paid mode is available only after at least one effective price exists. Catalog settings that would affect a module with a pending purchase are blocked until that checkout resolves.
- Catalog and price changes are audit logged.

**Legacy standalone ModulePurchase flow — retained for existing records only**
- The ModulePurchase model, table, immutable purchase snapshots and existing payment reconciliation are retained for records and checkouts that were created before the feature-billing change.
- The customer-facing standalone purchase route no longer starts a new ModulePurchase or Payment. It redirects to the Feature Catalog.
- Kashier webhook and signed-return reconciliation still recognizes a legacy ModulePurchase payable so an already-started payment can be settled against its original historical record.
- Do not use ModulePurchase as the new customer selection or renewal path. New paid feature periods are represented by WorkspaceFeatureSelection and WorkspaceFeatureInvoice.

**Current release gates**
- The feature-billing source and its automated tests are implemented on main. CI verifies 702 tests passed, 1 skipped and 4,019 assertions on commit 4d59fe85dd0840e0473462cdc2bc0fa3235255f.
- Production read-only verification on 2026-12-08 confirmed the workspace feature-billing tables exist and all current migration files are recorded as Ran; the billing tables were empty. This is schema verification only, not live invoice/checkout E2E or commercial approval.
- Real Kashier sandbox evidence for invoice success, decline, timeout, duplicate webhook, late settlement, refund and reversal is still required.
- Tax calculation, legal invoice numbering/PDF policy, grace/dunning and partial-refund accounting need explicit product/legal/finance decisions before live commercial release.
- Cross-workspace entitlement, invoice-line, workspace-selection and all-payment-attempt traceability is implemented in main and CI-verified; it is still part of the unreleased application source. Add-on financial reporting and live operational scheduler verification remain release tasks.

## 2. Supported business types

The current `BusinessTypeSeeder` registers eighteen types in source. The six additional types are enabled for the shared appointment/service-booking baseline only; their specialist workflows are not implied by registration. The seeder's new records default to active, while existing Super Admin deactivation choices are preserved. This is not proof that all 18 records exist or are active in production:

| Business type key | Display name |
|---|---|
| `clinic` | Clinic |
| `dental-clinic` | Dental Clinic |
| `beauty-salon` | Beauty Salon |
| `barber` | Barber |
| `gym` | Gym |
| `fitness-studio` | Fitness Studio |
| `training-center` | Training Center |
| `tutor` | Tutor |
| `consultant` | Consultant |
| `photography` | Photography |
| `repair-service` | Repair Service |
| `agency` | Agency |
| `physiotherapy-center` | Physiotherapy Center |
| `veterinary-clinic` | Veterinary Clinic |
| `spa-wellness` | Spa & Wellness |
| `nutrition-dietetics` | Nutrition & Dietetics |
| `automotive-service` | Automotive Service |
| `home-services` | Home Services |

### Current onboarding defaults

The current seeder assigns the same `default_modules` array to every business type:

`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`.

The six additional service categories intentionally reuse this shared scheduling baseline. This makes them selectable for basic service/appointment booking; it does **not** make BookResa a medical-record system, veterinary practice suite, vehicle work-order system or field-service dispatch platform. Specialist capabilities remain proposals until separately implemented, mapped, permissioned and tested. The seeder also preserves a Super Admin's explicit `is_active = false` decision when it is rerun; new categories are created active, while existing activation state is not overwritten.

These are six platform core modules. The seeder does **not** currently configure a different default module set per business type and does **not** populate `module_business_types`. The new eligibility schema provides a capability for future restrictions; it does not mean clinic-only or salon-only restrictions have already been configured.

## 3. Current registered module keys

The current `ModuleSeeder` registers ten module keys:

| Module key | Core? | Current registry status | Notes |
|---|---:|---|---|
| `appointments` | Yes | Registered | Core appointment/booking workflow |
| `calendar` | Yes | Registered | Core calendar |
| `customers` | Yes | Registered | Core customer profiles |
| `services` | Yes | Registered | Core service catalog |
| `staff` | Yes | Registered | Core staff records |
| `notifications` | Yes | Registered | Core notifications |
| `payments` | No | Registered | Optional feature; access is controlled by the configured Feature Catalog entitlement |
| `invoices` | No | Registered | Optional feature; registration alone is not proof of a complete accounting workflow |
| `inventory` | No | Registered | Optional feature; registration alone is not proof of a complete inventory workflow |
| `branches` | No | Registered | Optional feature; registration alone is not proof of a complete multi-branch workflow |

The seeder currently marks all ten globally active. The six core entries are protected from global deactivation by the existing Super Admin controller.

Reports, WhatsApp inbox permissions/integration, and AI/assistant capabilities may exist elsewhere in the application, but they are not part of this ten-key module registry at this code baseline. Do not assume they can be purchased through module entitlements. The registered `inventory` and `branches` keys are catalog/entitlement entries; their presence in the registry is not proof that full inventory or multi-branch workflows are implemented.

## 4. Entitlement vocabulary and rules

### 4.1 Pricing modes

The `ModulePricingMode` enum defines:

| Stored value | Meaning | Access rule |
|---|---|---|
| `included_only` | Legacy plan-snapshot compatibility | Used to preserve existing subscription-included access; it is not the new customer-facing way to buy/select features |
| `free` | Available from the free module catalog | Requires an active `free_catalog` entitlement |
| `paid` | Commercial add-on | Requires an active `paid_addon` entitlement |
| `admin_only` | Not self-service | Denied unless an eligible administrative grant exists |

The migration defaults every existing module to `included_only`. No existing optional module is automatically converted to paid by this release.

An active `admin_grant` entitlement is checked before the pricing-mode switch. It can therefore grant access regardless of the module's catalog mode, provided the module is globally active and the tenant is eligible.

### 4.2 Entitlement sources

| Stored value | Meaning | Current service operation |
|---|---|---|
| `free_catalog` | Workspace activated a free catalog item | `activateFreeCatalog()` |
| `admin_grant` | Platform operator grants workspace access | `grantAdminAccess()` |
| `paid_addon` | Paid feature access fulfilled from a verified consolidated invoice, or retained from a legacy purchase | `SyncWorkspaceFeatureInvoicePaymentStatus` fulfills invoice lines idempotently; `SyncModulePurchasePaymentStatus` remains for historical ModulePurchase payments |

### 4.3 Entitlement statuses

The enum defines `pending`, `active`, `suspended`, `revoked`, and `expired`.

Access checks accept only a record that is Active, has reached `starts_at`, has not reached `ends_at`, and has no `revoked_at`. Free/Admin grants and verified Paid Add-ons create Active entitlements; revocation is audited. The `modules:expire-entitlements` command transitions due Active records to `expired` hourly. Suspension/reactivation and automatic recurring-renewal lifecycles are not implemented.

### 4.4 Effective access decision

For a non-core optional module, the implemented access evaluation is:

1. The module must exist and be globally active.
2. If business-type restriction is enabled, the tenant must have a business type associated through `module_business_types`.
3. The tenant's `tenant_modules.enabled` flag must be true.
4. An active administrative grant allows access.
5. Otherwise, pricing mode is evaluated:
   - Included Only: legacy subscription snapshot and fallback behavior only;
   - Free: active `free_catalog` entitlement;
   - Paid: active `paid_addon` entitlement;
   - Admin Only: denied without an administrative grant.

Core-module subscription/demo behavior remains governed by the existing `TenantModuleAccess` rules. The entitlement service is used for non-core optional modules.

**Important:** an entitlement record by itself does not bypass the enabled state in `tenant_modules`. The free activation and administrative-grant service methods also enable the tenant-module row.

## 5. Database model introduced by the entitlement migration

The complete column list and keys are in DOC/03. The operational shape is:

### `modules` additions
- `pricing_mode VARCHAR(24) NOT NULL DEFAULT 'included_only'`
- `business_type_restricted BOOLEAN NOT NULL DEFAULT false`
- indexes on pricing mode and restriction flag.

### `module_prices`
- `id`, `module_id`, `currency CHAR(3)`, `billing_period VARCHAR(16)`, `amount_minor UNSIGNED BIGINT`;
- `is_active`, `starts_at` (default current timestamp), nullable `ends_at`;
- nullable JSON `metadata`, timestamps;
- module foreign key cascades on module deletion;
- lookup index across module, currency, period, active state and start time.

Amounts are stored in minor units. The application must validate currency and period values and choose exactly one effective price deterministically. The database table does not enforce a unique active price for a module/currency/period.

### `module_business_types`
- `id`, `module_id`, `business_type_id`, timestamps;
- both foreign keys cascade on deletion;
- unique pair `(module_id, business_type_id)`;
- index on `business_type_id`.

### `tenant_module_entitlements`
- `id`, `tenant_id`, `module_id`, `source`, `status`;
- `starts_at`, nullable `ends_at`;
- nullable `amount_minor`, `currency`, `billing_period`, JSON `price_snapshot`;
- required `reference VARCHAR(100)`;
- nullable grantor/revoker user references, `reason`, `revoked_at`, JSON `metadata`, timestamps;
- tenant/module foreign keys cascade; user foreign keys become null on user deletion;
- unique identity: `(tenant_id, module_id, source, reference)`;
- access and source indexes.

## 6. Proposed shared module catalog

Entries below are product proposals, not registered keys unless explicitly identified in Section 3. They should be built as reusable capabilities, not as separate applications.

| Proposed module/capability | Primary value | Suggested target activities |
|---|---|---|
| Point of Sale (POS) | Walk-in sales, checkout and receipts | Salons, barbers, gyms, repair and retail-enabled businesses |
| Packages & Sessions | Prepaid service/session bundles and redemption | Salons, barbers, tutors, consultants and selected clinics |
| Memberships & Renewals | Recurring member access and renewal tracking | Gyms, studios, barbers and salons |
| Staff Commissions | Transparent staff/provider commission ledger | Clinics, salons, barbers, gyms and service teams |
| Waiting List & Queue | Capacity management and cancellation backfill | Clinics, salons, barbers and studios |
| CRM & Lead Pipeline | Lead capture and customer follow-up | Consultants, agencies, photography and training |
| Digital Forms | Intake, consent and custom data collection | Clinics, dental, training, repair and consultants |
| Resource Booking | Rooms, chairs, equipment and shared assets | Clinics, salons, studios, training and photography |
| Loyalty & Rewards | Visits, points and repeat-customer incentives | Salons, barbers, gyms and retail-enabled businesses |
| Advanced Reports | Revenue, utilization, retention and staff performance | All activities |
| WhatsApp Automation | Verified reminders, confirmations and follow-up workflows | All activities, subject to consent and provider approval |
| AI Receptionist | Natural-language availability, booking and FAQs | Appointment-led activities after assistant/channel safeguards |

Existing `payments`, `invoices`, `inventory`, and `branches` should be enhanced and commercialized through the entitlement layer rather than duplicated under new keys. The current Payments scope does not include online deposits; see DOC/06.

## 7. Proposed vertical catalogs by business type

All capabilities in this section are **proposed until separately implemented, registered, mapped, tested and documented**. Suggested keys are naming proposals, not current database records.

| Business type | Suggested vertical modules |
|---|---|
| Clinic (`clinic`) | `clinic.patient_records` (patient profile/history), `clinic.visit_notes`, `clinic.treatment_plans`, `clinic.follow_ups`, `clinic.medical_forms`, `clinic.provider_commissions` |
| Dental Clinic (`dental-clinic`) | `dental.patient_records`, `dental.chart` (tooth-level chart), `dental.procedures`, `dental.treatment_plans`, `dental.imaging`, `dental.cost_estimates` |
| Beauty Salon (`beauty-salon`) | `salon.packages`, `salon.staff_commissions`, `salon.retail_sales`, `salon.resource_booking` (chairs/rooms), `salon.client_preferences` |
| Barber (`barber`) | `barber.walk_in_queue`, `barber.chair_management`, `barber.memberships`, `barber.staff_commissions`, `barber.retail_sales` |
| Gym (`gym`) | `gym.memberships`, `gym.renewals_freezes`, `gym.attendance_checkin`, `gym.personal_training`, `gym.trainer_management` |
| Fitness Studio (`fitness-studio`) | `fitness.class_scheduling`, `fitness.class_capacity`, `fitness.class_passes`, `fitness.instructor_management`, `fitness.attendance_waitlist` |
| Training Center (`training-center`) | `training.courses`, `training.cohorts`, `training.enrollment`, `training.attendance`, `training.assessments`, `training.certificates`, `training.classrooms` |
| Tutor (`tutor`) | `tutor.student_profiles`, `tutor.guardians`, `tutor.recurring_lessons`, `tutor.lesson_packages`, `tutor.progress`, `tutor.homework`, `tutor.online_sessions` |
| Consultant (`consultant`) | `consulting.client_cases`, `consulting.proposals_contracts`, `consulting.projects_tasks`, `consulting.billable_time`, `consulting.documents`, `consulting.deliverables` |
| Photography (`photography`) | `photography.shoot_projects`, `photography.packages`, `photography.equipment_booking`, `photography.contracts_deposits`, `photography.client_galleries`, `photography.delivery` |
| Repair Service (`repair-service`) | `repair.service_tickets`, `repair.work_orders`, `repair.device_records`, `repair.diagnostics_estimates`, `repair.parts_inventory`, `repair.technician_assignment`, `repair.warranties` |
| Agency (`agency`) | `agency.lead_crm`, `agency.sales_pipeline`, `agency.projects_tasks`, `agency.time_tracking`, `agency.retainers`, `agency.client_approvals_deliverables` |
| Physiotherapy Center (`physiotherapy-center`) | `physio.patient_profiles`, `physio.treatment_plans`, `physio.session_packages`, `physio.progress_notes`, `physio.room_resources` |
| Veterinary Clinic (`veterinary-clinic`) | `veterinary.pet_profiles`, `veterinary.owner_records`, `veterinary.vaccinations`, `veterinary.treatment_history`, `veterinary.follow_ups` |
| Spa & Wellness (`spa-wellness`) | `spa.room_resources`, `spa.packages`, `spa.memberships`, `spa.therapist_commissions`, `spa.client_preferences` |
| Nutrition & Dietetics (`nutrition-dietetics`) | `nutrition.client_intake`, `nutrition.measurements`, `nutrition.meal_plans`, `nutrition.progress_reviews`, `nutrition.follow_ups` |
| Automotive Service (`automotive-service`) | `auto.vehicle_profiles`, `auto.work_orders`, `auto.inspections_estimates`, `auto.parts_inventory`, `auto.technician_assignment` |
| Home Services (`home-services`) | `home.service_areas`, `home.job_dispatch`, `home.field_staff`, `home.travel_windows`, `home.job_checklists` |

### Vertical product safeguards

- Medical, dental, physiotherapy, veterinary and nutrition records require a dedicated privacy/security design, field-level authorization, audit trails, retention policy, secure attachments and jurisdiction-specific legal review before production use.
- Training/tutor student records must account for guardian access and minors where applicable.
- Memberships, prepaid packages and credits need explicit expiry, refund, transfer and redemption rules.
- Staff commission is a business-to-staff calculation and is distinct from BookResa's platform booking commission.
- Inventory must share one consistent stock ledger across POS, repair parts and retail sales; avoid separate conflicting stock systems.
- Resource booking must prevent overlapping reservations under concurrency, just like appointment slots.
- WhatsApp/AI automation must respect customer consent, provider policies, opt-out, delivery failures and human handoff.

## 7A. Industry capability fit and vertical workflow gaps

The 18 business types share the same six onboarding defaults. The exact specialist workflow gaps and phased implementation plan are maintained in [DOC/36 — Industry Capability Coverage & Module Roadmap](36-INDUSTRY-CAPABILITY-COVERAGE-AND-MODULE-ROADMAP.md). Treat the vertical module table in Section 7 as proposals only. Do not infer specialist readiness from industry registration, a generic customer/staff record, a module key or a permission.

## 8. Feature Catalog pricing policy

The four pricing modes remain in the global catalog, but the new customer-facing purchase model is selection-based rather than package-based.

- **Core:** the six registered core modules are included in the workspace base capability and are not purchased individually.
- **Free:** eligible Free Catalog features can be activated without a payment. Activation must be idempotent and audited.
- **Paid:** a Workspace Owner selects a feature and an effective price. The amount, currency, billing cycle, module identity and exact price are snapshotted into the selection.
- **Admin Only:** the feature is not self-service; a Super Admin can grant it to a specific workspace without adding it to the paid invoice.
- **Included Only:** retain for historical subscription snapshots and legacy entitlement compatibility. Do not use it as the new package/plan sales workflow.

A single workspace billing account enforces one currency and one billing period across its live paid selections. This makes the consolidated invoice deterministic and prevents combining unlike currencies or billing cycles.

### Invoice and collection rules

- One invoice is generated per workspace billing account and due billing period; invoice number and idempotency key are unique.
- Each invoice line keeps the selection, module key/name, amount, currency, billing period and immutable price snapshot used at issue time.
- The account schedules invoice issuance; it does not automatically charge a saved card. The owner starts a hosted Kashier checkout from the open invoice.
- New price versions affect future selections/renewals only. Issued invoice lines are never recalculated from a mutable catalogue price.
- A selected feature cancellation prevents the next renewal invoice. Access remains valid through its already-paid period.
- A free administrative grant takes precedence over paid access. Existing invoice history is preserved and future renewals are stopped rather than silently deleting a charge or invoice.

No price amounts, taxes or vertical eligibility policies are approved by this document. The Super Admin must explicitly configure the catalogue and business-type eligibility before sales are opened. For Egypt market positioning, research steps and price-test hypotheses, see [DOC/24 — Egypt Commercial Pricing Strategy](24-EGYPT-COMMERCIAL-PRICING-STRATEGY.md). No experimental price anchor in that document is a live catalogue value.

## 9. Required Super Admin and Workspace experiences

### Super Admin module catalog — implemented controls
- Create/edit module identity and localized descriptions.
- Protect core modules from global deactivation and prevent unsafe core-module commercial changes.
- Configure Included Only, Free, Paid and Admin Only modes. Paid mode requires an effective price; checkout and server-verified fulfillment are implemented, but live sales remain gated by sandbox evidence and commercial approval.
- Set supported business types and whether restriction applies.
- Manage currency, billing period, amount, start/end window and retained price history.
- See global enabled-workspace counts and audit catalog/price changes.

### Super Admin workspace entitlement grants — implemented scope
- Grant an active optional module to a workspace when the module is globally active and eligible for that business type.
- Require a reason and record the acting administrator; allow optional start and end dates.
- Prevent duplicate currently active grants for the same workspace/module.
- Display the latest 100 Admin Grant records with module, reference, reason, creator, revoker and effective dates.
- Revoke Admin Grant records only, with a required reason, actor, audit log and tenant-scoped ownership check; cross-workspace revocation is rejected.
- Keep access evaluation inside `ModuleEntitlementService`; an admin grant does not bypass global activation or business-type eligibility.
- Routes use the existing `workspaces.modules` platform permission and request throttling.

### Automated entitlement expiry — implemented in source
- `modules:expire-entitlements` runs in each workspace's current-tenant context and finds active records whose non-null `ends_at` has elapsed.
- Each candidate is reloaded under `lockForUpdate`; the command rechecks status and end date before changing it to `expired`.
- Expiry metadata and the `module.entitlement_expired` audit event are recorded. Re-running the command is safe because already-expired records are no longer candidates.
- Laravel schedules the command hourly with overlap protection. Entitlement access is still evaluated against the actual date window and does not wait for the scheduled transition.
- The Super Admin grant history distinguishes Scheduled, Effective, Expired, Revoked and Suspended states.

### Super Admin entitlement lifecycle — ledger implemented; operational controls remain
- [x] Cross-source entitlement history/search across Free Catalog, Admin Grant, Paid Add-on and Trial Add-on, with source/effective-state/module filters, workspace search and pagination.
- [x] Finance-gated traceability from paid entitlements to immutable invoice lines/selections and every tenant-owned provider-payment attempt; legacy ModulePurchase attempts and trial selection/cancellation history remain visible.
- [ ] Suspension/reactivation, grace and failed-renewal operations, add-on revenue reporting, refund/chargeback workflows and financial reconciliation.

### Workspace module catalog — implemented scope
- Show globally active modules eligible for the tenant's business type when a restriction is configured.
- Keep core modules separate from optional modules.
- Display subscription-included modules and active Free Catalog, Admin Grant and Paid Add-on entitlements as selectable module settings with source labels.
- Offer self-service activation for eligible Free catalog modules; server-side service validation is authoritative and activation is audit logged.
- Preserve entitlement access when saving the module enable/disable choices; eligibility and entitlement are checked server-side.

### Workspace Feature Catalog and consolidated billing — implemented in source

- The Workspace page separates Core, Free Catalog, Paid Catalog, Admin Grants, retained legacy access and the interactive Demo catalogue.
- The old bulk module checkbox/update workflow is retired. Its route redirects to Features & Billing without changing stored tenant-module access.
- Free activation is self-service for eligible modules and leaves the feature visible with an Active state.
- Paid selection records a workspace-owned selection and price snapshot. Currency and billing period are validated against the workspace's existing active selections.
- A 14-day trial is preserved. When a paid feature is selected during trial, the account schedules its first invoice after the trial boundary rather than charging during the free trial.
- The invoice generator issues one consolidated invoice for all due paid feature selections in the workspace account. Invoice lines are deterministic and retain the module and price snapshot.
- The scheduled invoice command also marks overdue invoices; cancellation finalization runs separately with overlap protection.
- Open feature invoices are payable from the workspace Feature Billing page through StartWorkspaceFeatureInvoicePayment and the existing PaymentService/Kashier gateway.
- Both HandleKashierWebhook and the signed Kashier return call SyncWorkspaceFeatureInvoicePaymentStatus after server-side verification/reconciliation. Browser status alone never grants access.
- Successful settlement validates invoice totals and line snapshots, then creates paid feature entitlements idempotently. Refunded invoice payments reverse only their own feature entitlements according to the refund status.
- Cancellation at period end is finalized after the current service period. No next invoice is scheduled for that selection.
- Admin Grant operations stop the paid selection's future renewal. An already-issued invoice remains in the ledger; an un-invoiced selection can be cancelled immediately.
- The dedicated Demo workspace uses the curated eight-module allowlist documented in DOC/34: six core modules plus Payments and Inventory. Invoices and Branches are deliberately disabled in the Demo because their complete workspace workflows have not passed acceptance; the public demo role remains read-only.

### Legacy standalone ModulePurchase flow — historical compatibility

- The ModulePurchase table and payable model are retained for historical records and provider payments initiated before the feature-billing change.
- New POST requests to the old standalone module purchase route now redirect to Features & Billing and do not create a ModulePurchase or Payment.
- Existing ModulePurchase webhook/return synchronization remains available so an already-started payment can settle its original payable. It is not the new customer-facing purchase path.

## 10. Consolidated workspace feature invoice lifecycle

Never create or fulfill a new paid feature from a browser redirect or client-supplied amount. A new purchase must be a WorkspaceFeatureSelection; the financial document is a WorkspaceFeatureInvoice and its immutable lines.

### Implemented source workflow

1. Resolve the authenticated Workspace and current-tenant context.
2. Resolve the active, eligible module and effective ModulePrice server-side. The client submits a price ID, not an amount or currency.
3. Create or reuse the single workspace feature-billing account. If the existing onboarding trial is active, retain the 14-day trial end as the first invoice boundary.
4. Persist an individually selected paid feature with a unique reference, amount/currency/billing period and an immutable price snapshot.
5. Generate one idempotent invoice for all due selections in that account and billing period. The database prevents duplicate account/period invoices and duplicate invoice-line selection entries.
6. Start hosted checkout from the existing PaymentService/Kashier integration. The Payment is polymorphically payable by WorkspaceFeatureInvoice and stores the invoice reference, number, amount and currency.
7. Reconcile signed webhook events and the signed browser return against provider merchant, order reference, amount and currency. Both paths invoke invoice-payment synchronization under the owning tenant context.
8. On verified payment, validate that invoice totals equal the immutable invoice-line totals and validate each selection/module/price snapshot before granting access. Duplicate fulfilment is idempotent.
9. Generate the next cycle's invoice only for selections still eligible for renewal. A cancellation scheduled at period end is excluded from the next invoice.
10. Full invoice refunds reverse entitlements tied to that invoice. Partial-refund and chargeback rules still require separate financial policy and tests before commercial release.

### Selection cancellation and Super Admin grant interaction

- A workspace owner can schedule paid-feature cancellation at the end of the current paid period.
- If a feature has no issued invoice and no current paid access, cancellation can take effect immediately.
- If an open invoice or paid period exists, the invoice/period snapshot is preserved and renewal is stopped. Do not delete an invoice or alter a historical invoice line to simulate free access.
- A current Admin Grant supersedes future paid renewals. The grant itself is not billed; access checks preserve grant priority, subject to platform module availability and the tenant access policy.

### Legacy subscription and ModulePurchase records

Plan, Subscription, ModulePurchase and their Payments remain stored for audit and reconciliation. Customer-facing legacy plan purchase, renewal, plan change and cancellation actions redirect to Features & Billing without changing those records. The old standalone ModulePurchase route also redirects; webhook and return processing remains for payments already initiated on that legacy payable.

### Remaining commercial release gates

- Complete real Kashier sandbox evidence for new workspace invoice success, decline, timeout, duplicate events, late settlement, refund and reversal.
- Decide tax calculation, legal invoice fields/numbering/PDF, grace/dunning and partial-refund/chargeback policy.
- Confirm hPanel/Hostinger scheduler execution for invoice issuance and cancellation finalization.
- Apply and verify the new feature-billing migration through the production release checklist after backup and code deployment approval.

## 11. Dependencies and module composition

Dependencies are not currently stored or enforced by the module system. Before adding them, define:
- dependency direction and cycle prevention;
- whether required dependencies are auto-enabled or require explicit purchase;
- behavior when a dependency expires or is revoked;
- whether bundle pricing is separate from individual prices;
- tenant-visible explanations when a module is unavailable.

Prefer shared domain services and a single source of truth for customers, staff, services, payments, stock and resources. Avoid duplicating a domain table per vertical module where a reusable entity plus typed configuration is sufficient.

## 12. Implementation roadmap

| Phase | Deliverables | Status at 2026-12-07 |
|---|---|---|
| 1. Entitlement foundation | Pricing modes, price records, business-type mapping, tenant entitlement records, access service and tests | Implemented and deployed (release `222762a`) |
| 2. Catalog administration | Super Admin pricing/mode/business-type UI, price history, validation and audit | Implemented and deployed; actual commercial catalog policy still needs approval |
| 3. Workspace and per-tenant administration | Business-type eligibility, Free/Paid catalog, active entitlement badges, module settings, Admin Grant/revoke, grant history and scheduled expiry | Core workspace controls are deployed; the cross-workspace entitlement and payment-attempt trace ledger is implemented in main and CI-verified but not yet production-released. Scheduler execution, suspension/reactivation and financial reporting remain open |
| 4. Workspace feature billing | Individual paid selections, one consolidated invoice per workspace/cycle, verified Kashier settlement, idempotent entitlements, renewal and period-end cancellation | Implemented in main and CI-verified (714 passed, 1 skipped, 4,116 assertions); feature-billing migration and application changes are not yet production-released. Sandbox E2E, tax/invoice policy and scheduler verification remain pending |
| 5. Shared commercial modules | POS, packages, memberships, commissions, queue, advanced reports, resources | Product design/backlog |
| 6. Vertical modules | Clinic, dental, salon, barber, gym, studio, training, tutor, consultant, photography, repair and agency capabilities | Product design/backlog |
| 7. Automation/AI packages | WhatsApp workflows, AI receptionist, analytics and usage billing | Product design/backlog; audit existing assistant/inbox capabilities first |

Do not start the vertical modules before the shared entitlement, permission, audit, payment and lifecycle foundations are complete.

## 13. Acceptance criteria before module add-ons are commercially enabled

- Unit/feature tests cover each pricing mode, business-type restriction, tenant-module toggle, active date range, revocation and administrative override.
- A tenant cannot activate or buy a module for another tenant or an unsupported business type.
- A globally disabled module is inaccessible even with an existing entitlement.
- Legacy Included Only access is evaluated from the subscription price snapshot, not mutable current plan data. New paid selections are invoiced through WorkspaceFeatureInvoice.
- Free activation is idempotent and cannot be used for a Paid/Admin Only module.
- Administrative grants require a reason, actor, valid date range and audit record.
- Paid activation requires a verified provider event with exact merchant/order/amount/currency match.
- Duplicate payment/webhook events cannot create duplicate entitlements or extend access twice.
- Price changes do not mutate historical entitlements/purchase snapshots.
- Refund, cancellation, expiry, renewal and dependency behavior are deterministic and tested.
- Workspace UI never exposes another tenant's entitlement or customer-sensitive records.
- Medical/dental modules pass a separate privacy and security review before real clinical data is accepted.

## 14. Source references

- Historical entitlement-foundation baseline (2026-12-07): `d0d7ebcf7ba46f00c3cc916192db48c00c910618` (Super Admin catalog, Workspace Free/Paid catalog, Admin Grant/revoke, scheduled expiry and verified source-level Kashier paid purchase flow; historical CI evidence is retained for provenance, not as the current main baseline).
- Production deployed checkout: `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (application-code baseline `d0d7ebcf7ba46f00c3cc916192db48c00c910618`).
- Production migrations: entitlement foundation batch 12; module purchases batch 13.
- Enums: `app/Domain/Module/Enums/ModulePricingMode.php`, `ModuleEntitlementSource.php`, `ModuleEntitlementStatus.php`.
- Models: `Module.php`, `ModulePrice.php`, `TenantModuleEntitlement.php`.
- Access and writes: `ModuleEntitlementService.php`, `TenantModuleAccess.php`.
- Schema: `database/migrations/2026_12_06_212442_create_modular_entitlement_tables.php`.
- Seeders: `database/seeders/ModuleSeeder.php`, `BusinessTypeSeeder.php`.
- Current catalog controllers: `PlatformGlobalModuleController`, `PlatformModuleController`, `BusinessModuleController`.
- Tests: `ModuleEntitlementModelTest`, `ModuleEntitlementServiceTest`, `ModuleAccessTest`, `PlatformGlobalModuleCatalogTest`.
