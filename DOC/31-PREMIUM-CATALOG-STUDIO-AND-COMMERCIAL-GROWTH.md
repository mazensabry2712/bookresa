# BookResa — Premium Catalog Studio, Smart Workspace Builder & Commercial Growth Layer

## Current delivery and production boundary — 2026-12-12

The source release `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` passed CI [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) and is deployed to Hostinger. Nine migrations completed, including commercial-catalog and global module-pricing version/publication-history schema. The exact release record and evidence boundary are in DOC/33.

Do not confuse the deployed schema or a CI-tested Catalog Studio capability with a published commercial catalogue. Production base prices/module prices still require Finance approval and configuration; public self-serve onboarding/hosted checkout, real Kashier E2E, scheduler/restore proof and broader release acceptance remain open. Smart Recipes, CRM-linked Custom Offers, dependency/conflict intelligence, metered capacity, safe industry switching and pricing intelligence remain roadmap items unless separately verified in source.


**Decision status:** Product expansion approved for documentation and roadmap planning  
**Decision date:** 2026-12-08  
**Document role:** Canonical premium experience and commercial-control supplement to DOC/30  
**Implementation status:** GitHub main contains the Catalog Studio control surface; server-backed customer quote preview; mandatory industry-base plus paid-add-on invoice lifecycle; detached catalog capture, canonical checksums and validation; draft-only editing for base prices, module availability, industry-specific module prices, and group-price add/replace/deactivate; read-only workspace/renewal impact replay; and independent maker/checker approval. Full CI run 3508 passed on the latest pricing-governance code (833 passed, 1 skipped, 5,110 assertions). This is source-level implementation, not production release approval. Still open: platform-wide global module-price versioning/approval, controlled publication/monitoring/rollback, public onboarding/hosted checkout of the final configuration, Smart Configuration Recipes, CRM-linked Custom Offers, module dependencies/conflicts, metered capacity products, safe industry switching, commercial intelligence, approved production prices/migrations, finance/legal review and real Kashier E2E. Legacy direct-write catalog controls remain separate from Draft editing and need explicit operational restriction or retirement before broad commercial use.
**Primary reference:** DOC/30 — Industry-Based Modular Commercial Catalog & Pricing Control  
**Related references:** DOC/15, DOC/17, DOC/20, DOC/22, DOC/23, DOC/24 and DOC/29

This document turns the premium and creative product ideas into a coherent BookResa capability roadmap. It extends the approved industry-based commercial model; it does not replace it.

The commercial foundation remains mandatory:

**Industry → Mandatory Base Subscription → Industry Essential Modules → Customer-Selected Add-ons → Regular Total → Super Admin Group Price / Discount → Final Selling Price → Consolidated Invoice.**

The premium layer makes this model easier to configure, sell, explain, govern and expand. It must not reintroduce fixed Starter/Team/Pro packages as the required purchase model.

## 1. Product vision

BookResa should become a configurable vertical SaaS platform in which:

- The Super Admin can assemble and publish industry catalogs without changing application code for every new industry.
- Each industry has its own mandatory base subscription price and a deliberate set of included, optional and unavailable modules.
- Module prices can vary by industry.
- The Super Admin can price a complete industry/module configuration, not just individual line items.
- A workspace owner can build the operating setup needed by the business and understand the final recurring amount before accepting.
- Sales can prepare controlled, trackable commercial offers for qualified prospects.
- The product can explain module compatibility and recommend useful configurations.
- Capacity and usage products can be introduced later with accurate metering and predictable customer billing.
- The Super Admin can see commercial performance without changing prices based on unverified or noisy data.

The quality bar is a premium, explainable, auditable commercial product—not a collection of manual price exceptions.

## 2. Catalog Studio — the Super Admin workspace

### 2.1 One control center

Create a Catalog Studio as the central Super Admin experience. It should organize the commercial catalog into clear work areas:

1. Industries.
2. Global Modules.
3. Industry Module Configuration.
4. Base Subscription Pricing.
5. Global and Industry Module Pricing.
6. Group Pricing and Promotions.
7. Smart Configuration Recipes.
8. Custom Offers.
9. Catalog Versions and Publish History.
10. Commercial Analytics.

The first release may use separate screens under one coherent navigation structure; it does not need to force every capability into one oversized form.

### 2.2 Industry builder

For each industry, Super Admin can manage:

- Localized name, description, icon and display order.
- Active/inactive state and public onboarding visibility.
- Mandatory base price, currency and billing period.
- Essential modules included in the base subscription.
- Optional free modules.
- Optional paid modules.
- Admin-only modules.
- Modules unavailable for that industry.
- Industry-specific module price overrides.
- Group-price rules and promotions.
- Smart configuration recipes available as suggestions.
- Effective date and published catalog version.

A module may have a different classification in different industries. For example, inventory may be included for one industry, optional-paid for another, and unavailable for a third.

Deactivating an industry prevents new registrations into it. It must not silently disable existing workspaces, remove data or change their current commercial terms.

### 2.3 Global module studio

For each module, Super Admin can manage:

- Stable technical key.
- Localized name, description and customer-facing value statement.
- Icon, category, display order and status.
- Global availability.
- Default price by currency and billing period.
- Industry-specific price overrides.
- Industry eligibility.
- Essential/optional/free/paid/admin-only/unavailable classification per industry.
- Dependencies, conflicts and compatibility requirements.
- Setup requirements and whether the module is customer self-service or requires platform onboarding.
- Commercial notes and support readiness.

The technical module key is immutable after use in production. A display-name change must not break entitlement, billing, reporting or historical invoices.

### 2.4 Draft, preview, publish and rollback

Catalog changes should follow a controlled publishing lifecycle:

**Draft → Validation → Preview → Approval (where required) → Publish → Monitor → Roll back (when safe).**

A draft must not affect customer pricing, onboarding or existing workspaces.

Before publishing, the system should show:

- Added, edited, disabled and repriced industries/modules.
- Old and new base prices.
- Old and new module prices.
- Eligibility and dependency changes.
- Group-price and promotion changes.
- Workspaces that could be affected.
- New-workspace price impact.
- Future-renewal impact, if the configured policy permits it.
- Validation errors and warnings.

Validation must block invalid publication, including:
- An active industry without a valid mandatory base price.
- An optional paid module without an effective price.
- A mandatory module that is globally disabled or not eligible.
- A module dependency cycle.
- Conflicting active group-price rules with no deterministic precedence.
- A price/currency/billing-period combination that cannot be invoiced.
- A change that would silently revoke current customer access.

