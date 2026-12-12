# BookResa — Sales Representative Hiring & Commission Policy (Egypt)

## Current implementation and deployment checkpoint — 2026-12-12

The application release `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` is deployed to Hostinger and its CI run [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) passed (858 passed, 1 skipped, 5,340 assertions). The sales representative policy-history, portal-access, manual-payable and payout-review schema migrations are included in the production migration set; all current source migrations are recorded as Ran (101 migration-history rows, including 15 retained legacy names). The production deploy does not prove real commission accrual, historical backfill, representative portal/Finance UI E2E, signed compensation agreements or an actual external transfer. Restore drill and a safe production Finance/Sales smoke test remain open. See DOC/17 and DOC/33.

**Status:** Operating policy proposal — requires founder, Finance and Egyptian legal/accounting approval before recruitment or payment  
**Market:** Egypt  
**Initial segment:** Beauty salons and barbershops  
**Recommended launch team:** Founder-led, then one controlled representative  
**Policy date:** 2026-12-07  
**Related documents:** DOC/17, DOC/22, DOC/23, DOC/24, DOC/26 and DOC/27

> **Do not treat this document as an employment contract or an instruction to activate the current commission defaults.** It is a commercial operating policy and implementation/release checklist. Confirm the live environment, the actual billing path, legal classification, tax treatment and signed terms before making an offer.

## 1. Executive decision

BookResa should not recruit two or three representatives at launch. The current plan remains:

1. Founder completes the five-business salon/barber pilot in DOC/22.
2. The pilot demonstrates repeatable qualification, demo, activation and first-real-booking behavior.
3. Production billing and commission eligibility are verified for the customer-facing Feature Billing model.
4. Finance and Egyptian legal/accounting advisers approve a written compensation agreement.
5. BookResa tests one representative for a controlled evaluation period.
6. A second representative is added only after the first representative demonstrates repeatable paid outcomes and support capacity remains healthy. A third is considered only after two representatives can be managed without founder/engineering bottlenecks.

The existing Sales CRM and commission ledger provide a starting foundation. They do not, by themselves, approve a pay rate, prove a commission will accrue for the new Feature Billing payable, provide automatic payouts or create a legal employment arrangement.

## 2. What exists in the repository today

The following was verified from main source as of 2026-12-07. Later implementation and production migration updates are recorded below and in DOC/33. This policy describes source behavior, not proof of live rates, commission accrual, payouts or signed commercial terms.

### 2.1 Representative records and levels

- The sales_representatives table stores the representative's name, optional email/phone, unique referral code, level, status, optional manager, creator, notes and metadata.
- Supported levels are trainee, representative, senior and team_leader.
- Status is active or inactive.
- A team leader may be assigned as a manager. The hierarchy is a CRM management relationship; do not assume it automatically creates a team override or manager commission.
- The Sales CRM can optionally enable a read-only representative portal. A representative remains separate from platform administration and tenant membership; portal access requires administrator enablement and exact verified-email linking. This does not grant workspace/customer permissions.
- There is no representative salary, payroll, territory, employment contract, leave, attendance or expense-management module in this CRM.

### 2.2 Sales CRM

The current supported lead states are:

| Status | Meaning |
|---|---|
| new | Prospect recorded; no two-way conversation yet |
| contacted | Conversation has started |
| qualified | Decision-maker, recurring use case, pain and next step are confirmed |
| trial | A real trial subscription exists |
| trial_expired | The trial ended without a current trial |
| converted | First eligible collected subscription payment was recorded by the current legacy commission observer |
| lost | Prospect is not a fit, declined or requested no further contact |

There is no separate demo status. Record scheduled date, held/demo outcome, objections and next action in lead notes.

Lead creation requires an active representative, business name, source and optional contact details. The current supported manual sources include field_visit, phone, social, referral and other. Duplicate email/phone protection exists. Manually attaching an existing workspace checks matching contact information; never attach by business-name similarity alone.

