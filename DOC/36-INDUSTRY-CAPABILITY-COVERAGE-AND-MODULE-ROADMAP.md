# BookResa — Industry Capability Coverage & Module Roadmap

**Status:** Product capability assessment and implementation roadmap  
**Reviewed:** 2026-12-12  
**Current application source commit:** `56fa58d6b167093287971bd9778c6a677f0b8649`  
**Application CI:** [run 49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591) — 861 passed, 1 skipped, 5,398 assertions; PHPStan, PHP syntax, changed-file Pint, npm audit (0 vulnerabilities) and Vite production build passed.  
**Latest verified production checkout:** `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`; this checkout predates the 18-industry registry change in source commit `56fa58d6`.

This document answers one specific product question: whether the current BookResa module set is sufficient for the 18 business types registered in the current source. It is the canonical vertical-to-capability gap matrix. It does not claim that proposed modules exist, that industry prices are approved, or that the newest source is deployed.

## 1. Executive decision

**The existing modules are sufficient for a shared appointment-booking baseline, but they are not sufficient for complete specialist operations across all 18 business types.**

The current source registers:
- **18 business types** in `BusinessTypeSeeder`.
- **10 module keys** in `ModuleSeeder`.
- **6 common core modules** assigned as the default baseline to every business type.
- **4 optional catalog keys**: Payments, Invoices, Inventory and Branches.

All 18 business types receive the same six default module keys. The seeder does not currently create different default module sets per industry and does not populate `module_business_types`. A selectable industry is therefore not proof that its specialist workflow is implemented or commercially ready.

Use the following status vocabulary:
- **Registered:** a seeder creates the business type or module key.
- **Shared baseline:** a common BookResa workflow is usable, subject to its own documented limits.
- **Partial / needs acceptance:** source has related pieces, but the full domain lifecycle is not established.
- **Proposed:** product direction only; do not display, sell or advertise it as implemented.
- **Production verified:** an exact production test and result exist. Source registration and CI are not production evidence.

## 2. Business types registered in source

The current `BusinessTypeSeeder` contains these 18 entries:

| # | Key | English name | Arabic name |
|---:|---|---|---|
| 1 | `clinic` | Clinic | عيادة |
| 2 | `dental-clinic` | Dental Clinic | عيادة أسنان |
| 3 | `beauty-salon` | Beauty Salon | صالون تجميل |
| 4 | `barber` | Barber | حلاق |
| 5 | `gym` | Gym | جيم |
| 6 | `fitness-studio` | Fitness Studio | استوديو لياقة |
| 7 | `training-center` | Training Center | مركز تدريب |
| 8 | `tutor` | Tutor | مدرس |
| 9 | `consultant` | Consultant | استشاري |
| 10 | `photography` | Photography | تصوير |
| 11 | `repair-service` | Repair Service | خدمات صيانة |
| 12 | `agency` | Agency | وكالة |
| 13 | `physiotherapy-center` | Physiotherapy Center | مركز علاج طبيعي |
| 14 | `veterinary-clinic` | Veterinary Clinic | عيادة بيطرية |
| 15 | `spa-wellness` | Spa & Wellness | سبا وعافية |
| 16 | `nutrition-dietetics` | Nutrition & Dietetics | تغذية وحميات |
| 17 | `automotive-service` | Automotive Service | مركز خدمات سيارات |
| 18 | `home-services` | Home Services | خدمات منزلية |

The six source additions in commit `56fa58d6` are Physiotherapy Center, Veterinary Clinic, Spa & Wellness, Nutrition & Dietetics, Automotive Service and Home Services.

### Important deployment boundary

The 18 entries are verified in GitHub source and in CI only. The last verified production checkout is `7de02d3043b0a4ccb9175f16bc7fad0309b75a17`, which predates the registry change. Production's current business-type row count and activation state have not been re-audited after that source change. Do not state that all 18 are visible in production, and do not run `BusinessTypeSeeder` on production without a read-only audit and an approved rollout. The seeder preserves an existing Super Admin deactivation; new entries are created active.

No database migration was added for the six source additions; the change is a seeder/test change. It does not by itself insert records into any deployed database.

## 3. Current module registry

The source registry currently contains exactly ten keys:

