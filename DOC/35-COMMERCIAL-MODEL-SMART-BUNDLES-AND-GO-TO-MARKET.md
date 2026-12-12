# BookResa — Commercial Model, Smart Bundles & Go-to-Market Decision

**Decision date:** 2026-12-12  
**Decision owner:** Founder / Product  
**Status:** Commercial direction approved for product design and implementation planning. No production selling prices or financial policies are approved by this document.  
**Authority:** This document records customer-facing packaging and go-to-market decisions. DOC/30 remains authoritative for pricing calculations, eligibility and invoice rules. DOC/31 governs premium catalog administration and customer experience. DOC/15 tracks code implementation; DOC/17 and DOC/32 track production evidence and release readiness.

---

## 1. Executive decision

BookResa will use **one modular commercial engine with clear, guided customer offers**.

The customer buys a required subscription for the selected industry, receives the essential capabilities for that industry, and may add individual paid capabilities or choose a curated Smart Bundle. The system remains configurable; the customer-facing experience should not force owners to understand the internal module registry or assemble a complicated configuration before they understand the value.

**The commercial model is:**

1. **Industry Base Subscription** — mandatory recurring starting price for the selected industry, except for an explicitly approved complimentary/promotional case.
2. **Industry-Included Core** — essential capabilities included in that base price and never charged again as add-ons.
3. **Individual Add-ons** — optional, eligible capabilities with their own approved price and billing terms.
4. **Smart Bundles** — named, curated selections of compatible optional add-ons, offered at a configured final price or discount. A bundle is a convenient configuration/offer, not a separate subscription plan.
5. **Custom Offers** — controlled, time-limited negotiated proposals for qualified prospects; not a way to silently change the public catalog.
6. **Admin Grants** — internal, auditable no-charge entitlements for support, pilots or approved promotions; not a public retail product.

Do not introduce a second plan engine or a second price calculator. DOC/30's WorkspaceConfigurationPricingService, industry catalog, group-price rules and consolidated invoice lifecycle remain the financial source of truth.

## 2. Product principles

- **Sell outcomes, not switches.** A module should be charged only when it delivers a distinct, complete and supportable business capability.
- **Keep the first decision simple.** Show the selected industry, what is included, a small set of relevant bundles and individual add-ons only where useful.
- **Keep configuration flexible.** Bundles are recommendations and shortcuts, not mandatory fixed packages. Customers may choose eligible individual add-ons instead.
- **No double charging.** An included module, an already-entitled module or a module selected through a bundle must not be billed twice.
- **One price source.** The server calculates every quote. The browser never determines the payable amount.
- **One coherent invoice.** The industry base and eligible paid add-ons appear in one consolidated billing-cycle invoice, subject to compatible currency and billing period.
- **No fake discounts.** A saving is shown only when a genuine configured regular amount exists for the same industry, module configuration, currency and billing period.
- **No silent changes.** Published price changes use an effective date and disclosed application scope; issued invoices and paid periods remain immutable.
- **Only sell complete workflows.** A menu item, module key or permission is not proof that a capability is commercially ready.

## 3. Customer-facing offer architecture

### 3.1 Industry Base

Every new paid workspace has one active industry and a mandatory base price. Its included capabilities are defined by the published industry catalog. The base cannot disappear because a customer selects no add-ons.

Core capabilities commonly needed to operate a service business include appointments, calendar, customers, services, staff and essential notifications. The precise included set must be validated per vertical; do not assume every industry has identical specialist needs merely because the current registry shares six core defaults.

### 3.2 Individual Add-ons

An individual add-on is available only when the selected industry's published catalog marks it Optional Paid and an effective price exists for the selected currency and billing period. A missing price means unavailable for purchase, not free.

An add-on must have:
- A clear customer benefit and localized name/description.
- An industry eligibility decision.
- A complete operational workflow and support boundary.
- An approved price, currency and billing period.
- Entitlement fulfillment and cancellation/renewal behavior.
- A clear invoice line and immutable price snapshot.

### 3.3 Smart Bundles

A Smart Bundle is a named, preconfigured selection of optional add-ons designed around a customer need or business maturity. Examples for product design only:

| Industry | Example bundle | Intended value |
|---|---|---|
| Salon | Salon Growth | Add-on capabilities that help a growing salon manage stock and understand performance |
| Barber | Barber Operations | A small, relevant combination for a barbershop's operating model |
| Clinic | Clinic Operations | Only complete, validated clinic-administration capabilities |
| Cross-industry | Business Insights | Advanced reporting where the underlying metrics are complete and reliable |

