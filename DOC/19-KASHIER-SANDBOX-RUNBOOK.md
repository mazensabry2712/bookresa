# BookResa — Kashier Sandbox Runbook

## Latest release verification — 2026-12-12

The application commit `0a1fb9f348e3eadc5d47a0e8709e5e536d5ff527` is deployed to Hostinger and its nine pending migrations completed successfully. This release does not change the completion rule for this runbook: **real Kashier Sandbox end-to-end verification remains open** until an actual test session is created, completed, verified server-side, reconciled through its signed webhook/return, replayed idempotently and refunded through the provider. CI fakes and successful production schema migrations are not substitutes.

Do not place live production credentials into the Sandbox test configuration or route test callbacks into the Live merchant integration. Record only masked identifiers and non-sensitive evidence in Git.


## Purpose

This runbook verifies the real Kashier test environment without storing credentials in source control. It is a release verification document, not part of the browser frontend flow.

Kashier's current documentation uses:

- https://test-api.kashier.io/v3/payment/sessions for session creation.
- https://test-api.kashier.io/v3/payment/sessions/{sessionId}/payment for server-side payment verification.
- https://payments.kashier.io/session/{sessionId}?mode=test for hosted checkout.

The browser redirect is not treated as payment confirmation; BookResa verifies the payment server-side and also reconciles signed webhooks.

## Required environment

**Important separation between Live Integrations and Sandbox testing:**

- The Super Admin Integrations screen currently configures **Live only**. It fixes the API host to `https://api.kashier.io`, stores the Merchant ID and encrypted API/Secret Keys in `platform_settings`, and generates the webhook URL from the application route. Do not save sandbox credentials into this Live integration form.
- The database-backed Live integration takes precedence over the environment fallback. For a Sandbox smoke test, use an isolated local/test database that does not contain the saved `kashier_mode` integration record. The test now checks the exact resolved Gateway mode and host and aborts before any provider request if they are not Sandbox.
- `KASHIER_E2E`, `KASHIER_E2E_CUSTOMER_EMAIL` and `KASHIER_E2E_CUSTOMER_REFERENCE` are test-run controls/data only; they do not belong in the production Integrations screen or production environment.
- The public test redirect and webhook URLs must point to the dedicated test host/tunnel. Do not route Sandbox callbacks into the Live production integration.

Create a local `.env.testing` file (it is ignored by Git) and place these values there, or inject them through a dedicated test secret store. Do not place Sandbox credentials in `.env` used by the local web app or in the Super Admin Live integration form. The PHPUnit bootstrap forces `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`, and this test uses `RefreshDatabase`, so its `platform_settings` table is isolated from your normal local database.

    KASHIER_MODE=test
    KASHIER_BASE_URL=https://test-api.kashier.io
    KASHIER_MERCHANT_ID=YOUR_TEST_MID
    KASHIER_API_KEY=YOUR_TEST_API_KEY
    KASHIER_SECRET_KEY=YOUR_TEST_SECRET_KEY
    KASHIER_MERCHANT_REDIRECT=https://YOUR-PUBLIC-BOOKRESA-HOST/payments/kashier/return
    KASHIER_SERVER_WEBHOOK=https://YOUR-PUBLIC-BOOKRESA-HOST/webhooks/kashier

    KASHIER_E2E=true
    KASHIER_E2E_CUSTOMER_EMAIL=test@example.com
    KASHIER_E2E_CUSTOMER_REFERENCE=bookresa-e2e-customer

Do not commit these values. Use the test credentials from the Kashier dashboard.

## Step 1 — Run the real API smoke test

From the BookResa project:

    cd C:\Herd\bookresa
    php artisan test --compact --filter=KashierSandboxSmokeTest

Expected result:

- A real test-mode payment session is created.
- Kashier returns a hosted session URL.
- BookResa can read the created session with the server-side verification endpoint.
- The observed initial status is normally PENDING before the shopper completes checkout.

This test creates a real sandbox session but does not charge real money.

## Step 2 — Complete a real sandbox payment manually

Open the returned checkout URL from the test output and complete a Kashier test payment using the current test payment credentials/cards from Kashier's test environment.

Verify all of the following:

1. The browser returns to KASHIER_MERCHANT_REDIRECT.
2. The signed redirect is accepted by BookResa.
3. BookResa performs server-side payment verification; the merchant, order reference, amount and currency must match the stored payment.
4. Kashier sends the webhook to KASHIER_SERVER_WEBHOOK. Capture the raw test payload's `data.amount` value and reconcile it with the known test amount stored in minor units before completing the gate.
5. The x-kashier-signature is accepted.
6. The payment reaches the expected final state.
7. For a booking payment, the booking payment status is synchronized.
8. For a subscription payment, the subscription payment status and entitlement are synchronized.

Kashier states that webhook endpoints must be publicly reachable and unauthenticated, and that HTTP 200 acknowledges a new delivery while HTTP 409 acknowledges an already-processed event.

## Step 3 — Repeat the webhook once

Replay the same webhook payload once and verify BookResa returns HTTP 409 and does not apply the payment twice.

## Step 4 — Refund test

After a successful sandbox payment, run one refund through the configured operational path and verify that BookResa stores the refund result correctly.

Kashier's current refund endpoint is:

    TEST: PUT https://test-fep.kashier.io/v3/orders/{orderId}
    LIVE: PUT https://fep.kashier.io/v3/orders/{orderId}

Use the Kashier order ID returned for the session (not BookResa's merchant order reference), authenticate with the merchant secret key, and reconcile the order's cumulative `totalRefundedAmount` after the provider confirms success.

## Completion rule

Do not mark the BookResa checklist item real Kashier sandbox end-to-end verification as complete until Step 2 through Step 4 have been performed against the real Kashier test account.

A passing automated suite with HTTP fakes is not equivalent to a real sandbox verification.

## Webhook identifier contract

`Payment.provider_reference` stores the Kashier payment `sessionId`. The signed webhook's `data.kashierOrderId` is the Kashier `orderId`, not that session ID. Before applying a webhook, BookResa verifies the session and its merchant/order/amount/currency, then confirms that the signed order ID matches the Order Reconciliation record and that the signed transaction matches the provider's transaction list. The Order Reconciliation response is not assumed to contain `merchantId` or `sessionId`; merchant ownership is checked against the verified Session API response.
