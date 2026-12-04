# @jamsrpay/shopify-payments

Official **Shopify Payments Partner Offsite Payments App & Extension** powered by `@jamsrpay/sdk`.

## Prerequisites (Shopify Partner Program Gate)
Shopify requires every off-site payment gateway to be built by an approved **Shopify Payments Partner** and signed with mTLS certificates issued via your Partner Dashboard:
1. Apply for the **Shopify Payments Partner** program in your Shopify Partners organization.
2. Create an Offsite Payments App with `write_payment_gateways` and `write_payment_sessions` scopes (`shopify.app.toml`).
3. Generate/upload your Partner mTLS certificate and set `SHOPIFY_MTLS_CERT_PATH` and `SHOPIFY_MTLS_KEY_PATH`.
4. Update URLs in [`shopify.app.toml`](shopify.app.toml) and [`extensions/jamsrpay-payments/shopify.extension.toml`](extensions/jamsrpay-payments/shopify.extension.toml), then run `shopify app deploy`.

## Architecture
- **`POST /api/payments/session`**: Receives Shopify offsite payment session payload (`id`, `gid`, `amount`, `currency`, `test`), creates a JamsrPay Payment Intent (`apisec_live_*` or `apisec_test_*`), persists `sessionId <-> paymentIntentId`, and returns HTTP `201 { redirect_url }`.
- **`POST /api/webhooks/jamsrpay`**: Verifies raw-body HMAC `Webhook-Signature` via `@jamsrpay/sdk`, fetches authoritative `invoices.get(invoiceId)`, validates currency + pricing amount, and calls Shopify Payments Apps GraphQL mutations:
  - `invoice.payment_detected` / `invoice.confirmation_started` -> `paymentSessionPending` (`PARTNER_ACTION_REQUIRED`)
  - `invoice.paid` (`status === "PAID"`) -> `paymentSessionResolve`
  - `invoice.expired` -> `paymentSessionReject` (`EXPIRED`)
- **`POST /api/shopify/configure`**: Stores merchant shop credentials and activates the gateway via `paymentsAppConfigure(ready: true)`.

## Local Development & Tests
```bash
npm install
npm run typecheck
npm run build
bun test
```
