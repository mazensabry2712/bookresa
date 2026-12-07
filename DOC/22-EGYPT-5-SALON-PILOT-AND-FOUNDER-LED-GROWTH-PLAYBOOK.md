# BookResa — Egypt 5-Salon Pilot & Founder-Led Growth Playbook

**Status:** Operating plan — ready for founder-led execution  
**Market:** Egypt  
**Initial segment:** Beauty salons and barbershops  
**Pilot size:** 5 businesses  
**Review period:** First 30 days  
**Owner:** BookResa founder / business development

This plan is an operating guide, not a forecast. Targets below are hypotheses to test and must be updated with actual CRM evidence.

## 1. Executive decision

BookResa remains a multi-sector appointment SaaS, but the first acquisition campaign will focus on one understandable use case: beauty salons and barbershops.

The first objective is not broad reach or a large sales team. It is to activate five real businesses, observe their daily use, identify onboarding friction, collect measurable outcomes, and learn whether the product's value supports paid conversion.

Do not begin with clinics in the same campaign. Clinic workflows and compliance expectations are more specialized; expand to that segment after the salon pilot validates onboarding, booking reliability, support and retention.

## 2. Ideal pilot customer

Prioritize a business that:

- Has one location and approximately 2–10 staff members (qualification guidance, not a hard product limit).
- Offers appointment-based services with clear durations and prices.
- Currently manages bookings through WhatsApp, phone calls, DMs, notebooks or spreadsheets, or has a specific gap in its existing tool.
- Has an owner or manager who can make the decision and participate in setup.
- Is willing to test a public booking link with real customers during the pilot.
- Can share business operating information needed to configure the workspace.

Deprioritize a business that has no recurring appointments, cannot identify a decision-maker, is unwilling to test the workflow, or expects unapproved custom development.

## 3. What we are selling

**Positioning:** BookResa helps appointment-based businesses organize services, staff availability, schedules and customer bookings in one workspace, with a public booking page customers can use online.

**Core promise for the first pilot:** reduce manual appointment coordination and make availability clearer for both the business and its customers.

Do not promise specific revenue increases, no-show reductions, integrations, automated payments, custom features or capabilities unless they have been verified in the live product.

Use [DOC/25 — Egypt Salon & Barber Competitive Landscape](25-EGYPT-SALON-COMPETITIVE-LANDSCAPE.md) as the approved capability/claims comparison. A competitor's feature is not a BookResa feature; distinguish implemented, registered, proposed and production-verified scope.

The first demo should show only the relevant workflow:

1. A customer-facing booking page.
2. Services, duration and price.
3. Staff and service assignment.
4. Working hours, breaks and availability.
5. A booking appearing in the business workspace.
6. How the owner reviews and manages the booking.

Keep the demo to 10–15 minutes. Ask about the current process before opening the product.

## 4. Commercial guardrails

- Use the current public pricing page and active plan terms at the moment of the conversation. Do not quote remembered prices.
- Apply the pricing research and approval rules in [DOC/24 — Egypt Commercial Pricing Strategy](24-EGYPT-COMMERCIAL-PRICING-STRATEGY.md). Its EGP price anchors are research hypotheses, not approved public prices or live module prices.
- The StartWorkspaceTrial service starts the system-managed trial only after workspace onboarding is marked complete. The current system trial is designed for 14 days; verify the live production plan and actual start/end dates before promising a date to a prospect.
- The public demo workspace is a separate read-only sample. Do not use it as a real pilot workspace and do not place a real business's customer data in it.
- Do not promise a discount, free extension, feature delivery date, payment method or integration without written approval.
- Keep subscription charges separate from any payment-provider fees or booking charges.
- The current config/sales.php source fallback is 25% on the first eligible legacy Subscription payment, then 10% on up to six renewals within six months; environment overrides and live production values are not verified here. The current commission service only handles legacy Subscription payables and is not verified for new WorkspaceFeatureInvoice payments. Do not recruit or promise commissions using code defaults. Complete the technical, Finance and legal gates in [DOC/28 — Sales Representative Hiring & Commission Policy](28-EGYPT-SALES-REPRESENTATIVE-HIRING-COMMISSION-POLICY.md) first.
- A trial is not a paid customer. A registration is not an activated business.

## 5. CRM operating model — use the existing BookResa Sales CRM

The current CRM supports these lead states:

| CRM status | How the team should use it |
|---|---|
| new | Business identified and recorded; no meaningful conversation yet |
| contacted | Two-way conversation has begun |
| qualified | Decision-maker, recurring appointment use case, pain and willingness to test are confirmed |
| trial | Trial subscription exists; product observer updates the lead when the trial subscription is created |
| trial_expired | Trial subscription expires or is cancelled and no current trial remains |
| converted | First eligible subscription payment is collected and recorded by the payment commission service |
| lost | Prospect explicitly declines, is not a fit, or requests no further contact |

There is no separate demo CRM status in the current controller. Record the demo date, outcome, objection and next action in the lead notes; do not try to create an unsupported status.

**Required fields when creating a lead:** business name, business type, representative, source, and at least one useful contact route where available. Record a next follow-up date and a specific action.

**Available lead sources:** field_visit, phone, social, referral, other.

**After self-service signup:** link the lead to the correct workspace using the CRM's workspace-attach action when referral capture has not already attributed it. The attach workflow validates contact matching and eligibility. Do not link a lead to a workspace based on name similarity alone.

**Referral links:** referral first-touch capture is cookie/session based and the configured attribution window defaults to 14 days. Use individual representative links only after creating and verifying the representative record. Referral attribution does not claim an existing paid subscriber retroactively.

## 6. Qualification questions

Ask in this order:

1. How do customers currently book — WhatsApp, phone, walk-in, social messages or an existing system?
2. Who manages the schedule, and how many staff members take bookings?
3. What is the most frequent problem: double bookings, late confirmations, staff availability, rescheduling, missed messages or customer follow-up?
4. Do services have fixed durations and prices? Are staff qualified for different services?
5. Who decides whether to adopt a booking system?
6. Would the business test a booking link with real customers for two weeks if setup is straightforward?

A lead is qualified only when there is a real recurring appointment use case, access to the decision-maker, a meaningful problem and a concrete agreement on the next step.

## 7. Founder-led outreach sequence

Use personalized, permission-based contact. Prefer public business contact channels. Do not scrape private contact details, send bulk repetitive messages, or continue after an opt-out.

### First contact — WhatsApp / social DM

مساء الخير أ/ [الاسم]، أنا مازن من BookResa. شفت [اسم النشاط] وحبيت أسأل حضرتك: الحجوزات عندكم بتتسجل حاليًا على واتساب أو التليفون، ولا بتستخدموا نظام مخصص؟

BookResa بيساعد الصالونات تنظّم الخدمات والمواعيد والموظفين، ويوفر لينك يقدر العميل يحجز منه أونلاين. هل مناسب أسألك سؤالين عن طريقة الحجز عندكم، ولو فيه احتياج أوريك تجربة قصيرة؟

### Discovery question

شكرًا لحضرتك. أكتر حاجة بتاخد وقت عندكم حاليًا: تأكيد المواعيد، تعارض الحجوزات، تنظيم مواعيد الموظفين، ولا متابعة العملاء؟

### Demo invitation

على حسب اللي حضرتك قلته، أقدر أوريك في 10–15 دقيقة إزاي نضيف الخدمات والموظفين وساعات العمل، والعميل يحجز من لينك خاص بالنشاط. نحدد وقت مناسب؟

### After demo

تشرفت بوقتك. اتفقنا إن أهم نقطة عندكم هي [المشكلة]. الخطوة المقترحة إننا نجهّز مساحة عمل للنشاط ونضيف الخدمات والفريق والمواعيد، وبعدها نختبر أول حجز. هل نبدأ بإعداد النشاط؟

### Trial setup

خلّينا نجهّز البيانات الأساسية سوا: الخدمات وأسعارها ومدتها، الموظفين، أيام وساعات العمل، وفترات الراحة. بعد اكتمال الإعداد تبدأ فترة التجربة المتاحة داخل المنصة، ونراجع أول حجز فعلي مع بعض.

### Trial midpoint

حابب أتأكد إن النظام بقى مفيد في الشغل اليومي: هل استقبلتم حجز من اللينك؟ هل المواعيد والموظفين ظاهرين صح؟ إيه أكتر حاجة محتاجة توضيح أو تحسين؟

### Closing

بما إنكم جرّبتوا [العملية] وحققنا [النتيجة الملموسة]، خلّينا نراجع الباقة المناسبة وسعرها الظاهر حاليًا على BookResa قبل انتهاء التجربة، ونحدد هل هنكمل ولا فيه نقطة لسه محتاجة حل.

