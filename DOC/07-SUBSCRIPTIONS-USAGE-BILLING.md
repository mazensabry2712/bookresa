# BookResa — Legacy Subscription, Usage and Current Feature Billing

## Current billing release note — 2026-12-12

The 2026-12-12 production release at `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` applied the nine pending migrations, including the industry base-price, module-price association, trial-rule and catalog/global-pricing version/publication-history schema. The production migration-history count is 101.

The 2026-12-08 read-only production audit had found the four workspace feature-billing tables empty. The new release verifies migration application/schema presence only; it does not establish that paid invoices, real customer selections, a public industry configurator, hosted checkout, Kashier collection, automatic off-session renewal, or live paid entitlements are operating end to end. Do not publish unapproved live prices or activate paid collections before Finance/legal and provider acceptance.

Current limitations remain: the owner manually starts hosted checkout for open invoices; off-session automatic card charging is not implemented. Tax/invoice policy, grace/dunning, chargebacks and partial-refund policy need approval and provider-tested behavior.


## Target commercial model — 2026-12-08

DOC/30 is the authoritative target model. A workspace must have a mandatory base subscription price for its selected industry, plus any paid add-ons it selects. The Super Admin controls industry base prices, included/optional/unavailable modules, global and industry-specific module prices, and final group pricing/discounts. The target invoice combines the base subscription and add-ons. The 14-day onboarding trial is retained; the base price becomes due after the applicable trial even with no add-ons, unless an explicit complimentary exception applies.

The consolidated invoice path now supports both the mandatory industry base subscription and selected paid add-ons, including the resolved group-price adjustment and immutable line snapshots. Base-only post-trial invoicing, settlement-gated entitlement fulfillment, grace/overdue and full-refund behavior are implemented in source and covered by focused tests. Public self-serve onboarding, production pricing, Kashier sandbox E2E, scheduler verification and finance/legal policies remain open. See DOC/30 for the full rules and acceptance criteria.

## Revenue and implementation status

- **Current customer-facing billing path:** individual Feature Catalog selections and one consolidated invoice per workspace/billing cycle. The Plan/Subscription domain below is retained for the 14-day trial, historical billing records and backward compatibility; it is not the new customer-facing package purchase flow.
- **Unique-customer usage:** the app measures unique customer count and over-limit count. At the audited baseline, `CalculateSubscriptionUsage` sets `additionalCustomerPriceMinor = 0` and `usageChargeMinor = 0`, and the current plan-admin save path stores `additional_customer_price_minor = 0`. The current Plan Admin UI explicitly says additional-customer surcharges are replaced by booking commissions. Older specification text describing a per-customer surcharge is stale relative to this current product direction; do not reactivate that surcharge unless explicitly re-approved.
- **Booking commissions:** a separate monthly booking policy is implemented in code on main: 1,000 free qualifying bookings per workspace/calendar month by default, then a 10% default rate on eligible bookings. The booking policy has its own independent enable switch, off by default, and immutable per-booking policy allocations. Online payments reconcile to the allocation; cash events are recorded in a separate cash ledger. This policy is not a customer surcharge and is not proof that any commission has been collected or deployed to production. See DOC/15, DOC/17 and DOC/21.
- Optional premium modules and any future fee models require explicit product approval and verified accounting/collection paths.

Do not combine unique-customer usage counts with booking counts, and do not present a planned surcharge or commission as collected revenue.

## Existing workspace Feature Billing implementation baseline — 2026-12-07 (superseded as commercial model by DOC/30)

- The six core modules are included in the workspace capability; an owner does not buy a base package to keep core booking operations.
- Eligible Free features can be activated directly from the Feature Catalog.
- Paid features are selected individually. Each selection snapshots its module, effective price, amount, currency and billing cycle.
- One workspace billing account groups all due paid selections into one consolidated invoice. Live paid selections must share one currency and billing period.
- The existing 14-day onboarding trial is preserved. The first paid-feature invoice is scheduled after the active trial ends.
- Invoice lines retain the price snapshot used at issue time. Later catalogue edits do not alter an issued invoice.
- Invoice issuance and overdue marking run through the scheduled workspace feature-invoice command. Cancellation finalization is a separate scheduled command.
- Invoice checkout uses the existing PaymentService/Kashier integration with WorkspaceFeatureInvoice as the payable. Verified webhooks and signed returns synchronize settlement and grant paid feature entitlements.
- Invoice generation is recurring, but off-session automatic card collection is not implemented. The Workspace Owner starts hosted checkout for each open invoice.
- Feature cancellation at period end prevents future invoice lines while preserving the paid access window. Super Admin free grants override future paid renewal without deleting existing invoices.
- Production read-only verification on 2026-12-08 found the workspace feature-billing tables present and all current migration files recorded as Ran; the feature-billing account, selection, invoice and invoice-line tables were empty. This is schema verification only; live invoice/checkout E2E and scheduler execution remain unverified. See DOC/15, DOC/17, DOC/23 and DOC/30.


## Plan
- price
- currency
- billing period
- included customer limit (for unique-customer metering and customer-creation policy)
- active state
- enabled modules

The legacy `additional_customer_price_minor` column remains in stored plan/subscription data, but it is currently written as zero and is not an active pricing control.

