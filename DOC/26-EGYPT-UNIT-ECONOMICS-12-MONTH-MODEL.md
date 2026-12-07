# BookResa — Egypt Unit Economics & 12-Month Operating Model

**Status:** Scenario model for decision support; not an approved budget, public price list or forecast commitment  
**Market:** Egypt  
**Initial segment:** Single-location beauty salons and barbershops  
**Model date:** 2026-12-07  
**Horizon:** 12 months from the first approved paid-feature launch  
**Currency:** EGP  
**Commercial references:** DOC/22, DOC/23, DOC/24 and DOC/25

> **Important launch boundary:** This is a forward-looking model. It does not mean paid Feature Billing is live. DOC/17 remains the production source of truth. Do not collect money for the unreleased feature-billing path, apply these assumptions to production prices, or treat projected revenue as actual revenue.

## 1. Executive decision

BookResa should use a founder-led, evidence-first launch. The first objective is to prove that five real salon/barber businesses can activate, receive real bookings, operate independently and demonstrate willingness to pay for the exact production-ready features they use.

The model has three scenarios:

- **Conservative:** 20 gross new paid workspaces in 12 months; 16.6 expected active workspaces at month 12; 4,135 EGP exit MRR.
- **Base:** 42 gross new paid workspaces; 37.5 expected active workspaces at month 12; 18,726 EGP exit MRR.
- **Aggressive:** 90 gross new paid workspaces; 83.3 expected active workspaces at month 12; 74,905 EGP exit MRR.

The active-workspace totals are expected-value calculations, so decimals represent churn-adjusted planning estimates, not fractional real customers. Actual reporting must use whole workspaces.

**The main finding is cash, not headline MRR:** the conservative and base scenarios remain monthly cash-negative at month 12 after acquisition spend and fixed operating overhead. The aggressive scenario reaches positive monthly operating cash flow during the year, but still carries a cumulative funding gap at its worst point. These results exclude founder compensation, income tax, VAT, legal/compliance costs not included in the fixed-cost placeholder, and any unexpected product or payment incident.

Therefore:

1. Do not hire a 2–3 person sales team before the five-business pilot gate in DOC/22 is passed.
2. Do not scale acquisition before actual trial-to-paid conversion, collection rate, churn and support time are measured.
3. Treat the first 90 days as a validation period, not a growth race.
4. Rebuild the model with actual invoices, time records and CRM outcomes every month.

## 2. Revenue model and accounting boundaries

### 2.1 Modeled revenue

The model treats ARPA as the average monthly consolidated invoice value for one paying workspace's selected, production-approved optional features.

- Six core modules remain included: Appointments, Calendar, Customers, Services, Staff and Notifications.
- Optional features are individually selected and grouped into one consolidated workspace invoice per billing cycle under the product direction documented in DOC/23.
- Revenue starts only after the workspace's trial boundary, a valid invoice, and successful payment reconciliation.
- A trial, trial registration, positive price reaction or open invoice is not collected revenue.
- The 249 / 499 / 899 EGP values are scenario inputs based on the interview anchors in DOC/24. They are not BookResa plan prices, module prices, offers or database values.

### 2.2 Excluded revenue

The model deliberately assigns zero revenue to the following:

- Platform booking commission. It is a separate policy and is disabled by default. Do not include it until separately approved, released, disclosed and collected.
- Customer-count surcharge. The current usage charge is zero.
- Customer booking payment volume. A customer paying for a service through the booking checkout is not subscription revenue for BookResa. Do not count payment volume as BookResa income.
- WhatsApp automation, AI Receptionist, POS, inventory, staff commissions, queue, memberships, deposits or other roadmap capabilities unless each exact workflow is released and commercially approved.
- Paid-feature revenue before DOC/17 release evidence is complete.

No model row may mix subscription revenue, payment-provider settlement volume and a workspace's own service revenue.

## 3. Scenario input assumptions

All values in this section are **illustrative model inputs**, not supplier quotations, approved prices or verified business costs. Replace each with actual evidence as it becomes available.