These names are examples, not current live offers. Do not advertise a bundle until its constituent workflows, price and terms are approved.

**Bundle rules for the first customer release:**

- A bundle belongs to one industry or to an explicitly validated set of industries.
- It contains only eligible optional modules; required/included core capabilities are not listed as paid bundle items.
- It has a stable key, localized name, customer-facing description, module set, display order, optional recommended designation, effective dates and status.
- Its module set maps to one deterministic configuration in the existing group-pricing engine.
- The displayed regular total, discount/saving and final total come from the server-side quote.
- The first release allows one selected bundle configuration per quote. It does not stack several bundle discounts.
- A customer may choose individual add-ons instead. If they change a bundle's module set, the server recalculates the quote and only applies a group-price rule that actually matches the resulting configuration.
- A module present in the base, an existing entitlement or more than one selected offer is billed at most once.
- Bundles with incompatible currency or billing period cannot be combined into one invoice.

**Important implementation distinction:** BusinessTypePriceRule / business_type_price_rules already supports group pricing for exact module configurations or an industry default. That is the price rule, not yet a complete named, reusable, customer-facing Bundle offer catalog. The current source does not establish that a first-class Smart Bundle picker/offer catalog has been delivered. Build the offer/presentation layer on top of the existing rule and pricing engine; do not create a competing calculator or claim bundles are live before the UI, persistence/versioning and acceptance tests exist.

For v1, the group-price rule applies to the complete quote configuration (mandatory industry base plus selected billable add-ons), as defined by DOC/30. Do not describe a bundle price as add-ons-only unless the quote and invoice explicitly model it that way.

### 3.4 Custom Offers

Custom Offers are a later controlled sales capability. A qualified prospect may receive a fixed final price or an approved discount for a locked industry/module configuration, with an expiry and explicit terms. Offers need creator/approver audit, one-time redemption, recipient/workspace binding, revocation/expiry and catalog-safety revalidation. They must not mutate the public catalog or override safety/eligibility restrictions.

### 3.5 Admin Grants

Admin Grants remain a separate entitlement source. They may be used for support, approved pilot access or a documented promotion. Each grant must record approver, reason, scope, start/end, affected module and audit event. It must not be presented as a customer purchase or included in revenue/paid conversion reports.

## 4. Price and invoice rules

DOC/30 owns the canonical calculation. The commercial summary is:

- BasePrice = effective mandatory industry base.
- AddOnTotal = effective prices of eligible, selected, billable add-ons.
- RegularTotal = BasePrice + AddOnTotal.
- FinalPrice = the one matching exact group-price rule or permitted industry-default rule; otherwise RegularTotal.
- AmountDue = FinalPrice plus separately approved taxes/adjustments.

A fixed final-price override, fixed discount or percentage discount must be resolved deterministically; discounts do not stack accidentally. Prices must share currency and billing period for a single invoice. The same server-calculated amount and snapshot must drive the quote, customer confirmation, invoice, hosted payment request, subscription summary and finance view.

At invoice issuance, preserve the industry/catalog version, base amount, selected module keys and price sources, group rule snapshot, regular total, discount/adjustment, final amount, currency, billing period, tax breakdown, issue/due dates and provider references. Never rewrite an issued invoice or paid period after a catalog edit.

The 14-day onboarding trial remains an activation mechanism, not a lifetime zero-price subscription. The base capability is mandatory after the applicable trial/complimentary boundary. The selected paid add-ons and the next invoice must follow the trial/access rules in DOC/30 and DOC/23.

**Not approved by this document:** numeric price points, tax treatment, proration, mid-cycle additions, refund/chargeback allocation, grace periods, dunning, automatic collection and any promise of recurring card charging. These require Finance/legal and provider validation.

## 5. Sales strategy and launch sequence

### 5.1 Initial beachhead

Prioritize **Salons and Barbers** for the first focused Egypt pilot, provided the founder has access to real owners and can support onboarding. This is a go-to-market hypothesis, not a conclusion that these verticals are proven to have the highest willingness to pay.

Why start here:
- A recognizable appointment-based workflow that can be demonstrated quickly.
- A focused sales message around bookings, staff, services and customer history.
- A bounded pilot that can expose onboarding friction and add-on demand before expanding to more complex verticals.

Clinics should follow only after confirming specialist operational needs and ensuring no salon-oriented assumptions are carried into the clinic catalog. Dental, fitness, training and other industries require their own workflow and commercial validation.

