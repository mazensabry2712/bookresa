# BookResa — Modular Workspace Entitlements & Master Module Catalog

**Document status:** Product and technical reference  
**Code baseline reviewed:** `1ee8728f8ab468fe7e6164477fb5c10ebbad3a13`  
**Production migrations:** entitlement foundation applied in batch 12; module purchase table applied in batch 13 on 2026-12-07  
**Last reviewed:** 2026-12-07

This document is the canonical reference for the modular workspace entitlement foundation, the current module registry, and the proposed module catalog for BookResa's twelve supported business types.

It deliberately separates:
- **Implemented:** present in reviewed application code and, where stated, verified in production.
- **Registered:** a module key currently created by the database seeder.
- **Proposed:** a product capability recommended for the roadmap, but not yet a registered module or sellable add-on.
- **Not integrated:** schema/service foundation exists, but a required user interface, payment workflow, or lifecycle process is missing.

A proposed capability must never be described as an existing or purchasable feature.

## 1. Executive status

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

**Workspace module catalog and paid add-ons — deployed source**
- The Workspace module page filters catalog items by configured business-type eligibility and supports self-service Free activation.
- Eligible Paid modules show effective prices, currency/term selection, current access state and one-time/no-auto-renew terms.
- Checkout requires an active base subscription and business email, resolves the price on the server and uses the existing PaymentService/Kashier integration.
- A `ModulePurchase` payable stores the fixed amount, currency, term and immutable price snapshot. Session creation happens after the local purchase transaction commits, and failed provider initialization can retry the same local Payment.
- Only a server-verified Kashier webhook, server-verified signed return or platform-side server verification can fulfill a purchase. Merchant, order reference, amount and currency are checked before a Paid Add-on entitlement is created. The signed return path is covered by a feature test that verifies the provider session and Workspace redirect.
- Duplicate payment/webhook handling is idempotent. One-time term extension is supported; full refunds revoke only the corresponding purchase entitlement.
- Super Admin can inspect the purchase context in payment details and use the existing manual verification/refund controls.

**Still not a complete commercial module marketplace:** cross-source entitlement/purchase history, add-on revenue reporting, automatic recurring renewal/dunning, partial-refund/chargeback policy and real Kashier sandbox end-to-end evidence remain open. The code and purchase schema are now deployed, but live paid sales must remain disabled until the sandbox matrix, actual catalog/pricing and business-type policy, and commercial approval are completed.