Every published catalog version must be immutable and identifiable. A rollback creates a new version based on the previous configuration; it must not rewrite old invoices or erase audit history. Publishing a new version does not retroactively alter an issued invoice or paid service period.

Critical price changes may require a second administrator's approval under a configurable maker/checker policy. At minimum, record the preparer, approver, publisher, timestamps and affected scope.

## 3. Smart Configuration Recipes — recommendations, not fixed plans

### 3.1 Purpose

Give customers a simpler starting point without returning to compulsory predefined packages.

A Smart Configuration Recipe is a saved suggestion for an industry and business goal. It is not a subscription plan and does not have independent entitlement authority.

Examples of recipe labels:
- Start with online bookings.
- Run a full salon operation.
- Manage a growing team.
- Prepare for multiple locations.
- Manage classes and memberships.

These names are examples only. Each recipe must contain a transparent list of modules and a price preview generated by the same server-side pricing engine as the normal catalog.

### 3.2 Recipe behavior

- Super Admin creates, edits, orders, activates and deactivates recipes per industry.
- A recipe may highlight recommended modules and explain why they are useful.
- The customer can inspect every included, optional and excluded module.
- The customer can add or remove any optional module allowed for the industry.
- The mandatory base subscription and essential modules cannot be removed.
- The recipe is not a discount unless a separate approved group-price rule or offer explicitly grants one.
- The customer must see the regular total and final selling price after all selections are resolved.

The product must never describe a recipe as a fixed package, hide an optional charge inside it, or make a recommendation look mandatory.

### 3.3 Recommendation intelligence

Start with deterministic rules controlled by Super Admin. For example, a business that selects inventory may be shown a recommendation for a compatible retail-sales capability if it is actually available.

Later, recommendations may use aggregate adoption and customer behavior. Recommendations must remain explainable, optional and based only on permitted product data. Do not use an AI recommendation to invent a capability or to silently add a paid module.

## 4. Build Your Business Workspace — premium customer configurator

### 4.1 Experience

Use a guided experience named **Build Your Business Workspace** rather than a conventional package-selection page.

Suggested steps:

1. Choose an active business industry.
2. Review the required base subscription and essential modules.
3. See eligible optional modules grouped by value or category.
4. Select the additional modules needed.
5. Review dependencies and conflicts.
6. Preview the regular total, group discount and final price.
7. Review the trial, billing cycle and payment terms.
8. Confirm the configuration and continue registration.

This may be a focused wizard or a responsive single-page configurator. Keep the journey fast and do not ask for module decisions before the customer understands the business value.

### 4.2 Real-time server-backed price preview

As the customer changes selections, display:

- Mandatory industry base subscription.
- Essential modules included in the base.
- Selected paid add-ons and their effective prices.
- Optional free modules.
- Dependencies that are included or required.
- Regular total before group pricing.
- Applied price rule and genuine savings, if any.
- Final amount payable.
- Currency and billing period.
- Trial end and first invoice timing.

The browser may provide a responsive preview, but the server must calculate and validate the authoritative amount. Recalculate again on confirmation and checkout. Never accept an amount, discount or module price submitted by the browser.

### 4.3 Clear price communication

The customer must understand the difference between:

- Included in the base subscription.
- Selected as a paid add-on.
- Free by explicit catalog policy.
- Granted free by an administrator.
- Temporarily available during the trial.
- Not available for this industry.

Show the undiscounted regular total crossed out only when the valid final price is lower. Show the discount amount and percentage only when mathematically accurate. If a custom final price is higher than the regular total, do not show a crossed-out amount or claim a saving.

A customer should never discover the mandatory base price, a dependency charge, a billing-period mismatch or an add-on charge only after reaching payment.

## 5. Advanced Pricing Studio — rules, precedence and safeguards

DOC/30 defines the base pricing formula. This section expands its operational controls.

### 5.1 Price tools

Super Admin may use:

- Mandatory base price per industry.
- Global default module price.
- Industry-specific module price override.
- Fixed amount discount.
- Percentage discount.
- Exact group/module-combination final price.
- Time-limited promotion.
- New-customer-only promotion.
- Custom Offer final price.
- Explicit complimentary/admin grant.

Every rule must declare scope, currency, billing period, eligible industry, included module configuration, activation dates, expiry, customer eligibility and combination policy.

### 5.2 Deterministic pricing precedence

Resolve one commercial result in a documented order:

1. A valid, accepted, unexpired Custom Offer explicitly linked to the workspace/registration and matching its locked configuration.
2. An active exact industry/module-group final-price override.
3. An active applicable industry promotion.
4. Otherwise the regular total calculated from the mandatory base price and selected module prices.

The selected rule and reason must be visible in the Super Admin preview and captured in the pricing snapshot.

A Custom Offer is not allowed to override module eligibility, required modules, currency compatibility, taxes or security checks. It changes the approved commercial amount only.

### 5.3 Discount stacking

The default policy is no stacking.

- One final-price mechanism is selected for a given checkout.
- Exact fixed group FinalPrice takes precedence over percentage/fixed discount rules for the same configuration.
- A promotion cannot be applied twice through both a recipe and a checkout.
- Two active rules with equal priority and overlapping scope must be rejected at publish time or resolved by an explicitly configured priority.
- A free/admin grant is not a discount or payment.
- A final amount cannot be negative.
- A discount cannot exceed the regular total unless the Super Admin explicitly creates an auditable complimentary configuration.
- Customer savings must be calculated from the same currency and billing period.

### 5.4 Pricing guardrails

- Missing base prices or paid module prices block publication/checkout; they never silently become zero.
- Prices use integer minor units.
- Currency and billing period must be consistent for the first-release consolidated invoice.
- Tax is calculated and displayed separately according to an approved finance/legal policy.
- Price changes are effective-dated and versioned.
- Existing issued invoices and paid periods are immutable.
- Renewal repricing follows an explicit published policy and customer-notice requirement.
- Never use a crossed-out reference price unless it was a real configured regular price for the exact same configuration, currency and billing period.

## 6. Custom Offers — controlled sales proposals

### 6.1 Offer use case

Allow an authorized Super Admin or approved Sales role to prepare a commercial offer for a qualified prospect without creating a permanent global price change.

An offer may include:

- Target industry.
- Base subscription.
- Selected add-on modules.
- Regular total.
- Fixed discount, percentage discount or explicit final selling price.
- Final amount and claimed saving.
- Billing period and currency.
- Trial/complimentary terms if explicitly permitted.
- Valid-from and expiry timestamps.
- Customer/prospect or CRM lead reference.
- Offer owner, notes and approval status.
- Offer terms and any restrictions.