### 2.3 Referral attribution

- Each active representative receives a unique referral code and shareable referral link.
- First-touch attribution is stored in the session and an encrypted/HTTP-only cookie.
- The configured attribution window defaults to 14 days and can be overridden through BOOKRESA_SALES_ATTRIBUTION_WINDOW_DAYS.
- The capture flow rejects workspaces outside the attribution window, workspaces with an existing lead, or workspaces with a prior collected/refunded subscription payment. It does not retroactively claim an existing paid customer.
- If a matching unassigned manual lead exists by contact email/phone, the first-touch flow can attach the workspace to that lead, subject to representative-consistency checks.
- An opt-out or an invalid/inactive referral code does not create a valid attribution.

A referral click is not a lead conversion. A lead is not a trial activation. A trial is not a paid customer.

### 2.4 Existing commission calculation in source

config/sales.php currently provides these source fallback defaults:

| Setting | Source default | Configuration |
|---|---:|---|
| First eligible subscription payment | 25% | BOOKRESA_SALES_FIRST_PAYMENT_RATE_BASIS_POINTS |
| Renewal payment | 10% | BOOKRESA_SALES_RENEWAL_RATE_BASIS_POINTS |
| Maximum renewal commissions | 6 | Fixed in config |
| Renewal window | 6 months from first paid subscription charge | Fixed in config |
| Referral attribution | 14 days | BOOKRESA_SALES_ATTRIBUTION_WINDOW_DAYS |

The source tests explicitly assert the 25% acquisition / 10% renewal / six-renewal / six-month defaults. Environment configuration may override the two rates and attribution window. The actual production environment values, config-cache state and any operator-approved commercial policy have **not** been established by this source review. Never tell a candidate that these source defaults are the approved rate.

Current service behavior:

- It only processes payments whose payable type is the legacy Subscription model.
- It requires a Paid payment with paid_at, an attributable non-lost lead and a positive net collected amount.
- It records one commission per payment, with payment, tenant, representative, lead, subscription, currency, rate and amount snapshots.
- The first eligible collected subscription payment is acquisition; subsequent eligible subscription payments are renewal within the configured count/window.
- The base is the collected payment amount less recorded refunds; commission uses integer minor units and a stored basis-point rate.
- Pre-payout refunds recalculate or void a pending commission. A refund after payout adds an auditable review marker; it does not automatically debit a representative or recover money already transferred.
- The lead changes to converted on the first eligible collected subscription payment, even when the commission rate is zero and commission accrual is paused.

### 2.5 Critical billing-path mismatch

The current customer-facing billing direction is individual optional Feature selections and a consolidated WorkspaceFeatureInvoice per workspace/billing cycle. The current RecordSalesCommission service explicitly returns unless the payment payable type is Subscription, and the commission schema currently stores a required subscription_id.

Therefore, **the existing Sales Commission service is not verified to accrue commission on the new WorkspaceFeatureInvoice payment path**. A workspace may pay a new feature invoice without creating a commission record through this service. Do not promise commissions on paid Feature Billing revenue until the product implementation supports that exact payable and its refunds, renewals and attribution safely.

This is a release blocker for commission-based hiring that depends on new Feature Billing payments. A legacy subscription test passing does not close it.

### 2.6 Payout control

- Commission records are initially pending; supported states include pending, paid and void.
- A finance-authorized action marks a commission paid only after checking the underlying payment, payable/subscription/tenant match, currency, net collection and commission amount.
- The operator must enter an external payout reference. The feature records that transfer evidence; it does not initiate a bank, wallet or provider transfer.
- Sales management permission and finance payout permission are separate. Sales users cannot mark their own commissions paid.
- No automatic salary payment, bank transfer or payroll run is provided.

The application source and automated tests cover much of this behavior. Verify actual production deployment, migrations, role permissions and live finance operation separately using DOC/17.

