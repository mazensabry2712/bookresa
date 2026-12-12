# BookResa — Egypt Commercial Pricing Strategy

**Status:** Commercial decision framework; proposed price anchors require field validation  
**Market:** Egypt  
**First launch segment:** Beauty salons and barbershops  
**Commercial owner:** Founder / Business Development  
**Research snapshot:** 2026-12-07 (historical market research; revalidate vendor prices before use)  
**Product reference:** Core industry-based commercial model in DOC/30; premium Catalog Studio and commercial growth roadmap in DOC/31

This document separates confirmed product behavior, recommended commercial policy and unvalidated pricing hypotheses. It is not authorization to change production prices, enable paid modules or publish new offers.

**Commercial architecture update — 2026-12-08:** DOC/30 is now the authoritative product-pricing model. BookResa will charge a mandatory industry base subscription plus selected paid add-ons, with Super Admin control over per-industry/module pricing and the final price of a configured module group. The market anchors in this document remain research hypotheses only; they are not approved base prices, module prices, group prices or public offers. The older feature-only billing description below documents the implementation baseline and must not override DOC/30.

## Product implementation update — 2026-12-12

The 2026-12-12 application release `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` is deployed to Hostinger and its nine pending migrations were applied. The current public Pricing route no longer receives legacy Plan records and remains non-promotional/noindex until an approved industry catalog is published. This is a code/deployment checkpoint, not proof of an approved price book, a separate Pricing-page browser acceptance test, public self-serve checkout, or live payment collection. DOC/30 and DOC/33 are authoritative for the current catalog and production boundary.


## 1. Executive decisions

1. Use the **industry-based modular model** in DOC/30: mandatory base subscription per industry, eligible add-on selection and Super Admin-controlled group final price/discount. Do not introduce fixed Starter/Team/Growth packages.
2. Keep the six core workspace modules included: Appointments, Calendar, Customers, Services, Staff and Notifications.
3. Charge only for optional features whose customer value, implementation scope, support burden, payment path and production readiness have been verified.
4. Start commercial validation with one-location beauty salons and barbershops, initially prioritizing owner-led teams with approximately 2–10 staff. This matches the current five-business pilot playbook in DOC/22.
5. Use EGP as the first market currency. Start with monthly pricing research; defer annual discounts until real retention, renewal and collection behavior are known.
6. Use **249 / 499 / 899 EGP per month** only as interview price anchors for the total monthly value a workspace might pay for its selected capabilities. These are not approved plans, module prices, public offers or database values.
7. Do not charge a customer-count surcharge or a default percentage of a business's direct bookings as the base SaaS subscription. Current unique-customer usage charges are zero; the separate platform booking-commission policy is disabled by default and requires its own approval.
8. Do not open live paid-feature sales until the Feature Billing release gates in DOC/17 are completed.

## 2. Existing feature-billing implementation baseline — not the final commercial model

### 2.1 What the existing feature-billing foundation currently represents

The existing source foundation documents a feature-only billing path. It is retained as technical context, but the approved target customer pricing is now the industry-based model in DOC/30:

- The six core modules are included in the workspace capability.
- Eligible Free Catalog features can be activated without payment.
- Paid features are selected individually from Features & Billing.
- Admin Only features are granted by an authorized platform administrator rather than purchased through self-service.
- Active paid selections are grouped into one consolidated invoice per workspace and billing cycle.
- A selection and invoice line retain the amount, currency, billing period and price snapshot used when they were created or issued. Later price-catalogue edits must not rewrite historical invoices.
- The owner starts a hosted Kashier checkout for an open invoice. Invoice creation is scheduled, but off-session automatic card charging is not implemented.
- A paid entitlement is fulfilled only after verified server-side payment reconciliation.
- Period-end cancellation stops future renewals while preserving access for the already-paid period.

The above describes the existing feature-billing implementation baseline, not the target pricing model. Production read-only verification on 2026-12-08 found the workspace feature-billing tables present and all current migration files recorded as Ran, but those tables contained no billing records. Live invoice/checkout E2E, scheduler behavior and commercial release approval remain unverified; see DOC/17 and DOC/30.

### 2.2 Legacy Plan/Subscription behavior

Plan and Subscription records remain for the system-managed onboarding trial, historical billing and compatibility. The 14-day trial is not a normal selectable paid package. The current trial starts after workspace onboarding is completed; verify the actual production start/end dates before quoting them to a prospect.