### 6.2 Offer lifecycle

**Draft → Reviewed/Approved → Sent → Viewed → Accepted / Rejected / Expired / Revoked.**

An accepted offer may be used only once for the intended workspace/registration and only for the locked configuration, unless the offer explicitly defines a permitted variation.

The acceptance must revalidate:
- offer expiry and status;
- industry and module eligibility;
- price and discount policy;
- currency and billing period;
- current catalog safety constraints;
- whether the offer has already been redeemed.

If the catalog changes after an offer is sent, preserve the offer snapshot. The acceptance policy must explicitly state whether the sent offer remains valid until expiry or must be refreshed after a critical eligibility/security change. A price snapshot never forces BookResa to allow a globally disabled or unsafe module.

### 6.3 Secure links and CRM attribution

- Use a high-entropy, unguessable acceptance token; store a hash rather than the raw bearer token.
- Support expiry, one-time redemption, revocation and resend.
- Do not place customer secrets or private CRM notes in the URL.
- Confirm the recipient/lead and show the full offer before acceptance.
- Record who created, approved, sent, viewed and accepted/rejected the offer.
- Attribute acceptance and resulting paid conversion to the appropriate lead and sales owner.
- Do not auto-create a paid subscription from a simple page view.

### 6.4 Maker/checker

For offers beyond configurable discount or amount thresholds, require an independent approver. The offer creator must not approve their own offer when the policy requires separation.

## 7. Module Dependencies, Bundles and Compatibility Graph

### 7.1 Dependency model

Some modules require another capability, conflict with a different module, or need a prerequisite configuration.

Support relationships such as:
- Requires module X.
- Conflicts with module Y.
- Recommended with module Z.
- Available only when industry A and operational requirement B are met.
- Requires platform setup or manual activation.

The examples above are relationship types, not a claim that any current BookResa modules already have these dependencies.

### 7.2 Rules

- Validate the dependency graph for cycles before publishing.
- A required dependency already included in the base must not be charged again.
- If a dependency is optional-paid, explain its price before it is selected or charged.
- Do not silently add a paid module.
- If a conflict exists, explain why the combination is unavailable and show safe alternatives.
- Removing a required prerequisite must either block the removal or require explicit confirmation of the dependent module's impact.
- Entitlements and every protected server-side action must validate the effective configuration; UI hiding alone is insufficient.

### 7.3 Bundles are not fixed plans

A module bundle may group compatible add-ons for easy selection or apply a group price. It must remain an editable catalog configuration and must not become a forced fixed plan.

The same module may be part of several recipes or bundles, but the invoice must charge it once per applicable billing period. Bundle discounts must not duplicate or stack with another rule accidentally.

## 8. Capacity and Usage Add-ons — future metered monetization

Capacity add-ons are a later commercial layer, separate from feature modules.

Possible examples:
- Additional staff seats.
- Additional branches/locations.
- Additional storage.
- WhatsApp message-credit bundles.
- AI assistant usage credits.
- Additional resource capacity.

These are product proposals, not currently approved or sellable capacities. A registered branches module does not prove that branch capacity metering exists.

### 8.1 Safe billing model

Before monetizing a usage unit, implement a reliable meter with:
- precisely defined billable event and unit;
- tenant ownership and server-side event source;
- idempotency key and immutable usage ledger;
- billing-window boundaries and timezone policy;
- correction/reversal procedure;
- quota and remaining-balance calculation;
- audit and reporting.

For the first release, prefer explicit prepaid capacity bundles or hard limits over surprise overage charges.

### 8.2 Customer protections

- Show included allowance, purchased capacity, consumed amount and remaining balance.
- Notify the owner at configurable thresholds such as 70%, 85% and 100%.
- Define whether the system blocks, pauses or asks the owner to buy more at the limit.
- Do not incur third-party messaging or AI costs beyond an approved limit without an explicit policy.
- Do not charge an overage unless the customer has accepted that exact overage policy.
- Keep usage charges separate from the industry base and module prices in the invoice.

### 8.3 Meter integrity

Never meter from browser counters or client-submitted totals. Events must be emitted by trusted backend operations, deduplicated, attributable to a tenant and reconcilable to a usage ledger. Usage corrections must not overwrite history.

## 9. Industry Switching — safe business-type migration

A workspace may eventually change its business type. Treat this as a migration, not a simple dropdown update.

### 9.1 Preflight preview

Before confirmation, show:
- Current and target industry.
- Current base price and target base price.
- Current essential modules and target essential modules.
- Add-ons that remain eligible.
- Modules that become optional, included, unavailable or incompatible.
- Data/workflow impact.
- Any required setup or customer action.
- New regular total, applied group price and final amount.
- Effective date and billing impact.

### 9.2 Execution safeguards

- Preserve all workspace data by default.
- Do not delete bookings, customers, services, staff, invoices or history because a module is no longer included.
- Do not silently revoke a paid entitlement or remove access to a currently paid period.
- Require explicit confirmation and permission.
- Apply the new industry and access configuration atomically where possible.
- Keep an auditable migration record with before/after snapshots and actor.
- Define a safe rollback/compensation strategy before allowing the change.
- Apply any price difference only at the disclosed effective date and according to the renewal/proration policy.
- If data cannot be safely mapped, block the switch and require support-assisted migration.

### 9.3 Future enhancement

A guided mapping assistant may recommend how current services, staff, resources and modules map into the destination industry. Any automated mapping must be previewed and approved by the workspace owner. AI must never migrate or delete business records autonomously.

## 10. Revenue and Pricing Intelligence

Provide a read-only commercial intelligence area for Super Admin and authorized Finance roles.

### 10.1 Useful views

- Active workspaces by industry.
- Base subscription revenue by industry.
- Add-on revenue by module and industry.
- Regular total versus final selling price.
- Average discount value and percentage.
- Most frequently selected modules.
- Module attach rate by industry.
- Recipe selection and modification patterns.
- Custom Offer sent, viewed, accepted, expired and converted funnel.
- Renewal, cancellation and paid-feature churn trends.
- Revenue by catalog version, promotion and sales owner.
- Trial-to-paid conversion when the definitions and source events are verified.

### 10.2 Metric definitions and controls