| Module key | Core / optional | What the current registry proves | What it does not prove |
|---|---|---|---|
| `appointments` | Core | Shared appointment/booking module is registered and included by default | Does not provide specialist clinical, course, work-order or field-dispatch lifecycles |
| `calendar` | Core | Shared calendar key is registered and included by default | Does not by itself support group-class capacity or equipment/resource scheduling |
| `customers` | Core | Shared customer profiles are registered and included by default | Does not equal a clinical record, pet record, student/guardian record or full CRM |
| `services` | Core | Shared service catalogue is registered and included by default | Does not implement packages, memberships, product POS or work orders |
| `staff` | Core | Shared staff records are registered and included by default | Does not implement dispatch, staff payroll or provider commission settlement |
| `notifications` | Core | Shared notification module is registered and included by default | Does not prove activated WhatsApp automation or an AI receptionist |
| `payments` | Optional | Optional catalog key exists; booking and platform payment primitives exist elsewhere in the codebase | Does not prove deposit support, a complete POS checkout or production provider acceptance |
| `invoices` | Optional | Optional catalog key exists | Does not equal a complete accounting, tax, receivables or customer-invoicing suite |
| `inventory` | Optional | Optional catalog key and inventory-related screens/ledger behavior exist | Does not prove complete purchasing, supplier, valuation, replenishment and POS integration |
| `branches` | Optional | Optional catalog key exists | Does not prove a complete multi-branch workflow with cross-branch schedules, stock and reporting |

All ten entries are marked globally active by the source seeder. Core/optional classification is not the same as vertical eligibility or commercial approval. In particular, the current business-type seeder assigns the six core defaults uniformly and does not populate industry-specific module eligibility mappings.

The public Demo uses a deliberate eight-module allowlist: the six core modules plus Payments and Inventory. Invoices and Branches are intentionally disabled there pending complete workspace workflow acceptance. See DOC/34.

## 4. Industry capability coverage and missing workflows

Every industry below currently receives the same shared booking baseline: Appointments, Calendar, Customers, Services, Staff and Notifications. The specialist capabilities in the last column are **gaps/proposals**, not currently delivered modules.

| Business type | Shared baseline fit | Specialist capabilities still needed |
|---|---|---|
| Clinic | Basic appointment scheduling only | Patient records, visit notes, treatment plans, follow-ups, intake/consent forms, clinical resource booking and appropriate provider commission reporting |
| Dental Clinic | Basic appointment scheduling only | Dental chart, procedures, treatment plans, imaging/attachments, estimates and patient follow-ups |
| Beauty Salon | Strongest initial fit for shared booking/service/staff baseline | POS/retail checkout, packages and session redemption, staff commissions, chair/room resources, client preferences and waitlist |
| Barber | Strong fit for appointment and staff scheduling | Walk-in queue, chair management, memberships, retail checkout and staff commissions |
| Gym | Basic appointment/service baseline | Membership lifecycle, renewals/freezes, access attendance, personal-training packages and trainer management |
| Fitness Studio | Basic appointment/service baseline | Group classes, class capacity, passes, instructor scheduling, attendance and class waitlist |
| Training Center | Basic booking baseline, not a course platform | Courses, cohorts, enrollment, classroom allocation, attendance, assessments and certificates |
| Tutor | Basic booking baseline, not a student-management suite | Student profiles, guardian relationships, recurring lessons, lesson packages, progress, homework and online sessions |
| Consultant | Basic appointment/customer records | Client cases, proposals/contracts, projects/tasks, billable time, documents and deliverables |
| Photography | Basic booking/service baseline | Shoot projects, packages, equipment booking, contracts/deposits, galleries and delivery workflow |
| Repair Service | Basic service appointments only | Service tickets, work orders, device/asset records, diagnostics, estimates, parts, technician assignment and warranties |
| Agency | Basic appointment/customer records | Lead CRM, sales pipeline, projects/tasks, time tracking, retainers, approvals and deliverable handoff |
| Physiotherapy Center | Basic appointment scheduling only | Patient profiles, treatment plans, session packages, progress notes, follow-ups and room/resource scheduling |
| Veterinary Clinic | Basic appointment scheduling only | Pet profiles, owner records, vaccination schedules, treatment history and follow-ups |
| Spa & Wellness | Basic appointment/service baseline | Room resources, treatment packages, memberships, therapist commissions and client preferences |
| Nutrition & Dietetics | Basic appointment scheduling only | Client intake, measurements, meal plans, progress reviews and follow-ups |
| Automotive Service | Basic service appointment baseline | Vehicle profiles, inspection/diagnostic records, work orders, estimates, parts and technician assignment |
| Home Services | Basic booking baseline only; not a dispatch system | Service areas, job dispatch, field staff, travel windows, job checklists and proof of service |

