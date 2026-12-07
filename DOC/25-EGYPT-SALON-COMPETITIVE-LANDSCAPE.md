# BookResa — Egypt Salon & Barber Competitive Landscape

**Status:** Competitive research and sales-positioning reference  
**Market:** Egypt  
**Launch segment:** Beauty salons, barbershops and men's grooming shops  
**Research date:** 2026-12-07  
**Owner:** Founder / Business Development  
**Product truth source:** Current code/docs on \`main\`; production truth remains DOC/17 and requires live evidence.

This document compares public competitor claims with BookResa's documented implementation boundaries. Competitor claims are self-reported public vendor statements and have not been independently tested. They do not prove product quality, market share, customer numbers or business outcomes.

## 1. Executive positioning

BookResa should initially compete as a **booking-first workspace for small appointment-led teams**, not as a complete salon ERP, POS, inventory or multi-branch operating suite.

Prioritize businesses with:
- one operating location;
- an owner or manager directly involved in setup;
- approximately 2–10 service providers (qualification guidance, not a product limit);
- repeat appointments with defined services, durations and prices;
- bookings currently coordinated through WhatsApp, calls, Instagram DMs, notebooks or spreadsheets;
- a practical need to coordinate staff schedules and customer self-booking;
- no immediate requirement for full cash-drawer, stock-ledger, payroll or chain-wide branch accounting.

**Core commercial message:**

> BookResa ينظّم حجوزات النشاط وخدماته ومواعيد فريق العمل في مكان واحد، ويوفر للعميل صفحة حجز إلكترونية يختار منها الخدمة والموعد المتاح.

This describes the current booking proposition. It does not promise more customers, higher revenue, fewer no-shows or automated WhatsApp messaging without measured evidence and production verification.

## 2. Competitor set and category

The selected sample contains three relevant products with different competitive models:

| Competitor | Category | Why it matters |
|---|---|---|
| [Dorak](https://dorakeg.com/en/booking/salons) | Direct appointment-booking SaaS for salons and barbers | Closest price and booking-workflow comparison in this sample |
| [AtiqSalon AI](https://iqsalon.atiqsoft.com/egypt) | Broader salon/barber operating suite | Competes for established teams that want bookings plus POS, staff, inventory and marketing |
| [Tamyaz Barber](https://www.tamyaz.online/en/systems/barber-booking-system) | Barber-specific operating system | Stronger fit for barbershops that need POS, cash closing, barber compensation, inventory and branches |

This is a focused competitor sample, not a claim that these are the only competitors in Egypt. General calendar tools and custom software projects are excluded from the direct SaaS comparison.

## 3. Public competitor benchmark

### 3.1 Dorak — closest booking-first competitor

Public page: https://dorakeg.com/en/booking/salons

The vendor page checked on 2026-12-07 advertises:
- booking page linked from Instagram, with customers choosing service, stylist and time;
- team schedules, live availability and customer self-service booking without customer app installation or account sign-up;
- multiple services in one booking;
- staff commission calculated from completed work;
- client visit/spend history and WhatsApp reminders;
- walk-in entry and a shared daily queue;
- daily drawer close and cash/card/transfer totals;
- owner/team permissions.

Published Egypt prices:
- Starter: **249 EGP/month**, up to 2 team members;
- Pro: **499 EGP/month**, up to 6 team members, with accounts/revenue and reports;
- Business: **899 EGP/month**, unlimited team members;
- additional team member: **59 EGP/month**;
- 14-day trial; annual billing is advertised at 10 months' price for 12 months; no commission on bookings is advertised.

**Competitive implication:** Dorak is the closest reference for a customer who wants appointment booking with a relatively simple subscription. It markets features BookResa should not claim today, particularly WhatsApp messaging, staff commissions, walk-in queue and cash closing. A booking link alone is not enough differentiation.

### 3.2 AtiqSalon AI — broader operations suite

Public Egypt page: https://iqsalon.atiqsoft.com/egypt

The vendor describes one portal for salons, barbers, spas and wellness businesses, including bookings, CRM, POS, staff, inventory, marketing and AI. It states that customers can book through the business's own link or counter flow and that it does not take a commission on those sales.

Published Egypt prices checked on 2026-12-07:
- Starter: **990 EGP/month**, one location and up to 3 staff;
- Growth: **1,790 EGP/month**, one location and up to 10 staff;
- Professional: **2,990 EGP/month**, up to 2 locations;
- Multi-branch: **4,790 EGP/month**, up to 5 locations;
- list prices explicitly exclude 14% VAT;
- 14-day trial and annual offer of 10 months for 12 are advertised.

**Competitive implication:** Atiq is not a like-for-like low-cost booking-only comparison. It anchors the higher end with a broader operating bundle. BookResa should not justify equivalent prices until its own operational modules are complete, supportable and production-tested.

### 3.3 Tamyaz Barber — specialist barber operations

Public page: https://www.tamyaz.online/en/systems/barber-booking-system

The vendor advertises:
- barber commission or fixed salary calculation from invoices;
- POS and invoices tied to each barber and cash drawer;
- daily/shift cash-drawer opening and closing split by payment method;
- branch expenses and net profit;
- bookings, barber schedules and live queue board;
- online booking link;
- customer follow-up;
- inventory with stock issue/count/low-stock functions;
- shifts/attendance, branch permissions;
- reports by busy hours, barber and branch;
- Arabic mobile, tablet and desktop experience.

The page states 8+ operating branches and a price of **3,000 EGP/month per branch**. It also advertises lower effective monthly rates for 3-, 6- and 12-month prepayment, up to 25% annual savings.

**Competitive implication:** Tamyaz is a specialist competitor for barbershops that want to control the complete shop operation, not just bookings. Its advertised price is attached to a much broader feature surface. BookResa should not compete on the same promise until the missing operational workflows are built and verified.

## 4. Feature comparison — public claims vs BookResa scope

### Legend
- **Implemented in source:** capability is documented in the current repository and has supporting implementation/tests; not automatic proof of the specific production deployment.
- **Partial / limited:** a related workflow exists, but not the full competitor capability.
- **Not a complete workflow:** do not market it as available.
- **Competitor advertised:** stated on a public vendor page; independently unverified.

| Capability | BookResa | Dorak | AtiqSalon AI | Tamyaz Barber |
|---|---|---|---|---|
| Public customer booking link | Implemented in source | Advertised | Advertised | Advertised |
| Staff schedules and availability | Implemented in source | Advertised | Advertised | Advertised |
| Services with duration and price | Implemented in source | Advertised | Advertised | Advertised |
| Customer profiles/history | Implemented in source | Advertised | CRM advertised | Follow-up/history advertised |
| Calendar and booking lifecycle | Implemented in source | Advertised | Booking advertised | Booking advertised |
| Booking reminders | Database/email and scheduled workflow; verify live delivery | WhatsApp options advertised | Messaging/marketing claims; exact scope to verify | Customer follow-up advertised |
| Automated WhatsApp confirmations/reminders | Not verified as production-ready BookResa capability | Advertised, with business setup/opt-in conditions | Messaging/AI claims; exact scope to verify | Not clearly specified on reviewed page |
| Walk-in queue board | Not a complete workflow | Advertised | Counter/POS positioning; exact queue behavior to verify | Live queue advertised |
| Staff commissions or payroll | Staff commission is not implemented as a complete workflow | Commission advertised | Staff module advertised; exact commission rules to verify | Commission or fixed salary advertised |
| POS and sales invoices | Not a complete workflow | Daily accounts/drawer functions advertised; full POS scope to verify | POS advertised | POS/invoices advertised |
| Daily cash-drawer close | Cash booking collection ledger exists; not a POS drawer/shift close | Advertised | Counter/till positioning; exact close workflow to verify | Advertised |
| Inventory and stock issue | Registered optional module does not prove a complete inventory workflow | Not a primary claim on reviewed page | Inventory advertised | Inventory advertised |
| Branch-wide operation | Registered \`branches\` key is not proof of complete multi-branch operations | Full branch behavior to verify | Multi-location tiers advertised | Multi-branch workflow advertised |
| Advanced vertical reports | Standard reporting exists; do not claim full salon financial/commission reporting | Reports and no-show reporting advertised | Commercial/operational reporting claims | Daily/hourly and branch/barber reports advertised |
| Customer booking deposit | Not implemented; online checkout charges full service price | Deposit workflows mentioned in public content; verify exact flow | Take-payment claims; deposit behavior requires demo | Not specified on reviewed page |
| Individual feature selection and entitlement billing | Implemented in source; production feature-billing release is not verified in DOC/17 | Fixed subscription tiers advertised | Fixed location/staff tiers advertised | Per-branch operating-suite subscription advertised |

The matrix is deliberately conservative. Where a public vendor page does not state a behavior clearly, it is marked as requiring verification rather than assuming absence or presence.

## 5. BookResa's defensible differentiation

Build the initial position around:
1. **Booking-first simplicity:** demonstrate service setup, staff assignment, availability and the customer booking journey.
2. **Workspace instead of one-size-fits-all package:** the product direction allows customers to keep core booking capability and choose eligible add-ons individually. Do not sell the new feature-invoice path until its production release is verified.
3. **Arabic/English foundation:** demo the actual Arabic RTL workflow rather than merely stating localization exists.
4. **No unnecessary customer account:** show the customer journey supported by the current public booking page, without requiring customers to install BookResa.
5. **Owner-led onboarding:** configure services, durations, prices, team, working hours and booking link with the owner; success is the first real customer booking, not account creation.

These are positioning hypotheses. Their commercial value must be proven through demos, activation and willingness-to-pay evidence.

## 6. What BookResa must not claim today

Sales and public marketing must not state or imply that BookResa currently provides:
- automatic WhatsApp confirmations/reminders or an AI receptionist available to all customers;
- a complete POS, receipt/invoice, till or daily drawer-close workflow;
- employee commission/payroll calculation;
- walk-in queue and live waiting-room management;
- complete inventory purchasing, stock issuing and low-stock operations;
- complete multi-branch operations;
- deposit/partial online booking checkout;
- statutory VAT invoicing/accounting;
- guaranteed customer acquisition, revenue growth or no-show reduction;
- live paid-feature checkout until DOC/17 production release gates are complete.

Important distinctions:
- BookResa's **platform booking commission** is not salon employee commission. The former is independently controlled and disabled by default; it is not a barber/staff payroll feature.
- BookResa's **cash booking ledger** is not a POS or daily till-closing system.
- A module key being registered or visible in the catalog does not prove its entire vertical workflow is ready.
- Source code and CI do not prove production migration, activation or third-party delivery.

## 7. Sales qualification and positioning by competitor

### Prospect currently using WhatsApp and notebooks
Position BookResa around fewer manual scheduling steps:
- central service and staff schedule;
- live bookable availability;
- customer-facing booking link;
- owner visibility of bookings and schedule changes.

Ask how the business currently confirms and reminds customers. Do not promise automated WhatsApp delivery.

### Prospect comparing BookResa with Dorak
Acknowledge Dorak's published price and feature set. Do not claim BookResa is cheaper or has more functions. Ask which matters most:
- simple online booking and schedule coordination;
- official WhatsApp reminders;
- staff commission;
- walk-ins and queue;
- daily cash close and accounts;
- customer history and reports.

If WhatsApp, employee commissions, queue or cash close is a mandatory buying requirement, record it as a product-fit gap rather than trying to sell around it.

### Prospect comparing with Atiq or Tamyaz
Ask whether the prospect needs a booking system or a full operating system with POS, inventory, cash drawer, staff compensation and branches. If the latter is required immediately, BookResa is not a like-for-like substitute. Keep the lead qualified for a future milestone only with the prospect's permission; do not quote a feature delivery date.

## 8. Product gap priority — validate demand before building

This is a prioritization hypothesis for the first 20 qualified salon/barber interviews. Measure frequency, willingness to pay and operational impact before committing development.

| Priority | Gap / opportunity | Why it matters | Evidence to gather |
|---|---|---|---|
| P0 | Public pricing page aligned with feature billing | Current public \`/pricing\` view reads legacy Plan records while product direction is feature selection | Verify live page; retire Plan cards or redesign around approved Feature Catalog values |
| P1 | Reliable WhatsApp booking confirmations/reminders | Direct competitive comparison with Dorak and common operational expectation | Number of owner requests; consent/provider setup; delivery and opt-out needs |
| P1 | Deposits and cancellation/no-show policy | Protects high-demand slots and long services | Deposit request frequency; payment channel; cancellation/refund rules |
| P1 | Walk-ins and queue | Especially relevant to barbers with short, frequent visits | Walk-in share and queue ownership |
| P1 | Staff commission tracking | Common operational concern | Existing formulas, disputes and willingness to pay |
| P2 | POS, cash drawer and daily closing | Expands from booking to shop operations, with financial complexity | Existing POS use and reconciliation needs |
| P2 | Packages, prepaid sessions and memberships | Can support repeat services and prepaid revenue | Redemption, expiry, refund and transfer rules |
| P2 | Customer retention and reactivation | Useful for repeat-visit businesses | Consent-based follow-up and repeat-visit needs |
| P3 | Shared inventory and retail stock | More complex; not essential to prove booking-first value | SKUs, consumption, suppliers and stocktake process |
| P3 | Multi-branch controls | Needed for chains, not first single-location pilot | Cross-branch staff, pricing, calendars, reports and permissions |

Do not start all P1/P2 work in parallel. Select the highest repeated, monetizable pain after interview evidence, then scope and test one complete workflow.

## 9. First 20 interviews — competitor discovery questions

In addition to DOC/24 price research, record in existing Sales CRM lead notes:
1. Which system or tools do you use for bookings?
2. What do you pay monthly for software or the time spent maintaining bookings?
3. Do customers book online today? What share still comes through calls or WhatsApp?
4. Do you need appointment-only scheduling, or do walk-ins and a live queue matter?
5. Do you need automatic WhatsApp confirmations/reminders, or is a manual message enough?
6. Do you calculate staff commissions? Is the current method disputed or time-consuming?
7. Do you use a POS, cash drawer, invoices, inventory or accounting system?
8. Is the owner operating one branch or multiple locations?
9. Which single missing feature would prevent you from switching?
10. After a BookResa demo, which exact workflow would you pay to replace first?

Do not collect private customer records or sensitive appointment data during competitive discovery.

## 10. Approved short sales responses

**"Does BookResa do everything a salon system does?"**

لا، BookResa مركز حاليًا على تنظيم الحجوزات والخدمات والموظفين وإتاحة الحجز أونلاين. بنحدد احتياج المكان الأول، وأي وظيفة إضافية مش متاحة حاليًا بنوضح ده قبل الاتفاق.

**"Why should I use BookResa instead of a full POS/management suite?"**

لو أولويتك الأساسية تنظيم المواعيد وتمكين العميل من الحجز بنفسه، نقدر نعرض لك المسار ده بشكل مباشر. لو محتاج POS ومخزون وإغلاق خزنة وعمولات موظفين في نفس النظام، لازم نقارن الوظائف المطلوبة قبل قرار التبديل.

**"Do you send WhatsApp reminders automatically?"**

ما نوعدش بده قبل ما تكون قناة WhatsApp مفعّلة ومختبرة للنشاط. نوضح قنوات الإشعار المتاحة في النسخة الفعلية وقت العرض.

**"How much does it cost?"**

نعرض فقط السعر الظاهر في عرض تجاري معتمد وقت البيع. أرقام 249/499/899 في DOC/24 أسئلة بحثية وليست أسعار BookResa.

## 11. Go-to-market recommendation

- Start with single-location salons and barbershops that primarily need appointments, staff availability and customer self-booking.
- Do not target established multi-branch chains as the first cohort if POS, cash close, payroll and inventory are mandatory.
- Use Dorak as the closest entry-price and booking-feature benchmark.
- Use Atiq and Tamyaz as broader operations-suite benchmarks, not direct proof that BookResa should immediately match their scope.
- Keep clinics as the second vertical after the salon pilot. Do not reuse salon/barber messaging for clinical workflows.
- Every competitor comparison used with a customer must identify what is included, what is missing and whether BookResa's equivalent has been verified in production.

## 12. Evidence and source register

Official vendor sources reviewed on 2026-12-07:
1. Dorak salon product and pricing: https://dorakeg.com/en/booking/salons
2. Dorak barber pricing: https://dorakeg.com/en/booking/barbers
3. Dorak salon workflow/commission/cash content (vendor article published 2026-11-02): https://dorakeg.com/en/blog/salon-booking-software
4. AtiqSalon AI Egypt market and pricing: https://iqsalon.atiqsoft.com/egypt
5. Tamyaz Barber Egypt product and pricing: https://www.tamyaz.online/en/systems/barber-booking-system

Prices and feature claims can change. Recheck pages before using prices in an external offer. Competitor content is self-reported and has not been independently tested.

## 13. Internal source-of-truth documents

- DOC/05 — Booking Availability: public booking, services, schedule and availability.
- DOC/06 — Payments: full-price booking checkout, cash ledger, deposit gap and payment context.
- DOC/15 — Implementation Checklist: source-level implementation boundary.
- DOC/16 — Notifications: current notification channels and scheduler.
- DOC/17 — Production Readiness: live deployment and third-party/infrastructure evidence.
- DOC/22 — Egypt 5-Salon Pilot and Founder-Led Growth Playbook.
- DOC/23 — Modular Workspace Entitlements and Master Module Catalog.
- DOC/24 — Egypt Commercial Pricing Strategy.

When sources disagree, production evidence in DOC/17 determines what may be sold live; DOC/15 and domain documents determine what is present in source; DOC/23 distinguishes registered from complete and proposed modules.