- Distinguish billed, paid, refunded, overdue and voided amounts.
- Do not equate invoice issuance with collected cash.
- Separate BookResa subscription revenue, booking payments collected for businesses, booking commissions, payment-provider fees and third-party messaging/AI spend.
- Define currency handling before combining revenue. Do not sum different currencies without a sourced exchange-rate policy.
- Exclude internal/demo/test workspaces where identified by an approved rule.
- Use tenant-isolated, aggregate reporting by default; do not expose customer personal data in pricing analytics.
- Allow drill-down only for roles with the necessary workspace/finance permissions and a legitimate operational reason.
- Every chart must show its period, currency, filters and metric definition.

### 10.3 Recommendations, not autonomous pricing

The intelligence layer may suggest:
- a module with strong adoption in an industry;
- a configuration that customers commonly combine;
- a price point to test;
- a discount that appears unusually deep;
- a promotion that has low conversion.

It must not change prices, publish offers, change entitlements or renew subscriptions automatically. All commercial changes remain explicit Super Admin actions with audit and preview.

## 11. Premium UX and visual language

The experience should feel like a polished SaaS product, not an administrative CRUD form.

### 11.1 Super Admin design

- Clear split between catalog configuration and live customer impact.
- Industry overview cards showing status, base price, included modules and add-on count.
- Module catalog with search, category filters, status, pricing mode and industry availability.
- Module editor with global price and industry overrides visible together.
- Visual dependency graph or a clear prerequisite/conflict panel.
- Group-price simulator that lets an admin select an industry and modules, then previews RegularTotal, applied rule, discount and FinalPrice.
- Draft/publish history with change comparison and approval state.
- Affected-workspace count and renewal impact before a change is published.
- Audit history available from each industry, module, pricing rule and offer.

### 11.2 Workspace customer design

- Guided Build Your Business Workspace experience.
- Essential modules shown as included, not as checkboxes that can be removed.
- Optional modules presented with concise value, price and compatibility.
- Categories and recommendations to avoid an overwhelming catalog.
- Sticky order summary on desktop and a compact bottom summary on mobile.
- Live, accessible price breakdown with a clear billing period.
- Clear explanation of trial and first invoice timing.
- Arabic-first readiness for Egypt, complete RTL, English LTR, keyboard accessibility, mobile and desktop.

### 11.3 Microcopy principles

Use transparent language:
- Included in your industry subscription.
- Optional module.
- Required to enable this feature.
- Not available for this industry.
- Regular price.
- Discount.
- Final price.
- First invoice after trial.

Avoid misleading phrases such as "free" when a feature is only temporarily accessible during a trial, or "save" when the final price is not actually lower than a valid regular price.

## 12. Security, permissions and commercial governance

- Only authorized platform roles manage industry/module configuration, price publishing, discounts and group prices.
- Separate catalog editing, discount approval and finance review where business risk requires it.
- Workspace owners can only select eligible modules and accept offers intended for their workspace.
- All price calculations are server-side.
- Never trust module IDs, prices, totals, discount amounts, currency or entitlement state submitted by the browser.
- Enforce tenant scope on selections, quotes, invoices, usage meters and analytics.
- Use idempotency for offer acceptance, invoice generation, usage events and payment reconciliation.
- Require reason and actor for administrative grants and customer-specific exceptions.
- Protect offer tokens, private sales notes and customer data.
- Log before/after configuration, actor, approver, version, timestamp, effective window and affected scope.
- Preserve published catalog versions and financial snapshots.
- A catalog rollback must not reverse completed invoices, paid service periods or verified payment events.
- No automation or AI agent may publish a price, grant an entitlement, accept an offer, charge money or switch an industry's configuration without an authorized human action.

## 13. Suggested domain architecture

These are conceptual responsibilities, not mandatory table names. Inspect and extend the existing schema before introducing new tables.

| Domain service / concept | Responsibility |
|---|---|
| CatalogVersion | Draft/published catalog version, version comparison and rollback |
| IndustryCatalog | Industry status, base price and industry module rules |
| ModuleCatalog | Module metadata, global availability and technical identity |
| IndustryModulePolicy | Included/optional/free/paid/admin-only/unavailable rules |
| EffectiveModulePrice | Global fallback and per-industry effective price resolution |
| ModuleDependencyGraph | Prerequisites, conflicts and compatible combinations |
| WorkspaceConfigurator | Validates the customer's industry and module selections |
| SmartConfigurationRecipe | Editable suggested module combinations; not an entitlement or fixed plan |
| PricingEngine | Authoritative base/add-on/regular/group-price/final-price calculation |
| GroupPriceRule | Versioned fixed final price or approved discount rule |
| CustomOffer | CRM-linked, expiring, approved offer and one-time redemption |
| WorkspaceFeatureSelection | Persisted workspace-selected paid add-ons and lifecycle |
| UsageMeter / UsageLedger | Trusted metered capacity/consumption and immutable usage history |
| IndustrySwitchAssessment | Preview and controlled migration between industries |
| WorkspaceBillingAccount | Owns consolidated workspace billing relationship |
| WorkspaceFeatureInvoice / InvoiceLine | Immutable base, add-on, discount, tax and adjustment lines |
| TenantModuleEntitlement | Effective module access and source |
| PricingAnalytics | Aggregated invoice-, payment- and selection-based metrics |

A key architectural decision is required for unified invoices: the current feature invoice line model was built around paid feature selections. Do not fabricate a fake add-on selection for the mandatory base subscription or group discount merely to fit that shape. Review the existing foreign keys and lifecycle, then extend the invoice-line abstraction or introduce a generalized charge-line structure that can safely represent:
- base subscription charge;
- paid module add-on;
- group discount / final-price adjustment;
- approved tax or adjustment;
- future usage/capacity charge.

Keep each line attributable and immutable. The total of invoice lines must reconcile exactly to the invoice total and provider payment amount.

## 14. Delivery roadmap

The premium layer must not jump ahead of production safety and the first commercial billing foundation.

### Stage 0 — Release and safety gates

- Complete current queue/scheduler operational work and full production recovery/restore checks.
- Verify feature-billing application, migration, scheduler and live payment behavior.
- Complete Kashier sandbox matrix and invoice/refund policy.
- Confirm legal/tax/terms and support readiness.
- Keep live paid-feature collection closed until approved.

### Stage 1 — Commercial Catalog Foundation

- Industry base-price administration.
- Industry-specific essential/optional/free/paid/admin-only/unavailable module policy.
- Global and per-industry module pricing.
- Server-side PricingEngine.
- Regular total, group final price and discount rules.
- Versioned catalog with draft, preview, validation and publish.
- Audit, approval and effective-date controls.
- Unified base-plus-add-on invoice and immutable financial snapshots.

### Stage 2 — Customer Workspace Builder