### Interpretation

- A shared calendar booking is not the same as a group class, clinical visit, vehicle repair order or dispatched home-service job.
- A generic customer record is not a medical, dental, veterinary, nutrition or student record.
- A generic staff record is not a staff commission ledger, payroll system, or field-technician dispatch engine.
- A module menu entry, entitlement, database table or seeded business type is not sufficient evidence of a complete workflow.
- Do not advertise specialist vertical claims until that vertical passes the module release checklist in Section 8.

## 5. Shared modules to build

Build reusable business capabilities once, then enable/configure them for eligible industries. Do not create 18 copies of the same underlying workflow.

| Proposed module / capability | Main functions | Primary industries |
|---|---|---|
| POS & Sales | Walk-in checkout, retail items, receipts, refunds and reconciliation | Salons, Barbers, Gyms, Repair, Automotive |
| Packages & Sessions | Prepaid credits, sessions, redemption, expiry, balance and refund handling | Salons, Barbers, Spas, Tutors, Consultants, Clinics where legally appropriate |
| Memberships & Renewals | Recurring access, renewals, freeze/pause, cancellation and attendance | Gyms, Fitness Studios, Barbers, Spas |
| Staff Commissions | Rule-based provider/service/product commission, adjustments and auditable settlement | Salons, Barbers, Clinics, Gyms and service teams |
| Queue & Capacity | Walk-ins, waitlist, cancellation backfill, class/resource capacity | Clinics, Salons, Barbers, Studios |
| Digital Forms & Records | Configurable intake, consent, structured forms and secure attachments | Clinics, Dental, Physiotherapy, Veterinary, Nutrition, Training, Repair |
| Work Orders & Field Dispatch | Service tickets, work orders, assignment, route/time windows and job completion | Repair, Automotive, Home Services |
| Courses & Class Management | Courses, cohorts, classes, enrollment, attendance, assessment and certificates | Training Centers, Tutors, Fitness Studios |
| CRM & Lead Pipeline | Leads, follow-up activities, sales stages, client history and conversion | Consultants, Agencies, Photography, Training |
| Resource Booking | Rooms, chairs, equipment and shared assets with conflict-safe allocation | Clinics, Salons, Studios, Training, Photography, Spas |
| Loyalty & Rewards | Visits, points, rewards and repeat-customer rules | Salons, Barbers, Gyms and retail-enabled businesses |
| Advanced Reports | Revenue, utilization, retention and staff/service performance | All eligible industries |
| WhatsApp Automation | Consent-aware reminders, confirmations, templates and follow-up | Cross-industry, subject to Meta/provider activation |
| AI Receptionist | Natural-language FAQs, availability and booking with human handoff | Appointment-led industries after production AI and channel safeguards |

These are roadmap capabilities, not live retail offers. DOC/23 records the fuller entitlement/module design; DOC/30 owns commercial pricing rules; DOC/35 owns customer-facing packaging and Smart Bundle rules.

## 6. Build sequence

### Phase A — Salon and Barber operating depth

Prioritize:
1. POS & Sales, with clear separation between service payments and retail sales.
2. Packages & Sessions, including immutable credit ledger, redemption, expiry and refund behavior.
3. Staff Commissions, separated from BookResa's platform booking commission.
4. Queue & Resource Booking, including walk-ins and chairs/rooms.

Do not bundle any of these for sale until each has complete owner/staff permissions, server-side calculations, audit history, invoice/entitlement treatment where applicable and accepted tests.

### Phase B — Fitness and Studio operations

Build Memberships & Renewals, attendance/check-in, class scheduling/capacity, class passes and instructor allocation.

### Phase C — Training and Tutor operations

Build Courses & Class Management, cohorts, enrollment, guardians where applicable, recurring lessons, attendance and progress records.

### Phase D — Health and care verticals

Build Digital Forms & Records and the separate clinical/pet workflows only after a privacy/security design, role/field-level access, audit trail, retention, secure file handling and applicable legal review. This phase includes Clinic, Dental, Physiotherapy, Veterinary and Nutrition. Do not collect sensitive clinical records merely because the business type is selectable.