### No response

مساء الخير أ/ [الاسم]، متابعة أخيرة بخصوص سؤالي عن تنظيم الحجوزات في [اسم النشاط]. لو الموضوع مش مناسب حاليًا مفيش أي مشكلة، ومش هكرر الرسائل.

One polite follow-up is enough unless the prospect replies or explicitly asks for another follow-up.

## 8. The 15-minute demo

| Time | Show | Ask / confirm |
|---|---|---|
| 0–2 min | Confirm their current workflow | What is the real operational pain? |
| 2–5 min | Public booking page | Would their customers understand how to book? |
| 5–8 min | Services and staff assignment | Are durations, prices and staff eligibility correct? |
| 8–11 min | Working hours and calendar | Can the team maintain availability and breaks? |
| 11–13 min | Booking management | Who will confirm, reschedule and follow up? |
| 13–15 min | Pilot next step | Who will set up the workspace, and by when? |

Do not turn the demo into a tour of every dashboard feature. The next step should be explicit.

## 9. Five-business pilot activation checklist

For each pilot business, record evidence for:

1. Decision-maker and use case confirmed.
2. Current booking process and pain documented.
3. Workspace created and email verified.
4. Business profile, locale and contact details checked.
5. Services, duration and prices configured.
6. Staff accounts and service assignments configured.
7. Working hours, breaks and days off configured.
8. Public booking page checked on a mobile device.
9. A test booking completed and its status understood.
10. Booking notifications checked.
11. Owner/receptionist trained on the daily workflow.
12. First real customer booking received.
13. Week-one feedback recorded.
14. Trial midpoint review completed.
15. Paid-plan decision and next step recorded.

**Activation definition:** the business has completed setup and received its first real customer booking. Test bookings do not count as activation.

Do not allow setup delays to consume the trial unknowingly. Schedule the setup session, complete the minimum working configuration, and verify the actual trial start date in the workspace.

## 10. Trial follow-up cadence

Use the actual trial dates displayed by the system; the following are recommended touchpoints relative to the verified start date.

- **Setup day:** complete workspace configuration, mobile page check and first test booking.
- **Day 2:** confirm the owner can manage bookings and that the booking link has been shared.
- **Day 5:** review the first real booking; if none exists, diagnose distribution, availability or booking-page friction.
- **Day 8:** ask the owner/receptionist to perform the workflow without assistance.
- **Day 11:** review usage, unresolved blockers and the appropriate plan using current public pricing.
- **Day 13:** make the paid / not-yet / lost decision before the trial expires; do not pressure the owner or invent a deadline.
- **After expiry:** record the reason and obtain permission before further follow-up.

## 11. First 30-day execution plan

These are initial operating targets, not a sales forecast.

| Period | Activities | Evidence / output |
|---|---|---|
| Days 1–3 | Verify demo login and read-only behavior; test signup, onboarding, trial start, booking and subscription/payment paths | Signed-off preflight checklist and known blockers |
| Days 4–7 | Build a list of 50 relevant public business prospects; start 15 owner/manager conversations | 50 research-ready records; 15 real conversations |
| Week 2 | Run focused demos and select up to five pilot businesses | Demo notes, qualification decisions and pilot agreement |
| Week 3 | Guide setup, first real bookings and daily workflow use | Activation evidence and objection log for each pilot |
| Week 4 | Review trial conversion, pricing objections and retention signals | Up to three paid conversions as a hypothesis; documented reasons for every non-conversion |

If a technical or payment blocker appears, pause new trial invitations for the affected workflow and resolve it before increasing outreach.

## 12. Weekly scorecard

Record actuals, not estimates:

- New prospects added.
- Unique decision-makers reached.
- Qualified leads.
- Demos booked and held.
- Workspaces created.
- Trials actually started.
- Businesses activated (first real booking).
- Paid subscriptions collected.
- Trial-to-paid conversion rate.
- Days from first contact to first demo, first booking and paid conversion.
- Overdue follow-ups.
- Top three objections.
- Top three onboarding blockers.
- Lost reasons and opt-outs.

Definitions:

- **Demo show rate** = demos held / demos scheduled.
- **Trial activation rate** = businesses receiving a first real booking / trials started.
- **Trial-to-paid rate** = trials that become paid / trials whose outcome is due and known. Do not count ongoing trials in the denominator.
- **Activation time** = elapsed days from completed setup/trial start to first real booking.