- Build Your Business Workspace journey.
- Included-module clarity and optional add-on selection.
- Smart Configuration Recipes.
- Dependency/conflict explanation.
- Server-backed price preview and final confirmation.
- Public Pricing page redesigned around active industries and approved catalog data.

### Stage 3 — Sales and Offer Experience

- CRM-linked Custom Offers.
- Offer approval and expiry.
- Secure one-time acceptance and redemption.
- Sales attribution and conversion tracking.
- Offer price snapshots and consistent checkout/invoice behavior.

### Stage 4 — Expansion Controls

- Module dependency graph and reusable bundles.
- Industry switching preview and controlled migration.
- Capacity/usage add-ons only after trusted metering and customer protections.
- Customer-facing usage balances and threshold notifications.

### Stage 5 — Commercial Intelligence

- Pricing and catalog performance analytics.
- Attach-rate, offer-funnel, discounts and retention views.
- Explainable recommendations.
- Human-approved pricing experiments; no autonomous price changes.

## 15. Acceptance criteria

The premium catalog layer is not complete until tests and operational evidence demonstrate:

1. Super Admin can create and edit an industry with a mandatory base price.
2. Super Admin can assign a different module classification to the same module in different industries.
3. A module can have a global price and a distinct effective industry price.
4. Missing prices block paid selection and do not become zero.
5. Draft catalog changes do not affect customers before publishing.
6. Publish validation catches invalid prices, missing required modules, dependency cycles and overlapping ambiguous rules.
7. A catalog version records actor, approver, publisher, date and complete configuration.
8. Rollback publishes a new version and does not rewrite invoices.
9. A Smart Configuration Recipe suggests modules but the customer can edit all optional selections.
10. Essential modules cannot be removed from the selected industry's required configuration.
11. The customer configurator shows the mandatory base price even when no optional module is selected.
12. Price preview, server confirmation, checkout and invoice all resolve the same amount.
13. A fixed group final price of EGP 500 on a valid EGP 750 configuration shows EGP 750 crossed out, EGP 250 saving and EGP 500 due.
14. A final price higher than the regular total does not show a false discount or saving.
15. Fixed and percentage discounts cannot stack unless an explicit policy allows it.
16. A Custom Offer expires, can be revoked, and cannot be redeemed twice.
17. A Custom Offer is bound to its intended workspace/configuration and does not override module safety eligibility.
18. A module dependency already included in the base is not charged twice.
19. A required paid dependency is disclosed before confirmation.
20. Conflicting modules are blocked with a clear explanation.
21. Usage events are tenant-scoped, server-generated, idempotent and immutable.
22. Customers receive configured usage warnings and are not charged unapproved surprise overages.
23. Industry switching shows the complete module and price impact before confirmation.
24. Industry switching preserves business data and current paid periods.
25. Pricing analytics separates issued, paid, overdue, refunded and voided amounts.
26. Analytics never mixes currencies without an approved conversion policy.
27. Workspace users cannot read or mutate another workspace's offers, module selections, usage or invoices.
28. Price publishing, discounts, offers, grants and industry switches are audit logged.
29. Arabic/English, RTL/LTR, mobile/desktop and accessibility behavior passes QA.
30. Every commercial capability has automated regression coverage and production release evidence before live use.

## 15.1 Historical implementation checkpoint — 2026-12-09 (superseded by 2026-12-12 source/release)

### Implemented on GitHub main

The first operational slice of Catalog Studio and the workspace pricing experience is now present in source:

- Super Admin can create/deactivate versioned industry base-price records with currency, billing period, effective dates, application scope and explicit complimentary reason.
- Super Admin can classify each module per industry as Included, Optional Paid, Optional Free, Admin Only or Unavailable.
- Super Admin can create effective industry-specific module-price overrides; the customer catalog uses the override for matching currency/period and the global default for unmatched combinations.
- Super Admin can create fixed final-price, fixed-discount and percentage-discount rules for exact module configurations or the industry default.
- A central server-side WorkspaceConfigurationPricingService calculates mandatory base, selected optional modules, regular total, one matching group rule, final amount, discount/adjustment and savings.
- A read-only Super Admin quote simulator and a read-only customer workspace-configuration preview use that service.
- The paid add-on selection flow captures the correct global/industry price reference and source in its immutable selection snapshot; invoice lines retain the source.
- Industry availability is enforced in the workspace catalog, entitlement service, free activation, paid add-on selection, legacy direct purchase guards and verified invoice fulfillment.
- Trial initialization captures the industry base snapshot and included-module set; the account is created even if no add-ons are selected.
- The consolidated invoice lifecycle supports mandatory industry-base-only invoices, paid add-ons and group-price adjustments, with immutable line snapshots and idempotent issuance.
- Verified payment settlement validates the whole invoice amount/currency before fulfilling base and paid add-on entitlements; overdue/grace handling and full-refund reversal are covered by source tests.
- New Catalog Studio mutations are permission-protected, effective-dated, audited and deactivated rather than deleted.

Historical source CI on 2026-12-09: GitHub Actions run 48194963413 — 801 passed, 1 skipped, 4,763 assertions. The later application release `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` passed CI [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) with 858 passed, 1 skipped and 5,340 assertions.

### Not implemented / not a live commercial release

- Industry catalog rollback-as-new-version and publication monitoring/reconciliation remain open. Industry publication itself is now implemented in source with independent approval, locked revalidation, atomic projection, immutable publication events and superseding of the previous Published version. Do not confuse source publication capability with actual live publication of an approved price book.
- Platform-wide global module-price versioning, separate approval and rollback-as-new-version are implemented in source and CI-verified. Actual production price configuration and a live approved publication remain open.
- Complete customer onboarding and hosted checkout for the final industry/module/group-price configuration. A server-backed quote preview exists, but the full public acceptance and live payment journey remains a release task.
- Smart Configuration Recipes, CRM-linked Custom Offers and one-time redemption, module dependency/conflict graph and bundles, trusted capacity/usage metering, safe industry switching, and read-only Pricing Intelligence.
- The 2026-12-08 audit found no module-price, tenant-entitlement or feature-billing rows. The nine pending schema migrations were applied in the 2026-12-12 production release (DOC/33), but this did not configure or approve actual base/add-on prices or create a successful paid customer journey.
- Real Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund E2E, production scheduler evidence, backup restore drill, and finance/legal approval for tax, refunds, chargebacks and the platform funds flow.
- Legacy direct-write Catalog Studio forms remain a separate live-writing path. Before broad commercial use, explicitly restrict/retire those paths or label and authorize them as controlled emergency operations so administrators do not confuse them with Draft-only editing.