## 3. Recommended commercial compensation policy

### 3.1 Recommended launch proposal — not yet approved

For the first controlled representative test, the preferred simple policy is:

| Item | Proposed launch rule |
|---|---|
| Fixed salary | No fixed sales payroll in the initial pilot; legal classification and any mandatory obligations must be reviewed before engagement |
| Acquisition commission | 10% of the first eligible, successfully collected net workspace subscription/feature invoice |
| Renewal commission | 0% |
| Additional feature selection on an existing customer | No additional acquisition commission |
| Trial or registration | 0% |
| Demo, lead or first booking | 0% |
| Booking transaction GMV / business service revenue | 0% |
| Platform booking commission | Not part of representative compensation |
| Attribution | Valid CRM lead/referral attribution before first eligible paid conversion; no retroactive attribution |
| Payout | Monthly reconciliation after collection/refund review, with external transfer reference and Finance approval |

**Why this is the recommended first policy:** a one-time commission is easier to explain, budget and attribute to acquisition. It aligns with the 10% first-payment sensitivity used in DOC/26, avoids an open-ended renewal liability during a low-ARPA validation phase, and allows the company to judge actual CAC before offering recurring incentives.

This is a recommendation, not permission to change production config or promise the rate. Finance and the founder must approve the base, timing, refund treatment and legal agreement.

### 3.2 Commission calculation base

The proposed formula is:

Representative commission = 10% × eligible net collected amount

The agreement must define the eligible net collected amount precisely before signature. At minimum it must:

- include only cleared, reconciled money actually received for the first eligible workspace invoice;
- reduce for full/partial refunds, reversals and chargebacks;
- never count an open invoice, pending payment, failed attempt, trial or unpaid promise;
- exclude customer booking payment volume and unrelated workspace revenue;
- state the treatment of VAT/taxes, discounts, credits, payment fees and any pass-through amounts after Finance/accounting review;
- use the invoice currency and store the commission rate and amount snapshot;
- prohibit duplicate commission for retries, duplicate webhooks, multiple contacts or multiple representatives attached to the same workspace.

Do not silently assume that the gross amount displayed to a customer is the commission base. The tax and legal invoice treatment remains an open release decision in DOC/17 and DOC/24.

### 3.3 Example for planning only

At the DOC/26 Base sensitivity inputs (499 EGP ARPA and 92% cash collection), the modeled collected amount is 459.08 EGP:

- Proposed 10% one-time acquisition commission: approximately **45.91 EGP**.
- Current source fallback if it applies (25% first payment plus up to six 10% renewal payments on the same collected amount): approximately **390.22 EGP** over those seven eligible charges.

These are arithmetic illustrations using unapproved scenario inputs, not actual BookResa prices, a production commission estimate or an offer to a representative. They show why the current source fallback must not be confused with the proposed one-time policy.

## 4. Required technical work before commission promises

Do not change code or production environment values as part of a recruitment conversation. Before adopting the proposed commission scheme for the new billing model, create and test a separate implementation change with at least the following scope:

1. **Feature invoice eligibility:** support WorkspaceFeatureInvoice as the payable source while retaining legacy Subscription reconciliation only where required for historical payments.
2. **Generalized source reference:** do not store a WorkspaceFeatureInvoice identifier in a misleading required subscription_id. Use an explicit payable type/reference or a safely constrained invoice-specific relation. Preserve one commission per underlying payment.
3. **Attribution:** resolve one verified representative/lead for the workspace before first paid conversion. Preserve existing first-touch and manual contact-match protections. Do not let an existing paid workspace be claimed later.
4. **Policy snapshot:** snapshot the approved commission rate, basis, currency, policy version and eligibility event at earning time. Later config changes must not rewrite historical obligations.
5. **Renewal rule:** implement the approved renewal rate/limit explicitly. For the recommended launch proposal, the renewal rate is zero. Remove any ambiguity between the approved policy and the current 10% renewal fallback.
6. **Refund/reversal safety:** test full and partial refunds before payout, duplicate webhooks, late settlement, chargebacks and refund after payout. A post-payout recovery/receivable process needs an approved policy; a review marker alone does not recover the funds.
7. **Finance controls:** preserve separate Sales and Finance permissions, external payout references, currency-aware summaries, audit events and a no-self-approval control.
8. **Release evidence:** complete CI, migration review, production backup/release steps, production scheduler and payment-path smoke tests, and update DOC/17 before the policy is activated.

