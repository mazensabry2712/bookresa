# BookResa — Modular Workspace Entitlements & Master Module Catalog

**Document status:** Product and technical reference  
**Code baseline reviewed:** `222762a002aa5902254d2c9a99eeb76b36a50f3c`  
**Production migration:** Applied on 2026-12-06 (migration batch 12)  
**Last reviewed:** 2026-12-06

This document is the canonical reference for the modular workspace entitlement foundation, the current module registry, and the proposed module catalog for BookResa's twelve supported business types.

It deliberately separates:
- **Implemented:** present in reviewed application code and, where stated, verified in production.
- **Registered:** a module key currently created by the database seeder.
- **Proposed:** a product capability recommended for the roadmap, but not yet a registered module or sellable add-on.
- **Not integrated:** schema/service foundation exists, but a required user interface, payment workflow, or lifecycle process is missing.

A proposed capability must never be described as an existing or purchasable feature.

## 1. Executive status

The December 6, 2026 release added the entitlement foundation:
- module pricing mode and business-type restriction flags;
- module price records;
- module-to-business-type mapping records;
- tenant-level module entitlement records;
- a service that evaluates module access, activates a free-catalog entitlement, grants/revokes administrative access, and checks business-type eligibility.

The migration `2026_12_06_212442_create_modular_entitlement_tables` was applied to production in batch 12. The three new tables and two module columns were verified, maintenance mode was cleared, and the website returned HTTP 200. The application release was `222762a002aa5902254d2c9a99eeb76b36a50f3c`.

**This is not yet a complete module marketplace.** The following are not implemented at this baseline:
- Super Admin editing of pricing modes, effective module prices, or supported business types;
- a Workspace module store presenting free/paid/restricted choices;
- a checkout/payable workflow for a module add-on;
- a verified Kashier payment-to-entitlement activation path;
- automatic add-on renewal, expiry, suspension, refund and cancellation orchestration.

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

Reports, WhatsApp inbox permissions/integration, and AI/assistant capabilities may exist elsewhere in the application, but they are not part of this ten-key module registry at this code baseline. Do not assume they can be purchased through module entitlements.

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
| `paid_addon` | Paid add-on was purchased and verified | Enum/access check exists; no payment-to-entitlement writer is integrated yet |

### 4.3 Entitlement statuses

The enum defines `pending`, `active`, `suspended`, `revoked`, and `expired`.

At this baseline, access checks accept only a record that is Active, has reached `starts_at`, has not reached `ends_at`, and has no `revoked_at`. The service creates Active free/admin entitlements and supports revocation. A scheduled status-transition lifecycle for pending/suspended/expired paid add-ons is not implemented.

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

The schema supports four pricing modes, but prices and mode changes are not currently managed through the Super Admin UI.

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

### Super Admin module catalog
- Create/edit module identity and localized descriptions.
- Protect core modules from global deactivation.
- Choose pricing mode.
- Set supported business types and whether restriction applies.
- Manage currency, billing period, amount, start/end window and active price history.
- View enabled tenants and entitlement status/source.
- Grant/revoke access with required reason, actor and optional end date.
- See payment reference, price snapshot and audit history for paid add-ons.
- Preview what each business type sees before publishing catalog changes.

### Workspace module store
- Show only globally active modules relevant to the tenant's business type.
- Separate Included, Free, Paid, Admin-Granted and Unavailable states.
- Show localized description, benefits, price, currency, billing period and renewal/cancellation terms.
- Allow free activation and paid checkout only when the server confirms eligibility and current catalog price.
- Display pending checkout and entitlement status without trusting browser return URLs.
- Preserve currently enabled features during catalog changes until explicit access rules apply.

These are future UI requirements. The existing workspace module page only supports modules in the usable plan snapshot; the existing Super Admin workspace module page is also limited to plan entitlements. The global catalog page currently edits name, description and global active state only.

## 10. Paid add-on payment and lifecycle requirements

Do not activate a `paid_addon` entitlement from a browser redirect or client-supplied amount.

Required workflow:
1. Resolve the tenant from authenticated workspace membership/current tenant context.
2. Load an active, effective price for an active, eligible module.
3. Validate currency, billing period, amount, availability and dependency rules server-side.
4. Create a pending module purchase/payment with a stable idempotency key and immutable price snapshot.
5. Create a hosted payment session through the existing PaymentGateway contract.
6. Verify Kashier signature, merchant/order reference, amount and currency server-to-server.
7. In one database transaction, lock the purchase, confirm that the payment event is not already applied, and create or renew the corresponding `paid_addon` entitlement with a stable provider/payment reference.
8. Reconcile duplicate webhooks idempotently; a duplicate must not extend an entitlement twice.
9. Define renewal, grace, failed renewal, suspension, cancellation, partial/full refund, chargeback and expiry behavior.
10. Keep add-on payments distinct from workspace subscription payments and customer booking payments at the business-rule and reporting level, even if the same gateway adapter is reused.

The current `tenant_module_entitlements` table can store the source, amount, currency, period, price snapshot, reference and access window. It does not itself constitute a purchase/payable record or recurring billing scheduler. The payment association and lifecycle model still need implementation.

## 11. Dependencies and module composition

Dependencies are not currently stored or enforced by the module system. Before adding them, define:
- dependency direction and cycle prevention;
- whether required dependencies are auto-enabled or require explicit purchase;
- behavior when a dependency expires or is revoked;
- whether bundle pricing is separate from individual prices;
- tenant-visible explanations when a module is unavailable.

Prefer shared domain services and a single source of truth for customers, staff, services, payments, stock and resources. Avoid duplicating a domain table per vertical module where a reusable entity plus typed configuration is sufficient.

## 12. Implementation roadmap

| Phase | Deliverables | Status at baseline |
|---|---|---|
| 1. Entitlement foundation | Pricing modes, price records, business-type mapping, tenant entitlement records, access service and tests | Implemented and deployed |
| 2. Catalog administration | Super Admin pricing/mode/business-type UI, price history, validation and audit | Not implemented |
| 3. Workspace module store | Eligible catalog, free activation UX, plan/add-on badges and module settings | Not implemented |
| 4. Paid add-on billing | Purchase/payable model, Kashier checkout and webhook idempotency, activation/refund/renewal | Not implemented |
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

- Code baseline: `222762a002aa5902254d2c9a99eeb76b36a50f3c`.
- Enums: `app/Domain/Module/Enums/ModulePricingMode.php`, `ModuleEntitlementSource.php`, `ModuleEntitlementStatus.php`.
- Models: `Module.php`, `ModulePrice.php`, `TenantModuleEntitlement.php`.
- Access and writes: `ModuleEntitlementService.php`, `TenantModuleAccess.php`.
- Schema: `database/migrations/2026_12_06_212442_create_modular_entitlement_tables.php`.
- Seeders: `database/seeders/ModuleSeeder.php`, `BusinessTypeSeeder.php`.
- Current catalog controllers: `PlatformGlobalModuleController`, `PlatformModuleController`, `BusinessModuleController`.
- Tests: `ModuleEntitlementModelTest`, `ModuleEntitlementServiceTest`, `ModuleAccessTest`.