Do not enable live commercial collection until approved production prices, reviewed migrations, controlled publication, the customer checkout journey, provider E2E, scheduler/restore evidence and finance/legal policy are complete. DOC/15 is the implementation checklist and DOC/17 is the production/release evidence source.

### Trial access policy — 2026-12-09

The 14-day workspace trial now follows the industry catalog instead of granting every active module:

- The shared system trial plan is no longer mutated per workspace and no longer receives every active module.
- New trial subscriptions capture the industry-included module set in their immutable pricing snapshot and grant only those modules.
- If an industry has no configured base-price snapshot, the trial falls back to active core modules only.
- Optional Paid modules remain selectable during trial, but access is locked until billing unless Super Admin explicitly enables **Allow during 14-day trial** for that exact industry/module rule.
- The policy defaults to off, is available only for Optional Paid rules, and is audited with the industry rule change.
- An approved trial add-on receives temporary entitlement ending at the trial boundary; the selected price remains captured for the first consolidated invoice.
- Existing active subscriptions and previously captured trial snapshots are not rewritten by this change.

The applicable schema migrations were applied in the 2026-12-12 release (DOC/33). This does not prove a real Kashier settlement/refund E2E, scheduler execution, configured live prices or completion of finance/legal gates.

## 16. Decisions still required

Before implementation of later stages, explicitly decide:

- Whether all industries use monthly billing initially or may use annual billing from launch.
- Whether an exact group price is attached to a reusable catalog offer, exact module combination, or both.
- Whether offers remain honored until expiry after a catalog version changes, except for security/eligibility changes.
- Maximum discount thresholds and which offers require independent approval.
- Whether workspace-specific negotiated recurring pricing is required in the first release.
- Whether module additions are billed immediately, prorated or start next cycle.
- Whether usage products are prepaid bundles, hard caps or approved postpaid overages.
- What happens at usage limit: warn, block, pause or ask the owner to purchase more.
- Industry-switch timing, current-period treatment, data mapping and rollback.
- Trial eligibility and whether add-ons are trial-enabled for every industry.
- Tax/VAT, legal invoice content, cancellations, refunds, chargebacks and dunning.
- Which roles may view detailed pricing analytics and CRM-linked offers.

Do not invent prices for these capabilities. DOC/24's Egyptian market anchors remain research hypotheses until separately approved and configured.

## 17. Terminology

| Term | Meaning |
|---|---|
| Catalog Studio | Super Admin control center for industries, modules, pricing, offers and publication |
| Catalog Version | Immutable published snapshot of industry/module eligibility and pricing rules |
| Smart Configuration Recipe | Editable suggested combination of modules; not a fixed commercial plan |
| Workspace Builder | Customer journey for selecting an industry and configuring optional modules |
| Regular Total | Mandatory industry base price plus selected add-on list prices |
| Group Price Rule | Super Admin rule setting a group final price or approved discount |
| Final Price | Actual amount payable after the applicable offer/group-price rule |
| Custom Offer | Approved, expiring, trackable commercial proposal for a prospect/workspace |
| Dependency | Required module or configuration prerequisite |
| Capacity Add-on | Purchasable allowance for a metered resource or usage unit |
| Industry Switch | Controlled migration of an existing workspace to a different business type |

DOC/30 remains the canonical source for the core commercial pricing rules. This DOC/31 is the canonical source for the premium administration, configuration, offer, dependency, capacity, switching and pricing-intelligence expansion. DOC/15 records implementation state, DOC/17 records production evidence, and DOC/29 orders the delivery work.


## Historical implementation log notice

The dated implementation entries below record development progress as it was observed on 2026-12-09. Newer source and deployment evidence above supersedes any older “not yet implemented”, “CI pending” or “not production-deployed” statement where the newer checkpoint explicitly records completion. Remaining gaps are summarized in the current section at the top and DOC/15, DOC/17, DOC/29 and DOC/32.


## 2026-12-09 — Snapshot capture service checkpoint

- Added `CommercialCatalogVersionService::captureDraft()` to capture the complete current industry commercial catalog into a detached versioned draft.
- Snapshot scope includes industry identity/default modules, mandatory base prices, module availability rules, industry module-price overrides, group-price rules, global module pricing modes, and global module prices.
- Each capture is serialized deterministically and protected by a SHA-256 checksum; version allocation is serialized under a business-type row lock and retried on transaction conflicts.
- The newest published version is recorded as the draft's source version. A new capture never changes live pricing records, existing workspace selections, or issued invoices.
- Added feature coverage for sequential versions, detached historical snapshots, and checksum creation. The validation report column is JSON to match its model cast.
- CI for the newest commits has not yet reported a run/status. Treat this code as committed but not CI-verified.

### Remaining release workflow

- Add validation and impact analysis against the actual pricing engine and active workspaces.
- Add controlled transitions, maker/checker approval (approver must differ from creator/submitter), rejection reasons, and permission/policy enforcement.
- Publish only approved snapshots through an explicit activation strategy; preserve rollback as a new version rather than editing history.
- Add admin UI actions and audit events for capture, validation, submit, approve, publish, reject, and rollback.
- Run full CI and database migration tests before any production rollout. No production migration or commercial price activation is implied by these commits.


## 2026-12-09 — Catalog validation engine checkpoint

- Added `CommercialCatalogVersionService::validateDraft()` with canonical checksum verification and schema/industry ownership checks.
- Validation covers supported billing periods, currencies, effective-date windows, intersecting application scopes, complimentary base-price requirements, module availability references, positive add-on prices, group-price rule values, and global module price structure.
- Validation persists a structured report with errors, warnings, metrics, timestamp, and checksum. A clean draft transitions to `validated`; an invalid draft remains `draft`.
- A missing base-price catalog is currently a warning rather than a hard failure so incomplete drafts can be captured and reviewed without being mistaken for publishable pricing.
- Feature tests cover successful validation and tampered snapshot rejection. Latest commits still require full CI confirmation.

### Next implementation slice

- Build impact analysis against actual workspace counts/configurations and renewal exposure, using the existing pricing service rather than duplicating its pricing logic.
- Then add maker-checker state transitions and audit logging. Validation alone does not authorize publication or change live pricing.


## 2026-12-09 — Impact preview checkpoint

- Added read-only `impactPreview()` to compare the draft snapshot with its published source version by catalog section.
- The report inventories non-deleted workspaces, subscriptions, feature billing accounts, feature selections and feature invoices associated with the industry.
- The report explicitly states that existing subscription/feature price snapshots and issued invoices are not mutated; activation is required before future quote behavior changes.
- This is an exposure inventory, not yet a per-workspace re-quote or revenue forecast. Exact monetary impact remains blocked until workspace configuration capture and renewal-specific pricing replay are implemented.
- Feature coverage verifies changed-section reporting, zero-workspace inventory, and historical-data protection flags.