### 5.2 Pilot design

Run a founder-led discovery and activation pilot with approximately 10–15 qualified Salon/Barber businesses as an initial learning cohort. This is a proposed cohort size, not a verified forecast or a promise of conversion.

For each prospect:
1. Record business size, current booking process, staff setup, pain points and current software spend where shared.
2. Demonstrate the base workflow before showing optional paid modules.
3. Ask which additional outcome they would pay to solve; do not lead with a long feature list.
4. Offer the 14-day trial with a clear explanation of what remains included and what will be billed after trial.
5. Help the owner configure services, staff, working hours and a public booking page.
6. Measure activation and the first successful customer booking.
7. At trial review, discuss only add-ons/bundles the owner has demonstrated a need for.

Do not publish a final price book from a few conversations. Combine structured interviews, competitor evidence, operational cost, provider costs, willingness-to-pay tests and gross-margin analysis first.

### 5.3 Measurement

Track each cohort and industry separately:
- Qualified leads and lead source.
- Demo-to-trial conversion.
- Trial activation: services/staff/hours configured and booking page published.
- Time to first real booking and first repeat booking.
- Trial-to-paid conversion and reasons for non-conversion.
- Base-only versus add-on/bundle attachment rate.
- Average revenue per workspace and gross margin after payment, messaging and support costs.
- Add-on usage, cancellations, refunds and support burden.
- Retention/churn by industry and cohort.

Do not optimize for number of enabled modules. Optimize for retained paying workspaces and sustainable gross margin.

## 6. Current implementation truth (GitHub main, 2026-12-12)

The following capabilities exist in source and have automated coverage; that does not mean production prices are approved or the customer-facing commercial journey is ready:

- Industry base prices and mandatory base invoice lifecycle.
- Per-industry module availability: Included, Optional Paid, Optional Free, Admin Only and Unavailable.
- Global and per-industry module pricing with effective dates.
- Server-side WorkspaceConfigurationPricingService, including base, add-ons, regular total, one matching group-price rule, final total, discount and savings.
- Super Admin Commercial Catalog Studio, draft snapshots, validation, renewal-impact replay, Maker–Checker review and controlled industry publication.
- Read-only workspace quote preview.
- Consolidated industry-base/add-on invoice source and verified-payment entitlement lifecycle.
- Customer-facing individual Feature Catalog and invoice history.

**Known commercial release gaps:**
- The customer-facing named Smart Bundle offer/picker layer is not delivered.
- Public onboarding currently selects an industry and creates the workspace; it is not yet the complete self-serve industry + bundle/add-on quote + customer acceptance + hosted checkout flow.
- The public Pricing page is not a live, published price book.
- Industry-catalog rollback-as-new-version is not implemented.
- Legacy direct-write industry catalog controls remain a separate write surface and must be restricted/retired before broad commercial operation.
- Real Kashier sandbox success/decline/timeout/duplicate/late-settlement/refund acceptance remains open.
- Production prices, currency, billing-period policy, taxes, proration, refunds, dunning and finance/legal terms are not approved by source code or CI.

The current production release and production acceptance boundary are in DOC/17, DOC/32 and DOC/33. Do not infer a live catalog from migrations or a green CI run.

## 7. Legacy transition policy

The commercial system must have one source of truth for new sales, but compatibility history must remain intact.

| Legacy component | Policy |
|---|---|
| Plan / Subscription | Keep records and compatibility needed for the 14-day trial and historical access. Do not offer legacy plan purchase/renewal/change as a new retail model. |
| ModulePurchase | Keep historical rows and payment return/webhook reconciliation for purchases already initiated. No new standalone customer-facing module checkout. |
| tenant_modules | Retain as an operational/runtime module activation mechanism while its dependencies exist. It is not the price catalog or source of commercial truth. |
| TenantModuleEntitlement | Continue to represent included/free/admin-granted/paid/trial entitlement lifecycle and access decisions. |
| BusinessModuleController | Its class name is legacy, but it currently serves the workspace Feature Catalog, quote preview and feature billing. Do not delete or rename it as a cosmetic cleanup. A later behavior-preserving refactor may rename it with route compatibility tests. |
| Old customer mutation paths | Redirect/disable new legacy purchases while preserving valid in-flight reconciliation and audit/financial records. |

Never drop billing tables, rewrite historical snapshots, delete entitlements or purge legacy purchases as a shortcut to remove the old business model. Use reviewed migration/compensation plans and regression tests.