Platform pricing is managed in a platform-only admin area. Plan edits affect future subscriptions; existing subscriptions retain their pricing snapshots.

## Subscription
- tenant
- plan
- start/end
- status
- payment status
- payment metadata
- pricing snapshot

A trial subscription does not imply a successful payment. Its payment status remains pending until a real subscription-payment flow is completed.

Statuses: Trial, Active, Expired, Suspended, Cancelled.

## Customer usage
Count unique customer profiles inside the tenant, not bookings.

`additional_customers = max(current_unique_customers - included_limit, 0)`

This is a usage meter. The extra-customer price and usage charge are zero; do not apply additional_customers × additional_customer_price as a payable charge. The separate monthly booking commission counts qualifying bookings, not unique customer profiles, and uses its own monthly counter/allocation.

## Pricing snapshots
Historical billing stores the exact inputs used for the charge. Future plan edits cannot change historical billing.

## Upgrade
Behavior must be explicit and testable. MVP may use a fixed-period policy; advanced proration can be added later.

## Downgrade
Recommended default: effective at the next billing boundary. Existing customers are never deleted.

Over-limit policy can allow additional customer profiles or restrict creation of new customer profiles; this does not activate a surcharge in the current runtime.

Current BookResa defaults:
- customer limit policy: `allow_overage`
- usage warning threshold: 75% of the included customer limit

The strict `block_new_customers` policy is supported for tenants that want creation blocked at the limit.

## Owner visibility
Display current customers, included limit, additional count and subscription base-price details. The owner billing dashboard also exposes usage history, scheduled plan changes and cancellation/re-activation state. The extra-customer usage charge is currently zero and must not be presented as a payable surcharge.

## Admin controls
Plan price, included limit, billing period and enabled modules. The current Plan Admin does not expose an additional-customer price field and saves the legacy field as zero.

## Correctness
Billing must be deterministic, auditable and idempotent against duplicate jobs/events.


## Lifecycle policy

- Cancellation is scheduled at the current period boundary; access remains available until `end_at`.
- A scheduled cancellation can be reactivated before the boundary.
- Plan changes are scheduled for the next billing boundary through `next_plan_id` and `plan_change_effective_at`; customers are never deleted because of plan limits.
- Expiry is deterministic: Trial/Active subscriptions with `end_at <= now` become Expired.
- The expiry command is scheduled hourly and uses overlap protection.
- Renewal is explicit in the MVP: an Expired subscription can be renewed using its scheduled next plan (or current plan) and is reset to payment pending before a new subscription payment settles it.
- A paid Active subscription is usable only after its subscription payment is Paid. A Trial subscription remains usable during the trial window.


## Relationship to booking commissions

Subscription usage is measured in unique customer profiles; the monthly commission allowance must be measured in qualifying bookings. These are separate dimensions and must not reuse each other's limits or counters. The monthly booking policy now uses a separate per-workspace/month counter and immutable booking allocation on main; it does not derive the allowance from included_customer_limit. Cash and online bookings are counted, while their money paths remain separate. The extra-customer surcharge stays disabled and must not be reintroduced as a second customer-based charge.

## Subscription payment

Paid plans use the shared provider-neutral payment core with a `Subscription` payable. The Business subscription payment is separate from customer booking payments.

The configured payment provider is resolved by the application container. The domain checkout service depends on the `PaymentGateway` contract, while the infrastructure binding selects the active provider (Kashier for the current MVP).

For Kashier, the hosted Payment Session is created through `POST /v3/payment/sessions`; the returned `sessionUrl` is the checkout destination. The server verifies the payment session and also accepts signed server-to-server webhook notifications. The subscription payment is idempotent per tenant/provider/subscription.

Lifecycle entitlement rules remain:
- Trial: usable during the trial period without requiring a paid subscription payment.
- Active + Paid: usable.
- Active + Pending/Failed/Cancelled/Refunded payment: not usable.
- Expired/Suspended/Cancelled subscription: not usable.

## Optional feature billing and legacy compatibility — current source

The module entitlement foundation is separate from the base workspace subscription:
- `included_only` modules are resolved from the usable subscription pricing snapshot (with legacy plan-module fallback for null snapshots);
- `free` modules require an active `free_catalog` entitlement;
- `paid` modules require an active `paid_addon` entitlement;
- `admin_only` modules require an active administrative grant;
- an active `admin_grant` is checked before the mode decision and can override the mode, subject to global activation and business-type eligibility.

`module_prices` stores currency, period, amount in minor units and an effective date window. `tenant_module_entitlements` stores source/status, dates, optional amount/currency/period, price snapshot and a unique reference.

**Implemented in current source:** workspace feature selections, consolidated workspace invoices and invoice lines, hosted Kashier checkout, signed webhook/return settlement, paid entitlement fulfilment, cancellation at period end and Admin Grant renewal override. The old standalone ModulePurchase checkout route redirects to Features & Billing, but ModulePurchase records and settlement remain for historical payments. **Still open:** production migration/release, real sandbox E2E, tax/legal invoice policy, grace/dunning, partial refunds/chargebacks, add-on reporting and verified scheduler execution.

Base subscription lifecycle and existing booking commission remain separate from optional-module entitlements. See DOC/23.