### Next

- Build renewal/configuration replay using each workspace's saved module configuration and the existing authoritative pricing service.
- Add maker-checker approval, audit trail, and controlled publication only after impact output can be reviewed.

## 2026-12-09 — Validation hardening checkpoint

- Corrected overlapping-price validation so independent industry add-ons are checked in separate module/currency/period windows rather than incorrectly conflicting with one another.
- Hardened snapshot validation to reject malformed/non-list collection sections and malformed entries for base prices, module rules, industry module prices, group-price rules and global modules without crashing the validation pass.
- Added regression coverage for independent module price windows and malformed snapshot collection shapes.
- The earlier CI run exposed namespace parse errors and then a PHPStan nullsafe-access warning; those findings were corrected. The latest hardening commits do not yet have a completed CI result. Do not treat this checkpoint as CI-verified.
- CI run 3372 reached PHPStan and reported one redundant `is_array()` guard after list-shape normalization; the guard was removed in commit `4216219`. A successful run for that correction is still pending.

- Renewal replay remains intentionally blocked until the snapshot can be supplied as an isolated catalog input to the authoritative pricing engine; replaying against live mutable price tables would produce misleading historical impact.

## 2026-12-09 — Snapshot-isolated pricing input checkpoint

- Corrected the published-catalog immutability guard to compare the raw stored status value; the previous Eloquent enum-cast comparison allowed the published-snapshot regression test to fail.
- Extended WorkspaceConfigurationPricingService::quoteFromSnapshots() with an optional detached priceRuleSnapshots input. When supplied, including an explicit empty list, group-price matching uses only those captured rules and never queries mutable live rule rows.
- Existing invoice generation omits this optional argument and retains its established live-rule behavior; the change is additive and does not alter invoice issuance.
- Added regression coverage proving that candidate snapshot rules override live rules and that an empty candidate rule list does not fall back to live pricing.
- CI run 3374 completed with PHPStan, PHP syntax, Pint, npm audit and Vite build successful; tests reported 808 passed, 1 skipped and 1 failed because of the published-snapshot guard. The correction and new regression test require a fresh CI run.
- This is the pricing-engine isolation prerequisite only. Per-workspace renewal replay, monetary aggregation, Maker–Checker and publication remain incomplete.

## 2026-12-09 — Renewal Impact Replay implementation checkpoint

- Added a read-only renewal replay service that compares the published source catalog with a validated candidate catalog for each workspace billing account in the industry's next consolidated renewal cycle.
- Base subscription amounts are resolved from each detached catalog's effective renewal base-price rows. Group-price rules are matched exclusively from the corresponding catalog snapshot; neither side queries live group-price tables.
- Existing add-on selections retain their immutable price_snapshot amount, module label and currency/period. A change to a global or industry module price does not silently rewrite an already selected add-on.
- Suspended/closed or otherwise unsupported accounts, trials that remain active beyond the projected renewal date, missing renewal dates, invalid snapshots, inconsistent selections, ambiguous/missing base prices, and accounts with an already-issued open invoice are explicitly excluded with reason codes.
- The replay produces per-currency one-cycle before/after/delta totals, increase/decrease/unchanged counts and bounded workspace/exclusion samples. Amounts are in minor units and are not annualized revenue, recognized revenue or cash collection.
- No billing account, selection, entitlement, price snapshot or invoice is changed; no invoice is created. Snapshot checksums are verified before replay.
- Regression coverage includes a 50,000 → 65,000 base-price change with a locked 25,000 add-on (75,000 → 90,000 total), live-rule isolation, suspended-account exclusion, open-invoice exclusion and tampered-checksum rejection.
- Full CI for the final replay implementation is pending. Do not treat this source as release-approved or deploy it before the current CI result and operational review are complete.

### Remaining before approval workflow

- Complete full CI and resolve all static-analysis, formatting and feature-test findings.
- Add bounded pagination/export for full workspace-level replay details if the admin review requires more than the 100-row in-response sample.
- Review effective-date and lifecycle edge cases against real production billing records before treating replay output as a finance forecast.
- Only after replay evidence is accepted should Maker–Checker approval, audit transitions and controlled publication be implemented.

## 2026-12-09 — Version governance and renewal review checkpoint

- Added a version-aware Platform Catalog Studio flow: capture a detached draft, validate its checksum and structure, edit supported base-price rows inside the draft only, and run a read-only next-cycle renewal impact preview.
- Added independent maker-checker transitions: submit a validated candidate, prevent self-approval, allow an independent reviewer to approve or reject with a reason, and persist audit metadata. Approval deliberately leaves the candidate in approved; it does not publish or mutate the live pricing tables.
- Renewal-impact evidence is stored with candidate/source checksums, a deterministic impact fingerprint, currency-separated totals, exclusion counts, and bounded workspace/exclusion samples.
- Reviewer approval replays the impact against current data. If the workspace billing population or monetary exposure changes after the reviewer last opened the report, approval is stopped and the refreshed evidence is saved for a new review.
- Renewal replay now refuses to compare a published source against live base/group pricing when the live pricing baseline has drifted from that published snapshot.
- The governed editor now changes mandatory base prices, module availability, industry module-price overrides and group-price rules inside detached Draft snapshots. Legacy live-write forms remain available as separate administrative paths and should be treated as direct live changes, not as approved candidate publication. Global module prices remain outside this industry-specific workflow.
- Last fully successful CI before the latest group-price validator hardening: run 3454, 824 passed, 1 skipped, 4,987 assertions; PHPStan, syntax scan, Pint, npm audit and Vite production build all passed.
- The validator hardening adds group-price configuration-hash, module-key, scope, priority, effective-window and overlap checks. These changes and the subsequent draft pricing controls have since passed full CI (run 3508).
- No publish/rollback action, production price activation, production migration execution, deployment or Kashier live collection verification is included in this checkpoint.

### Remaining commercial release gates

- Convert module availability, module price overrides and group-price rules to detached draft-only editing, including their effective-window replacement semantics.
- Implement a separate publication transaction that projects an approved snapshot to the live pricing tables, rechecks baseline/source/version checksums, and records a reversible publication event. Do not publish until the projection and rollback tests cover every supported section.
- Decide whether global module price changes can be published through an industry-specific candidate or require a separate platform-wide approval workflow.
- Review a representative sample of actual production billing records and confirm the next-cycle period/effective-date interpretation with finance.
- Complete production migration review, Kashier end-to-end validation and a controlled release plan before live activation.