Do not compare small pilot percentages as if they were statistically reliable. Use them to identify bottlenecks and questions for the next cohort.

## 13. Day-to-day sales routine

**Daily (60–90 minutes):**
- Review due and overdue follow-ups in CRM.
- Research a small set of relevant businesses using public business details.
- Send personalized first contacts and record the response.
- Run scheduled demos and update lead notes immediately.
- Agree one next action and date before closing each conversation.

**Twice per week:**
- Review all qualified leads and active trials.
- Help pilot owners clear configuration blockers.
- Check which businesses have received their first real booking.

**Weekly:**
- Review the scorecard.
- Identify the biggest drop-off in the funnel.
- Choose one experiment only (message, segment, demo order or onboarding step).
- Keep or change the experiment based on evidence.

## 14. Data and trust rules

- Use only public business contact information and information voluntarily provided for the sales conversation.
- Store business/prospect information, not the salon's customer list, in the prospect tracker.
- Do not request customer names, phone numbers or appointment details for sales qualification.
- Honor opt-outs immediately and record only the minimum suppression note needed to avoid re-contact.
- Do not add customer data to the shared read-only demo.
- Use actual business terms, privacy policy and support contact before live customer onboarding.
- Any request involving sensitive data or regulated-sector workflow requires separate review before accepting the pilot.

## 15. Go / no-go decision after five pilots

**Continue and scale salon acquisition only if:**
- At least three of the five businesses complete setup and receive a first real customer booking, or the team has a clearly evidenced fix for the onboarding bottleneck.
- Core booking and notification workflows work reliably in each pilot.
- At least some pilot owners express willingness to pay at the current published plan price.
- Support effort per activated business is understood and manageable.
- No unresolved tenant-isolation, security or payment-critical defect remains.

**Do not scale yet if:**
- owners cannot self-manage services, staff or working hours;
- a booking link regularly fails or creates incorrect availability;
- a trial starts before the owner can realistically use the product;
- the pricing proposition is unclear;
- support requires frequent developer intervention;
- a critical security/privacy/payment issue remains unresolved.

## 16. Immediate blockers and required sign-off

1. **Public demo sign-in:** a failed login was reported after provisioning, then the demo password was rotated and the database account/role were verified. Successful browser login has not yet been confirmed. Do not distribute the credentials broadly until an Incognito login and dashboard access are verified.
2. **Demo read-only verification:** automated repository tests cover the intended permissions and blocked write routes, but the live public behavior still needs a browser smoke test.
3. **Live pricing and trial:** inspect the active production plans and verify the actual trial start/end on a newly onboarded test workspace before quoting.
4. **Payment:** verify the relevant production/sandbox subscription payment path before asking pilot customers to pay through it.
5. **Support ownership:** publish the correct support contact and define who responds to a pilot owner and within what business-hours window.
6. **Commission policy:** verify production environment values and approve a written sales representative agreement before any commission-based hiring or public promise.

A blocker is closed only with evidence from the running environment, not because the relevant route, configuration or test exists in source control.

---

## Appendix A — pilot decision record template

For each business, capture:

- Business name and segment.
- City/area and public profile URL.
- Decision-maker and preferred contact channel.
- Current booking method.
- Most expensive/frustrating booking problem.
- Number of staff who handle appointments (approximate).
- Services and duration complexity.
- Qualified? (yes/no and reason).
- Demo date and outcome.
- Trial start/end verified from the workspace.
- First real booking date.
- Main blocker.
- Current plan reviewed and price quoted from the public pricing page.
- Decision: paid / continue follow-up with permission / lost.
- Customer quote or result approved for use in a case study (obtain explicit permission before publishing).

## Appendix B — commercial and financial model

Use [DOC/26 — Egypt Unit Economics & 12-Month Operating Model](26-EGYPT-UNIT-ECONOMICS-12-MONTH-MODEL.md) for scenario assumptions and the monthly financial scorecard. The model is not a price approval or production-readiness sign-off. Update it only with verified CRM, invoice, payment, support and expense evidence. Keep its founder-led pilot and no-commission-until-written-approval controls.

## Appendix C — no unsupported assumptions

- No pilot business has been named or contacted by this document.
- No sales target is a guaranteed result.
- No pricing, discount or commission promise is approved here.
- A public demo account is for product inspection only, not a substitute for a tenant's real workspace.
- The production login and payment paths must be tested by an operator before external customer rollout.