### Phase E — Repair, Automotive and Home Services

Build work orders, service tickets, asset/vehicle records, estimates, parts-ledger integration, field assignment, service areas and job completion.

### Phase F — Consulting, Agency and Photography

Build CRM, proposals/contracts, projects/tasks, billable time, equipment reservations, client approvals and deliverables.

Advanced Reports, Loyalty, WhatsApp and AI are cross-cutting capabilities and should follow the lifecycle/data foundations they depend on.

## 7. Architectural and billing guardrails

- Keep the modular monolith and shared tenant boundary. Industry selection is configuration, not a separate application.
- Use reusable domain modules with explicit industry eligibility; avoid duplicating tables/controllers per vertical where one configurable workflow is sufficient.
- The business-type/industry catalog, module registry, pricing eligibility and runtime entitlement are separate concerns. Keep them separate.
- Do not automatically mark a proposed module as included, free, paid or sellable. The commercial classification belongs in the controlled catalog and must follow DOC/30.
- Only a complete Optional Paid capability with approved effective price, currency, billing period, support policy and entitlement lifecycle may be offered for sale.
- A module included in an industry base must not be billed again as an add-on.
- Staff/provider commissions are distinct from platform booking commissions and require separate ledgers, calculations and reconciliation.
- POS, Packages and Memberships must use consistent payment, refund, credit and inventory ledgers; do not create competing financial sources of truth.
- Medical/dental/physiotherapy/veterinary/nutrition data requires dedicated privacy, authorization and retention design before real data is accepted.
- Student/guardian workflows must account for minors and guardian permissions.
- Resource allocation, class capacity and booking slots must be concurrency-safe.
- WhatsApp and AI workflows must enforce consent, opt-out, provider rules, idempotency, delivery failure handling and human handoff.

## 8. Module completion / release checklist

A proposed module may move from **Proposed** to **Implemented** only after all applicable items are evidenced:

- [ ] Domain model, ownership, lifecycle state machine and immutable history are defined.
- [ ] Tenant scoping, policies/permissions and platform-admin controls are implemented and tested.
- [ ] Happy paths, invalid transitions, duplicate/retry behavior and concurrency cases have automated coverage.
- [ ] UI is complete in Arabic/English, RTL/LTR, mobile and desktop; empty/error/loading states are handled.
- [ ] Audit events, notifications, search/reporting and exports are specified where applicable.
- [ ] Dependencies and module eligibility are explicit; incompatible combinations are prevented server-side.
- [ ] Billing/entitlement behavior, cancellation, renewal, refund and invoice snapshots are defined if the module is commercial.
- [ ] Security/privacy/legal/support boundaries are approved for sensitive or regulated data.
- [ ] CI passes on an exact source commit and the release checklist is updated.
- [ ] Production deployment and authenticated acceptance are separately recorded before any production-ready claim.

## 9. Evidence and related documents

- Source registry: [BusinessTypeSeeder.php](../database/seeders/BusinessTypeSeeder.php) and [ModuleSeeder.php](../database/seeders/ModuleSeeder.php).
- Industry registry source CI: [run 49031131591](https://github.com/mazensabry2712/bookresa/actions/runs/49031131591).
- Main source commit: [56fa58d6](https://github.com/mazensabry2712/bookresa/commit/56fa58d6b167093287971bd9778c6a677f0b8649).
- Latest verified production checkpoint: [DOC/33](33-2026-12-12-PRODUCTION-RELEASE-CHECKPOINT.md).
- Module registry and entitlement rules: [DOC/23](23-MODULAR-WORKSPACE-MODULE-CATALOG.md).
- Commercial source of truth: [DOC/30](30-INDUSTRY-BASED-MODULAR-COMMERCIAL-CATALOG.md) and [DOC/35](35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md).
- Implementation status: [DOC/15](15-IMPLEMENTATION-CHECKLIST.md), [DOC/17](17-PRODUCTION-READINESS.md) and [DOC/29](29-REMAINING-WORK-AND-EXECUTION-PLAN.md).

**Final product decision:** retain the 18 industry choices in source, but describe BookResa today as a shared booking/workspace foundation with vertical-specific capabilities still on the roadmap. Expand specialist depth in phases; do not advertise 18 complete industry-management suites.