## 8. Ordered implementation plan

| Priority | Work | Acceptance evidence |
|---|---|---|
| P0 | Finish/restrict the older direct-write Industry Catalog routes; ensure production administration uses the controlled draft → validate → independent review → publish workflow | Negative tests prove legacy direct routes cannot mutate live prices outside governance; authorized publication produces one atomic projection/event |
| P0 | Implement Industry Catalog rollback-as-new-version | Restore a prior published configuration into a new Draft; new effective-dated rows; independent review/publisher; immutable historical rows/events |
| P0 | Complete Finance/legal price book and billing policy | Approved industry base/add-on prices, currency, periods, tax/invoice, proration, cancellation, refund, chargeback, grace/dunning and customer-notice rules |
| P0 | Complete Kashier sandbox matrix against consolidated invoice | Verified success, decline, timeout, duplicate event, late settlement, amount/currency mismatch, refund and entitlement reversal |
| P1 | Deliver versioned named Smart Bundle offers and bundle picker using the existing pricing engine | Industry-specific curated offers; selected modules; exact group-price match; no stacking or double charge; quote and invoice parity |
| P1 | Connect public onboarding and Pricing to the published catalog | Industry → included capabilities → bundle or add-ons → server quote → accepted terms → workspace/trial → hosted checkout/invoice lifecycle |
| P1 | Make legacy billing labels and navigation unambiguous | No customer-facing legacy plan-purchase model; current Feature Catalog and invoice experience are clear; all historical/in-flight records reconcile |
| P2 | Run the Salon/Barber pilot | Cohort data, activation funnel, trial-to-paid, add-on demand, gross margin, retention and customer feedback |
| P2 | Expand to Clinics and other industries individually | Workflow acceptance and commercial evidence for each vertical before offers/prices are published |

Do not start public paid acquisition before P0 release gates are satisfied. Smart Bundle UI can be built against test/draft catalog data before live prices are approved, but must remain non-purchasable until finance/provider gates pass.

## 9. Acceptance checklist for a commercial-ready release

- [ ] Each enabled industry has a validated included/optional/free/admin-only/unavailable module matrix.
- [ ] Each sellable paid add-on has a complete workflow, effective price, currency, billing period and support boundary.
- [ ] Every named bundle is versioned, industry-eligible, localized, non-empty, contains only sellable optional add-ons and maps to one exact group-price rule.
- [ ] Included/entitled/bundled modules are never charged twice.
- [ ] Bundle/individual configuration changes recalculate price on the server and remove stale discounts when the rule no longer matches.
- [ ] The quote clearly displays base, add-ons, regular total, applied rule, discount, final total, currency and period.
- [ ] Customer acceptance stores the exact quote/configuration and policy version.
- [ ] The invoice, Kashier payment request and verified settlement use the same immutable final amount.
- [ ] Trial end, invoice generation, cancellation, refund, overdue and access transitions pass the supported end-to-end matrix.
- [ ] Legacy purchase reconciliation and existing subscription access are not broken.
- [ ] Finance/legal approval, production publication, authenticated smoke tests and pilot sign-off are recorded.

## 10. Related documents

- [DOC/15 — Implementation Checklist](15-IMPLEMENTATION-CHECKLIST.md)
- [DOC/17 — Production Readiness](17-PRODUCTION-READINESS.md)
- [DOC/22 — Egypt 5-Salon Pilot](22-EGYPT-5-SALON-PILOT-AND-FOUNDER-LED-GROWTH-PLAYBOOK.md)
- [DOC/23 — Modular Workspace Module Catalog](23-MODULAR-WORKSPACE-MODULE-CATALOG.md)
- [DOC/24 — Egypt Commercial Pricing Strategy](24-EGYPT-COMMERCIAL-PRICING-STRATEGY.md)
- [DOC/29 — Remaining Work & Execution Plan](29-REMAINING-WORK-AND-EXECUTION-PLAN.md)
- [DOC/30 — Industry-Based Commercial Catalog](30-INDUSTRY-BASED-MODULAR-COMMERCIAL-CATALOG.md)
- [DOC/31 — Premium Catalog Studio & Commercial Growth](31-PREMIUM-CATALOG-STUDIO-AND-COMMERCIAL-GROWTH.md)
- [DOC/32 — Product Delivery Ledger](32-PRODUCT-DELIVERY-LEDGER-AND-DOCUMENTATION-GOVERNANCE.md)