The public \`/pricing\` route currently uses \`PublicPricingController\`, which loads active selectable Plan records, and \`resources/views/public/site.blade.php\` renders those plan cards. This is a legacy presentation path and does not yet express the current feature-selection model. It is a **public launch blocker** to resolve before publishing new paid prices: either redesign the page around the actual Feature Catalog and approved prices, or keep the page non-promotional until the correct offers are ready.

### 2.3 Registered does not mean sellable

The current registry has six core modules and four optional keys: \`payments\`, \`invoices\`, \`inventory\` and \`branches\`. Registration and global activation do not prove that each optional area is a complete, supportable vertical workflow.

In particular:

- Do not market \`payments\` as online deposits or card collection for customer bookings unless that exact flow is implemented, tested and available in production.
- Do not market \`invoices\` as full accounting, tax invoicing or statutory e-invoicing unless the relevant workflows and legal requirements have been delivered and signed off.
- Do not market \`inventory\` as a complete stock/purchasing system or \`branches\` as complete multi-branch operations solely because their module keys exist.
- Do not attach a price to AI Receptionist, WhatsApp automation, POS, staff commissions, loyalty, memberships or other proposed capabilities until their scope, permissions, customer value and operational ownership are approved.

Use DOC/23 as the canonical source for implemented, registered, proposed and not-integrated module boundaries.

## 3. Egypt market benchmark — public competitor offers

Prices below were taken from public vendor pages checked on 2026-12-07. They are market reference points, not like-for-like comparisons: each product includes a different scope, limits, service level and operational depth. Recheck the linked vendor page before using any amount in a sales conversation.

| Vendor / offer | Published Egypt price | What the offer emphasizes | Comparison note |
|---|---:|---|---|
| [Dorak — barbers](https://dorakeg.com/en/booking/barbers) | 249 / 499 / 899 EGP monthly | Booking page, calendar and client files; WhatsApp confirmations/reminders; higher tier adds accounts/revenue and reports; limits shown by team size | Closest low-price appointment-first reference in this sample |
| [Dorak — salons](https://dorakeg.com/en/booking/salons) | 249 / 499 / 899 EGP monthly | Same general tier structure for salons; 14-day trial; no commission on bookings | Directly relevant salon/barber comparison |
| [AtiqSalon AI — Egypt](https://iqsalon.atiqsoft.com/?country=EG) | 990 / 1,790 / 2,990 / 4,790 EGP monthly | Salon operating suite with tiers by staff and branch count; annual option pays 10 months for 12 | Broader operating-suite scope; published prices exclude 14% VAT |
| [Tamyaz Barber](https://www.tamyaz.online/en/systems/barber-booking-system) | 3,000 EGP monthly per branch | Barbershop operations including POS/invoices, cash-drawer close, barber commission, expenses, inventory and booking | Broader and more operationally intensive than an appointment-first product |
| [Blue Plant Labs — salons](https://blueplantlabs.com/en/salons) | From 35,000 EGP setup + 1,500 EGP monthly; fixed rental from 1,000 EGP monthly | Tailored system, onboarding/training and ongoing support | Custom-build / managed-service model, not a direct SaaS package comparison |

### 3.1 What the benchmark means for BookResa

- Dorak is the closest price reference for an appointment-first offer in this small sample. Its published 249/499/899 EGP levels provide useful interview anchors.
- Atiq and Tamyaz support higher prices with a broader operating surface: additional operational controls, sales/cash processes, inventory, staff or branch management. BookResa must not claim equivalent scope unless it has been verified.
- A custom-build provider's setup fee is not a valid direct SaaS price comparison. It can, however, help explain why a self-service cloud product may be attractive to smaller businesses.
- Competing only on the lowest price is not a durable position. BookResa should sell reliable booking setup, clear staff availability, customer self-booking and a straightforward owner workflow, then monetize only verified optional value.
- A published competitor price is not proof of that vendor's market share, conversion rate, quality or customer retention. No such claims are made here.

## 4. Recommended pricing architecture

### 4.1 Pricing unit

For the first industry-based release, price at the **workspace level**: mandatory industry base subscription plus selected paid add-ons. Do not introduce per-customer, per-booking, per-user or per-branch charges unless the product has an explicit, reliable meter and the customer-facing terms explain it.

Reasons:

- Current feature billing is owned by a workspace billing account.
- Unique-customer usage charges are currently zero.
- No general user/seat pricing meter is defined in the current billing model.
- Multi-branch functionality is not complete merely because the \`branches\` key is registered.
- A per-booking fee would conflict with the value proposition of a predictable SaaS subscription and with competitors that explicitly advertise no commission on the business's direct bookings.

### 4.2 Currency and period

- Launch the Egypt pilot in EGP.
- Validate monthly willingness to pay first.
- Avoid annual discounts during the first pilot cohort. Consider annual billing only after monthly renewals, churn reasons, refund handling and collection operations are understood.
- Do not combine a feature selection with a different currency or billing period from the workspace's other live selections; the current consolidated invoice design requires a consistent currency and cycle.
- Tax/VAT presentation is not approved by this document. Finance/legal must decide the applicable treatment and the exact inclusive/exclusive wording before prices are published or invoices are issued.

### 4.3 Industry base and included modules

The six platform core modules remain part of the fundamental workspace capability. In addition, the Super Admin configures the essential module set included in each industry's mandatory base subscription. An industry may include a normally optional module in its base; the customer must not be charged for a module already included in that industry's base.

The 14-day onboarding trial remains a product activation mechanism, not a paid package. Trial access must be distinguished from an active paid feature and from a collected invoice.

### 4.4 What may become paid

A feature may enter the Paid Catalog only after it passes all of these gates:

1. A precise customer problem and target business type are documented.
2. The feature is implemented end-to-end, including permissions, tenant isolation, validation, audit behavior and responsive UI.
3. The sales demo can show the exact capability without manual code intervention.
4. The workspace knows what it is buying, what is excluded and how it is billed.
5. Support can diagnose common failures and explain setup.
6. Price, currency, billing period, cancellation, refund and tax wording are approved.
7. Checkout, signed return, webhook, duplicate delivery, decline and refund paths pass the relevant sandbox tests.
8. Production migration, scheduler and operational release gates are complete.

Do not price unfinished inventory, multi-branch, POS, staff-commission or AI/WhatsApp capabilities just to populate the catalogue.

## 5. Price hypotheses to test — not approved prices

Use the following levels to test the prospect's **total monthly willingness to pay for the combination of capabilities they actually need**:

| Research anchor | Segment discussion prompt | How to use it |
|---:|---|---|
| 249 EGP / month | A very small one-location operation that primarily needs online booking and basic team scheduling | Test whether the entry-level value is meaningful and whether a free core model plus one optional feature has a credible paid reason |
| 499 EGP / month | A growing one-location team that needs a stronger operating workflow beyond basic booking | Test whether the additional value is clear enough to support a higher total spend |
| 899 EGP / month | A more established team that needs multiple verified operational capabilities | Test the upper end only against capabilities that already exist and can be demonstrated |

**These are interview anchors only.** They are not Starter/Team/Growth plans, are not limits on staff or branches, are not approved monthly prices, must not be entered into \`module_prices\`, and must not be displayed publicly as current offers without a later written approval.

Do not divide an anchor into individual feature prices by guesswork. First establish which feature combinations customers repeatedly request. Then price each purchasable feature in the Super Admin catalogue and verify that typical combinations produce a commercially acceptable total.

### 5.1 Price-research method

For the first 20 qualified salon/barber interviews:

1. Ask about the current booking process, team size, current software or manual costs, and the operational problem before showing any price.
2. Ask what the prospect currently pays for software, messages, booking tools or manual administration, if anything.
3. Ask which of the verified BookResa capabilities would solve the stated problem. Record missing features separately; do not sell roadmap items.
4. Ask for an open-ended acceptable monthly spend before mentioning price.
5. Then test the 249 / 499 / 899 EGP reference levels as total monthly spend hypotheses. Ask what feels too cheap to trust, reasonable, expensive but still possible, and too expensive.
6. Ask whether the decision-maker would start a paid pilot at the stated amount after seeing the exact live workflow. Record a real commitment separately from a positive opinion.
7. Record the main objection: price, missing capability, migration effort, trust, staff adoption, payment method or lack of urgency.

Do not treat 20 interviews as statistically representative of the entire Egyptian market. They are a discovery cohort to identify price objections and prioritize product value.

### 5.2 CRM evidence fields

Use the existing Sales CRM lead notes; do not invent unsupported lead statuses or schema fields. Each pricing conversation should record:

- business type, city/area and approximate staff/branch profile;
- decision-maker and current booking method;
- current software/tool and known spend, if voluntarily shared;
- primary operational pain;
- verified BookResa features requested;
- missing capabilities requested (clearly marked as roadmap, not current);
- reaction to each price anchor and the open-ended amount;
- whether the prospect is willing to pay now, after trial or not at all;
- specific price objection and next follow-up date;
- eventual outcome: paid, not ready, lost or disqualified.

## 6. Five-business pilot pricing validation

Use the five-business pilot in DOC/22 to validate real behavior after the 20 interviews. The pilot is not a pricing launch campaign.

For each pilot:

- Configure the workspace and get the first real customer booking.
- Confirm the customer can operate the product without founder intervention.
- Show only the current published/approved price or a clearly labelled non-binding research quote.
- Do not collect money for a feature that has not passed the production release gates.
- Record whether the business is willing to continue at the quoted amount and the reason.
- Separate product blockers from price objections. A prospect declining because a needed capability is missing is not proof that the price is too high.

**Go / no-go hypothesis:** proceed to a controlled paid cohort only when at least three of the five pilot businesses complete onboarding and receive a real booking, the core workflow is reliable, the business owners can operate it, and there is credible willingness to pay for the currently delivered scope. This aligns with the pilot gate in DOC/22; it is not a guaranteed conversion forecast.

## 7. Commercial terms and discount guardrails

- Standard onboarding during the first pilot should not have a separate setup fee. Track founder/support time so the economics of onboarding are known before scaling.
- Bespoke development, custom integrations or data migration outside the standard workflow require a written scope and separately approved quote. Never hide custom work inside a recurring SaaS price.
- Do not promise lifetime discounts, unlimited support, free extensions or custom features without written approval and a recorded expiry/owner.
- Do not advertise an annual discount until renewal and refund operations have been verified.
- Do not charge a platform commission on a workspace's direct bookings as an assumed default. The separate booking-commission policy is disabled by default and must have its own approved terms, collection path and customer disclosure.
- Keep workspace subscription/add-on fees separate from customer payment-provider fees and third-party messaging costs.
- A trial is not a paid customer; a registration is not an activated workspace; a verbal willingness to pay is not collected revenue.

## 8. Commercial launch blockers

The following must be closed before publishing or collecting new paid-feature offers:

| Blocker | Required evidence |
|---|---|
| Feature Billing production release | Migration and application deployment verified on production against DOC/17; no inference from CI alone |
| Kashier E2E | Sandbox success, decline, timeout, duplicate webhook, late settlement, refund and reversal evidence recorded |
| Active sellable catalogue | Every Paid feature has a verified scope, effective EGP price, billing period and supported business type |
| Public pricing mismatch | Replace or deliberately retire the legacy Plan-card presentation on \`/pricing\`; public copy must match current feature selection and approved catalogue values |
| Invoice/tax policy | Finance/legal approval of tax treatment, invoice numbering/content and customer-facing terms |
| Support readiness | Owner support contact, response window, cancellation/refund process and escalation path published |
| Scheduler and renewals | Production scheduler verified for invoice issuance, overdue state and cancellation finalization; manual hosted checkout limitations disclosed |

Until these gates are closed, the sales team may conduct discovery and non-binding price research, but must not claim that paid feature billing is live or collect money for the unreleased flow.

## 9. Pricing decision log

| Decision | Current state | Approval needed |
|---|---|---|
| Customer-facing model | Individual feature selection with consolidated invoice | Product/Finance sign-off on launch |
| Six core modules | Included | No additional charge for core booking access |
| First vertical | Salons and barbers | Founder / BD |
| First currency | EGP | Finance confirmation |
| First pricing period | Monthly research | Finance/product release decision |
| 249 / 499 / 899 EGP anchors | Research hypotheses only | Field evidence and written approval before any catalogue entry |
| Per-user / per-branch / per-booking pricing | Not adopted | Requires meter, product policy and approval |
| Annual discount | Deferred | Retention and refund/renewal evidence |
| Booking commission | Separate policy; disabled by default | Separate commercial and finance approval |
| VAT wording | Not decided here | Finance/legal approval |
| Individual module prices | Not approved by this document | Demand, product readiness and live configuration evidence |

## 10. Next commercial work items

After this pricing framework is reviewed and the first validation cohort is recorded, continue in this order:

1. [Competitive landscape and feature-by-feature positioning for salons/barbers](25-EGYPT-SALON-COMPETITIVE-LANDSCAPE.md).
2. [Unit economics and 12-month operating model](26-EGYPT-UNIT-ECONOMICS-12-MONTH-MODEL.md) (MRR, ARPA, CAC, LTV, churn, support cost, cash collection and funding gap).
3. [Egypt organic-first marketing channel plan and monthly budget](27-EGYPT-ORGANIC-FIRST-MARKETING-CHANNEL-PLAN.md).
4. [Sales representative hiring, territory, targets and commission agreement](28-EGYPT-SALES-REPRESENTATIVE-HIRING-COMMISSION-POLICY.md).
5. Customer Success, activation, retention, churn and referral playbooks.
6. Clinic go-to-market plan after the salon pilot.

## Sources and research notes

Official vendor pages checked on 2026-12-07:

- Dorak barbers: https://dorakeg.com/en/booking/barbers
- Dorak salons: https://dorakeg.com/en/booking/salons
- AtiqSalon AI Egypt pricing: https://iqsalon.atiqsoft.com/?country=EG
- Tamyaz Barber: https://www.tamyaz.online/en/systems/barber-booking-system
- Blue Plant Labs salons: https://blueplantlabs.com/en/salons

Competitor pricing may change. The vendor pages are the source for the quoted public prices. The comparison does not claim that product scope, support, tax treatment or customer outcomes are equivalent.