| Input | Conservative | Base | Aggressive | Treatment |
|---|---:|---:|---:|---|
| Average monthly workspace invoice (ARPA) | 249 | 499 | 899 | Uses DOC/24 interview anchors as sensitivity inputs only |
| Monthly logo churn | 5.0% | 3.0% | 2.0% | Assumption; measure only after renewal cohorts mature |
| Invoice cash-collection rate | 85% | 92% | 96% | Assumption; cash collected divided by invoices due |
| Payment processing fee | 2.5% | 2.5% | 2.5% | Placeholder only; replace with signed Kashier commercial terms |
| Variable service/support cost per active workspace/month | 20 | 30 | 40 | Placeholder for incremental delivery/support cost |
| Fixed operating overhead/month | 5,000 | 8,000 | 15,000 | Planning allowance, not actual BookResa spend |
| Initial launch/setup reserve | 20,000 | 30,000 | 50,000 | One-time planning allowance, not a quote |
| Acquisition marketing cost per new paid workspace | 1,500 | 1,200 | 1,000 | Assumed paid acquisition cost |
| Sales commission | 0% | 10% | 10% | Assumed on the first successfully collected invoice only; not approved |
| Founder salary/draw | Excluded | Excluded | Excluded | Must be added before calling the model fully economic |

**Commission guardrail:** the 10% figure is a scenario assumption solely to expose the economics. It is not the code default, a current production setting, an employment offer or an approved policy. DOC/22 requires written commission terms and verified production settings before recruitment or a promise to a representative. The model pays it once, on the first successfully collected invoice, rather than assuming a perpetual share of every renewal.

**Important source reconciliation:** the current config/sales.php fallback is 25% on the first eligible legacy Subscription payment, then 10% on up to six renewals within six months. Environment values may override the two rates and attribution window; actual production values have not been verified here. The current commission service only processes Subscription payables and is not verified for the new WorkspaceFeatureInvoice path. Therefore, this document's one-time 10% assumption is a sensitivity case, not the current code policy or a forecast of actual commission liabilities. See [DOC/28 — Sales Representative Hiring & Commission Policy](28-EGYPT-SALES-REPRESENTATIVE-HIRING-COMMISSION-POLICY.md) and reconcile the model before approving hiring or payouts.

**Sales payroll guardrail:** there is no fixed sales-representative salary in the scenario table. If BookResa hires salaried representatives, add their actual monthly payroll, employer costs, tools, travel and management time to fixed overhead. Do not count the same sales cost again in acquisition CAC.

## 4. New paid workspace ramp

These are gross new workspaces that have passed trial and paid successfully in the relevant month. They are not leads, demos, signups, free trials or test bookings.

| Month | Conservative | Base | Aggressive |
|---:|---:|---:|---:|
| 1 | 0 | 1 | 2 |
| 2 | 1 | 1 | 3 |
| 3 | 1 | 2 | 4 |
| 4 | 1 | 2 | 5 |
| 5 | 1 | 3 | 6 |
| 6 | 2 | 3 | 7 |
| 7 | 2 | 4 | 8 |
| 8 | 2 | 4 | 9 |
| 9 | 2 | 5 | 10 |
| 10 | 2 | 5 | 11 |
| 11 | 3 | 6 | 12 |
| 12 | 3 | 6 | 13 |
| **Total new paid** | **20** | **42** | **90** |

This ramp is a sensitivity assumption, not a quota. The aggressive case requires a repeatable lead source, adequate onboarding capacity and a proven sales process. It must not be used as a hiring target before the pilot gate passes.

## 5. Twelve-month customer and MRR projection

Active paid workspaces are calculated as:

Ending active workspaces = Opening active workspaces × (1 − monthly churn) + new paid workspaces

MRR is an exit run-rate measure:

Ending MRR = Ending active paid workspaces × ARPA

The following table shows the churn-adjusted expected ending paid workspaces and exit MRR.