Until these are complete, the company may use the Sales CRM for lead tracking and demos, but must not represent new Feature Billing revenue as commission-eligible in a contract or candidate offer.

## 5. Hiring sequence and stage gates

### Stage 0 — founder-led validation

Complete the DOC/22 five-business salon/barber pilot first. Evidence required:

- up to five qualified businesses selected;
- at least three businesses complete setup and receive a first real customer booking, or a documented and testable fix explains the onboarding bottleneck;
- core booking and notification workflows remain reliable;
- owners can operate the daily workflow without repeated developer intervention;
- willingness-to-pay feedback is recorded against actual available scope;
- support time and activation cost are measurable;
- no unresolved tenant-isolation, privacy, security or payment-critical defect remains.

Do not hire because the CRM contains many leads or demos. A pilot signup is not activation.

### Stage 1 — one representative evaluation

After Stage 0 and the technical/legal/finance commission gates:

- hire or engage **one** representative only;
- give the representative one compact geographic territory and salon/barber segment;
- use the existing CRM, one unique referral link and the approved outreach/demo script;
- set a written 30-day evaluation with weekly reviews;
- keep no more than five active guided onboarding/pilot workspaces per representative until support load is measured;
- do not grant platform admin, finance, workspace-owner or customer-data access to a representative.

The 30-day period is a management evaluation window, not a statement about statutory employment probation. Contract type and employment classification must be reviewed under applicable Egyptian law.

### Stage 2 — add a second representative

Consider the second representative only after the first has completed at least one full evaluation cycle and demonstrates:

- consistent, qualified owner conversations;
- held demos with complete CRM notes;
- workspaces activated through first real customer bookings;
- paid outcomes once the approved paid flow is operational;
- an attributable CAC that fits the updated DOC/26 economics;
- low avoidable lead duplication and no unauthorized claims;
- founder/customer-success capacity to onboard and support new accounts.

### Stage 3 — third representative / team leader

A third representative is not automatic. Add one only when two representatives have repeatable paid conversion, the geographic territory can support it, and sales management can coach and audit the team. Promote a team leader only when there are multiple active members who need coordination. A team leader's manager relationship does not imply a commission override; any override requires a separately approved written policy and implementation.

## 6. Ideal representative profile

Prioritize candidates who:

- can speak naturally and professionally with Egyptian salon/barber owners;
- are comfortable with field visits, WhatsApp Business conversations and short product demos;
- listen, qualify and document rather than push an unsuitable product;
- can explain the current booking workflow without technical exaggeration;
- maintain accurate lead notes, next follow-up dates and opt-out records;
- understand that the first real booking and paid retention matter more than signups;
- are reliable with customer/business information and follow written claims and privacy rules.

Do not hire only on charisma, follower count or a promise of a large contact list. Ask the candidate to role-play a discovery conversation and a 10-minute demo handoff.

## 7. Role boundaries and operating process

A representative may:

- research and contact businesses using public business contact routes;
- ask discovery questions and qualify fit;
- schedule and conduct an approved demo;
- help the owner complete standard setup using approved materials;
- record the lead, activity, objection and next action;
- use an assigned referral code/link and explain the approved pilot terms.

A representative may not, unless separately authorized in writing:

- change prices, issue discounts, extend trials or waive fees;
- promise a roadmap feature, launch date, WhatsApp automation, POS, inventory, staff payroll or AI receptionist;
- collect customer booking money or subscription money personally;
- refund, reverse, reconcile or mark a commission paid;
- view or export a workspace's customer list or appointment details for prospecting;
- access Super Admin, Finance, payment provider credentials or another representative's private records;
- continue contacting a prospect after opt-out;
- transfer or share leads outside the approved CRM process.

Standard flow:

1. Research a public business prospect.
2. Check CRM for duplicate email/phone/business identity before creating a record.
3. Record the lead under one active representative and the correct source.
4. Contact respectfully and record a next action.
5. Qualify before scheduling a demo.
6. Record the demo outcome in notes because there is no separate demo status.
7. If a trial starts, verify the actual workspace dates and use the trial follow-up cadence in DOC/22.
8. Record activation only after the first real customer booking.
9. Mark paid conversion only from the actual reconciled payment path; do not manually mark a trial as converted.
10. Finance reconciles commission and any external payout separately.

## 8. KPI scorecard for the one-representative test

The following are **starting management hypotheses** for a full-time-equivalent weekly review. Adjust the activity level to the agreed working hours and local territory. They are not guaranteed performance or commission entitlements.

| KPI | Initial weekly reference | Quality condition |
|---|---:|---|
| Relevant public prospects researched | 30–40 | Must match the salon/barber ICP |
| Personalized owner/manager contact attempts | 20–25 | No bulk repetitive messaging |
| Two-way owner/manager conversations | 8–12 | Exclude unanswered messages |
| Qualified leads | 3–4 | Decision-maker, recurring use case, pain and next step documented |
| Demos held | 2 | Record attendance, objection and outcome |
| CRM completeness | 100% of active leads | Source, representative, status, notes and next action |
| First real bookings | Track weekly | Actual customer booking; test bookings excluded |
| Paid conversions | Track only after release | Verified payment/invoice settlement; trials excluded |
| Opt-outs and complaints | Track every event | Immediate suppression and manager review |

Review weekly:
- pipeline age and overdue follow-ups;
- qualification and demo show rates;
- trial activation and time to first real booking;
- owner adoption without founder assistance;
- paid outcomes when the trial decision window is due;
- CAC, collection and support cost;
- complaint, opt-out, data-handling or unauthorized-promise incidents.

Do not set commission payment tiers based on raw leads, phone numbers collected, demo bookings or workspace signups. That would reward low-quality acquisition and duplicate records.

## 9. Commission agreement checklist

Before the first prospect is assigned, the signed agreement should specify:

1. Parties, legal identity, role and approved working arrangement.
2. Territory, target segment, start/end date and whether work is exclusive.
3. CRM ownership, duplicate-lead procedure and first-touch/referral attribution.
4. Approved product scope, sales script, pricing authority and prohibited claims.
5. Commission eligibility event: first successful payment for a production-released subscription/Feature Billing invoice.
6. Exact commission rate and whether renewals are included (recommended launch: 10% acquisition / 0% renewals, subject to approval).
7. Exact commission base and exclusions for taxes, discounts, refunds, chargebacks and payment fees.
8. Accrual, reconciliation, monthly close, payout date and required transfer evidence.
9. Treatment of partial/full refunds before payout and after payout; no informal unilateral deductions.
10. Currency, invoice/tax documentation and applicable withholding or statutory obligations, confirmed by an Egyptian accountant.
11. Confidentiality, personal/business data handling, approved channels and opt-out compliance.
12. Termination, open leads, attribution expiry, post-termination conversions and dispute resolution.
13. No authority to bind BookResa, change prices, collect funds or promise product delivery.
14. Approval signatures and version/date of the policy.

Have Egyptian employment/commercial counsel and an accountant review the final agreement and its tax/social-insurance treatment. Do not assume that calling someone a freelancer or commission-only representative resolves statutory obligations.

## 10. Refunds, clawbacks and payout control