## 2026-12-09 — Draft-only module availability checkpoint

- Added a dedicated version-scoped action for changing one module's industry availability inside an unvalidated catalog draft. The action reads module identity and eligibility from the captured snapshot and never writes to the live `business_type_module_rules` table.
- The editor supports Included, Optional Paid, Optional Free, Admin Only and Unavailable classifications, display order and an explicit trial-access flag. Core and industry-default modules are locked to Included; trial access is rejected unless the module is Optional Paid.
- Each draft edit updates the snapshot checksum, clears the previous validation report, preserves the previous rule identity where one exists, and stores a draft-only marker and change reason. New rows receive a stable draft key.
- The draft review panel now lists saved group-price rules by name, configuration, currency, period, scope and value so reviewers can inspect the actual candidate rather than only seeing the rule composer.
- Automated regression coverage checks existing-rule replacement, detached row creation, essential-module protection, trial-access constraints, draft UI rendering and unchanged live rules.
- Legacy live module availability and industry module-price forms remain separate direct-write paths; the new version editor provides draft-only alternatives. Global module price governance still requires its own platform-wide version and approval scope.
- No publication, rollback, migration execution, deployment, live entitlement activation or payment collection is part of this checkpoint.

## 2026-12-09 — Industry-specific module price editor checkpoint

- Added draft-only addition and effective-date replacement for an industry's optional-paid module price rows. Replacements close the selected source row at the new start time and append a detached draft row; both existing and newly created rows retain reviewable identity metadata.
- The editor is scoped to the captured module identity and draft version. The server rejects prices for modules that are not optional-paid in that snapshot, as well as invalid amounts, unsupported periods/scopes and invalid effective windows.
- The draft panel shows active industry-specific prices and exposes add/replace controls only for non-essential modules classified as Optional Paid.
- Regression coverage checks add-and-replace lifecycle, new draft keys, validation, and unchanged live industry module-price records.
- This does not govern platform-wide global module prices. Those affect multiple industries and require a platform-wide version/approval scope instead of being published accidentally from one industry's candidate.
- Group-price rules can be added, replaced with a new effective window, or deactivated inside the draft. Replacements retain the original row and close its effective window; deactivation retains the row and records a reason. All three actions update only the detached snapshot.
- No publication, rollback, migration execution, deployment, live entitlement activation or payment collection is part of this checkpoint.

## 2026-12-09 — Complete industry-scoped draft pricing controls checkpoint

- The detached draft editor now covers all industry-scoped pricing sections: mandatory base prices, module availability, industry-specific module prices, and group-price rules.
- Module availability changes enforce essential-module inclusion and optional-paid trial-access rules, preserve prior rule identity, and write only to the draft snapshot.
- Industry module prices can be added and replaced with effective-dated rows. Replacements close the source row and append a detached replacement; prices for modules that are not Optional Paid in the same snapshot are rejected.
- Group-price rules can be added, replaced with a new effective window, and deactivated with a required reason. Historical draft rows remain visible and are not deleted.
- The Platform Catalog Studio displays saved group rules and module prices and provides draft-only controls. Controller actions are audit logged, and route permissions are tied to modules.manage.
- Snapshot validation rejects industry module prices unless their module is active, non-core, non-default, and Optional Paid in the same snapshot. It also validates group rule configuration hashes, scope, priority, effective windows and overlap.
- CI run 3508 passed: 833 tests passed, 1 skipped, 5,110 assertions. PHPStan, PHP syntax, Pint, npm audit and Vite production build all passed.
- Global module prices remain outside the industry-scoped Draft workflow because they affect multiple industries. They require a separate platform-wide version and approval boundary.
- Controlled publication and rollback remain intentionally unavailable. Approved versions still do not change live prices; no production migrations, deployment, live entitlement activation or Kashier collection validation were performed.

### Remaining release gates

- Create a platform-wide global module pricing proposal/approval workflow.
- Implement a controlled publication transaction and rollback only after all supported pricing domains have approved snapshots and projection tests.
- Review representative production billing records and confirm effective-date/period semantics with finance.
- Complete production migration review and Kashier end-to-end validation before any live activation.

## 2026-12-09 — Final verification update

- CI run 3508 on the latest pricing-governance code passed: 833 tests passed, 1 skipped, 5,110 assertions.
- The run includes draft-only module availability, industry-specific module price add/replace, group-price add/replace/deactivate and cross-section validation that group rules only target optional-paid modules in the same snapshot.
- Live pricing tables remain unchanged by Draft editing. Approval remains a review decision only; controlled publication/rollback and global module-price governance are not implemented.

## 2026-12-12 — Final commercial packaging decision

The founder-approved customer-facing model and go-to-market sequence are now recorded in [DOC/35 — Commercial Model, Smart Bundles & Go-to-Market](35-COMMERCIAL-MODEL-SMART-BUNDLES-AND-GO-TO-MARKET.md).

The decision is **one industry-based commercial engine with guided offers**:
- Mandatory industry base subscription.
- Industry-defined included capabilities.
- Optional individually priced add-ons.
- Named Smart Bundles that preconfigure eligible optional modules and use the existing exact group-price rule.
- Controlled Custom Offers as a later sales capability.
- Internal, audited Admin Grants kept separate from retail purchases.

A Smart Bundle is not a conventional plan and must not create a parallel billing engine. The current group-pricing rules calculate exact configurations, but the named/reusable bundle offer definition and customer-facing bundle picker are not yet established as delivered capabilities. DOC/35 defines the minimum v1 rules and acceptance requirements.

### Priority and release boundary

1. Restrict/retire the remaining legacy direct-write industry-catalog routes and implement industry-catalog rollback-as-new-version.
2. Complete Finance/legal price and billing policy and the real Kashier sandbox acceptance matrix.
3. Build the versioned named Bundle offer/picker over the existing quote engine; do not duplicate pricing logic.
4. Connect public onboarding and the public pricing experience to the approved published catalog, customer acceptance, trial and hosted invoice checkout.
5. Run the Salon/Barber learning pilot before expanding to Clinics and other industries.

Do not confuse code/schema presence with approved live prices, a published customer price book, live checkout or real provider settlement. Numeric prices and discounts remain unapproved until supported by cost, market and willingness-to-pay evidence. DOC/30 owns the pricing math; DOC/35 owns packaging, customer journey and go-to-market decisions.