| Month | Conservative active | Conservative MRR | Base active | Base MRR | Aggressive active | Aggressive MRR |
|---:|---:|---:|---:|---:|---:|---:|
| 1 | 0.0 | 0 | 1.0 | 499 | 2.0 | 1,798 |
| 2 | 1.0 | 249 | 2.0 | 983 | 5.0 | 4,459 |
| 3 | 1.9 | 486 | 3.9 | 1,952 | 8.9 | 7,966 |
| 4 | 2.9 | 710 | 5.8 | 2,891 | 13.7 | 12,302 |
| 5 | 3.7 | 924 | 8.6 | 4,301 | 19.4 | 17,450 |
| 6 | 5.5 | 1,376 | 11.4 | 5,669 | 26.0 | 23,394 |
| 7 | 7.2 | 1,805 | 15.0 | 7,495 | 33.5 | 30,118 |
| 8 | 8.9 | 2,213 | 18.6 | 9,266 | 41.8 | 37,606 |
| 9 | 10.4 | 2,600 | 23.0 | 11,483 | 51.0 | 45,844 |
| 10 | 11.9 | 2,968 | 27.3 | 13,634 | 61.0 | 54,816 |
| 11 | 14.3 | 3,567 | 32.5 | 16,219 | 71.8 | 64,508 |
| 12 | 16.6 | 4,135 | 37.5 | 18,726 | 83.3 | 74,905 |

| Month-12 indicator | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Gross new paid workspaces during year | 20 | 42 | 90 |
| Expected active paid workspaces | 16.6 | 37.5 | 83.3 |
| Exit MRR | 4,135 | 18,726 | 74,905 |
| Exit ARR run rate (MRR × 12) | 49,620 | 224,712 | 898,860 |

Exit ARR is an annualized month-12 run rate, not the amount collected during the first year and not a claim of contracted annual revenue.

## 6. Unit economics

### 6.1 Contribution per active workspace

The model calculates monthly contribution after collection loss, payment fees and variable service cost:

Monthly contribution = ARPA × collection rate × (1 − payment fee rate) − variable cost per workspace

| Metric | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| ARPA | 249 | 499 | 899 |
| Expected cash collected per workspace/month | 211.65 | 459.08 | 863.04 |
| Payment processing cost (2.5% of collected) | 5.29 | 11.48 | 21.58 |
| Variable service/support cost | 20 | 30 | 40 |
| **Monthly contribution/workspace** | **186.36** | **417.60** | **801.46** |
| Contribution margin on ARPA | 74.8% | 83.7% | 89.1% |

This contribution is before fixed operating overhead, founder compensation, taxes and new-customer acquisition. It is not the same as accounting gross profit until Finance confirms cost classification.

### 6.2 CAC

The scenario CAC includes marketing acquisition cost plus the one-time representative commission on the first successfully collected invoice:

CAC = marketing acquisition cost per new paid workspace + (ARPA × collection rate × first-invoice commission rate)

| CAC component | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Marketing/acquisition cost | 1,500 | 1,200 | 1,000 |
| First-invoice sales commission | 0 | 45.91 | 86.30 |
| **Modeled CAC** | **1,500** | **1,245.91** | **1,086.30** |

This is not yet measured CAC. The CRM must capture campaign spend, sales payroll, commissions, founder selling time and the number of first-time paid workspaces. A second CAC view should include founder time and fixed sales payroll once that capacity exists.

### 6.3 LTV, LTV/CAC and payback

To avoid an unlimited lifetime assumption, modeled lifetime is capped at 36 months:

Modeled customer lifetime = min(1 ÷ monthly churn, 36 months)

LTV = monthly contribution per workspace × modeled customer lifetime

LTV/CAC = LTV ÷ CAC

CAC payback = CAC ÷ monthly contribution per workspace

| Metric | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Monthly churn assumption | 5.0% | 3.0% | 2.0% |
| Modeled lifetime used | 20 months | 33.3 months | 36-month cap |
| **Modeled LTV** | **3,727** | **13,920** | **28,853** |
| Modeled CAC | 1,500 | 1,245.91 | 1,086.30 |
| **LTV/CAC** | **2.5×** | **11.2×** | **26.6×** |
| **CAC payback** | **8.1 months** | **3.0 months** | **1.4 months** |