- A commission is not payable on an open invoice, a trial, a pending/failed payment or an amount that has been fully refunded.
- A partial refund reduces the eligible net amount before payout.
- A full refund before payout voids the corresponding pending commission.
- A refund after payout requires a documented Finance review and a lawful, contractually agreed recovery/adjustment path. The current source only adds a review marker after a paid commission; it does not automatically recover money.
- Reconciliation must be payment-specific, currency-specific and idempotent.
- Finance must independently verify the cleared payment, commission calculation and transfer reference.
- The representative must not approve or mark their own payout.

The existing UI records a reference after an external transfer; it does not make the transfer. Do not describe it as automatic payout.

## 11. Reporting and monthly close

For each representative, report:

- opening active leads;
- new leads by source;
- qualified leads and demos held;
- trials started and expired;
- activated businesses (first real booking);
- first paid conversions when the released billing path supports them;
- net collected revenue attributed;
- pending/void/paid commission by currency and type;
- refunds and post-payout reviews;
- acquisition spend, travel and approved expenses;
- founder/support hours per activated and paid workspace;
- complaints, opt-outs and policy breaches.

Finance close procedure:

1. Lock the monthly reporting period and export relevant CRM/commission records.
2. Reconcile each eligible commission to one cleared payment and lead attribution.
3. Verify refunds, reversals, currency and the approved rate snapshot.
4. Prepare a representative-level statement.
5. Obtain independent Finance approval.
6. Execute the external transfer through the approved company payment method.
7. Enter the external payout reference and paid date in the finance-controlled interface.
8. Retain the supporting statement, approval and transfer evidence.

Do not aggregate different currencies without an approved exchange-rate and accounting treatment. Do not treat pending commissions as cash paid.

## 12. Go / no-go rules

**Continue with one representative** only if the first evaluation produces qualified conversations, useful demos, pilot activation, complete CRM records and manageable support effort.

**Add a second representative** only after there are repeatable paid conversions, measured CAC within the revised DOC/26 limits, a functioning Feature Billing commission path, signed terms and support capacity.

**Pause hiring/commission acquisition** if:
- the commission service does not support the invoice/payment type being sold;
- the production rate or legal agreement is unknown;
- paid Feature Billing release gates are open;
- demo or onboarding defects prevent a customer from using the booking workflow;
- no reliable owner is available to follow up with incoming leads;
- CAC or support time makes the contribution uneconomic;
- there are unresolved privacy, tenant-isolation, payment or refund issues;
- representatives make unsupported product, pricing or income claims.

Do not resolve a failed sales process by hiring more representatives or increasing ad spend.

## 13. First 30-day implementation and approval checklist

### Before recruitment
- [ ] Founder signs off the five-business pilot gate from DOC/22.
- [ ] Current production deployment and database migration state for the Sales CRM are verified against DOC/17.
- [ ] Production config(sales.*) values and config-cache behavior are checked by an authorized operator without exposing secrets.
- [ ] Product and Finance confirm the real paid payable type and the current service's Subscription-only limitation.
- [ ] Decide the proposed acquisition/renewal rates and exact commission base.
- [ ] Approve the representative's legal classification, agreement and tax/accounting process.
- [ ] Confirm the approved support response window and escalation owner.

### Before first commission promise
- [ ] Feature Billing payment commission integration is implemented and tested, or the contract explicitly covers only a verified legacy Subscription payment path.
- [ ] Commission rates and policy snapshot are aligned with the signed agreement.
- [ ] Refund/reversal behavior is tested before and after payout.
- [ ] Sales and Finance permission separation is verified on production.
- [ ] Actual external payout method and evidence process are documented.
- [ ] Representative receives only approved CRM/referral/demo access and no tenant or finance credentials.