The current verified source commit is `d0d7ebcf7ba46f00c3cc916192db48c00c910618`. GitHub Actions [run 47725519952](https://github.com/mazensabry2712/bookresa/actions/runs/47725519952) passed on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045`: **674 passed, 1 skipped, 3,826 assertions**, with PHPStan, full PHP syntax, Pint, Node audit (0 vulnerabilities) and Vite production build successful. These changes are committed to GitHub `main` but have **not** been deployed to production. Production remains on `222762a002aa5902254d2c9a99eeb76b36a50f3c`.

## 2. Supported business types

The current `BusinessTypeSeeder` registers these twelve active types:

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

### Current onboarding defaults

The current seeder assigns the same `default_modules` array to every business type:

`appointments`, `calendar`, `customers`, `services`, `staff`, `notifications`.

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
| `payments` | No | Registered | Optional plan-gated module; checkout limitations remain in DOC/06 |
| `invoices` | No | Registered | Optional plan-gated module |
| `inventory` | No | Registered | Optional plan-gated module |
| `branches` | No | Registered | Optional plan-gated module |

The seeder currently marks all ten globally active. The six core entries are protected from global deactivation by the existing Super Admin controller.

Reports, WhatsApp inbox permissions/integration, and AI/assistant capabilities may exist elsewhere in the application, but they are not part of this ten-key module registry at this code baseline. Do not assume they can be purchased through module entitlements. The registered `inventory` and `branches` keys are catalog/entitlement entries; their presence in the registry is not proof that full inventory or multi-branch workflows are implemented.

## 4. Entitlement vocabulary and rules

### 4.1 Pricing modes

The `ModulePricingMode` enum defines:

| Stored value | Meaning | Access rule |
|---|---|---|
| `included_only` | Access is included through a usable workspace subscription snapshot | Module key must be in the current subscription pricing snapshot; a legacy null snapshot falls back to plan modules |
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
| `paid_addon` | Paid add-on was purchased and verified | `SyncModulePurchasePaymentStatus` fulfills a verified `ModulePurchase` idempotently; source-only until production deployment |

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
   - Included Only: usable subscription and module in its pricing snapshot (or legacy plan-module fallback);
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

### Vertical product safeguards

- Medical and dental records require a dedicated privacy/security design, field-level authorization, audit trails, retention policy, secure attachments and jurisdiction-specific legal review before production use.
- Training/tutor student records must account for guardian access and minors where applicable.
- Memberships, prepaid packages and credits need explicit expiry, refund, transfer and redemption rules.
- Staff commission is a business-to-staff calculation and is distinct from BookResa's platform booking commission.
- Inventory must share one consistent stock ledger across POS, repair parts and retail sales; avoid separate conflicting stock systems.
- Resource booking must prevent overlapping reservations under concurrency, just like appointment slots.
- WhatsApp/AI automation must respect customer consent, provider policies, opt-out, delivery failures and human handoff.

## 8. Pricing and packaging policy

The schema supports four pricing modes. The Super Admin catalog manages Included Only, Free, Paid and Admin Only modes for optional modules, supported business-type mappings and versioned prices. Paid mode can be selected only after an effective price is configured; purchase fulfillment is tied to the verified payment lifecycle.

Recommended commercial principles for the next implementation:
- Keep the core booking workspace inside the base plan.
- Offer selected horizontal modules as Free or Paid add-ons.
- Restrict vertical modules to relevant business types through `module_business_types`.
- Keep `admin_only` for internal, pilot, compliance or negotiated capabilities.
- Use monthly/yearly prices first; reuse the existing platform billing-period vocabulary and validate it at the application layer.
- Keep prices in minor units and currency-specific records; never compare or aggregate unlike currencies.
- Snapshot the exact price, currency, period and terms into each entitlement/purchase record.
- Make plan-included modules and separately purchased add-ons visibly distinct in the UI.
- Do not silently remove an active add-on after a price change; a new price applies to a future purchase/renewal according to an explicit policy.
- Define cancellation, renewal, grace period, failed-payment, refund, chargeback and tenant-suspension rules before live billing.

No module price amounts or free/paid assignments are approved by this document. The Super Admin must explicitly configure them after the pricing decision.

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

### Super Admin entitlement lifecycle — still required
- Cross-source entitlement history/search across Free Catalog, Admin Grant and Paid Add-on with source/status filters and pagination.
- Suspension/reactivation, renewal, grace, failed-renewal, refund, chargeback and financial reconciliation operations.

### Workspace module catalog — implemented scope
- Show globally active modules eligible for the tenant's business type when a restriction is configured.
- Keep core modules separate from optional modules.
- Display subscription-included modules and active Free Catalog, Admin Grant and Paid Add-on entitlements as selectable module settings with source labels.
- Offer self-service activation for eligible Free catalog modules; server-side service validation is authoritative and activation is audit logged.
- Preserve entitlement access when saving the module enable/disable choices; eligibility and entitlement are checked server-side.

### Workspace commercial store — implemented in source
- Paid add-on discovery presents active effective prices by currency and billing period, current entitlement state and one-time/no-auto-renew terms.
- `POST /workspace/{tenant}/dashboard/modules/{module}/purchase` is authenticated, workspace-scoped, permission-protected and rate-limited.
- Server-side checkout validates the active plan, business email, module mode/activity, business-type eligibility and active price. The browser submits only a price ID.
- A pending `ModulePurchase` and immutable snapshot are committed before the gateway session is created. Retry reuses the Payment row and local idempotency key.
- Kashier signed webhooks reconcile the session/order, merchant, amount and currency before fulfillment. The signed return performs server-side session verification; browser status is not trusted.
- Payment verification and full-refund actions in the platform payment console synchronize the purchase. Duplicate fulfillment is idempotent and a full refund revokes only its own entitlement.
- Automatic renewal is off; another successful one-time purchase extends the current paid term.

The global Super Admin catalog, Workspace Free/Paid catalog, per-workspace Admin Grant/revoke, scheduled expiry and Kashier paid-purchase integration are deployed in production checkout `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (application-code baseline `d0d7ebcf7ba46f00c3cc916192db48c00c910618`). The purchase migration is Ran in batch 13 and the table was verified. CI run 47725519952 on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045` passed: **674 passed, 1 skipped, 3,826 assertions**. PHPStan, full PHP syntax, Pint, npm audit and Vite production build also passed. Cross-source lifecycle/purchase history, add-on financial reporting, recurring renewal/dunning and real provider sandbox E2E remain open.

## 10. Paid add-on payment and lifecycle requirements

Do not activate a `paid_addon` entitlement from a browser redirect or client-supplied amount. The current source code uses a distinct `ModulePurchase` payable and the existing centralized Payment/Kashier pipeline.

### Implemented payment workflow
1. Resolve the tenant through authenticated workspace membership and current-tenant context.
2. Load an active, effective price for an active, eligible Paid module; never accept the amount or currency from the browser.
3. Require a usable base workspace subscription and business email.
4. Commit a pending purchase with a fixed amount/currency/term and immutable price snapshot before calling the provider.
5. Create the hosted Kashier session through the existing PaymentGateway/PaymentService; retry can reuse the same local Payment and idempotency key.
6. Verify signed webhook data and server-side order/session details, including merchant, order reference, amount and currency. The signed browser return performs a server-side session verification and cannot grant access on its own.
7. Fulfill the purchase transactionally and idempotently, creating one `paid_addon` entitlement. A later one-time purchase extends the active fixed term; automatic renewal is disabled.
8. Platform-side server verification and full-refund actions also synchronize the purchase; a full refund revokes only its matching entitlement.

### Remaining lifecycle and operational policy
- Real Kashier sandbox evidence for success, decline, timeout, duplicate events, late settlement, partial/full refunds and reversal/chargeback cases.
- Cross-source entitlement/purchase history, partial-refund accounting, add-on financial reporting, and future recurring-renewal/dunning policy if the product later chooses auto-renew.
- Dependency/bundle rules and commercial/legal approval before production module sales.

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
| 3. Workspace and per-tenant administration | Business-type eligibility, Free/Paid catalog, active entitlement badges, module settings, Admin Grant/revoke, grant history and scheduled expiry | Implemented and deployed; scheduler automation and cross-source lifecycle/purchase reporting remain open |
| 4. Paid add-on billing | Purchase/payable model, one-time Kashier checkout, verified webhook/return, idempotent activation and full-refund revocation | Implemented and deployed; purchase migration Ran in batch 13. Real sandbox E2E, refund/chargeback policy and commercial approval remain pending. Auto-renew is disabled |
| 5. Shared commercial modules | POS, packages, memberships, commissions, queue, advanced reports, resources | Product design/backlog |
| 6. Vertical modules | Clinic, dental, salon, barber, gym, studio, training, tutor, consultant, photography, repair and agency capabilities | Product design/backlog |
| 7. Automation/AI packages | WhatsApp workflows, AI receptionist, analytics and usage billing | Product design/backlog; audit existing assistant/inbox capabilities first |

Do not start the vertical modules before the shared entitlement, permission, audit, payment and lifecycle foundations are complete.

## 13. Acceptance criteria before module add-ons are commercially enabled

- Unit/feature tests cover each pricing mode, business-type restriction, tenant-module toggle, active date range, revocation and administrative override.
- A tenant cannot activate or buy a module for another tenant or an unsupported business type.
- A globally disabled module is inaccessible even with an existing entitlement.
- An included module is evaluated from the subscription price snapshot, not mutable current plan data.
- Free activation is idempotent and cannot be used for a Paid/Admin Only module.
- Administrative grants require a reason, actor, valid date range and audit record.
- Paid activation requires a verified provider event with exact merchant/order/amount/currency match.
- Duplicate payment/webhook events cannot create duplicate entitlements or extend access twice.
- Price changes do not mutate historical entitlements/purchase snapshots.
- Refund, cancellation, expiry, renewal and dependency behavior are deterministic and tested.
- Workspace UI never exposes another tenant's entitlement or customer-sensitive records.
- Medical/dental modules pass a separate privacy and security review before real clinical data is accepted.

## 14. Source references

- Latest source baseline: `d0d7ebcf7ba46f00c3cc916192db48c00c910618` (Super Admin catalog, Workspace Free/Paid catalog, Admin Grant/revoke, scheduled expiry and verified Kashier paid purchase flow; CI run 47725519952 passed on test-verification commit `7e078be18d2af73839d06125995572e49b1bc045` with 674 passed, 1 skipped, 3,826 assertions).
- Production deployed checkout: `6f4ac52d89a40530d4b774ba405d0d2b591f1ee9` (application-code baseline `d0d7ebcf7ba46f00c3cc916192db48c00c910618`).
- Production migrations: entitlement foundation batch 12; module purchases batch 13.
- Enums: `app/Domain/Module/Enums/ModulePricingMode.php`, `ModuleEntitlementSource.php`, `ModuleEntitlementStatus.php`.
- Models: `Module.php`, `ModulePrice.php`, `TenantModuleEntitlement.php`.
- Access and writes: `ModuleEntitlementService.php`, `TenantModuleAccess.php`.
- Schema: `database/migrations/2026_12_06_212442_create_modular_entitlement_tables.php`.
- Seeders: `database/seeders/ModuleSeeder.php`, `BusinessTypeSeeder.php`.
- Current catalog controllers: `PlatformGlobalModuleController`, `PlatformModuleController`, `BusinessModuleController`.
- Tests: `ModuleEntitlementModelTest`, `ModuleEntitlementServiceTest`, `ModuleAccessTest`, `PlatformGlobalModuleCatalogTest`.