These ratios are highly sensitive to the assumed ARPA and churn. The aggressive ratio is not proof of attractive economics; it is the mathematical result of a high unvalidated ARPA and low assumed churn. Do not use LTV/CAC as a hiring or fundraising claim until at least two or three renewal cohorts have actual payment and cancellation history. Use realized contribution, not list price, in future LTV calculations.

## 7. Cash collection and operating cash flow

### 7.1 Invoiced vs collected

The first-year model estimates invoices due using the average billable workspace count in each month, then applies the assumed collection rate. A difference remains between invoices due and cash collected; it must not be reported as cash revenue.

| First-year amount | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Modeled invoices due | 18,541 | 82,640 | 334,710 |
| **Modeled cash collected** | **15,760** | **76,028** | **321,321** |

The estimate assumes monthly invoicing and successful settlement only to the extent represented by the collection-rate input. Replace it with the actual billing calendar, trial boundary, invoice issue date, due date and Kashier settlement evidence after release.

### 7.2 Month-12 operating cash flow

Month-12 operating cash flow is calculated after collection loss, payment processing, variable workspace costs, acquisition marketing, first-invoice commissions and fixed operating overhead.

| Month-12 cash item | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Cash collected in month 12 | 3,197 | 15,851 | 66,299 |
| Variable service/support cost | 332 | 1,126 | 3,333 |
| Payment processing | 80 | 396 | 1,657 |
| New-customer acquisition marketing | 4,500 | 7,200 | 13,000 |
| First-invoice sales commission | 0 | 275 | 1,122 |
| Fixed operating overhead | 5,000 | 8,000 | 15,000 |
| **Net monthly operating cash flow** | **-6,715** | **-1,147** | **+32,187** |

The net figures are scenario calculations, not accounting statements.

### 7.3 Cumulative working-capital gap

The following figures include the scenario's one-time launch/setup reserve and the modeled monthly operating cash flows. They exclude founder salary, taxes, VAT and any costs above the fixed-cost allowance.

| Funding indicator | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| One-time setup reserve | 20,000 | 30,000 | 50,000 |
| **Peak cumulative cash deficit during year** | **96,323** | **109,799** | **120,838** |
| Cumulative deficit at month 12 | 96,323 | 109,799 | 31,172 |

The aggressive case has a higher peak deficit because it invests more in acquisition and fixed overhead while the customer base is still building. It becomes monthly cash-positive later in the model, but it does not recover the cumulative cash deficit by month 12.

These figures are not a funding request. Before choosing a cash reserve, replace all cost placeholders with actual Hostinger/infrastructure, payment, accounting, support, marketing, travel and payroll amounts, then add a contingency reserve.

## 8. Break-even analysis

For a stable customer base, new paid customers are needed to replace expected churn. A simplified steady-state cash break-even formula is:

Break-even active workspaces = fixed monthly overhead ÷ (monthly contribution − monthly churn × CAC)

| Break-even indicator | Conservative | Base | Aggressive |
|---|---:|---:|---:|
| Monthly contribution/workspace | 186.36 | 417.60 | 801.46 |
| Churn replacement cost/workspace/month (churn × CAC) | 75.00 | 37.38 | 21.73 |
| Net contribution after churn replacement | 111.36 | 380.23 | 779.74 |
| Fixed operating overhead/month | 5,000 | 8,000 | 15,000 |
| **Steady-state cash break-even active workspaces** | **45** | **22** | **20** |

The calculation excludes founder compensation. To include an owner salary, add it to monthly fixed overhead before dividing. For example, adding a 15,000 EGP monthly founder salary to the Base case changes the modeled threshold to approximately 61 active paid workspaces.

Break-even is not an instruction to acquire that number of accounts at any cost. It assumes that collection, churn, ARPA, unit cost and CAC remain stable. It also excludes growth acquisition beyond the amount needed to replace churn.

## 9. Sales team and commission economics

### 9.1 Recommended hiring sequence