### After first 30 days
- [ ] Evaluate funnel quality, activated workspaces, first-real-booking evidence and owner adoption.
- [ ] Recalculate CAC including commission, acquisition cash spend and founder/sales time.
- [ ] Reconcile paid invoices and commission statements.
- [ ] Decide continue, retrain, change territory, pause or terminate.
- [ ] Do not add representative #2 until the Stage 2 gate is met.

## 14. Relationship to the financial model

DOC/26 currently uses a 10% one-time first-payment commission assumption in its Base and Aggressive scenario calculations and zero in Conservative. That assumption is not the current code fallback and excludes renewal commissions. Its CAC, LTV/payback and cash-flow tables are scenario sensitivities, not a live payroll/commission forecast.

Before using DOC/26 to approve headcount, campaign spend or working capital:
- use the approved signed commission policy;
- verify whether it applies to Subscription or WorkspaceFeatureInvoice payments;
- include any renewal commissions if actually approved;
- include employer/statutory obligations and any fixed salary;
- include founder selling and onboarding time;
- update the contribution and cash forecast from settled invoices, refunds and actual payouts.

The source fallback rates (25% first payment / 10% up to six renewals) could materially exceed the one-time 10% scenario. They must not be silently substituted into the model or promised externally.

## 15. Source-of-truth references

- DOC/17 — Production Readiness: deployed application, migrations, payment and operational evidence.
- DOC/22 — Egypt 5-Salon Pilot & Founder-Led Growth Playbook: ICP, qualification, activation, CRM and pilot go/no-go.
- DOC/23 — Modular Workspace Module Catalog: current customer-facing feature selection and billing model.
- DOC/24 — Egypt Commercial Pricing Strategy: price-validation and paid-feature sales approval.
- DOC/26 — Egypt Unit Economics & 12-Month Operating Model: scenario economics and CAC assumptions.
- DOC/27 — Egypt Organic-First Marketing Channel Plan: acquisition channels, lead funnel and paid-media gates.

Relevant source areas reviewed on main:
- config/sales.php
- app/Domain/Sales/Services/CaptureSalesReferral.php
- app/Domain/Sales/Services/RecordSalesCommission.php
- app/Http/Controllers/Platform/PlatformSalesController.php
- app/Domain/Sales/Models/SalesRepresentative.php
- app/Domain/Sales/Models/SalesLead.php
- app/Domain/Sales/Models/SalesCommission.php
- database/migrations/2026_12_04_180000_create_sales_representatives_table.php
- database/migrations/2026_12_04_180100_create_sales_leads_table.php
- database/migrations/2026_12_04_180200_create_sales_commissions_table.php
- tests/Feature/SalesManagementTest.php

Where this policy conflicts with actual production configuration, a signed agreement, accounting requirements or verified payment behavior, stop and reconcile the differences before making a promise or payout.

## Commission controls and Finance payout ledger — source implementation update (2026-12-07)

The current main source now includes:
- Effective-dated global commission policy versions for acquisition rate, renewal rate, renewal count/window, referral attribution window, and payment-source eligibility.
- Optional per-representative acquisition and renewal rate overrides. Empty override fields inherit the effective global policy.
- A policy snapshot on each newly earned commission so later policy edits do not rewrite historical earned rates/rules.
- Subscription and Workspace Feature Invoice eligibility switches. Feature Invoice commissions default to **disabled** and must not be enabled until Feature Billing production release and signed commercial terms are in place.
- A Finance payout ledger that can allocate a full or partial amount against selected commission items, records representative/currency/method/reference/notes/actor/time, and preserves the remaining balance for later settlement.
- Historical rows already marked paid are migrated into legacy payout records, retaining the former payout reference in migration notes.
- Duplicate payment accrual and duplicate payout references are protected by database uniqueness and row locking; payouts cannot mix representatives or currencies.

**Also implemented:** an optional read-only representative portal. Access is explicitly enabled by a sales administrator, and the representative links an account only after registering and verifying the exact email stored on their CRM record. The portal exposes only that representative's own leads, commission entries and recorded payouts. It does not grant platform administration or tenant/workspace access. Disabling portal access or deactivating the representative revokes subsequent requests.

