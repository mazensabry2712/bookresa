# BookResa — Industry-Based Modular Commercial Catalog & Pricing Control

## Current implementation and production checkpoint — 2026-12-12

The application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` passed CI [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) and is deployed on Hostinger. The production release applied the industry base-price, per-industry module-price association, trial-access rule, commercial catalog version/publication-history and global module-pricing version/publication-history migrations. Migration-history rows reached 101; see DOC/33.

This is a schema and deployment milestone only. It does not establish approved production prices, actual catalog publication, public self-serve industry onboarding/hosted checkout, live invoice records, real Kashier settlement or legal/Finance approval. Industry-catalog rollback-as-new-version, where not present in the current source implementation, remains a source-level gap and must be checked against DOC/15 before being marked complete.


**Decision status:** Approved product direction captured from founder requirements  
**Decision date:** 2026-12-08  
**Document role:** Canonical product and technical design for industry-based subscription pricing  
**Implementation status:** The catalog, pricing engine, industry eligibility, customer quote preview and mandatory industry-base invoice lifecycle are implemented in GitHub main with focused automated regression coverage. This is source-code status only; production prices, migration deployment, live Kashier E2E and commercial release readiness remain separate gates.  
**Related references:** DOC/00, DOC/01, DOC/07, DOC/15, DOC/17, DOC/23, DOC/24 and DOC/31

This document defines the intended BookResa commercial model. It supersedes earlier descriptions that treated individual paid-feature selection without a mandatory industry base subscription as the final customer-facing pricing model. Existing entitlement and feature-billing code remains a reusable technical foundation, but the target customer billing journey must follow this document.

## 1. Product decision at a glance

BookResa is not intended to sell a fixed list of conventional Starter, Team, Pro or Enterprise packages. It sells a configurable workspace whose commercial starting point is the business industry.

Every new paid workspace must have:

1. One active business industry (business type).
2. A mandatory base subscription price defined for that industry.
3. The essential modules configured for that industry and included in its base subscription.
4. The option to select eligible additional modules.
5. One calculated regular/list total for the selected configuration.
6. A final selling price that the Super Admin can control for the configured industry/module group, including a fixed final-price override or a discount.
7. One consolidated billing amount for the base subscription and selected paid add-ons.

The base industry price is mandatory. Choosing no additional modules does not remove or waive it. A zero-price base is allowed only as an explicit Super Admin-approved complimentary or promotional configuration, never as an accidental consequence of missing price data.

The customer does not choose a predefined plan. The customer chooses an industry and, where available, the additional modules needed by the business.

## 2. Commercial model and price calculation

### 2.1 Required components

| Component | Meaning | Customer rule |
|---|---|---|
| Industry base subscription | The required recurring starting price for the selected business type | Always applies to a new paid workspace, even when no add-ons are selected |
| Industry essential modules | Modules selected by the Super Admin as part of that industry's base capability | Included in the base price; the customer cannot remove required modules |
| Optional add-on modules | Additional capabilities allowed for that industry | The customer chooses which ones to add; each has an effective price or an explicit free/admin-only rule |
| Regular/list total | Base price plus the list prices of all selected paid add-ons | Displayed as the undiscounted reference amount |
| Group selling price | A final amount or discount configured by the Super Admin for an industry/module combination or defined catalog offer | This determines the amount the customer is charged |
| Invoice total | The final selling price plus any separately approved tax/adjustment | Must match checkout and the immutable invoice snapshot |

### 2.2 Calculation

For a workspace configuration:

- BasePrice = active base subscription price for the selected industry.
- AddOnTotal = sum of effective prices for selected, billable add-on modules.
- RegularTotal = BasePrice + AddOnTotal.
- FinalPrice = matching Super Admin group-price override or configured discount result; otherwise RegularTotal.
- AmountDue = FinalPrice plus any separately approved taxes or invoice adjustments.

Illustrative example only:

| Component | Amount |
|---|---:|
| Salon base subscription | EGP 500 |
| Inventory add-on | EGP 100 |
| Branches add-on | EGP 150 |
| Regular total | EGP 750 |
| Super Admin configured final group price | EGP 500 |
| Customer saving | EGP 250 |
| Customer amount due | **EGP 500** |

The EGP 500 / EGP 750 values are examples, not approved production prices.

The individual module prices remain intact for catalog valuation, reporting and future configurations. Setting a group final price does not rewrite the underlying base price or module prices.

### 2.3 Price presentation

When FinalPrice is lower than RegularTotal, the customer-facing UI must show:

- RegularTotal as the crossed-out reference price.
- The discount amount and, where useful, percentage.
- FinalPrice prominently as the actual amount payable.
- The billing period and currency beside both prices.

When FinalPrice equals RegularTotal, do not show a discount. If an explicitly configured final price is higher than RegularTotal, show it as a custom selling price without inventing a discount or saving.

The checkout, payment request, invoice, subscription summary and Super Admin financial views must all use the same final amount. Never calculate the displayed discount only in the browser.

## 3. Super Admin catalog and pricing authority

The Super Admin is the owner of the commercial catalog. The administrative interface must expose the following controls.

### 3.1 Industry management

For each business industry, the Super Admin can:

- Create, edit, activate and deactivate the industry.
- Manage its localized name, description, key and display order.
- Set its mandatory base subscription price.
- Set its currency and billing period.
- Define its essential/included modules.
- Define which additional modules are available for selection.
- Mark modules as unavailable for that industry.
- Configure an industry-specific price for a module when it differs from the global default.
- Configure group pricing and final selling prices for valid module combinations or catalog offers.
- Set effective dates and whether a price change applies to new workspaces only or to eligible future renewals.

Deactivating an industry must block new registrations into it. Existing workspaces must not lose access or have financial terms changed silently. Their migration to another industry, if allowed, requires an explicit workflow and audit trail.

### 3.2 Global module catalog

For each module, the Super Admin can:

- Create and maintain its key, localized name, description, icon and display order.
- Activate or globally disable it.
- Define its default/global price, currency and billing period when it is a paid module.
- Restrict the module to supported industries.
- Configure whether it is essential/included, optional paid, optional free, admin-granted only, or unavailable for each industry.
- Maintain versioned prices and effective dates.
- View existing tenant selections and entitlements before making a change that could affect active customers.

A module can be essential in one industry and a paid add-on in another. For example, inventory may be included for one vertical and optional/paid for another. A global module price is only the fallback when no active industry-specific price override exists.

### 3.3 Per-industry module pricing

For a paid optional module, resolve its price in this order:

1. Active price override for the selected industry, currency and billing period.
2. Otherwise, the active global/default module price for the same currency and billing period.
3. If neither exists, the module is not purchasable in that industry until the Super Admin configures a valid price.

The catalog must not silently treat a missing price as zero. A free module must have an explicit free/included rule or an administrative grant.

### 3.4 Group final-price control

The Super Admin must be able to control the total price of the industry plus selected module group—not only the individual module prices.

The catalog should support:

- An exact group/bundle final-price override for a defined industry and module combination or configured catalog offer.
- A fixed-amount discount.
- A percentage discount.
- An explicit start/end date, active state and applicable currency/billing period.
- A clear preview of RegularTotal, selected modules, discount, FinalPrice and customer savings before saving the rule.

For a given offer, one final-price method must be resolved deterministically. A fixed group FinalPrice takes precedence over percentage/fixed discounts. Do not stack multiple discounts unless the Super Admin explicitly configures and previews an allowed stacking policy.

If the selected configuration matches an exact group-price rule, use that rule. Otherwise use the applicable industry-level discount rule, if any; if no rule applies, charge RegularTotal.

A workspace-specific negotiated price can be added as a separately permissioned capability later, but it must not be confused with the shared catalog group price. The first release must at minimum support Super Admin control over the industry/module group price requested here.

### 3.5 Price changes and versioning

Every price or eligibility change must have an effective date and a clear application policy. The Super Admin must be able to distinguish:

- New workspaces only.
- New workspaces and future renewals after the effective date.
- A specific approved customer migration or exception, if such a workflow is later implemented.

Do not change an already-issued invoice, paid period, or historical price snapshot when the catalog is edited. Existing customers must not receive silent retroactive price changes. Any renewal repricing must follow a disclosed policy and the configured effective date.

### 3.6 Audit and access control

Audit at least:

- Who created or edited an industry, module, price, inclusion rule, eligibility mapping or group-price rule.
- Previous and new values.
- Currency, billing period, effective date and scope.
- Whether the change applies to new workspaces, future renewals or a defined offer.
- Who granted free/admin access or changed a workspace's commercial exception.

Only appropriately authorized platform roles may manage catalog and pricing. Workspace owners can select eligible add-ons, but cannot modify catalog prices, industry base prices, discounts or their own final price.

## 4. Workspace registration and customer journey

### 4.1 New registration

1. The user chooses an active business industry.
2. BookResa resolves the industry's required base price and commercial configuration.
3. The workspace receives the essential modules configured for that industry.
4. The customer sees the included modules and the optional modules available in that industry.
5. The customer may select additional modules.
6. BookResa calculates RegularTotal and applies the matching Super Admin group-price/discount rule.
7. The customer sees RegularTotal, the discount (when applicable), FinalPrice, currency and billing period before confirming.

The industry base subscription is mandatory even if the customer selects no optional module.

### 4.2 Fourteen-day onboarding trial

The existing 14-day onboarding trial is retained as an activation/trial mechanism, not as a permanent zero-price base subscription.

The intended customer experience is:

- The workspace receives its industry base capability during the trial.
- The customer can evaluate eligible add-on modules under the approved trial-access rules.
- The trial does not erase the base subscription or permanently make it free.
- At the end of the trial, the first consolidated invoice includes the mandatory industry base subscription plus the paid add-ons still selected and eligible for billing.
- If no add-ons are selected, the base subscription is still billed after the trial, according to the approved industry price.
- If the Super Admin explicitly grants a free period or discount, that must be represented as an auditable administrative decision rather than an accidental zero price.

The existing production trial dates and current trial implementation must continue to be verified separately in DOC/17. This section defines the target commercial behavior; it does not certify that the target invoice flow is already implemented.

### 4.3 Selecting or removing add-ons later

The workspace owner can add or request cancellation of eligible add-ons from the Feature Catalog. The UI must show the effective date and any price impact before confirmation.

The product/finance release decision must explicitly choose whether an addition is billed immediately, prorated or starts at the next cycle. Cancellation timing must be consistent with the invoice and entitlement periods. Do not silently assume a proration policy.

## 5. Unified billing and invoice requirements

The target billing model is one workspace subscription total composed of the industry base subscription and the workspace's paid add-ons.

### 5.1 One consolidated invoice

One billing cycle invoice must include:

- The mandatory industry base subscription line.
- One line for each paid add-on due for that cycle.
- The applicable group discount/final-price adjustment.
- Approved taxes and other separately identified adjustments.
- The final amount due.

A workspace with no selected add-ons still receives the base subscription invoice after its trial/complimentary period ends.

All components in a consolidated invoice must have a compatible currency and billing period. The first commercial release should prevent a mixed-currency or mixed-cycle configuration from being combined into one invoice unless a later design explicitly supports it.

### 5.2 Immutable financial snapshot

At invoice issuance, preserve at minimum:

- Workspace and business industry identifiers, names and relevant catalog version.
- Base price, currency and billing period.
- Each selected module key/name, effective price, currency and billing period.
- Regular subtotal before discounts.
- Group-price rule or discount identifier and immutable rule snapshot.
- Discount type, amount and percentage where applicable.
- Final amount due and tax breakdown.
- Issue/due dates, invoice number, idempotency key and provider/payment references.

Editing the catalog later must not alter an issued invoice, completed payment, historical invoice PDF/receipt or an already-paid period.

### 5.3 Payment and entitlement fulfillment

- The server resolves prices and eligibility from trusted database records; never trust client-submitted amounts.
- Checkout uses the final invoice amount, not a client-side calculation.
- Paid add-on entitlements activate only after verified server-side payment reconciliation.
- A failed, pending, mismatched or unverified payment must not grant paid access.
- Duplicate webhook/return delivery must not issue duplicate invoices, collect the same amount twice or duplicate entitlements.
- Refund, chargeback, cancellation, suspension and renewal behavior must preserve financial traceability and be covered by tests.
- The existing hosted Kashier flow may be reused after verifying the target invoice/payable model. Off-session automatic card collection must not be claimed unless it is separately implemented and verified.

## 6. Technical architecture direction

The existing domain entities are a foundation, not a complete implementation of this pricing decision.

| Domain concept | Existing foundation | Required target responsibility |
|---|---|---|
| Industry | BusinessType / business_types plus versioned business_type_prices | Active industry and effective mandatory base price, currency, period, complimentary exception and new-workspace/renewal scope |
| Module catalog | Module / modules | Global module definition and availability |
| Industry eligibility | business_type_module_rules, module_business_types and business-type module defaults | Explicit per-industry classification: essential/included, optional paid, optional free, admin-only or unavailable; explicit industry rules govern new customer catalog/entitlement decisions |
| Global module price | module_prices | Versioned default price by module/currency/period |
| Industry-specific module price | business_type_module_prices and workspace_feature_selections.business_type_module_price_id | Optional effective override; selected source is retained in the selection and invoice-line price snapshot |
| Group pricing | business_type_price_rules and WorkspaceConfigurationPricingService | Effective fixed-final-price, fixed-discount or percentage-discount rule for an exact industry/module configuration or industry default |
| Workspace selection | WorkspaceFeatureSelection | Persist selected add-ons and their effective price snapshots |
| Billing account | WorkspaceFeatureBillingAccount | Own the combined base subscription and add-on billing relationship |
| Invoice | WorkspaceFeatureInvoice / lines | Include the base industry subscription, add-ons and group discount in one consolidated invoice |
| Access | TenantModuleEntitlement | Grant/revoke access based on included rules, explicit grants and verified paid invoice settlement |
| Audit | activity_log / AuditLogger | Trace every catalog, price, group rule and grant mutation |

Initial source migrations have introduced business_type_prices, business_type_module_rules, business_type_module_prices and business_type_price_rules, plus the optional business_type_module_price_id reference on workspace_feature_selections. These are implemented on GitHub main and described in DOC/03. They have not been verified as applied in production. Do not create duplicate tables or relationships when extending the current domain.

### 6.1 Pricing engine

One server-side pricing service must be the single source of truth for:

- Industry base price resolution.
- Module eligibility and classification.
- Global and per-industry module-price resolution.
- Selected add-on validation.
- Regular/list total calculation.
- Group final-price and discount resolution.
- Final amount, savings and a complete pricing snapshot.

The WorkspaceConfigurationPricingService is the source of truth for quote calculation and is used by the Super Admin quote simulator, customer workspace-configuration preview and the industry-base invoice generation path. It validates the industry/base price, optional module eligibility, effective global/industry prices and one non-stacking group rule. The paid add-on selection service independently revalidates the selected price record inside a transaction and captures its source in an immutable snapshot. GenerateWorkspaceFeatureInvoice resolves the applicable renewal base price, composes the mandatory base line with eligible add-ons, applies the resolved group-price adjustment and persists immutable invoice snapshots. This source flow is covered by tests; public signup/onboarding is not yet wired to a self-serve catalog checkout, and production/provider validation remains outstanding.

### 6.2 Entitlement rules

- Essential modules are enabled from the workspace's industry configuration and cannot be removed by the workspace owner.
- Optional free modules require an explicit free catalog policy or entitlement.
- Optional paid modules require a paid entitlement backed by a verified invoice/payment, unless an authorized Admin Grant applies.
- Admin Grants remain separate from customer purchases and must be auditable.
- A globally disabled module cannot be newly selected or granted through ordinary catalog flows. Emergency handling for customers already using it must preserve records and follow a controlled migration.
- Industry-specific availability and entitlement checks must be enforced server-side on every protected operation, not only by hiding menu items.

## 6.3 Historical implementation checkpoint — 2026-12-09 (superseded by 2026-12-12 release)

The following engineering capabilities are implemented on GitHub main and covered by focused source tests:

- Versioned per-industry base prices, including effective dates, currency/period, application scope and explicit complimentary reasons.
- Per-industry module availability rules and runtime entitlement precedence for Included, Optional Paid, Optional Free, Admin Only and Unavailable; core modules remain Included.
- Effective per-industry module price overrides with global fallback for unmatched currency/period combinations.
- Group pricing rules for exact module configurations or industry defaults, with fixed final price, fixed discount or percentage discount and deterministic non-stacking resolution.
- Super Admin Commercial Catalog Studio screens to manage base prices, industry module rules, price overrides and group rules, plus read-only quote simulation.
- Read-only customer workspace configuration preview with server-calculated base, selected add-ons, regular total, final amount, discount, savings and module line prices.
- Paid add-on selection revalidates effective pricing and retains global-versus-industry price source in immutable selection and invoice-line snapshots.
- Trial initialization captures the applicable industry base-price snapshot, included-module set and trial boundary when an effective industry price exists; the workspace billing account is created even with no selected add-ons.
- GenerateWorkspaceFeatureInvoice issues a mandatory industry_base line after the applicable trial/complimentary period, including a base-only invoice with no add-ons. It resolves renewal pricing independently from new-workspace-only or time-limited complimentary offers.
- A combined invoice contains the industry base, selected paid add-ons and resolved group-price adjustment; invoice issuance uses consistent currency/period checks, immutable snapshots and idempotency keys.
- Verified settlement reconciles the complete invoice amount/currency before fulfilling paid add-ons and base-included modules. Duplicate settlement is idempotent; full refunds reverse the entitlements issued by that invoice.
- Invoice grace/overdue handling updates base subscription status and the workspace subscription gate; included-module access is suspended/recovered through the base entitlement lifecycle.
- Regression tests cover base-only invoices, complimentary renewal boundaries, group final-price calculation, idempotent issuance/settlement, amount/currency mismatch, included-module fulfillment, overdue suspension, refunds and tenant isolation.

This is not a production-ready commercial release:

- Production base prices, currencies and billing periods are not configured or approved; the 2026-12-08 read-only audit found no module prices or live feature-billing records.
- The schema migrations extending workspace feature billing and adding industry/catalog/global-price publication history were applied in the 2026-12-12 production release; see DOC/33. Their presence does not prove live commercial data or a successful paid workflow.
- Public signup/onboarding is not yet a self-serve industry configurator or checkout. The public Pricing route is intentionally non-promotional, remains noindex and stays out of the sitemap until a real catalog is published.
- Real Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund E2E, actual Hostinger scheduler execution and restore drill remain unverified.
- Tax/VAT presentation, partial refunds/chargebacks, mid-cycle proration, cancellation timing, price-change notice and existing-trial migration require explicit product/finance/legal decisions.
- Draft, validation, preview, independent approval, controlled publish and immutable publication history are implemented in source and CI-verified. Industry-catalog rollback-as-new-version remains a source gap; live production price publication remains unapproved.

Do not treat source implementation, tests or table existence as approval to collect live money.
## 7. Legacy plan and public pricing transition

The legacy Plan/Subscription domain may remain for the existing 14-day trial, historical records and already-started payment reconciliation while the commercial model is migrated.

It must not remain the source of public commercial packages after the industry-based catalog is released.

The public pricing route remains non-promotional/noindex until an approved industry catalog is published. The 2026-12-09 source change that removes legacy Plan cards and keeps the page noindex was included in the 2026-12-12 deployed application release; a separate Pricing-route/browser smoke result is not claimed.

### Production audit findings — 2026-12-08

The following read-only production checks were completed while documenting this decision:

- Ten module records exist: six core modules and four registered optional modules.
- All ten modules currently have pricing mode included_only.
- module_prices contains zero records.
- tenant_module_entitlements contains zero records.
- workspace_feature_billing_accounts, workspace_feature_selections, workspace_feature_invoices and workspace_feature_invoice_lines each contain zero records.
- The module registry therefore does not yet contain configured commercial add-on prices or live feature-billing activity.
- Four legacy Plan records exist. Plan 1 is the 14-day system trial and has the two observed trial subscriptions. Plans 2, 3 and 4 have no linked subscriptions in the audited production data.
- The exact public pricing query returned legacy plans 2, 3 and 4 because they were active and did not carry the system-trial key. They appeared as arbitrary plan cards on the public pricing page.
- This was the 2026-12-08 production/source audit finding. It is corrected in current GitHub main source as described above; production exposure remains subject to deployment and post-release verification.
- The activity log records administrative creation/update events for plans 2, 3 and 4. Their current display names/descriptions are placeholder-like and are not approved commercial offers.

Do not delete historical Plan, Subscription, ModulePurchase, invoice, payment, entitlement or audit data as part of this redesign. Do not manually change production plan/module prices as a shortcut. Retire the legacy public plan-card path through a tested application release and preserve the 14-day trial behavior.

## 8. Implementation phases and acceptance criteria

### Phase A — Industry catalog administration

- Super Admin can activate/deactivate industries.
- Super Admin can set a mandatory base price, currency and billing period per industry.
- Super Admin can configure the industry's essential modules.
- Super Admin can configure optional free, optional paid, admin-only and unavailable modules.
- Module global and per-industry prices are versioned and effective-dated.
- A module can be essential in one industry and paid/unavailable in another.
- All changes are audit logged.

### Phase B — Group pricing and price engine

- Super Admin can configure a fixed final price for an industry/module combination.
- Super Admin can configure fixed or percentage discounts where allowed.
- The system calculates RegularTotal, discount/savings and FinalPrice consistently.
- Exact group rules have deterministic precedence and cannot stack unintentionally.
- Missing prices cannot silently become free.
- Currency and billing-period conflicts are rejected before checkout.
- Price previews match the server-resolved amount.

### Phase C — Customer onboarding and catalog

- Selecting an industry automatically applies its mandatory base subscription.
- Essential modules are shown as included and cannot be removed by the customer.
- Only active, eligible add-ons for the selected industry are offered.
- Customer selections affect the regular subtotal and final group price correctly.
- The customer sees the final selling price and any real discount before confirmation.
- The fourteen-day trial remains available under the approved eligibility rules.

### Phase D — Unified invoice and lifecycle

- The first post-trial invoice includes the industry base subscription even when no add-ons are selected.
- Selected paid add-ons appear as separate invoice lines.
- The group discount/final-price adjustment is visible and immutable.
- Renewal invoices use the applicable effective pricing policy.
- Add-on additions/cancellations use the approved effective-date/proration policy.
- Payment reconciliation, refunds, failed payments, duplicate events and idempotency are tested.
- Paid entitlements only activate after verified settlement.

### Phase E — Super Admin and customer experience

- Super Admin can inspect a workspace's industry, included modules, selected add-ons, regular total, applied group-price rule, final price, invoices and entitlements.
- The public Pricing page no longer exposes legacy arbitrary plan records.
- Workspace owners can see what is included, what is optional, and what the workspace pays.
- Arabic/English, RTL/LTR, mobile layouts and accessible price comparisons are tested.

## 9. Required test matrix

At minimum, automate these scenarios:

1. New workspace in each active industry receives the correct mandatory base price and essential modules.
2. A workspace with no add-ons still receives the correct base invoice after the trial/complimentary window.
3. Optional module eligibility differs correctly by industry.
4. A module included in one industry is not charged there but can be paid in another industry.
5. Per-industry module price overrides the global default only for the intended industry.
6. Missing or expired module price blocks paid selection rather than silently setting a zero amount.
7. Exact group final price overrides the regular subtotal and shows the mathematically correct saving.
8. Percentage and fixed discounts calculate correctly and do not stack unless explicitly allowed.
9. A higher custom final price is never presented as a discount.
10. Checkout, invoice, payment and workspace billing summary all use the exact same final amount.
11. Changing catalog prices does not modify an issued invoice or historical payment.
12. New-workspace-only price changes do not silently reprice existing workspaces.
13. Future-renewal repricing follows its effective date and customer-notice policy.
14. A failed/pending/unverified payment cannot activate a paid add-on.
15. Duplicate settlement events do not duplicate invoices, charges or entitlements.
16. Admin Grants remain distinguishable from paid purchases and preserve existing invoices.
17. Cross-tenant attempts cannot view or change another workspace's catalog selections or financial records.
18. Legacy trial records remain usable through the transition; arbitrary legacy plans are not rendered as public offers.
19. Disabling an industry blocks new signups without silently revoking existing customers' access.
20. Every pricing and catalog administration action records actor, scope, old/new values and effective date.

## 10. Product and finance decisions still required

The product direction is approved, but these operating details must be explicitly settled before commercial launch:

- Which billing periods are allowed per industry at launch (monthly only, or monthly and annual).
- Whether the base price and selected add-ons must always share one billing period and currency in the first release. The recommended first-release rule is yes.
- Whether new catalog prices apply only to new workspaces or also to future renewals, including notice timing.
- Whether add-ons added mid-cycle are billed immediately, prorated or start at the next cycle.
- Whether the Super Admin group-price rule is scoped to exact module combinations, a named catalog offer or a broader industry-level promotion. The rule must be explicit and previewable.
- Trial eligibility, whether selected paid add-ons remain available throughout the trial, and the first invoice timing.
- Grace period, overdue/dunning, cancellation, refunds, partial refunds and chargebacks.
- Applicable taxes, VAT display and legal invoice requirements for Egypt and any later market.
- Whether a workspace-specific negotiated price exception is required in the first release or can wait.

Until the required payment, legal, operational and production gates are complete, the presence of catalog/billing tables or passing CI is not authorization to collect live money.

## 11. Terminology

| Term | Definition |
|---|---|
| Industry / Business Type | The business category selected by a workspace |
| Base Subscription | Mandatory recurring starting charge for an active industry |
| Essential / Included Module | A module included in the industry's base capability |
| Add-on Module | An optional module selected by the workspace |
| Regular Total | Base price plus the regular prices of selected paid add-ons |
| Group Price Rule | Super Admin rule that sets a final group price or discount |
| Final Price | Actual catalog selling price after the applicable group rule |
| Invoice Total | Final amount due after separately approved taxes/adjustments |
| Admin Grant | Audited no-charge entitlement, distinct from a customer purchase |

This document is the source of truth for the intended industry-based commercial pricing model. DOC/15 tracks implementation, DOC/17 tracks production evidence, DOC/23 tracks module and entitlement foundations, and DOC/24 tracks market research and price hypotheses.

## 12. Premium administration and commercial growth layer

DOC/31 defines the premium capabilities that extend this model: Catalog Studio with draft/preview/publish and rollback, editable Smart Configuration Recipes, Build Your Business Workspace, advanced pricing safeguards, CRM-linked Custom Offers, module dependency/conflict rules, metered capacity add-ons, safe industry switching and Pricing Intelligence. These capabilities are roadmap requirements, not current implementation claims. DOC/30 remains authoritative for base subscription, module eligibility, regular total, group final price, invoice amount and immutable billing rules; DOC/31 governs the premium experience around them.

## 13. Customer-facing Smart Bundles — clarification (2026-12-12)

The commercial presentation decision is recorded in [DOC/35 — Commercial Model & Smart Bundles](35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md).

A **Smart Bundle** is a named, curated, industry-eligible selection of optional add-ons. It is a customer-facing configuration shortcut, not a new subscription/plan engine. It must use the same server-side quote and group-pricing calculation defined in this document.

The existing BusinessTypePriceRule / business_type_price_rules implementation supports exact module-configuration or industry-default pricing rules, including fixed final price and discounts. That capability is the pricing mechanism; it does not, by itself, provide a complete named bundle offer catalog, localized marketing content, bundle discovery/picker, recommendation or customer selection workflow. Those remain a distinct product/UI implementation requirement unless later verified by code and acceptance tests.

For the first customer release, one bundle selection resolves to one exact add-on configuration and one matching group-price rule. The price rule applies to the complete quote configuration (mandatory industry base plus selected billable add-ons), not only the add-on subtotal. No discount stacking or duplicate module billing is permitted. If a customer changes the selected module set, the server recalculates and applies only a rule matching the changed configuration.

Do not create a second pricing engine or publish a bundle before its industry eligibility, constituent workflows, versioned offer definition, exact group rule, quote/invoice parity and financial terms are validated. DOC/35 defines the packaging and launch decision; this document remains authoritative for financial calculation and invoice invariants.