**Stage A — founder-led pilot:** work with up to five salons/barbers. Keep fixed sales payroll at zero. Record the founder's sales and onboarding hours separately so the true cost of founder-led acquisition is visible.

**Stage B — controlled representative test:** only after the pilot gate in DOC/22 is achieved, test one representative with written terms, a defined territory and an attributable CRM pipeline. Start with one person, not three.

**Stage C — scale only from evidence:** add a second or third representative only when the first representative repeatedly achieves qualified conversations, held demos, activated workspaces and paid conversions without excessive developer support.

Do not hire on registrations, lead volume or verbal commitments alone.

### 9.2 Proposed commission controls — approval required

The model's 10% commission is a one-time first-invoice assumption for the Base and Aggressive cases. Before using any rate, the company must approve a written agreement that states:

- which CRM attribution makes the representative eligible;
- commission is earned only after the first eligible invoice is successfully collected and reconciled;
- how refunds, reversals, duplicate leads, existing accounts and cancellations are treated;
- whether taxes, payment fees or discounts are excluded from the commission base;
- payout timing, documentation, termination and dispute handling;
- whether future renewals earn any commission (not assumed by this model).

The commission rate in source code or an environment variable is not an approved compensation agreement. Check production settings and finance approval; do not infer a live policy from defaults.

### 9.3 Representative scorecard

Evaluate each representative weekly and monthly:

- new relevant businesses identified;
- two-way owner/manager conversations;
- qualified leads;
- demos scheduled and held;
- completed trial setups;
- first real customer bookings;
- first successfully collected paid invoices;
- trial-to-paid conversion for outcomes that are due;
- CAC including attributable sales payroll and marketing;
- cancellations, refunds and lost reasons;
- founder/developer support time required per activation.

## 10. Support and operating capacity

A low ARPA business can become unprofitable through onboarding and support time even when hosting is inexpensive. Track these values per workspace:

- founder/employee onboarding minutes;
- first-response and resolution time;
- support requests per workspace per month;
- technical escalations;
- messaging/provider costs if a paid messaging feature is released;
- failed or duplicate payment events and refund handling time;
- workspace activation time from setup completion to first real booking.

Before scaling, define a standard onboarding checklist, support channel, business-hours response target, escalation owner and paid/custom-work boundary. Do not provide unlimited bespoke onboarding under a low monthly price without measuring its cost.

## 11. Sensitivity tests and decision rules

Update the model when any of these changes materially:

| Variable | What to test | Decision impact |
|---|---|---|
| ARPA | Actual average invoice per paying workspace, after discounts | Determines revenue and contribution |
| Paid conversion | Paid outcomes / trials whose outcome is due | Determines acquisition volume |
| Churn | Paid workspaces lost / opening paid workspaces | Determines retention and LTV |
| Collection | Settled invoices / invoices due | Determines cash runway |
| CAC | Attributable marketing + sales cost / new paid workspace | Determines acquisition efficiency |
| Support cost | Onboarding and monthly support time × loaded hourly cost | Can erase low-price contribution |
| Payment fee | Contracted Kashier rate and any fixed transaction fee | Directly changes contribution |
| Commission | Approved written representative agreement | Changes acquisition economics and incentives |
| Feature mix | Actual paid-feature combinations and effective invoice value | Determines ARPA and product priorities |

Use these decision rules:

1. Do not promote any scenario to a forecast until actual data exists for at least one complete trial-to-paid cohort.
2. Do not expand sales headcount if the five-pilot activation gate is not met, if core booking reliability is weak, or if support requires repeated engineering intervention.
3. Pause paid acquisition if CAC payback exceeds the customer lifetime evidence or if collections are materially below the model.
4. Revisit prices only after 20 qualified interviews and actual willingness-to-pay evidence, as specified in DOC/24.
5. Do not use an optimistic LTV/CAC ratio to excuse weak cash flow. Cash collection and working capital remain separate gates.
6. Never recognize unpaid invoices, trials, demo activity or booking GMV as collected subscription revenue.

## 12. Actual-data collection template