**Also implemented:** Finance-controlled positive manual payables for a representative (bonus, reimbursement, performance reward or another approved item), with description, amount, currency, audit event and full/partial settlement through the same external payout register. These remain separate from commission accruals and cannot change historical commission rules. The representative portal displays manual payable entries and their paid/outstanding balances.

**Still not included:** automated bank/mobile-wallet transfer, payroll, negative clawback/deduction entries, or manager/team override commission. Post-payout refunds create an auditable Finance review marker rather than an automatic recovery transfer. Manual payables require a documented approval and accounting review.

**Historical release note — superseded:** at the time this paragraph was written, the sales release was source-only and had not yet passed exact-SHA CI. The sales-related schema migrations were subsequently applied as part of the 2026-12-12 production release (DOC/33). This does not prove commission backfill, Finance UI E2E, legal approval or an external transfer.

**Commercial approval remains separate from technical controls.** The source fallback rates remain the existing 25% first qualifying payment and 10% renewals (maximum six within six months), unless the effective-dated policy or a representative override changes them. These are technical defaults, not a signed compensation agreement. Production environment overrides and the deployed runtime values must be checked before communicating a rate to a representative.


## Representative policy history and historical accrual — source update (2026-12-08)

The source now supports an effective-dated policy history per representative. Each version includes acquisition and renewal rates, renewal count and period, attribution window, eligible payment sources, effective start/end and mandatory reason. A representative version takes precedence over legacy per-representative rate overrides and the effective global policy. The earned commission stores a snapshot of the actual effective representative/global policy IDs and values.

The referral cookie lifetime, referral capture and manual workspace-to-lead attachment use the representative's effective attribution window. When no representative-specific policy exists, global policy and legacy rate overrides remain the compatibility fallback.

The `bookresa:backfill-sales-commissions` command is dry-run by default. It requires an explicit date window and `--execute` before it creates any missing commission records. It uses the normal commission accrual service, which applies the policy effective on each payment date, payment-source eligibility, refund net amount, renewal window/count and current representative status. It only finds already-attributed non-lost leads; it does not invent historical referral attribution. Inactive representatives are skipped and must be reviewed against their agreements separately before any manual correction.

New pending migration:
- `2026_12_08_000004_create_sales_representative_commission_policies.php`.

The latest application CI passed on deployed application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` (858 passed, 1 skipped, 5,340 assertions). The schema release is complete, but backup restore, representative portal/Finance UI E2E and commission backfill remain open. Do not run the backfill in production before reconciling candidate payment history, attribution and signed representative terms. Feature Invoice eligibility remains off unless the effective policy and approved commercial terms explicitly enable it.


## Consolidated Finance payout workflow — source implementation update (2026-12-08)

The Finance payout screen now selects commission accruals and manual representative payables together into one payout request. A payout remains limited to one representative and one currency, supports partial allocations and uses row locks plus reservations to prevent duplicate allocation.

For manual external transfers, the Finance maker records the executed transfer reference, method, actual transfer time, notes and a private PDF/JPG/PNG proof. Proof download is permission-controlled. A different Finance user must review it; the maker cannot review their own request. Only an approved request updates commission/payable paid balances.

A rejected proof moves to `requires_correction`; its allocated amounts remain reserved until the original submitter uploads corrected evidence and resubmits. It does not silently release an already-transferred amount for another payout. All request, review, correction and approval actions are audited.

New pending migration:
- `2026_12_08_000005_add_sales_payout_review_and_proof.php`.

Important boundary: this workflow records and reviews an external transfer; it does not initiate bank or wallet transfers. A real automatic payout requires a separately enabled provider API, secure beneficiary data, real test credentials, webhook verification and end-to-end sandbox approval. The provider adapter must remain disabled until those conditions are met.
