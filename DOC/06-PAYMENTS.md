# BookResa — Payment Architecture

## Production payment-release note — 2026-12-12

The release at `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` passed CI [48927565351](https://github.com/mazensabry2712/bookresa/actions/runs/48927565351) and successfully applied the nine production migrations, including the industry base/module pricing and consolidated billing schema extensions. The production migration-history row count is 101.

This is a schema/deployment checkpoint only. No real Kashier Sandbox transaction, webhook/refund/partial-refund, live charge, or paid-feature fulfillment was tested as part of the 2026-12-12 deployment. Public self-serve industry selection/hosted checkout and approved live price configuration remain open. Off-session automatic recurring charging is not implemented; the workspace owner starts checkout for an open invoice. Keep live paid collection gated on the dedicated Kashier runbook and Finance/legal sign-off.


## Goal

BookResa has a provider-neutral Payment Core. Kashier is the current MVP provider. Adding another gateway should not require rewriting Booking, Subscription, or Billing.

## Domain and infrastructure

- Domain: `Payment`, `PaymentService`, `PaymentGateway`, `PaymentRequest`, and `PaymentGatewayResult`.
- Kashier adapter: `app/Infrastructure/Payments/Kashier/`.
- Payment contexts are polymorphic: a Business pays BookResa for a subscription; a Customer pays for a Business booking/service. They share gateway infrastructure but remain separate business concepts.
- Payment records retain the payable context, reference, provider references, amount in minor units, currency, status, method, checkout URL, metadata, timestamps, and refund totals.

Domain services depend on `PaymentGateway`, not Kashier-specific classes.

## Current booking-payment behavior — implementation status

The platform setting `centralized_booking_payments_enabled`, managed in Super Admin Platform Settings, is the global safety gate for online checkout. Each workspace also chooses its accepted booking-payment preference in its Business profile via `booking_settings.payment_method_mode`: `offline_only`, `online_only` or `both`. This workspace preference is independent of merchant credentials; it does not bypass the platform's online-payment gate.

- `offline_only` displays and accepts only cash at the business, even when platform online payments are enabled.
- `online_only` displays and accepts only online checkout. If the platform gate is off, the page clearly reports that online-only booking is temporarily unavailable and blocks new bookings instead of silently offering cash.
- `both` offers cash and online checkout when the platform gate is on. If the global gate is off, cash remains available while online checkout is disabled.
- For legacy workspaces with no saved preference, the default remains `both` to preserve the former UI; the platform gate removes online checkout from the effective choices while disabled. The preference is stored in the existing business-profile JSON; no schema migration is required.
- The public form and backend request validation use the same effective allow-list. The booking controller checks the selected method again before creating a booking; hiding a radio option is not the security boundary.
- Cash creates the booking without a payment session. Online requires customer email and redirects to hosted Kashier checkout for the full service price.
- The default hosted-checkout methods are `card,wallet`, covering Visa/Mastercard-type cards and mobile wallets when enabled for the merchant. Kashier filters checkout to methods enabled on the specific live merchant account; configuring `allowedMethods` does not activate a method at the provider. Fawry is intentionally not requested by default; add it only after Kashier confirms it is enabled and available for this live merchant.
- Kashier test mode forces hosted checkout to card and wallet. Before enabling production payments, confirm live mode/credentials, live webhook delivery and merchant method entitlements; then perform a minimal real card and wallet payment and refund/reconcile each.
- The selected method is stored in `bookings.payment_method` (`cash` or `online`). The column is nullable so legacy and internal bookings are not falsely assigned a method.
- The current `StartBookingPayment` implementation explicitly charges the full price. Deposit percentages are not used to calculate the checkout amount, so **Deposit remains a product requirement but is not an available booking checkout mode**.
- Centralized checkout uses the platform Kashier merchant account. Workspace-connected merchant collection is not the current public booking flow. Proceeds settle to that platform merchant; the BookResa payout ledger records manual payouts and does not send transfers automatically, so confirm the intended funds flow before enabling customer charges.

If checkout-session creation fails before there is evidence that a provider session exists, the controller attempts to cancel the pending booking. The app now also defines the `bookresa:expire-pending-booking-payments` command, scheduled hourly with overlap protection: it checks the latest expired booking-payment attempt against the provider and releases a pending slot only after a trusted terminal failed/cancelled result passes merchant, order reference, amount and currency validation. Provider verification errors or mismatches do not release the slot.

The signed booking confirmation page now offers a throttled POST retry action when an online payment attempt failed/expired. If an earlier attempt caused a cancellation, the retry path only reopens bookings carrying one of the dedicated payment-retry cancellation reasons, rechecks future time/service/availability under the booking lock, and records status history/audit data. An active checkout is reused; a paid/refunded booking cannot create a new attempt.

**Deployment and operations boundary:** the pending-payment expiry/retry implementation is included in the last recorded Hostinger release, commit `c897995fb186d2b6c527ec5cbbf30080f66c0901` (2026-11-30). This is code-release evidence only. Recheck the deployed SHA and migration state before relying on it; verify that the production scheduler actually runs the command, inspect execution logs, and test the full retry/expiry flow against the Kashier sandbox before closing the operational release gate. The recorded deployment does not replace real provider end-to-end verification.

## Subscription payment

Paid business subscriptions use the same gateway-neutral payment core with a `Subscription` payable. Trial subscriptions do not require payment. A paid subscription is usable only according to the subscription lifecycle and its paid payment state.

Subscription and customer-booking payment records are separate; a successful customer booking payment must not activate a business subscription, or vice versa.

## Kashier checkout, return, and webhook

1. Create a local pending payment with an idempotency key.
2. Create a Kashier hosted session and store its provider reference, checkout URL, and expiry.
3. Redirect the browser to the hosted checkout.
4. Validate the signed merchant-return parameters and perform server-side session verification. A browser redirect alone is not proof of payment. The server-verified session's merchant ID, merchant order reference, amount and currency must match the local payment before its state is applied. `AUTHORIZED` stays `Processing`; it is not treated as a captured/paid payment.
5. Verify webhook signatures with the Payment API Key, validate the payment reference, merchant, amount and currency, then update the payment and its payable-specific state: booking, legacy subscription, historical ModulePurchase or current WorkspaceFeatureInvoice. Map status by operation: a generic `SUCCESS` event is not enough to make an authorization, void or rejection a paid payment.
6. Use idempotency and transaction locking so repeated provider notifications do not apply the same payment/refund twice. The event operation is part of the idempotency key: distinct operations such as `pay` and `capture` must not suppress each other merely because transaction ID and status match.

**Webhook acknowledgement contract:** return HTTP `200` for a newly processed delivery and HTTP `409` for an already-processed duplicate. Kashier treats other response codes, including `204`, as unacknowledged and may retry the event. The controller and feature tests now use this contract.

Kashier's per-session `serverWebhook` can receive multiple operation events, not just `pay`. The handler currently interprets `data.amount` as a major-unit amount and converts it to minor units. Kashier's standard payload example shows `amount` as a JSON number (for example `11334`) but does not explicitly label its unit on the payload page; the separate Wix-specific documentation says standard Kashier `data.amount` is the plain order amount, unlike Wix refund notifications. Therefore the real sandbox release gate must confirm this exact field using a known charge and its webhook (and a partial refund if supported), and provider operation/status semantics—especially authorization, capture, void, and reversal—before live collection is enabled.

## Commission, cash collection and settlement

The current commission policy allocates a qualifying booking ordinal once, on the booking's first transition to confirmed. Allocation is per workspace and workspace-local calendar month. The default free allowance is 1,000 bookings and the policy rate defaults to 10%; a separate commission-enabled setting is off by default and is independent of the platform online-payment switch.

The allocation stores an immutable policy and booking amount/currency snapshot. Cash and online bookings participate in the booking count. Online paid/refunded payment attempts reconcile to that booking allocation in stable order and cannot exceed its commission snapshot.

Cash bookings do not create Kashier Payment records. Workspace users record cash collections and refunds as separate auditable events in booking_cash_movements. The booking payment status is synchronized from net cash retained. Cash commission due is calculated from net cash actually retained, not simply from the booking's face value.

The platform Finance Admin view exposes cash commission receivables. Finance records a received or refunded cash commission remittance only after an external transfer has occurred and a unique external reference is supplied. These events are stored in booking_commission_remittances.

There are two distinct manual ledgers:
- workspace_payouts reserves a workspace payout balance and later records the reference of an externally executed payout;
- booking_commission_remittances records cash commission received from a workspace, or a refund of that remittance.

Neither ledger sends money. Neither is automated marketplace split settlement. The cash ledger is not a full double-entry accounting system.

## Refunds

The gateway contract supports refunds. The current platform-admin flow requests the remaining refundable amount, while webhook reconciliation also accounts for partial-refund events. Refund behavior, amount/currency validation, cumulative partial refunds, and duplicate notifications must remain tested against actual sandbox payloads.

## Security

- Never store raw card PAN/CVV.
- Store the platform Kashier live Merchant ID and credentials through Super Admin Integrations. The Payment API Key and Secret Key are encrypted at rest with Laravel Crypt in `platform_settings`, never re-rendered into the admin page, and never written to the audit log. `APP_KEY` must remain protected and stable because it decrypts these stored values. Once this integration is saved, the database-backed Super Admin configuration is the production source of truth; environment values remain a fallback only before that record exists.
- Verify redirect signatures and webhook HMAC signatures.
- Verify provider state server-side; never mark a payment paid from a browser redirect alone.
- Preserve tenant ownership checks, amount/currency/merchant validation, idempotency, audit entries, and refund limits.

## Adding another provider

Implement the `PaymentGateway` contract, add provider configuration/client and signed-result verification, register the adapter, and add provider contract tests. Keep provider-specific code in Infrastructure.

## Release gates — not proven by mocked tests

The real Kashier sandbox end-to-end check remains incomplete until a real test checkout has been completed and the return, webhook, duplicate delivery, booking/subscription synchronization, and refund paths have been verified against the current Kashier test account. Confirm the actual webhook amount format using a known payment amount and validate all configured event types before enabling live collection.


## Historical audit note

The 2026-10-20 audit text that originally described customer-profile ordinals and a 5% fallback is historical and has been superseded by the monthly booking-allocation implementation on main. Do not use that earlier behavior as the current policy. The current implementation and its remaining release gates are documented above and in DOC/21.


## Workspace cash collection and cash commission remittance

Cash bookings use a separate workspace cash ledger and do not create Kashier `Payment` records. Workspace users record each customer cash collection or refund as an immutable event; booking paid/partially-paid/refunded status is derived from the net amount collected. Cash commission is calculated only on cash actually retained by the workspace, using the immutable monthly booking allocation. Finance records receipt of that commission only after an external transfer has been completed and its reference is supplied. This remains a manual ledger, not an automated transfer. Cash receivables and remittances are kept separate from online payment commissions and workspace payouts.

## Workspace feature invoice payments — current source model

New paid workspace features use `WorkspaceFeatureInvoice` as the polymorphic Payment payable. They do not create a separate one-time ModulePurchase.

- `StartWorkspaceFeatureInvoicePayment` requires the current tenant to own the invoice, requires an Open invoice with a positive total, verifies the workspace business email and starts a hosted payment through the existing `PaymentService` and `PaymentGateway`.
- Payment metadata carries `payment_context=workspace_feature_invoice`, invoice ID/reference/number, customer reference/email, centralized-payment flag and the signed merchant-return route.
- Existing paid payments and unexpired pending/processing checkout sessions are reused. Provider initialization failure can retry the same local Payment/idempotency record.
- The workspace owner explicitly starts checkout from an Open invoice. Invoice issuance is scheduled, but off-session automatic card charging is not implemented.
- `HandleKashierWebhook` verifies the signed event and reconciles provider transaction, merchant, order reference, amount and currency before applying the result. It then invokes `SyncWorkspaceFeatureInvoicePaymentStatus`.
- `KashierReturnController` verifies the signed return and performs server-side session verification; it invokes the same invoice synchronization service under the owning tenant context. A browser redirect/status alone never grants access.
- Invoice synchronization locks the tenant, invoice, billing account and selections. It reconciles invoice total against immutable invoice lines and checks each feature/module/price snapshot before creating paid entitlements idempotently.
- A full refund reverses entitlements linked to that invoice. Partial-refund/chargeback policy still requires separate commercial and accounting sign-off before live release.

### Historical ModulePurchase payments — compatibility only

The legacy `ModulePurchase` model/payable remains for records and checkout attempts initiated before the Feature Catalog change. New customer POST requests to the old standalone module-purchase route redirect to Features & Billing and create no new ModulePurchase or Payment. Existing signed Kashier webhook/return reconciliation still recognizes a legacy payable so an already-started payment can settle against its original record.

### Payment context separation

| Payable | Business purpose | Financial owner |
|---|---|---|
| `Booking` | Customer pays a business for a booking/service | Workspace booking/payment context |
| `Subscription` | Historical subscription payment and onboarding-trial compatibility | BookResa platform |
| `WorkspaceFeatureInvoice` | Workspace pays one consolidated invoice for selected paid features | BookResa platform |
| `ModulePurchase` | Legacy standalone purchase created before route retirement | Historical BookResa platform payable |

Do not combine workspace feature invoice revenue with customer booking payments, cash collection or booking commissions. See DOC/07, DOC/15, DOC/17 and DOC/23.

The module entitlement schema stores `paid_addon` as a supported entitlement source and can store amount, currency, billing period, price snapshot and an external reference. This does **not** mean a module purchase is currently a Payment payable.

At the 2026-12-06 code baseline:
- the Payment Core is integrated with booking and subscription payment contexts;
- no module add-on purchase/payable workflow is connected to `PaymentService`;
- no Kashier webhook handler creates a `paid_addon` entitlement;
- module refunds, renewals, failed-renewal grace, cancellation and expiry are not orchestrated.

Do not mark a module active from a client redirect or client-supplied amount. The future implementation must create a server-priced, idempotent purchase record, verify merchant/order/amount/currency server-side, then create the entitlement transactionally from the trusted payment result. Add-on reporting must remain distinct from subscription and customer-booking financial contexts even when it reuses the same gateway adapter.

DOC/23 contains the required purchase lifecycle and acceptance criteria.