Use the existing Sales CRM and verified billing/payment records. Do not invent new CRM statuses or write sensitive customer details into lead notes.

| Metric | Required source | Review |
|---|---|---|
| Prospects and source | Sales CRM | Weekly |
| Qualified leads and demos | Sales CRM notes/statuses | Weekly |
| Trials started and actual trial dates | Workspace/subscription records | Weekly |
| Activated businesses | First real customer booking evidence | Weekly |
| Paid conversion | Paid invoice/payment reconciliation | Monthly |
| ARPA | Settled feature invoices ÷ paying workspaces | Monthly |
| MRR | Active paid recurring feature value at month end | Monthly |
| Cash collection rate | Settled amount ÷ amount due | Monthly |
| Churn | Paid workspace cancellations/losses over opening paid base | Monthly |
| CAC | Attributable sales + marketing cost ÷ new paid workspaces | Monthly |
| Contribution | Collected revenue less payment and variable service costs | Monthly |
| Support cost | Recorded time × loaded hourly cost | Monthly |
| Refunds/reversals | Payment and invoice ledger | Monthly |

Every monthly close should record: opening paid workspaces, additions, churn, ending paid workspaces, MRR, invoices due, collections, overdue balances, refunds, acquisition spend, commissions, direct costs, fixed costs and cash balance.

## 13. First 90-day financial validation plan

### Days 1–15 — release and measurement readiness
- Close the applicable production gates in DOC/17 before collecting paid-feature invoices.
- Verify the public pricing presentation against the actual released feature catalogue and approved terms.
- Confirm Kashier sandbox success, decline, timeout, duplicate, late settlement, refund and reversal evidence.
- Confirm production scheduler, invoice timing, legal/tax invoice policy, support ownership and refund/cancellation wording.
- Define finance categories for subscription revenue, payment settlement, fees, refunds, commissions and operating costs.

### Days 16–45 — five-business pilot
- Activate up to five salon/barber pilot workspaces using DOC/22.
- Record setup effort, first real booking, support effort, feature requests and trial dates.
- Conduct the 20 qualified price interviews described in DOC/24.
- Do not charge for unreleased features or promise any roadmap feature.

### Days 46–90 — paid-cohort decision
- Review outcomes for trials whose full decision window has elapsed.
- Calculate actual ARPA, first paid conversion, CAC, collection rate and onboarding cost.
- Test one representative only if the pilot's activation, reliability and willingness-to-pay gates are met.
- Replace the scenario inputs with actuals and rerun the 12-month forecast.
- Continue, revise or stop the salon acquisition experiment based on evidence.

## 14. Final commercial position

The model does not support hiring a large sales team or spending aggressively before the first cohort is validated. The Base scenario is a useful planning case, not a commitment: it ends month 12 with approximately 38 active paid workspaces and 18.7k EGP MRR on its assumptions, while still requiring working capital and remaining sensitive to founder time, taxes and collection.

The launch-stage channel and budget rules are documented in [DOC/27 — Egypt Organic-First Marketing Channel Plan](27-EGYPT-ORGANIC-FIRST-MARKETING-CHANNEL-PLAN.md). Its initial recommendation is organic-only with no paid media; activate a paid test only after the stated pilot and release gates. Recruitment policy should follow actual conversion and CAC evidence, not precede it.

## 15. Source-of-truth documents

- DOC/17 — Production Readiness: live release and operational evidence.
- DOC/22 — Egypt 5-Salon Pilot & Founder-Led Growth Playbook: pilot gate, activation definition and CRM operating model.
- DOC/23 — Modular Workspace Module Catalog: included/free/paid/admin-only entitlement behavior and billing boundaries.
- DOC/24 — Egypt Commercial Pricing Strategy: market anchors, pricing validation, feature-billing launch blockers and approval rules.
- DOC/25 — Egypt Salon & Barber Competitive Landscape: competitive scope, capability boundaries and claims.
- DOC/07 — Legacy Subscription, Usage and Current Feature Billing: invoice, collection and usage separation.

Where this model conflicts with live production settings or verified accounting records, use the live evidence and update this document.